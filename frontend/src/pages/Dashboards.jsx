import {
  Activity, AlertCircle, BarChart3, BookOpen, CalendarClock, CheckCircle2, ClipboardCheck,
  ClipboardList, FileText, GraduationCap, Gavel, PenLine, Send, TrendingUp, UserCheck, Users,
} from 'lucide-react';
import { Link } from 'react-router-dom';
import { BarChartCard, MoyennesModulesChart, PieChartCard, ProgressionList } from '../components/Charts';
import { EmptyState, ErrorState, SkeletonLoader } from '../components/Feedback';
import { DecisionBadge, FriseParcours, JaugeMoyenne, MentionBadge, NoteColoree } from '../components/Resultats';
import { PageHeader, StatCard, StatusBadge } from '../components/Ui';
import { useAuth } from '../hooks/useAuth';
import { useApi } from '../hooks/useApi';
import { formatDate, formatNote, formatPct, libelle, libelleEpreuve } from '../lib/format';

function DashboardWrapper({ children, titre, sousTitre, actions }) {
  const { data, loading, error, reload } = useApi('/dashboard');
  return (
    <>
      <PageHeader title={titre} subtitle={sousTitre} actions={actions} />
      {loading ? <SkeletonLoader rows={6} />
        : error ? <ErrorState message={error} onRetry={reload} />
          : children(data)}
    </>
  );
}

const LienAction = ({ to, children, icon: Icon }) => (
  <Link to={to} className="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-3.5 py-2 text-sm font-medium text-white transition hover:bg-indigo-700">
    {Icon && <Icon className="h-4 w-4" />} {children}
  </Link>
);

export function AdminDashboard() {
  const { data, loading, error, reload } = useApi('/dashboard');
  if (loading) return <><PageHeader title="Tableau de bord" /><SkeletonLoader rows={6} /></>;
  if (error) return <><PageHeader title="Tableau de bord" /><ErrorState message={error} onRetry={reload} /></>;

  const stats = data.statistiques || {};
  const graphes = data.graphiques || {};
  return (
    <>
      <PageHeader
        title="Tableau de bord administrateur"
        subtitle="Vue d’ensemble de l’activité académique et des résultats."
        actions={<LienAction to="/admin/sessions" icon={Gavel}>Délibérations</LienAction>}
      />
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label="Étudiants" value={stats.etudiants} icon={GraduationCap} hint="Toutes années confondues" />
        <StatCard label="Enseignants" value={stats.enseignants} icon={Users} tone="blue" />
        <StatCard label="Examens à venir" value={stats.examens_programmes} icon={CalendarClock} tone="amber" />
        <StatCard label="Taux de réussite" value={stats.taux_reussite !== undefined ? `${String(stats.taux_reussite).replace('.', ',')} %` : '—'} icon={TrendingUp} tone="green" hint="Sessions publiées" />
      </div>

      <div className="mt-6 grid gap-6 xl:grid-cols-3">
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card xl:col-span-2">
          <div className="mb-4 flex items-center justify-between">
            <div><h2 className="font-semibold text-slate-800">Étudiants par filière</h2><p className="text-xs text-slate-500">Répartition des inscriptions</p></div>
            <BarChart3 className="h-5 w-5 text-slate-300" />
          </div>
          <BarChartCard data={graphes.etudiants_par_filiere} xKey="filiere" yKey="etudiants" label="Étudiants" color="#6366f1" />
        </div>
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
          <h2 className="font-semibold text-slate-800">Décisions du jury</h2>
          <p className="mb-4 text-xs text-slate-500">Toutes sessions confondues</p>
          <PieChartCard data={graphes.decisions_jury} />
        </div>
      </div>

      <div className="mt-6 grid gap-6 xl:grid-cols-3">
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card xl:col-span-2">
          <h2 className="mb-4 font-semibold text-slate-800">Progression de la saisie des notes</h2>
          <ProgressionList data={graphes.progression_saisie} />
        </div>
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
          <h2 className="mb-4 font-semibold text-slate-800">Taux de réussite par filière</h2>
          <BarChartCard data={graphes.reussite_par_filiere} xKey="filiere" yKey="taux" label="Taux de réussite" color="#10b981" suffixe=" %" height={240} />
        </div>
      </div>

      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <div className="min-w-0 rounded-xl border border-slate-200 bg-white shadow-card">
          <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Prochains examens</h2></div>
          {data.examens_a_venir?.length ? (
            <div className="divide-y divide-slate-100">
              {data.examens_a_venir.map((e) => (
                <div key={e.id} className="flex items-center justify-between px-5 py-3">
                  <div>
                    <p className="text-sm font-medium text-slate-800">{e.module}</p>
                    <p className="text-xs text-slate-500">{e.filiere} · {e.salle || 'Salle à définir'}</p>
                  </div>
                  <div className="text-right">
                    <p className="text-sm font-medium text-indigo-600">{formatDate(e.date_examen)}</p>
                    <p className="text-xs text-slate-500">{e.heure_debut || '—'}</p>
                  </div>
                </div>
              ))}
            </div>
          ) : <EmptyState title="Aucun examen programmé" />}
        </div>
        <div className="min-w-0 rounded-xl border border-slate-200 bg-white shadow-card">
          <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Activité récente</h2></div>
          {data.activites_recentes?.length ? (
            <div className="divide-y divide-slate-100">
              {data.activites_recentes.map((a) => (
                <div key={a.id} className="flex items-start gap-3 px-5 py-3">
                  <Activity className="mt-0.5 h-4 w-4 shrink-0 text-indigo-500" />
                  <div className="min-w-0 flex-1">
                    <p className="truncate text-sm text-slate-700">{a.texte}</p>
                    <p className="text-xs text-slate-500">{a.detail} · {a.date}</p>
                  </div>
                </div>
              ))}
            </div>
          ) : <EmptyState title="Aucune activité récente" />}
        </div>
      </div>
    </>
  );
}

