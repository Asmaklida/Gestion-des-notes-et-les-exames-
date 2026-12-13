import { useState } from 'react';
import {
  AlertCircle, CheckCircle2, Edit3, Eye, Play, Send, ShieldAlert,
} from 'lucide-react';
import { useNavigate } from 'react-router-dom';
import { EmptyState, ErrorState, LoadingSpinner } from '../../components/Feedback';
import { Button, ConfirmDialog, DataTable, FilterSelect, FormInput, Modal, PageHeader, SelectInput, StatusBadge, StatCard } from '../../components/Ui';
import { useToast } from '../../hooks/useToast';
import { useCollection } from '../../hooks/useApi';
import api from '../../lib/api';
import { DecisionBadge, MentionBadge, NoteColoree } from '../../components/Resultats';
import { formatDate, libelle, libelleDecisionProposee } from '../../lib/format';
import { SessionsPage } from '../admin/AdminPages';

export const JurySessionsPage = () => <SessionsPage />;

/** Liste filtrable de toutes les délibérations accessibles au jury. */
export function JuryResultatsPage() {
  const [params, setParams] = useState({ page: 1, per_page: 20 });
  const { items, loading, error, reload } = useCollection('/deliberations', params);
  return (
    <>
      <PageHeader title="Consultation des résultats" subtitle="Décisions proposées et finales, avec leur état de validation." />
      <div className="mb-4 flex flex-wrap gap-3">
        <FilterSelect value={params.session_deliberation_id || ''} onChange={(v) => setParams({ ...params, session_deliberation_id: v, page: 1 })} options={[]} placeholder="Toutes les sessions" label="Session" />
        <FilterSelect value={params.decision || ''} onChange={(decision) => setParams({ ...params, decision, page: 1 })} options={['admis', 'rattrapage', 'ajourne', 'incomplet'].map((v) => ({ value: v, label: libelle(v) }))} placeholder="Toutes les décisions" label="Décision" />
      </div>
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        {error ? <ErrorState message={error} onRetry={reload} /> : (
          <DataTable
            loading={loading}
            data={items}
            emptyMessage="Aucune délibération."
            columns={[
              { key: 'matricule', label: 'Matricule' },
              { key: 'nom_complet', label: 'Étudiant' },
              { key: 'moyenne_generale', label: 'Moyenne', render: (d) => <NoteColoree valeur={d.moyenne_generale} suffixe="" /> },
              { key: 'mention', label: 'Mention', render: (d) => <MentionBadge mention={d.mention} /> },
              { key: 'decision_proposee', label: 'Proposée', render: (d) => <DecisionBadge value={d.decision_proposee} compensation={Boolean(d.resultat_snapshot?.compensation)} /> },
              { key: 'decision_finale', label: 'Finale', render: (d) => <DecisionBadge value={d.decision_finale} /> },
              { key: 'est_validee', label: 'Validation', render: (d) => <StatusBadge value={d.est_validee ? 'valide' : 'brouillon'} /> },
            ]}
          />
        )}
      </section>
    </>
  );
}

