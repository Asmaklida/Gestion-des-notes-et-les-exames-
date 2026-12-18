import { useEffect, useState } from 'react';
import {
  CheckCircle2, Download, Eye, FileBarChart, Gavel, Info, Pencil, Play, RotateCcw, Send,
} from 'lucide-react';
import CrudPage from '../../components/CrudPage';
import { EmptyState, ErrorState, LoadingSpinner } from '../../components/Feedback';
import { Button, ConfirmDialog, DataTable, FilterSelect, FormInput, Modal, PageHeader, Pagination, SearchInput, SelectInput, StatusBadge, StatCard } from '../../components/Ui';
import { useAuth } from '../../hooks/useAuth';
import { useToast } from '../../hooks/useToast';
import { useCollection } from '../../hooks/useApi';
import api, { downloadFile } from '../../lib/api';
import { DecisionBadge, MentionBadge, NoteColoree } from '../../components/Resultats';
import { formatDate, libelle } from '../../lib/format';
import * as config from './configs';

export const EtudiantsPage = () => <CrudPage config={config.ETUDIANTS} />;
export const EnseignantsPage = () => <CrudPage config={config.ENSEIGNANTS} />;
export const JurysPage = () => <CrudPage config={config.JURYS} />;
export const UtilisateursPage = () => <CrudPage config={config.UTILISATEURS} />;
export const FilieresPage = () => <CrudPage config={config.FILIERES} />;
export const SemestresPage = () => <CrudPage config={config.SEMESTRES} />;
export const AnneesPage = () => <CrudPage config={config.ANNEES} />;
export const ModulesPage = () => <CrudPage config={config.MODULES} />;
export const AffectationsPage = () => <CrudPage config={config.AFFECTATIONS} />;
export const ExamensPage = () => <CrudPage config={config.EXAMENS} />;

/** Suivi de la saisie des notes, identique pour l'administrateur et l'enseignant. */
export function SuiviNotesPage({ titre = 'Suivi des notes', endpoint = '/suivi-notes' }) {
  const [annee, setAnnee] = useState('');
  const { items, loading, error, reload } = useCollection(endpoint, annee ? { annee_universitaire_id: annee } : null);
  const { items: annees } = useCollection('/annees-universitaires', { per_page: 50 });
  const total = items.reduce((acc, e) => acc + e.total_etudiants, 0);
  const validees = items.reduce((acc, e) => acc + e.notes_validees, 0);
  const [correction, setCorrection] = useState(null);

  return (
    <>
      <PageHeader title={titre} subtitle="Progression de la validation des notes par examen." actions={<FilterSelect value={annee} onChange={setAnnee} options={annees.map((a) => ({ value: a.id, label: a.libelle }))} placeholder="Toutes les années" label="Année universitaire" />} />
      <div className="mb-6 grid gap-4 sm:grid-cols-3">
        <StatCard label="Examens suivis" value={items.length} />
        <StatCard label="Notes validées" value={validees} tone="green" />
        <StatCard label="Notes manquantes" value={Math.max(0, total - validees)} tone="amber" />
      </div>
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        {error ? <ErrorState message={error} onRetry={reload} /> : (
          <DataTable
            loading={loading}
            data={items}
            emptyMessage="Aucun examen à suivre."
            columns={[
              { key: 'module', label: 'Module', render: (e) => (<div><p className="font-medium text-slate-800">{e.module}</p><p className="text-xs text-slate-500">{e.code} · {libelle(e.type)} · {libelle(e.session)}</p></div>) },
              { key: 'date_examen', label: 'Date', render: (e) => formatDate(e.date_examen) },
              { key: 'total_etudiants', label: 'Étudiants' },
              { key: 'notes_validees', label: 'Validées' },
              { key: 'notes_brouillon', label: 'Brouillons' },
              { key: 'manquantes', label: 'Manquantes', render: (e) => <span className={e.manquantes > 0 ? 'font-medium text-amber-600' : 'text-emerald-600'}>{e.manquantes}</span> },
              {
                key: 'progression', label: 'Progression', render: (e) => (
                  <div className="flex items-center gap-2">
                    <div className="h-2 w-24 overflow-hidden rounded-full bg-slate-100"><div className="h-full origin-left animate-remplir rounded-full bg-indigo-500" style={{ width: `${e.progression}%` }} /></div>
                    <span className="text-xs text-slate-500">{e.progression} %</span>
                  </div>
                ),
              },
            ]}
            actions={(e) => e.notes_validees > 0 && (
              <button type="button" onClick={() => setCorrection(e)} title="Corriger une note validée" aria-label={`Corriger une note validée — ${e.module}`} className="rounded-lg p-2 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600"><Pencil className="h-4 w-4" /></button>
            )}
          />
        )}
      </section>
      {correction && <CorrectionNotes examen={correction} onClose={() => setCorrection(null)} onCorrigee={reload} />}
    </>
  );
}

