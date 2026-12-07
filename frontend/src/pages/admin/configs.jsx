import { formatDate, libelle } from '../../lib/format';
import { StatusBadge } from '../../components/Ui';

const nomPrenom = (ligne) => (
  <div>
    <p className="font-medium text-slate-800">{ligne.nom_complet || `${ligne.prenom} ${ligne.nom}`}</p>
    <p className="text-xs text-slate-500">{ligne.email}</p>
  </div>
);

const statutCompte = (ligne) => <StatusBadge value={ligne.is_active ? 'actif' : 'inactif'} />;

/** Obligatoire à la création (aucun mot de passe par défaut), facultatif en modification. */
const CHAMP_MOT_DE_PASSE = {
  name: 'password', label: 'Mot de passe', type: 'password', requisCreation: true,
  placeholder: '8 caractères min., lettres et chiffres',
  placeholderEdition: 'Laissez vide pour ne pas le changer',
};

export const ETUDIANTS = {
  endpoint: '/etudiants', titre: 'Étudiants', titreSingulier: 'étudiant', description: 'Gérez les inscriptions et les comptes étudiants.',
  nouveauLibelle: 'Nouvel étudiant', searchPlaceholder: 'Matricule, nom, e-mail…',
  colonnes: [
    { key: 'matricule', label: 'Matricule' },
    { key: 'nom_complet', label: 'Étudiant', render: nomPrenom },
    { key: 'telephone', label: 'Téléphone' },
    { key: 'is_active', label: 'Statut', render: statutCompte },
  ],
  champs: [
    { name: 'nom', label: 'Nom', required: true },
    { name: 'prenom', label: 'Prénom', required: true },
    { name: 'email', label: 'E-mail', type: 'email', required: true },
    { name: 'matricule', label: 'Matricule', required: true, placeholder: 'ENF-2026-001' },
    CHAMP_MOT_DE_PASSE,
    { name: 'date_naissance', label: 'Date de naissance', type: 'date' },
    { name: 'telephone', label: 'Téléphone' },
    { name: 'filiere_id', label: 'Filière', type: 'select', endpoint: '/filieres' },
    { name: 'semestre_id', label: 'Semestre', type: 'select', endpoint: '/semestres' },
    { name: 'annee_universitaire_id', label: 'Année universitaire', type: 'select', endpoint: '/annees-universitaires', optionLabel: (o) => o.libelle },
  ],
  activer: true,
  filtres: [{ name: 'is_active', label: 'Statut', options: [{ value: 1, label: 'Actifs' }, { value: 0, label: 'Inactifs' }] }],
};

export const ENSEIGNANTS = {
  endpoint: '/enseignants', titre: 'Enseignants', titreSingulier: 'enseignant', description: 'Gérez les enseignants et leurs coordonnées.',
  nouveauLibelle: 'Nouvel enseignant', searchPlaceholder: 'Nom, spécialité, e-mail…',
  colonnes: [
    { key: 'nom_complet', label: 'Enseignant', render: nomPrenom },
    { key: 'specialite', label: 'Spécialité' },
    { key: 'telephone', label: 'Téléphone' },
    { key: 'is_active', label: 'Statut', render: statutCompte },
  ],
  champs: [
    { name: 'nom', label: 'Nom', required: true },
    { name: 'prenom', label: 'Prénom', required: true },
    { name: 'email', label: 'E-mail', type: 'email', required: true },
    CHAMP_MOT_DE_PASSE,
    { name: 'specialite', label: 'Spécialité', plein: true },
    { name: 'telephone', label: 'Téléphone' },
  ],
};

export const JURYS = {
  endpoint: '/jurys', titre: 'Jurys', titreSingulier: 'membre du jury', description: 'Gérez les membres des jurys de délibération.',
  nouveauLibelle: 'Nouveau membre', searchPlaceholder: 'Nom ou e-mail…',
  colonnes: [
    { key: 'nom_complet', label: 'Membre', render: nomPrenom },
    { key: 'role', label: 'Rôle', render: () => 'Jury' },
    { key: 'is_active', label: 'Statut', render: statutCompte },
  ],
  champs: [
    { name: 'nom', label: 'Nom', required: true },
    { name: 'prenom', label: 'Prénom', required: true },
    { name: 'email', label: 'E-mail', type: 'email', required: true },
    CHAMP_MOT_DE_PASSE,
  ],
};

