import { Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { LoadingSpinner } from './Feedback';

/** Contrôle d'accès frontend : complément (jamais un remplacement) des middlewares API. */
export default function ProtectedRoute({ roles, children }) {
  const { user, loading } = useAuth();
  const location = useLocation();

  if (loading) return <LoadingSpinner label="Vérification de votre session…" className="min-h-screen" />;
  if (!user) return <Navigate to="/connexion" replace state={{ from: location.pathname }} />;
  if (roles?.length && !roles.includes(user.role)) return <Navigate to="/403" replace />;

  return children;
}