export function EnseignantDashboard() {
  const { user } = useAuth();
  return (
    <DashboardWrapper
      titre={`Bonjour ${user?.prenom || ''}, bienvenue dans votre espace`}
      sousTitre="Suivez vos modules, vos examens et la saisie des notes."
      actions={<LienAction to="/enseignant/saisie-notes" icon={PenLine}>Saisir des notes</LienAction>}
    >
      {(data) => {
        const stats = data.statistiques || {};
        return (
          <>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
              <StatCard label="Modules affectés" value={stats.modules} icon={BookOpen} />
              <StatCard label="Examens à venir" value={stats.examens_a_venir} icon={CalendarClock} tone="amber" />
              <StatCard label="Notes à saisir" value={stats.notes_a_saisir} icon={PenLine} tone="red" />
              <StatCard label="Notes validées" value={stats.notes_validees} icon={CheckCircle2} tone="green" hint={`Progression ${formatPct(stats.progression)}`} />
            </div>
            <div className="mt-6 grid gap-6 xl:grid-cols-2">
              <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
                <h2 className="mb-4 font-semibold text-slate-800">Moyennes par module</h2>
                <MoyennesModulesChart data={data.graphiques?.moyennes_par_module} xKey="code" nomKey="module" />
              </div>
              <div className="rounded-xl border border-slate-200 bg-white shadow-card">
                <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Mes prochains examens</h2></div>
                {data.examens_a_venir?.length ? (
                  <div className="divide-y divide-slate-100">
                    {data.examens_a_venir.map((e) => (
                      <div key={e.id} className="flex items-center justify-between px-5 py-3">
                        <div><p className="text-sm font-medium text-slate-800">{e.module}</p><p className="text-xs text-slate-500">{libelle(e.type)} · {e.salle}</p></div>
                        <p className="text-sm font-medium text-indigo-600">{formatDate(e.date_examen)}</p>
                      </div>
                    ))}
                  </div>
                ) : <EmptyState title="Aucun examen à venir" />}
              </div>
            </div>
            <div className="mt-6 rounded-xl border border-slate-200 bg-white shadow-card">
              <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Mes modules</h2></div>
              <div className="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-3">
                {data.modules?.map((m) => (
                  <div key={m.id} className="rounded-lg border border-slate-200 p-3">
                    <p className="text-sm font-medium text-slate-800">{m.module}</p>
                    <p className="mt-1 text-xs text-slate-500">{m.code} · {m.filiere} · {m.semestre}</p>
                  </div>
                )) || <EmptyState title="Aucun module affecté" />}
              </div>
            </div>
          </>
        );
      }}
    </DashboardWrapper>
  );
}