export const UTILISATEURS = {
  endpoint: '/utilisateurs', titre: 'Utilisateurs', titreSingulier: 'utilisateur', description: 'Gérez les comptes et les autorisations.',
  nouveauLibelle: 'Nouvel utilisateur', searchPlaceholder: 'Nom, e-mail, rôle…',
  colonnes: [
    { key: 'nom_complet', label: 'Utilisateur', render: nomPrenom },
    { key: 'role', label: 'Rôle', render: (l) => <StatusBadge value={l.role}>{libelle(l.role)}</StatusBadge> },
    { key: 'created_at', label: 'Créé le', render: (l) => formatDate(l.created_at) },
    { key: 'is_active', label: 'Statut', render: statutCompte },
  ],
  champs: [
    { name: 'nom', label: 'Nom', required: true },
    { name: 'prenom', label: 'Prénom', required: true },
    { name: 'email', label: 'E-mail', type: 'email', required: true },
    CHAMP_MOT_DE_PASSE,
    { name: 'role', label: 'Rôle', type: 'select', static: true, required: true, options: [
      { value: 'administrateur', label: 'Administrateur' }, { value: 'enseignant', label: 'Enseignant' },
      { value: 'jury', label: 'Jury' }, { value: 'etudiant', label: 'Étudiant' },
    ] },
    { name: 'is_active', label: 'Compte actif', type: 'checkbox' },
  ],
  toggleActive: true,
  filtres: [
    { name: 'role', label: 'Tous les rôles', options: ['administrateur', 'enseignant', 'jury', 'etudiant'].map((v) => ({ value: v, label: libelle(v) })) },
    { name: 'is_active', label: 'Statut', options: [{ value: 1, label: 'Actifs' }, { value: 0, label: 'Inactifs' }] },
  ],
};

export const FILIERES = {
  endpoint: '/filieres', titre: 'Filières', titreSingulier: 'filière', description: 'Les filières de formation proposées.',
  nouveauLibelle: 'Nouvelle filière', searchPlaceholder: 'Nom ou code…',
  colonnes: [
    { key: 'code', label: 'Code' },
    { key: 'nom', label: 'Filière' },
    { key: 'description', label: 'Description' },
  ],
  champs: [
    { name: 'nom', label: 'Nom', required: true },
    { name: 'code', label: 'Code', required: true, placeholder: 'DD' },
    { name: 'description', label: 'Description', type: 'textarea', plein: true },
  ],
};

export const SEMESTRES = {
  endpoint: '/semestres', titre: 'Semestres', titreSingulier: 'semestre', description: 'Les semestres de l’année universitaire.',
  nouveauLibelle: 'Nouveau semestre',
  colonnes: [{ key: 'numero', label: 'Numéro' }, { key: 'nom', label: 'Nom' }],
  champs: [
    { name: 'nom', label: 'Nom', required: true, placeholder: 'Semestre 1' },
    { name: 'numero', label: 'Numéro', type: 'number', min: 1, max: 10, required: true },
  ],
};

export const ANNEES = {
  endpoint: '/annees-universitaires', titre: 'Années universitaires', titreSingulier: 'année universitaire', description: 'Gérez les périodes académiques.',
  nouveauLibelle: 'Nouvelle année', searchPlaceholder: 'Libellé…',
  colonnes: [
    { key: 'libelle', label: 'Année' },
    { key: 'date_debut', label: 'Début', render: (l) => formatDate(l.date_debut) },
    { key: 'date_fin', label: 'Fin', render: (l) => formatDate(l.date_fin) },
    { key: 'is_active', label: 'Active', render: (l) => <StatusBadge value={l.is_active ? 'actif' : 'inactif'} /> },
  ],
  champs: [
    { name: 'libelle', label: 'Libellé', required: true, placeholder: '2026-2027' },
    { name: 'date_debut', label: 'Date de début', type: 'date', required: true },
    { name: 'date_fin', label: 'Date de fin', type: 'date', required: true },
    { name: 'is_active', label: 'Année active', type: 'checkbox' },
  ],
};

