import { useState } from 'react';
import { CheckCircle2, Clock, MessageSquareWarning, XCircle } from 'lucide-react';
import { EmptyState, ErrorState, LoadingSpinner } from '../components/Feedback';
import { Button, FilterSelect, FormInput, Modal, PageHeader, Pagination, SearchInput, StatusBadge } from '../components/Ui';
import { NoteColoree } from '../components/Resultats';
import { useCollection, useDebounced } from '../hooks/useApi';
import { useToast } from '../hooks/useToast';
import api from '../lib/api';
import { formatDate, libelle, libelleEpreuve } from '../lib/format';

const STATUTS = [
  { value: 'en_attente', label: 'En attente' },
  { value: 'acceptee', label: 'Acceptée' },
  { value: 'rejetee', label: 'Rejetée' },
];

const quand = (date) => (date ? new Date(date).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' }) : '—');
const fixe = (v) => (v === null || v === undefined ? '—' : Number(v).toFixed(2));
const epreuve = (r) => `${r.code_module} ${r.module} · ${libelleEpreuve(r)} du ${formatDate(r.date_examen)}`;

function ChampTexte({ id, label, value, onChange, aide, minLength }) {
  return (
    <label htmlFor={id} className="block">
      <span className="mb-1.5 block text-sm font-medium text-slate-700">{label}</span>
      <textarea id={id} rows={4} value={value} onChange={(e) => onChange(e.target.value)} required minLength={minLength} maxLength={1000}
        className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" />
      {aide && <span className="mt-1 block text-xs text-slate-500">{aide}</span>}
    </label>
  );
}

/** Fenêtre de l'étudiant : contester une note publiée. */
export function ReclamerModal({ note, onClose, onEnvoyee }) {
  const toast = useToast();
  const [motif, setMotif] = useState('');
  const [envoi, setEnvoi] = useState(false);

  const envoyer = async (e) => {
    e.preventDefault();
    setEnvoi(true);
    try {
      const { data } = await api.post('/reclamations', { note_id: note.id, motif });
      toast.success(data.message);
      setMotif('');
      onEnvoyee();
    } catch (err) { toast.error(err.messageApi); }
    finally { setEnvoi(false); }
  };

  return (
    <Modal open={Boolean(note)} onClose={onClose} title="Contester une note" size="md"
      footer={<><Button variant="secondary" onClick={onClose}>Annuler</Button><Button type="submit" form="form-reclamation" disabled={envoi}>Envoyer la réclamation</Button></>}>
      <form id="form-reclamation" onSubmit={envoyer} className="space-y-4">
        <div className="rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
          {note?.examen} · {libelleEpreuve(note)} : <NoteColoree valeur={note?.valeur} absence={note?.absence} />
        </div>
        <ChampTexte id="motif-reclamation" label="Motif" value={motif} onChange={setMotif} minLength={15}
          aide="Expliquez précisément ce qui vous semble erroné (15 caractères minimum). Une seule réclamation par note." />
      </form>
    </Modal>
  );
}

/** Ancienne → nouvelle note, et rectification du résultat publié s'il y en a une. */
function Issue({ r }) {
  if (r.statut === 'en_attente') {
    return (
      <p className="inline-flex items-center gap-2 self-start justify-self-start rounded-lg border border-dashed border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800">
        <Clock className="h-4 w-4 shrink-0" /> En attente de réponse
      </p>
    );
  }
  const acceptee = r.statut === 'acceptee';
  return (
    <div className={`space-y-1 rounded-lg border-l-4 px-3 py-2 text-sm ${acceptee ? 'border-emerald-400 bg-emerald-50/60' : 'border-rose-300 bg-rose-50/60'}`}>
      <p className="text-xs font-semibold uppercase tracking-wide text-slate-500">Réponse</p>
      {r.statut === 'acceptee' && (
        <p className="text-slate-700">Note : <span className="text-slate-500 line-through">{r.ancienne_absence ? 'Absence' : fixe(r.ancienne_valeur)}</span> → <NoteColoree valeur={r.nouvelle_valeur} /></p>
      )}
      {(r.rectification || []).map((x) => (
        <p key={x.deliberation_id} className="text-xs text-amber-800">
          Résultat rectifié : moyenne {fixe(x.ancienne_moyenne)} → <strong>{fixe(x.nouvelle_moyenne)}</strong>
          {x.ancienne_decision !== x.nouvelle_decision && <>, {libelle(x.ancienne_decision)} → <strong>{libelle(x.nouvelle_decision)}</strong></>}
        </p>
      ))}
      <p className="text-slate-600">« {r.reponse} »</p>
      <p className="text-xs text-slate-500">{r.traitee_par} · {quand(r.traitee_at)}</p>
    </div>
  );
}

function Carte({ r, vueEtudiant, onTraiter }) {
  return (
    <li className="grid gap-3 px-4 py-4 sm:px-5 lg:grid-cols-[1.2fr,1fr,auto] lg:items-start">
      <div className="min-w-0">
        <div className="flex flex-wrap items-center gap-2">
          <StatusBadge value={r.statut}>{STATUTS.find((s) => s.value === r.statut)?.label}</StatusBadge>
          <span className="text-xs text-slate-500">{quand(r.created_at)}</span>
        </div>
        {!vueEtudiant && <p className="mt-1 font-medium text-slate-800">{r.etudiant} <span className="text-xs font-normal text-slate-500">· {r.matricule}</span></p>}
        <p className="mt-1 text-sm text-slate-700">{epreuve(r)} : <NoteColoree valeur={r.ancienne_valeur} absence={r.ancienne_absence} /></p>
        <p className="mt-1 break-words text-sm text-slate-600">« {r.motif} »</p>
      </div>
      <Issue r={r} />
      {!vueEtudiant && r.statut === 'en_attente' && (
        <Button onClick={() => onTraiter(r)} className="justify-self-start"><MessageSquareWarning className="h-4 w-4" /> Traiter</Button>
      )}
    </li>
  );
}

function TraiterModal({ reclamation, onClose, onTraitee }) {
  const toast = useToast();
  const [form, setForm] = useState({ decision: 'acceptee', nouvelle_valeur: '', reponse: '' });
  const [envoi, setEnvoi] = useState(false);

  const envoyer = async (e) => {
    e.preventDefault();
    setEnvoi(true);
    try {
      const corps = { decision: form.decision, reponse: form.reponse };
      if (form.decision === 'acceptee') corps.nouvelle_valeur = String(form.nouvelle_valeur).replace(',', '.');
      const { data } = await api.post(`/reclamations/${reclamation.id}/traiter`, corps);
      toast.success(data.message);
      setForm({ decision: 'acceptee', nouvelle_valeur: '', reponse: '' });
      onTraitee();
    } catch (err) { toast.error(err.messageApi); }
    finally { setEnvoi(false); }
  };

  const choix = (decision, Icone, texte, ton) => (
    <button type="button" onClick={() => setForm({ ...form, decision })} aria-pressed={form.decision === decision}
      className={`flex flex-1 items-center justify-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium transition ${form.decision === decision ? ton : 'border-slate-200 text-slate-600 hover:bg-slate-50'}`}>
      <Icone className="h-4 w-4" /> {texte}
    </button>
  );

  return (
    <Modal open={Boolean(reclamation)} onClose={onClose} title="Traiter la réclamation" size="md"
      footer={<><Button variant="secondary" onClick={onClose}>Annuler</Button><Button type="submit" form="form-traiter" disabled={envoi}>Envoyer la réponse</Button></>}>
      {reclamation && (
        <form id="form-traiter" onSubmit={envoyer} className="space-y-4">
          <div className="rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
            <p><strong className="text-slate-800">{reclamation.etudiant}</strong> · {epreuve(reclamation)}</p>
            <p className="mt-1">Note actuelle : <NoteColoree valeur={reclamation.ancienne_valeur} absence={reclamation.ancienne_absence} /></p>
            <p className="mt-1">« {reclamation.motif} »</p>
          </div>
          <div className="flex gap-2" role="group" aria-label="Décision">
            {choix('acceptee', CheckCircle2, 'Accepter et corriger', 'border-emerald-300 bg-emerald-50 text-emerald-700')}
            {choix('rejetee', XCircle, 'Rejeter', 'border-red-300 bg-red-50 text-red-700')}
          </div>
          {form.decision === 'acceptee' && (
            <>
              <FormInput label="Note corrigée (sur 20)" name="nouvelle_valeur" inputMode="decimal" required value={form.nouvelle_valeur}
                onChange={(e) => setForm({ ...form, nouvelle_valeur: e.target.value })} />
              <p className="rounded-lg bg-amber-50 p-3 text-xs text-amber-800">
                Les résultats sont déjà publiés : la moyenne de l’étudiant sera recalculée et son résultat rectifié (la décision suit le calcul, sauf si le jury l’avait modifiée). L’étudiant et le jury seront prévenus ; tout est tracé dans le journal.
              </p>
            </>
          )}
          <ChampTexte id="reponse-reclamation" label="Réponse à l’étudiant" value={form.reponse} onChange={(v) => setForm({ ...form, reponse: v })} minLength={5} />
        </form>
      )}
    </Modal>
  );
}

function ListeReclamations({ vueEtudiant, titre, sousTitre }) {
  const [page, setPage] = useState(1);
  const [statut, setStatut] = useState(vueEtudiant ? '' : 'en_attente');
  const [recherche, setRecherche] = useState('');
  const q = useDebounced(recherche);
  const [enCours, setEnCours] = useState(null);
  const { items, meta, loading, error, reload } = useCollection('/reclamations', { page, per_page: 15, statut, q, tri: 'created_at', ordre: 'desc' });

  return (
    <>
      <PageHeader title={titre} subtitle={sousTitre} />
      <div className="mb-4 flex flex-col gap-2 sm:flex-row">
        {!vueEtudiant && <SearchInput value={recherche} onChange={(v) => { setRecherche(v); setPage(1); }} placeholder="Étudiant, matricule, module…" className="sm:w-72" />}
        <FilterSelect value={statut} onChange={(v) => { setStatut(v); setPage(1); }} options={STATUTS} placeholder="Tous les statuts" label="Statut" />
      </div>
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        {error ? <ErrorState message={error} onRetry={reload} /> : loading && items.length === 0 ? <LoadingSpinner /> : items.length === 0 ? (
          <EmptyState title="Aucune réclamation" description={vueEtudiant ? 'Depuis « Mes notes », le bouton « Contester » permet de signaler une erreur sur une note publiée.' : 'Aucune réclamation ne correspond à ces filtres.'} />
        ) : (
          <ul className="divide-y divide-slate-100" aria-label="Réclamations">
            {items.map((r) => <Carte key={r.id} r={r} vueEtudiant={vueEtudiant} onTraiter={setEnCours} />)}
          </ul>
        )}
        <Pagination meta={meta} onChange={setPage} />
      </section>
      {!vueEtudiant && <TraiterModal reclamation={enCours} onClose={() => setEnCours(null)} onTraitee={() => { setEnCours(null); reload(); }} />}
    </>
  );
}

export const MesReclamationsPage = () => (
  <ListeReclamations vueEtudiant titre="Mes réclamations" sousTitre="Suivi de vos contestations de notes et des réponses des enseignants." />
);

export const ReclamationsEnseignantPage = () => (
  <ListeReclamations titre="Réclamations" sousTitre="Contestations des étudiants sur les notes de vos examens : acceptez en corrigeant la note, ou rejetez en expliquant pourquoi." />
);

export const ReclamationsAdminPage = () => (
  <ListeReclamations titre="Réclamations" sousTitre="Toutes les contestations de notes. L’administration peut aussi les traiter." />
);
