# Architecture — ExamNote

## 1. Vue d’ensemble

```mermaid
flowchart LR
    U[Utilisateur] --> F[Frontend React<br/>Vite + Tailwind]
    F -->|Axios + Bearer token| A[API Laravel 12]
    A --> M[Middlewares<br/>auth:sanctum / role / actif]
    M --> C[Contrôleurs API]
    C --> R[Form Requests + Resources]
    C --> S[Services métier]
    S --> E[(Base MySQL/MariaDB)]
    C --> X[Exports PDF / Excel]
    X --> U
    S --> D[DashboardController<br/>statistiques SQL]
    D --> F
    S --> Q[File d’attente<br/>e-mails]
    Q --> G[Serveur SMTP]
    K[Planificateur<br/>rappels de la veille] --> S
```

## 2. Couches backend

| Couche | Rôle | Exemples |
| --- | --- | --- |
| Routes | Déclaration des endpoints et des middlewares | `routes/api.php` |
| Middlewares | Authentification Sanctum, rôle, compte actif | `Authenticate`, `EnsureRole`, `EnsureAccountActive` |
| Form Requests | Validation et messages français | `NotesRequest`, `SessionDeliberationRequest` |
| Contrôleurs | Orchestration HTTP, filtres, pagination | `NoteController`, `SessionDeliberationController` |
| Resources | Normalisation JSON | `NoteResource`, `DeliberationResource` |
| Services | Règles académiques et logique métier | `CalculMoyenneService`, `DeliberationService`, `ResultatService`, `ReclamationService`, `ImportNotesService`, `AgendaService`, `RappelExamenService`, `AnalyseService`, `JournalService`, `NotificationService` |
| Modèles | Relations Eloquent et contraintes | `Etudiant`, `Module`, `Deliberation` |
| Policies | Droits sur les notes et délibérations | `NotePolicy`, `DeliberationPolicy` |
| Exports | Documents générés à la volée | `ReleveExport`, `ProcesVerbalExport` |
| Notifications | Cloche en base et e-mails mis en file d’attente | `NotificationApplication`, `ResultatsPubliesEmail`, `RappelExamenEmail` |
| Tâches planifiées | Rappel des examens la veille (`dailyAt`, heure dans `config/academique.php`) | `examens:rappels` (`EnvoyerRappelsExamens`) |

### Diagramme de composants (PlantUML)

```plantuml
@startuml
title ExamNote — composants principaux
actor Utilisateur
package "Frontend React" {
  [AuthContext] as Auth
  [ProtectedRoute] as PR
  [Pages / Dashboards] as Pages
  [Client Axios] as Axios
}
package "Backend Laravel" {
  [Routes API] as Routes
  [Middlewares] as MW
  [Contrôleurs] as Ctrl
  [Form Requests] as FR
  [Services académiques] as Services
  [Modèles Eloquent] as Models
  [Exports] as Exports
}
database "MySQL / MariaDB" as DB

Utilisateur --> Pages
Pages --> Auth
Pages --> PR
Pages --> Axios
Axios --> Routes : HTTPS + Bearer
Routes --> MW
MW --> Ctrl
Ctrl --> FR
Ctrl --> Services
Ctrl --> Exports
Services --> Models
Ctrl --> Models
Models --> DB
Exports --> Utilisateur : PDF / XLSX
@enduml
```

## 3. Séquence : publication des résultats

```mermaid
sequenceDiagram
    participant J as Jury
    participant F as Frontend
    participant API as API Laravel
    participant S as DeliberationService
    participant B as Base de données

    J->>F: Préparer la session
    F->>API: POST /sessions-deliberation/{id}/preparer
    API->>S: preparerSession()
    S->>B: Lit les notes validées et calcule les propositions
    S->>B: Crée/met à jour les délibérations + snapshot
    J->>F: Valider les décisions
    F->>API: POST /sessions-deliberation/{id}/valider
    API->>S: validerTous()
    S->>B: validated_at / validated_by (incomplets ignorés)
    J->>F: Publier
    F->>API: POST /sessions-deliberation/{id}/publier
    API->>S: publier()
    S->>B: statut=publie, published_at, snapshot figé
    Note over S,B: Toute nouvelle préparation ou modification est refusée
    API-->>F: 200 { success: true }
    F-->>J: Résultats visibles par les étudiants
```

## 4. Frontend

- `main.jsx` : `BrowserRouter` → `AuthProvider` → `ToastProvider` → `App` ;
- `App.jsx` : routes publiques (`/connexion`) et routes protégées par `ProtectedRoute` ;
- `layouts/MainLayout.jsx` : en-tête, menu latéral responsive, fil d’Ariane, profil et déconnexion ;
- `components/CrudPage.jsx` : moteur générique des CRUD administrateur configuré dans `pages/admin/configs.jsx` ;
- `hooks/useApi.js` : chargement normalisé des réponses paginées et plates ;
- `lib/api.js` : client Axios unique, token Sanctum dans `localStorage`, téléchargements blob ;
- `components/Charts.jsx` : graphiques Recharts alimentés par `/dashboard` ; styles communs dans `lib/graphiques.jsx` ;
- `components/ComptesDemo.jsx` : boutons de connexion rapide, visibles seulement en développement ou si `VITE_COMPTES_DEMO=true`.

## 5. Sécurité

1. Le token est joint à chaque requête via un intercepteur Axios. Une réponse 401 efface le token et redirige vers `/connexion`.
2. Le middleware `Authenticate` répond systématiquement en JSON 401 pour les routes API (jamais de redirect HTML).
3. `EnsureRole` vérifie le rôle et l’état actif du compte avant d’atteindre le contrôleur.
4. Les policies interdisent la modification d’une note validée par un enseignant et toute modification après publication.
5. Le frontend masque les pages non autorisées, mais la sécurité effective reste côté API.