export function JuryDashboard() {
  return (
    <DashboardWrapper
      titre="Espace jury"
      sousTitre="Préparez, validez et publiez les décisions de délibération."
      actions={<LienAction to="/jury/sessions" icon={Gavel}>Voir les sessions</LienAction>}
    >
      {(data) => {
        const stats = data.statistiques || {};
        return (
          <>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
              <StatCard label="Étudiants à délibérer" value={stats.etudiants_a_deliberer} icon={ClipboardList} />
              <StatCard label="Résultats incomplets" value={stats.resultats_incomplets} icon={AlertCircle} tone="amber" />
              <StatCard label="Admis (proposés)" value={stats.admis} icon={CheckCircle2} tone="green" />
              <StatCard label="Sessions en attente" value={stats.sessions_en_attente} icon={Gavel} tone="blue" />
            </div>
            <div className="mt-6 grid gap-6 xl:grid-cols-2">
              <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
                <h2 className="mb-4 font-semibold text-slate-800">Répartition des propositions</h2>
                <PieChartCard data={data.graphiques?.decisions} />
              </div>
              <div className="rounded-xl border border-slate-200 bg-white shadow-card">
                <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Mes sessions</h2></div>
                {data.sessions?.length ? (
                  <div className="divide-y divide-slate-100">
                    {data.sessions.map((s) => (
                      <Link key={s.id} to={`/jury/sessions/${s.id}`} className="flex items-center justify-between px-5 py-3 transition hover:bg-slate-50">
                        <div><p className="text-sm font-medium text-slate-800">{s.filiere} · {s.semestre}</p><p className="text-xs text-slate-500">{s.annee} · {formatDate(s.date_deliberation)}</p></div>
                        <StatusBadge value={s.statut} />
                      </Link>
                    ))}
                  </div>
                ) : <EmptyState title="Aucune session affectée" description="Contactez l’administrateur pour être ajouté à une session." />}
              </div>
            </div>
            <div className="mt-6 grid gap-4 sm:grid-cols-3">
              <StatCard label="Rattrapage proposés" value={stats.rattrapage} icon={ClipboardCheck} tone="amber" />
              <StatCard label="Ajournés proposés" value={stats.ajournes} icon={AlertCircle} tone="red" />
              <StatCard label="Actions rapides" value={<Link className="text-sm font-medium text-indigo-600 hover:underline" to="/jury/publication"><Send className="mr-1 inline h-4 w-4" />Publier</Link>} icon={FileText} tone="blue" />
            </div>
          </>
        );
      }}
    </DashboardWrapper>
  );
}

