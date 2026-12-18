# Démonstration en direct — guide pas à pas

Durée visée : **5 minutes**. Ce déroulé a été répété automatiquement de bout en bout sur une base fraîchement initialisée : chaque étape ci-dessous fonctionne telle quelle.

Les phrases en *italique* sont à dire pendant la manipulation.

---

## Avant la soutenance (15 minutes avant)

1. **Base propre** : si vous avez répété la démo depuis le dernier seed, réinitialisez la base (la démo modifie les données) :
   ```
   cd backend
   php artisan migrate:fresh --seed
   php artisan db:seed --class=DemoSoutenanceSeeder
   ```
   La seconde commande remplit les cloches (jury et étudiants) avec des notifications réalistes, pour qu'elles ne soient jamais vides.
2. **Lancer les deux serveurs**, chacun dans son terminal :
   ```
   cd backend   →  php artisan serve --port=8001
   cd frontend  →  npx vite --host 127.0.0.1 --port 5188 --strictPort
   ```
3. Ouvrir **http://localhost:5188/connexion** dans le navigateur, zoom à 100 %.
4. Tester une connexion rapide avec chaque compte, puis se déconnecter.

### Comptes (mot de passe commun : `Demo@1234`)

| Rôle | E-mail | Nom affiché |
| --- | --- | --- |
| Administrateur | `admin@example.com` | Système Admin |
| Enseignant | `enseignant@example.com` | Karim Benali |
| Jury | `jury@example.com` | Fatima Zahraoui |
| Étudiant (Développement Digital) | `etudiant@example.com` | Ayoub Benali |
| Étudiant (Infrastructure Digitale) | `etudiant22@example.com` | Salma Berrabah |
| Étudiant (Infrastructure Digitale) | `etudiant21@example.com` | Ilias Amrani |
| Étudiante 2025-2026, S2 admis par compensation | `etudiant2025@example.com` | Yasmine Alaoui |

---

## Étape 1 — Connexion (20 s)

- Sur `/connexion`, saisir `admin@example.com` / `Demo@1234`.
- *« Il n'y a qu'un seul formulaire de connexion : c'est le compte qui détermine le rôle, et chaque rôle arrive sur son propre espace. »*

## Étape 2 — Administrateur : programmer un examen (1 min)

1. Montrer le **tableau de bord** : *« Indicateurs, répartition par filière, décisions du jury, progression de la saisie. »*
2. Menu **Examens** → bouton **Nouvel examen**.
3. Remplir :
   - **Affectation** : `M101 — Programmation Web (Karim Benali)`
   - **Date** : une date future, par exemple `15/02/2027`
   - **Salle** : `B12`
   - **Type** : Examen · **Session** : Normale · **Coefficient** : `1`
   - **Statut** : `Programmé` ⚠️ *obligatoire : sans lui, l'enregistrement est refusé*
4. **Enregistrer** → message « Enregistrement créé. »
5. *« Tous les étudiants inscrits dans ce module viennent d'être prévenus. Nous le verrons tout à l'heure côté étudiant. »*
6. (Si on a le temps) Menu **Suivi des notes** → crayon de **Réseaux et systèmes** → **Corriger** sur un étudiant → montrer le motif obligatoire → **Annuler** (ne rien enregistrer). *« Une note validée est verrouillée pour l'enseignant ; seul l'administrateur peut la corriger, avec un motif tracé, et seulement avant la publication. Après, seule une réclamation peut la changer. »*
7. Se déconnecter (menu en haut à droite → **Se déconnecter**).

## Étape 3 — Enseignant : saisir et valider des notes (1 min 30)

1. Se connecter avec `enseignant@example.com`.
2. Menu **Saisie des notes** → dans **Examen**, choisir
   **`Administration Linux · 20/11/2026 · Examen`** ⚠️ *c'est bien celui-là : c'est l'examen où il manque des notes, et il conditionne la publication de l'étape 4.*
