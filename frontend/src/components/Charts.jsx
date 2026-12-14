import {
  Area, AreaChart, Bar, BarChart, CartesianGrid, Cell, Legend, Pie, PieChart,
  ResponsiveContainer, Tooltip, XAxis, YAxis,
} from 'recharts';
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

export function AreaChartCard({ data = [], xKey = 'module', yKey = 'moyenne', label = 'Moyenne', height = 260 }) {
  if (!data.length) return <GraphiqueVide message="Aucune série disponible." />;
  return (
    <ResponsiveContainer width="100%" height={height}>
      <AreaChart data={data} margin={{ top: 8, right: 8, left: -18, bottom: 0 }}>
        <defs>
          <linearGradient id="areaFill" x1="0" y1="0" x2="0" y2="1">
            <stop offset="5%" stopColor="#6366f1" stopOpacity={0.35} />
            <stop offset="95%" stopColor="#6366f1" stopOpacity={0} />
          </linearGradient>
        </defs>
        <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="#e2e8f0" />
        <XAxis dataKey={xKey} {...axes} tickLine={false} axisLine={false} interval={0} angle={-20} textAnchor="end" height={60} />
        <YAxis {...axes} domain={[0, 20]} tickLine={false} axisLine={false} />
        <Tooltip formatter={(v) => [v, label]} contentStyle={{ borderRadius: 10, borderColor: '#e2e8f0', fontSize: 12 }} />
        <Area type="monotone" dataKey={yKey} stroke="#4f46e5" strokeWidth={2} fill="url(#areaFill)" connectNulls />
      </AreaChart>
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
