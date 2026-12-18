# Règles académiques et calculs — ExamNote

Toutes les règles sont implémentées **côté backend** et centralisées dans `backend/config/academique.php` pour éviter que le frontend ne recalcule des résultats contradictoires. Trois services se partagent les responsabilités :

| Service | Responsabilité |
| --- | --- |
| `CalculMoyenneService` | Moyennes pondérées, mentions, décisions proposées, arrondis |
| `DeliberationService` | Préparation, modification justifiée, validation, publication, snapshots |
| `ResultatService` | Agrégation des données étudiant, visibilité après publication, recalcul |

---

## 1. Notes

- Plage autorisée : **0 à 20**, avec deux décimales (`decimal(5,2)` en base).
- Une note est soit en `brouillon`, soit `valide`. Seules les notes **validées** entrent dans les calculs.
- Une absence est un enregistrement explicite : `absence = true` et `valeur = null`. Elle n’est **pas** confondue avec une note manquante.
- Une absence validée compte **0/20** (`academique.notes.absence_compte_zero = true`) ; une note manquante, elle, rend le résultat incomplet.
- Un enseignant peut valider une note ; la validation verrouille la note pour l’enseignant (l’administrateur peut la corriger avant publication, avec un motif tracé dans le journal ; après publication, seule une réclamation acceptée peut la changer).
- Un commentaire libre peut accompagner chaque note.

## 2. Moyennes

### 2.1 Par module

`moyenneModule()` calcule une **moyenne pondérée** par les coefficients des examens :

```
moyenne module = Σ(note × coefficient examen) / Σ(coefficient examen)
```

- Seuls les examens `termine`, `archive` ou dont la date est passée sont exigés. Un examen simplement `programme` ne rend pas le résultat incomplet.
- Si une note exigée manque ou n’est pas validée, la fonction renvoie `null` : le module est incomplet.
- Les examens sont regroupés par **type**. Pour chaque type, la politique de rattrapage détermine quelle session est prise en compte.

### 2.2 Par semestre

`moyenneSemestre()` pondère les moyennes de modules par le **coefficient du module** :

```
moyenne générale = Σ(moyenne module × coefficient module) / Σ(coefficient module)
```

Si un seul module est incomplet, la moyenne générale vaut `null` — **jamais zéro**. L’affichage remplace alors la valeur par `—` et la décision est `incomplet`.

### 2.3 Arrondi

Les moyennes affichées et stockées dans les snapshots sont arrondies à 2 décimales (`precision_affichage`). Les décisions sont calculées sur la valeur brute non arrondie afin d’éviter qu’un arrondi ne franchisse un seuil.

## 3. Rattrapage et absence de double comptage

`academique.rattrapage.politique` (variable d’environnement `RATTRAPAGE_POLITIQUE`, défaut `meilleure_note`) :

- le rattrapage ne concerne que les étudiants qui ont une **note saisie** à l’examen de rattrapage ; les autres conservent leur note normale (ils ne deviennent pas « incomplets ») ;
- une note de rattrapage saisie mais **non validée** rend le module incomplet ;
- une **absence** au rattrapage conserve la note normale : l’enseignant peut donc marquer « absent » les étudiants non concernés sans les pénaliser ;
- `meilleure_note` : on retient la meilleure des deux notes ; `remplace` : la note de rattrapage remplace la note normale, même si elle est plus faible ;
- le rattrapage prend le coefficient de l’épreuve normale du même type et ne s’y ajoute jamais : aucun double comptage.

## 4. Seuils, mentions et décisions

| Règle | Seuil |
| --- | ---: |
| Admission | moyenne ≥ **10** |
| Rattrapage | moyenne ≥ **8** |
| Module obligatoire | moyenne module ≥ **5** |
| Très bien | moyenne ≥ **16** |
| Bien | moyenne ≥ **14** |
| Assez bien | moyenne ≥ **12** |
| Passable | moyenne ≥ **10** |
| Aucune mention | moyenne < 10, incomplète, ou décision autre qu’« Admis » |

`decisionProposee()` applique les règles dans cet ordre :

1. moyenne `null` → `incomplet` ;
2. un module complet dont la moyenne est inférieure à 5 interdit l’admission : la décision devient `rattrapage` si la moyenne générale est ≥ 8, sinon `ajourne` ;
3. sinon, seuils généraux 10 / 8 / 0 ;
4. si l’étudiant a déjà une note validée à une épreuve de rattrapage du semestre, `rattrapage` devient `ajourne` : il n’existe pas de seconde session de rattrapage.

Exemple : moyenne générale 11,20 avec un module à 4,80 → **Rattrapage**, pas Admis, et donc **aucune mention**.

