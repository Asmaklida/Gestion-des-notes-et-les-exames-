import { useState } from 'react';
import {
  AlertCircle, Download, FileDown, FileText, Scale,
} from 'lucide-react';
import { AreaChartCard, BarChartCard } from '../../components/Charts';
import { ErrorState, LoadingSpinner } from '../../components/Feedback';
import { Button, DataTable, FilterSelect, PageHeader, StatusBadge } from '../../components/Ui';
import { useToast } from '../../hooks/useToast';
import { useApi, useCollection } from '../../hooks/useApi';
import { downloadFile } from '../../lib/api';
import { ETABLISSEMENT } from '../../lib/etablissement';
import { DecisionBadge, FriseParcours, JaugeMoyenne, MentionBadge, NoteColoree } from '../../components/Resultats';
import { formatDate, formatNote, libelle, libelleEpreuve } from '../../lib/format';
import { ReclamerModal } from '../ReclamationsPages';

function ResultatIndisponible({ message }) {
  return (
    <div className="flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800">
      <AlertCircle className="mt-0.5 h-5 w-5 shrink-0" />
      <div>
        <p className="font-medium">Résultats non disponibles</p>
        <p className="mt-1">{message || 'Les résultats ne sont pas encore publiés pour votre semestre.'}</p>
      </div>
    </div>
  );
}

// Liste des semestres publiés de l’étudiant ; « vide » = le dernier semestre.
function SelecteurSemestre({ historique, value, onChange }) {
  if (!historique || historique.length < 2) return null;
  return (
    <FilterSelect
      value={value}
      onChange={onChange}
      label="Semestre"
      placeholder="Dernier semestre publié"
      options={historique.map((h) => ({
        value: String(h.session_id),
        label: `${h.semestre} · ${h.annee_universitaire}${h.compensation ? ' (compensé)' : ''}`,
      }))}
    />
  );
}

function useMesResultats() {
  const [sessionId, setSessionId] = useState('');
  const api = useApi('/resultats/mes-resultats', sessionId ? { session_id: sessionId } : null);
  return { ...api, sessionId, setSessionId };
}

/** Résultat recalculé après une réclamation acceptée (correction d'une note publiée). */
function Rectifications({ rectifications }) {
  if (!rectifications?.length) return null;
  return (
    <div className="mt-6 space-y-1 rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
      {rectifications.map((r) => (
        <p key={r.le}>
          <strong>Résultat rectifié le {formatDate(r.le)}</strong> après une réclamation acceptée : moyenne {formatNote(r.ancienne_moyenne)} → <strong>{formatNote(r.nouvelle_moyenne)}</strong>
          {r.ancienne_decision !== r.nouvelle_decision && <>, décision {libelle(r.ancienne_decision)} → <strong>{libelle(r.nouvelle_decision)}</strong></>}.
        </p>
      ))}
    </div>
  );
}

function NoteCompensation({ compensation }) {
  if (!compensation) return null;
  return (
    <div className="mt-6 flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50 p-5 text-sm text-sky-900">
      <Scale className="mt-0.5 h-5 w-5 shrink-0" />
      <p>
        <strong>Semestre validé par compensation</strong> avec le {compensation.semestre}
        {' '}(moyenne {formatNote(compensation.moyenne_semestre)}) : la moyenne annuelle est de
        {' '}<strong>{formatNote(compensation.moyenne_annuelle)} / 20</strong> et aucun module n’est sous la note éliminatoire.
      </p>
    </div>
  );
}

const MODES_ANNEE = {
  normale: 'Année validée',
  compensation: 'Année validée par compensation',
  jury: 'Année validée par décision du jury',
};

