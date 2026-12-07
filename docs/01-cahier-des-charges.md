# Cahier des charges — ExamNote

## 1. Contexte

ExamNote remplace la gestion manuelle des examens (feuilles de notes, calculs de moyennes, délibérations et relevés) par un outil centralisé. Il s’adresse à quatre profils : administration, enseignants, jury et étudiants.

## 2. Objectifs fonctionnels

### 2.1 Administration

- Créer, modifier, désactiver et supprimer (suppression sûre) les comptes et les profils ;
- gérer les filières, semestres, années universitaires, modules et affectations ;
- planifier les examens et suivre l’avancement de la saisie des notes ;
- consulter tous les résultats et générer les documents officiels.

### 2.2 Enseignant

- Consulter ses modules et ses examens ;
- saisir les notes en brouillon puis valider l’examen complet ;
- marquer explicitement une absence, ajouter un commentaire ;
- consulter l’historique de ses notes et ses statistiques.

### 2.3 Jury

- Créer une session de délibération et préparer les propositions à partir des notes validées ;
- consulter les résultats avec filtres ;
- modifier une décision finale avec justification obligatoire en cas d’écart ;
- valider individuellement ou en lot, publier, puis exporter le procès-verbal.

### 2.4 Étudiant

- Consulter ses examens, ses notes publiées, sa moyenne pondérée, sa mention et la décision du jury ;
- télécharger son relevé de notes au format PDF ou Excel.

## 3. Exigences techniques

| Domaine | Exigence |
| --- | --- |
| API | REST, JSON normalisé, Laravel 12, Sanctum, Form Requests, Resources |
| Frontend | React/Vite/JSX, Tailwind, React Router, Axios, Lucide, Recharts, Context API |
| Données | MySQL/MariaDB, migrations, contraintes d’unicité, seeders français |
| Sécurité | JWT-like Bearer tokens Sanctum, rôles backend et frontend, comptes désactivables, pas d’inscription publique |
| Calculs | Centralisés côté backend dans trois services dédiés |
| Exports | PDF et Excel réels, générés à partir de la base |
| Tests | PHPUnit et Vitest |
| Langue | Interface, messages d’erreur et documentation en français |

## 4. Règles métier

1. Une note doit être comprise entre 0 et 20.
2. Une absence validée est distincte d’une note manquante : elle compte 0/20, alors qu’une note manquante rend le résultat incomplet.
3. Les moyennes sont pondérées par les coefficients des examens.
4. Une note de rattrapage validée remplace la note normale du même type : elle ne peut pas être comptée deux fois.
5. Seuils de décision : 10 (admis), 8 (rattrapage), 5 (module obligatoire).
6. Mentions : 16 (Très bien), 14 (Bien), 12 (Assez bien), 10 (Passable).
7. Une décision modifiée par le jury doit être justifiée.
8. Un résultat incomplet ne peut pas être validé.
9. Une session publiée est figée : aucune modification, recalcul ou republication n’est possible.

## 5. Critères d’acceptation

- [x] Les quatre rôles peuvent se connecter avec leurs comptes de démonstration et sont redirigés vers leur tableau de bord.
- [x] Une requête API sans token reçoit un JSON 401 ; un rôle non autorisé reçoit un 403.
- [x] Un compte désactivé ne peut plus se connecter.
- [x] Les CRUD administrateur fonctionnent avec validation et suppressions sûres.
- [x] La saisie des notes distingue brouillon, validation et absence.
- [x] Les statistiques et graphiques proviennent exclusivement de la base.
- [x] Les décisions du jury respectent les seuils et exigent une justification en cas d’écart.
- [x] Les résultats étudiants ne sont visibles qu’après publication.
- [x] Les exports PDF et Excel sont téléchargeables et générés à la volée.
- [x] Les tests backend et frontend passent ; le build de production réussit.
