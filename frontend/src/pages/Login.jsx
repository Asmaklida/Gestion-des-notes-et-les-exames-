/* eslint-disable react/no-unescaped-entities -- French labels use apostrophes in JSX. */
import { useState } from 'react';
import { ArrowRight, Eye, EyeOff, GraduationCap, LockKeyhole, Mail, ShieldCheck } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { sessionExpiree } from '../lib/api';
import { useAuth } from '../hooks/useAuth';
import { useFocusErreur } from '../hooks/useFocusErreur';
import { useTitrePage } from '../hooks/useTitrePage';
import { useToast } from '../hooks/useToast';
import estAgadirPhoto from '../assets/est-agadir.webp';
import { ComptesDemo } from '../components/ComptesDemo';

export default function Login() {
  useTitrePage('Connexion');
  const { login } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const [sessionPerdue] = useState(sessionExpiree);
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [visible, setVisible] = useState(false);
  const [errors, setErrors] = useState({});
  const [submitting, setSubmitting] = useState(false);
  const formulaire = useFocusErreur(errors);

  const remplirDemo = (adresse, motDePasse) => {
    setEmail(adresse);
    setPassword(motDePasse);
    setErrors({});
  };

  const submit = async (event) => {
    event.preventDefault();
    setErrors({});
    setSubmitting(true);
    try {
      const result = await login(email.trim(), password);
      toast.success(`Bienvenue ${result.user.prenom} !`);
      navigate(result.redirect, { replace: true });
    } catch (error) {
      setErrors(error.errorsApi || { email: error.messageApi || 'Connexion impossible.' });
      toast.error(error.messageApi || 'Connexion impossible.');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <main className="grid min-h-screen bg-white lg:grid-cols-[.9fr_1.1fr]">
      <section className="relative hidden flex-col justify-between overflow-hidden bg-[#102f66] px-12 py-12 text-white lg:flex xl:px-20">
        <img src={estAgadirPhoto} alt="Entrée de l'EST Agadir" className="absolute inset-0 h-full w-full object-cover object-center" />
        <div className="absolute inset-0 bg-gradient-to-b from-[#0b2448]/40 via-[#0b2448]/25 to-[#071a37]/75" />
        <Link to="/" className="relative flex w-fit items-center gap-3 text-xl font-extrabold"><span className="grid h-11 w-11 place-items-center rounded-xl bg-white text-blue-600"><GraduationCap className="h-7 w-7" /></span>ExamNote</Link>
        <div className="relative max-w-lg">
          <span className="inline-flex items-center gap-2 rounded-full border border-white/25 bg-[#0b2448]/90 px-4 py-2 text-xs font-semibold tracking-wide backdrop-blur-sm"><ShieldCheck className="h-4 w-4" /> Votre espace académique</span>
          <h1 className="mt-7 text-5xl font-extrabold leading-[1.1] tracking-tight xl:text-6xl">Bienvenue à l'EST Agadir.</h1>
          <p className="mt-6 max-w-md text-base leading-relaxed text-blue-100">Retrouvez vos examens, vos notes et vos résultats dans votre espace académique.</p>
        </div>
      </section>

      <section className="flex min-h-screen items-center justify-center px-5 py-10 sm:px-10">
        <div className="w-full max-w-md">
          <Link to="/" className="mb-12 flex w-fit items-center gap-2.5 text-lg font-bold text-[#12376e] lg:hidden"><span className="grid h-10 w-10 place-items-center rounded-xl bg-blue-600 text-white"><GraduationCap className="h-6 w-6" /></span>ExamNote</Link>
          <Link to="/" className="mb-10 inline-flex items-center gap-2 text-sm font-medium text-blue-600 hover:text-blue-800">← Retour à l'accueil</Link>
          <h2 className="text-3xl font-extrabold tracking-tight text-[#10244a] sm:text-4xl">Connectez-vous</h2>
          <p className="mt-3 text-sm leading-relaxed text-slate-500">Entrez vos identifiants pour accéder à votre espace.</p>

          {sessionPerdue && (
            <p role="status" className="mt-6 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
              Votre session a expiré ou a été fermée. Reconnectez-vous pour continuer.
            </p>
          )}

          <form ref={formulaire} onSubmit={submit} className="mt-9 space-y-5" noValidate>
            <div>
              <label htmlFor="email" className="mb-2 block text-sm font-semibold text-slate-700">Adresse e-mail</label>
              <div className="relative"><Mail className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" /><input id="email" type="email" autoComplete="username" required value={email} onChange={(event) => setEmail(event.target.value)} placeholder="nom@universite.fr" aria-invalid={Boolean(errors.email)} aria-describedby={errors.email ? 'email-error' : undefined} className={`w-full rounded-xl border bg-white py-3.5 pl-11 pr-4 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:ring-4 ${errors.email ? 'border-red-400 focus:ring-red-100' : 'border-slate-200 focus:border-blue-500 focus:ring-blue-100'}`} /></div>
              {errors.email && <p id="email-error" className="mt-1.5 text-xs text-red-600">{errors.email}</p>}
            </div>
            <div>
              <label htmlFor="password" className="mb-2 block text-sm font-semibold text-slate-700">Mot de passe</label>
              <div className="relative"><LockKeyhole className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" /><input id="password" type={visible ? 'text' : 'password'} autoComplete="current-password" required value={password} onChange={(event) => setPassword(event.target.value)} placeholder="Votre mot de passe" aria-invalid={Boolean(errors.password)} aria-describedby={errors.password ? 'password-error' : undefined} className={`w-full rounded-xl border bg-white py-3.5 pl-11 pr-12 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:ring-4 ${errors.password ? 'border-red-400 focus:ring-red-100' : 'border-slate-200 focus:border-blue-500 focus:ring-blue-100'}`} /><button type="button" onClick={() => setVisible(!visible)} aria-label={visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe'} className="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-600">{visible ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}</button></div>
              {errors.password && <p id="password-error" className="mt-1.5 text-xs text-red-600">{errors.password}</p>}
            </div>
            <p className="text-right text-sm"><Link to="/mot-de-passe-oublie" className="font-semibold text-blue-600 hover:text-blue-800">Mot de passe oublié ?</Link></p>
            <button type="submit" disabled={submitting} className="flex w-full items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-3.5 text-sm font-semibold text-white shadow-lg shadow-blue-200 transition hover:bg-blue-700 disabled:cursor-wait disabled:opacity-60">{submitting ? 'Connexion en cours…' : 'Se connecter'} <ArrowRight className="h-4 w-4" /></button>
          </form>

          <ComptesDemo onChoisir={remplirDemo} actif={email} />

          <p className="mt-6 text-center text-xs text-slate-500">Les comptes sont créés par l'administration de votre établissement.</p>
        </div>
      </section>
    </main>
  );
}
