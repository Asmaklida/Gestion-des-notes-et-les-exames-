export const formatDate = (date) => {
  if (!date) return '—';
  const d = new Date(date);
  return Number.isNaN(d.getTime()) ? '—' : d.toLocaleDateString('fr-FR');
};

export const formatDateTime = (date) => {
  if (!date) return '—';
  const d = new Date(date);
  return Number.isNaN(d.getTime()) ? '—' : d.toLocaleString('fr-FR');
};

export const formatNote = (value) => {
  if (value === null || value === undefined || value === '') return '—';
  return Number(value).toFixed(2).replace('.', ',');
};

export const formatPct = (value) => `${Math.round(Number(value) || 0)} %`;

export const LIBELLES = {
  administrateur: 'Administrateur',
  enseignant: 'Enseignant',
  jury: 'Jury',
  etudiant: 'Étudiant',
  admis: 'Admis',
  rattrapage: 'Rattrapage',
  ajourne: 'Ajourné',
  incomplet: 'Résultat incomplet',
  brouillon: 'Brouillon',
  en_cours: 'En cours',
  programme: 'Programmé',
  termine: 'Terminé',
  archive: 'Archivé',
  actif: 'Actif',
  inactif: 'Inactif',
  valide: 'Validé',
  publie: 'Publié',
  valide_statut: 'Validé',
  normale: 'Normale',
  devoir: 'Devoir',
  examen: 'Examen',
  en_attente: 'En attente',
  acceptee: 'Acceptée',
  rejetee: 'Rejetée',
};

export const libelle = (value) => LIBELLES[value] ?? value ?? '—';

export const queryString = (params) => {
  const search = new URLSearchParams();
  Object.entries(params || {}).forEach(([key, value]) => {
    if (value !== null && value !== undefined && value !== '') search.append(key, value);
  });
  const str = search.toString();
  return str ? `?${str}` : '';
};

/** « Devoir », « Examen · rattrapage »… : distingue les épreuves d'un même module. */
export const libelleEpreuve = (note) => [
  note?.type_examen ? libelle(note.type_examen) : null,
  note?.session_examen === 'rattrapage' ? 'rattrapage' : null,
].filter(Boolean).join(' · ');

// Décision proposée d’une délibération, avec la mention « par compensation »
// quand la règle des semestres appariés (S1/S2) l’a rendue admis.
export const libelleDecisionProposee = (deliberation) => {
  const texte = libelle(deliberation?.decision_proposee);
  return deliberation?.resultat_snapshot?.compensation ? `${texte} (par compensation)` : texte;
};

// Seuils de config/academique.php : 5 (note éliminatoire) et 10 (admis).
export const SEUIL_ELIMINATOIRE = 5;
export const SEUIL_ADMIS = 10;

/** 'rouge' sous 5 ou hors échelle, 'ambre' sous 10, 'vert' à partir de 10, null sans note. */
export function niveauNote(valeur) {
  if (valeur === null || valeur === undefined || valeur === '' || Number.isNaN(Number(valeur))) return null;
  const n = Number(valeur);
  if (n < SEUIL_ELIMINATOIRE || n > 20) return 'rouge';
  if (n < SEUIL_ADMIS) return 'ambre';
  return 'vert';
}

export const TEXTE_NIVEAU = { rouge: 'text-red-700', ambre: 'text-amber-700', vert: 'text-emerald-700' };
