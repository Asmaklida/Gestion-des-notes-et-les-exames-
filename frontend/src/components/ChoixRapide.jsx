import { ArrowRight, CheckCircle2 } from 'lucide-react';

/**
 * Accès rapide affiché tant qu'aucun élément n'est choisi dans la liste de
 * sélection d'une page (examen à saisir, session à préparer ou à valider) :
 * les éléments qui demandent une action, sous forme de cartes cliquables.
 *
 * elements : [{ id, titre, detail, badge, progression: { faites, total } }]
 */
export function ChoixRapide({ titre, description, elements = [], onChoisir, vide }) {
  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
      <h2 className="font-semibold text-slate-800">{titre}</h2>
      {description && <p className="mt-0.5 text-sm text-slate-500">{description}</p>}
      {elements.length === 0 ? (
        <p className="mt-4 flex items-center gap-2 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
          <CheckCircle2 className="h-4 w-4 shrink-0" /> {vide}
        </p>
      ) : (
        <ul className="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
          {elements.map((e) => {
            const pct = e.progression?.total ? Math.round((e.progression.faites / e.progression.total) * 100) : null;
            return (
              <li key={e.id}>
                <button type="button" onClick={() => onChoisir(String(e.id))}
                  className="group flex h-full w-full flex-col rounded-xl border border-slate-200 p-4 text-left transition hover:-translate-y-0.5 hover:border-indigo-300 hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-300">
                  <span className="flex w-full items-start justify-between gap-2">
                    <span className="font-medium text-slate-800">{e.titre}</span>
                    {e.badge && <span className="shrink-0 whitespace-nowrap">{e.badge}</span>}
                  </span>
                  {e.detail && <span className="mt-1 text-xs text-slate-500">{e.detail}</span>}
                  {pct !== null && (
                    <span className="mt-3 block w-full">
                      <span className="mb-1 flex justify-between text-xs text-slate-500">
                        <span>{e.progression.libelle ?? 'Avancement'}</span>
                        <span className="font-semibold text-slate-700">{e.progression.faites}/{e.progression.total}</span>
                      </span>
                      <span className="block h-1.5 overflow-hidden rounded-full bg-slate-100">
                        <span className="block h-full rounded-full bg-indigo-500" style={{ width: `${pct}%` }} />
                      </span>
                    </span>
                  )}
                  <span className="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-indigo-700 group-hover:gap-2">
                    Ouvrir <ArrowRight className="h-3.5 w-3.5 transition-all" />
                  </span>
                </button>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}