3. Montrer : la plupart des notes sont déjà validées et **verrouillées** (grisées). Il reste deux lignes modifiables :
   - **Ilias Amrani** : vide
   - **Yassine Haddad** : `9` (brouillon)
4. Cliquer **Valider** sans rien remplir → refus : *« Impossible de valider tant qu'une note manque : une note manquante n'est jamais comptée comme zéro. »*
5. Saisir une note pour **Ilias Amrani** (par exemple `14`), éventuellement un commentaire.
6. Cliquer **Valider** → « Notes validées avec succès. » Les lignes se verrouillent.
7. *« La validation a recalculé les moyennes et prévenu les membres du jury de cette session. »*
8. Se déconnecter.

## Étape 4 — Jury : délibérer et publier (1 min 30)

1. Se connecter avec `jury@example.com`.
2. Ouvrir la **cloche** : en haut, la notification « Notes validées — Karim Benali a validé les notes de Administration Linux… » (les deux plus anciennes viennent d'autres enseignants).
3. Menu **Préparation** → **Session à préparer** : `Infrastructure Digitale · Semestre 1 · 2026-2027` → **Préparer / recalculer**.
   *« Les moyennes et les décisions proposées sont calculées par le serveur, selon les règles de la Licence. »*
4. Menu **Validation des décisions** → **Session** : `Infrastructure Digitale…`.
5. Sur la ligne **Ayman Benali** (8,50 — Rattrapage) → **Modifier la décision** :
   - **Décision finale** : `Admis`
   - **Justification** : `Assiduité et progression constatées par le jury.`
   - *« La justification est obligatoire : chaque modification du jury est tracée. »*
   - **Enregistrer** → « Décision mise à jour. »
6. **Valider tout** → **Tout valider**.
7. Menu **Publication** → sur la carte **Infrastructure Digitale**, **Publier** → confirmer **Publier**.
   *« Les résultats sont maintenant figés, et chaque étudiant de la session est notifié. »*
8. Se déconnecter.

## Étape 5 — Étudiant : notification, résultats, relevé (1 min)

1. Se connecter avec **`etudiant22@example.com`** (Salma Berrabah, Infrastructure Digitale).
2. Attendre une seconde que le compteur apparaisse sur la **cloche**, puis l'ouvrir : « Résultats publiés — Les résultats de Infrastructure Digitale · Semestre 1 sont disponibles. » → cliquer dessus.
3. **Mes résultats** : moyenne générale, mention, décision du jury, détail par module.
4. Menu **Relevé de notes** → **PDF** : le relevé se télécharge. L'ouvrir rapidement.
5. *(Optionnel)* Se connecter avec `etudiant@example.com` (Ayoub Benali) et ouvrir la cloche : notification « Nouvel examen — Programmation Web… salle B12 », créée à l'étape 2.

---

## Points d'attention

- **La cloche se remplit une seconde après le chargement de la page.** Si elle affiche « Aucune notification », fermer et rouvrir.
- **Ordre des étapes** : l'étape 4 dépend de l'étape 3. Si l'enseignant ne complète pas l'examen *Administration Linux · 20/11/2026*, la publication est refusée (« … ne sont pas encore validées »), ce qui est le comportement voulu.
- **Colonne « État » dans Mes résultats** : « Validé » signifie que les **notes** du module sont validées par l'enseignant, pas que le module est acquis. Si on vous pose la question, c'est la réponse.
- **Une session publiée ne réapparaît plus** dans *Préparation* : c'est voulu, elle est figée.
- **Pour recommencer une répétition**, relancer `php artisan migrate:fresh --seed` **puis** `php artisan db:seed --class=DemoSoutenanceSeeder`.

## En cas de problème

- **Page blanche ou erreur réseau** : vérifier que le terminal de l'API (port 8001) tourne toujours ; le relancer si besoin.
- **Connexion refusée après plusieurs essais** : la limite est de 5 tentatives par minute ; attendre une minute.
- **Si quelque chose bloque en direct** : ne pas insister, passer aux captures d'écran des diapositives 15 à 18 et expliquer le fonctionnement.