/**
 * Correction administrative d'une note validée (l'enseignant ne peut plus la changer).
 * Motif obligatoire, tracé dans le journal ; impossible une fois les résultats publiés
 * (la note ne change alors que par une réclamation).
 */
function CorrectionNotes({ examen, onClose, onCorrigee }) {
  const toast = useToast();
  const [donnees, setDonnees] = useState(null);
  const [edition, setEdition] = useState(null);
  const [envoi, setEnvoi] = useState(false);

  const charger = async () => {
    try {
      const { data } = await api.get(`/examens/${examen.examen_id}/etudiants`);
      setDonnees(data.data);
    } catch (err) { toast.error(err.messageApi); onClose(); }
  };
  // eslint-disable-next-line react-hooks/exhaustive-deps
  useEffect(() => { charger(); }, [examen.examen_id]);

  const notes = Object.fromEntries((donnees?.notes || []).map((n) => [n.etudiant_id, n]));
  const lignes = (donnees?.etudiants || []).filter((e) => notes[e.id]?.statut === 'valide');

  const enregistrer = async (ev) => {
    ev.preventDefault();
    setEnvoi(true);
    try {
      const corps = { absence: edition.absence, motif: edition.motif, ...(edition.absence ? {} : { valeur: edition.valeur }) };
      const { data } = await api.put(`/notes/${edition.note.id}`, corps);
      toast.success(data.message || 'Note corrigée.');
      setEdition(null);
      onCorrigee();
      charger();
    } catch (err) { toast.error(err.messageApi); }
    finally { setEnvoi(false); }
  };

  return (
    <Modal open onClose={onClose} title={`Corriger une note — ${examen.module}`} size="lg">
      {!donnees ? <LoadingSpinner /> : (
        <div className="space-y-4">
          {donnees.resultats_publies ? (
            <p className="flex gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800"><Info className="mt-0.5 h-4 w-4 shrink-0" /> Les résultats de ce semestre sont publiés : une note ne peut plus changer que par une réclamation de l’étudiant.</p>
          ) : (
            <p className="flex gap-2 rounded-lg border border-indigo-100 bg-indigo-50 p-3 text-sm text-indigo-800"><Info className="mt-0.5 h-4 w-4 shrink-0" /> Une note validée est verrouillée pour l’enseignant. La correction exige un motif, recalcule les résultats non publiés et reste tracée dans le journal.</p>
          )}
          {edition ? (
            <form onSubmit={enregistrer} className="space-y-4 rounded-xl border border-slate-200 p-4">
              <p className="text-sm text-slate-700"><span className="font-semibold">{edition.etudiant.nom_complet}</span> · note actuelle : <NoteColoree valeur={edition.note.absence ? null : edition.note.valeur} /> {edition.note.absence && <span className="text-slate-500">(absent)</span>}</p>
              <div className="grid gap-4 sm:grid-cols-2">
                <FormInput label="Nouvelle note" name="valeur" type="number" min="0" max="20" step="0.25" required={!edition.absence} disabled={edition.absence} value={edition.valeur} onChange={(e) => setEdition({ ...edition, valeur: e.target.value })} />
                <label className="flex items-center gap-2 self-end pb-2 text-sm text-slate-700"><input type="checkbox" checked={edition.absence} onChange={(e) => setEdition({ ...edition, absence: e.target.checked })} className="h-4 w-4 text-indigo-600" /> Absent</label>
              </div>
              <FormInput label="Motif de la correction" name="motif" required minLength={5} maxLength={500} placeholder="Ex. : erreur de report de la copie" value={edition.motif} onChange={(e) => setEdition({ ...edition, motif: e.target.value })} />
              <div className="flex justify-end gap-2">
                <Button type="button" variant="secondary" onClick={() => setEdition(null)}>Annuler</Button>
                <Button type="submit" disabled={envoi}>Enregistrer la correction</Button>
              </div>
            </form>
          ) : (
            <DataTable
              data={lignes}
              emptyMessage="Aucune note validée pour cet examen."
              columns={[
                { key: 'matricule', label: 'Matricule' },
                { key: 'nom_complet', label: 'Étudiant' },
                { key: 'note', label: 'Note validée', render: (e) => (notes[e.id].absence ? <span className="text-slate-500">Absent</span> : <NoteColoree valeur={notes[e.id].valeur} />) },
              ]}
              actions={donnees.resultats_publies ? undefined : (e) => (
                <Button variant="secondary" onClick={() => setEdition({ etudiant: e, note: notes[e.id], valeur: notes[e.id].valeur ?? '', absence: Boolean(notes[e.id].absence), motif: '' })} aria-label={`Corriger la note de ${e.nom_complet}`}><Pencil className="h-4 w-4" /> Corriger</Button>
              )}
            />
          )}
        </div>
      )}
    </Modal>
  );
}

