# Démonstration par rôle

Ce guide présente **chaque espace séparément** : ce qu'il faut ouvrir, dans quel ordre, et quoi dire.
Il complète [10-demonstration.md](10-demonstration.md), qui décrit le **scénario enchaîné** (examen → notes → délibération → publication).

- Mot de passe commun : `Demo@1234`
- Les phrases en *italique* sont à dire pendant la manipulation.
- Durée indicative : 1 à 2 minutes par rôle.
- **Les rôles sont indépendants** : ils peuvent être présentés dans n'importe quel ordre, chacun s'appuie sur ses propres données.

| Rôle | E-mail | Nom affiché |
| --- | --- | --- |
| Administrateur | `admin@example.com` | Système Admin |
| Enseignant | `enseignant@example.com` | Karim Benali |
| Jury | `jury@example.com` | Fatima Zahraoui |
| Étudiant (Développement Digital) | `etudiant@example.com` | Ayoub Benali |

> **Avant de commencer** : base fraîche (`php artisan migrate:fresh --seed` puis `php artisan db:seed --class=DemoSoutenanceSeeder`, qui prépare les données de chaque rôle et remplit les cloches), API sur le port 8001, Vite sur le port 5188, puis ouvrir http://localhost:5188/connexion.

---

## 0. Connexion et sécurité (30 s)

1. Ouvrir `/connexion`.
   *« Un seul formulaire pour tout le monde : c'est le compte qui détermine le rôle, et chacun arrive dans son propre espace. »*
2. Taper un mauvais mot de passe une fois → message d'erreur.
   *« Les mots de passe sont hachés avec bcrypt, et la connexion est limitée à 5 tentatives par minute. »*
3. Cliquer sur un bouton **Comptes de démonstration** (sous le formulaire) : l'e-mail et le mot de passe se remplissent, puis **Se connecter**.
   *« Ces boutons n'existent qu'en mode démonstration ; un build de production ne les affiche pas. »*

