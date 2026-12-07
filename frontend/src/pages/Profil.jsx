import { useEffect, useState } from 'react';
import { KeyRound, Save, ShieldCheck, UserRound } from 'lucide-react';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import api from '../lib/api';
import { formatDate, libelle } from '../lib/format';
import { Button, FormInput, PageHeader } from '../components/Ui';

/** Le téléphone est stocké sur la fiche étudiant ou enseignant : les autres rôles n'en ont pas. */
const ROLES_AVEC_TELEPHONE = ['etudiant', 'enseignant'];

export default function Profil() {
  const { user } = useAuth();
  const toast = useToast();
  const avecTelephone = ROLES_AVEC_TELEPHONE.includes(user?.role);
  const [form, setForm] = useState({
    nom: user?.nom || '', prenom: user?.prenom || '', email: user?.email || '',
    telephone: '', password: '', password_confirmation: '',
  });
  const [erreurs, setErreurs] = useState({});
  const [envoi, setEnvoi] = useState(false);

  // Le téléphone enregistré n'est pas dans la session : on le charge, sinon le
  // champ s'afficherait vide alors qu'un numéro existe.
  useEffect(() => {
    if (!avecTelephone) return undefined;
    let actif = true;
    api.get('/profile')
      .then(({ data }) => { if (actif) setForm((f) => ({ ...f, telephone: data.data.telephone || '' })); })
      .catch(() => {});
    return () => { actif = false; };
  }, [avecTelephone]);

  const changer = (e) => setForm({ ...form, [e.target.name]: e.target.value });

  const enregistrer = async (e) => {
    e.preventDefault();
    setErreurs({});
    setEnvoi(true);
    try {
      const donnees = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== ''));
      await api.put('/profile', donnees);
      toast.success('Profil mis à jour avec succès.');
      setForm((f) => ({ ...f, password: '', password_confirmation: '' }));
    } catch (error) {
      setErreurs(error.errorsApi || {});
      toast.error(error.messageApi);
    } finally {
      setEnvoi(false);
    }
  };

  return (
    <>
      <PageHeader title="Mon profil" subtitle="Consultez et mettez à jour vos informations personnelles." />
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-4">
          <div className="rounded-xl border border-slate-200 bg-white p-6 text-center shadow-card">
            <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-indigo-100 text-xl font-semibold text-indigo-700">
              {`${user?.prenom?.[0] || ''}${user?.nom?.[0] || ''}`}
            </div>
            <h2 className="mt-3 text-lg font-semibold text-slate-900">{user?.nom_complet}</h2>
            <p className="text-sm text-slate-500">{user?.email}</p>
            <span className="mt-3 inline-flex rounded-full bg-indigo-50 px-3 py-1 text-xs font-medium text-indigo-700">{libelle(user?.role)}</span>
          </div>
          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-card">
            <h3 className="flex items-center gap-2 text-sm font-semibold text-slate-800"><ShieldCheck className="h-4 w-4 text-indigo-600" /> Informations du compte</h3>
            <dl className="mt-4 space-y-3 text-sm">
              {[['Rôle', libelle(user?.role)], ['Membre depuis', formatDate(user?.created_at)], ['Statut', user?.is_active ? 'Actif' : 'Inactif']].map(([k, v]) => (
                <div key={k} className="flex justify-between border-b border-slate-100 pb-2">
                  <dt className="text-slate-500">{k}</dt><dd className="font-medium text-slate-800">{v}</dd>
                </div>
              ))}
            </dl>
          </div>
        </div>

        <form onSubmit={enregistrer} className="space-y-5 rounded-xl border border-slate-200 bg-white p-6 shadow-card lg:col-span-2">
          <h3 className="flex items-center gap-2 text-base font-semibold text-slate-800"><UserRound className="h-5 w-5 text-indigo-600" /> Informations personnelles</h3>
          <div className="grid gap-4 sm:grid-cols-2">
            <FormInput label="Nom" name="nom" value={form.nom} onChange={changer} error={erreurs.nom?.[0]} required />
            <FormInput label="Prénom" name="prenom" value={form.prenom} onChange={changer} error={erreurs.prenom?.[0]} required />
            <FormInput label="Adresse e-mail" name="email" type="email" value={form.email} onChange={changer} error={erreurs.email?.[0]} required />
            {avecTelephone && (
              <FormInput label="Téléphone" name="telephone" value={form.telephone} onChange={changer} error={erreurs.telephone?.[0]} placeholder="06xxxxxxxx" />
            )}
          </div>

          <div className="border-t border-slate-100 pt-5">
            <h3 className="flex items-center gap-2 text-base font-semibold text-slate-800"><KeyRound className="h-5 w-5 text-indigo-600" /> Changer le mot de passe</h3>
            <p className="mt-1 text-xs text-slate-500">Laissez vide pour conserver votre mot de passe actuel.</p>
            <div className="mt-4 grid gap-4 sm:grid-cols-2">
              <FormInput label="Nouveau mot de passe" name="password" type="password" value={form.password} onChange={changer} error={erreurs.password?.[0]} autoComplete="new-password" />
              <FormInput label="Confirmation" name="password_confirmation" type="password" value={form.password_confirmation} onChange={changer} autoComplete="new-password" />
            </div>
          </div>

          <div className="flex justify-end">
            <Button type="submit" disabled={envoi}><Save className="h-4 w-4" /> {envoi ? 'Enregistrement…' : 'Enregistrer les modifications'}</Button>
          </div>
        </form>
      </div>
    </>
  );
}
