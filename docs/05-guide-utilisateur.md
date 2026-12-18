# Guide utilisateur — ExamNote

## 1. Connexion

1. Ouvrez `http://localhost:5173`.
2. Saisissez votre e-mail et votre mot de passe.
3. Vous êtes redirigé automatiquement vers le tableau de bord de votre rôle.
4. Le menu latéral s’adapte à vos droits. En cas de tentative d’accès à une page interdite, la page **403** s’affiche.

Le lien **Mon profil** permet de modifier vos coordonnées et votre mot de passe. **Déconnexion** supprime le token d’accès.

**Mot de passe oublié ?** Sur la page de connexion, cliquez sur ce lien et indiquez votre adresse e-mail. Vous recevez un e-mail avec un lien valable 60 minutes, utilisable une seule fois, qui permet de choisir un nouveau mot de passe (8 caractères minimum, lettres et chiffres). Le changement ferme toutes vos sessions ouvertes. Si rien n’arrive, vérifiez vos courriers indésirables ; l’administration peut aussi réinitialiser votre mot de passe depuis la fiche de votre compte.

## 2. Administrateur

### 2.1 Paramétrage académique

- **Étudiants, Enseignants, Jurys, Utilisateurs** : création, recherche, modification, activation/désactivation et suppression sûre. Un compte désactivé ne peut plus se connecter ; son profil est conservé.
- **Filières, Semestres, Années universitaires, Modules, Affectations** : référentiels utilisés par tous les autres écrans. Une filière possédant des modules ne peut pas être supprimée.
- **Examens** : planning, type (devoir, examen, rattrapage), session, coefficient, salle et statut. Une salle déjà occupée, une classe qui a déjà un examen ou un enseignant qui surveille déjà une épreuve sur le même créneau est refusé avec un message précis.

### 2.2 Suivi et résultats

- **Agenda des examens** : vue mensuelle de tous les examens (couleur par type) ; un clic ouvre le détail. Les conflits de salle, de classe ou d’enseignant sont signalés en rouge. **Ajouter à mon agenda (.ics)** exporte les examens vers Google Agenda ou Outlook. Dans le détail d'un examen à venir, **Envoyer le rappel maintenant** prévient tout de suite ses étudiants (cloche et e-mail) ; sinon le rappel part automatiquement la veille à 18 h.
- **Suivi des notes** : progression de la validation par examen et nombre de notes manquantes. Le crayon d’un examen permet de **corriger une note validée** (verrouillée pour l’enseignant) : nouvelle note ou absence, et motif obligatoire, conservé dans le journal. Les résultats non publiés sont recalculés. Si le semestre est déjà publié, la correction est refusée : la note ne change plus que par une réclamation de l’étudiant.
- **Sessions de délibération** : création d’une session, préparation, validation en lot et publication. Le bouton œil affiche les décisions détaillées ; avant publication, l’administrateur peut y **rouvrir** une décision validée (flèche circulaire) pour que le jury la corrige, et la session repasse « en cours ».
- **Résultats** : filtres par étudiant, filière, session et décision ; téléchargement du relevé individuel.
- **Analyse des résultats** : pour une session préparée, moyenne de la promotion, médiane, écart type, taux de réussite, répartition des moyennes par tranche, décisions et mentions, statistiques par module (moyenne, écart type, taux de validation, notes sous 5 ; « À surveiller » si moins d’un étudiant sur deux valide), meilleures moyennes et comparaison des sessions. Les chiffres viennent des résultats enregistrés par le jury.
- **Rapports** n’est pas dans le menu admin, mais les exports sont disponibles depuis les pages Résultats et Sessions.
- **Réclamations** : toutes les contestations de notes, avec leur statut ; l’administration peut aussi les traiter (même écran que l’enseignant).
- **Journal d’activité** (menu *Contrôle*) : qui a saisi, corrigé ou validé des notes, modifié ou validé une décision, préparé ou publié une session, activé ou désactivé un compte, et quand. Pour une note corrigée, le détail montre l’ancienne et la nouvelle valeur ; pour une décision modifiée, la décision proposée, la moyenne et la justification. Recherche par étudiant, module ou personne, filtres par catégorie, action et dates. Les entrées ne peuvent être ni modifiées ni supprimées.

## 3. Enseignant

