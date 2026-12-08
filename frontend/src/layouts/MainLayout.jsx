import { Suspense, useEffect, useRef, useState } from 'react';
import { ChevronDown, LogOut, Menu, Settings, ShieldCheck, User } from 'lucide-react';
import { Link, Outlet, useLocation, useNavigate } from 'react-router-dom';
import Cloche from '../components/Cloche';
import { LoadingSpinner } from '../components/Feedback';
import { useAuth } from '../hooks/useAuth';
import { useTitrePage } from '../hooks/useTitrePage';
import { useToast } from '../hooks/useToast';
import { ETABLISSEMENT } from '../lib/etablissement';
import { libelle } from '../lib/format';
import Sidebar from './Sidebar';
import { LIBELLES_ROUTES } from './config';

/** Titre de la page déduit de l'URL (aucun libellé codé en dur dans les pages). */
function titreDepuisUrl(pathname) {
  const segments = pathname.split('/').filter(Boolean);
  return LIBELLES_ROUTES[segments[segments.length - 1]] || LIBELLES_ROUTES[segments[0]] || 'Tableau de bord';
}

export default function MainLayout() {
  const { user, logout, anneeActive } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const location = useLocation();
  useTitrePage(titreDepuisUrl(location.pathname));
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const menuRef = useRef(null);

  useEffect(() => { setMenuOpen(false); }, [location.pathname]);

  // Changement de page annoncé aux lecteurs d'écran : le focus va sur le titre
  // de la nouvelle page (qui peut n'apparaître qu'après chargement). On ne le
  // déplace que s'il est sur la page elle-même ou dans le menu, jamais s'il est
  // déjà dans un champ de la nouvelle page.
  useEffect(() => {
    let essais = 0;
    let minuteur;
    const viser = () => {
      const actif = document.activeElement;
      if (actif && actif !== document.body && !actif.closest('aside, nav, header')) return;
      const titre = document.querySelector('main h1');
      if (titre) titre.focus({ preventScroll: true });
      else if (essais++ < 40) minuteur = setTimeout(viser, 50);
    };
    minuteur = setTimeout(viser, 0);
    return () => clearTimeout(minuteur);
  }, [location.pathname]);

  useEffect(() => {
    const fermer = (event) => {
      if (menuRef.current && !menuRef.current.contains(event.target)) setMenuOpen(false);
    };
    document.addEventListener('mousedown', fermer);
    return () => document.removeEventListener('mousedown', fermer);
  }, []);

  const deconnexion = async () => {
    await logout();
    toast.success('Vous êtes déconnecté.');
    navigate('/connexion', { replace: true });
  };

  const initials = `${user?.prenom?.[0] || ''}${user?.nom?.[0] || ''}`.toUpperCase() || 'EX';

  return (
    <div className="flex min-h-screen bg-slate-50">
      <Sidebar
        collapsed={collapsed}
        setCollapsed={setCollapsed}
        mobileOpen={mobileOpen}
        setMobileOpen={setMobileOpen}
      />

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-16 shrink-0 items-center justify-between border-b border-slate-200 bg-white/95 px-4 backdrop-blur sm:px-6">
          <div className="flex items-center gap-3">
            <button type="button" onClick={() => setMobileOpen(true)} aria-label="Ouvrir le menu" className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden">
              <Menu className="h-5 w-5" />
            </button>
            <div>
              <p className="text-[11px] font-medium uppercase tracking-wide text-slate-500">{libelle(user?.role)}</p>
              <p className="text-base font-semibold text-slate-900 sm:text-lg">{titreDepuisUrl(location.pathname)}</p>
            </div>
          </div>

          <div className="flex items-center gap-2 sm:gap-4">
            <span className="hidden items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 sm:inline-flex">
              <ShieldCheck className="h-3.5 w-3.5" /> Session sécurisée
            </span>
            <Cloche />
            <div className="relative" ref={menuRef}>
              <button
                type="button"
                onClick={() => setMenuOpen((open) => !open)}
                aria-expanded={menuOpen}
                aria-haspopup="menu"
                className="flex items-center gap-2 rounded-xl border border-slate-200 px-2 py-1.5 text-left transition hover:bg-slate-50"
              >
                <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-xs font-semibold text-white">{initials}</span>
                <span className="hidden text-sm sm:block">
                  <span className="block font-medium text-slate-800">{user?.prenom} {user?.nom}</span>
                  <span className="block text-[11px] text-slate-500">{user?.email}</span>
                </span>
                <ChevronDown className={`h-4 w-4 text-slate-400 transition ${menuOpen ? 'rotate-180' : ''}`} />
              </button>
              {menuOpen && (
                <div className="absolute right-0 mt-2 w-56 origin-top-right animate-apparition overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-xl" role="menu">
                  <div className="border-b border-slate-100 px-4 py-3">
                    <p className="text-sm font-medium text-slate-800">{user?.nom_complet}</p>
                    <p className="text-xs text-slate-500">{libelle(user?.role)} · {user?.email}</p>
                  </div>
                  <Link to="/profil" role="menuitem" className="flex items-center gap-2 px-4 py-2.5 text-sm text-slate-600 hover:bg-slate-50">
                    <User className="h-4 w-4" /> Mon profil
                  </Link>
                  <Link to="/profil" role="menuitem" className="flex items-center gap-2 px-4 py-2.5 text-sm text-slate-600 hover:bg-slate-50">
                    <Settings className="h-4 w-4" /> Paramètres du compte
                  </Link>
                  <button type="button" role="menuitem" onClick={deconnexion} className="flex w-full items-center gap-2 px-4 py-2.5 text-sm text-red-600 hover:bg-red-50">
                    <LogOut className="h-4 w-4" /> Se déconnecter
                  </button>
                </div>
              )}
            </div>
          </div>
        </header>

        <main className="flex-1 p-4 sm:p-6">
          {/* Clé = section de l'URL : chaque changement de page rejoue le fondu. */}
          <div key={location.pathname.split('/').slice(0, 3).join('/')} className="page-entree mx-auto max-w-[1400px] animate-fondu">
            <Suspense fallback={<LoadingSpinner />}>
              <Outlet />
            </Suspense>
          </div>
        </main>

        <footer className="border-t border-slate-200 px-6 py-3 text-center text-xs text-slate-500">
          ExamNote · {ETABLISSEMENT.court}{anneeActive && ` · Année universitaire ${anneeActive}`}
        </footer>
      </div>
    </div>
  );
}
