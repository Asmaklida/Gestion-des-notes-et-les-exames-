# Test d'ExamNote avec un lecteur d'écran (NVDA)

Les tests automatiques vérifient contrastes, libellés et navigation au clavier,
mais pas **ce qu'entend** une personne aveugle. Ce test se fait à la main,
environ 15 minutes, sur Windows avec NVDA (gratuit) et Chrome ou Firefox.

Pour chaque étape, cochez **OK** si NVDA dit à peu près ce qui est attendu,
sinon notez ce qu'il a dit réellement. Le mot exact importe peu : l'important
est de savoir **où l'on est, ce que fait chaque élément et ce qui vient de se
passer**.

## 0. Préparation (5 minutes, une seule fois)

1. Installez NVDA depuis **https://www.nvaccess.org/download/** (« Installer
   NVDA sur cet ordinateur »).
2. Voix française : menu NVDA (`Insert` + `N`) → **Préférences** →
   **Paramètres** → **Voix** → synthétiseur **Windows OneCore**, voix
   française. S'il n'y en a pas : Paramètres Windows → Heure et langue → Voix
   → Ajouter des voix → Français.
3. Démarrez l'application en local (`http://localhost:5188`) et ouvrez-la dans
   le navigateur, NVDA lancé.

### Les touches utiles