/** Sessions de délibération : préparation, validation, publication et PV. */
export function SessionsPage({ lectureSeule = false }) {
  const toast = useToast();
  const { user } = useAuth();
  const estAdmin = user?.role === 'administrateur';
  const [page, setPage] = useState(1);
  const [statut, setStatut] = useState('');
  const { items, meta, loading, error, reload } = useCollection('/sessions-deliberation', { page, per_page: 15, statut });
  const { items: filieres } = useCollection('/filieres', { per_page: 100 });
  const { items: semestres } = useCollection('/semestres', { per_page: 100 });
  const { items: annees } = useCollection('/annees-universitaires', { per_page: 100 });
  const { items: jurys } = useCollection('/jurys', { per_page: 100 });
  const [form, setForm] = useState(null);
  const [detail, setDetail] = useState(null);
  const [resultats, setResultats] = useState(null);
  const [confirmation, setConfirmation] = useState(null);
  const [envoi, setEnvoi] = useState(false);

  const action = async (url, message, apres) => {
    setEnvoi(true);
    try {
      const { data } = await api.post(url, {});
      toast.success(data.message || message);
      afterReload();
      if (apres) apres(data.data);
    } catch (e) { toast.error(e.messageApi); }
    finally { setEnvoi(false); }
  };
  const afterReload = () => { reload(); if (detail) { setDetail(null); setResultats(null); } };

  const creer = async (e) => {
    e.preventDefault();
    setEnvoi(true);
    try {
      await api.post('/sessions-deliberation', form);
      toast.success('Session créée et résultats préparés.');
      setForm(null); reload();
    } catch (err) { toast.error(err.messageApi); }
    finally { setEnvoi(false); }
  };

  const voirResultats = async (session) => {
    setDetail(session);
    setResultats(null);
    try {
      const { data } = await api.get(`/sessions-deliberation/${session.id}/resultats`, { params: { per_page: 200 } });
      setResultats(data.data.data || []);
    } catch (err) { toast.error(err.messageApi); }
  };

  // Réouverture (administration) d'une décision validée, avant publication, pour que le jury la corrige.
  const rouvrir = async (deliberation) => {
    setEnvoi(true);
    try {
      const { data } = await api.post(`/deliberations/${deliberation.id}/rouvrir`, {});
      toast.success(data.message || 'Décision rouverte.');
      reload();
      voirResultats(detail);
    } catch (err) { toast.error(err.messageApi); }
    finally { setEnvoi(false); }
  };

  const exporter = async (session, format) => {
    try {
      await downloadFile(`/exports/proces-verbal/${session.id}?format=${format}`, `proces-verbal-${session.id}.${format === 'xlsx' ? 'xlsx' : 'pdf'}`);
      toast.success('Document téléchargé.');
    } catch (err) { toast.error(err.messageApi); }
  };

  return (
    <>
      <PageHeader
        title={lectureSeule ? 'Sessions de délibération' : 'Gestion des délibérations'}
        subtitle="Préparez les décisions, validez-les puis publiez les résultats."
        actions={!lectureSeule && <Button onClick={() => setForm({ filiere_id: '', semestre_id: '', annee_universitaire_id: '', date_deliberation: new Date().toISOString().slice(0, 10), membres: [] })}><Gavel className="h-4 w-4" /> Nouvelle session</Button>}
      />
      <div className="mb-4 flex justify-end">
        <FilterSelect value={statut} onChange={setStatut} options={['brouillon', 'en_cours', 'valide', 'publie'].map((v) => ({ value: v, label: libelle(v) }))} placeholder="Tous les statuts" label="Statut" />
      </div>
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        {error ? <ErrorState message={error} onRetry={reload} /> : (
          <DataTable
            loading={loading}
            data={items}
            emptyMessage="Aucune session de délibération."
            columns={[
              { key: 'filiere', label: 'Filière', render: (s) => (<div><p className="font-medium text-slate-800">{s.filiere}</p><p className="text-xs text-slate-500">{s.semestre} · {s.annee_universitaire}</p></div>) },
              { key: 'date_deliberation', label: 'Date', render: (s) => formatDate(s.date_deliberation) },
              { key: 'deliberations_count', label: 'Étudiants' },
              { key: 'membres', label: 'Jurys', render: (s) => s.membres?.length || 0 },
              { key: 'statut', label: 'Statut', render: (s) => <StatusBadge value={s.statut} /> },
            ]}
            actions={(s) => (
              <>
                <button type="button" onClick={() => voirResultats(s)} title="Voir les résultats" aria-label="Voir les résultats" className="rounded-lg p-2 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600"><Eye className="h-4 w-4" /></button>
                <button type="button" onClick={() => exporter(s, 'pdf')} title="PV PDF" aria-label="PV PDF" className="rounded-lg p-2 text-slate-400 hover:bg-slate-100"><Download className="h-4 w-4" /></button>
                {!lectureSeule && s.statut !== 'publie' && (
                  <>
                    <button type="button" onClick={() => action(`/sessions-deliberation/${s.id}/preparer`, 'Session préparée.')} title="Préparer" aria-label="Préparer" disabled={envoi} className="rounded-lg p-2 text-slate-400 hover:bg-blue-50 hover:text-blue-600"><Play className="h-4 w-4" /></button>
                    <button type="button" onClick={() => action(`/sessions-deliberation/${s.id}/valider`, 'Décisions validées.')} title="Valider toutes les décisions" aria-label="Valider" disabled={envoi} className="rounded-lg p-2 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600"><CheckCircle2 className="h-4 w-4" /></button>
                    <button type="button" onClick={() => setConfirmation(s)} title="Publier" aria-label="Publier" disabled={envoi} className="rounded-lg p-2 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600"><Send className="h-4 w-4" /></button>
                  </>
                )}
              </>
            )}
          />
        )}
        {meta && <Pagination meta={meta} onChange={setPage} />}
      </section>

      <Modal open={Boolean(form)} onClose={() => setForm(null)} title="Nouvelle session de délibération" footer={<><Button variant="secondary" onClick={() => setForm(null)}>Annuler</Button><Button type="submit" form="form-session" disabled={envoi}>Créer la session</Button></>}>
        <form id="form-session" onSubmit={creer} className="grid gap-4 sm:grid-cols-2">
          <SelectInput label="Filière" name="filiere_id" required value={form?.filiere_id} onChange={(e) => setForm({ ...form, filiere_id: e.target.value })} options={filieres.map((f) => ({ value: f.id, label: f.nom }))} />
          <SelectInput label="Semestre" name="semestre_id" required value={form?.semestre_id} onChange={(e) => setForm({ ...form, semestre_id: e.target.value })} options={semestres.map((s) => ({ value: s.id, label: s.nom }))} />
          <SelectInput label="Année universitaire" name="annee_universitaire_id" required value={form?.annee_universitaire_id} onChange={(e) => setForm({ ...form, annee_universitaire_id: e.target.value })} options={annees.map((a) => ({ value: a.id, label: a.libelle }))} />
          <FormInput label="Date de délibération" name="date_deliberation" type="date" required value={form?.date_deliberation} onChange={(e) => setForm({ ...form, date_deliberation: e.target.value })} />
          <div className="sm:col-span-2">
            <p className="mb-2 text-sm font-medium text-slate-700">Membres du jury</p>
            <div className="grid gap-2 sm:grid-cols-2">
              {jurys.map((j) => (
                <label key={j.id} className="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-600">
                  <input type="checkbox" checked={form?.membres?.includes(j.id) || false} onChange={(e) => {
                    const membres = e.target.checked ? [...(form.membres || []), j.id] : (form.membres || []).filter((id) => id !== j.id);
                    setForm({ ...form, membres });
                  }} className="h-4 w-4 text-indigo-600" />
                  {j.nom_complet}
                </label>
              ))}
            </div>
          </div>
        </form>
      </Modal>

      <Modal open={Boolean(detail)} onClose={() => setDetail(null)} title={`Résultats — ${detail?.filiere} ${detail?.semestre || ''}`} size="xl">
        {!resultats ? <LoadingSpinner /> : resultats.length ? (
          <DataTable
            data={resultats}
            columns={[
              { key: 'matricule', label: 'Matricule' },
              { key: 'nom_complet', label: 'Étudiant' },
              { key: 'moyenne_generale', label: 'Moyenne', render: (d) => <NoteColoree valeur={d.moyenne_generale} suffixe="" /> },
              { key: 'mention', label: 'Mention', render: (d) => <MentionBadge mention={d.mention} /> },
              { key: 'decision_proposee', label: 'Proposée', render: (d) => <DecisionBadge value={d.decision_proposee} compensation={Boolean(d.resultat_snapshot?.compensation)} /> },
              { key: 'decision_finale', label: 'Finale', render: (d) => <DecisionBadge value={d.decision_finale} /> },
              { key: 'est_validee', label: 'Validée', render: (d) => <StatusBadge value={d.est_validee ? 'valide' : 'brouillon'} /> },
            ]}
            actions={estAdmin && detail?.statut !== 'publie' ? (d) => d.est_validee && (
              <button type="button" onClick={() => rouvrir(d)} disabled={envoi} title="Rouvrir la décision" aria-label={`Rouvrir la décision de ${d.nom_complet}`} className="rounded-lg p-2 text-slate-400 hover:bg-amber-50 hover:text-amber-600"><RotateCcw className="h-4 w-4" /></button>
            ) : undefined}
          />
        ) : <EmptyState title="Aucun résultat préparé" description="Cliquez sur « Préparer » pour générer les délibérations." />}
      </Modal>

      <ConfirmDialog
        open={Boolean(confirmation)}
        onClose={() => setConfirmation(null)}
        onConfirm={() => action(`/sessions-deliberation/${confirmation.id}/publier`, 'Résultats publiés.', () => setConfirmation(null))}
        loading={envoi}
        title="Publier les résultats"
        message="Toutes les décisions doivent être validées. Après publication, les résultats sont figés et visibles par les étudiants. Confirmez-vous ?"
        confirmLabel="Publier"
        tone="primary"
      />
    </>
  );
}

