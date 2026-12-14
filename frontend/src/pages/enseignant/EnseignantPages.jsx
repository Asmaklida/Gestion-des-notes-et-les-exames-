import { useEffect, useMemo, useRef, useState } from 'react';
import {
  BookOpen, CalendarClock, CheckCircle2, FileSpreadsheet, FileText, PenLine, Save, Send, Upload, X,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { MoyennesModulesChart, ProgressionList } from '../../components/Charts';
import { ChoixRapide } from '../../components/ChoixRapide';
import { EmptyState, ErrorState, LoadingSpinner, SkeletonLoader } from '../../components/Feedback';
import { Button, DataTable, FilterSelect, PageHeader, SearchInput, SelectInput, StatCard, StatusBadge } from '../../components/Ui';
import { useToast } from '../../hooks/useToast';
import { useApi, useCollection, useDebounced } from '../../hooks/useApi';
import api, { downloadFile } from '../../lib/api';
import { NoteColoree } from '../../components/Resultats';
import { formatDate, libelle, libelleEpreuve, niveauNote, TEXTE_NIVEAU } from '../../lib/format';

export function ModulesPage() {
  const { items, loading, error, reload } = useCollection('/mes-modules');
  return (
    <>
      <PageHeader title="Mes modules" subtitle="Modules qui vous sont affectés pour l’année universitaire en cours." />
      {error ? <ErrorState message={error} onRetry={reload} /> : loading ? <SkeletonLoader rows={5} /> : items.length ? (
        <div className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
          {items.map((affectation) => (
            <div key={affectation.id} className="rounded-xl border border-slate-200 bg-white p-5 shadow-card transition hover:shadow-md">
              <div className="flex items-start justify-between">
                <div className="rounded-lg bg-indigo-50 p-2.5"><BookOpen className="h-5 w-5 text-indigo-600" /></div>
                <span className="text-xs font-medium text-slate-400">{affectation.module?.code}</span>
              </div>
              <h2 className="mt-4 font-semibold text-slate-800">{affectation.module?.nom}</h2>
              <p className="mt-1 text-sm text-slate-500">{affectation.module?.filiere} · {affectation.module?.semestre}</p>
              <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-3 text-xs text-slate-500">
                <span>{affectation.annee_universitaire}</span>
                <span>Coef. {affectation.module?.coefficient}</span>
              </div>
            </div>
          ))}
        </div>
      ) : <div className="rounded-xl border border-slate-200 bg-white"><EmptyState title="Aucun module affecté" description="Contactez l’administrateur pour obtenir une affectation." /></div>}
    </>
  );
}

export function ExamensPage() {
  const [recherche, setRecherche] = useState('');
  const rechercheDeboucee = useDebounced(recherche);
  const [statut, setStatut] = useState('');
  const { items, loading, error, reload } = useCollection('/mes-examens', { q: rechercheDeboucee, statut });
  return (
    <>
      <PageHeader title="Mes examens" subtitle="Examens associés à vos modules." actions={<Link to="/enseignant/saisie-notes" className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-indigo-700"><PenLine className="h-4 w-4" /> Saisir les notes</Link>} />
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
          <SearchInput value={recherche} onChange={setRecherche} placeholder="Rechercher un module…" className="sm:max-w-sm" />
          <FilterSelect value={statut} onChange={setStatut} options={['programme', 'en_cours', 'termine', 'archive'].map((v) => ({ value: v, label: libelle(v) }))} placeholder="Tous les statuts" label="Statut" />
        </div>
        {error ? <ErrorState message={error} onRetry={reload} /> : (
          <DataTable
            loading={loading}
            data={items}
            emptyMessage="Aucun examen pour le moment."
            columns={[
              { key: 'module', label: 'Module', render: (e) => (<div><p className="font-medium text-slate-800">{e.module}</p><p className="text-xs text-slate-500">{e.filiere}</p></div>) },
              { key: 'date_examen', label: 'Date', render: (e) => formatDate(e.date_examen) },
              { key: 'type', label: 'Type', render: (e) => libelle(e.type) },
              { key: 'session', label: 'Session', render: (e) => <StatusBadge value={e.session} /> },
              { key: 'salle', label: 'Salle' },
              { key: 'coefficient', label: 'Coef.' },
              { key: 'statut', label: 'Statut', render: (e) => <StatusBadge value={e.statut} /> },
            ]}
            actions={(e) => <Link to={`/enseignant/saisie-notes?examen_id=${e.id}`} className="rounded-lg p-2 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600" title="Saisir les notes" aria-label="Saisir les notes"><PenLine className="h-4 w-4" /></Link>}
          />
        )}
      </section>
    </>
  );
}

/** L'API renvoie une liste de notes ; on tolère aussi un objet indexé par étudiant. */
const notesEnTableau = (notes) => Array.isArray(notes) ? notes : Object.values(notes || {});

/** Saisie en lot des notes d'un examen (brouillon puis validation). */
export function SaisieNotesPage() {
  const toast = useToast();
  const { items: examens } = useCollection('/mes-examens', { per_page: 200 });
  const { data: suivi } = useApi('/suivi-notes');
  // Accès rapide : examens passés (ou du jour) dont des notes manquent, les plus anciens d'abord.
  const aCompleter = (suivi ?? []).filter((s) => s.manquantes > 0 && s.total_etudiants > 0 && s.date_examen <= new Date().toISOString().slice(0, 10));
  const [examenId, setExamenId] = useState(() => new URLSearchParams(window.location.search).get('examen_id') || '');
  const [saisie, setSaisie] = useState(null);
  const [lignes, setLignes] = useState({});
  const [chargement, setChargement] = useState(false);
  const [envoi, setEnvoi] = useState(false);
  const [filtre, setFiltre] = useState('');
  const [recherche, setRecherche] = useState('');

  // Import Excel : rapport du dernier fichier et lignes remplies par lui.
  const champFichier = useRef(null);
  const [importEnCours, setImportEnCours] = useState(false);
  const [rapportImport, setRapportImport] = useState(null);
  const [importees, setImportees] = useState(() => new Set());

  useEffect(() => {
    setRapportImport(null);
    setImportees(new Set());
    if (!examenId) { setSaisie(null); return; }
    let actif = true;
    setChargement(true);
    api.get(`/examens/${examenId}/etudiants`)
      .then(({ data }) => {
        if (!actif) return;
        setSaisie(data.data);
        setLignes(Object.fromEntries(notesEnTableau(data.data.notes).map((n) => [n.etudiant_id, {
          valeur: n.valeur ?? '', absence: Boolean(n.absence), commentaire: n.commentaire || '', statut: n.statut,
        }])));
      })
      .catch((e) => { if (actif) toast.error(e.messageApi); })
      .finally(() => { if (actif) setChargement(false); });
    return () => { actif = false; };
  }, [examenId, toast]);

  const etudiantsFiltres = useMemo(() => {
    const q = recherche.trim().toLowerCase();
    return (saisie?.etudiants || []).filter((e) =>
      (!q || `${e.matricule} ${e.nom_complet} ${e.email}`.toLowerCase().includes(q))
      && (filtre !== 'valide' || lignes[e.id]?.statut === 'valide')
      && (filtre !== 'a-saisir' || (lignes[e.id]?.valeur === '' && !lignes[e.id]?.absence))
    );
  }, [saisie, recherche, filtre, lignes]);

  // Erreurs de l'API ramenées à l'étudiant concerné : { [etudiant_id]: message }.
  const [erreursLignes, setErreursLignes] = useState({});

  const modifier = (id, champ, valeur) => {
    setErreursLignes((prev) => {
      if (!prev[id]) return prev;
      const reste = { ...prev };
      delete reste[id];
      return reste;
    });
    setLignes((prev) => ({
      ...prev,
      [id]: { ...(prev[id] || { valeur: '', absence: false, commentaire: '', statut: null }), [champ]: valeur },
    }));
  };

  // On envoie tous les étudiants non verrouillés : le backend refuse ainsi la
  // validation tant qu'une note n'est pas renseignée ou marquée absente.
  const payload = () => (saisie?.etudiants || [])
    .filter((e) => lignes[e.id]?.statut !== 'valide')
    .map((e) => {
      const ligne = lignes[e.id] || {};
      return {
        etudiant_id: e.id,
        valeur: (ligne.absence || ligne.valeur === '' || ligne.valeur == null) ? null : Number(ligne.valeur),
        absence: Boolean(ligne.absence),
        commentaire: ligne.commentaire || null,
      };
    });

  const telechargerModele = async () => {
    try {
      await downloadFile(`/examens/${examenId}/modele-notes`, `notes-examen-${examenId}.xlsx`);
    } catch (e) { toast.error(e.messageApi); }
  };

  // Le fichier est lu par le serveur, qui renvoie les notes reconnues : elles
  // remplissent la grille, rien n'est enregistré avant « Brouillon » ou « Valider ».
  const importer = async (fichier) => {
    if (!fichier) return;
    setImportEnCours(true);
    try {
      const donnees = new FormData();
      donnees.append('fichier', fichier);
      const { data } = await api.post(`/examens/${examenId}/import-notes`, donnees, { headers: { 'Content-Type': 'multipart/form-data' } });
      const { notes, erreurs, ignorees } = data.data;
      setLignes((prev) => {
        const suivant = { ...prev };
        notes.forEach((n) => {
          const avant = prev[n.etudiant_id] || { valeur: '', absence: false, commentaire: '', statut: null };
          suivant[n.etudiant_id] = {
            ...avant,
            valeur: n.absence ? '' : String(n.valeur),
            absence: Boolean(n.absence),
            commentaire: n.commentaire ?? avant.commentaire,
          };
        });
        return suivant;
      });
      setErreursLignes({});
      setImportees(new Set(notes.map((n) => n.etudiant_id)));
      setRapportImport({ nom: fichier.name, lues: notes.length, erreurs, ignorees });
      if (notes.length) toast.success(data.message);
      else toast.error('Aucune note lue dans ce fichier.');
    } catch (e) {
      toast.error(e.errorsApi?.fichier?.[0] || e.messageApi);
    } finally {
      setImportEnCours(false);
      if (champFichier.current) champFichier.current.value = '';
    }
  };

  const enregistrer = async (validation) => {
    const notes = payload();
    if (!notes.length) { toast.error('Aucune note à enregistrer.'); return; }
    setEnvoi(true);
    setErreursLignes({});
    try {
      const { data } = await api.post('/notes', { examen_id: Number(examenId), notes, validation });
      toast.success(data.message);
      setImportees(new Set());
      setRapportImport(null);
      const { data: frais } = await api.get(`/examens/${examenId}/etudiants`);
      setSaisie(frais.data);
      setLignes(Object.fromEntries(notesEnTableau(frais.data.notes).map((n) => [n.etudiant_id, {
        valeur: n.valeur ?? '', absence: Boolean(n.absence), commentaire: n.commentaire || '', statut: n.statut,
      }])));
    } catch (e) {
      // L'API désigne la ligne par sa position (« notes.3.valeur ») : on retrouve
      // l'étudiant pour nommer qui corriger, au lieu d'un message anonyme.
      const parEtudiant = {};
      Object.entries(e.errorsApi || {}).forEach(([cle, messages]) => {
        const position = /^notes\.(\d+)\./.exec(cle)?.[1];
        const etudiantId = position !== undefined ? notes[Number(position)]?.etudiant_id : undefined;
        if (etudiantId && !parEtudiant[etudiantId]) parEtudiant[etudiantId] = Array.isArray(messages) ? messages[0] : messages;
      });
      const ids = Object.keys(parEtudiant);
      if (ids.length) {
        setErreursLignes(parEtudiant);
        const nom = (saisie?.etudiants || []).find((et) => String(et.id) === ids[0])?.nom_complet;
        toast.error(ids.length === 1
          ? `${nom} : ${parEtudiant[ids[0]]}`
          : `${ids.length} notes à corriger, dont ${nom} : ${parEtudiant[ids[0]]}`);
        // Le focus va sur la première note à corriger.
        requestAnimationFrame(() => document.getElementById(`note-${ids[0]}`)?.focus());
      } else {
        toast.error(e.messageApi);
      }
    } finally { setEnvoi(false); }
  };

  const validees = notesEnTableau(saisie?.notes).filter((n) => n.statut === 'valide').length;

  return (
    <>
      <PageHeader title="Saisie des notes" subtitle="Enregistrez un brouillon, puis validez l’examen complet." />
      <div className="mb-6 grid gap-4 md:grid-cols-3">
        <div className="md:col-span-2">
          <SelectInput label="Examen" name="examen_id" value={examenId} onChange={(e) => setExamenId(e.target.value)}
            options={[{ value: '', label: '— Sélectionnez un examen —' }, ...examens.map((e) => ({ value: e.id, label: `${e.module} · ${formatDate(e.date_examen)} · ${libelle(e.type)}` }))]} />
        </div>
        <div className="flex items-end gap-2">
          <Button variant="secondary" onClick={() => enregistrer(false)} disabled={!examenId || envoi} className="flex-1"><Save className="h-4 w-4" /> Brouillon</Button>
          <Button variant="success" onClick={() => enregistrer(true)} disabled={!examenId || envoi} className="flex-1"><Send className="h-4 w-4" /> Valider</Button>
        </div>
      </div>

      {!examenId ? (
        <ChoixRapide titre="Examens à compléter" description="Les examens dont des notes restent à saisir ou à valider. Choisissez-en un, ou utilisez la liste ci-dessus."
          elements={aCompleter.map((s) => ({ id: s.examen_id, titre: `${s.code} — ${s.module}`, detail: `${libelle(s.type)} du ${formatDate(s.date_examen)}${s.session === 'rattrapage' ? ' · rattrapage' : ''}`, progression: { faites: s.notes_validees, total: s.total_etudiants, libelle: 'Notes validées' } }))}
          onChoisir={setExamenId} vide="Toutes les notes de vos examens passés sont validées." />
      ) : chargement ? <LoadingSpinner /> : (
        <>
          <div className="mb-4 grid gap-4 sm:grid-cols-3">
            <StatCard label="Étudiants concernés" value={saisie?.etudiants?.length || 0} icon={FileText} />
            <StatCard label="Notes validées" value={validees} icon={CheckCircle2} tone="green" />
            <StatCard label="Restant à saisir" value={(saisie?.etudiants?.length || 0) - validees} icon={PenLine} tone="amber" />
          </div>
          <div className="mb-4 flex flex-col gap-3 sm:flex-row">
            <SearchInput value={recherche} onChange={setRecherche} placeholder="Matricule ou nom…" className="sm:max-w-xs" />
            <FilterSelect value={filtre} onChange={setFiltre} options={[{ value: 'valide', label: 'Validées' }, { value: 'a-saisir', label: 'À saisir' }]} placeholder="Toutes les notes" label="Filtrer" />
            <div className="flex gap-2 sm:ml-auto">
              <Button variant="secondary" onClick={telechargerModele}><FileSpreadsheet className="h-4 w-4" /> Modèle Excel</Button>
              <Button variant="secondary" onClick={() => champFichier.current?.click()} disabled={importEnCours}>
                <Upload className="h-4 w-4" /> {importEnCours ? 'Lecture…' : 'Importer un fichier'}
              </Button>
              <input ref={champFichier} type="file" accept=".xlsx,.xls,.csv" className="hidden" aria-label="Fichier de notes à importer"
                onChange={(e) => importer(e.target.files?.[0])} />
            </div>
          </div>
          {rapportImport && (
            <div role="status" className="mb-4 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
              <div className="flex items-start justify-between gap-3">
                <p>
                  <strong>{rapportImport.nom}</strong> : {rapportImport.lues} note(s) placée(s) dans la grille
                  {rapportImport.erreurs.length > 0 && <>, {rapportImport.erreurs.length} ligne(s) à corriger</>}
                  {rapportImport.ignorees.length > 0 && <>, {rapportImport.ignorees.length} ignorée(s)</>}.
                  {' '}Rien n’est enregistré : vérifiez, puis cliquez sur <strong>Brouillon</strong> ou <strong>Valider</strong>.
                </p>
                <button type="button" onClick={() => setRapportImport(null)} className="rounded p-1 text-sky-700 hover:bg-sky-100" aria-label="Fermer le rapport d’import"><X className="h-4 w-4" /></button>
              </div>
              {rapportImport.erreurs.length + rapportImport.ignorees.length > 0 && (
                <ul className="mt-2 max-h-40 space-y-1 overflow-y-auto">
                  {rapportImport.erreurs.map((l) => <li key={`e${l.ligne}`} className="text-red-700">Ligne {l.ligne} : {l.message}</li>)}
                  {rapportImport.ignorees.map((l) => <li key={`i${l.ligne}`} className="text-slate-600">Ligne {l.ligne} : {l.message}</li>)}
                </ul>
              )}
            </div>
          )}
          <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
            <div className="overflow-x-auto">
              <table className="w-full min-w-[760px] text-left text-sm">
                <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                  <tr>{['Matricule', 'Étudiant', 'Note /20', 'Absence', 'Commentaire', 'Statut'].map((t) => <th key={t} className="px-4 py-3 font-medium">{t}</th>)}</tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                  {etudiantsFiltres.map((etudiant) => {
                    const ligne = lignes[etudiant.id] || { valeur: '', absence: false, commentaire: '', statut: null };
                    const verrouille = ligne.statut === 'valide';
                    return (
                      <tr key={etudiant.id} className={verrouille ? 'bg-emerald-50/40' : importees.has(etudiant.id) ? 'bg-sky-50/60' : ''}>
                        <td className="px-4 py-2.5 font-mono text-xs text-slate-500">{etudiant.matricule}</td>
                        <td className="px-4 py-2.5"><p className="font-medium text-slate-800">{etudiant.nom_complet}</p><p className="text-xs text-slate-500">{etudiant.email}</p></td>
                        <td className="px-4 py-2.5">
                          <input id={`note-${etudiant.id}`} type="number" min="0" max="20" step="0.25" disabled={verrouille || ligne.absence}
                            value={ligne.valeur} onChange={(e) => modifier(etudiant.id, 'valeur', e.target.value)}
                            placeholder="—" aria-label={`Note de ${etudiant.nom_complet}`}
                            aria-invalid={Boolean(erreursLignes[etudiant.id])}
                            aria-describedby={erreursLignes[etudiant.id] ? `erreur-note-${etudiant.id}` : undefined}
                            className={`w-20 rounded-lg border px-2 py-1.5 text-sm font-semibold tabular-nums outline-none focus:border-indigo-400 disabled:bg-slate-100 ${TEXTE_NIVEAU[niveauNote(ligne.valeur)] ?? 'text-slate-800'} ${erreursLignes[etudiant.id] ? 'border-red-500 ring-2 ring-red-100' : 'border-slate-200'}`} />
                          {erreursLignes[etudiant.id] && <p id={`erreur-note-${etudiant.id}`} className="mt-1 max-w-[12rem] text-xs text-red-600">{erreursLignes[etudiant.id]}</p>}
                        </td>
                        <td className="px-4 py-2.5">
                          <input type="checkbox" checked={ligne.absence} disabled={verrouille} onChange={(e) => modifier(etudiant.id, 'absence', e.target.checked)}
                            aria-label={`Absence de ${etudiant.nom_complet}`} className="h-4 w-4 text-indigo-600 disabled:opacity-50" />
                        </td>
                        <td className="px-4 py-2.5">
                          <input type="text" value={ligne.commentaire} disabled={verrouille} onChange={(e) => modifier(etudiant.id, 'commentaire', e.target.value)}
                            placeholder="Observation…" aria-label={`Commentaire pour ${etudiant.nom_complet}`} className="w-full min-w-[160px] rounded-lg border border-slate-200 px-2 py-1.5 text-sm outline-none focus:border-indigo-400 disabled:bg-slate-100" />
                        </td>
                        <td className="px-4 py-2.5">
                          <StatusBadge value={verrouille ? 'valide' : 'brouillon'} />
                          {!verrouille && importees.has(etudiant.id) && <span className="ml-1 text-xs text-sky-700">importée</span>}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
            {!etudiantsFiltres.length && <EmptyState title="Aucun étudiant correspondant" />}
          </section>
        </>
      )}
    </>
  );
}

/** Historique des notes avec filtres. */
export function HistoriqueNotesPage() {
  const [recherche, setRecherche] = useState('');
  const debounced = useDebounced(recherche);
  const [statut, setStatut] = useState('');
  const { items, loading, error, reload } = useCollection('/notes', { q: debounced, statut });
  return (
    <>
      <PageHeader title="Historique des notes" subtitle="Toutes les notes que vous avez saisies ou validées." />
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
          <SearchInput value={recherche} onChange={setRecherche} placeholder="Étudiant, module…" className="sm:max-w-xs" />
          <FilterSelect value={statut} onChange={setStatut} options={[{ value: 'valide', label: 'Validées' }, { value: 'brouillon', label: 'Brouillons' }]} placeholder="Tous les statuts" label="Statut" />
        </div>
        {error ? <ErrorState message={error} onRetry={reload} /> : (
          <DataTable
            loading={loading}
            data={items}
            emptyMessage="Aucune note."
            columns={[
              { key: 'etudiant', label: 'Étudiant', render: (n) => (<div><p className="font-medium text-slate-800">{n.etudiant}</p><p className="text-xs text-slate-500">{n.matricule}</p></div>) },
              { key: 'examen', label: 'Module', render: (n) => (<div><p>{n.examen}</p><p className="text-xs text-slate-500">{libelleEpreuve(n)}</p></div>) },
              { key: 'valeur', label: 'Note', render: (n) => <NoteColoree valeur={n.valeur} absence={n.absence} /> },
              { key: 'commentaire', label: 'Commentaire' },
              { key: 'statut', label: 'Statut', render: (n) => <StatusBadge value={n.statut} /> },
              { key: 'validated_at', label: 'Validée le', render: (n) => n.validated_at ? formatDate(n.validated_at) : '—' },
            ]}
          />
        )}
      </section>
    </>
  );
}

export function StatistiquesEnseignantPage() {
  const { data, loading, error, reload } = useApi('/dashboard');
  if (loading) return <LoadingSpinner />;
  if (error) return <ErrorState message={error} onRetry={reload} />;
  return (
    <>
      <PageHeader title="Statistiques" subtitle="Indicateurs calculés à partir des notes validées." />
      <div className="grid gap-4 sm:grid-cols-3">
        <StatCard label="Modules" value={data.statistiques?.modules} icon={BookOpen} />
        <StatCard label="Notes validées" value={data.statistiques?.notes_validees} icon={CheckCircle2} tone="green" />
        <StatCard label="Notes en attente" value={data.statistiques?.notes_a_saisir} icon={CalendarClock} tone="amber" />
      </div>
      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
          <h2 className="mb-4 font-semibold text-slate-800">Moyenne par module</h2>
          <MoyennesModulesChart data={data.graphiques?.moyennes_par_module} xKey="code" nomKey="module" height={260} />
        </div>
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
          <h2 className="mb-4 font-semibold text-slate-800">Progression de la saisie</h2>
          <ProgressionList data={data.graphiques?.progression_saisie || []} />
          <p className="mt-4 text-xs text-slate-500">La progression globale est de {data.statistiques?.progression || 0} %.</p>
        </div>
      </div>
    </>
  );
}