/** En-tête de « Mes résultats » : jauge de la moyenne, mention, décision et modules. */
function SyntheseResultat({ data }) {
  const donnees = data.donnees || {};
  const total = donnees.modules?.length || 0;
  return (
    <section className="flex flex-col gap-6 rounded-xl border border-slate-200 bg-white p-5 shadow-card sm:flex-row sm:items-center">
      <div className="flex items-center gap-5">
        <JaugeMoyenne valeur={donnees.moyenne_generale} />
        <div>
          <p className="text-xs font-medium uppercase tracking-wide text-slate-500">Moyenne générale</p>
          <p className="mt-1 text-sm text-slate-600">{data.inscription?.semestre} · {data.inscription?.annee_universitaire}</p>
        </div>
      </div>
      <dl className="grid flex-1 gap-4 sm:grid-cols-3 sm:border-l sm:border-slate-100 sm:pl-6">
        <div>
          <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">Mention</dt>
          <dd className="mt-2"><MentionBadge mention={data.mention} /></dd>
        </div>
        <div>
          <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">Décision du jury</dt>
          <dd className="mt-2"><DecisionBadge value={data.decision_finale} compensation={Boolean(data.compensation)} vide="En attente" /></dd>
        </div>
        <div>
          <dt className="text-xs font-medium uppercase tracking-wide text-slate-500">{data.compensation ? 'Modules acquis par compensation' : 'Modules validés'}</dt>
          <dd className="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{data.compensation ? total : donnees.module_valides || 0} / {total}</dd>
        </div>
      </dl>
    </section>
  );
}

function ResultatAnnuel({ annuel }) {
  if (!annuel) return null;
  return (
    <section className="mt-6 rounded-xl border border-slate-200 bg-white p-5 shadow-card">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="font-semibold text-slate-800">Résultat de l’année {annuel.annee_universitaire}</h2>
        <span className={`rounded-full px-3 py-1 text-xs font-semibold ${annuel.valide ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'}`}>
          {annuel.valide ? MODES_ANNEE[annuel.mode] : 'Année non validée'}
        </span>
      </div>
      <div className="mt-4 grid gap-3 sm:grid-cols-3">
        {annuel.semestres.map((s) => (
          <div key={s.semestre} className="rounded-lg bg-slate-50 p-3">
            <p className="text-xs text-slate-500">{s.semestre}</p>
            <p className="text-lg"><NoteColoree valeur={s.moyenne} /></p>
            <div className="mt-1"><DecisionBadge value={s.decision_finale} /></div>
          </div>
        ))}
        <div className="rounded-lg bg-indigo-50 p-3">
          <p className="text-xs text-indigo-600">Moyenne annuelle</p>
          <p className="text-lg"><NoteColoree valeur={annuel.moyenne_annuelle} /></p>
        </div>
      </div>
    </section>
  );
}

export function ExamensEtudiantPage() {
  const [statut, setStatut] = useState('');
  const { items, loading, error, reload } = useCollection('/examens', statut ? { statut } : null);
  return (
    <>
      <PageHeader title="Mes examens" subtitle="Examens programmés pour votre filière et votre semestre."
        actions={<FilterSelect value={statut} onChange={setStatut} options={['programme', 'en_cours', 'termine'].map((v) => ({ value: v, label: libelle(v) }))} placeholder="Tous les statuts" label="Statut" />} />
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        {error ? <ErrorState message={error} onRetry={reload} /> : (
          <DataTable
            loading={loading}
            data={items}
            emptyMessage="Aucun examen disponible."
            columns={[
              { key: 'module', label: 'Module', render: (e) => (<div><p className="font-medium text-slate-800">{e.module}</p><p className="text-xs text-slate-500">{e.filiere}</p></div>) },
              { key: 'date_examen', label: 'Date', render: (e) => formatDate(e.date_examen) },
              { key: 'heure_debut', label: 'Heure' },
              { key: 'duree', label: 'Durée', render: (e) => e.duree ? `${e.duree} min` : '—' },
              { key: 'salle', label: 'Salle' },
              { key: 'type', label: 'Type', render: (e) => libelle(e.type) },
              { key: 'statut', label: 'Statut', render: (e) => <StatusBadge value={e.statut} /> },
            ]}
          />
        )}
      </section>
    </>
  );
}

