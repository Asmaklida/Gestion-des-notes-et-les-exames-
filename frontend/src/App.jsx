import { lazy } from 'react';
import { Navigate, Outlet, Route, Routes } from 'react-router-dom';
import ProtectedRoute from './components/ProtectedRoute';
import { useAuth } from './hooks/useAuth';
import MainLayout from './layouts/MainLayout';
import { Forbidden, NotFound } from './pages/Erreurs';
import Login from './pages/Login';
import Landing from './pages/Landing';
import { MotDePasseOublie, ReinitialiserMotDePasse } from './pages/MotDePasse';

/*
 * Pages de l'espace connecté chargées à la demande : la page de connexion ne
 * télécharge plus le code des tableaux de bord ni la bibliothèque de graphiques.
 * Le chargement s'affiche dans MainLayout (Suspense autour de la page).
 */
const aLaDemande = (charger, nom) => lazy(() => charger().then((module) => ({ default: module[nom] })));
const dashboards = () => import('./pages/Dashboards');
const admin = () => import('./pages/admin/AdminPages');
const enseignant = () => import('./pages/enseignant/EnseignantPages');
const jury = () => import('./pages/jury/JuryPages');
const etudiant = () => import('./pages/etudiant/EtudiantPages');

const Profil = lazy(() => import('./pages/Profil'));
const AdminDashboard = aLaDemande(dashboards, 'AdminDashboard');
const EnseignantDashboard = aLaDemande(dashboards, 'EnseignantDashboard');
const JuryDashboard = aLaDemande(dashboards, 'JuryDashboard');
const EtudiantDashboard = aLaDemande(dashboards, 'EtudiantDashboard');
const EtudiantsPage = aLaDemande(admin, 'EtudiantsPage');
const EnseignantsPage = aLaDemande(admin, 'EnseignantsPage');
const JurysPage = aLaDemande(admin, 'JurysPage');
const UtilisateursPage = aLaDemande(admin, 'UtilisateursPage');
const FilieresPage = aLaDemande(admin, 'FilieresPage');
const SemestresPage = aLaDemande(admin, 'SemestresPage');
const AnneesPage = aLaDemande(admin, 'AnneesPage');
const ModulesPage = aLaDemande(admin, 'ModulesPage');
const AffectationsPage = aLaDemande(admin, 'AffectationsPage');
const ExamensPage = aLaDemande(admin, 'ExamensPage');
const SuiviNotesPage = aLaDemande(admin, 'SuiviNotesPage');
const SessionsPage = aLaDemande(admin, 'SessionsPage');
const ResultatsAdminPage = aLaDemande(admin, 'ResultatsAdminPage');
const RapportsPage = aLaDemande(admin, 'RapportsPage');
const JournalPage = aLaDemande(() => import('./pages/admin/JournalPage'), 'JournalPage');
const reclamations = () => import('./pages/ReclamationsPages');
const ReclamationsAdminPage = aLaDemande(reclamations, 'ReclamationsAdminPage');
const ReclamationsEnseignantPage = aLaDemande(reclamations, 'ReclamationsEnseignantPage');
const MesReclamationsPage = aLaDemande(reclamations, 'MesReclamationsPage');
const AgendaPage = aLaDemande(() => import('./pages/AgendaPage'), 'AgendaPage');
const AnalysePage = aLaDemande(() => import('./pages/AnalysePage'), 'AnalysePage');
const ModulesEnseignantPage = aLaDemande(enseignant, 'ModulesPage');
const ExamensEnseignantPage = aLaDemande(enseignant, 'ExamensPage');
const SaisieNotesPage = aLaDemande(enseignant, 'SaisieNotesPage');
const HistoriqueNotesPage = aLaDemande(enseignant, 'HistoriqueNotesPage');
const StatistiquesEnseignantPage = aLaDemande(enseignant, 'StatistiquesEnseignantPage');
const JurySessionsPage = aLaDemande(jury, 'JurySessionsPage');
const JuryResultatsPage = aLaDemande(jury, 'JuryResultatsPage');
const PreparationPage = aLaDemande(jury, 'PreparationPage');
const ValidationPage = aLaDemande(jury, 'ValidationPage');
const PublicationPage = aLaDemande(jury, 'PublicationPage');
const ExamensEtudiantPage = aLaDemande(etudiant, 'ExamensEtudiantPage');
const NotesEtudiantPage = aLaDemande(etudiant, 'NotesEtudiantPage');
const ResultatsEtudiantPage = aLaDemande(etudiant, 'ResultatsEtudiantPage');
const RelevePage = aLaDemande(etudiant, 'RelevePage');

const REDIRECTIONS = {
  administrateur: '/admin/dashboard',
  enseignant: '/enseignant/dashboard',
  jury: '/jury/dashboard',
  etudiant: '/etudiant/dashboard',
};

