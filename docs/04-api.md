# API REST — ExamNote

Base URL : `http://localhost:8000/api` (ou `http://127.0.0.1:8000/api`).

## 1. Authentification

```http
POST /api/login
Content-Type: application/json

{ "email": "admin@example.com", "password": "Demo@1234" }
```

Réponse :

```json
{
  "success": true,
  "message": "Connexion réussie.",
  "data": {
    "user": { "id": 1, "nom": "Admin", "role": "administrateur" },
    "token": "1|xxxxxxxxxxxxxxxx",
    "redirect": "/admin/dashboard"
  }
}
```

Le token Sanctum doit ensuite être envoyé sur chaque route protégée :

```http
Authorization: Bearer 1|xxxxxxxxxxxxxxxx
```

`POST /api/logout` supprime le token courant. `GET /api/me` renvoie l’utilisateur, son rôle et sa redirection. `GET/PUT /api/profile` gère le profil.

La route `/api/login` est protégée par `throttle:5,1` (5 tentatives par minute). Les scripts qui enchaînent beaucoup de connexions peuvent recevoir un `429 Too Many Requests`.

### Mot de passe oublié (routes publiques)

| Route | Corps | Effet |
| --- | --- | --- |
| `POST /api/mot-de-passe/oublie` | `{ "email" }` | Envoie un lien `FRONTEND_URL/reinitialiser-mot-de-passe?token=…&email=…` si un compte **actif** existe. La réponse est identique dans tous les cas, pour ne pas révéler quels e-mails ont un compte. Limité à 3 demandes/minute par IP et 1 e-mail/minute par compte. |
| `POST /api/mot-de-passe/reinitialiser` | `{ "token", "email", "password", "password_confirmation" }` | Change le mot de passe (8 caractères, lettres et chiffres) et supprime tous les tokens de l’utilisateur. Jeton faux, expiré (60 min) ou déjà utilisé : `422` avec l’erreur sur `token`. Limité à 5 tentatives/minute. |

## 2. Format des réponses

| Cas | Format |
| --- | --- |
| Succès | `{ "success": true, "message": "...", "data": ... }` |
| Erreur | `{ "success": false, "message": "...", "errors": { "champ": ["..."] } }` |
| Liste paginée | `data.data`, `data.current_page`, `data.last_page`, `data.per_page`, `data.total` |

Codes utilisés : `200` OK, `201` création, `401` non authentifié, `403` rôle interdit, `404` introuvable, `422` validation, `429` trop de requêtes.

## 3. Endpoints

### Communs (utilisateur authentifié)

| Méthode | Endpoint | Description |
| --- | --- | --- |
| GET | `/me` | Utilisateur connecté et redirection |
| POST | `/logout` | Déconnexion (suppression du token) |
| GET | `/profile` | Profil détaillé |
| PUT | `/profile` | Mise à jour du profil |
| GET | `/dashboard` | Statistiques et graphiques selon le rôle |
| GET | `/examens` | Examens visibles selon le rôle |
| GET | `/examens/{id}` | Détail d’un examen |
| GET | `/notes` | Notes visibles selon le rôle |
| GET | `/notes/{id}` | Détail d’une note (policy) |
| GET | `/filieres`, `/semestres`, `/annees-universitaires`, `/modules` | Listes de référence |
| GET | `/exports/releve/{etudiant_id}` | Relevé PDF ou Excel (`?format=pdf\|xlsx`, `&session_id=` optionnel) |

### Administrateur

| Méthode | Endpoint | Description |
| --- | --- | --- |
| CRUD | `/etudiants`, `/enseignants`, `/jurys`, `/utilisateurs`, `/filieres`, `/semestres`, `/annees-universitaires`, `/modules`, `/affectations` | Gestion des référentiels |
| POST | `/etudiants/{id}/activer` | Activation d’un profil étudiant |
| POST | `/utilisateurs/{id}/toggle-active` | Activation / désactivation d’un compte |
| POST | `/examens`, PUT/DELETE `/examens/{id}` | Gestion des examens |
| POST | `/deliberations/{id}/rouvrir` | Réouverture d’une décision validée (non publiée) |