export function NotesEtudiantPage() {
  const { items, loading, error, reload } = useCollection('/notes', { per_page: 100 });
  const [contestee, setContestee] = useState(null);
  const { data: resultat } = useApi('/resultats/mes-resultats');
  if (error) return <ErrorState message={error} onRetry={reload} />;
  return (
    <>
      <PageHeader title="Mes notes" subtitle="Notes validées et publiées par le jury." />
      {resultat && !resultat.disponible && <div className="mb-6"><ResultatIndisponible message={resultat.message} /></div>}
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        {loading ? <LoadingSpinner /> : (
          <DataTable
            data={items}
            emptyMessage="Aucune note publiée pour le moment."
            columns={[
              { key: 'examen', label: 'Module', render: (n) => (<div><p className="font-medium text-slate-800">{n.examen}</p><p className="text-xs text-slate-500">{libelleEpreuve(n)}</p></div>) },
              { key: 'valeur', label: 'Note', render: (n) => <NoteColoree valeur={n.valeur} absence={n.absence} /> },
              { key: 'commentaire', label: 'Observation' },
              { key: 'validated_at', label: 'Validée le', render: (n) => formatDate(n.validated_at) },
              {
                key: 'reclamation', label: 'Réclamation', render: (n) => (n.reclamation
                  ? <StatusBadge value={n.reclamation.statut}>{libelle(n.reclamation.statut)}</StatusBadge>
                  : <Button variant="secondary" className="px-2.5 py-1 text-xs" onClick={() => setContestee(n)}>Contester</Button>),
              },
            ]}
          />
        )}
      </section>
      <ReclamerModal note={contestee} onClose={() => setContestee(null)} onEnvoyee={() => { setContestee(null); reload(); }} />
    </>
  );
}

export function ResultatsEtudiantPage() {
  const { data, loading, error, reload, sessionId, setSessionId } = useMesResultats();
  if (loading) return <LoadingSpinner />;
  if (error) return <ErrorState message={error} onRetry={reload} />;
  const selecteur = <SelecteurSemestre historique={data?.historique} value={sessionId} onChange={setSessionId} />;
  if (!data?.disponible) return <><PageHeader title="Mes résultats" actions={selecteur} /><ResultatIndisponible message={data?.message} /></>;

  const donnees = data.donnees || {};
  return (
    <>
      <PageHeader title="Mes résultats" subtitle={`${data.inscription?.filiere} · ${data.inscription?.semestre} · ${data.inscription?.annee_universitaire}`} actions={selecteur} />
      <SyntheseResultat data={data} />
      <Rectifications rectifications={data.rectifications} />
      {data.historique?.length > 0 && (
        <div className="mt-6">
          <FriseParcours historique={data.historique} bilans={data.bilans_annuels} sessionActive={data.session_id} onChoisir={setSessionId} />
        </div>
      )}

      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
          <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Détail par module</h2></div>
          <DataTable
            data={donnees.modules || []}
            columns={[
              { key: 'code', label: 'Code' },
              { key: 'nom', label: 'Module' },
              { key: 'coefficient', label: 'Coef.' },
              { key: 'moyenne', label: 'Moyenne', render: (m) => <NoteColoree valeur={m.moyenne} suffixe="" /> },
              { key: 'complet', label: 'État', render: (m) => <StatusBadge value={m.complet ? 'valide' : 'incomplet'} /> },
            ]}
          />
        </section>
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
          <h2 className="mb-4 font-semibold text-slate-800">Performances</h2>
          <AreaChartCard data={(donnees.modules || []).map((m) => ({ module: m.code, moyenne: m.moyenne }))} xKey="module" yKey="moyenne" />
          <BarChartCard data={(donnees.modules || []).map((m) => ({ module: m.code, moyenne: m.moyenne }))} xKey="module" yKey="moyenne" label="Moyenne /20" height={200} />
        </div>
      </div>

      <div className="mt-6 rounded-xl border border-indigo-200 bg-indigo-50 p-5">
        <p className="text-sm font-medium text-indigo-900">Décision finale du jury : {data.decision_finale ? libelle(data.decision_finale) : 'En attente'}</p>
        {data.observation && <p className="mt-1 text-sm text-indigo-800">Observation : {data.observation}</p>}
        <p className="mt-2 text-xs text-indigo-600">Résultats publiés le {formatDate(data.published_at)} · Moyenne calculée sur {donnees.modules?.length || 0} module(s) pondéré(s).</p>
      </div>
      <NoteCompensation compensation={data.compensation} />
      <ResultatAnnuel annuel={data.annuel} />
    </>
  );
}

