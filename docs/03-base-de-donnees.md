# Base de données — ExamNote

## 1. Modèle relationnel

```mermaid
erDiagram
    USERS ||--o| ETUDIANTS : "profil étudiant"
    USERS ||--o| ENSEIGNANTS : "profil enseignant"
    USERS ||--o{ MEMBRES_JURY : "jury"
    USERS ||--o{ NOTES : "validation / saisie"
    USERS ||--o{ DELIBERATIONS : "validation"
    ETUDIANTS ||--o{ INSCRIPTIONS : "inscrit"
    ETUDIANTS ||--o{ NOTES : "reçoit"
    ETUDIANTS ||--o{ DELIBERATIONS : "concerné"
    FILIERES ||--o{ MODULES : "contient"
    FILIERES ||--o{ INSCRIPTIONS : "accueille"
    FILIERES ||--o{ SESSIONS_DELIBERATION : "organise"
    SEMESTRES ||--o{ MODULES : "contient"
    SEMESTRES ||--o{ INSCRIPTIONS : "inscrit en"
    SEMESTRES ||--o{ SESSIONS_DELIBERATION : "organise"
    ANNEES_UNIVERSITAIRES ||--o{ INSCRIPTIONS : "inscrit pour"
    ANNEES_UNIVERSITAIRES ||--o{ AFFECTATIONS : "affecte pour"
    ANNEES_UNIVERSITAIRES ||--o{ SESSIONS_DELIBERATION : "organise pour"
    ENSEIGNANTS ||--o{ AFFECTATIONS : "enseigne"
    MODULES ||--o{ AFFECTATIONS : "enseigné par"
    AFFECTATIONS ||--o{ EXAMENS : "planifie"
    EXAMENS ||--o{ NOTES : "évalué par"
    SESSIONS_DELIBERATION ||--o{ DELIBERATIONS : "contient"
    SESSIONS_DELIBERATION ||--o{ MEMBRES_JURY : "réuni"
    ETUDIANTS ||--o{ RECLAMATIONS : "conteste"
    NOTES ||--o| RECLAMATIONS : "contestée par"
    USERS ||--o{ RECLAMATIONS : "traite"
    USERS ||--o{ JOURNAL_ACTIVITES : "auteur"
    USERS ||--o{ NOTIFICATIONS : "destinataire"

    USERS {
        bigint id PK
        string nom
        string prenom
        string email UK
        string photo
        string password
        enum role
        boolean is_active
    }
    ETUDIANTS {
        bigint id PK
        bigint user_id UK, FK
        string matricule UK
        date date_naissance
        string telephone
    }
    ENSEIGNANTS {
        bigint id PK
        bigint user_id UK, FK
        string specialite
        string telephone
    }
    FILIERES {
        bigint id PK
        string nom
        string code UK
        text description
    }
    SEMESTRES {
        bigint id PK
        string nom
        tinyint numero
    }
    ANNEES_UNIVERSITAIRES {
        bigint id PK
        string libelle UK
        date date_debut
        date date_fin
        boolean is_active
    }
    INSCRIPTIONS {
        bigint id PK
        bigint etudiant_id FK
        bigint filiere_id FK
        bigint semestre_id FK
        bigint annee_universitaire_id FK
    }
    MODULES {
        bigint id PK
        string nom
        string code UK
        decimal coefficient
        bigint filiere_id FK
        bigint semestre_id FK
    }
    AFFECTATIONS {
        bigint id PK
        bigint enseignant_id FK
        bigint module_id FK
        bigint annee_universitaire_id FK
    }
    EXAMENS {
        bigint id PK
        bigint affectation_id FK
        date date_examen
        time heure_debut
        smallint duree
        string salle
        enum type
        enum session
        decimal coefficient
        enum statut
        timestamp rappel_envoye_at
    }
    NOTES {
        bigint id PK
        bigint etudiant_id FK
        bigint examen_id FK
        decimal valeur
        boolean absence
        text commentaire
        enum statut
        timestamp validated_at
        bigint validated_by FK
        bigint saisie_par FK
    }
    SESSIONS_DELIBERATION {
        bigint id PK
        bigint filiere_id FK
        bigint semestre_id FK
        bigint annee_universitaire_id FK
        date date_deliberation
        enum statut
        timestamp published_at
        bigint publie_par FK
    }
    MEMBRES_JURY {
        bigint id PK
        bigint session_deliberation_id FK
        bigint user_id FK
    }
    DELIBERATIONS {
        bigint id PK
        bigint session_deliberation_id FK
        bigint etudiant_id FK
        decimal moyenne_generale
        string decision_proposee
        string decision_finale
        text observation
        text justification
        timestamp validated_at
        bigint validated_by FK
        json resultat_snapshot
    }
    RECLAMATIONS {
        bigint id PK
        bigint etudiant_id FK
        bigint note_id UK, FK
        text motif
        enum statut
        text reponse
        decimal ancienne_valeur
        boolean ancienne_absence
        decimal nouvelle_valeur
        json rectification
        bigint traitee_par FK
        timestamp traitee_at
    }
    JOURNAL_ACTIVITES {
        bigint id PK
        bigint user_id FK
        string auteur
        string role
        string categorie
        string action
        string description
        morph sujet
        json details
        string ip
        timestamp created_at
    }
    NOTIFICATIONS {
        uuid id PK
        string type
        morph notifiable
        text data
        timestamp read_at
    }
```

