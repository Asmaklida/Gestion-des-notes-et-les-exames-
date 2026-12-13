import { useEffect, useState } from 'react';
import { Check, GraduationCap, Minus, X } from 'lucide-react';
import { StatusBadge } from './Ui';
import { formatNote, niveauNote, TEXTE_NIVEAU } from '../lib/format';

/*
 * Éléments visuels des résultats : notes colorées, badges de mention et de
 * décision, jauge de moyenne et frise « Mon parcours ».
 */
const TRAIT_NIVEAU = { rouge: '#ef4444', ambre: '#f59e0b', vert: '#10b981' };

/** Note sur 20, colorée selon les seuils ; « Absence » pour une absence. */
export function NoteColoree({ valeur, absence = false, suffixe = ' / 20', className = '' }) {
  if (absence) return <span className={`font-medium text-amber-700 ${className}`}>Absence</span>;
  const niveau = niveauNote(valeur);
  return (
    <span className={`font-semibold tabular-nums ${niveau ? TEXTE_NIVEAU[niveau] : 'text-slate-500'} ${className}`}>
      {formatNote(valeur)}{niveau ? suffixe : ''}
    </span>
  );
}

const TONS_MENTION = {
  'Très bien': 'bg-amber-100 text-amber-900 ring-1 ring-amber-300',
  Bien: 'bg-emerald-100 text-emerald-800',
  'Assez bien': 'bg-sky-100 text-sky-800',
  Passable: 'bg-slate-100 text-slate-700',
};

