# Demo — step by step

Password for every account: **`Demo@1234`** · App: **http://localhost:5188/connexion**

> **Each part is independent:** the four roles can be shown **in any order**, by either of you. Each role uses its own data, so nothing has to be done before it.

> **Before class:** the database is already ready. Keep the API window (port 8001), the **queue worker** window (`php artisan queue:work`, it sends the e-mails) and Vite (port 5188) open, then log in once with each account. Only if you rehearsed, reset it (see the end of this sheet).

To log in: under the form, click the role in **Comptes de démonstration** (it fills the e-mail and password), then **Se connecter**.

To log out between roles: top-right menu → **Se déconnecter**.

---

## Admin — `admin@example.com`

1. Show the **Tableau de bord** (stats and charts).
   <span class="why">A quick overview of the school: number of students, split by filière, jury decisions, and how far grade entry has gone.</span>
2. Click **Étudiants** → type a name in the search box → show the filters and pages.
   <span class="why">Every list in the app works the same way: search, filters, pagination, create, edit and delete with confirmation.</span>
3. Click **Affectations** → **Nouvelle affectation** → leave it empty → **Enregistrer** → errors appear → **Annuler**.
   <span class="why">An affectation links a teacher to a module for one year. Forms are checked both in the browser and on the server.</span>
4. Click **Examens** → **Nouvel examen** and fill in:
   - **Affectation:** `M101 — Programmation Web (Karim Benali)`
   - **Date:** `15/02/2027` · **Salle:** `B12`
   - **Type:** Examen · **Session:** Normale · **Coefficient:** `1`
   - **Statut:** **Programmé**

   <span class="why">The admin plans the exams. The coefficient is used later to compute the weighted average.</span>
5. Click **Enregistrer** → "Enregistrement créé."
   <span class="why">The exam is saved, and every student of this module automatically gets a "Nouvel examen" notification.</span>
   Then click **Journal d'activité** (bottom of the menu) → filter **Catégorie** → *Délibérations*.
   <span class="why">Every grade entry, correction, jury decision and publication is recorded: who, what, when. For a corrected grade it shows the old and new value; for a changed decision, the justification. Nobody can edit or delete it. If the Jury part was done before, Amine Benali's changed decision is at the top → **Voir le détail**.</span>
6. Click **Agenda des examens** → arrow **>** to **janvier 2027** → click **08:30 M101** → **Envoyer le rappel maintenant** → "Rappel envoyé à 14 étudiant(s)".
   <span class="why">Every role has a monthly exam calendar, exportable to Google Calendar or Outlook (.ics). Each filière has its own room, so nothing overlaps. Planning an exam in a room that is already taken, for a class that already has an exam at that time, or with a teacher who already supervises another exam then, is refused with the reason (for example `18/01/2027`, `10:00`, salle `A101` → "La salle A101 est déjà occupée de 08:30 à 11:30"). The evening before each exam, students automatically get a reminder in the bell and by e-mail; the button sends it right away (the e-mails arrive in our Gmail).</span>
7. Click **Analyse des résultats** (session *Développement Digital — Semestre 1*).
   <span class="why">Statistics of a deliberation session: average, median, standard deviation, pass rate, how averages are spread, decisions and mentions; per module, the pass rate and the grades under 5. A module passed by fewer than half the students is flagged "À surveiller". The last chart compares the sessions. The numbers come from the results the jury deliberated, not a recalculation.</span>
8. **Se déconnecter**.

## Student — `etudiant@example.com` (Ayoub Benali)

1. Wait 1 second, open the **bell** 🔔 → "Résultats publiés" and "Nouvel examen" → click "Résultats publiés".
   <span class="why">The student is told when results are out or an exam is planned, without having to check. If the admin part was done before, there is also a "Nouvel examen… salle B12": the exam just created.</span>
2. Click **Mes examens**, then **Agenda des examens** → arrow **>** to **janvier 2027**.
   <span class="why">The upcoming exams of his filière and semester. The calendar shows his two exams on the 18th with time and room; **Ajouter à mon agenda (.ics)** puts them in his phone.</span>
3. Click **Mes notes**.
   <span class="why">Only grades validated by the teacher and published by the jury, never a draft.</span>
4. Click **Mes résultats**: the average in a coloured gauge, the mention badge, the jury decision, then **Mon parcours** and the detail per module.
   <span class="why">The student only sees his own results, and only once the jury has published them. Colours everywhere: red under 5, orange under 10, green from 10.</span>
5. Click **Relevé de notes** → **PDF** → open it.
   <span class="why">The official transcript, generated from the published results.</span>