/** Préparation : recalcule les propositions à partir des notes validées. */
export function PreparationPage() {
  const toast = useToast();
  const navigate = useNavigate();
  const { items: sessions, loading, error, reload } = useCollection('/sessions-deliberation', { per_page: 100 });
  const [selection, setSelection] = useState('');
  const [resultats, setResultats] = useState(null);
  const [envoi, setEnvoi] = useState(false);

  const chargerResultats = async (id) => {
    if (!id) { setResultats(null); return; }
    try {
      const { data } = await api.get(`/sessions-deliberation/${id}/resultats`, { params: { per_page: 200 } });
      setResultats(data.data.data || []);
    } catch (e) { toast.error(e.messageApi); }
  };

  const changer = async (id) => {
    setSelection(id);
    await chargerResultats(id);
  };

  const preparer = async () => {
    setEnvoi(true);
    try {
      const { data } = await api.post(`/sessions-deliberation/${selection}/preparer`, {});
      toast.success(data.message);
      await chargerResultats(selection);
      reload();
    } catch (e) { toast.error(e.messageApi); }
    finally { setEnvoi(false); }
  };

  const incomplets = resultats?.filter((d) => d.moyenne_generale === null).length || 0;

  return (
    <>
      <PageHeader title="Préparation des délibérations" subtitle="Recalculez les propositions à partir des notes validées." />
      <div className="grid gap-6 xl:grid-cols-3">
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card xl:col-span-2">
          <SelectInput label="Session à préparer" value={selection} onChange={(e) => changer(e.target.value)} options={[
            { value: '', label: '— Sélectionnez une session —' },
            ...sessions.filter((s) => s.statut !== 'publie').map((s) => ({ value: s.id, label: `${s.filiere} · ${s.semestre} · ${s.annee_universitaire} (${libelle(s.statut)})` })),
          ]} />
          {selection && <div className="mt-4"><Button onClick={preparer} disabled={envoi}><Play className="h-4 w-4" /> {envoi ? 'Préparation…' : 'Préparer / recalculer'}</Button></div>}
          {error && <ErrorState message={error} onRetry={reload} />}
          {loading && <LoadingSpinner />}
        </div>
        <div className="space-y-4">
          <StatCard label="Résultats préparés" value={resultats?.length ?? '—'} icon={Eye} />
          <StatCard label="Résultats incomplets" value={resultats ? incomplets : '—'} icon={AlertCircle} tone="amber" hint="Notes manquantes ou non validées" />
        </div>
      </div>

      {selection && (
        <section className="mt-6 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
          {resultats?.length ? (
            <DataTable data={resultats} columns={[
              { key: 'matricule', label: 'Matricule' },
              { key: 'nom_complet', label: 'Étudiant' },
              { key: 'moyenne_generale', label: 'Moyenne', render: (d) => <NoteColoree valeur={d.moyenne_generale} suffixe="" /> },
              { key: 'decision_proposee', label: 'Proposition', render: (d) => <DecisionBadge value={d.decision_proposee} compensation={Boolean(d.resultat_snapshot?.compensation)} /> },
              { key: 'est_validee', label: 'État', render: (d) => <StatusBadge value={d.est_validee ? 'valide' : 'brouillon'} /> },
            ]} />
          ) : <EmptyState title="Aucun résultat" description="Lancez la préparation pour générer les délibérations." />}
        </section>
      )}
      <div className="mt-4 flex justify-end"><Button variant="secondary" onClick={() => navigate('/jury/validation')}>Passer à la validation →</Button></div>
    </>
  );
}

