import { useEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight, Search, X } from 'lucide-react';
import { iconeDeLaPage } from '../layouts/icones';
import { libelle } from '../lib/format';

const TONES = {
  brouillon: 'bg-slate-100 text-slate-700',
  en_cours: 'bg-blue-50 text-blue-700',
  valide: 'bg-emerald-50 text-emerald-700',
  publie: 'bg-indigo-50 text-indigo-700',
  admis: 'bg-emerald-50 text-emerald-700',
  rattrapage: 'bg-amber-50 text-amber-700',
  ajourne: 'bg-red-50 text-red-700',
  incomplet: 'bg-orange-50 text-orange-700',
  actif: 'bg-emerald-50 text-emerald-700',
  inactif: 'bg-red-50 text-red-700',
  termine: 'bg-emerald-50 text-emerald-700',
  programme: 'bg-blue-50 text-blue-700',
  normale: 'bg-slate-100 text-slate-700',
  en_attente: 'bg-amber-50 text-amber-700',
  acceptee: 'bg-emerald-50 text-emerald-700',
  rejetee: 'bg-red-50 text-red-700',
};

export function StatusBadge({ value, children }) {
  const key = String(value ?? '').toLowerCase();
  return (
    <span className={`inline-flex rounded-full px-2.5 py-1 text-xs font-medium ${TONES[key] || 'bg-slate-100 text-slate-700'}`}>
      {children ?? libelle(value)}
    </span>
  );
}

/**
 * Les compteurs entiers (40 étudiants, 12 examens…) défilent de 0 à leur valeur
 * en 0,6 s. Pas d'animation si le système demande de réduire les animations,
 * ni pour les textes (« Admis », « 14,83 », « 71,4 % »).
 */
function useCompteur(cible) {
  const anime = Number.isInteger(cible) && cible > 0
    && typeof window !== 'undefined' && typeof window.matchMedia === 'function'
    && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const [valeur, setValeur] = useState(0);

  useEffect(() => {
    if (!anime) return undefined;
    const debut = performance.now();
    let image;
    const pas = (maintenant) => {
      const avancement = Math.min(1, (maintenant - debut) / 600);
      setValeur(Math.round(cible * (1 - (1 - avancement) ** 3)));
      if (avancement < 1) image = requestAnimationFrame(pas);
    };
    image = requestAnimationFrame(pas);
    return () => cancelAnimationFrame(image);
  }, [cible, anime]);

  return anime ? valeur : cible;
}

/** Photo de profil, ou initiales sur fond coloré si l'utilisateur n'en a pas. */
export function Avatar({ user, className = 'h-8 w-8 rounded-lg text-xs' }) {
  const initiales = `${user?.prenom?.[0] || ''}${user?.nom?.[0] || ''}`.toUpperCase() || 'EX';
  if (user?.photo_url) {
    return <img src={user.photo_url} alt="" className={`shrink-0 object-cover ${className}`} />;
  }
  return <span aria-hidden="true" className={`flex shrink-0 items-center justify-center bg-indigo-600 font-semibold text-white ${className}`}>{initiales}</span>;
}

