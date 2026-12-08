import { useEffect, useRef, useState } from 'react';
import { Camera, KeyRound, Loader2, Save, ShieldCheck, Trash2, UserRound } from 'lucide-react';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import api from '../lib/api';
import { formatDate, libelle } from '../lib/format';
import { Avatar, Button, FormInput, PageHeader } from '../components/Ui';

/** Le téléphone est stocké sur la fiche étudiant ou enseignant : les autres rôles n'en ont pas. */
const ROLES_AVEC_TELEPHONE = ['etudiant', 'enseignant'];

const TYPES_PHOTO = ['image/jpeg', 'image/png', 'image/webp'];
const TAILLE_MAX_PHOTO = 2 * 1024 * 1024;

/**
 * Photo de profil : envoi, remplacement et suppression. Les règles sont vérifiées
 * ici pour une réponse immédiate, puis à nouveau par le serveur (qui réencode l'image).
 */
function PhotoProfil() {
  const { user, majUtilisateur } = useAuth();
  const toast = useToast();
  const champ = useRef(null);
  const [envoi, setEnvoi] = useState(false);
  const [erreur, setErreur] = useState('');

  const choisir = async (event) => {
    const fichier = event.target.files?.[0];
    event.target.value = ''; // permet de rechoisir le même fichier après une erreur
    if (!fichier) return;
    if (!TYPES_PHOTO.includes(fichier.type)) { setErreur('Formats acceptés : JPG, PNG ou WebP.'); return; }
    if (fichier.size > TAILLE_MAX_PHOTO) { setErreur('L’image ne doit pas dépasser 2 Mo.'); return; }

    setErreur('');
    setEnvoi(true);
    try {
      const donnees = new FormData();
      donnees.append('photo', fichier);
      // Type multipart explicite : le client API envoie du JSON par défaut.
      const { data } = await api.post('/profile/photo', donnees, { headers: { 'Content-Type': 'multipart/form-data' } });
      majUtilisateur(data.data);
      toast.success('Photo de profil mise à jour.');
    } catch (e) {
      setErreur(e.errorsApi?.photo?.[0] || e.messageApi || 'Envoi impossible.');
    } finally {
      setEnvoi(false);
    }
  };

  const supprimer = async () => {
    setEnvoi(true);
    try {
      const { data } = await api.delete('/profile/photo');
      majUtilisateur(data.data);
      toast.success('Photo de profil supprimée.');
    } catch (e) {
      toast.error(e.messageApi);
    } finally {
      setEnvoi(false);
    }
  };

  return (
    <div>
      <div className="relative mx-auto h-24 w-24">
        <Avatar user={user} className="h-24 w-24 rounded-full text-2xl ring-4 ring-indigo-50" />
        {envoi && <span className="absolute inset-0 flex items-center justify-center rounded-full bg-white/70"><Loader2 className="h-6 w-6 animate-spin text-indigo-600" /></span>}
      </div>
      <input ref={champ} id="champ-photo" type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" tabIndex={-1} aria-label="Photo de profil" onChange={choisir} aria-describedby="aide-photo" />
      <div className="mt-3 flex justify-center gap-2">
        <Button variant="secondary" className="px-3 py-1.5 text-xs" onClick={() => champ.current?.click()} disabled={envoi}>
          <Camera className="h-3.5 w-3.5" /> {user?.photo_url ? 'Changer la photo' : 'Ajouter une photo'}
        </Button>
        {user?.photo_url && (
          <Button variant="ghost" className="px-3 py-1.5 text-xs text-red-600 hover:bg-red-50" onClick={supprimer} disabled={envoi}>
            <Trash2 className="h-3.5 w-3.5" /> Supprimer
          </Button>
        )}
      </div>
      <p id="aide-photo" className={`mt-2 text-xs ${erreur ? 'text-red-600' : 'text-slate-500'}`} role={erreur ? 'alert' : undefined}>
        {erreur || 'JPG, PNG ou WebP, 2 Mo au plus. Recadrée au carré.'}
      </p>
    </div>
  );
}

export default function Profil() {
  const { user, majUtilisateur } = useAuth();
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
      const { data } = await api.put('/profile', donnees);
      majUtilisateur(data.data);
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
            <PhotoProfil />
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
