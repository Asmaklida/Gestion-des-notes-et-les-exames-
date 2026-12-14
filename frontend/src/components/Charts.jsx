import { CheckCircle2 } from 'lucide-react';
import {
  Bar, BarChart, Cell, LabelList, Pie, PieChart,
  ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis,
} from 'recharts';
import { formatNote, niveauNote, SEUIL_ADMIS } from '../lib/format';
import { axes, cleDecision, COULEUR_DECISION, grille, styleInfobulle, useIdSvg } from '../lib/graphiques';
import { EmptyState } from './Feedback';

const COULEURS = ['#6366f1', '#10b981', '#f59e0b', '#ef4444', '#0ea5e9', '#8b5cf6'];

/** Dégradé vertical d'une couleur (barre plus claire en bas). */
export function Degrade({ id, couleur }) {
  return (
    <linearGradient id={id} x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stopColor={couleur} stopOpacity={1} />
      <stop offset="100%" stopColor={couleur} stopOpacity={0.55} />
    </linearGradient>
  );
}

function GraphiqueVide({ message }) {
  return <EmptyState title="Aucune donnée statistique" description={message} />;
}

/** Barres simples (effectifs, taux) avec la valeur au-dessus de chaque barre. */
export function BarChartCard({ data = [], xKey = 'filiere', yKey = 'total', label = 'Total', height = 260, color = '#6366f1', suffixe = '' }) {
  const id = useIdSvg();
  if (!data.length) return <GraphiqueVide message="Les graphiques seront alimentés dès que des données seront disponibles." />;
  const valeur = (v) => `${String(v).replace('.', ',')}${suffixe}`;
  return (
    <div role="img" aria-label={`${label} : ${data.map((d) => `${d[xKey]} ${valeur(d[yKey])}`).join(', ')}`}>
      <ResponsiveContainer width="100%" height={height}>
        <BarChart data={data} margin={{ top: 22, right: 8, left: -18, bottom: 0 }}>
          <defs><Degrade id={id} couleur={color} /></defs>
          {grille}
          <XAxis dataKey={xKey} {...axes} interval={0} />
          <YAxis {...axes} allowDecimals={false} />
          <Tooltip formatter={(v) => [valeur(v), label]} {...styleInfobulle} />
          <Bar dataKey={yKey} fill={`url(#${id})`} radius={[8, 8, 0, 0]} maxBarSize={52} isAnimationActive={false}>
            <LabelList dataKey={yKey} position="top" fontSize={12} fontWeight={600} fill="#334155" formatter={valeur} />
          </Bar>
        </BarChart>
      </ResponsiveContainer>
    </div>
  );
}

/** Anneau : total au centre, légende détaillée (valeur et part) en dessous. */
export function PieChartCard({ data = [], nameKey = 'decision', valueKey = 'total', height = 260, couleurs = null }) {
  const points = data.filter((d) => d[valueKey]);
  if (!points.length) return <GraphiqueVide message="Aucune décision enregistrée pour le moment." />;
  const total = points.reduce((s, d) => s + Number(d[valueKey]), 0);
  const couleur = (d, i) => d.couleur ?? couleurs?.[i] ?? COULEUR_DECISION[cleDecision(d[nameKey])] ?? COULEURS[i % COULEURS.length];
  const part = (v) => `${Math.round((v / total) * 100)} %`;
  const taille = Math.min(height - 70, 200);
  return (
    <div>
      <div role="img" aria-label={`Répartition sur ${total} : ${points.map((d) => `${d[nameKey]} ${d[valueKey]} (${part(d[valueKey])})`).join(', ')}`} className="relative mx-auto" style={{ height: taille, maxWidth: taille }}>
        <ResponsiveContainer width="100%" height="100%">
          <PieChart>
            <Pie data={points} dataKey={valueKey} nameKey={nameKey} cx="50%" cy="50%" innerRadius="64%" outerRadius="100%"
              paddingAngle={points.length > 1 ? 2 : 0} cornerRadius={6} stroke="none" animationDuration={600}>
              {/* Chaque secteur est une image pour les lecteurs d'écran : il porte sa valeur. */}
              {points.map((d, i) => <Cell key={d[nameKey]} fill={couleur(d, i)} aria-label={`${d[nameKey]} : ${d[valueKey]} (${part(d[valueKey])})`} />)}
            </Pie>
            <Tooltip formatter={(v, nom) => [`${v} (${part(v)})`, nom]} {...styleInfobulle} />
          </PieChart>
        </ResponsiveContainer>
        <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
          <span className="text-3xl font-bold tracking-tight text-slate-800">{total}</span>
          <span className="text-xs text-slate-500">au total</span>
        </div>
      </div>
      <ul className="mt-5 space-y-2">
        {points.map((d, i) => (
          <li key={d[nameKey]} className="flex items-center gap-2.5 text-sm">
            <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ background: couleur(d, i) }} />
            <span className="flex-1 text-slate-600">{d[nameKey]}</span>
            <span className="font-semibold text-slate-800">{d[valueKey]}</span>
            <span className="w-11 text-right text-xs text-slate-500">{part(d[valueKey])}</span>
          </li>
        ))}
      </ul>
    </div>
  );
}

