# Connexions locales ExamNote

Ouvrir la page de connexion du frontend (par défaut [http://localhost:5173/connexion](http://localhost:5173/connexion), ou le port choisi avec `npm run dev -- --port …`), puis utiliser l'un des comptes de démonstration suivants. Le rôle est déterminé automatiquement après la connexion.

| Rôle | Adresse e-mail | Mot de passe |
| --- | --- | --- |
| Administration | `admin@example.com` | `Demo@1234` |
| Enseignant | `enseignant@example.com` | `Demo@1234` |
| Jury | `jury@example.com` | `Demo@1234` |
| Étudiant | `etudiant@example.com` | `Demo@1234` |

Ces identifiants proviennent du seeder local `backend/database/seeders/ComptesDemoSeeder.php`. Ils sont destinés au développement uniquement et ne doivent jamais exister en production. Installation complète : voir le [README](README.md#3-installation-locale).
