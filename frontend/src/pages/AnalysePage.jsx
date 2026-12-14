import { useEffect, useState } from 'react';
import { AlertTriangle, Award, Sigma, TrendingUp, Users } from 'lucide-react';
import { Bar, BarChart, Cell, LabelList, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import { Degrade, PieChartCard } from '../components/Charts';
import { axes, grille, styleInfobulle, useIdSvg } from '../lib/graphiques';
import { EmptyState, ErrorState, LoadingSpinner } from '../components/Feedback';
import { DecisionBadge, MentionBadge, NoteColoree } from '../components/Resultats';
import { FilterSelect, PageHeader, StatCard } from '../components/Ui';
import { useApi } from '../hooks/useApi';
import { formatNote } from '../lib/format';

const COULEUR_DECISION = { admis: '#10b981', rattrapage: '#f59e0b', ajourne: '#ef4444', incomplet: '#94a3b8' };
const pct = (v) => (v === null || v === undefined ? '—' : `${String(v).replace('.', ',')} %`);

function Carte({ titre, sousTitre, children, className = '' }) {
  return (
    <section className={`rounded-xl border border-slate-200 bg-white p-5 shadow-card ${className}`}>
      <h2 className="font-semibold text-slate-800">{titre}</h2>
      {sousTitre && <p className="mt-0.5 text-xs text-slate-500">{sousTitre}</p>}
      <div className="mt-4">{children}</div>
    </section>
  );
}

/** Histogramme des moyennes générales : rouge sous 10, vert au-dessus. */
function Repartition({ data }) {
  const id = useIdSvg();
  if (!data.some((t) => t.total)) return <EmptyState title="Aucune moyenne complète" />;
  return (
    <div role="img" aria-label={`Répartition des moyennes : ${data.map((t) => `${t.tranche} : ${t.total}`).join(", ")}`}><ResponsiveContainer width="100%" height={240}>
      <BarChart data={data} margin={{ top: 22, right: 8, left: -18, bottom: 0 }}>
        <defs><Degrade id={`${id}-ok`} couleur="#10b981" /><Degrade id={`${id}-ko`} couleur="#ef4444" /></defs>
        {grille}
        <XAxis dataKey="tranche" {...axes} />
        <YAxis {...axes} allowDecimals={false} />
        <Tooltip formatter={(v) => [v, 'Étudiants']} labelFormatter={(t) => `Moyenne ${t}`} {...styleInfobulle} />
        <Bar dataKey="total" radius={[8, 8, 0, 0]} maxBarSize={48} isAnimationActive={false}>
          {data.map((t) => <Cell key={t.tranche} fill={`url(#${id}-${t.reussite ? 'ok' : 'ko'})`} />)}
          <LabelList dataKey="total" position="top" fontSize={12} fontWeight={600} fill="#334155" formatter={(v) => (v ? v : '')} />
        </Bar>
      </BarChart>
    </ResponsiveContainer></div>
  );
}

/** Comparaison des sessions : taux de réussite et moyenne. */
function Comparaison({ sessions, active }) {
  const id = useIdSvg();
  const data = sessions.filter((s) => s.taux_reussite !== null).map((s) => ({
    ...s, nom: `${s.code_filiere} ${s.semestre?.replace('Semestre ', 'S')} ${s.annee_universitaire?.slice(2, 4)}-${s.annee_universitaire?.slice(7)}`,
  }));
  if (data.length < 2) return <p className="text-sm text-slate-500">Une seule session préparée : la comparaison apparaîtra avec la suivante.</p>;
  return (
    <div role="img" aria-label={`Taux de réussite par session : ${data.map((s) => `${s.libelle} ${pct(s.taux_reussite)}`).join(", ")}`}><ResponsiveContainer width="100%" height={240}>
      <BarChart data={data} margin={{ top: 22, right: 8, left: -18, bottom: 0 }}>
        <defs><Degrade id={id} couleur="#6366f1" /></defs>
        {grille}
        <XAxis dataKey="nom" {...axes} interval={0} />
        <YAxis {...axes} domain={[0, 100]} unit=" %" />
        <Tooltip formatter={(v, _n, p) => [`${v} % (moyenne ${formatNote(p.payload.moyenne)})`, 'Réussite']} labelFormatter={(_l, p) => p?.[0]?.payload.libelle} {...styleInfobulle} />
        <Bar dataKey="taux_reussite" radius={[8, 8, 0, 0]} maxBarSize={48} isAnimationActive={false}>
          {data.map((s) => <Cell key={s.session_id} fill={s.session_id === active ? `url(#${id})` : '#e0e7ff'} />)}
          <LabelList dataKey="taux_reussite" position="top" fontSize={12} fontWeight={600} fill="#334155" formatter={(v) => `${Math.round(v)} %`} />
        </Bar>
      </BarChart>
    </ResponsiveContainer></div>
  );
}

function TableModules({ modules, aSurveiller }) {
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[720px] text-left text-sm">
        <thead className="text-xs uppercase tracking-wide text-slate-500">
          <tr className="border-b border-slate-100">
            <th scope="col" className="py-2 pr-3 font-medium">Module</th>
            <th scope="col" className="py-2 pr-3 font-medium">Coef.</th>
            <th scope="col" className="py-2 pr-3 font-medium">Moyenne</th>
            <th scope="col" className="py-2 pr-3 font-medium">Médiane</th>
            <th scope="col" className="py-2 pr-3 font-medium">Écart type</th>
            <th scope="col" className="py-2 pr-3 font-medium">Min – max</th>
            <th scope="col" className="w-48 py-2 pr-3 font-medium">Validation (≥ 10)</th>
            <th scope="col" className="py-2 font-medium">Sous 5</th>
          </tr>
        </thead>
        <tbody>
          {modules.map((m) => {
            const alerte = aSurveiller.includes(m.code);
            return (
              <tr key={m.code} className="border-b border-slate-50">
                <td className="py-2.5 pr-3">
                  <p className="font-medium text-slate-800">{m.code} — {m.nom}</p>
                  {alerte && <span className="mt-0.5 inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800"><AlertTriangle className="h-3 w-3" /> À surveiller</span>}
                </td>
                <td className="py-2.5 pr-3 tabular-nums text-slate-600">{m.coefficient}</td>
                <td className="py-2.5 pr-3"><NoteColoree valeur={m.moyenne} suffixe="" /></td>
                <td className="py-2.5 pr-3 tabular-nums text-slate-700">{formatNote(m.mediane)}</td>
                <td className="py-2.5 pr-3 tabular-nums text-slate-700">{formatNote(m.ecart_type)}</td>
                <td className="py-2.5 pr-3 tabular-nums text-slate-700">{formatNote(m.min)} – {formatNote(m.max)}</td>
                <td className="py-2.5 pr-3">
                  <div className="flex items-center gap-2">
                    <div className="h-2 flex-1 overflow-hidden rounded-full bg-slate-100" role="img" aria-label={`${m.taux_validation ?? 0} % de validation`}>
                      <div className={`h-full rounded-full ${alerte ? 'bg-amber-500' : 'bg-emerald-500'}`} style={{ width: `${m.taux_validation ?? 0}%` }} />
                    </div>
                    <span className="w-12 text-right text-xs font-semibold tabular-nums text-slate-700">{m.taux_validation === null ? '—' : `${Math.round(m.taux_validation)} %`}</span>
                  </div>
                </td>
                <td className={`py-2.5 tabular-nums ${m.sous_eliminatoire ? 'font-semibold text-red-700' : 'text-slate-500'}`}>{m.sous_eliminatoire}</td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

export function AnalysePage() {
  const { data: sessions, loading: chargeListe, error: erreurListe, reload: rechargeListe } = useApi('/analyses');
  const [sessionId, setSessionId] = useState('');

  // Par défaut : la session publiée la plus récente, sinon la dernière préparée.
  useEffect(() => {
    if (!sessionId && sessions?.length) {
      const publiees = sessions.filter((s) => s.publiee);
      setSessionId(String((publiees.at(-1) ?? sessions.at(-1)).session_id));
    }
  }, [sessions, sessionId]);

  const { data, loading, error, reload } = useApi(sessionId ? `/analyses/${sessionId}` : null);

  if (erreurListe) return <ErrorState message={erreurListe} onRetry={rechargeListe} />;
  if (chargeListe) return <LoadingSpinner />;

  const stats = data?.statistiques;
  return (
    <>
      <PageHeader title="Analyse des résultats"
        subtitle="Statistiques d’une session de délibération, calculées sur les résultats enregistrés par le jury."
        actions={sessions?.length > 0 && (
          <FilterSelect label="Session analysée" value={sessionId} onChange={setSessionId} placeholder="— Session —" className="w-full max-w-full sm:w-auto"
            options={sessions.map((s) => ({ value: String(s.session_id), label: `${s.libelle}${s.publiee ? '' : ' (non publiée)'}` }))} />
        )} />

      {!sessions?.length ? (
        <EmptyState title="Aucune session préparée" description="L’analyse apparaît dès qu’une session de délibération a été préparée." />
      ) : error ? <ErrorState message={error} onRetry={reload} /> : loading || !data ? <LoadingSpinner /> : (
        <div className="space-y-6">
          <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <StatCard label="Étudiants" value={stats.effectif} icon={Users} hint={`${stats.complets} moyenne${stats.complets > 1 ? 's' : ''} complète${stats.complets > 1 ? 's' : ''}`} />
            <StatCard label="Moyenne de la promotion" value={formatNote(stats.moyenne)} icon={Sigma} tone="blue" hint={`Médiane ${formatNote(stats.mediane)} · écart type ${formatNote(stats.ecart_type)}`} />
            <StatCard label="Taux de réussite" value={pct(data.session.taux_reussite)} icon={TrendingUp} tone="green"
              hint={`${stats.admis} admis${stats.par_compensation ? `, dont ${stats.par_compensation} par compensation` : ''}`} />
            <StatCard label="Écart des moyennes" value={stats.min === null ? '—' : `${formatNote(stats.min)} – ${formatNote(stats.max)}`} icon={Award} tone="amber" hint="Plus basse – plus haute" />
          </div>

          <div className="grid gap-6 xl:grid-cols-2">
            <Carte titre="Répartition des moyennes générales" sousTitre="Nombre d’étudiants par tranche de moyenne (sur 20).">
              <Repartition data={data.repartition} />
            </Carte>
            <Carte titre="Décisions du jury">
              <PieChartCard data={data.decisions.filter((d) => d.total).map((d) => ({ decision: d.libelle, total: d.total, couleur: COULEUR_DECISION[d.decision] }))} height={240} />
            </Carte>
          </div>

          <Carte titre="Résultats par module"
            sousTitre={data.a_surveiller.length
              ? `Moins d’un étudiant sur deux valide ${data.a_surveiller.join(', ')} : module${data.a_surveiller.length > 1 ? 's' : ''} à surveiller.`
              : 'Tous les modules sont validés par au moins la moitié des étudiants.'}>
            <TableModules modules={data.modules} aSurveiller={data.a_surveiller} />
          </Carte>

          <div className="grid gap-6 xl:grid-cols-3">
            <Carte titre="Mentions" sousTitre="Étudiants admis uniquement.">
              <ul className="space-y-3">
                {data.mentions.map((m) => {
                  const pct = stats.admis ? Math.round((m.total / stats.admis) * 100) : 0;
                  return (
                    <li key={m.mention}>
                      <div className="mb-1 flex justify-between text-xs text-slate-600"><span>{m.mention}</span><span className="font-semibold text-slate-800">{m.total}</span></div>
                      <div className="h-2 overflow-hidden rounded-full bg-slate-100"><div className="h-full rounded-full bg-indigo-500" style={{ width: `${pct}%` }} /></div>
                    </li>
                  );
                })}
              </ul>
            </Carte>
            <Carte titre="Meilleures moyennes" className="xl:col-span-2">
              <ol className="divide-y divide-slate-100">
                {data.classement.map((c) => (
                  <li key={c.matricule} className="flex flex-wrap items-center gap-3 py-2">
                    <span className={`flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold ${c.rang === 1 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700'}`}>{c.rang}</span>
                    <span className="min-w-0 flex-1 text-sm"><span className="font-medium text-slate-800">{c.etudiant}</span> <span className="text-slate-500">· {c.matricule}</span></span>
                    <NoteColoree valeur={c.moyenne} />
                    {c.mention && <MentionBadge mention={c.mention} />}
                    <DecisionBadge value={c.decision} />
                  </li>
                ))}
              </ol>
            </Carte>
          </div>

          <Carte titre="Comparaison des sessions" sousTitre="Taux de réussite de chaque session préparée ; la session analysée est en couleur foncée.">
            <Comparaison sessions={sessions} active={Number(sessionId)} />
          </Carte>
        </div>
      )}
    </>
  );
}
