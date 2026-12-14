import {
  Activity, BarChart3, BookOpen, CalendarDays, CalendarRange, CheckCheck, ClipboardList, FileBarChart,
  FileDown, FileText, Gavel, GraduationCap, History, LayoutDashboard, Layers,
  MessageSquareWarning, PenLine, Send, TrendingUp, UserCheck, UserCog, UserRound, Users,
} from 'lucide-react';
import { NAVIGATION } from './config';

/** Icônes du menu, par nom (config.js), partagées par la barre latérale et les en-têtes de page. */
export const ICONES = {
  Activity, BarChart3, BookOpen, CalendarDays, CalendarRange, CheckCheck, ClipboardList, FileBarChart,
  FileDown, FileText, Gavel, GraduationCap, History, LayoutDashboard, Layers, MessageSquareWarning, PenLine,
  Send, TrendingUp, UserCheck, UserCog, Users, StudentIcon: GraduationCap,
};

/** Icône de l'entrée de menu correspondant à l'adresse (y compris /jury/sessions/12). */
export function iconeDeLaPage(pathname) {
  if (pathname === '/profil') return UserRound;
  const entrees = Object.values(NAVIGATION).flat().filter((e) => e.to);
  const entree = entrees.find((e) => e.to === pathname) || entrees.find((e) => pathname.startsWith(`${e.to}/`));
  return entree ? ICONES[entree.icon] : null;
}