/** Validation : modification justifiée puis validation individuelle ou en lot. */
export function ValidationPage() {
  const toast = useToast();
  const { items: sessions } = useCollection('/sessions-deliberation', { per_page: 100 });
  const [selection, setSelection] = useState('');
  const [resultats, setResultats] = useState([]);
  const [edition, setEdition] = useState(null);
  const [form, setForm] = useState({ decision_finale: '', justification: '' });
  const [envoi, setEnvoi] = useState(false);
  const [confirmation, setConfirmation] = useState(false);

  const charger = async (id) => {
    if (!id) { setResultats([]); return; }
    try {
      const { data } = await api.get(`/sessions-deliberation/${id}/resultats`, { params: { per_page: 200 } });
      setResultats(data.data.data || []);
    } catch (e) { toast.error(e.messageApi); }
  };

  const modifier = (d) => {
    setEdition(d);
    setForm({ decision_finale: d.decision_finale || d.decision_proposee || 'admis', justification: d.justification || '' });
  };

  const enregistrer = async (e) => {
    e.preventDefault();
    setEnvoi(true);
    try {
      const { data } = await api.put(`/deliberations/${edition.id}`, form);
      setResultats((liste) => liste.map((d) => (d.id === edition.id ? data.data : d)));
      toast.success('Décision mise à jour.');
      setEdition(null);
    } catch (err) { toast.error(err.messageApi); }
    finally { setEnvoi(false); }
  };

  const validerUn = async (d) => {
    setEnvoi(true);
    try {
      const { data } = await api.post(`/deliberations/${d.id}/valider`, {});
      setResultats((liste) => liste.map((item) => (item.id === d.id ? data.data : item)));
      toast.success('Décision validée.');
    } catch (e) { toast.error(e.messageApi); }
    finally { setEnvoi(false); }
  };

  const validerTous = async () => {
    setEnvoi(true);
    try {
      const { data } = await api.post(`/sessions-deliberation/${selection}/valider`, {});
      toast.success(data.message);
      setConfirmation(false);
      await charger(selection);
    } catch (e) { toast.error(e.messageApi); }
    finally { setEnvoi(false); }
  };

  const validees = resultats.filter((d) => d.est_validee).length;

  return (
    <>
      <PageHeader title="Validation des décisions" subtitle="Modifiez une décision avec justification, puis validez-la." />
      <div className="mb-6 grid gap-4 md:grid-cols-3">
        <div className="md:col-span-2">
          <SelectInput label="Session" value={selection} onChange={(e) => { setSelection(e.target.value); charger(e.target.value); }} options={[
            { value: '', label: '— Sélectionnez une session —' },
            ...sessions.filter((s) => s.statut !== 'publie').map((s) => ({ value: s.id, label: `${s.filiere} · ${s.semestre} · ${s.annee_universitaire}` })),
          ]} />
        </div>
        <div className="flex items-end gap-2">
          <Button variant="success" disabled={!selection || envoi} onClick={() => setConfirmation(true)} className="flex-1"><CheckCircle2 className="h-4 w-4" /> Valider tout</Button>
        </div>
      </div>
      {selection && (
        <>
          <div className="mb-4 grid gap-4 sm:grid-cols-3">
            <StatCard label="Décisions" value={resultats.length} />
            <StatCard label="Validées" value={validees} tone="green" />
            <StatCard label="En attente" value={resultats.length - validees} tone="amber" />
          </div>
          <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
            <DataTable
              data={resultats}
              emptyMessage="Aucune décision. Préparez d’abord la session."
              columns={[
                { key: 'matricule', label: 'Matricule' },
                { key: 'nom_complet', label: 'Étudiant' },
                { key: 'moyenne_generale', label: 'Moyenne', render: (d) => <NoteColoree valeur={d.moyenne_generale} suffixe="" /> },
                { key: 'decision_proposee', label: 'Proposée', render: (d) => <DecisionBadge value={d.decision_proposee} compensation={Boolean(d.resultat_snapshot?.compensation)} /> },
                { key: 'decision_finale', label: 'Finale', render: (d) => <DecisionBadge value={d.decision_finale} /> },
                { key: 'justification', label: 'Justification', render: (d) => d.justification || '—' },
                { key: 'est_validee', label: 'État', render: (d) => <StatusBadge value={d.est_validee ? 'valide' : 'brouillon'} /> },
              ]}
              actions={(d) => (
                <>
                  {!d.est_validee && d.decision_proposee !== 'incomplet' && (
                    <>
                      <button type="button" onClick={() => modifier(d)} title="Modifier la décision" aria-label="Modifier la décision" className="rounded-lg p-2 text-slate-400 hover:bg-amber-50 hover:text-amber-600"><Edit3 className="h-4 w-4" /></button>
                      <button type="button" onClick={() => validerUn(d)} title="Valider" aria-label="Valider" className="rounded-lg p-2 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600"><CheckCircle2 className="h-4 w-4" /></button>
                    </>
                  )}
                  {d.decision_proposee === 'incomplet' && <span title="Résultat incomplet"><ShieldAlert className="h-4 w-4 text-amber-500" /></span>}
                </>
              )}
            />
          </section>
        </>
      )}

      <Modal open={Boolean(edition)} onClose={() => setEdition(null)} title={`Décision — ${edition?.nom_complet || ''}`} size="md"
        footer={<><Button variant="secondary" onClick={() => setEdition(null)}>Annuler</Button><Button type="submit" form="form-decision" disabled={envoi}>Enregistrer</Button></>}>
        <form id="form-decision" onSubmit={enregistrer} className="space-y-4">
          <div className="rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
            Moyenne : <NoteColoree valeur={edition?.moyenne_generale} /> · Décision proposée : <strong>{libelleDecisionProposee(edition)}</strong>
          </div>
          <SelectInput label="Décision finale" value={form.decision_finale} onChange={(e) => setForm({ ...form, decision_finale: e.target.value })} options={[
            { value: 'admis', label: 'Admis' }, { value: 'rattrapage', label: 'Rattrapage' }, { value: 'ajourne', label: 'Ajourné' },
          ]} />
          {form.decision_finale !== edition?.decision_proposee && (
            <FormInput label="Justification (obligatoire en cas d’écart)" name="justification" value={form.justification} onChange={(e) => setForm({ ...form, justification: e.target.value })} required className="sm:col-span-2" />
          )}
        </form>
      </Modal>

      <ConfirmDialog open={confirmation} onClose={() => setConfirmation(false)} onConfirm={validerTous} loading={envoi}
        title="Valider toutes les décisions" message="Les résultats incomplets seront ignorés. Les décisions validées deviendront figées jusqu’à une éventuelle réouverture par l’administrateur."
        confirmLabel="Tout valider" tone="primary" />
    </>
  );
}