| Touche | Effet |
|---|---|
| `Ctrl` | Fait taire NVDA |
| `Tab` / `Maj+Tab` | Élément interactif suivant / précédent |
| `H` | Titre suivant (`1` pour un titre de niveau 1) |
| `D` | Région suivante (navigation, contenu principal…) |
| `F` | Champ de formulaire suivant |
| `B` | Bouton suivant |
| `T` | Tableau suivant, puis `Ctrl+Alt+flèches` pour aller de cellule en cellule |
| `Insert` + `F7` | Liste des liens, titres, champs, boutons de la page |
| `Insert` + `Espace` | Bascule mode navigation / mode formulaire (NVDA le fait d'habitude seul) |
| `Insert` + `T` | Lit le titre de l'onglet |
| `Insert` + `Q` | Quitte NVDA |

Astuce : si NVDA parle trop, `Ctrl` le coupe sans rien casser.

## 1. Connexion (2 minutes)

| # | Action | NVDA doit dire (environ) | OK / noté |
|---|---|---|---|
| 1.1 | Ouvrir `/connexion`, puis `Insert` + `T` | « Connexion — ExamNote » | |
| 1.2 | `Tab` jusqu'au premier champ | « Adresse e-mail, modifier, obligatoire » | |
| 1.3 | `Tab` | « Mot de passe, modifier protégé, obligatoire » | |
| 1.4 | `Tab` | « Afficher le mot de passe, bouton » | |
| 1.5 | Laisser les champs vides, aller sur **Se connecter**, `Entrée` | Le focus revient sur « Adresse e-mail », annoncé « invalide » avec « Le champ adresse email est obligatoire. » | |
| 1.6 | Saisir `admin@example.com` et un **mauvais** mot de passe, valider | « Les identifiants fournis sont incorrects. » est lu, focus sur « Adresse e-mail » | |
| 1.7 | Saisir le bon mot de passe `Demo@1234`, valider | « Tableau de bord, titre niveau 1 » (le focus est sur le titre), et « Bienvenue Système ! » | |

## 2. Se repérer dans l'espace administrateur (2 minutes)

| # | Action | NVDA doit dire (environ) | OK / noté |
|---|---|---|---|
| 2.1 | `Insert` + `T` | « Tableau de bord — ExamNote » | |
| 2.2 | `D` plusieurs fois | « Navigation principale, navigation », puis « principal » (contenu) | |
| 2.3 | `1` | Le titre de la page (« Tableau de bord ») | |
| 2.4 | Dans la navigation, `Tab` jusqu'à **Étudiants**, `Entrée` | « Étudiants, titre niveau 1 » : le focus passe sur le titre de la nouvelle page | |

## 3. Une liste : les étudiants (3 minutes)

| # | Action | NVDA doit dire (environ) | OK / noté |
|---|---|---|---|
| 3.1 | `F` jusqu'au champ de recherche | « Matricule, nom, e-mail…, modifier » | |
| 3.2 | `F` | « Statut, liste déroulante, Statut » | |
| 3.3 | `T` puis `Ctrl+Alt+→` / `↓` | Les en-têtes de colonnes (« Matricule », « Étudiant »…) sont lus avec chaque cellule | |
| 3.4 | `B` sur une ligne | « Modifier *prénom nom*, bouton » : le bouton dit **sur quel étudiant** il agit | |
| 3.5 | Taper un nom dans la recherche (ex. `Zerhouni`) | « 2 enregistrement(s) » est annoncé ; le tableau ne contient que les correspondances | |
| 3.6 | Aller sur **Page suivante**, `Entrée` | « 40 résultat(s) — page 2 sur 3 » est annoncé | |

## 4. Une fenêtre : créer puis supprimer (3 minutes)

Toujours sur **Étudiants** (ou **Filières**, plus court) :

| # | Action | NVDA doit dire (environ) | OK / noté |
|---|---|---|---|
| 4.1 | `Tab` jusqu'à **Nouvel étudiant**, `Entrée` | « Nouvel étudiant, dialogue », puis « Nom, modifier, obligatoire » : le focus est **dans** la fenêtre | |
| 4.2 | `Tab` une vingtaine de fois | On ne sort jamais de la fenêtre : après « Enregistrer » on revient à « Fermer » | |
| 4.3 | `Échap` | La fenêtre se ferme, NVDA annonce de nouveau « Nouvel étudiant, bouton » | |
| 4.4 | Rouvrir, remplir Nom, Prénom, E-mail, Matricule, Mot de passe (`Essai2026`), **Enregistrer** | « Enregistrement créé. » est lu automatiquement | |
| 4.5 | Sur la ligne créée, **Supprimer …** | « Confirmer la suppression, dialogue », focus sur « Annuler, bouton » | |
| 4.6 | `Tab` jusqu'à **Supprimer**, `Entrée` | « Enregistrement supprimé. » est lu | |

## 5. Saisie des notes, côté enseignant (2 minutes)

Déconnexion (menu en haut à droite), puis connexion avec `enseignant@example.com` / `Demo@1234`.

| # | Action | NVDA doit dire (environ) | OK / noté |
|---|---|---|---|
| 5.1 | **Saisie des notes**, choisir un examen | Les listes déroulantes ont un nom (« Examen »…) | |
| 5.2 | `F` dans le tableau des notes | « Note de *nom de l'étudiant*, modifier » pour chaque champ | |
| 5.3 | `Tab` | « Absence de *nom de l'étudiant*, case à cocher », puis « Commentaire pour *nom de l'étudiant*, modifier » | |
| 5.4 | Saisir `25` et enregistrer | « *Nom de l'étudiant* : Une note doit être comprise entre 0 et 20. » est lu, et le focus revient sur ce champ, annoncé « invalide » avec le même message | |

## 6. Mot de passe oublié (1 minute)

Déconnecté, sur `/connexion` :

| # | Action | NVDA doit dire (environ) | OK / noté |
|---|---|---|---|
| 6.1 | **Mot de passe oublié ?**, `Entrée` | Le titre de la page et « Adresse e-mail, modifier » | |
| 6.2 | Saisir une adresse, valider | Le focus passe sur le message « Si un compte actif correspond… », lu aussitôt | |

## Après le test

Pour chaque ligne non cochée, notez dans [ISSUES.md](../ISSUES.md) : la page,
l'action, ce que NVDA a dit, ce qui était attendu. Ce sont ces écarts qu'il
faudra corriger ; quand c'est fait, refaites seulement les étapes concernées.