/** Consultation des résultats avec export individuel. */
export function ResultatsAdminPage() {
  const [params, setParams] = useState({ page: 1, per_page: 15 });
  const { items, meta, loading, error, reload } = useCollection('/resultats', params);
  const { items: filieres } = useCollection('/filieres', { per_page: 100 });
  const { items: sessions } = useCollection('/sessions-deliberation', { per_page: 100 });
  const toast = useToast();

  const telecharger = async (id, matricule) => {
    try {
      await downloadFile(`/exports/releve/${id}?format=pdf`, `releve-${matricule}.pdf`);
      toast.success('Relevé téléchargé.');
    } catch (e) { toast.error(e.messageApi); }
  };

  return (
    <>
      <PageHeader title="Résultats" subtitle="Consultez toutes les décisions et téléchargez les relevés." />
      <div className="mb-4 flex flex-wrap gap-3">
        <SearchInput value={params.q || ''} onChange={(q) => setParams({ ...params, q, page: 1 })} placeholder="Matricule ou nom…" className="w-full sm:w-64" />
        <FilterSelect value={params.filiere_id || ''} onChange={(filiere_id) => setParams({ ...params, filiere_id, page: 1 })} options={filieres.map((f) => ({ value: f.id, label: f.nom }))} placeholder="Toutes les filières" label="Filière" />
        <FilterSelect value={params.session_deliberation_id || ''} onChange={(session_deliberation_id) => setParams({ ...params, session_deliberation_id, page: 1 })} options={sessions.map((s) => ({ value: s.id, label: `${s.filiere} · ${s.semestre}` }))} placeholder="Toutes les sessions" label="Session" />
        <FilterSelect value={params.decision || ''} onChange={(decision) => setParams({ ...params, decision, page: 1 })} options={['admis', 'rattrapage', 'ajourne', 'incomplet'].map((v) => ({ value: v, label: libelle(v) }))} placeholder="Toutes les décisions" label="Décision" />
      </div>
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        {error ? <ErrorState message={error} onRetry={reload} /> : (
          <DataTable
            loading={loading}
            data={items}
            emptyMessage="Aucun résultat."
            columns={[
              { key: 'matricule', label: 'Matricule' },
              { key: 'nom_complet', label: 'Étudiant' },
              { key: 'session', label: 'Session', render: (d) => d.session ? `${d.session.filiere?.nom || ''} · ${d.session.semestre?.nom || ''}` : '—' },
              { key: 'moyenne_generale', label: 'Moyenne', render: (d) => <NoteColoree valeur={d.moyenne_generale} suffixe="" /> },
              { key: 'mention', label: 'Mention', render: (d) => <MentionBadge mention={d.mention} /> },
              { key: 'decision_finale', label: 'Décision', render: (d) => <DecisionBadge value={d.decision_finale} /> },
              { key: 'est_validee', label: 'Validation', render: (d) => <StatusBadge value={d.est_validee ? 'valide' : 'brouillon'} /> },
            ]}
            actions={(d) => <button type="button" onClick={() => telecharger(d.etudiant_id, d.matricule)} title="Télécharger le relevé" aria-label="Télécharger le relevé" className="rounded-lg p-2 text-slate-400 hover:bg-indigo-50 hover:text-indigo-600"><Download className="h-4 w-4" /></button>}
          />
        )}
        {meta && <Pagination meta={meta} onChange={(page) => setParams({ ...params, page })} />}
      </section>
    </>
  );
}

