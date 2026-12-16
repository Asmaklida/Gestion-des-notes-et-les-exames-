# Préparation de la soutenance — questions probables et réponses

Une page à relire avant la démonstration. Chaque réponse renvoie au code ou au document qui la justifie.

## Répartition du créneau (30 minutes)

| Partie | Durée |
| --- | --- |
| Présentation (11 diapositives) | environ 9 min |
| Démonstration en direct | 12 à 14 min |
| Questions | le temps restant |

## Déroulé conseillé de la démonstration

1. **Connexion** (`/connexion`) : un seul formulaire, le rôle est déduit du compte. Les boutons « Comptes de démonstration » remplissent l'e-mail et le mot de passe (`Demo@1234`) en un clic.
2. **Administrateur** (`admin@example.com`) : tableau de bord, puis *Examens* → créer un examen d'un module de **Développement Digital** (par exemple M101). Les étudiants de cette filière, dont `etudiant@example.com`, reçoivent une notification.
3. **Enseignant** (`enseignant@example.com`) : *Saisie des notes* → choisir un examen de **R102** (Infrastructure Digitale), brouillon, puis validation. Le jury de cette session (`jury@example.com`) reçoit une notification. Avec M101, aucun jury n'est prévenu : la session Développement Digital est déjà publiée, donc figée.
4. **Jury** (`jury@example.com`) : *Préparation* → *Validation des décisions* (modifier une décision exige une justification) → *Publication*.
5. **Étudiant** (`etudiant@example.com`) : la cloche (« Résultats publiés »), *Mes résultats*, puis *Relevé de notes* en PDF.

## Le projet

**Quel problème résout l'application ?**
La gestion complète d'un semestre : examens, saisie et validation des notes, calcul des moyennes, délibération du jury, publication et relevés. Quatre rôles, chacun avec son espace.

**Quelles technologies, et pourquoi ?**
- Backend : **Laravel 12** (PHP 8.2), API REST, authentification par jeton **Sanctum**, **MySQL 8**.
- Frontend : **React 18** avec **Vite**, **React Router**, **Tailwind CSS**, graphiques **Recharts**, appels HTTP avec **Axios**.
- Exports : PDF avec **DomPDF**, Excel avec **Laravel Excel**.

Le backend et le frontend sont séparés : l'API pourrait servir une application mobile sans changement.

**Comment le code est-il organisé ?**
Les contrôleurs restent minces. Les règles métier sont dans des services (`backend/app/Services`) :
- `CalculMoyenneService` : moyennes, mentions, décisions proposées ;
- `DeliberationService` : préparation, validation, publication ;
- `ResultatService` : résultats d'un étudiant, recalcul après une note ;
- `NotificationService` : la cloche.

Voir [02-architecture.md](02-architecture.md).

**Comment la base de données est-elle conçue ?**
Utilisateurs (avec un rôle), étudiants, enseignants, filières, semestres, années universitaires, modules, affectations (enseignant ↔ module ↔ année), examens, notes, inscriptions, sessions de délibération, délibérations et notifications. Voir [03-base-de-donnees.md](03-base-de-donnees.md).

## Les règles de calcul

Toutes les valeurs sont dans un seul fichier : `backend/config/academique.php`. Détails dans [06-regles-academiques.md](06-regles-academiques.md).

**Comment la moyenne est-elle calculée ?**
Moyenne d'un module = moyenne des épreuves pondérée par leurs coefficients. Moyenne du semestre = moyenne des modules pondérée par les coefficients des modules.

**Et s'il manque une note ?**
Le résultat est « incomplet » et la moyenne vaut *null*, jamais 0. Une absence, elle, est saisie explicitement et compte 0 une fois validée.

**Comment fonctionne le rattrapage ?**
Seuls les étudiants qui ont une note de rattrapage sont concernés. On garde la **meilleure** des deux notes, avec le coefficient de l'épreuve remplacée, sans double comptage. Une absence au rattrapage ne fait pas baisser la note normale. Après un rattrapage, l'application ne propose jamais un second rattrapage.

**Quelles décisions ?**
Admis si la moyenne est ≥ 10, rattrapage si elle est ≥ 8, ajourné en dessous. Un module sous 5 empêche l'admission automatique. Mentions (uniquement pour un admis) : Passable ≥ 10, Assez bien ≥ 12, Bien ≥ 14, Très bien ≥ 16.

**Le jury peut-il changer une décision ?**
Oui, mais avec une justification obligatoire, conservée dans l'historique. Un recalcul ultérieur ne l'écrase pas.

