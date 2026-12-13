# How ExamNote calculates results

Every average, decision and mention is **calculated by the server**, never typed by hand. This sheet explains each calculation, in the order the app does them, with real examples from the demo data.

> **The chain:** grades → **module average** → **semester average** → **proposed decision** → **mention** → jury's **final decision** → publication.

The main rules follow the national Licence framework (CNPN 2014): module validated at 10, semester validated at 10 with no module under 5, the better grade kept after a rattrapage, and the mentions. The other thresholds (8 for rattrapage) are settings of the app. They are all in one file, `backend/config/academique.php`: changing a value there changes every calculation at once.

---

## 1. Grades

| Rule | What the app does |
| --- | --- |
| Scale | Each grade is between **0 and 20**. Anything else is refused. |
| Draft vs validated | The teacher saves a **brouillon**, then clicks **Valider**. **Only validated grades are counted.** |
| Missing grade | **Never counted as 0.** The result becomes **"Résultat incomplet"** until the grade is entered and validated. |
| Absence | The teacher marks the student **absent**: it counts as **0/20**, because it was recorded on purpose. |
| Future exams | An exam that is still **programmé** (not yet taken) is ignored, so it doesn't make results incomplete. |

<span class="why">This is why the teacher can't validate an exam while a grade is missing: a forgotten grade must never quietly turn into a zero.</span>

---

## 2. Module average

Each exam has a **coefficient** (its weight). The module average is the **weighted average** of its exams:

```
module average = Σ (grade × exam coefficient) / Σ (exam coefficients)
```

**Example: Ayoub Benali, M102 Bases de données relationnelles**

| Exam | Grade | Coefficient | Grade × coef. |
| --- | --- | --- | --- |
| Devoir (15/10/2026) | 15 | 1 | 15 |
| Examen (20/11/2026) | 14 | 2 | 28 |
| **Total** | | **3** | **43** |

Module average = 43 / 3 = **14,33**

A module is **validated** when its average is **≥ 10**.

### Rattrapage (second session) inside a module

| Situation | Grade kept |
| --- | --- |
| The student took the rattrapage | The **better** of the two grades (normal or rattrapage) |
| The student was absent at the rattrapage | The **normal** grade stays |
| The student didn't take the rattrapage | The **normal** grade stays (other students' rattrapage doesn't affect them) |

The rattrapage **replaces** the normal exam of the same type, with the **same coefficient**. It is never added on top, so nothing is counted twice.

**Example: Ayoub Benali, M101 Programmation Web**

| Exam | Grade | Coefficient |
| --- | --- | --- |
| Devoir | 14 | 1 |
| Examen, normal session | 16 | 2 |
| Examen, rattrapage | 16 | (replaces the normal one) |

Examen kept = max(16, 16) = 16, coefficient 2 → (14 × 1 + 16 × 2) / 3 = 46 / 3 = **15,33**

**Made-up example:** devoir 10 (coef. 1), examen 6 (coef. 2) → (10 + 12) / 3 = **7,33**.

- Rattrapage 13 → kept max(13, 6) = 13 → (10 + 26) / 3 = **12,00**.
- Rattrapage 5 → kept max(5, 6) = 6 → still **7,33**. A rattrapage can never lower a grade.
- Absent at the rattrapage → still **7,33**.

---

## 3. Semester average (moyenne générale)

Each **module** also has a coefficient. The semester average is the weighted average of the module averages:

```
semester average = Σ (module average × module coefficient) / Σ (module coefficients)
```

If **one** module is incomplete, the whole semester is **"Résultat incomplet"**.

**Example: Ayoub Benali, Développement Digital, Semestre 1**

| Module | Average | Module coef. | Average × coef. |
| --- | --- | --- | --- |
| M101 Programmation Web | 15,33 | 3 | 46 |
| M102 Bases de données relationnelles | 14,33 | 3 | 43 |
| **Total** | | **6** | **89** |

Semester average = 89 / 6 = **14,83**

**Example: Amine Benali, Gestion des Entreprises, Semestre 1**

| Module | Average | Module coef. | Average × coef. |
| --- | --- | --- | --- |
| G101 Comptabilité générale | (8×1 + 8×2) / 3 = 8,00 | 3 | 24 |
| G102 Management des organisations | (9×1 + 9×2) / 3 = 9,00 | 2 | 18 |
| **Total** | | **5** | **42** |

Semester average = 42 / 5 = **8,40**

---

## 4. Proposed decision (décision proposée)

The server proposes a decision from the semester average. The jury can change it (see section 6).

