import { render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ProtectedRoute from '../components/ProtectedRoute';
import { useAuth } from '../hooks/useAuth';

vi.mock('../hooks/useAuth', () => ({ useAuth: vi.fn() }));

function rendre(roles) {
  return render(
    <MemoryRouter initialEntries={['/prive']}>
      <Routes>
        <Route path="/connexion" element={<p>Page de connexion</p>} />
        <Route path="/403" element={<p>Accès refusé</p>} />
        <Route
          path="/prive"
          element={<ProtectedRoute roles={roles}><p>Espace privé</p></ProtectedRoute>}
        />
      </Routes>
    </MemoryRouter>
  );
}

describe('ProtectedRoute', () => {
  beforeEach(() => {
    useAuth.mockReturnValue({ user: null, loading: false });
  });

  it('affiche un indicateur pendant la vérification de session', () => {
    useAuth.mockReturnValue({ user: null, loading: true });
    rendre();
    expect(screen.getByText(/Vérification de votre session/)).toBeInTheDocument();
  });

  it('redirige un visiteur non connecté vers la connexion', () => {
    rendre(['administrateur']);
    expect(screen.getByText('Page de connexion')).toBeInTheDocument();
  });

  it('redirige un rôle non autorisé vers la page 403', () => {
    useAuth.mockReturnValue({ user: { role: 'etudiant' }, loading: false });
    rendre(['administrateur']);
    expect(screen.getByText('Accès refusé')).toBeInTheDocument();
  });

  it('affiche la page pour un rôle autorisé', () => {
    useAuth.mockReturnValue({ user: { role: 'administrateur' }, loading: false });
    rendre(['administrateur']);
    expect(screen.getByText('Espace privé')).toBeInTheDocument();
  });
});
