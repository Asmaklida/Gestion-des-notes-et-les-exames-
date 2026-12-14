/* eslint-disable react/no-unescaped-entities -- French copy uses apostrophes throughout the JSX. */
import { useEffect, useState } from 'react';
import { ArrowRight, BarChart3, BellRing, BookOpen, CalendarDays, CheckCircle2, Gavel, GraduationCap, Menu, Play, ShieldCheck, UsersRound, X } from 'lucide-react';
import { Link } from 'react-router-dom';
import { useTitrePage } from '../hooks/useTitrePage';
import apercuTableauDeBord from '../assets/apercu-tableau-de-bord.webp';
import './Landing.css';

const links = [['Accueil', '#accueil'], ['Fonctionnalités', '#fonctionnalites'], ['À propos', '#apropos'], ['Comment ça marche', '#comment'], ['Contact', '#contact']];
const features = [
  [UsersRound, 'Gestion centralisée', 'Étudiants, enseignants et filières au même endroit.', 'indigo'],
  [CalendarDays, 'Suivi des examens', 'Agenda, salles et rappel la veille de chaque épreuve.', 'sky'],
  [BarChart3, 'Calcul des résultats', 'Notes et moyennes calculées selon les règles académiques.', 'emerald'],
  [CheckCircle2, 'Délibérations sécurisées', 'Validation et publication selon les droits de chaque rôle.', 'amber'],
];
const roles = [
  [ShieldCheck, 'Administration', 'Organiser les comptes, filières, modules et examens.', 'indigo'],
  [BookOpen, 'Enseignants', 'Consulter les modules attribués et saisir les notes.', 'emerald'],
  [Gavel, 'Jury', 'Préparer, valider et publier les délibérations.', 'amber'],
  [GraduationCap, 'Étudiants', 'Consulter les examens, notes et résultats publiés.', 'sky'],
];

/** Capture réelle du tableau de bord administrateur, avec deux vignettes de l'espace étudiant. */
function DashboardPreview() {
  return <div className="landing-apercu relative mx-auto w-full max-w-[680px]">
    <div className="landing-apercu-cadre">
      <div className="overflow-hidden rounded-2xl border border-white/70 bg-white ring-1 ring-slate-900/5">
        <div className="flex h-9 items-center gap-1.5 border-b border-slate-100 bg-slate-50/90 px-4"><i className="h-2.5 w-2.5 rounded-full bg-red-400" /><i className="h-2.5 w-2.5 rounded-full bg-amber-400" /><i className="h-2.5 w-2.5 rounded-full bg-emerald-400" /><span className="ml-3 flex h-5 flex-1 items-center rounded-md bg-white px-2 text-[10px] text-slate-400 ring-1 ring-slate-200">examnote · tableau de bord</span></div>
        <img src={apercuTableauDeBord} width="2000" height="1250" decoding="async" alt="Tableau de bord administrateur d'ExamNote : effectifs, décisions du jury et progression de la saisie des notes" className="block h-auto w-full" />
      </div>
    </div>
    <div aria-hidden="true" className="landing-vignette -left-4 bottom-6 xl:-left-12"><span className="grid h-11 w-11 place-items-center rounded-full border-[5px] border-emerald-500 text-[11px] font-bold text-slate-800">14,8</span><div><p className="text-[11px] text-slate-500">Moyenne du semestre</p><p className="text-sm font-bold text-slate-800">Admis · mention Bien</p></div></div>
    <div aria-hidden="true" className="landing-vignette -top-6 right-0 xl:-right-6"><span className="grid h-9 w-9 place-items-center rounded-xl bg-indigo-50 text-indigo-600"><BellRing className="h-4 w-4" /></span><div><p className="text-[11px] text-slate-500">Notification</p><p className="text-sm font-bold text-slate-800">Résultats publiés</p></div></div>
  </div>;
}

