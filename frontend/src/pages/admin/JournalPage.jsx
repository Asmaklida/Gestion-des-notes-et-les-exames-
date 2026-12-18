import { useState } from 'react';
import { ChevronDown, Gavel, MessageSquareWarning, PenLine, UserCog } from 'lucide-react';
import { EmptyState, ErrorState, LoadingSpinner } from '../../components/Feedback';
import { FilterSelect, PageHeader, Pagination, SearchInput } from '../../components/Ui';
import { useCollection, useDebounced } from '../../hooks/useApi';
import { libelle } from '../../lib/format';

const quand = (date) => new Date(date).toLocaleString('fr-FR', { dateStyle: 'medium', timeStyle: 'short' });

const CATEGORIES = {
  notes: { label: 'Notes', icone: PenLine, couleur: 'bg-indigo-50 text-indigo-600 ring-indigo-100' },
  deliberations: { label: 'Délibérations', icone: Gavel, couleur: 'bg-violet-50 text-violet-600 ring-violet-100' },
  reclamations: { label: 'Réclamations', icone: MessageSquareWarning, couleur: 'bg-amber-50 text-amber-600 ring-amber-100' },
  comptes: { label: 'Comptes', icone: UserCog, couleur: 'bg-slate-100 text-slate-600 ring-slate-200' },
};

const TON_ACTION = {
  'notes.validees': 'bg-emerald-50 text-emerald-700',
  'session.publiee': 'bg-emerald-50 text-emerald-700',
  'decision.modifiee': 'bg-amber-50 text-amber-700',
  'note.modifiee': 'bg-amber-50 text-amber-700',
  'note.supprimee': 'bg-rose-50 text-rose-700',
  'decision.rouverte': 'bg-rose-50 text-rose-700',
  'reclamation.acceptee': 'bg-emerald-50 text-emerald-700',
  'reclamation.rejetee': 'bg-rose-50 text-rose-700',
  'resultat.rectifie': 'bg-amber-50 text-amber-700',
  'compte.desactive': 'bg-rose-50 text-rose-700',
};

