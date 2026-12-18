# ExamNote — Exam & Grade Management System

[![Tests](https://github.com/Asmaklida/Gestion-des-notes-et-les-exames-/actions/workflows/tests.yml/badge.svg)](https://github.com/Asmaklida/Gestion-des-notes-et-les-exames-/actions/workflows/tests.yml)

Application complete de gestion des examens, des notes, des moyennes et des délibérations, avec une interface **entièrement en français** et une API Laravel sécurisée.

Le projet est composé de :

- `backend/` : API REST Laravel 12 + Sanctum, MySQL/MariaDB, Eloquent, Form Requests, Policies, services métier, exports PDF et Excel ;
- `frontend/` : application React 18 (Vite), Tailwind CSS, React Router, Axios, Lucide, Recharts, Context API ;
- `docs/` : cahier des charges, architecture, base de données, API, guide utilisateur et règles académiques ;
- `TASKS.md` : historique des neuf phases de réalisation initiales ;
- `ISSUES.md` : travaux restants et points de sécurité à traiter.

Aucune donnée fictive n’est câblée dans l’interface : **tous les tableaux de bord, graphiques, relevés et procès-verbaux sont calculés à partir de la base de données**.

## État du projet — version 1.0 (décembre 2026)

**Terminé et vérifié :**

- les quatre espaces (administration, enseignant, jury, étudiant), avec saisie et validation des notes, rattrapage, délibération, publication, relevés et procès-verbaux en PDF et Excel ;
- la sécurité : mots de passe solides, sessions de 8 heures, limitation des tentatives, en-têtes de sécurité, aucun compte de démonstration possible en production ;
- « mot de passe oublié » avec envoi réel d’e-mails, essayé de bout en bout avec Gmail ;
- une cloche de notifications dans la barre du haut : résultats publiés (étudiants), nouvel examen programmé (étudiants inscrits), notes validées (jury de la session) ;
- un e-mail « Vos résultats sont publiés » à chaque étudiant au moment de la publication (lien vers ses résultats, sans aucune note), envoyé en arrière-plan ;
- des relevés et procès-verbaux PDF à l’allure officielle : en-tête de l’établissement, moyennes colorées, badges de mention et de décision, cases de signature ;
- un journal d’activité pour l’administrateur : qui a saisi, corrigé ou validé une note, modifié une décision ou publié une session, et quand (ancienne et nouvelle valeur, justification) ; entrées impossibles à modifier ou supprimer ;
- des réclamations : l’étudiant conteste une note publiée (15 jours, une par note), l’enseignant accepte en corrigeant ou rejette ; une correction rectifie le résultat publié, avec notification de l’étudiant et du jury, mention sur le relevé et trace dans le journal ;
- un agenda des examens pour chaque rôle (vue mensuelle, détail d’un examen, export `.ics` vers Google Agenda ou Outlook) ; un rappel la veille de chaque examen (cloche et e-mail), automatique à 18 h ou envoyé par l’administrateur depuis l’agenda ; une salle déjà occupée, une classe déjà convoquée ou un enseignant déjà pris sur le même créneau est refusé à la programmation, et l’agenda de l’administrateur signale les conflits ;
- l’analyse des résultats d’une session (administration et jury) : moyenne, médiane, écart type, répartition des moyennes, décisions, mentions, statistiques par module avec les modules à surveiller, meilleures moyennes et comparaison des sessions ;
- l’import des notes depuis Excel ou CSV : modèle pré-rempli par examen, lecture vérifiée ligne par ligne (matricule, note 0–20, `ABS`, doublons), notes placées dans la grille pour relecture avant brouillon ou validation ;
- une photo de profil pour chaque utilisateur, recadrée et réencodée par le serveur (JPG, PNG ou WebP, 2 Mo au plus) ;
- l’accessibilité : contrôle automatique WCAG 2.1 A/AA, navigation complète au clavier, annonces pour les lecteurs d’écran ;
- les tests, relancés automatiquement sur GitHub à chaque modification :
  - 103 tests backend, sur SQLite et sur MySQL 8 ;
  - 18 tests unitaires frontend et 51 tests de bout en bout dans un vrai navigateur ;
  - 0 vulnérabilité connue dans les dépendances (`composer audit`, `npm audit`).

**Pour plus tard, facultatif :**

- la mise en ligne sur un serveur, en suivant [docs/07-deploiement.md](docs/07-deploiement.md) ;
- un essai d’écoute avec NVDA ([docs/08-test-lecteur-ecran.md](docs/08-test-lecteur-ecran.md)) : le parcours a déjà été vérifié automatiquement.

---

## 1. Stack et versions

| Couche | Technologie | Version |
| --- | --- | --- |
| Backend | PHP / Laravel | PHP ≥ 8.2 / Laravel 12 |
| Authentification | Laravel Sanctum (Bearer token) | ^4.0 |
| Base de données | MySQL / MariaDB | testé sur MySQL 8.0 |
| Frontend | React / Vite / React Router | 18.3 / 8 / 7 |
| Styles | Tailwind CSS | 3.4 |
| Graphiques | Recharts | 2.13 |
| Tests backend | PHPUnit (via `artisan test`) | 11 |
| Tests frontend | Vitest + Testing Library, Playwright + axe-core | 5 / 1.65 |
| Exports | maatwebsite/excel + dompdf | ^3.1 / ^2.2 |

---

## 2. Prérequis

- PHP ≥ 8.2 avec les extensions `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `dom` (XAMPP convient) ;
- Composer 2 ;
- Node.js ≥ 22.12 (ou 24) et npm ;
- MySQL 8 ou MariaDB ;
- Extension PHP `gd` (utilisée par DomPDF pour les exports PDF). Avec XAMPP, décommentez `extension=gd` dans `C:\xampp\php\php.ini`.

---

## 3. Installation locale

Les commandes ci-dessous sont pour PowerShell ; elles fonctionnent aussi dans un terminal Unix en remplaçant `copy` par `cp`.

### 3.1 Base de données

Créez une base pour l’application, une base jetable pour les tests et un utilisateur dédié (n’utilisez pas `root` pour l’application). Choisissez votre propre mot de passe à la place de `MotDePasseLocal1` :

```sql
CREATE DATABASE examnote CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE examnote_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'examnote'@'localhost' IDENTIFIED BY 'MotDePasseLocal1';
CREATE USER 'examnote'@'127.0.0.1' IDENTIFIED BY 'MotDePasseLocal1';
GRANT ALL PRIVILEGES ON examnote.* TO 'examnote'@'localhost', 'examnote'@'127.0.0.1';
GRANT ALL PRIVILEGES ON examnote_test.* TO 'examnote'@'localhost', 'examnote'@'127.0.0.1';
```

Exécutez-les avec un compte administrateur MySQL, par exemple `mysql -u root -p`.

### 3.2 Backend

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
```

Dans `backend/.env`, renseignez `DB_PASSWORD` (et `DB_PORT` si votre serveur n’écoute pas sur 3306), puis :

```powershell
php artisan migrate --seed
php artisan storage:link   # sert les photos de profil (une seule fois par machine)
php artisan serve
```

L’API est disponible sur `http://127.0.0.1:8000/api`.

> `migrate --seed` remplit une base vide. Pour tout réinitialiser, `php artisan migrate:fresh --seed` **efface toutes les données** : ne l’utilisez jamais sur une base contenant des données à conserver.
>
> Pour une soutenance, `php artisan db:seed --class=DemoSoutenanceSeeder` rend ensuite chaque rôle présentable seul, dans n'importe quel ordre : la session Gestion des Entreprises est complétée pour le jury, et les cloches du jury et des étudiants reçoivent des notifications réalistes. Il est volontairement absent de `migrate --seed`, car les tests partent de la base de démonstration standard.

### 3.3 Frontend

Dans un second terminal :

```powershell
cd frontend
npm install
copy .env.example .env
npm run dev
```

L’interface est disponible sur `http://localhost:5173`. La variable `VITE_API_URL` de `frontend/.env` doit pointer vers l’API (par défaut `http://localhost:8000/api`).

### 3.4 Si les ports par défaut sont occupés

Si un autre projet utilise déjà le port 8000 ou 5173, lancez les serveurs sur d’autres ports et indiquez au frontend où trouver l’API :

```powershell
# backend
php artisan serve --port=8001
# frontend/.env : VITE_API_URL=http://localhost:8001/api  (redémarrez Vite après modification)
npm run dev -- --port 5188
```

### 3.5 Comptes de démonstration

Le seeder crée 49 comptes (1 administrateur, 5 enseignants, 3 jurys, 40 étudiants), 3 filières, 12 modules, 2 semestres, l’année 2026-2027, 25 examens, des notes, 3 sessions de délibération et 28 délibérations. Une session est publiée afin de pouvoir consulter immédiatement un relevé étudiant.

La page de connexion demande seulement un e-mail et un mot de passe : le rôle est déterminé automatiquement après la connexion.

| Rôle | E-mail | Mot de passe |
| --- | --- | --- |
| Administrateur | `admin@example.com` | `Demo@1234` |
| Enseignant | `enseignant@example.com` | `Demo@1234` |
| Jury | `jury@example.com` | `Demo@1234` |
| Étudiant | `etudiant@example.com` | `Demo@1234` |

En développement (`npm run dev`), la page de connexion affiche aussi des boutons **Comptes de démonstration** : un clic remplit l’e-mail et le mot de passe du rôle choisi. Un build de production ne les affiche pas, sauf si `VITE_COMPTES_DEMO=true` est défini (démonstration en ligne uniquement).

> Ces comptes sont réservés au développement local et ne doivent jamais exister en production. Il n’existe pas d’inscription publique : l’administrateur crée les comptes et doit leur attribuer un mot de passe (8 caractères minimum, lettres et chiffres). Un utilisateur qui a oublié son mot de passe utilise le lien **Mot de passe oublié ?** de la page de connexion et reçoit un lien par e-mail ; l’administration peut aussi le réinitialiser depuis la fiche du compte.

> **E-mails en local** : avec `MAIL_MAILER=log` (valeur par défaut de `.env.example`), aucun e-mail ne part ; ils sont écrits dans `backend/storage/logs/courriels.log`, où vous trouverez le lien de réinitialisation. `FRONTEND_URL` doit pointer vers votre frontend (par exemple `http://localhost:5188` si vous avez changé de port).
>
> **Envoi réel avec Gmail** : dans `backend/.env`, mettez `MAIL_MAILER=smtp`, votre adresse Gmail dans `MAIL_USERNAME` **et** `MAIL_FROM_ADDRESS` (Gmail remplace toute autre adresse d’expéditeur), et dans `MAIL_PASSWORD` un *mot de passe d’application* de 16 caractères (compte Google → Sécurité → Validation en deux étapes → Mots de passe des applications ; jamais le mot de passe habituel). `MAIL_HOST=smtp.gmail.com`, `MAIL_PORT=587` et `MAIL_ENCRYPTION=tls` sont déjà prêts. Puis :
>
> ```bash
> php artisan config:clear
> php artisan examnote:tester-courriel vous@exemple.com   # envoie un e-mail de test et explique un échec
> ```
>
> Limite Gmail : environ 500 e-mails par jour. Si l’envoi échoue, « Mot de passe oublié » affiche quand même sa réponse habituelle (pour ne pas révéler quelles adresses ont un compte) et l’erreur est consignée dans `backend/storage/logs/laravel.log`.
>
> **E-mails « Résultats publiés »** : avec `QUEUE_CONNECTION=database`, laissez tourner `php artisan queue:work` dans une fenêtre à part (la publication reste instantanée, les e-mails partent juste après). Pour une démonstration, `MAIL_REDIRECTION="${MAIL_FROM_ADDRESS}"` envoie tous les e-mails vers votre propre adresse au lieu de celles des comptes (ignoré en production) ; `RESULTATS_PAR_EMAIL=false` les désactive. Les seeders n’envoient jamais d’e-mail.
>
> **Rappels d’examen** : chaque soir à 18 h (`RAPPELS_EXAMENS_HEURE`), la tâche planifiée `examens:rappels` prévient les étudiants qui ont un examen le lendemain (cloche et e-mail). Elle demande `php artisan schedule:run` en cron (production) ou `php artisan schedule:work` (local) ; `php artisan examens:rappels --date=2027-01-18` la lance à la main. `RAPPELS_EXAMENS=false` la coupe, `RAPPELS_EXAMENS_EMAIL=false` garde seulement la cloche.

---

## 4. Rôles et droits

| Fonction | Administrateur | Enseignant | Jury | Étudiant |
| --- | :---: | :---: | :---: | :---: |
| CRUD des référentiels et utilisateurs | ✓ | — | — | — |
| Créer des examens / affecter des modules | ✓ | — | — | — |
| Saisir, valider et modifier ses notes | ✓ | ✓ (ses modules) | — | — |
| Préparer une session de délibération | ✓ | — | ✓ | — |
| Modifier une décision avec justification | ✓ | — | ✓ | — |
| Valider et publier les résultats | ✓ | — | ✓ | — |
| Consulter ses résultats publiés | — | — | — | ✓ |
| Exporter relevés et procès-verbaux | ✓ | — | ✓ | ✓ (son relevé) |

Le contrôle d’accès est appliqué **deux fois** : `ProtectedRoute` et la configuration de navigation dans le frontend, puis les middlewares `auth:sanctum`, `role:...`, `actif` et les policies dans le backend. Le frontend n’est jamais une source de sécurité : l’API refuse les requêtes non autorisées avec 401 ou 403.

---

## 5. Règles académiques

- Les notes sont comprises entre **0 et 20** ; une absence est enregistrée explicitement (`absence = true`, `valeur = null`) et compte 0/20 une fois validée.
- Une moyenne n’est calculée que si **toutes les notes exigées sont validées**. Sinon, le résultat est `incomplet` et la moyenne vaut `null` — jamais zéro.
- Compensation annuelle (CNPN Licence, RG 10) : un semestre sous 10 est **admis par compensation** si la moyenne des deux semestres appariés (S1/S2) est ≥ 10 et qu’aucun module n’est sous 5 ; l’étudiant consulte l’historique de ses semestres publiés et le résultat de l’année. Données d’exemple : `php artisan db:seed --class=DemoSoutenanceSeeder` (promotion 2025-2026, `etudiant2025@example.com`).
- Le rattrapage ne concerne que les étudiants qui y ont une note : on retient la **meilleure** des deux notes (configurable), une absence au rattrapage conserve la note normale, et il n’y a jamais de double comptage.
- Décisions proposées : `admis` ≥ 10, `rattrapage` ≥ 8, `ajourne` < 8, avec règle de module obligatoire à 5. Un étudiant qui a déjà passé le rattrapage ne se voit jamais proposer un second rattrapage : il est `admis` ou `ajourne`.
- Mentions : ≥ 16 Très bien, ≥ 14 Bien, ≥ 12 Assez bien, ≥ 10 Passable — uniquement pour une décision « Admis ».
- Toute décision modifiée par le jury doit être justifiée, et elle n’est pas écrasée par un recalcul ultérieur (par exemple après la validation d’une note). Les résultats incomplets ne peuvent pas être validés.
- Après publication, une session est **figée** : préparation, modification et publication sont refusées. Une décision validée ne peut être rouverte que par l’administrateur et uniquement avant publication.

Toutes ces valeurs sont centralisées dans `backend/config/academique.php`.

---

## 6. Commandes utiles

```powershell
# Backend : tests rapides (SQLite en mémoire, aucune base à préparer)
cd backend
php artisan test

# Backend : même suite sur MySQL (base examnote_test, vidée à chaque test)
php artisan test -c phpunit.mysql.xml

# Frontend : tests, lint, build
cd frontend
npm test
npm run lint
npm run build

# Tests de bout en bout dans un vrai navigateur (Playwright)
npx playwright install chromium   # une seule fois
npm run test:e2e                  # ou npm run test:e2e:ui pour les suivre à l'écran
```

Les tests de bout en bout démarrent eux-mêmes une API (port 8099) et un frontend (port 5199) dédiés, sur une base SQLite jetable (`backend/database/e2e.sqlite`) recréée avec les données de démonstration à chaque lancement : **votre base MySQL n’est jamais touchée**, et les serveurs de développement peuvent rester ouverts. Ils parcourent les quatre rôles : connexion et droits d’accès, CRUD de chaque page d’administration avec pagination, recherche et filtres, saisie et validation des notes, délibération, publication refusée tant que tout n’est pas validé, téléchargement du relevé, affichage mobile, et accessibilité (contrôle automatique WCAG 2.1 A/AA des pages publiques et des principales pages de chaque rôle, navigation au clavier, titres de page). En cas d’échec, `npx playwright show-report` affiche captures et traces.

Ces vérifications tournent aussi automatiquement sur GitHub (`.github/workflows/tests.yml`) à chaque push sur `master` et sur chaque pull request : tests backend sur SQLite et sur MySQL 8.0, `composer audit`, lint, tests et build du frontend, puis tests de bout en bout. En cas d’échec Playwright, le rapport (captures, traces) est téléchargeable depuis la page de l’exécution.

Le jeu de tests couvre l’authentification, le verrouillage des comptes, les rôles, les CRUD, la pagination, les tableaux de bord par rôle, les notes (bornes 0–20, absence, brouillon/validation, format de liste renvoyé à la saisie), les calculs de moyennes, le rattrapage, les délibérations, la publication figée, les accès étudiants et les exports.

---

## 7. Format de l’API

Toutes les réponses suivent le même contrat :

```json
{ "success": true, "message": "Connexion réussie.", "data": { } }
```

En cas d’erreur :

```json
{ "success": false, "message": "La valeur de adresse email est déjà utilisée.", "errors": { "email": ["La valeur de adresse email est déjà utilisée."] } }
```

Les listes paginées exposent `data.data`, `data.current_page`, `data.last_page`, `data.per_page` et `data.total`. L’authentification se fait avec l’en-tête `Authorization: Bearer <token>` obtenu via `POST /api/login`. La route de connexion est limitée à 5 tentatives par minute (`throttle:5,1`).

La liste complète des endpoints est dans [`docs/04-api.md`](docs/04-api.md).

---

## 8. Exports

- **Relevé de notes** : PDF ou Excel, généré depuis les notes validées et la décision publiée de l’étudiant sélectionné ;
- **Procès-verbal** : PDF ou Excel, généré depuis une session de délibération avec les décisions proposées et finales.

Ces documents sont produits à la volée par `ReleveExport`, `ProcesVerbalExport` et les vues Blade `pdf/releve` et `pdf/proces-verbal`. Aucun identifiant n’est figé dans l’interface : l’utilisateur choisit la session ou l’étudiant à exporter.

---

## 9. Documentation détaillée

- [Cahier des charges](docs/01-cahier-des-charges.md)
- [Architecture et diagrammes](docs/02-architecture.md)
- [Base de données](docs/03-base-de-donnees.md)
- [API REST](docs/04-api.md)
- [Guide utilisateur](docs/05-guide-utilisateur.md)
- [Règles académiques et calculs](docs/06-regles-academiques.md)
- [Mise en production pas à pas](docs/07-deploiement.md)
- [Test avec un lecteur d’écran (NVDA), 15 minutes](docs/08-test-lecteur-ecran.md)

---

## 10. Notes de déploiement

Le guide complet (serveur, Apache/Nginx, HTTPS, cron, sauvegardes, mises à jour) est dans [docs/07-deploiement.md](docs/07-deploiement.md). Sur le serveur, `php artisan examnote:verifier-production` contrôle la configuration et liste ce qui reste à corriger avant d’ouvrir aux utilisateurs.

- Générez une nouvelle `APP_KEY`, mettez `APP_ENV=production` et `APP_DEBUG=false`. Le nom imprimé en tête des PDF vient de `ETABLISSEMENT_NOM` (par défaut « École Supérieure de Technologie d’Agadir ») ; celui de l’interface est dans `frontend/src/lib/etablissement.js`.
- Configurez un vrai envoi d’e-mails (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION`, `MAIL_FROM_ADDRESS` sur un domaine de l’établissement) et `FRONTEND_URL` vers l’adresse publique du frontend en HTTPS : sans cela, « Mot de passe oublié » n’envoie rien.
- Lancez `php artisan migrate --force` (sans `--seed`), puis créez le premier administrateur avec `php artisan examnote:creer-admin` (le mot de passe est saisi de façon masquée). Les seeders de démonstration refusent de s’exécuter hors des environnements `local` et `testing`, même avec `--force` ; un serveur de démonstration peut les autoriser avec `DEMO_SEED_AUTORISE=true`, jamais en production.
- Utilisez un utilisateur MySQL dédié, limité à la base de l’application.
- Lancez `composer audit` avant chaque déploiement et gardez Laravel à jour : une version de Laravel n’est maintenue côté sécurité que pendant une durée limitée.
- Servez le frontend et l’API en HTTPS et mettez en place des sauvegardes de la base.
- **Sessions** : une connexion dure 8 heures (`SANCTUM_EXPIRATION`, en minutes). Tout changement de mot de passe (profil, administrateur, « mot de passe oublié ») et toute désactivation de compte ferment les autres sessions. Ajoutez la tâche cron `* * * * * php /chemin/vers/backend/artisan schedule:run` : elle purge chaque jour les jetons expirés et envoie chaque soir les rappels d'examen.
- **CORS** : seule l’adresse `FRONTEND_URL` (ou la liste `CORS_ALLOWED_ORIGINS`) peut appeler l’API depuis un navigateur.
- **En-têtes de sécurité** : l’API envoie les siens. Le build du frontend contient une Content-Security-Policy (scripts du site uniquement, requêtes vers `VITE_API_URL` uniquement) : définissez `VITE_API_URL` **avant** `npm run build`. Les en-têtes qu’une balise `<meta>` ne peut pas porter (`frame-ancestors`, `X-Content-Type-Options`…) sont posés sous Apache par `frontend/public/.htaccess`, copié dans le build ; pour Nginx, voir le guide.
- Les points de sécurité encore ouverts sont suivis dans [`ISSUES.md`](ISSUES.md).
