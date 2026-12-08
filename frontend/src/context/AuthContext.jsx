import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { AuthContext } from './contexts';
import api, { getToken, marquerSessionExpiree, setToken } from '../lib/api';


export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [anneeActive, setAnneeActive] = useState(null);
  const [loading, setLoading] = useState(true);
  // Incrémenté à chaque changement de session : permet d'ignorer une réponse
  // de /me arrivée après une connexion/déconnexion plus récente.
  const sessionVersion = useRef(0);

  const charger = useCallback(async () => {
    const version = ++sessionVersion.current;
    if (!getToken()) {
      setUser(null);
      setLoading(false);
      return;
    }
    try {
      const { data } = await api.get('/me');
      if (version !== sessionVersion.current) return;
      setUser(data.data.user);
      setAnneeActive(data.data.annee_active ?? null);
    } catch {
      if (version !== sessionVersion.current) return;
      setToken(null);
      setUser(null);
    } finally {
      if (version === sessionVersion.current) setLoading(false);
    }
  }, []);

  useEffect(() => {
    charger();
    return () => { sessionVersion.current += 1; };
  }, [charger]);

  const login = useCallback(async (email, password) => {
    sessionVersion.current += 1;
    try {
      const { data } = await api.post('/login', { email, password });
      setToken(data.data.token);
      marquerSessionExpiree(false);
      setUser(data.data.user);
      setAnneeActive(data.data.annee_active ?? null);
      return data.data;
    } finally {
      // La vérification initiale peut avoir été invalidée avant de terminer :
      // c'est cette connexion qui met fin à l'attente de session.
      setLoading(false);
    }
  }, []);

  const logout = useCallback(async () => {
    sessionVersion.current += 1;
    try { await api.post('/logout'); } catch { /* déconnexion locale même si le réseau échoue */ }
    setToken(null);
    setUser(null);
    setLoading(false);
  }, []);

  const value = useMemo(() => ({
    user,
    anneeActive,
    loading,
    login,
    logout,
    // Profil modifié (nom, photo…) : met à jour l'utilisateur affiché partout.
    majUtilisateur: setUser,
    est: (...roles) => Boolean(user && roles.includes(user.role)),
    estAuthentifie: Boolean(user),
  }), [user, anneeActive, loading, login, logout]);

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