**Peut-on modifier des résultats publiés ?**
Non. Une session publiée est figée : les résultats et les documents ne changent plus. Avant publication, seul l'administrateur peut rouvrir une décision validée.

## Sécurité

**Comment les droits sont-ils contrôlés ?**
Côté serveur, jamais seulement dans l'interface :
- un middleware de rôle par groupe de routes (`backend/routes/api.php`) ;
- des *policies* pour les notes et les délibérations ;
- des filtres dans chaque requête. Par exemple, un enseignant ne voit que ses modules, et un étudiant que ses propres notes, une fois les résultats publiés.

**Et l'authentification ?**
- Jeton Sanctum valable 8 heures.
- Mot de passe d'au moins 8 caractères, avec lettres et chiffres.
- 5 tentatives de connexion par minute au maximum.
- « Mot de passe oublié » envoie un vrai e-mail, et la réponse est la même que l'adresse existe ou non, pour ne pas révéler les comptes.
- Des en-têtes de sécurité sont ajoutés à chaque réponse de l'API.

**L'envoi de photo de profil est-il sûr ?**
Oui, sur quatre points :
- Le serveur n'accepte que des images JPG, PNG ou WebP de 2 Mo au plus, et 10 envois par minute.
- L'image n'est jamais gardée telle quelle : elle est redessinée en JPEG 320 × 320. Cela supprime les métadonnées (position GPS d'un téléphone) et tout code caché dans le fichier.
- Le fichier reçoit un nom aléatoire de 40 caractères.
- L'ancienne photo est effacée quand on la remplace ou quand le compte est supprimé.

**Peut-on s'inscrire soi-même ?**
Non : l'administrateur crée les comptes, ce qui est le fonctionnement normal d'un établissement.

## Qualité

**Comment savez-vous que ça marche ?**
Par des tests automatiques, relancés sur GitHub à chaque modification :
- **99 tests backend**, sur SQLite et sur MySQL 8 ;
- **18 tests unitaires** frontend ;
- **50 tests de bout en bout** dans un vrai navigateur (Playwright), qui parcourent l'application comme un utilisateur.

**Et l'accessibilité ?**
- Contrôle automatique WCAG 2.1 A/AA sur toutes les pages principales.
- L'application est utilisable entièrement au clavier.
- Les erreurs et les changements de page sont annoncés aux lecteurs d'écran.

**Fonctionne-t-elle sur téléphone ?**
Oui, l'interface s'adapte, et des tests de bout en bout tournent en format mobile.

## Questions pièges

**Pourquoi ne pas calculer les moyennes dans React ?**
Pour qu'il n'existe qu'une seule source de vérité. Le serveur calcule, et l'interface affiche ce qu'il renvoie : impossible d'obtenir deux résultats différents.

**Que se passe-t-il si un enseignant modifie une note après la délibération ?**
- Si la session n'est pas encore publiée, ses résultats sont recalculés automatiquement, mais les décisions déjà validées ou modifiées par le jury sont conservées.
- Si la session est publiée, rien ne change.

**Pourquoi une notification dans l'application plutôt qu'un e-mail ?**
Les e-mails sont réservés au mot de passe oublié. La cloche suffit pour des utilisateurs qui se connectent régulièrement, sans dépendre d'un service d'envoi.

**Limites et améliorations possibles ?**
- Mise en ligne sur un serveur : le guide existe ([07-deploiement.md](07-deploiement.md)).
- Notifications par e-mail en option.
- Règles de calcul à valider avec le règlement officiel de l'établissement : elles sont toutes réglables dans `config/academique.php`.

**Quelles difficultés avez-vous rencontrées ?**
- Le rattrapage risquait d'être compté deux fois dans la moyenne : l'épreuve de rattrapage reprend le coefficient de l'épreuve normale, et la meilleure note est retenue.
- Une note manquante faussait la moyenne : le résultat devient « incomplet » au lieu de compter 0, et la décision attend la saisie.
- Les résultats restaient modifiables après publication : ils sont figés dans des instantanés au moment de la publication ; une note ne peut être rouverte qu'avant.
- Les tests de bout en bout étaient instables : ils ont leur propre base et leurs propres serveurs, avec des attentes explicites sur l'état de la page.

**Quelles perspectives ?**
Émargement par QR code à l'entrée de la salle, double authentification pour le personnel, application mobile pour les étudiants, messagerie interne, signature électronique du procès-verbal du jury.