/** Publication finale des sessions. */
export function PublicationPage() {
  const toast = useToast();
  const { items: sessions, loading, error, reload } = useCollection('/sessions-deliberation', { per_page: 100 });
  const [confirmation, setConfirmation] = useState(null);
  const [envoi, setEnvoi] = useState(false);

  const publier = async () => {
    setEnvoi(true);
    try {
      const { data } = await api.post(`/sessions-deliberation/${confirmation.id}/publier`, {});
      toast.success(data.message);
      setConfirmation(null);
      reload();
    } catch (e) { toast.error(e.messageApi); }
    finally { setEnvoi(false); }
  };

  return (
    <>
      <PageHeader title="Publication des résultats" subtitle="Une fois publiés, les résultats sont figés et visibles par les étudiants." />
      {error ? <ErrorState message={error} onRetry={reload} /> : loading ? <LoadingSpinner /> : (
        <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
          {sessions.map((s) => (
            <div key={s.id} className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
              <div className="flex items-start justify-between">
                <div><h2 className="font-semibold text-slate-800">{s.filiere} · {s.semestre}</h2><p className="text-xs text-slate-500">{s.annee_universitaire}</p></div>
                <StatusBadge value={s.statut} />
              </div>
              <div className="mt-4 space-y-2 text-sm text-slate-600">
                <p><span className="text-slate-500">Date :</span> {formatDate(s.date_deliberation)}</p>
                <p><span className="text-slate-500">Décisions :</span> {s.deliberations_count ?? '—'}</p>
                <p><span className="text-slate-500">Jurys :</span> {s.membres?.length || 0}</p>
              </div>
              <div className="mt-5 border-t border-slate-100 pt-4">
                {s.statut === 'publie' ? (
                  <p className="text-sm text-emerald-700"><CheckCircle2 className="mr-1 inline h-4 w-4" /> Publiée le {formatDate(s.published_at)}</p>
                ) : (
                  <Button variant="success" onClick={() => setConfirmation(s)} disabled={envoi}><Send className="h-4 w-4" /> Publier</Button>
                )}
              </div>
            </div>
          ))}
          {!sessions.length && <div className="md:col-span-3 rounded-xl border border-slate-200 bg-white"><EmptyState title="Aucune session" /></div>}
        </div>
      )}
      <ConfirmDialog open={Boolean(confirmation)} onClose={() => setConfirmation(null)} onConfirm={publier} loading={envoi}
        title="Publier les résultats" message={`Confirmez-vous la publication de la session « ${confirmation?.filiere} · ${confirmation?.semestre} » ? Toutes les décisions doivent être validées.`}
        confirmLabel="Publier" tone="primary" />
    </>
  );
}
