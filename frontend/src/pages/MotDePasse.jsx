import { useEffect, useRef, useState } from 'react';
import { ArrowRight, CheckCircle2, Eye, EyeOff, GraduationCap, LockKeyhole, Mail } from 'lucide-react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useFocusErreur } from '../hooks/useFocusErreur';
import { useTitrePage } from '../hooks/useTitrePage';
import { useToast } from '../hooks/useToast';
import api from '../lib/api';

const champ = (erreur) => `w-full rounded-xl border bg-white py-3.5 pl-11 pr-4 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:ring-4 ${erreur ? 'border-red-400 focus:ring-red-100' : 'border-slate-200 focus:border-blue-500 focus:ring-blue-100'}`;
const bouton = 'flex w-full items-center justify-center gap-2 rounded-xl bg-blue-600 px-4 py-3.5 text-sm font-semibold text-white shadow-lg shadow-blue-200 transition hover:bg-blue-700 disabled:cursor-wait disabled:opacity-60';
const premiere = (valeur) => (Array.isArray(valeur) ? valeur[0] : valeur);

/** Cadre commun aux deux pages : même allure que le formulaire de connexion. */
function Cadre({ titre, sousTitre, children }) {
  useTitrePage(titre);
  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-50 px-5 py-10">
      <div className="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-card sm:p-10">
        <Link to="/" className="mb-8 flex w-fit items-center gap-2.5 text-lg font-bold text-[#12376e]">
          <span className="grid h-10 w-10 place-items-center rounded-xl bg-blue-600 text-white"><GraduationCap className="h-6 w-6" /></span>ExamNote
        </Link>
        <h1 className="text-2xl font-extrabold tracking-tight text-[#10244a]">{titre}</h1>
        <p className="mt-2 text-sm leading-relaxed text-slate-500">{sousTitre}</p>
        {children}
        <Link to="/connexion" className="mt-8 inline-flex text-sm font-medium text-blue-600 hover:text-blue-800">← Retour à la connexion</Link>
      </div>
    </main>
  );
}

/** Demande d'un lien de réinitialisation par e-mail. */
export function MotDePasseOublie() {
  const [email, setEmail] = useState('');
  const [erreur, setErreur] = useState('');
  const [envoi, setEnvoi] = useState(false);
  const [confirmation, setConfirmation] = useState('');
  const formulaire = useFocusErreur(erreur);
  // Le formulaire disparaît après l'envoi : le focus va sur la confirmation, lue aussitôt.
  const blocConfirmation = useRef(null);
  useEffect(() => { if (confirmation) blocConfirmation.current?.focus(); }, [confirmation]);

  const soumettre = async (event) => {
    event.preventDefault();
    setErreur('');
    setEnvoi(true);
    try {
      const { data } = await api.post('/mot-de-passe/oublie', { email: email.trim() });
      setConfirmation(data.message);
    } catch (error) {
      setErreur(premiere(error.errorsApi?.email) || error.messageApi);
    } finally {
      setEnvoi(false);
    }
  };

  return (
    <Cadre titre="Mot de passe oublié" sousTitre="Indiquez l’adresse e-mail de votre compte : nous vous enverrons un lien pour choisir un nouveau mot de passe.">
      {confirmation ? (
        <div ref={blocConfirmation} tabIndex={-1} role="status" className="mt-8 flex gap-3 rounded-xl border border-emerald-200 outline-none bg-emerald-50 p-4 text-sm text-emerald-800">
          <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" />
          <p>{confirmation} Pensez à vérifier vos courriers indésirables.</p>
        </div>
      ) : (
        <form ref={formulaire} onSubmit={soumettre} className="mt-8 space-y-5" noValidate>
          <div>
            <label htmlFor="email" className="mb-2 block text-sm font-semibold text-slate-700">Adresse e-mail</label>
            <div className="relative">
              <Mail className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
              <input id="email" type="email" autoComplete="username" required value={email} onChange={(event) => setEmail(event.target.value)}
                placeholder="nom@universite.fr" aria-invalid={Boolean(erreur)} aria-describedby={erreur ? 'email-error' : undefined} className={champ(erreur)} />
            </div>
            {erreur && <p id="email-error" className="mt-1.5 text-xs text-red-600">{erreur}</p>}
          </div>
          <button type="submit" disabled={envoi} className={bouton}>
            {envoi ? 'Envoi en cours…' : 'Recevoir le lien'} <ArrowRight className="h-4 w-4" />
          </button>
        </form>
      )}
    </Cadre>
  );
}