export function RelevePage() {
  const toast = useToast();
  const { data, loading, error, reload, sessionId, setSessionId } = useMesResultats();
  const { data: profil } = useApi('/me');

  const telecharger = async (format) => {
    if (!profil?.etudiant_id) { toast.error('Profil étudiant introuvable.'); return; }
    const session = sessionId ? `&session_id=${sessionId}` : '';
    try {
      await downloadFile(`/exports/releve/${profil.etudiant_id}?format=${format}${session}`,`releve-${format}.${format === 'xlsx' ? 'xlsx' : 'pdf'}`);
      toast.success('Relevé téléchargé.');
    } catch (e) { toast.error(e.messageApi); }
  };

  if (loading) return <LoadingSpinner />;
  if (error) return <ErrorState message={error} onRetry={reload} />;

  // Le téléchargement a besoin de l’identifiant étudiant (chargé via /me) :
  // tant qu’il n’est pas arrivé, les boutons restent inactifs.
  const telechargeable = Boolean(data?.disponible && profil?.etudiant_id);

  return (
    <>
      <PageHeader title="Relevé de notes" subtitle="Document officiel généré à partir de vos résultats publiés."
        actions={<>
          <SelecteurSemestre historique={data?.historique} value={sessionId} onChange={setSessionId} />
          <Button onClick={() => telecharger('pdf')} disabled={!telechargeable}><FileDown className="h-4 w-4" /> PDF</Button>
          <Button variant="secondary" onClick={() => telecharger('xlsx')} disabled={!telechargeable}><Download className="h-4 w-4" /> Excel</Button>
        </>} />
      {!data?.disponible ? <ResultatIndisponible message={data?.message} /> : (
        <div className="mx-auto max-w-3xl rounded-xl border border-slate-200 bg-white p-8 shadow-card">
          <div className="border-b-2 border-indigo-900 pb-5 text-center">
            <p className="text-sm uppercase tracking-wide text-slate-500">{ETABLISSEMENT.nom}</p>
            <h2 className="mt-2 text-xl font-semibold text-indigo-900">Relevé de notes</h2>
            <p className="text-sm text-slate-500">{data.inscription?.annee_universitaire} · {data.inscription?.semestre}</p>
          </div>
          <div className="my-6 grid gap-2 text-sm sm:grid-cols-2">
            <p><span className="text-slate-500">Nom et prénom :</span> <strong>{data.donnees?.prenom} {data.donnees?.nom}</strong></p>
            <p><span className="text-slate-500">Matricule :</span> <strong>{data.donnees?.matricule}</strong></p>
            <p><span className="text-slate-500">Filière :</span> <strong>{data.inscription?.filiere}</strong></p>
          </div>
          <DataTable data={data.donnees?.modules || []} columns={[
            { key: 'nom', label: 'Module' },
            { key: 'code', label: 'Code' },
            { key: 'coefficient', label: 'Coef.' },
            { key: 'moyenne', label: '/20', render: (m) => <NoteColoree valeur={m.moyenne} suffixe="" /> },
          ]} />
          <div className="mt-6 space-y-2 rounded-lg bg-slate-50 p-4 text-sm">
            <p><span className="text-slate-500">Moyenne générale pondérée :</span> <NoteColoree valeur={data.donnees?.moyenne_generale} className="text-lg" /></p>
            <p className="flex items-center gap-2"><span className="text-slate-500">Mention :</span> <MentionBadge mention={data.mention} /></p>
            <p className="flex items-center gap-2"><span className="text-slate-500">Décision du jury :</span> <DecisionBadge value={data.decision_finale} compensation={Boolean(data.compensation)} vide="En attente" /></p>
            {data.compensation && (
              <p><span className="text-slate-500">Validé par compensation :</span> <strong>avec le {data.compensation.semestre} (moyenne annuelle {formatNote(data.compensation.moyenne_annuelle)})</strong></p>
            )}
            {data.annuel && (
              <p><span className="text-slate-500">Année {data.annuel.annee_universitaire} :</span> <strong>{data.annuel.valide ? MODES_ANNEE[data.annuel.mode] : 'Année non validée'} — moyenne annuelle {formatNote(data.annuel.moyenne_annuelle)} / 20</strong></p>
            )}
          </div>
          <p className="mt-8 border-t border-slate-200 pt-4 text-center text-xs text-slate-500">
            <FileText className="mr-1 inline h-3.5 w-3.5" /> Document officiel généré automatiquement — toute modification manuelle est sans valeur.
          </p>
        </div>
      )}
    </>
  );
}
