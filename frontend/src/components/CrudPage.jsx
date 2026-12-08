import { useEffect, useMemo, useState } from 'react';
import { Download, Pencil, Plus, Power, Save, Trash2 } from 'lucide-react';
import api, { downloadFile } from '../lib/api';
import { useDebounced, useCollection } from '../hooks/useApi';
import { useToast } from '../hooks/useToast';
import { Button, ConfirmDialog, DataTable, FilterSelect, FormInput, Modal, PageHeader, Pagination, SearchInput, SelectInput, StatusBadge } from './Ui';

/**
 * Ce que désigne une ligne, pour nommer ses boutons : « Modifier Inès Idrissi »
 * plutôt que quinze « Modifier » identiques pour un lecteur d'écran.
 */
function decrireLigne(ligne, config) {
  const texte = config.decrireLigne?.(ligne)
    || ligne.nom_complet
    || [ligne.prenom, ligne.nom].filter(Boolean).join(' ')
    || ligne.libelle
    || ligne.code
    || '';
  return String(texte).trim();
}

const nommer = (action, ligne, config) => [action, decrireLigne(ligne, config)].filter(Boolean).join(' ');

function libelleOption(option, champ) {
  if (typeof champ.optionLabel === 'function') return champ.optionLabel(option);
  const cle = champ.optionLabel || 'nom';
  return cle.split('.').reduce((acc, part) => (acc == null ? acc : acc[part]), option) ?? `#${option.id}`;
}

/**
 * Page CRUD générique : liste paginée, recherche, filtres, création,
 * modification et suppression avec confirmation. Utilisée par l'administration.
 */