export function EtudiantDashboard() {
  const { data, loading, error, reload } = useApi('/dashboard');
  if (loading) return <><PageHeader title="Tableau de bord" /><SkeletonLoader rows={5} /></>;
  if (error) return <><PageHeader title="Tableau de bord" /><ErrorState message={error} onRetry={reload} /></>;

  const resultat = data.resultat;
  const stats = data.statistiques || {};
  return (
    <>
      <PageHeader title="Mon tableau de bord" subtitle="Votre parcours académique et vos résultats publiés." actions={<LienAction to="/etudiant/releve" icon={FileText}>Télécharger mon relevé</LienAction>} />
      <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <StatCard label="Moyenne générale" value={formatNote(stats.moyenne_generale)} icon={TrendingUp} tone="green" />
        <StatCard label="Modules validés" value={stats.modules_valides} icon={BookOpen} />
        <StatCard label="Décision du jury" value={stats.decision_finale ? libelle(stats.decision_finale) : 'En attente'} icon={UserCheck} tone="amber" />
        <StatCard label="Examens à venir" value={stats.examens_a_venir} icon={CalendarClock} tone="blue" />
      </div>

      {!resultat?.disponible && (
        <div className="mt-6 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
          <AlertCircle className="mt-0.5 h-5 w-5 shrink-0" />
          <div><p className="font-medium">Résultats non disponibles</p><p className="mt-1">{resultat?.message || 'Les résultats ne sont pas encore publiés.'}</p></div>
        </div>
      )}

      {(resultat?.disponible || resultat?.historique?.length > 0) && (
        <div className="mt-6 grid gap-6 xl:grid-cols-3">
          {resultat?.disponible && (
            <section className="flex items-center gap-5 rounded-xl border border-slate-200 bg-white p-5 shadow-card" aria-labelledby="titre-mon-resultat">
              <JaugeMoyenne valeur={resultat.donnees?.moyenne_generale} taille={112} />
              <div className="space-y-2">
                <h2 id="titre-mon-resultat" className="font-semibold text-slate-800">Mon résultat</h2>
                <p className="text-xs text-slate-500">{resultat.inscription?.semestre} · {resultat.inscription?.annee_universitaire}</p>
                <MentionBadge mention={resultat.mention} />
                <div><DecisionBadge value={resultat.decision_finale} compensation={Boolean(resultat.compensation)} vide="En attente" /></div>
              </div>
            </section>
          )}
          <div className={`min-w-0 ${resultat?.disponible ? 'xl:col-span-2' : 'xl:col-span-3'}`}>
            <FriseParcours historique={resultat?.historique} bilans={resultat?.bilans_annuels} />
          </div>
        </div>
      )}

      <div className="mt-6 grid gap-6 xl:grid-cols-2">
        <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
          <h2 className="mb-4 font-semibold text-slate-800">Performances par module</h2>
          <MoyennesModulesChart data={data.graphiques?.performances} xKey="module" />
        </div>
        <div className="rounded-xl border border-slate-200 bg-white shadow-card">
          <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Dernières notes validées</h2></div>
          {data.dernieres_notes?.length ? (
            <div className="divide-y divide-slate-100">
              {data.dernieres_notes.map((n) => (
                <div key={n.id} className="flex items-center justify-between px-5 py-3">
                  <div><p className="text-sm font-medium text-slate-800">{n.examen}</p><p className="text-xs text-slate-500">{libelleEpreuve(n)}{libelleEpreuve(n) ? ' · ' : ''}<NoteColoree valeur={n.valeur} absence={n.absence} /></p></div>
                  <StatusBadge value={n.statut} />
                </div>
              ))}
            </div>
          ) : <EmptyState title="Aucune note publiée" />}
        </div>
      </div>

      <div className="mt-6 rounded-xl border border-slate-200 bg-white shadow-card">
        <div className="border-b border-slate-100 px-5 py-4"><h2 className="font-semibold text-slate-800">Prochains examens</h2></div>
        {data.examens_a_venir?.length ? (
          <div className="divide-y divide-slate-100">
            {data.examens_a_venir.map((e) => (
              <div key={e.id} className="flex items-center justify-between px-5 py-3">
                <div><p className="text-sm font-medium text-slate-800">{e.module}</p><p className="text-xs text-slate-500">{libelle(e.type)} · {e.salle}</p></div>
                <p className="text-sm font-medium text-indigo-600">{formatDate(e.date_examen)}</p>
              </div>
            ))}
          </div>
        ) : <EmptyState title="Aucun examen programmé" />}
      </div>
    </>
  );
}