## 2. Contraintes d’intégrité

| Table | Contrainte | Objectif |
| --- | --- | --- |
| `etudiants` | `user_id` unique | un seul profil étudiant par compte |
| `enseignants` | `user_id` unique | un seul profil enseignant par compte |
| `inscriptions` | unique (`etudiant_id`, `filiere_id`, `semestre_id`, `annee_universitaire_id`) | éviter les doubles inscriptions |
| `affectations` | unique (`enseignant_id`, `module_id`, `annee_universitaire_id`) | éviter les doubles affectations |
| `notes` | unique (`etudiant_id`, `examen_id`) | une seule note par étudiant et examen |
| `membres_jury` | unique (`session_deliberation_id`, `user_id`) | un jury ne figure qu’une fois par session |
| `deliberations` | unique (`session_deliberation_id`, `etudiant_id`) | une seule décision par étudiant et session |
| `reclamations` | `note_id` unique | une seule réclamation par note |
| `sessions_deliberation` | index composite `sessions_scope_index` | accélérer les filtres filière / semestre / année / statut |

Les suppressions sont **restrictives** (`restrictOnDelete`) sur les tables métier : on ne peut pas supprimer une filière qui possède des modules, ni un examen qui possède des notes. Les seules suppressions en cascade concernent les membres d’une session supprimée. Les profils et comptes peuvent être désactivés (`is_active = false`) plutôt que supprimés.

## 3. Migrations

23 migrations sont présentes :

- 4 migrations Laravel standards : `users`, `password_reset_tokens`, `failed_jobs`, `personal_access_tokens` ;
- 13 migrations métier numérotées de `000001` à `000013`, dans l’ordre des dépendances ;
- 6 migrations ajoutées ensuite : `notifications` (la cloche), `photo` des utilisateurs, `jobs` (file d’attente des e-mails), `journal_activites`, `reclamations`, et `rappel_envoye_at` sur les examens (rappel de la veille).

## 4. Jeu de données de démonstration

| Table | Volume |
| --- | ---: |
| `users` | 49 (1 admin, 5 enseignants, 3 jurys, 40 étudiants) |
| `filieres` | 3 |
| `semestres` | 2 |
| `annees_universitaires` | 1 (2026-2027, active) |
| `modules` | 12 |
| `inscriptions` | 40 |
| `affectations` | 12 |
| `examens` | 25 |
| `notes` | 168 (dont 2 brouillons) |
| `sessions_deliberation` | 3 (dont 1 publiée) |
| `deliberations` | 28 |
| `journal_activites` | 16 |
| `notifications` | 14 |
| `reclamations` | 0 |

Les seeders sont : `ReferenceSeeder`, `ComptesDemoSeeder`, `DonneesAcademiquesSeeder`, `DeliberationSeeder`, `JournalDemoSeeder`, orchestrés par `DatabaseSeeder`. La commande `php artisan migrate:fresh --seed --force` reconstruit entièrement ce jeu de données.

Pour la soutenance, `php artisan db:seed --class=DemoSoutenanceSeeder` complète ensuite ces données : une session prête à délibérer, une note manquante, une réclamation, l’historique de l’année précédente (`HistoriqueDemoSeeder`) et des notifications réalistes.