export const MODULES = {
  endpoint: '/modules', titre: 'Modules', titreSingulier: 'module', description: 'Les modules enseignés par filière et semestre.',
  nouveauLibelle: 'Nouveau module', searchPlaceholder: 'Nom ou code…',
  colonnes: [
    { key: 'code', label: 'Code' },
    { key: 'nom', label: 'Module' },
    { key: 'filiere', label: 'Filière' },
    { key: 'semestre', label: 'Semestre' },
    { key: 'coefficient', label: 'Coef.', render: (l) => l.coefficient },
  ],
  champs: [
    { name: 'nom', label: 'Nom', required: true },
    { name: 'code', label: 'Code', required: true },
    { name: 'coefficient', label: 'Coefficient', type: 'number', step: '0.5', min: 0.5, max: 10, required: true },
    { name: 'filiere_id', label: 'Filière', type: 'select', endpoint: '/filieres', required: true },
    { name: 'semestre_id', label: 'Semestre', type: 'select', endpoint: '/semestres', required: true },
    { name: 'description', label: 'Description', type: 'textarea', plein: true },
  ],
};

export const AFFECTATIONS = {
  endpoint: '/affectations', titre: 'Affectations', titreSingulier: 'affectation', description: 'Affectez un enseignant à un module pour une année.',
  nouveauLibelle: 'Nouvelle affectation', searchPlaceholder: 'Module ou enseignant…',
  decrireLigne: (l) => `${l.module?.nom || l.module || ''} — ${l.enseignant || ''}`,
  colonnes: [
    { key: 'module', label: 'Module', render: (l) => (<div><p className="font-medium text-slate-800">{l.module?.nom || l.module}</p><p className="text-xs text-slate-500">{l.module?.code}</p></div>) },
    { key: 'enseignant', label: 'Enseignant' },
    { key: 'annee_universitaire', label: 'Année' },
  ],
  champs: [
    { name: 'enseignant_id', label: 'Enseignant', type: 'select', endpoint: '/enseignants', required: true },
    { name: 'module_id', label: 'Module', type: 'select', endpoint: '/modules', optionLabel: (o) => `${o.code} — ${o.nom}`, required: true },
    { name: 'annee_universitaire_id', label: 'Année universitaire', type: 'select', endpoint: '/annees-universitaires', optionLabel: (o) => o.libelle, required: true },
  ],
};

export const EXAMENS = {
  endpoint: '/examens', titre: 'Examens', titreSingulier: 'examen', description: 'Planifiez les devoirs, examens et sessions de rattrapage.',
  nouveauLibelle: 'Nouvel examen', searchPlaceholder: 'Module, salle…',
  decrireLigne: (l) => `${l.module || 'examen'} du ${formatDate(l.date_examen)}`,
  colonnes: [
    { key: 'module', label: 'Module' },
    { key: 'date_examen', label: 'Date', render: (l) => formatDate(l.date_examen) },
    { key: 'type', label: 'Type', render: (l) => libelle(l.type) },
    { key: 'session', label: 'Session', render: (l) => <StatusBadge value={l.session} /> },
    { key: 'statut', label: 'Statut', render: (l) => <StatusBadge value={l.statut} /> },
  ],
  champs: [
    { name: 'affectation_id', label: 'Affectation', type: 'select', endpoint: '/affectations', optionLabel: (o) => `${o.module?.code || 'Module'} — ${o.module?.nom || ''} (${o.enseignant || ''})`, required: true, plein: true },
    { name: 'date_examen', label: 'Date', type: 'date', required: true },
    { name: 'heure_debut', label: 'Heure', type: 'time' },
    { name: 'duree', label: 'Durée (min)', type: 'number', min: 15, max: 600 },
    { name: 'salle', label: 'Salle' },
    { name: 'type', label: 'Type', type: 'select', static: true, required: true, options: [{ value: 'devoir', label: 'Devoir' }, { value: 'examen', label: 'Examen' }, { value: 'rattrapage', label: 'Rattrapage' }] },
    { name: 'session', label: 'Session', type: 'select', static: true, required: true, options: [{ value: 'normale', label: 'Normale' }, { value: 'rattrapage', label: 'Rattrapage' }] },
    { name: 'coefficient', label: 'Coefficient', type: 'number', step: '0.5', min: 0.5, max: 10, required: true },
    { name: 'statut', label: 'Statut', type: 'select', static: true, required: true, options: ['programme', 'en_cours', 'termine', 'archive'].map((v) => ({ value: v, label: libelle(v) })) },
  ],
  filtres: [
    { name: 'statut', label: 'Tous les statuts', options: ['programme', 'en_cours', 'termine', 'archive'].map((v) => ({ value: v, label: libelle(v) })) },
    { name: 'session', label: 'Toutes sessions', options: [{ value: 'normale', label: 'Normale' }, { value: 'rattrapage', label: 'Rattrapage' }] },
  ],
};