/** Rapports et exports globaux (aucun identifiant figé : tout vient de la base). */
export function RapportsPage() {
  const toast = useToast();
  const [sessionId, setSessionId] = useState('');
  const [etudiantId, setEtudiantId] = useState('');
  const { items: sessions, loading: chargeSessions, error: erreurSessions, reload: rechargeSessions } = useCollection('/sessions-deliberation', { per_page: 100 });
  const { items: resultats, loading: chargeResultats, error: erreurResultats, reload: rechargeResultats } = useCollection('/resultats', { per_page: 200 });
  const etudiants = Object.values(resultats.reduce((acc, d) => {
    acc[d.etudiant_id] = { id: d.etudiant_id, nom: `${d.matricule} — ${d.nom_complet}` };
    return acc;
  }, {}));

  const exporter = async (url, nom) => {
    try { await downloadFile(url, nom); toast.success('Document téléchargé.'); }
    catch (e) { toast.error(e.messageApi); }
  };

  const erreur = erreurSessions || erreurResultats;
  if (erreur) return <ErrorState message={erreur} onRetry={() => { rechargeSessions(); rechargeResultats(); }} />;
  if (chargeSessions || chargeResultats) return <LoadingSpinner />;

  return (
    <>
      <PageHeader title="Rapports et exports" subtitle="Générez les documents officiels à partir des données de la base." />
      <div className="grid gap-5 lg:grid-cols-2">
        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
          <div className="flex items-center gap-3"><FileBarChart className="h-6 w-6 text-indigo-600" /><h2 className="font-semibold text-slate-800">Procès-verbal de délibération</h2></div>
          <p className="mt-2 text-sm text-slate-500">Décisions proposées et finales d’une session, au format PDF ou Excel.</p>
          <SelectInput label="Session" value={sessionId} onChange={(e) => setSessionId(e.target.value)}
            options={[{ value: '', label: '— Sélectionnez une session —' }, ...sessions.map((s) => ({ value: s.id, label: `${s.filiere} · ${s.semestre} · ${s.annee_universitaire}` }))]} />
          <div className="mt-4 flex gap-2">
            <Button variant="secondary" disabled={!sessionId} onClick={() => exporter(`/exports/proces-verbal/${sessionId}?format=pdf`, `proces-verbal-${sessionId}.pdf`)}><Download className="h-4 w-4" /> PDF</Button>
            <Button variant="secondary" disabled={!sessionId} onClick={() => exporter(`/exports/proces-verbal/${sessionId}?format=xlsx`, `proces-verbal-${sessionId}.xlsx`)}><Download className="h-4 w-4" /> Excel</Button>
          </div>
        </section>

        <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
          <div className="flex items-center gap-3"><Download className="h-6 w-6 text-indigo-600" /><h2 className="font-semibold text-slate-800">Relevé de notes individuel</h2></div>
          <p className="mt-2 text-sm text-slate-500">Moyenne pondérée, mention et décision du jury pour un étudiant.</p>
          <SelectInput label="Étudiant" value={etudiantId} onChange={(e) => setEtudiantId(e.target.value)}
            options={[{ value: '', label: '— Sélectionnez un étudiant —' }, ...etudiants.map((e) => ({ value: e.id, label: e.nom }))]} />
          <div className="mt-4 flex gap-2">
            <Button variant="secondary" disabled={!etudiantId} onClick={() => exporter(`/exports/releve/${etudiantId}?format=pdf`, `releve-${etudiantId}.pdf`)}><Download className="h-4 w-4" /> PDF</Button>
            <Button variant="secondary" disabled={!etudiantId} onClick={() => exporter(`/exports/releve/${etudiantId}?format=xlsx`, `releve-${etudiantId}.xlsx`)}><Download className="h-4 w-4" /> Excel</Button>
          </div>
        </section>
      </div>
      <div className="mt-6 flex items-start gap-3 rounded-xl border border-indigo-100 bg-indigo-50 p-4 text-sm text-indigo-800">
        <Info className="mt-0.5 h-5 w-5 shrink-0" />
        <p>Chaque document est généré au moment du téléchargement : il reflète toujours les dernières notes et décisions enregistrées.</p>
      </div>
    </>
  );
}