/** Redirection du root selon le rôle connecté. */
function Accueil() {
  const { user } = useAuth();
  return user ? <Navigate to={REDIRECTIONS[user.role] || '/connexion'} replace /> : <Landing />;
}

export default function App() {
  return (
    <Routes>
      <Route path="/" element={<Accueil />} />
      <Route path="/connexion" element={<Login />} />
      <Route path="/mot-de-passe-oublie" element={<MotDePasseOublie />} />
      <Route path="/reinitialiser-mot-de-passe" element={<ReinitialiserMotDePasse />} />
      <Route element={<ProtectedRoute><MainLayout /></ProtectedRoute>}>
        <Route path="/403" element={<Forbidden />} />

        <Route element={<ProtectedRoute roles={['administrateur']}><Outlet /></ProtectedRoute>}>
          <Route path="/admin/dashboard" element={<AdminDashboard />} />
          <Route path="/admin/etudiants" element={<EtudiantsPage />} />
          <Route path="/admin/enseignants" element={<EnseignantsPage />} />
          <Route path="/admin/jurys" element={<JurysPage />} />
          <Route path="/admin/utilisateurs" element={<UtilisateursPage />} />
          <Route path="/admin/filieres" element={<FilieresPage />} />
          <Route path="/admin/semestres" element={<SemestresPage />} />
          <Route path="/admin/annees-universitaires" element={<AnneesPage />} />
          <Route path="/admin/modules" element={<ModulesPage />} />
          <Route path="/admin/affectations" element={<AffectationsPage />} />
          <Route path="/admin/examens" element={<ExamensPage />} />
          <Route path="/admin/agenda" element={<AgendaPage />} />
          <Route path="/admin/analyses" element={<AnalysePage />} />
          <Route path="/admin/suivi-notes" element={<SuiviNotesPage />} />
          <Route path="/admin/sessions" element={<SessionsPage />} />
          <Route path="/admin/resultats" element={<ResultatsAdminPage />} />
          <Route path="/admin/journal" element={<JournalPage />} />
          <Route path="/admin/reclamations" element={<ReclamationsAdminPage />} />
        </Route>

        <Route element={<ProtectedRoute roles={['enseignant']}><Outlet /></ProtectedRoute>}>
          <Route path="/enseignant/dashboard" element={<EnseignantDashboard />} />
          <Route path="/enseignant/modules" element={<ModulesEnseignantPage />} />
          <Route path="/enseignant/examens" element={<ExamensEnseignantPage />} />
          <Route path="/enseignant/agenda" element={<AgendaPage />} />
          <Route path="/enseignant/saisie-notes" element={<SaisieNotesPage />} />
          <Route path="/enseignant/historique-notes" element={<HistoriqueNotesPage />} />
          <Route path="/enseignant/reclamations" element={<ReclamationsEnseignantPage />} />
          <Route path="/enseignant/statistiques" element={<StatistiquesEnseignantPage />} />
        </Route>

        <Route element={<ProtectedRoute roles={['jury']}><Outlet /></ProtectedRoute>}>
          <Route path="/jury/dashboard" element={<JuryDashboard />} />
          <Route path="/jury/sessions" element={<JurySessionsRoute />} />
          <Route path="/jury/sessions/:id" element={<JurySessionsRoute />} />
          <Route path="/jury/resultats" element={<JuryResultatsPage />} />
          <Route path="/jury/analyses" element={<AnalysePage />} />
          <Route path="/jury/agenda" element={<AgendaPage />} />
          <Route path="/jury/preparation" element={<PreparationPage />} />
          <Route path="/jury/validation" element={<ValidationPage />} />
          <Route path="/jury/publication" element={<PublicationPage />} />
          <Route path="/jury/rapports" element={<RapportsRoute />} />
        </Route>

        <Route element={<ProtectedRoute roles={['etudiant']}><Outlet /></ProtectedRoute>}>
          <Route path="/etudiant/dashboard" element={<EtudiantDashboard />} />
          <Route path="/etudiant/examens" element={<ExamensEtudiantPage />} />
          <Route path="/etudiant/agenda" element={<AgendaPage />} />
          <Route path="/etudiant/notes" element={<NotesEtudiantPage />} />
          <Route path="/etudiant/resultats" element={<ResultatsEtudiantPage />} />
          <Route path="/etudiant/releve" element={<RelevePage />} />
          <Route path="/etudiant/reclamations" element={<MesReclamationsPage />} />
        </Route>

        <Route path="/profil" element={<Profil />} />
        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
  );
}

const JurySessionsRoute = () => <JurySessionsPage />;
const RapportsRoute = () => <RapportsPage />;
