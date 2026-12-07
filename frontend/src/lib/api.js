import axios from 'axios';

/**
 * Client Axios centralisé : toute l'application utilise ce seul client.
 * Le token Sanctum est conservé dans localStorage pour survivre aux rechargements.
 */
const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8000/api',
  headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
  timeout: 20000,
});

const TOKEN_KEY = 'examflow_token';

export const getToken = () => localStorage.getItem(TOKEN_KEY);
export const setToken = (token) => {
  if (token) localStorage.setItem(TOKEN_KEY, token);
  else localStorage.removeItem(TOKEN_KEY);
};

/** « Votre session a expiré » : affiché par la page de connexion jusqu'à la prochaine connexion réussie. */
const CLE_SESSION_EXPIREE = 'examnote_session_expiree';
export const sessionExpiree = () => sessionStorage.getItem(CLE_SESSION_EXPIREE) === '1';
export const marquerSessionExpiree = (valeur) => {
  if (valeur) sessionStorage.setItem(CLE_SESSION_EXPIREE, '1');
  else sessionStorage.removeItem(CLE_SESSION_EXPIREE);
};

api.interceptors.request.use((config) => {
  const token = getToken();
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const status = error.response?.status;
    if (status === 401 && !error.config?.url?.includes('/login')) {
      // Un jeton refusé = session expirée (8 h) ou fermée ailleurs (mot de passe changé).
      // Mémorisé hors de l'URL : la redirection de React Router vers /connexion
      // peut devancer celle-ci, et le message doit s'afficher dans les deux cas.
      if (getToken()) marquerSessionExpiree(true);
      setToken(null);
      if (window.location.pathname !== '/connexion') {
        window.location.assign('/connexion');
      }
    }
    error.messageApi = error.response?.data?.message || error.message || 'Une erreur est survenue.';
    error.errorsApi = error.response?.data?.errors || {};
    return Promise.reject(error);
  }
);

/** Déclenche un téléchargement de fichier (PDF/Excel) avec le token d'authentification. */
export async function downloadFile(url, filename) {
  const response = await api.get(url, { responseType: 'blob' });
  const blobUrl = window.URL.createObjectURL(new Blob([response.data]));
  const link = document.createElement('a');
  link.href = blobUrl;
  link.setAttribute('download', filename);
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.URL.revokeObjectURL(blobUrl);
}

export default api;
