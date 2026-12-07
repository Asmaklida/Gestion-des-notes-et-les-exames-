import { useState } from 'react';
import {
  AlertCircle, Award, BookOpen, Download, FileDown, FileText, GraduationCap, TrendingUp,
} from 'lucide-react';
import { AreaChartCard, BarChartCard } from '../../components/Charts';
import { ErrorState, LoadingSpinner } from '../../components/Feedback';
import { Button, DataTable, FilterSelect, PageHeader, StatCard, StatusBadge } from '../../components/Ui';
import { useToast } from '../../hooks/useToast';
import { useApi, useCollection } from '../../hooks/useApi';
import { downloadFile } from '../../lib/api';
import { ETABLISSEMENT } from '../../lib/etablissement';
import { formatDate, formatNote, libelle } from '../../lib/format';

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
              { key: 'examen', label: 'Module' },
              { key: 'valeur', label: 'Note', render: (n) => n.absence ? <span className="font-medium text-amber-600">Absence</span> : <span className="font-semibold text-slate-800">{formatNote(n.valeur)} / 20</span> },
              { key: 'commentaire', label: 'Observation' },
              { key: 'validated_at', label: 'Validée le', render: (n) => formatDate(n.validated_at) },
            ]}
          />
        )}
      </section>
    </>
  );
}

export function ResultatsEtudiantPage() {
  const { data, loading, error, reload } = useApi('/resultats/mes-resultats');
  if (loading) return <LoadingSpinner />;
  if (error) return <ErrorState message={error} onRetry={reload} />;
  if (!data?.disponible) return <><PageHeader title="Mes résultats" /><ResultatIndisponible message={data?.message} /></>;

  const donnees = data.donnees || {};
  return (
    <>
      <PageHeader title="Mes résultats" subtitle={`${data.inscription?.filiere} · ${data.inscription?.semestre} · ${data.inscription?.annee_universitaire}`} />
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label="Moyenne générale" value={formatNote(donnees.moyenne_generale)} icon={TrendingUp} tone="green" />
        <StatCard label="Mention" value={data.mention || '—'} icon={Award} tone="blue" />
        <StatCard label="Modules validés" value={`${donnees.module_valides || 0} / ${donnees.modules?.length || 0}`} icon={BookOpen} />
        <StatCard label="Décision du jury" value={data.decision_finale ? libelle(data.decision_finale) : 'En attente'} icon={GraduationCap} tone="amber" />
      </div>

      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
          <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Détail par module</h2></div>
          <DataTable
            data={donnees.modules || []}
            columns={[
              { key: 'code', label: 'Code' },
              { key: 'nom', label: 'Module' },
              { key: 'coefficient', label: 'Coef.' },
              { key: 'moyenne', label: 'Moyenne', render: (m) => formatNote(m.moyenne) },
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
    </>
  );
}

export function RelevePage() {
  const toast = useToast();
  const { data, loading, error, reload } = useApi('/resultats/mes-resultats');
  const { data: profil } = useApi('/me');

  const telecharger = async (format) => {
    if (!profil?.etudiant_id) { toast.error('Profil étudiant introuvable.'); return; }
    try {
      await downloadFile(`/exports/releve/${profil.etudiant_id}?format=${format}`, `releve-${format}.${format === 'xlsx' ? 'xlsx' : 'pdf'}`);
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
            { key: 'moyenne', label: '/20', render: (m) => formatNote(m.moyenne) },
          ]} />
          <div className="mt-6 space-y-2 rounded-lg bg-slate-50 p-4 text-sm">
            <p><span className="text-slate-500">Moyenne générale pondérée :</span> <strong className="text-lg">{formatNote(data.donnees?.moyenne_generale)} / 20</strong></p>
            <p><span className="text-slate-500">Mention :</span> <strong>{data.mention}</strong></p>
            <p><span className="text-slate-500">Décision du jury :</span> <strong>{data.decision_finale ? libelle(data.decision_finale) : 'En attente'}</strong></p>
          </div>
          <p className="mt-8 border-t border-slate-200 pt-4 text-center text-xs text-slate-400">
            <FileText className="mr-1 inline h-3.5 w-3.5" /> Document officiel généré automatiquement — toute modification manuelle est sans valeur.
          </p>
        </div>
      )}
    </>
  );
}