/** Détail d'une entrée : notes avant → après, ou décision et justification. */
function Details({ details }) {
  if (details.modifications) {
    return (
      <>
      <table className="mt-2 w-full max-w-xl text-left text-xs">
        <thead className="text-slate-500">
          <tr><th className="py-1 pr-3 font-medium">Étudiant</th><th className="py-1 pr-3 font-medium">Avant</th><th className="py-1 font-medium">Après</th></tr>
        </thead>
        <tbody>
          {details.modifications.map((m) => (
            <tr key={m.matricule} className="border-t border-slate-100">
              <td className="py-1 pr-3 text-slate-700">{m.etudiant} <span className="text-slate-400">· {m.matricule}</span></td>
              <td className="py-1 pr-3 text-slate-500">{m.avant ?? 'non saisie'}</td>
              <td className="py-1 font-semibold text-slate-800">{m.apres}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {details.motif && <p className="mt-1 text-xs text-slate-500">Motif : <span className="text-slate-700">« {details.motif} »</span></p>}
      </>
    );
  }
  return (
    <dl className="mt-2 grid max-w-xl grid-cols-[auto,1fr] gap-x-4 gap-y-1 text-xs">
      {details.proposee && (<><dt className="text-slate-500">Décision proposée</dt><dd className="text-slate-700">{libelle(details.proposee)}</dd></>)}
      {details.moyenne != null && (<><dt className="text-slate-500">Moyenne</dt><dd className="text-slate-700">{Number(details.moyenne).toFixed(2)} / 20</dd></>)}
      {details.justification && (<><dt className="text-slate-500">Justification</dt><dd className="text-slate-700">« {details.justification} »</dd></>)}
    </dl>
  );
}

function Entree({ entree }) {
  const [ouvert, setOuvert] = useState(false);
  const categorie = CATEGORIES[entree.categorie] ?? CATEGORIES.comptes;
  const Icone = categorie.icone;
  const aDetails = entree.details && Object.keys(entree.details).length > 0;

  return (
    <li className="flex gap-3 px-4 py-3 sm:px-5">
      <span className={`mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ring-1 ${categorie.couleur}`} aria-hidden="true">
        <Icone className="h-4 w-4" />
      </span>
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
          <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${TON_ACTION[entree.action] ?? 'bg-indigo-50 text-indigo-700'}`}>{entree.libelle}</span>
          <time className="text-xs text-slate-500" dateTime={entree.date}>{quand(entree.date)}</time>
        </div>
        <p className="mt-1 break-words text-sm text-slate-800">{entree.description}</p>
        <p className="mt-0.5 text-xs text-slate-500">
          Par <span className="font-medium text-slate-700">{entree.auteur}</span>{entree.role ? ` (${libelle(entree.role)})` : ''}
        </p>
        {aDetails && (
          <>
            <button
              type="button"
              onClick={() => setOuvert((o) => !o)}
              aria-expanded={ouvert}
              className="mt-1 inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-800"
            >
              <ChevronDown className={`h-3.5 w-3.5 transition ${ouvert ? 'rotate-180' : ''}`} /> {ouvert ? 'Masquer le détail' : 'Voir le détail'}
            </button>
            {ouvert && <Details details={entree.details} />}
          </>
        )}
      </div>
    </li>
  );
}

/** Journal d'activité : qui a modifié une note, une décision ou une session, et quand. */
export function JournalPage() {
  const [page, setPage] = useState(1);
  const [recherche, setRecherche] = useState('');
  const [categorie, setCategorie] = useState('');
  const [action, setAction] = useState('');
  const [du, setDu] = useState('');
  const [au, setAu] = useState('');
  const q = useDebounced(recherche);
  const { items, meta, loading, error, reload } = useCollection('/journal', {
    page, per_page: 20, tri: 'created_at', ordre: 'desc', q, categorie, action, du, au,
  });
  const { items: actions } = useCollection('/journal/actions');
  const changer = (setter) => (valeur) => { setter(valeur); setPage(1); };

  return (
    <>
      <PageHeader title="Journal d’activité" subtitle="Qui a saisi ou modifié une note, une décision ou une session, et quand. Les entrées ne peuvent être ni modifiées ni supprimées." />
      <div className="mb-4 flex flex-col gap-2 lg:flex-row lg:flex-wrap lg:items-center">
        <SearchInput value={recherche} onChange={changer(setRecherche)} placeholder="Étudiant, module, personne…" className="lg:w-80" />
        <FilterSelect value={categorie} onChange={(v) => { changer(setCategorie)(v); setAction(''); }} label="Catégorie" placeholder="Toutes les catégories" options={Object.entries(CATEGORIES).map(([value, c]) => ({ value, label: c.label }))} />
        <FilterSelect value={action} onChange={changer(setAction)} label="Action" placeholder="Toutes les actions" options={actions.filter((a) => !categorie || a.categorie === categorie)} />
        <div className="flex items-center gap-2 text-sm text-slate-500">
          <label htmlFor="journal-du">Du</label>
          <input id="journal-du" type="date" value={du} onChange={(e) => changer(setDu)(e.target.value)} className="rounded-lg border border-slate-200 px-2 py-1.5 text-sm text-slate-600" />
          <label htmlFor="journal-au">au</label>
          <input id="journal-au" type="date" value={au} onChange={(e) => changer(setAu)(e.target.value)} className="rounded-lg border border-slate-200 px-2 py-1.5 text-sm text-slate-600" />
        </div>
      </div>
      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        {error ? <ErrorState message={error} onRetry={reload} /> : loading && items.length === 0 ? <LoadingSpinner /> : items.length === 0 ? (
          <EmptyState title="Aucune activité" description="Aucune entrée ne correspond à ces filtres." />
        ) : (
          <ul className="divide-y divide-slate-100" aria-label="Entrées du journal">
            {items.map((entree) => <Entree key={entree.id} entree={entree} />)}
          </ul>
        )}
        <Pagination meta={meta} onChange={setPage} />
      </section>
    </>
  );
}