6. Click **Mes réclamations**.
   <span class="why">From **Mes notes**, the **Contester** button sends a complaint to the teacher of the module, with a reason. Here the student follows the answer. If the Teacher part was done before, it shows "Acceptée" (14 → 16) and **Mes résultats** shows "Résultat rectifié" (14,83 → 15,17).</span>
7. **Se déconnecter**.

### Bonus — history and compensation: `etudiant2025@example.com` (Yasmine Alaoui)

1. Log in → click **Mes résultats**.
   <span class="why">Her Semestre 2 average is 8,73, under 10, yet she is **Admis**: the blue box says "Semestre validé par compensation". Her S1 was 11,67, so the annual average is (11,67 + 8,73) / 2 = 10,20 ≥ 10 and no module is under 5.</span>
2. Look at the card **Résultat de l'année 2025-2026** → "Année validée par compensation".
   <span class="why">Once both semesters of a year are published, the app shows the year result.</span>
3. In **Mon parcours**, click **Semestre 1** (or use the list at the top right).
   <span class="why">The timeline shows each published semester, then the year result. A student can open any of their published semesters, not just the latest one.</span>
4. Click **Relevé de notes** → choose a semester → **PDF**.
   <span class="why">The transcript of the chosen semester, with the compensation and the annual average.</span>
5. **Se déconnecter**.

## Teacher — `enseignant@example.com` (Karim Benali)

1. Click **Mes modules**, then **Mes examens** (quick look).
   <span class="why">The teacher only sees his own modules: the affectations created by the admin.</span>
2. Click **Saisie des notes** → in **Examen**, pick **`Administration Linux · 20/11/2026 · Examen`**.
   <span class="why">Grade entry happens per exam. This exam still has a missing grade, on purpose.</span>
3. Show: validated grades are grey (locked). **Ilias Amrani** is empty.
   <span class="why">Two steps: save a draft, then validate the whole exam. Once validated, a grade can't be changed.</span>
4. Click **Valider** → it is refused.
   <span class="why">You can't validate while a grade is missing: a missing grade is never counted as 0.</span>
5. Type **`14`** for **Ilias Amrani** → click **Valider** → "Notes validées avec succès."
   <span class="why">The grades are locked, averages are recalculated, and the jury of this session gets a notification.</span>
6. In **Examen**, pick **`Programmation Web · 18/01/2027 · Examen`** → click **Modèle Excel**.
   <span class="why">The template lists the students of this exam, ready to fill: matricule, name, grade, absent (oui/non), comment.</span>
7. Click **Importer un fichier** → choose `notes-demo.xlsx` (prepared before the demo, see below).
   <span class="why">The grades go into the grid and the blue box lists the lines to fix, with their line number. Nothing is saved yet: the teacher checks first.</span>
8. Click **Brouillon** → "Brouillon enregistré avec succès."
   <span class="why">The imported grades follow the same rules as typed ones: draft first, then validation.</span>
9. Click **Réclamations** → Ayoub Benali contests his **Programmation Web** devoir (14) → **Traiter**.
   <span class="why">After publication, a student can contest a grade within 15 days. Only the teacher of the module (or the admin) answers.</span>
10. Keep **Accepter et corriger** → **Note corrigée** `16` → answer `Exercice 2 oublié au report : note corrigée.` → **Envoyer la réponse**.
   <span class="why">The grade is corrected and Ayoub's published result is recalculated: 14,83 → 15,17. It is the only exception to "published = frozen", and it is traced: the student and the jury are notified, the transcript shows the rectification, the activity log records it.</span>
11. **Se déconnecter**.

**Before the demo (once):** on that exam, click **Modèle Excel**, open the file, type a few grades (for example `15,5`, `ABS`, `12`), and one wrong grade such as `25`. Save it on the desktop as `notes-demo.xlsx`.

## Jury — `jury@example.com` (Fatima Zahraoui)

The jury works on the **Gestion des Entreprises** session: all its grades are already validated.

1. Open the **bell** 🔔 → "Notes validées".
   <span class="why">The jury is told as soon as a teacher validates grades. If the teacher part was done before, the newest one (Administration Linux) is at the top.</span>
2. Click **Préparation** → **Session à préparer:** `Gestion des Entreprises · Semestre 1 · 2026-2027` → **Préparer / recalculer** → "12 résultat(s) préparé(s)."
   <span class="why">The server computes each student's average and proposes a decision using the Licence rules: module passed at 10, semester passed at 10 with no module under 5.</span>
3. Click **Validation des décisions** → **Session:** `Gestion des Entreprises…`.
   <span class="why">Here the jury reviews the proposed decisions before making them final.</span>