export function MentionBadge({ mention }) {
  if (!mention || !TONS_MENTION[mention]) {
    return <span className="text-xs text-slate-500">{mention || '—'}</span>;
  }
  return <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${TONS_MENTION[mention]}`}>{mention}</span>;
}

/** Décision du jury, avec la précision « par compensation » le cas échéant. */
export function DecisionBadge({ value, compensation = false, vide = '—' }) {
  if (!value) return <span className="text-xs text-slate-500">{vide}</span>;
  return (
    <span className="inline-flex flex-wrap items-center gap-1">
      <StatusBadge value={value} />
      {compensation && <span className="inline-flex rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-800">par compensation</span>}
    </span>
  );
}

/** Jauge circulaire de la moyenne sur 20, colorée selon les seuils. */
export function JaugeMoyenne({ valeur, taille = 132, libelleJauge = 'Moyenne générale' }) {
  const rayon = 52;
  const circonference = 2 * Math.PI * rayon;
  const niveau = niveauNote(valeur);
  const cible = niveau ? Math.min(Math.max(Number(valeur) / 20, 0), 1) : 0;
  // Remplissage animé au montage (la transition CSS est coupée si l'utilisateur réduit les animations).
  const [part, setPart] = useState(0);
  useEffect(() => {
    const image = requestAnimationFrame(() => setPart(cible));
    return () => cancelAnimationFrame(image);
  }, [cible]);

  return (
    <div className="relative shrink-0" style={{ width: taille, height: taille }}
      role="img" aria-label={`${libelleJauge} : ${niveau ? `${formatNote(valeur)} sur 20` : 'non disponible'}`}>
      <svg viewBox="0 0 120 120" className="h-full w-full -rotate-90" aria-hidden="true">
        <circle cx="60" cy="60" r={rayon} fill="none" stroke="#e2e8f0" strokeWidth="10" />
        <circle cx="60" cy="60" r={rayon} fill="none" stroke={niveau ? TRAIT_NIVEAU[niveau] : '#cbd5e1'} strokeWidth="10"
          strokeLinecap="round" strokeDasharray={circonference} strokeDashoffset={circonference * (1 - part)}
          className="motion-safe:transition-[stroke-dashoffset] motion-safe:duration-700 motion-safe:ease-out" />
      </svg>
      <div className="absolute inset-0 flex flex-col items-center justify-center" aria-hidden="true">
        <span className={`text-2xl font-bold tabular-nums ${niveau ? TEXTE_NIVEAU[niveau] : 'text-slate-400'}`}>{formatNote(valeur)}</span>
        <span className="text-xs text-slate-500">/ 20</span>
      </div>
    </div>
  );
}

const ICONE_DECISION = {
  admis: { Icone: Check, fond: 'bg-emerald-500' },
  rattrapage: { Icone: Minus, fond: 'bg-amber-500' },
  ajourne: { Icone: X, fond: 'bg-red-500' },
};

const MODES_ANNEE = {
  normale: 'Année validée',
  compensation: 'Validée par compensation',
  jury: 'Validée par le jury',
};

/**
 * Frise « Mon parcours » : les semestres publiés dans l'ordre, puis le bilan
 * de chaque année complète. Un clic sur un semestre l'affiche (si onChoisir).
 */
export function FriseParcours({ historique = [], bilans = [], sessionActive = null, onChoisir = null }) {
  if (!historique.length) return null;

  const etapes = [];
  historique.forEach((h, i) => {
    etapes.push({ type: 'semestre', ...h });
    const suivant = historique[i + 1];
    const finAnnee = !suivant || suivant.annee_universitaire !== h.annee_universitaire;
    const bilan = finAnnee && bilans.find((b) => b.annee_universitaire === h.annee_universitaire);
    if (bilan) etapes.push({ type: 'annee', ...bilan });
  });
  // Semestre impair en dernier : le semestre pair de l'année est encore à venir.
  const dernier = historique[historique.length - 1];
  const numero = Number(/(\d+)\s*$/.exec(dernier.semestre)?.[1]);
  if (numero && numero % 2 === 1) {
    etapes.push({ type: 'a-venir', semestre: dernier.semestre.replace(/\d+\s*$/, String(numero + 1)), annee_universitaire: dernier.annee_universitaire });
  }

  return (
    <section className="rounded-xl border border-slate-200 bg-white p-5 shadow-card" aria-labelledby="titre-parcours">
      <h2 id="titre-parcours" className="font-semibold text-slate-800">Mon parcours</h2>
      <div className="mt-4 overflow-x-auto pb-1">
        <ol className="flex min-w-max items-stretch">
          {etapes.map((e, i) => {
            const premier = i === 0;
            const dernierEtape = i === etapes.length - 1;
            return (
              <li key={`${e.type}-${e.session_id ?? e.annee_universitaire}-${e.semestre ?? ''}`} className="flex w-44 flex-col items-center text-center">
                <div className="flex w-full items-center" aria-hidden="true">
                  <span className={`h-0.5 flex-1 ${premier ? 'bg-transparent' : 'bg-slate-200'}`} />
                  <PastilleEtape etape={e} />
                  <span className={`h-0.5 flex-1 ${dernierEtape ? 'bg-transparent' : 'bg-slate-200'}`} />
                </div>
                <ContenuEtape etape={e} active={e.session_id === sessionActive} onChoisir={onChoisir} />
              </li>
            );
          })}
        </ol>
      </div>
    </section>
  );
}

function PastilleEtape({ etape }) {
  if (etape.type === 'annee') {
    return (
      <span className={`flex h-9 w-9 items-center justify-center rounded-full text-white ${etape.valide ? 'bg-indigo-600' : 'bg-slate-400'}`}>
        <GraduationCap className="h-4 w-4" />
      </span>
    );
  }
  if (etape.type === 'a-venir') {
    return <span className="h-9 w-9 rounded-full border-2 border-dashed border-slate-300 bg-white" />;
  }
  const { Icone, fond } = ICONE_DECISION[etape.decision_finale] || { Icone: Minus, fond: 'bg-slate-400' };
  return (
    <span className={`flex h-9 w-9 items-center justify-center rounded-full text-white ${fond}`}>
      <Icone className="h-4 w-4" strokeWidth={3} />
    </span>
  );
}

function ContenuEtape({ etape, active, onChoisir }) {
  if (etape.type === 'annee') {
    return (
      <div className="mt-2 px-2">
        <p className="text-sm font-semibold text-indigo-900">Année {etape.annee_universitaire}</p>
        <p className="text-xs text-slate-600">{etape.valide ? MODES_ANNEE[etape.mode] : 'Année non validée'}</p>
        <p className="mt-1 text-sm">Moyenne <NoteColoree valeur={etape.moyenne_annuelle} /></p>
      </div>
    );
  }
  if (etape.type === 'a-venir') {
    return (
      <div className="mt-2 px-2">
        <p className="text-sm font-medium text-slate-500">{etape.semestre}</p>
        <p className="text-xs text-slate-500">{etape.annee_universitaire} · à venir</p>
      </div>
    );
  }
  const contenu = (
    <>
      <p className="text-sm font-medium text-slate-800">{etape.semestre}</p>
      <p className="text-xs text-slate-500">{etape.annee_universitaire}</p>
      <p className="mt-1 text-sm"><NoteColoree valeur={etape.moyenne_generale} /></p>
      <div className="mt-1 flex justify-center"><DecisionBadge value={etape.decision_finale} compensation={etape.compensation} /></div>
    </>
  );
  if (!onChoisir) return <div className="mt-2 px-2">{contenu}</div>;
  return (
    <button type="button" onClick={() => onChoisir(String(etape.session_id))} aria-pressed={active}
      className={`mt-2 rounded-lg px-2 py-1.5 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-400 ${active ? 'bg-indigo-50 ring-1 ring-indigo-200' : ''}`}>
      {contenu}
    </button>
  );
}

