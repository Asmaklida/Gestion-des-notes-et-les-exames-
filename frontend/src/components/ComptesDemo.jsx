import { BookOpen, Gavel, GraduationCap, ShieldCheck } from 'lucide-react';

/** Comptes créés par le seeder de démonstration (mot de passe commun). */
const COMPTES_DEMO = [
  { role: 'Administrateur', email: 'admin@example.com', icone: ShieldCheck, ton: 'text-indigo-600 bg-indigo-50' },
  { role: 'Enseignant', email: 'enseignant@example.com', icone: BookOpen, ton: 'text-emerald-600 bg-emerald-50' },
  { role: 'Jury', email: 'jury@example.com', icone: Gavel, ton: 'text-amber-600 bg-amber-50' },
  { role: 'Étudiant', email: 'etudiant@example.com', icone: GraduationCap, ton: 'text-sky-600 bg-sky-50' },
];
const MOT_DE_PASSE_DEMO = 'Demo@1234';

/**
 * Affichés en développement, ou si VITE_COMPTES_DEMO=true (soutenance, démo en ligne).
 * Jamais dans un build de production ordinaire : ces identifiants n'existent que
 * dans la base de démonstration.
 */
const comptesDemoActifs = () => import.meta.env.DEV || import.meta.env.VITE_COMPTES_DEMO === 'true';

/** Boutons qui remplissent le formulaire de connexion avec un compte de démonstration. */
export function ComptesDemo({ onChoisir, actif }) {
  if (!comptesDemoActifs()) return null;
  return (
    <section aria-labelledby="comptes-demo-titre" className="mt-8 rounded-2xl border border-dashed border-slate-300 bg-slate-50/70 p-4">
      <h3 id="comptes-demo-titre" className="text-xs font-semibold uppercase tracking-wide text-slate-500">Comptes de démonstration</h3>
      <p className="mt-0.5 text-xs text-slate-500">Un clic remplit l’e-mail et le mot de passe.</p>
      <div className="mt-3 grid grid-cols-2 gap-2">
        {COMPTES_DEMO.map(({ role, email, icone: Icone, ton }) => (
          <button key={email} type="button" onClick={() => onChoisir(email, MOT_DE_PASSE_DEMO)}
            aria-label={`Remplir avec le compte ${role}`} aria-pressed={actif === email}
            className={`flex items-center gap-2.5 rounded-xl border bg-white px-3 py-2.5 text-left text-sm font-semibold text-slate-700 transition hover:border-blue-300 hover:shadow-sm focus:outline-none focus:ring-4 focus:ring-blue-100 ${actif === email ? 'border-blue-500 ring-2 ring-blue-100' : 'border-slate-200'}`}>
            <span className={`grid h-8 w-8 shrink-0 place-items-center rounded-lg ${ton}`}><Icone className="h-4 w-4" /></span>
            {role}
          </button>
        ))}
      </div>
    </section>
  );
}