### Enseignant (et administrateur)

| Méthode | Endpoint | Description |
| --- | --- | --- |
| GET | `/mes-modules` | Modules affectés pour l’année active |
| GET | `/mes-examens` | Examens des modules affectés |
| GET | `/suivi-notes` | Progression de la validation par examen |
| GET | `/examens/{id}/etudiants` | Étudiants concernés et notes existantes |
| POST | `/notes` | Enregistrement en lot (`validation: true\|false`) |
| POST | `/notes/valider` | Validation d’un examen ou d’une sélection |
| GET | `/examens/{id}/modele-notes` | Modèle Excel de saisie (étudiants de l’examen, notes déjà saisies) |
| POST | `/examens/{id}/import-notes` | Lecture d’un fichier `fichier` (.xlsx, .xls, .csv) : renvoie `notes`, `erreurs`, `ignorees` **sans rien enregistrer** |
| PUT | `/notes/{id}` | Modification d’une note (note validée : administrateur, `motif` obligatoire, refusée si le semestre est publié) |
| DELETE | `/notes/{id}` | Suppression d’une note brouillon |

Exemple de création :

```json
{
  "examen_id": 3,
  "validation": false,
  "notes": [
    { "etudiant_id": 12, "valeur": 14.5, "commentaire": "Bonne copie." },
    { "etudiant_id": 13, "valeur": null, "absence": true }
  ]
}
```

### Jury (et administrateur)

| Méthode | Endpoint | Description |
| --- | --- | --- |
| CRUD | `/sessions-deliberation` | Sessions de délibération |
| POST | `/sessions-deliberation/{id}/preparer` | Calcul des propositions et snapshots |
| POST | `/sessions-deliberation/{id}/valider` | Validation en lot |
| POST | `/sessions-deliberation/{id}/publier` | Publication définitive |
| GET | `/sessions-deliberation/{id}/resultats` | Résultats filtrables d’une session |
| GET | `/deliberations`, `/deliberations/{id}` | Consultation des décisions |
| PUT | `/deliberations/{id}` | Modification justifiée d’une décision |
| POST | `/deliberations/{id}/valider` | Validation individuelle |
| GET | `/resultats`, `/resultats/{etudiant_id}` | Résultats agrégés |
| GET | `/exports/proces-verbal/{session_id}` | PV PDF ou Excel (`?format=pdf\|xlsx`) |

### Étudiant

| Méthode | Endpoint | Description |
| --- | --- | --- |
| GET | `/resultats/mes-resultats` | Résultats publiés de l’étudiant connecté (`?session_id=` pour un semestre de son historique) ; inclut `historique`, `compensation`, `annuel` |

Cette route est déclarée avant `/resultats/{id}` pour éviter toute confusion d’URL. Si aucune session n’est publiée pour l’étudiant, la réponse contient `data.disponible = false` et un message, sans exposer de moyenne.

## 4. Filtrages et paramètres

Les listes acceptent `q`, `page`, `per_page`, `tri` et `ordre`, ainsi que des filtres spécifiques (`statut`, `filiere_id`, `semestre_id`, `annee_universitaire_id`, `decision`, `session_deliberation_id`, `module_id`, `examen_id`, etc.). Les paramètres inutiles sont ignorés ; les valeurs sont validées par les Form Requests ou les contrôleurs.

## 5. Contrôle d’accès

- Les routes sont protégées par `auth:sanctum`, puis par `role:...` et `actif` ;
- les policies `NotePolicy` et `DeliberationPolicy` affinent les droits sur chaque ressource ;
- un enseignant ne peut modifier que les notes de ses affectations ;
- une note validée est verrouillée pour les enseignants ; l’administrateur peut la corriger avec un motif, mais jamais après publication (seule une réclamation peut alors la changer) ;
- une session publiée est figée pour tous, y compris l’administrateur ;

Toute tentative non autorisée renvoie un JSON explicite en français.