export default function CrudPage({ config }) {
  const toast = useToast();
  const [recherche, setRecherche] = useState('');
  const rechercheDeboucee = useDebounced(recherche);
  const [filtres, setFiltres] = useState({});
  const [page, setPage] = useState(1);
  const [modal, setModal] = useState(null);
  const [form, setForm] = useState({});
  const [erreurs, setErreurs] = useState({});
  const [envoi, setEnvoi] = useState(false);
  const [aSupprimer, setASupprimer] = useState(null);
  const [options, setOptions] = useState({});

  const params = useMemo(() => ({ q: rechercheDeboucee, page, per_page: config.perPage || 15, ...filtres }),
    [rechercheDeboucee, page, filtres, config.perPage]);
  const { items, meta, loading, error, reload } = useCollection(config.endpoint, params);

  useEffect(() => { setPage(1); }, [rechercheDeboucee, filtres]);

  // Chargement unique des listes de référence nécessaires aux champs select.
  const champsAvecOptions = (config.champs || []).filter((c) => c.endpoint);
  const cleOptions = JSON.stringify(champsAvecOptions.map((c) => [c.name, c.endpoint]));
  useEffect(() => {
    let actif = true;
    Promise.all(champsAvecOptions.map(async (champ) => {
      try {
        const { data } = await api.get(champ.endpoint, { params: { per_page: 500 } });
        return [champ.name, Array.isArray(data.data) ? data.data : (data.data?.data || [])];
      } catch { return [champ.name, []]; }
    })).then((paires) => { if (actif) setOptions(Object.fromEntries(paires)); });
    return () => { actif = false; };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [cleOptions]);

  const ouvrir = (ligne) => {
    const valeurs = {};
    (config.champs || []).forEach((champ) => {
      let valeur = ligne?.[champ.name];
      if (champ.type === 'checkbox') valeur = Boolean(valeur);
      if (champ.type === 'date' && valeur) valeur = String(valeur).slice(0, 10);
      if (champ.type === 'time' && valeur) valeur = String(valeur).slice(0, 5);
      valeurs[champ.name] = valeur ?? (champ.type === 'checkbox' ? false : '');
    });
    setForm(valeurs);
    setErreurs({});
    setModal({ ligne });
  };

  const enregistrer = async (event) => {
    event.preventDefault();
    setErreurs({});
    setEnvoi(true);
    const donnees = {};
    (config.champs || []).forEach((champ) => {
      const valeur = form[champ.name];
      if (champ.type === 'checkbox') donnees[champ.name] = Boolean(valeur);
      else if (valeur !== '' && valeur !== null && valeur !== undefined) {
        donnees[champ.name] = champ.type === 'number' ? Number(valeur) : valeur;
      }
    });
    try {
      if (modal.ligne) await api.put(`${config.endpoint}/${modal.ligne.id}`, donnees);
      else await api.post(config.endpoint, donnees);
      toast.success(modal.ligne ? 'Modification enregistrée.' : 'Enregistrement créé.');
      setModal(null);
      reload();
    } catch (error) {
      setErreurs(error.errorsApi || {});
      toast.error(error.messageApi);
    } finally { setEnvoi(false); }
  };

  const supprimer = async () => {
    setEnvoi(true);
    try {
      await api.delete(`${config.endpoint}/${aSupprimer.id}`);
      toast.success('Enregistrement supprimé.');
      setASupprimer(null);
      reload();
    } catch (error) { toast.error(error.messageApi); }
    finally { setEnvoi(false); }
  };

  const basculer = async (ligne) => {
    try {
      await api.post(`${config.endpoint}/${ligne.id}/toggle-active`);
      toast.success('Statut du compte mis à jour.');
      reload();
    } catch (error) { toast.error(error.messageApi); }
  };

  const activer = async (ligne) => {
    try {
      await api.post(`${config.endpoint}/${ligne.id}/activer`);
      toast.success('Inscription activée.');
      reload();
    } catch (error) { toast.error(error.messageApi); }
  };

  const colonnes = useMemo(() => [
    ...config.colonnes.map((colonne) => ({
      ...colonne,
      render: (ligne) => colonne.render
        ? colonne.render(ligne)
        : (colonne.key === 'is_active' || colonne.key === 'statut'
          ? <StatusBadge value={ligne[colonne.key]}>{colonne.key === 'is_active' ? (ligne.is_active ? 'Actif' : 'Inactif') : undefined}</StatusBadge>
          : (ligne[colonne.key] ?? '—')),
    })),
  ], [config.colonnes]);

  return (
    <>
      <PageHeader
        title={config.titre}
        subtitle={config.description}
        actions={config.allowCreate !== false && <Button onClick={() => ouvrir(null)}><Plus className="h-4 w-4" /> {config.nouveauLibelle || 'Nouveau'}</Button>}
      />

      <section className="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-card">
        <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
          <SearchInput value={recherche} onChange={setRecherche} placeholder={config.searchPlaceholder || 'Rechercher…'} className="sm:max-w-xs" />
          {(config.filtres || []).map((filtre) => (
            <FilterSelect
              key={filtre.name}
              value={filtres[filtre.name]}
              onChange={(v) => setFiltres((f) => ({ ...f, [filtre.name]: v }))}
              options={filtre.options}
              placeholder={filtre.label}
              label={filtre.label}
            />
          ))}
          <span role="status" className="sr-only text-xs text-slate-500 sm:not-sr-only sm:ml-auto sm:block">{loading ? 'Chargement…' : `${meta?.total ?? items?.length ?? 0} enregistrement(s)`}</span>
        </div>

        {error ? <p className="p-6 text-sm text-red-600">{error}</p> : (
          <DataTable
            columns={colonnes}
            data={items}
            loading={loading}
            emptyMessage={config.emptyMessage || 'Aucun enregistrement. Utilisez le bouton « Nouveau » pour en créer un.'}
            actions={(ligne) => (
              <>
                {config.extraActions?.(ligne, reload)}
                {config.toggleActive && (
                  <button type="button" onClick={() => basculer(ligne)} title={ligne.is_active ? 'Désactiver' : 'Activer'} aria-label={nommer(ligne.is_active ? 'Désactiver' : 'Activer', ligne, config)} className="rounded-lg p-2 text-slate-400 transition hover:bg-amber-50 hover:text-amber-600">
                    <Power className="h-4 w-4" />
                  </button>
                )}
                {config.activer && !ligne.is_active && (
                  <button type="button" onClick={() => activer(ligne)} title="Activer" aria-label={nommer('Activer', ligne, config)} className="rounded-lg p-2 text-slate-400 hover:bg-emerald-50 hover:text-emerald-600"><Power className="h-4 w-4" /></button>
                )}
                {config.allowEdit !== false && (
                  <button type="button" onClick={() => ouvrir(ligne)} title="Modifier" aria-label={nommer('Modifier', ligne, config)} className="rounded-lg p-2 text-slate-400 transition hover:bg-indigo-50 hover:text-indigo-600"><Pencil className="h-4 w-4" /></button>
                )}
                {config.allowDelete !== false && (
                  <button type="button" onClick={() => setASupprimer(ligne)} title="Supprimer" aria-label={nommer('Supprimer', ligne, config)} className="rounded-lg p-2 text-slate-400 transition hover:bg-red-50 hover:text-red-600"><Trash2 className="h-4 w-4" /></button>
                )}
              </>
            )}
          />
        )}
        {meta && <Pagination meta={meta} onChange={setPage} />}
      </section>

      <Modal
        open={Boolean(modal)}
        onClose={() => setModal(null)}
        // « Nouvelle filière », « Nouvel examen »… : le libellé du bouton est déjà accordé.
        title={modal?.ligne ? `Modifier ${config.titreSingulier || 'l’enregistrement'}` : (config.nouveauLibelle || `Nouveau ${config.titreSingulier || 'enregistrement'}`)}
        size={config.modalSize || 'lg'}
        footer={
          <>
            <Button variant="secondary" onClick={() => setModal(null)}>Annuler</Button>
            <Button type="submit" form="formulaire-crud" disabled={envoi}><Save className="h-4 w-4" /> {envoi ? 'Enregistrement…' : 'Enregistrer'}</Button>
          </>
        }
      >
        <form id="formulaire-crud" onSubmit={enregistrer} className={`grid gap-4 ${config.colonnesFormulaire || 'sm:grid-cols-2'}`}>
          {(config.champs || []).map((champ) => {
            const erreur = erreurs[champ.name]?.[0];
            const enEdition = Boolean(modal?.ligne);
            // `requisCreation` : obligatoire à la création seulement (ex. mot de passe).
            const commun = { label: champ.label, name: champ.name, error: erreur, required: champ.required || (champ.requisCreation && !enEdition) };
            if (champ.type === 'select') {
              return (
                <SelectInput
                  key={champ.name} {...commun}
                  value={form[champ.name] ?? ''}
                  onChange={(e) => setForm({ ...form, [champ.name]: e.target.value })}
                  options={champ.static ? champ.options : (options[champ.name] || []).map((o) => ({ value: o.id, label: libelleOption(o, champ) }))}
                />
              );
            }
            if (champ.type === 'checkbox') {
              return (
                <label key={champ.name} className="flex items-center gap-2 self-end pb-2 text-sm text-slate-700">
                  <input type="checkbox" name={champ.name} checked={Boolean(form[champ.name])}
                    onChange={(e) => setForm({ ...form, [champ.name]: e.target.checked })}
                    className="h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500" />
                  {champ.label}
                  {erreur && <span className="text-xs text-red-600">{erreur}</span>}
                </label>
              );
            }
            if (champ.type === 'textarea') {
              return (
                <label key={champ.name} className={champ.plein ? 'sm:col-span-2' : ''}>
                  <span className="mb-1.5 block text-sm font-medium text-slate-700">{champ.label}</span>
                  <textarea name={champ.name} rows={3} value={form[champ.name] ?? ''}
                    onChange={(e) => setForm({ ...form, [champ.name]: e.target.value })}
                    className="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100" />
                  {erreur && <span className="mt-1 block text-xs text-red-600">{erreur}</span>}
                </label>
              );
            }
            return (
              <FormInput key={champ.name} {...commun}
                className={champ.plein ? 'sm:col-span-2' : ''}
                type={champ.type || 'text'}
                step={champ.step}
                min={champ.min}
                max={champ.max}
                placeholder={enEdition && champ.placeholderEdition ? champ.placeholderEdition : champ.placeholder}
                value={form[champ.name] ?? ''}
                onChange={(e) => setForm({ ...form, [champ.name]: e.target.value })}
              />
            );
          })}
        </form>
      </Modal>

      <ConfirmDialog
        open={Boolean(aSupprimer)}
        onClose={() => setASupprimer(null)}
        onConfirm={supprimer}
        loading={envoi}
        title="Confirmer la suppression"
        message={`Voulez-vous vraiment supprimer « ${aSupprimer?.nom_complet || aSupprimer?.nom || aSupprimer?.matricule || ('#' + aSupprimer?.id)} » ? Cette action est irréversible et peut être refusée si des données y sont associées.`}
        confirmLabel="Supprimer"
      />
    </>
  );
}

/** Petit composant d'export réutilisé par les pages admin. */
export function BoutonExport({ url, nom, children }) {
  const toast = useToast();
  const [envoi, setEnvoi] = useState(false);
  const telecharger = async () => {
    setEnvoi(true);
    try {
      await downloadFile(url, nom);
      toast.success('Téléchargement lancé.');
    } catch (error) { toast.error(error.messageApi || 'Téléchargement impossible.'); }
    finally { setEnvoi(false); }
  };
  return <Button variant="secondary" onClick={telecharger} disabled={envoi}><Download className="h-4 w-4" /> {children}</Button>;
}
