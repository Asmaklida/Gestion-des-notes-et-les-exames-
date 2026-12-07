import { act, fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { AuthProvider } from '../context/AuthContext';
import { useAuth } from '../hooks/useAuth';
import api, { getToken, setToken } from '../lib/api';

vi.mock('../lib/api', () => ({
  default: { get: vi.fn(), post: vi.fn() },
  getToken: vi.fn(() => 'ancien-token'),
  setToken: vi.fn(),
  marquerSessionExpiree: vi.fn(),
}));

function Consommateur() {
  const { user, loading, login } = useAuth();
  return (
    <div>
      <p data-testid="role">{user?.role ?? 'aucun'}</p>
      <p data-testid="loading">{String(loading)}</p>
      <button type="button" onClick={() => login('etudiant@example.com', 'Demo@1234')}>Connexion</button>
    </div>
  );
}

describe('AuthProvider', () => {
  it('ignore une réponse de /me arrivant après une connexion plus récente', async () => {
    let resoudreMe;
    const sessionEnAttente = new Promise((resolve) => { resoudreMe = resolve; });

    getToken.mockReturnValue('ancien-token');
    api.get.mockReturnValue(sessionEnAttente);
    api.post.mockImplementation(async (url) => {
      if (url === '/login') {
        return {
          data: {
            data: {
              token: 'nouveau-token',
              user: { prenom: 'Ayoub', role: 'etudiant' },
              redirect: '/etudiant/dashboard',
            },
          },
        };
      }
      return { data: {} };
    });

    render(<AuthProvider><Consommateur /></AuthProvider>);

    await act(async () => {
      fireEvent.click(screen.getByRole('button', { name: 'Connexion' }));
    });
    expect(screen.getByTestId('role')).toHaveTextContent('etudiant');

    // La vérification de l'ancienne session se termine après la connexion :
    // elle ne doit pas écraser le nouvel utilisateur.
    await act(async () => {
      resoudreMe({ data: { data: { user: { prenom: 'Karim', role: 'enseignant' } } } });
    });

    expect(screen.getByTestId('role')).toHaveTextContent('etudiant');
    expect(screen.getByTestId('loading')).toHaveTextContent('false');
    expect(setToken).toHaveBeenCalledWith('nouveau-token');
  });
});