**Bonus sécurité** (à faire avec n'importe quel compte non administrateur) : taper `/admin/dashboard` dans la barre d'adresse → page **403**.
*« Le menu masque ce qui n'est pas autorisé, mais la vraie protection est côté serveur : chaque route de l'API vérifie le rôle. »*

---

## 1. Administrateur — `admin@example.com`

L'administrateur **prépare tout le référentiel** : qui étudie quoi, qui enseigne quoi, et quand ont lieu les examens.

| Ordre | Menu | Ce qu'il faut montrer | À dire |
| --- | --- | --- | --- |
| 1 | **Tableau de bord** | Les indicateurs et graphiques | *« Une vue d'ensemble : effectifs, répartition par filière, décisions du jury, progression de la saisie des notes. »* |
| 2 | **Étudiants** | La recherche, le filtre de statut, la pagination ; ouvrir **Modifier** sur une ligne sans enregistrer | *« Toutes les listes ont la même logique : recherche, filtres, pagination, création, modification, suppression avec confirmation. »* |
| 3 | **Filières** → **Modules** | Un module appartient à une filière et à un semestre, avec un coefficient | *« Le coefficient sert au calcul de la moyenne pondérée. »* |
| 4 | **Affectations** | **Nouvelle affectation** : laisser un champ vide et cliquer **Enregistrer** → le champ est signalé ; puis **Annuler** | *« Une affectation relie un enseignant à un module pour une année universitaire. Les formulaires sont validés côté client et côté serveur. »* |
| 5 | **Examens** | **Nouvel examen** : affectation `M101 — Programmation Web`, date future, salle `B12`, type Examen, session Normale, coefficient `1`, statut **Programmé** → **Enregistrer** | *« Les étudiants concernés reçoivent immédiatement une notification. »* |
| 5 bis | **Agenda des examens** | Flèche **>** jusqu'à **janvier 2027** → cliquer **08:30 M101** : horaire, salle, enseignant, puis **Envoyer le rappel maintenant** | *« Chaque rôle a son agenda : l'administration voit tout, l'enseignant ses examens, l'étudiant les siens, exportables vers Google Agenda. Programmer un examen dans une salle déjà occupée, pour une classe déjà convoquée ou avec un enseignant déjà pris, est refusé avec la raison. La veille de chaque examen, les étudiants reçoivent un rappel automatique, cloche et e-mail ; le bouton l'envoie tout de suite. »* |
| 6 | **Suivi des notes** | La progression de la validation par examen. Crayon de **Programmation Web** → message « résultats publiés » → fermer ; crayon de **Réseaux et systèmes** → **Corriger** sur un étudiant → montrer le motif obligatoire → **Annuler** (ne rien enregistrer) | *« L'administration voit quels examens sont encore en cours de saisie. Une note validée est verrouillée pour l'enseignant : seul l'administrateur peut la corriger, avec un motif tracé dans le journal, et seulement avant la publication ; après, seule une réclamation peut la changer. De même, avant publication, il peut rouvrir une décision validée pour que le jury la corrige. »* |
| 7 | **Sessions de délibération** → **Résultats** | Les sessions et leur statut (brouillon, en cours, publiée), puis les décisions | *« L'administrateur supervise, mais ce sont le jury et l'enseignant qui décident et valident. »* |
| 7 bis | **Analyse des résultats** | Session Développement Digital S1 : les 4 indicateurs, la répartition des moyennes, le tableau par module, la comparaison des sessions | *« Moyenne, médiane, écart type, taux de réussite ; par module, le taux de validation et les notes éliminatoires. Un module validé par moins d'un étudiant sur deux est marqué « À surveiller ». Les chiffres viennent des résultats délibérés, pas d'un recalcul. »* |
| 8 | **Journal d'activité** | Les dernières entrées ; filtre **Catégorie** → Délibérations ; si le jury a déjà modifié une décision, **Voir le détail** | *« Chaque saisie, correction ou décision est tracée : qui, quoi, quand, avec l'ancienne et la nouvelle valeur. Personne ne peut effacer ou modifier le journal. »* |

---

## 2. Enseignant — `enseignant@example.com`

L'enseignant **ne voit que ses propres modules** et saisit les notes de ses examens.

| Ordre | Menu | Ce qu'il faut montrer | À dire |
| --- | --- | --- | --- |
| 1 | **Tableau de bord** | Ses indicateurs | *« L'enseignant ne voit que ce qui le concerne. »* |
| 2 | **Mes modules** → **Mes examens** | Ses modules de l'année et leurs examens | *« Ce sont les affectations créées par l'administrateur. »* |
| 3 | **Saisie des notes** | Choisir **`Administration Linux · 20/11/2026 · Examen`**. Les notes validées sont grisées ; Ilias Amrani est vide, Yassine Haddad a `9` en brouillon | *« Deux étapes : on enregistre un brouillon, puis on valide l'examen complet. Une note validée est verrouillée. »* |
| 4 | (même page) | Cliquer **Valider** sans remplir → refus | *« Impossible de valider s'il manque une note : une absence n'est jamais comptée comme zéro. »* |
| 5 | (même page) | Saisir `14` pour Ilias → **Valider** → les lignes se verrouillent | *« La validation recalcule les moyennes et prévient le jury de la session. »* |
| 5 bis | (même page) | Choisir **`Programmation Web · 18/01/2027 · Examen`** → **Modèle Excel**, puis **Importer un fichier** → `notes-demo.xlsx` → **Brouillon** | *« L'enseignant peut aussi remplir le modèle Excel et l'importer. Les notes arrivent dans la grille pour vérification ; les lignes fautives sont signalées avec leur numéro. Rien n'est enregistré avant le brouillon. »* |
| 6 | **Historique des notes** | Toutes ses notes saisies ou validées | *« Tout est tracé. »* |
| 7 | **Statistiques** | Les indicateurs de ses modules | *« Calculés uniquement à partir des notes validées. »* |
| 8 | **Réclamations** | Ayoub Benali conteste son devoir de Programmation Web (14) → **Traiter** → **Accepter et corriger**, note `16`, réponse → **Envoyer la réponse** | *« Après publication, l'étudiant a 15 jours pour contester une note. Si l'enseignant l'accepte, la note est corrigée et le résultat publié est rectifié (14,83 → 15,17) : c'est la seule exception au gel, et elle est tracée, notifiée et imprimée sur le relevé. »* |

> Préparer `notes-demo.xlsx` avant la démonstration : sur l'examen Programmation Web du 18/01/2027, **Modèle Excel**, saisir quelques notes (`15,5`, `ABS`, `12`) et une note fausse (`25`), enregistrer sur le bureau.
>
> L'étape 5 modifie les données (session Infrastructure Digitale) : elle n'a aucun effet sur la démonstration du jury, qui porte sur Gestion des Entreprises.

---

## 3. Jury — `jury@example.com`

Le jury **délibère** : il part des décisions proposées par le système, peut les modifier avec justification, puis publie. Il travaille sur la session **Gestion des Entreprises**, dont toutes les notes sont déjà validées.

| Ordre | Menu | Ce qu'il faut montrer | À dire |
| --- | --- | --- | --- |
| 1 | **Cloche** (en haut) | Les notifications « Notes validées » (la plus récente en haut, si l'enseignant vient de valider) | *« Le jury est prévenu dès que les notes d'une de ses sessions sont validées. »* |
| 2 | **Sessions** | Les sessions de délibération et leur statut | *« Une session regroupe une filière, un semestre et une année : c'est l'unité de délibération. »* |
| 3 | **Préparation** | Session `Gestion des Entreprises · Semestre 1 · 2026-2027` → **Préparer / recalculer** | *« Le serveur calcule les moyennes et propose une décision selon les règles de la Licence : module validé à 10, semestre validé à 10 sans module sous 5. »* |
| 4 | **Consultation des résultats** | Décisions proposées et finales, mentions | *« Mentions : Passable, Assez bien, Bien, Très bien. »* |
| 5 | **Validation des décisions** | Session `Gestion des Entreprises…` → ligne **Amine Benali** (8,40 — Rattrapage) → **Modifier la décision** → `Admis` + justification → **Enregistrer** ; puis **Valider tout** | *« Le jury garde le dernier mot, mais toute modification exige une justification, qui figure dans le procès-verbal. »* |
| 6 | **Publication** | Carte Gestion des Entreprises → **Publier** → confirmer | *« Une fois publiés, les résultats sont figés et chaque étudiant est notifié : cloche et e-mail. »* |
| 7 | **Rapports** | Procès-verbal : choisir une session → **PDF**, l'ouvrir | *« Le procès-verbal officiel, généré à la demande, avec décision proposée et décision finale. »* |
| 8 | *(Optionnel)* **Analyse des résultats** | Choisir la session Gestion des Entreprises qui vient d'être publiée | *« Le jury voit la répartition des moyennes et les modules difficiles de ses sessions. »* |

> La publication est refusée tant que toutes les notes de la session ne sont pas validées. Ici elles le sont déjà : le jury ne dépend pas de l'enseignant.

---

## 4. Étudiant — `etudiant@example.com` (Ayoub Benali)

L'étudiant **consulte** uniquement : il ne voit que ses propres notes, et seulement une fois publiées. Sa session (Développement Digital) est déjà publiée.

| Ordre | Menu | Ce qu'il faut montrer | À dire |
| --- | --- | --- | --- |
| 1 | **Cloche** | « Résultats publiés » et « Nouvel examen » → cliquer sur « Résultats publiés » | *« L'étudiant est prévenu sans avoir à vérifier. »* |
| 2 | **Tableau de bord** | Jauge de la moyenne, mention, décision, frise **Mon parcours** | *« Les couleurs se lisent d'un coup d'œil : rouge sous 5, orange sous 10, vert à partir de 10. »* |
| 3 | **Mes examens** | Les examens programmés de sa filière | |
| 3 bis | **Agenda des examens** | Flèche **>** jusqu'à janvier 2027 → ses deux examens du 18 ; **Ajouter à mon agenda (.ics)** | *« L'étudiant voit ses examens sur un calendrier et peut les importer dans son téléphone. »* |
| 4 | **Mes notes** | Ses notes par module | *« Uniquement les notes validées et publiées : jamais un brouillon. »* |
| 5 | **Mes résultats** | Jauge, mention, décision, frise **Mon parcours**, détail par module coloré | |
| 6 | **Relevé de notes** | **PDF** → l'ouvrir | *« Le relevé officiel, généré à partir des résultats publiés. »* |
| 6 bis | **Mes réclamations** | Le suivi de sa contestation ; depuis **Mes notes**, le bouton **Contester** | *« L'étudiant explique le motif ; l'enseignant du module répond. Si la partie Enseignant a été faite avant : « Acceptée » et, dans Mes résultats, « Résultat rectifié ». »* |
| 7 | **Mon profil** (menu en haut à droite) | Changer la photo de profil | *« Chaque utilisateur gère son profil et son mot de passe. »* |

**Si l'administrateur est passé avant** : la cloche contient aussi « Nouvel examen — Programmation Web… salle B12 », l'examen qu'il vient de créer.

**Bonus — historique et compensation : `etudiant2025@example.com` (Yasmine Alaoui, promotion 2025-2026)**

| Ordre | Menu | Ce qu'il faut montrer | À dire |
| --- | --- | --- | --- |
| 1 | **Mes résultats** | Semestre 2 : 8,73 mais **Admis**, encadré « Semestre validé par compensation » | *« S1 = 11,67 et S2 = 8,73 : la moyenne annuelle fait 10,20 et aucun module n'est sous 5, donc le S2 est compensé (CNPN Licence, RG 10). »* |
| 2 | Carte **Résultat de l'année** | « Année validée par compensation » | *« Dès que les deux semestres sont publiés, l'année est calculée. »* |
| 3 | Frise **Mon parcours** | Cliquer sur **Semestre 1** (ou la liste en haut à droite) | *« L'étudiant retrouve tous ses semestres publiés. »* |
| 4 | **Relevé de notes** | Choisir un semestre → **PDF** | |

Contre-exemple : `etudiant2025c@example.com` (Kenza Bennani) a un module à 4 en S2 → pas de compensation, **Ajourné**.

---

## Montrer les notifications en direct (optionnel, très parlant)

1. **Fenêtre 1** : Chrome normal, connecté en administrateur.
2. **Fenêtre 2** : Chrome en navigation privée (Ctrl+Maj+N) ou Edge, connecté en `etudiant@example.com`.
   Deux onglets d'une même fenêtre partagent la même session : il faut bien deux fenêtres séparées.
3. Fenêtre 1 : créer l'examen M101 (voir Administrateur, ligne 5).
4. Fenêtre 2 : **cliquer sur n'importe quel menu** (la cloche se met à jour à chaque changement de page, sinon une fois par minute) → badge rouge → « Nouvel examen ».

---

## Si on vous pose la question

- **« Comment fonctionne l'authentification ? »** Laravel Sanctum : à la connexion, le serveur vérifie le mot de passe haché et renvoie un jeton, envoyé ensuite dans l'en-tête `Authorization` de chaque requête. Un middleware de rôle contrôle côté serveur ce que chaque profil peut faire.
- **« Les comptes sont-ils codés en dur ? »** Non : ce sont des comptes de démonstration créés par un seeder, avec mots de passe hachés. Les seeders de démonstration sont bloqués en production.
- **« Que signifie "Validé" dans Mes résultats ? »** Que les notes du module ont été validées par l'enseignant, pas que le module est acquis.
- **« Pourquoi une session publiée disparaît de la Préparation ? »** Parce qu'elle est figée : on ne recalcule plus des résultats déjà publiés.

## Après une répétition

La démo modifie les données (examen créé, note saisie, décision modifiée, session publiée). Pour revenir à l'état initial :

```
cd backend
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoSoutenanceSeeder
```
