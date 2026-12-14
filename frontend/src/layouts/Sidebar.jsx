import {
  Activity, BarChart3, BookOpen, CalendarDays, CalendarRange, CheckCheck, ClipboardList, FileBarChart,
  FileDown, FileText, Gavel, GraduationCap, History, LayoutDashboard, Layers, Menu,
  MessageSquareWarning, PenLine, Send, TrendingUp, UserCheck, UserCog, Users, X, GraduationCap as StudentIcon,
} from 'lucide-react';
import { NavLink } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { NAVIGATION } from './config';

const ICONS = {
  Activity, BarChart3, BookOpen, CalendarDays, CalendarRange, CheckCheck, ClipboardList, FileBarChart,
  FileDown, FileText, Gavel, GraduationCap, History, LayoutDashboard, Layers, MessageSquareWarning, PenLine,
  Send, TrendingUp, UserCheck, UserCog, Users, StudentIcon,
};

export default function Sidebar({ collapsed, setCollapsed, mobileOpen, setMobileOpen }) {
  const { user, anneeActive } = useAuth();
  const items = NAVIGATION[user?.role] || [];

  const contenu = (
    <>
      <div className={`flex h-16 items-center border-b border-slate-800/50 ${collapsed ? 'justify-center px-2' : 'justify-between px-5'}`}>
        {!collapsed && (
          <div className="flex items-center gap-2.5">
            <div className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-500 text-white">
              <GraduationCap className="h-5 w-5" />
            </div>
            <div>
              <p className="text-base font-semibold tracking-tight text-white">ExamNote</p>
              <p className="text-[10px] uppercase tracking-wider text-slate-400">Examens &amp; notes</p>
            </div>
          </div>
        )}
        <button type="button" onClick={() => setCollapsed(!collapsed)} aria-label={collapsed ? 'Déployer le menu' : 'Réduire le menu'} className="hidden rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white lg:block">
          <Menu className="h-5 w-5" />
        </button>
        <button type="button" onClick={() => setMobileOpen(false)} aria-label="Fermer le menu" className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 lg:hidden">
          <X className="h-5 w-5" />
        </button>
      </div>

      <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-4" aria-label="Navigation principale">
        {items.map((item, index) => item.section ? (
          !collapsed && <p key={index} className="px-3 pb-1 pt-4 text-[10px] font-semibold uppercase tracking-wider text-slate-400">{item.section}</p>
        ) : (
          <NavLink
            key={item.to}
            to={item.to}
            onClick={() => setMobileOpen(false)}
            title={collapsed ? item.label : undefined}
            className={({ isActive }) => `flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm transition ${isActive ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white'} ${collapsed ? 'justify-center' : ''}`}
          >
            {(() => { const Icon = ICONS[item.icon] || FileText; return <Icon className="h-[18px] w-[18px] shrink-0" />; })()}
            {!collapsed && <span className="truncate">{item.label}</span>}
          </NavLink>
        ))}
      </nav>

      {!collapsed && anneeActive && (
        <div className="border-t border-slate-800/50 px-5 py-4 text-[11px] text-slate-400">
          Année universitaire {anneeActive}
        </div>
      )}
    </>
  );

  return (
    <>
      <aside className={`hidden shrink-0 flex-col bg-slate-900 transition-all duration-200 lg:flex ${collapsed ? 'w-[76px]' : 'w-64'}`}>
        {contenu}
      </aside>
      {mobileOpen && (
        <div className="fixed inset-0 z-40 flex lg:hidden">
          <div className="absolute inset-0 bg-slate-900/60" onClick={() => setMobileOpen(false)} />
          <aside className="relative flex w-72 flex-col bg-slate-900">{contenu}</aside>
        </div>
      )}
    </>
  );
}