| Semester average | No module under 5 | At least one module under 5 |
| --- | --- | --- |
| **≥ 10** | **Admis** | **Rattrapage** |
| **8 to 9,99** | **Rattrapage** | **Rattrapage** |
| **< 8** | **Ajourné** | **Ajourné** |
| A grade is missing | **Résultat incomplet** | **Résultat incomplet** |

Two extra rules:

- **Module under 5 (note éliminatoire):** even with an average ≥ 10, a student can't be admitted automatically if one module is below 5.
  *Made-up example:* module A = 14 (coef. 3), module B = 4,50 (coef. 2) → average (42 + 9) / 5 = 10,20, but B < 5 → **Rattrapage**.
- **No third chance:** if the student **already took a rattrapage** this semester and would get "Rattrapage" again, the proposal becomes **Ajourné**.

**With the examples:** Ayoub 14,83 → **Admis**. Amine 8,40 → **Rattrapage** (between 8 and 10).

### Compensation between S1 and S2 (compensation)

The two semesters of a year go together (S1/S2, S3/S4, S5/S6). A semester proposed as Rattrapage or Ajourné becomes **Admis (par compensation)** when:

- the average of the two semesters is **≥ 10**, and
- **no module** in either semester is under 5.

Annual average = (S1 average + S2 average) / 2.

**Example from the demo (Yasmine Alaoui, 2025-2026):** S1 = 11,67, S2 = 8,73 → (11,67 + 8,73) / 2 = **10,20** ≥ 10 and no module under 5 → S2 **Admis par compensation**, year validated.
**Counter-example (Kenza Bennani):** S2 = 6,40 with a module at 4 → no compensation, S2 **Ajourné**, year not validated.

<span class="why">This is rule RG 10 of the Licence national standards (CNPN 2014). The jury can still change the decision.</span>

---

## 5. Mention

| Semester average | Mention |
| --- | --- |
| ≥ 16 | **Très bien** |
| ≥ 14 | **Bien** |
| ≥ 12 | **Assez bien** |
| ≥ 10 | **Passable** |
| < 10 | Aucune mention |

A mention is only given to an **admitted** student: no "Bien" next to "Rattrapage".

**With the examples:** Ayoub 14,83 → **Bien**. Amine → **Aucune mention**.

---

## 6. The jury's role

| Step | What happens |
| --- | --- |
| **Préparer / recalculer** | The server recalculates every student of the session from the validated grades. |
| **Modifier la décision** | The jury can choose another final decision. If it differs from the proposal, a **justification is required**. It appears in the procès-verbal. |
| Recalculating again | A decision changed by the jury **is kept**, unless the result becomes incomplete. |
| **Valider tout** | Every decision becomes final. An incomplete result **cannot** be validated. |
| **Publier** | Refused while any decision isn't validated. Once published, the results are **frozen**: a snapshot (averages, modules, decision) is saved and never recalculated. |

<span class="why">Example from the demo: Amine Benali's proposal is Rattrapage (8,40). The jury can change it to Admis with a justification such as "Assiduité et progression constatées par le jury."</span>

---

## 7. Rounding

- Averages are **shown with 2 decimals** (14,83).
- Decisions and mentions use the **exact** value, not the rounded one. So 9,996 is shown as 10,00, but it stays below 10 for the decision.

---

## 8. Dashboard statistics

| Indicator | Where | Calculation |
| --- | --- | --- |
| **Taux de réussite** | Admin dashboard | Admitted students / all students in **published** sessions × 100, 1 decimal |
| **Réussite par filière** | Admin dashboard | Same calculation, for each filière with a published session |
| **Progression de la saisie** | Admin dashboard, **Suivi des notes** | For each exam: validated grades / students enrolled in the module × 100 |
| **Progression** | Teacher dashboard | Validated grades / (validated + draft grades) × 100 |
| **Moyenne par module** | Teacher dashboard | Average of the students' module averages (complete ones only), 2 decimals |
| **Décisions du jury** | Dashboards | Number of students per final decision (Admis, Rattrapage, Ajourné) |

---

## Where it is in the code

| What | File |
| --- | --- |
| Module and semester averages, decision, mention, rattrapage, compensation rule | `backend/app/Services/CalculMoyenneService.php` |
| Thresholds, mentions, rattrapage policy | `backend/config/academique.php` |
| Preparation, jury changes, validation, publication | `backend/app/Services/DeliberationService.php` |
| One student's full result, compensation, history, annual result | `backend/app/Services/ResultatService.php` |
| Dashboard statistics | `backend/app/Http/Controllers/Api/DashboardController.php` |