const chiffres = [['4', 'espaces dédiés, un par rôle'], ['0 – 20', 'notes contrôlées puis verrouillées'], ['PDF', 'relevés et procès-verbaux officiels'], ['J-1', 'rappel la veille de chaque examen']];

export default function Landing() {
  useTitrePage(null);
  const [menuOpen, setMenuOpen] = useState(false);
  // Barre de navigation : pleine largeur en haut, flottante et translucide dès qu'on défile.
  const [flottante, setFlottante] = useState(false);
  useEffect(() => {
    const suivre = () => setFlottante(window.scrollY > 24);
    suivre();
    window.addEventListener('scroll', suivre, { passive: true });
    return () => window.removeEventListener('scroll', suivre);
  }, []);
  return <main className="landing min-h-screen overflow-hidden bg-white text-slate-900">
    <header className={`landing-entete${flottante || menuOpen ? ' est-flottante' : ''}`}>
    <nav className="landing-nav" aria-label="Navigation principale">
      <a href="#accueil" className="flex shrink-0 items-center gap-2 text-xl font-extrabold tracking-tight text-[#142b54]"><span className="grid h-10 w-10 place-items-center rounded-xl bg-blue-600 text-white shadow-md shadow-blue-200"><GraduationCap className="h-6 w-6" /></span>ExamNote</a>
      <div className="hidden items-center gap-7 text-sm font-medium text-slate-600 lg:flex">{links.map(([label, href]) => <a key={href} className="transition hover:text-blue-600" href={href}>{label}</a>)}</div>
      <div className="hidden items-center gap-3 sm:flex"><Link className="rounded-lg border border-blue-200 px-4 py-2 text-xs font-semibold text-blue-700 hover:bg-blue-50" to="/connexion">Se connecter</Link><Link className="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white shadow-lg shadow-blue-200 hover:bg-blue-700" to="/connexion">Accéder à la plateforme <ArrowRight className="inline h-3.5 w-3.5" /></Link></div>
      <button type="button" className="rounded-lg border border-blue-200 p-2 text-blue-700 lg:hidden" aria-label={menuOpen ? 'Fermer le menu' : 'Ouvrir le menu'} aria-expanded={menuOpen} aria-controls="landing-menu" onClick={() => setMenuOpen(!menuOpen)}>{menuOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}</button>
    </nav>
    {menuOpen && <div id="landing-menu" className="landing-menu grid gap-1 text-sm lg:hidden">{links.map(([label, href]) => <a key={href} href={href} onClick={() => setMenuOpen(false)} className="rounded-lg px-3 py-2 text-slate-700 hover:bg-blue-50">{label}</a>)}<Link to="/connexion" className="rounded-lg bg-blue-600 px-3 py-2 text-center font-semibold text-white">Accéder à la plateforme</Link></div>}
    </header>
    <section id="accueil" className="relative isolate overflow-hidden bg-[#f3f7ff] px-5 pb-16 pt-28 sm:px-8 lg:pb-20 lg:pt-32"><div className="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_70%_30%,#d8e7ff_0,transparent_27%),radial-gradient(circle_at_20%_75%,#e3edff_0,transparent_35%)]" /><div className="mx-auto grid max-w-7xl items-center gap-14 lg:grid-cols-[.92fr_1.08fr] lg:gap-10"><div className="relative z-10"><div className="inline-flex items-center gap-2 rounded-full bg-blue-100 px-3 py-1.5 text-xs font-semibold text-blue-600"><i className="h-2 w-2 rounded-full bg-blue-500" />Plateforme académique intelligente</div><h1 className="mt-6 max-w-[34rem] text-4xl font-extrabold leading-[1.07] tracking-tight text-slate-950 sm:text-5xl xl:text-[3.5rem]">Une gestion universitaire plus intelligente et <span className="text-blue-600">plus simple.</span></h1><p className="mt-5 max-w-lg text-base leading-relaxed text-slate-600 sm:text-[17px]">ExamNote centralise la gestion des étudiants, des enseignants, des examens et des résultats dans une plateforme sécurisée, moderne et intuitive.</p><div className="mt-8 flex flex-wrap gap-3"><a href="#fonctionnalites" className="rounded-xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white shadow-xl shadow-blue-200 hover:bg-blue-700"><Play className="mr-2 inline h-4 w-4 fill-current" />Découvrir la plateforme</a><Link to="/connexion" className="rounded-xl border border-blue-300 bg-white px-5 py-3 text-sm font-semibold text-blue-700 hover:bg-blue-50">Se connecter</Link></div></div><DashboardPreview /></div><dl className="landing-chiffres mx-auto mt-16 grid lg:mt-20 max-w-7xl grid-cols-2 gap-3 lg:grid-cols-4">{chiffres.map(([valeur, texte]) => <div key={texte}><dt>{texte}</dt><dd>{valeur}</dd></div>)}</dl></section>
    <section id="fonctionnalites" className="landing-features relative z-10 mx-auto max-w-6xl scroll-mt-24 px-5 sm:px-8"><div className="landing-section-heading"><span>La plateforme</span><h2>Tout l'essentiel, au même endroit.</h2><p>Des outils clairs pour suivre chaque étape du parcours académique.</p></div><div className="landing-feature-grid">{features.map(([Icon, title, detail, ton]) => <div key={title} className="landing-feature-card"><div className={`landing-icon landing-icon-${ton}`}><Icon className="h-6 w-6" /></div><h3>{title}</h3><p>{detail}</p></div>)}</div></section>
    <section id="apropos" className="landing-about scroll-mt-24 px-5 sm:px-8"><div className="mx-auto max-w-6xl"><div className="landing-section-heading"><span>À propos</span><h2>Une plateforme pensée pour chacun.</h2><p>Des espaces adaptés aux responsabilités de chaque membre de l'université. Les résultats étudiants sont accessibles après publication.</p></div><div className="landing-role-grid">{roles.map(([Icon, title, description, ton], index) => <div key={title} className="landing-role-card"><span className="landing-role-number">0{index + 1}</span><div className={`landing-icon landing-icon-${ton}`}><Icon className="h-5 w-5" /></div><h3>{title}</h3><p>{description}</p></div>)}</div></div></section>
    <section id="comment" className="landing-steps mx-auto max-w-6xl scroll-mt-24 px-5 sm:px-8"><div className="landing-section-heading"><span>Comment ça marche</span><h2>Trois étapes pour commencer.</h2><p>Connectez-vous, retrouvez votre espace et accédez aux outils de votre rôle.</p></div><div className="landing-step-grid">{[['01', 'Connectez-vous', 'Saisissez l’adresse e-mail et le mot de passe fournis par votre établissement.'], ['02', 'Accédez à votre espace', 'Votre tableau de bord affiche les fonctions autorisées pour votre compte.'], ['03', 'Gérez ou consultez', 'Travaillez sur les examens et les notes, ou consultez vos résultats publiés.']].map(([number, title, description]) => <div key={number} className="landing-step-card"><span>{number}</span><h3>{title}</h3><p>{description}</p></div>)}</div><div className="landing-steps-cta"><div><strong>Prêt à découvrir votre espace ?</strong><p>Connectez-vous avec votre compte ExamNote.</p></div><Link to="/connexion">Se connecter <ArrowRight className="h-4 w-4" /></Link></div></section>
    <section id="contact" className="landing-contact scroll-mt-20 text-white"><div className="landing-contact-inner"><div><span className="landing-contact-eyebrow">Contact</span><h2>Besoin d'aide pour accéder à ExamNote ?</h2><p>Contactez l'administration de votre établissement pour obtenir un compte ou réinitialiser votre mot de passe.</p></div><Link to="/connexion" className="landing-contact-button">Aller à la connexion <ArrowRight className="h-4 w-4" /></Link></div></section>
    <footer className="landing-footer"><span>© ExamNote · Gestion des examens et des notes</span><a href="#accueil">Retour en haut ↑</a></footer>
  </main>;
}