La mention suit la décision **finale** : si le jury admet un étudiant proposé en rattrapage, la mention correspondant à sa moyenne s’affiche (écran, espace étudiant, procès-verbal).

### 4.1 Compensation entre semestres appariés (CNPN Licence 2014, RG 10)

Les semestres d’une même année sont appariés : S1/S2, S3/S4, S5/S6. Un semestre proposé en `rattrapage` ou `ajourne` devient **`admis` par compensation** lorsque :

1. l’étudiant est inscrit dans le semestre apparié, même filière, même année universitaire ;
2. les deux semestres ont une moyenne (aucun résultat incomplet) ;
3. **(moyenne S1 + moyenne S2) / 2 ≥ 10** ;
4. aucun module des deux semestres n’est sous la note éliminatoire (**5**).

Pour le semestre apparié, la moyenne retenue est celle de la délibération déjà calculée (sinon un calcul à la volée). Le snapshot de la délibération enregistre `compensation` (`semestre`, `moyenne_semestre`, `moyenne_annuelle`) ; le procès-verbal affiche « Admis (par compensation) ». Comme pour toute proposition, **le jury garde le dernier mot**. Pas de mention pour un semestre sous 10 admis par compensation.

Exemple (seeder `HistoriqueDemoSeeder`) : S1 = 11,67, S2 = 8,73, aucun module sous 5 → moyenne annuelle 10,20 → S2 **Admis par compensation**.

La règle se désactive avec `COMPENSATION_SEMESTRES=false` (`config/academique.php`).

## 5. Délibérations

1. **Préparation** : `preparerSession()` sélectionne les étudiants inscrits pour la filière, le semestre et l’année de la session, calcule leurs données, puis crée ou met à jour une délibération avec une proposition et un snapshot. La session passe de `brouillon` à `en_cours`.
2. **Décision finale** : le jury reprend la proposition par défaut. Toute modification doit être accompagnée d’une **justification obligatoire** ; elle est conservée dans la délibération et dans le snapshot. Une décision modifiée par le jury n’est pas écrasée par un recalcul ultérieur (par exemple quand une note est validée après coup), sauf si le résultat redevient incomplet.
3. **Validation** : une décision incomplète ou sans décision finale est refusée. La validation enregistre `validated_at`, `validated_by` et complète le snapshot avec `decision_finale`, `justification`, `valide_par` et `valide_le`. Les résultats incomplets sont ignorés par la validation en lot.
4. **Publication** : refusée s’il reste une décision non validée. Elle figée chaque snapshot (`publie_le`, `decision_publiee`), pose `statut = publie`, `published_at` et `publie_par`.

## 6. Historique figé

- Une session publiée ne peut plus être préparée, recalculée, modifiée ou publiée à nouveau : `assertSessionModifiable()` et `assertModifiable()` renvoient une erreur de validation en français.
- Seul l’administrateur peut rouvrir une décision **validée mais non publiée** (`POST /deliberations/{id}/rouvrir`). La session repasse alors « en cours ». Une décision publiée ne peut jamais être rouverte.
- Le champ JSON `resultat_snapshot` conserve les moyennes, modules, mentions et décisions au moment du calcul puis de la validation/publication : les documents exportés et l’historique ne dépendent pas d’un recalcul ultérieur.
- Après modification d’une note validée, `ResultatService::recalculerApresNote()` relance la préparation des sessions **non publiées** concernées ; les sessions publiées restent intactes.

## 7. Visibilité étudiant

`resultatPourEtudiant()` cherche la dernière session **publiée** correspondant à l’inscription de l’étudiant. Sans session publiée, la réponse indique `disponible: false` et un message, sans exposer de moyenne ni de décision. Aucun résultat d’un autre étudiant n’est accessible via cette route.

**Historique** : la réponse liste aussi (`historique`) toutes les sessions publiées où l’étudiant a une délibération. Le paramètre `session_id` (résultats et relevé) affiche l’une d’elles ; une session qui n’est pas dans cette liste renvoie `disponible: false`. Quand les deux semestres d’une année sont publiés, `annuel` donne la moyenne annuelle et le mode de validation : `normale`, `compensation`, `jury` ou non validée.

## 8. Vérification automatisée

`backend/tests/Unit/CalculMoyenneServiceTest.php` vérifie notamment :

- les mentions aux seuils 16 / 14 / 12 / 10 ;
- les décisions aux seuils 10 / 8 / 5 ;
- le remplacement d’une note normale par une note de rattrapage validée ;
- un résultat incomplet lorsqu’une note manque ;
- une absence validée comptée 0 sans être confondue avec une note manquante.

`backend/tests/Feature/DeliberationTest.php` couvre la préparation, la justification, la validation en lot, la publication et le gel d’une session publiée.