4. On **Amine Benali** (8,40 — Rattrapage) → **Modifier la décision**:
   - **Décision finale:** **Admis**
   - **Justification:** `Assiduité et progression constatées par le jury.`
   - **Enregistrer**

   <span class="why">The jury has the final word, but every change needs a justification, which is printed in the official report.</span>
5. Click **Valider tout** → **Tout valider**.
   <span class="why">All decisions of the session become final.</span>
6. Click **Publication** → on **Gestion des Entreprises** → **Publier** → **Publier**.
   <span class="why">Results are frozen, become visible to students, and each student gets a notification. Publishing is refused if any grade is not validated.</span>
   Then show your **Gmail** (phone or tab): one "Vos résultats sont publiés" e-mail per student arrives within a few seconds.
   <span class="why">Besides the bell, each student gets an e-mail with a link to their results, and no grade in it, for privacy. For the demo every e-mail is redirected to our own inbox, so no real student is contacted.</span>
7. *(Optional)* **Rapports** → **Procès-verbal**: pick `Gestion des Entreprises` → **PDF**.
   <span class="why">The official deliberation report, generated on demand, with the proposed and final decisions. Same official look as the transcript: school header, coloured averages, decision badges, signature boxes.</span>
   *(Optional)* **Analyse des résultats** → pick `Gestion des Entreprises…`.
   <span class="why">The jury sees the spread of averages and the hard modules of its own sessions.</span>
8. **Se déconnecter**.

---

## Notifications — live test (optional)

The app sends 3 notifications by itself. To show one arriving live, use **two separate windows side by side**:

- **Window 1:** normal Chrome.
- **Window 2:** Chrome private window (**Ctrl+Shift+N**) or Edge.

<span class="why">Two tabs of the same window share one login, so the second login would log out the first. Two separate windows keep two people logged in at once.</span>

The bell refreshes **when you click any menu item** (otherwise once a minute). So after each action, click a menu item in the other window before opening the bell.

### A. New exam → student

1. Window 2: log in as `etudiant@example.com` → note the number on the **bell** 🔔.
2. Window 1: log in as `admin@example.com` → **Examens** → **Nouvel examen** → `M101 — Programmation Web`, salle `B12`, statut **Programmé** (as in the Admin part) → **Enregistrer**.
3. Window 2: click **Mes examens** → the bell number goes up → open it: "Nouvel examen — Programmation Web… salle B12".
   <span class="why">As soon as an exam is planned, every student of that module is told automatically.</span>

### B. Grades validated → jury

1. Window 2: log in as `jury@example.com` → note the number on the **bell** 🔔.
2. Window 1: log in as `enseignant@example.com` → **Saisie des notes** → `Administration Linux · 20/11/2026 · Examen` → **14** for **Ilias Amrani** → **Valider**.
3. Window 2: click any menu item → open the bell: "Notes validées — Karim Benali a validé les notes de Administration Linux…".
   <span class="why">The jury knows the grades are ready to deliberate, without anyone sending a message.</span>

### C. Results published → student

1. Window 2: log in as `etudiant37@example.com` (**Amine Benali**, Gestion des Entreprises) → bell has no "Résultats publiés", and **Mes résultats** is empty.
2. Window 1: log in as `jury@example.com` → do the Jury part up to **Publier** (Gestion des Entreprises).
3. Window 2: click **Mes résultats** → his results appear → open the bell: "Résultats publiés — Les résultats de Gestion des Entreprises · Semestre 1 sont disponibles."
   <span class="why">Results become visible at the exact moment the jury publishes, and the student is told. If the jury changed his decision to Admis, he sees Admis.</span>

> Each test uses the same actions as the parts above, so doing a test **also does** that part. After testing, reset the data (below).

---

## If something goes wrong

- **Bell is empty:** click any menu item, then open it again.
- **Login refused after several tries:** wait 1 minute (max 5 logins per minute).
- **Blank page / network error:** check the API window (port 8001) is still open.
- **No e-mail after publishing:** check the queue worker window is open (`php artisan queue:work` in `backend`); the e-mails are sent as soon as it runs.
- **Gestion des Entreprises is missing in Préparation / Publication:** it was already published in a rehearsal. Reset the data (below).
- **No complaint in Réclamations (teacher):** it was already handled in a rehearsal. Reset the data (below).
- **Stuck:** don't insist. Show the screenshots in the slides and explain.

## Reset after a rehearsal

The demo changes the data. To start again from a clean state, run **both** commands in `backend`:

```
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoSoutenanceSeeder
```

The second one prepares the data so that every role can be shown on its own, and fills the bells.