1. **Mes modules** affiche les modules qui vous sont affectés pour l’année active.
2. **Mes examens** liste les examens associés ; le bouton crayon ouvre directement la saisie. **Agenda des examens** les montre sur un calendrier mensuel.
3. **Saisie des notes** :
   - sélectionnez un examen ;
   - saisissez une note entre 0 et 20, ou cochez **Absence** ;
   - ajoutez éventuellement un commentaire ;
   - cliquez sur **Brouillon** pour enregistrer sans figer, puis sur **Valider** une fois toutes les lignes renseignées.
   - Les notes validées apparaissent en vert et ne sont plus modifiables par l’enseignant.
   - **Import Excel** : **Modèle Excel** télécharge la liste des étudiants de l’examen (matricule, nom, prénom, note, absent, commentaire). Remplissez-la, puis **Importer un fichier** (`.xlsx`, `.xls` ou `.csv`, 2 Mo au plus). Les notes reconnues remplissent la grille, marquées « importée » ; un encadré liste les lignes à corriger (matricule inconnu, note hors de 0–20, doublon…) et les lignes ignorées (note déjà validée). **Rien n’est enregistré** avant **Brouillon** ou **Valider**. Formats acceptés : `12,5` ou `12.5` ; `ABS` dans la colonne Note ou `oui` dans la colonne Absent pour une absence.
4. **Historique des notes** permet de retrouver les notes saisies et leur état.
5. **Statistiques** affiche la moyenne par module et la progression de la saisie, calculées à partir de la base.
6. **Réclamations** : les contestations des étudiants sur les notes de vos examens. **Traiter** ouvre la réclamation : **Accepter et corriger** (nouvelle note obligatoire) ou **Rejeter**, avec une réponse à l’étudiant dans les deux cas. Une note corrigée rectifie le résultat publié de l’étudiant : moyenne et mention recalculées ; la décision suit le calcul, sauf si le jury l’avait modifiée. L’étudiant et le jury sont prévenus, et tout est tracé dans le journal d’activité.

## 4. Jury

1. **Sessions** : consultez les sessions auxquelles vous êtes rattaché ou créez-en une nouvelle avec ses membres.
2. **Préparation** : choisissez une session puis cliquez sur **Préparer / recalculer**. Les propositions sont recalculées à partir des seules notes validées ; les résultats incomplets sont signalés.
3. **Consultation des résultats** : filtrez par décision ou par session. **Analyse des résultats** donne les statistiques de vos sessions (voir l’administration) ; **Agenda des examens** montre les examens de leurs filières.
4. **Validation des décisions** :
   - modifiez une décision finale avec le bouton crayon ; une **justification est obligatoire** dès que la décision diffère de la proposition ;
   - validez les décisions une par une ou avec **Valider tout** ; les résultats incomplets sont ignorés.
5. **Publication** : publiez une session dont toutes les décisions sont validées. Après publication, la session est figée. Chaque étudiant de la session est prévenu dans la cloche et par e-mail (lien vers ses résultats, sans note).
6. **Rapports** : sélectionnez une session ou un étudiant, puis téléchargez le PDF ou l’Excel correspondant.

## 5. Étudiant

1. **Mes examens** : emploi du temps des examens de votre filière et de votre semestre. **Agenda des examens** les affiche sur un calendrier (heure de début et de fin, salle) ; **Ajouter à mon agenda (.ics)** les importe dans votre téléphone. La veille de chaque examen, un rappel arrive dans la cloche et par e-mail (module, heure, salle).
2. **Mes notes** : notes validées après publication des résultats. Une absence est affichée comme telle, pas comme un zéro.
3. **Mes résultats** : moyenne générale pondérée dans une jauge colorée (rouge sous 5, orange sous 10, vert à partir de 10), mention, modules validés et décision du jury, puis la frise **Mon parcours** (chaque semestre publié et le bilan de l’année ; un clic ouvre le semestre) et les graphiques de performance.
4. **Relevé de notes** : aperçu du document officiel et téléchargement PDF ou Excel.
5. **Mes réclamations** : si une note publiée vous semble erronée, cliquez sur **Contester** dans **Mes notes** et expliquez le motif (15 jours après la publication, une seule réclamation par note). L’enseignant du module accepte en corrigeant la note, ou rejette en expliquant pourquoi ; vous êtes prévenu dans la cloche. Une note corrigée met à jour votre résultat, et le relevé indique la rectification.

Si le jury n’a pas encore publié les résultats, un message **Résultats non disponibles** s’affiche à la place des chiffres. À la publication, vous recevez un e-mail « Vos résultats sont publiés » ; pour des raisons de confidentialité, il ne contient aucune note.

## 6. Bon à savoir

- Les graphiques et statistiques ne contiennent aucune donnée de démonstration câblée : ils proviennent de l’API.
- Les documents exportés portent les données présentes en base au moment du téléchargement.
- Une erreur réseau ou de permission s’affiche dans une notification en français ; en cas de session expirée, vous êtes renvoyé vers la connexion.