export function StatCard({ label, value, icon: Icon, hint, tone = 'indigo' }) {
  const affiche = useCompteur(value);
  const tones = {
    indigo: 'bg-indigo-50 text-indigo-600',
    green: 'bg-emerald-50 text-emerald-600',
    amber: 'bg-amber-50 text-amber-600',
    red: 'bg-red-50 text-red-600',
    blue: 'bg-blue-50 text-blue-600',
  };
  return (
    <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-card transition duration-200 hover:-translate-y-0.5 hover:shadow-md">
      <div className="flex items-start justify-between gap-3">
        <div>
          <p className="text-xs font-medium uppercase tracking-wide text-slate-500">{label}</p>
          <p className="mt-2 text-2xl font-semibold tabular-nums text-slate-900">{affiche ?? '—'}</p>
          {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
        </div>
        {Icon && <div className={`rounded-lg p-2.5 ${tones[tone] || tones.indigo}`}><Icon className="h-5 w-5" /></div>}
      </div>
    </div>
  );
}

export function PageHeader({ title, subtitle, actions, icon }) {
  // Icône de l'entrée de menu de la page (lue dans l'adresse : chaque page est montée à neuf).
  const Icone = icon ?? (typeof window !== 'undefined' ? iconeDeLaPage(window.location.pathname) : null);
  return (
    <div className="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div className="flex min-w-0 items-start gap-3.5">
        {Icone && (
          <span aria-hidden="true" className="mt-0.5 hidden h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-md shadow-indigo-200 sm:flex">
            <Icone className="h-5 w-5" />
          </span>
        )}
        <div className="min-w-0">
          <h1 tabIndex={-1} className="text-xl font-semibold tracking-tight text-slate-900 outline-none sm:text-2xl">{title}</h1>
          {subtitle && <p className="mt-1 text-sm text-slate-500">{subtitle}</p>}
        </div>
      </div>
      {actions && <div className="flex min-w-0 max-w-full flex-wrap items-center gap-2">{actions}</div>}
    </div>
  );
}

export function SearchInput({ value, onChange, placeholder = 'Rechercher…', className = '' }) {
  return (
    <div className={`relative ${className}`}>
      <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
      <input
        type="search"
        value={value ?? ''}
        onChange={(e) => onChange(e.target.value)}
        placeholder={placeholder}
        aria-label={placeholder}
        className="w-full rounded-lg border border-slate-200 bg-white py-2 pl-9 pr-3 text-sm outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100"
      />
    </div>
  );
}

export function FilterSelect({ value, onChange, options, placeholder = 'Tous', label, className = '' }) {
  return (
    <select
      value={value ?? ''}
      onChange={(e) => onChange(e.target.value)}
      aria-label={label || placeholder}
      className={`rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-600 outline-none transition focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 ${className}`}
    >
      <option value="">{placeholder}</option>
      {options.map((option) => (
        <option key={option.value} value={option.value}>{option.label}</option>
      ))}
    </select>
  );
}

export function Pagination({ meta, onChange }) {
  if (!meta || meta.last_page <= 1) return null;
  const page = meta.current_page;
  return (
    <div className="flex flex-col items-center justify-between gap-3 border-t border-slate-100 px-4 py-3 sm:flex-row">
      <p className="text-xs text-slate-500" aria-live="polite">
        {meta.total} résultat(s) — page {page} sur {meta.last_page}
      </p>
      <div className="flex items-center gap-1">
        <button type="button" disabled={page <= 1} onClick={() => onChange(page - 1)} aria-label="Page précédente" className="rounded-lg border border-slate-200 p-1.5 text-slate-500 disabled:opacity-40 hover:bg-slate-50">
          <ChevronLeft className="h-4 w-4" />
        </button>
        {Array.from({ length: Math.min(meta.last_page, 5) }, (_, i) => {
          const p = Math.max(1, Math.min(meta.last_page - 4, page - 2)) + i;
          if (p > meta.last_page) return null;
          return (
            <button key={p} type="button" onClick={() => onChange(p)} className={`h-8 w-8 rounded-lg text-sm ${p === page ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100'}`}>{p}</button>
          );
        })}
        <button type="button" disabled={page >= meta.last_page} onClick={() => onChange(page + 1)} aria-label="Page suivante" className="rounded-lg border border-slate-200 p-1.5 text-slate-500 disabled:opacity-40 hover:bg-slate-50">
          <ChevronRight className="h-4 w-4" />
        </button>
      </div>
    </div>
  );
}

export function FormInput({ label, name, error, className = '', ...props }) {
  return (
    <label className={`block ${className}`}>
      <span className="mb-1.5 block text-sm font-medium text-slate-700">{label}</span>
      <input
        name={name}
        {...props}
        className={`w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none transition placeholder:text-slate-400 focus:ring-2 ${error ? 'border-red-300 focus:ring-red-100' : 'border-slate-200 focus:border-indigo-400 focus:ring-indigo-100'}`}
      />
      {error && <span className="mt-1 block text-xs text-red-600">{error}</span>}
    </label>
  );
}

export function SelectInput({ label, name, error, options = [], className = '', placeholder = '— Sélectionnez —', ...props }) {
  // Sans option vide, le navigateur affiche la première option alors que la valeur
  // réelle est '' : le champ paraît rempli mais l'API le reçoit vide.
  const avecVide = options.some((o) => String(o.value) === '');
  return (
    <label className={`block ${className}`}>
      <span className="mb-1.5 block text-sm font-medium text-slate-700">{label}</span>
      <select
        name={name}
        {...props}
        className={`w-full rounded-lg border bg-white px-3 py-2 text-sm outline-none transition focus:ring-2 ${error ? 'border-red-300 focus:ring-red-100' : 'border-slate-200 focus:border-indigo-400 focus:ring-indigo-100'}`}
      >
        {!avecVide && <option value="" disabled={Boolean(props.required)}>{placeholder}</option>}
        {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
      </select>
      {error && <span className="mt-1 block text-xs text-red-600">{error}</span>}
    </label>
  );
}

const FOCALISABLES = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * Fenêtre modale accessible au clavier et aux lecteurs d'écran : le focus entre
 * dans la fenêtre à l'ouverture (premier champ, sinon premier bouton du pied,
 * « Annuler » pour une confirmation), Tab reste à l'intérieur, Échap ferme, et
 * le focus revient à l'élément qui l'avait ouverte.
 */
export function Modal({ open, onClose, title, children, footer, size = 'md' }) {
  const fenetre = useRef(null);
  const fermer = useRef(onClose);
  fermer.current = onClose;

  useEffect(() => {
    if (!open) return undefined;
    const origine = document.activeElement;
    const racine = fenetre.current;
    const cible = racine?.querySelector(`[data-corps] :is(${FOCALISABLES})`)
      || racine?.querySelector(`[data-pied] :is(${FOCALISABLES})`)
      || racine;
    cible?.focus();

    const clavier = (event) => {
      if (event.key === 'Escape') {
        event.stopPropagation();
        fermer.current?.();
        return;
      }
      if (event.key !== 'Tab' || !racine) return;
      const elements = [...racine.querySelectorAll(FOCALISABLES)].filter((el) => el.offsetParent !== null);
      if (elements.length === 0) return;
      const premier = elements[0];
      const dernier = elements[elements.length - 1];
      if (event.shiftKey && document.activeElement === premier) { event.preventDefault(); dernier.focus(); }
      else if (!event.shiftKey && document.activeElement === dernier) { event.preventDefault(); premier.focus(); }
    };
    racine?.addEventListener('keydown', clavier);
    return () => {
      racine?.removeEventListener('keydown', clavier);
      if (origine instanceof HTMLElement && origine.isConnected) origine.focus();
    };
  }, [open]);

  if (!open) return null;
  const widths = { sm: 'max-w-md', md: 'max-w-xl', lg: 'max-w-3xl', xl: 'max-w-5xl' };
  return (
    <div ref={fenetre} tabIndex={-1} className="fixed inset-0 z-50 flex animate-fondu items-center justify-center bg-slate-900/50 p-4 outline-none" role="dialog" aria-modal="true" aria-label={title} onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={`max-h-[90vh] w-full animate-apparition overflow-hidden rounded-2xl bg-white shadow-2xl ${widths[size]}`}>
        <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
          <h2 className="text-base font-semibold text-slate-900">{title}</h2>
          <button type="button" onClick={onClose} aria-label="Fermer" className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700"><X className="h-5 w-5" /></button>
        </div>
        <div data-corps className="max-h-[70vh] overflow-y-auto px-5 py-5">{children}</div>
        {footer && <div data-pied className="flex justify-end gap-2 border-t border-slate-100 bg-slate-50 px-5 py-3">{footer}</div>}
      </div>
    </div>
  );
}

export function ConfirmDialog({ open, onClose, onConfirm, title = 'Confirmer', message, confirmLabel = 'Confirmer', tone = 'danger', loading }) {
  const buttonTone = tone === 'danger' ? 'bg-red-600 hover:bg-red-700' : 'bg-indigo-600 hover:bg-indigo-700';
  return (
    <Modal open={open} onClose={onClose} title={title} size="sm" footer={
      <>
        <button type="button" onClick={onClose} className="rounded-lg border border-slate-200 px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-50">Annuler</button>
        <button type="button" onClick={onConfirm} disabled={loading} className={`rounded-lg px-4 py-2 text-sm font-medium text-white disabled:opacity-60 ${buttonTone}`}>{loading ? 'Patientez…' : confirmLabel}</button>
      </>
    }>
      <p className="text-sm leading-relaxed text-slate-600">{message}</p>
    </Modal>
  );
}

export function Button({ children, variant = 'primary', className = '', ...props }) {
  const variants = {
    primary: 'bg-indigo-600 text-white hover:bg-indigo-700',
    secondary: 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50',
    success: 'bg-emerald-700 text-white hover:bg-emerald-800',
    danger: 'bg-red-600 text-white hover:bg-red-700',
    ghost: 'text-indigo-600 hover:bg-indigo-50',
  };
  return (
    <button type="button" {...props} className={`inline-flex items-center justify-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium transition active:scale-[0.97] disabled:cursor-not-allowed disabled:active:scale-100 disabled:opacity-50 ${variants[variant]} ${className}`}>
      {children}
    </button>
  );
}

export function DataTable({ columns, data = [], loading, actions, emptyMessage = 'Aucun enregistrement.', onSort, tri, ordre }) {
  if (loading) return <div className="p-4"><div className="h-64 animate-pulse rounded-lg bg-slate-100" /></div>;
  if (!data.length) return <p className="px-4 py-12 text-center text-sm text-slate-500">{emptyMessage}</p>;

  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[640px] text-left text-sm">
        <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
          <tr>
            {columns.map((col) => (
              <th key={col.key} scope="col" className={`whitespace-nowrap px-4 py-3 font-medium ${col.className || ''}`}>
                {col.sortable && onSort ? (
                  <button type="button" onClick={() => onSort(col.key)} className="inline-flex items-center gap-1 hover:text-indigo-600">
                    {col.label} <span className="text-[10px]">{tri === col.key ? (ordre === 'asc' ? '▲' : '▼') : '↕'}</span>
                  </button>
                ) : col.label}
              </th>
            ))}
            {actions && <th scope="col" className="px-4 py-3 text-right font-medium">Actions</th>}
          </tr>
        </thead>
        <tbody className="divide-y divide-slate-100">
          {data.map((row, index) => (
            <tr key={row.id ?? index} className="transition hover:bg-slate-50/70">
              {columns.map((col) => (
                <td key={col.key} className={`px-4 py-3 align-middle ${col.className || ''}`}>
                  {col.render ? col.render(row) : (row[col.key] ?? '—')}
                </td>
              ))}
              {actions && <td className="px-4 py-3 text-right"><div className="flex justify-end gap-1">{actions(row)}</div></td>}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
