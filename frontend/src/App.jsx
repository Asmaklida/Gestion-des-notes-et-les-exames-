import { Navigate, Outlet, Route, Routes } from 'react-router-dom';
import ProtectedRoute from './components/ProtectedRoute';
import { useAuth } from './hooks/useAuth';
import MainLayout from './layouts/MainLayout';
import { Forbidden, NotFound } from './pages/Erreurs';
import Login from './pages/Login';
import Landing from './pages/Landing';
import { MotDePasseOublie, ReinitialiserMotDePasse } from './pages/MotDePasse';
import Profil from './pages/Profil';
import { AdminDashboard, EnseignantDashboard, EtudiantDashboard, JuryDashboard } from './pages/Dashboards';
import {
  AffectationsPage, AnneesPage, EtudiantsPage, ExamensPage, FilieresPage, JurysPage,
  ModulesPage, ResultatsAdminPage, SemestresPage, SessionsPage, SuiviNotesPage, UtilisateursPage,
  EnseignantsPage,
} from './pages/admin/AdminPages';
import {
  ExamensPage as ExamensEnseignantPage, HistoriqueNotesPage, ModulesPage as ModulesEnseignantPage,
  SaisieNotesPage, StatistiquesEnseignantPage,
} from './pages/enseignant/EnseignantPages';
import {
  JuryResultatsPage, PreparationPage, PublicationPage, ValidationPage,
} from './pages/jury/JuryPages';
import {
  ExamensEtudiantPage, NotesEtudiantPage, RelevePage, ResultatsEtudiantPage,
} from './pages/etudiant/EtudiantPages';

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
          <Route path="/admin/suivi-notes" element={<SuiviNotesPage />} />
          <Route path="/admin/sessions" element={<SessionsPage />} />
          <Route path="/admin/resultats" element={<ResultatsAdminPage />} />
        </Route>

        <Route element={<ProtectedRoute roles={['enseignant']}><Outlet /></ProtectedRoute>}>
          <Route path="/enseignant/dashboard" element={<EnseignantDashboard />} />
          <Route path="/enseignant/modules" element={<ModulesEnseignantPage />} />
          <Route path="/enseignant/examens" element={<ExamensEnseignantPage />} />
          <Route path="/enseignant/saisie-notes" element={<SaisieNotesPage />} />
          <Route path="/enseignant/historique-notes" element={<HistoriqueNotesPage />} />
          <Route path="/enseignant/statistiques" element={<StatistiquesEnseignantPage />} />
        </Route>

        <Route element={<ProtectedRoute roles={['jury']}><Outlet /></ProtectedRoute>}>
          <Route path="/jury/dashboard" element={<JuryDashboard />} />
          <Route path="/jury/sessions" element={<JurySessionsRoute />} />
          <Route path="/jury/sessions/:id" element={<JurySessionsRoute />} />
          <Route path="/jury/resultats" element={<JuryResultatsPage />} />
          <Route path="/jury/preparation" element={<PreparationPage />} />
          <Route path="/jury/validation" element={<ValidationPage />} />
          <Route path="/jury/publication" element={<PublicationPage />} />
          <Route path="/jury/rapports" element={<RapportsRoute />} />
        </Route>

        <Route element={<ProtectedRoute roles={['etudiant']}><Outlet /></ProtectedRoute>}>
          <Route path="/etudiant/dashboard" element={<EtudiantDashboard />} />
          <Route path="/etudiant/examens" element={<ExamensEtudiantPage />} />
          <Route path="/etudiant/notes" element={<NotesEtudiantPage />} />
          <Route path="/etudiant/resultats" element={<ResultatsEtudiantPage />} />
          <Route path="/etudiant/releve" element={<RelevePage />} />
        </Route>

        <Route path="/profil" element={<Profil />} />
        <Route path="*" element={<NotFound />} />
      </Route>
    </Routes>
  );
}

/* Petits wrappers locaux pour éviter les imports circulaires dans la liste des routes. */
import { JurySessionsPage } from './pages/jury/JuryPages';
import { RapportsPage } from './pages/admin/AdminPages';
const JurySessionsRoute = () => <JurySessionsPage />;
const RapportsRoute = () => <RapportsPage />;
