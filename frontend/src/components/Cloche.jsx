import { useCallback, useEffect, useRef, useState } from 'react';
import { Bell } from 'lucide-react';
import { useLocation, useNavigate } from 'react-router-dom';
import api from '../lib/api';
import { formatDateTime } from '../lib/format';

const INTERVALLE = 60000; // une minute

/**
 * Cloche de la barre du haut : notifications de l'utilisateur connecté
 * (résultats publiés, notes validées, nouvel examen).
 */
export default function Cloche() {
  const navigate = useNavigate();
  const location = useLocation();
  const [ouvert, setOuvert] = useState(false);
  const [nonLues, setNonLues] = useState(0);
  const [liste, setListe] = useState([]);
  const [secoue, setSecoue] = useState(false);
  const conteneur = useRef(null);
  const bouton = useRef(null);
  const precedent = useRef(0);

  const charger = useCallback(async () => {
    try {
      const { data } = await api.get('/notifications');
      // Nouvelle notification : la cloche oscille une fois.
      if (data.data.non_lues > precedent.current) {
        setSecoue(true);
        setTimeout(() => setSecoue(false), 900);
      }
      precedent.current = data.data.non_lues;
      setNonLues(data.data.non_lues);
      setListe(data.data.notifications);
    } catch {
      // Silencieux : la cloche ne doit jamais bloquer la page.
    }
  }, []);

  // Au changement de page, puis toutes les minutes.
  useEffect(() => { charger(); setOuvert(false); }, [charger, location.pathname]);
  useEffect(() => {
    const minuteur = setInterval(charger, INTERVALLE);
    return () => clearInterval(minuteur);
  }, [charger]);

  useEffect(() => {
    if (!ouvert) return undefined;
    const clic = (event) => {
      if (conteneur.current && !conteneur.current.contains(event.target)) setOuvert(false);
    };
    const touche = (event) => {
      if (event.key === 'Escape') { setOuvert(false); bouton.current?.focus(); }
    };
    document.addEventListener('mousedown', clic);
    document.addEventListener('keydown', touche);
    return () => {
      document.removeEventListener('mousedown', clic);
      document.removeEventListener('keydown', touche);
    };
  }, [ouvert]);

  const ouvrir = async (notification) => {
    if (!notification.lue) {
      precedent.current = Math.max(0, precedent.current - 1);
      setNonLues((n) => Math.max(0, n - 1));
      setListe((l) => l.map((x) => (x.id === notification.id ? { ...x, lue: true } : x)));
      api.post(`/notifications/${notification.id}/lue`).catch(() => {});
    }
    setOuvert(false);
    if (notification.lien) navigate(notification.lien);
  };

  const toutLire = async () => {
    precedent.current = 0;
    setNonLues(0);
    setListe((l) => l.map((x) => ({ ...x, lue: true })));
    await api.post('/notifications/tout-lu').catch(() => {});
  };

  const libelle = nonLues > 0
    ? `Notifications, ${nonLues} non ${nonLues > 1 ? 'lues' : 'lue'}`
    : 'Notifications, aucune non lue';

  return (
    <div className="relative" ref={conteneur}>
      <button
        ref={bouton}
        type="button"
        onClick={() => setOuvert((o) => !o)}
        aria-label={libelle}
        aria-expanded={ouvert}
        aria-controls="panneau-notifications"
        className="relative rounded-xl p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-700"
      >
        <Bell className={`h-5 w-5 origin-top ${secoue ? 'animate-secousse' : ''}`} aria-hidden="true" />
        {nonLues > 0 && (
          <span aria-hidden="true" className="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-600 px-1 text-[11px] font-semibold text-white">
            {nonLues > 9 ? '9+' : nonLues}
          </span>
        )}
      </button>

      {ouvert && (
        <div
          id="panneau-notifications"
          role="region"
          aria-label="Notifications"
          className="absolute right-0 mt-2 w-80 max-w-[calc(100vw-2rem)] origin-top-right animate-apparition overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl"
        >
          <div className="flex items-center justify-between border-b border-slate-100 px-4 py-3">
            <h2 className="text-sm font-semibold text-slate-800">Notifications</h2>
            {nonLues > 0 && (
              <button type="button" onClick={toutLire} className="text-xs font-medium text-indigo-700 hover:underline">
                Tout marquer comme lu
              </button>
            )}
          </div>
          {liste.length === 0 ? (
            <p className="px-4 py-6 text-center text-sm text-slate-500">Aucune notification pour le moment.</p>
          ) : (
            <ul className="max-h-96 divide-y divide-slate-100 overflow-y-auto">
              {liste.map((n) => (
                <li key={n.id}>
                  <button
                    type="button"
                    onClick={() => ouvrir(n)}
                    className={`block w-full px-4 py-3 text-left transition hover:bg-slate-50 ${n.lue ? '' : 'bg-indigo-50/60'}`}
                  >
                    <span className="flex items-center gap-2 text-sm font-medium text-slate-800">
                      {!n.lue && <span className="h-2 w-2 shrink-0 rounded-full bg-indigo-600" aria-hidden="true" />}
                      {n.titre}
                      {!n.lue && <span className="sr-only">(non lue)</span>}
                    </span>
                    <span className="mt-0.5 block text-xs text-slate-600">{n.message}</span>
                    <span className="mt-1 block text-[11px] text-slate-500">{formatDateTime(n.created_at)}</span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}
    </div>
  );
}