/** Progression de saisie des notes par examen : vert une fois complet, orange si peu avancé. */
export function ProgressionList({ data = [] }) {
  if (!data.length) return <GraphiqueVide message="Aucun examen concerné." />;
  return (
    <div className="space-y-3.5">
      {data.map((item, i) => {
        const pct = item.total ? Math.round((item.validees / item.total) * 100) : 0;
        const complet = item.total > 0 && pct === 100;
        const teinte = complet ? 'bg-emerald-500' : pct >= 50 ? 'bg-indigo-500' : 'bg-amber-400';
        return (
          <div key={i}>
            <div className="mb-1.5 flex items-center justify-between gap-2 text-xs">
              <span className="truncate text-slate-600">{item.examen}</span>
              <span className={`flex shrink-0 items-center gap-1 font-semibold ${complet ? 'text-emerald-700' : 'text-slate-700'}`}>
                {complet && <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />}{item.validees}/{item.total}
              </span>
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-slate-100">
              <div className={`h-full origin-left animate-remplir rounded-full transition-all ${teinte}`} style={{ width: `${pct}%` }} />
            </div>
          </div>
        );
      })}
    </div>
  );
}

const COULEUR_NIVEAU = { rouge: '#ef4444', ambre: '#f59e0b', vert: '#10b981' };

/**
 * Moyennes par module : une barre par module, colorée selon le seuil (rouge sous 5,
 * orange sous 10, vert à partir de 10), valeur au-dessus et ligne pointillée à 10.
 */
export function MoyennesModulesChart({ data = [], xKey = 'code', yKey = 'moyenne', nomKey = 'nom', height = 240 }) {
  const id = useIdSvg();
  const points = data.filter((d) => d[yKey] !== null && d[yKey] !== undefined);
  if (!points.length) return <GraphiqueVide message="Aucune moyenne disponible pour le moment." />;
  const resume = points.map((d) => `${d[xKey]} : ${formatNote(d[yKey])}`).join(', ');
  return (
    <div role="img" aria-label={`Moyennes par module : ${resume}`}>
      <ResponsiveContainer width="100%" height={height}>
        <BarChart data={points} margin={{ top: 22, right: 8, left: -18, bottom: 0 }}>
          <defs>{Object.entries(COULEUR_NIVEAU).map(([n, c]) => <Degrade key={n} id={`${id}-${n}`} couleur={c} />)}</defs>
          {grille}
          <XAxis dataKey={xKey} {...axes} interval={0} />
          <YAxis {...axes} domain={[0, 20]} ticks={[0, 5, 10, 15, 20]} />
          <ReferenceLine y={SEUIL_ADMIS} stroke="#94a3b8" strokeDasharray="5 5" label={{ value: 'Seuil 10', position: 'insideTopRight', fontSize: 10, fill: '#64748b' }} />
          <Tooltip formatter={(v) => [`${formatNote(v)} / 20`, 'Moyenne']}
            labelFormatter={(l, p) => (p?.[0]?.payload?.[nomKey] ? `${l} — ${p[0].payload[nomKey]}` : l)} {...styleInfobulle} />
          <Bar dataKey={yKey} radius={[8, 8, 0, 0]} maxBarSize={56} isAnimationActive={false}>
            {points.map((d, i) => {
              const niveau = niveauNote(d[yKey]);
              return <Cell key={i} fill={COULEUR_NIVEAU[niveau] ? `url(#${id}-${niveau})` : '#94a3b8'} />;
            })}
            <LabelList dataKey={yKey} position="top" fontSize={12} fontWeight={600} fill="#334155" formatter={(v) => formatNote(v)} />
          </Bar>
        </BarChart>
      </ResponsiveContainer>
    </div>
  );
}

