import {
  Bar, BarChart, CartesianGrid, Cell, LabelList, Legend, Pie, PieChart,
  ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis,
} from 'recharts';
import { formatNote, niveauNote, SEUIL_ADMIS } from '../lib/format';
import { EmptyState } from './Feedback';

const COULEURS = ['#4f46e5', '#10b981', '#f59e0b', '#ef4444', '#0ea5e9', '#8b5cf6'];
const axes = { stroke: '#94a3b8', fontSize: 11 };

function GraphiqueVide({ message }) {
  return <EmptyState title="Aucune donnée statistique" description={message} />;
}

export function BarChartCard({ data = [], xKey = 'filiere', yKey = 'total', label = 'Total', height = 260, color = '#4f46e5' }) {
  if (!data.length) return <GraphiqueVide message="Les graphiques seront alimentés dès que des données seront disponibles." />;
  return (
    <ResponsiveContainer width="100%" height={height}>
      <BarChart data={data} margin={{ top: 8, right: 8, left: -18, bottom: 0 }}>
        <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e2e8f0" />
        <XAxis dataKey={xKey} {...axes} tickLine={false} axisLine={false} />
        <YAxis {...axes} tickLine={false} axisLine={false} allowDecimals={false} />
        <Tooltip formatter={(v) => [v, label]} contentStyle={{ borderRadius: 10, borderColor: '#e2e8f0', fontSize: 12 }} />
        <Bar dataKey={yKey} fill={color} radius={[5, 5, 0, 0]} maxBarSize={48} />
      </BarChart>
    </ResponsiveContainer>
  );
}

export function PieChartCard({ data = [], nameKey = 'decision', valueKey = 'total', height = 260, couleurs = null }) {
  if (!data.length || data.every((d) => !d[valueKey])) return <GraphiqueVide message="Aucune décision enregistrée pour le moment." />;
  return (
    <ResponsiveContainer width="100%" height={height}>
      <PieChart>
        <Pie data={data} dataKey={valueKey} nameKey={nameKey} cx="50%" cy="50%" outerRadius={85}>
          {/* Chaque secteur est une image pour les lecteurs d'écran : il porte sa valeur. */}
          {data.map((d, i) => <Cell key={i} fill={d.couleur ?? couleurs?.[i] ?? COULEURS[i % COULEURS.length]} aria-label={`${d[nameKey]} : ${d[valueKey]}`} />)}
        </Pie>
        <Tooltip contentStyle={{ borderRadius: 10, borderColor: '#e2e8f0', fontSize: 12 }} />
        {/* Valeurs dans la légende : les étiquettes autour du disque débordaient de la carte. */}
        <Legend wrapperStyle={{ fontSize: 12 }} formatter={(nom, entree) => `${nom} : ${entree.payload[valueKey]}`} />
      </PieChart>
    </ResponsiveContainer>
  );
}

/** Progression de saisie des notes par examen, sous forme de barres horizontales. */
export function ProgressionList({ data = [] }) {
  if (!data.length) return <GraphiqueVide message="Aucun examen concerné." />;
  return (
    <div className="space-y-3">
      {data.map((item, i) => {
        const pct = item.total ? Math.round((item.validees / item.total) * 100) : 0;
        return (
          <div key={i}>
            <div className="mb-1 flex justify-between text-xs text-slate-500">
              <span className="truncate pr-2">{item.examen}</span>
              <span className="shrink-0 font-medium text-slate-700">{item.validees}/{item.total}</span>
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-slate-100">
              <div className="h-full origin-left animate-remplir rounded-full bg-indigo-500 transition-all" style={{ width: `${pct}%` }} />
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
  const points = data.filter((d) => d[yKey] !== null && d[yKey] !== undefined);
  if (!points.length) return <GraphiqueVide message="Aucune moyenne disponible pour le moment." />;
  const resume = points.map((d) => `${d[xKey]} : ${formatNote(d[yKey])}`).join(', ');
  return (
    <div role="img" aria-label={`Moyennes par module : ${resume}`}>
      <ResponsiveContainer width="100%" height={height}>
        <BarChart data={points} margin={{ top: 20, right: 8, left: -18, bottom: 0 }}>
          <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e2e8f0" />
          <XAxis dataKey={xKey} {...axes} tickLine={false} axisLine={false} interval={0} />
          <YAxis {...axes} domain={[0, 20]} ticks={[0, 5, 10, 15, 20]} tickLine={false} axisLine={false} />
          <ReferenceLine y={SEUIL_ADMIS} stroke="#94a3b8" strokeDasharray="4 4" label={{ value: 'Seuil 10', position: 'insideTopRight', fontSize: 10, fill: '#64748b' }} />
          <Tooltip formatter={(v) => [`${formatNote(v)} / 20`, 'Moyenne']}
            labelFormatter={(l, p) => (p?.[0]?.payload?.[nomKey] ? `${l} — ${p[0].payload[nomKey]}` : l)}
            contentStyle={{ borderRadius: 10, borderColor: '#e2e8f0', fontSize: 12 }} />
          <Bar dataKey={yKey} radius={[6, 6, 0, 0]} maxBarSize={56} isAnimationActive={false}>
            {points.map((d, i) => <Cell key={i} fill={COULEUR_NIVEAU[niveauNote(d[yKey])] ?? '#94a3b8'} />)}
            <LabelList dataKey={yKey} position="top" fontSize={11} fontWeight={600} fill="#334155" formatter={(v) => formatNote(v)} />
          </Bar>
        </BarChart>
      </ResponsiveContainer>
    </div>
  );
}