/** Choix du nouveau mot de passe, depuis le lien reçu par e-mail. */
export function ReinitialiserMotDePasse() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const toast = useToast();
  const token = params.get('token') || '';
  const email = params.get('email') || '';
  const [form, setForm] = useState({ password: '', password_confirmation: '' });
  const [visible, setVisible] = useState(false);
  const [erreurs, setErreurs] = useState({});
  const formulaire = useFocusErreur(erreurs);
  const [envoi, setEnvoi] = useState(false);

  if (!token || !email) {
    return (
      <Cadre titre="Lien incomplet" sousTitre="Ce lien de réinitialisation est incomplet. Ouvrez le lien reçu par e-mail tel quel, ou faites une nouvelle demande.">
        <Link to="/mot-de-passe-oublie" className={`${bouton} mt-8`}>Nouvelle demande <ArrowRight className="h-4 w-4" /></Link>
      </Cadre>
    );
  }

  const soumettre = async (event) => {
    event.preventDefault();
    setErreurs({});
    setEnvoi(true);
    try {
      const { data } = await api.post('/mot-de-passe/reinitialiser', { token, email, ...form });
      toast.success(data.message);
      navigate('/connexion', { replace: true });
    } catch (error) {
      setErreurs(error.errorsApi || {});
      if (!error.errorsApi?.password) toast.error(error.messageApi);
    } finally {
      setEnvoi(false);
    }
  };

  const lienInvalide = premiere(erreurs.token) || premiere(erreurs.email);

  return (
    <Cadre titre="Nouveau mot de passe" sousTitre={`Compte : ${email}. Au moins 8 caractères, avec des lettres et des chiffres.`}>
      {lienInvalide && (
        <div role="alert" className="mt-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-700">
          {lienInvalide} <Link to="/mot-de-passe-oublie" className="font-semibold underline">Faire une nouvelle demande</Link>
        </div>
      )}
      <form ref={formulaire} onSubmit={soumettre} className="mt-8 space-y-5" noValidate>
        {/* Identifiant caché : sans lui, le navigateur prend le premier champ pour
            l'identifiant et y remplit l'adresse e-mail enregistrée. Il permet aussi
            d'associer le nouveau mot de passe au bon compte. */}
        <input type="email" name="username" autoComplete="username" value={email} readOnly hidden aria-hidden="true" tabIndex={-1} />
        <div>
          <label htmlFor="password"className="mb-2 block text-sm font-semibold text-slate-700">Nouveau mot de passe</label>
          <div className="relative">
            <LockKeyhole className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input id="password" type={visible ? 'text' : 'password'} autoComplete="new-password" required value={form.password}
              onChange={(event) => setForm({ ...form, password: event.target.value })}
              aria-invalid={Boolean(erreurs.password)} aria-describedby={erreurs.password ? 'password-error' : undefined} className={`${champ(erreurs.password)} pr-12`} />
            <button type="button" onClick={() => setVisible(!visible)} aria-label={visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
              className="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 hover:text-blue-600">{visible ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}</button>
          </div>
          {erreurs.password && <p id="password-error" className="mt-1.5 text-xs text-red-600">{premiere(erreurs.password)}</p>}
        </div>
        <div>
          <label htmlFor="password_confirmation" className="mb-2 block text-sm font-semibold text-slate-700">Confirmation</label>
          <div className="relative">
            <LockKeyhole className="pointer-events-none absolute left-4 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input id="password_confirmation" type={visible ? 'text' : 'password'} autoComplete="new-password" required value={form.password_confirmation}
              onChange={(event) => setForm({ ...form, password_confirmation: event.target.value })} className={champ(false)} />
          </div>
        </div>
        <button type="submit" disabled={envoi} className={bouton}>
          {envoi ? 'Enregistrement…' : 'Enregistrer le mot de passe'} <ArrowRight className="h-4 w-4" />
        </button>
      </form>
    </Cadre>
  );
}
