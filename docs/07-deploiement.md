# Mise en production d'ExamNote

Ce guide part d'un serveur Linux vide et va jusqu'à une installation vérifiée.
Les adresses `notes.est-agadir.ma` (frontend) et `api.notes.est-agadir.ma` (API)
sont des exemples : remplacez-les partout par les vôtres.

## 1. Ce qu'il faut

| Élément | Version | Remarque |
|---|---|---|
| PHP | 8.2 ou plus, **en PHP-FPM** | extensions : mbstring, pdo_mysql, gd, zip, xml, fileinfo, openssl, curl |
| Composer | 2 | |
| MySQL / MariaDB | MySQL 8, MariaDB 10.6+ | |
| Serveur web | Apache 2.4 (mod_rewrite, mod_headers, mod_proxy_fcgi) ou Nginx | |

**PHP-FPM est nécessaire**, aussi avec Apache (`proxy_fcgi`, pas `mod_php`) :
l'e-mail « mot de passe oublié » part *après* la réponse, ce que seul FPM
permet. Sans FPM, l'utilisateur attend que le serveur d'e-mail accepte le
message (20 s ou plus avec Gmail), et la durée de réponse révélerait quelles
adresses ont un compte. Avec Apache : `a2enmod proxy_fcgi setenvif` puis
`a2enconf php8.2-fpm`.
| Node.js | 22.12 ou plus | seulement pour construire le frontend, pas forcément sur le serveur |
| Certificat HTTPS | pour les deux adresses | Let's Encrypt (certbot) convient |
| Compte e-mail d'envoi | | Gmail avec mot de passe d'application, ou serveur de l'établissement |

## 2. Base de données

Un utilisateur dédié, limité à la base de l'application (jamais `root`) :

```sql
CREATE DATABASE examnote CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'examnote'@'localhost' IDENTIFIED BY 'un-mot-de-passe-long-et-unique';
GRANT ALL PRIVILEGES ON examnote.* TO 'examnote'@'localhost';
```

## 3. API (backend)

```bash
cd /var/www/examnote/backend
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```

Dans `.env`, changez au minimum :

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.notes.est-agadir.ma
FRONTEND_URL=https://notes.est-agadir.ma
CORS_ALLOWED_ORIGINS=https://notes.est-agadir.ma
LOG_LEVEL=warning

DB_DATABASE=examnote
DB_USERNAME=examnote
DB_PASSWORD=un-mot-de-passe-long-et-unique

MAIL_MAILER=smtp
MAIL_USERNAME=adresse-d-envoi@gmail.com
MAIL_PASSWORD=mot-de-passe-d-application
MAIL_FROM_ADDRESS="adresse-d-envoi@gmail.com"
QUEUE_CONNECTION=database   # e-mails en arrière-plan, voir § 5
```

Laissez `DEMO_SEED_AUTORISE=false`. Puis :

```bash
php artisan migrate --force          # jamais --seed : pas de comptes de démonstration
php artisan storage:link             # photos de profil (public/storage → storage/app/public)
php artisan examnote:creer-admin     # premier administrateur, mot de passe saisi masqué
php artisan config:cache             # à relancer après chaque modification de .env
php artisan route:cache
```

Le serveur web doit pouvoir écrire dans `storage/` et `bootstrap/cache/` :

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
```

La racine web de l'API est **`backend/public`**, jamais `backend/` : sinon `.env`
serait téléchargeable. Apache utilise le `.htaccess` fourni.

## 4. Frontend

À faire sur n'importe quelle machine avec Node 22.12+, depuis `frontend/` :

```bash
echo "VITE_API_URL=https://api.notes.est-agadir.ma/api" > .env.production.local
npm ci
npm run build
```

`VITE_API_URL` doit être défini **avant** le build : l'adresse est inscrite dans
le code et dans la Content-Security-Policy, qui bloque toute autre API. Copiez
ensuite le **contenu** de `dist/` (y compris le fichier caché `.htaccess`) dans
la racine web du frontend.

Avec Apache, `.htaccess` gère déjà la navigation de l'application (recharger
`/admin/etudiants` fonctionne), les en-têtes de sécurité et le cache. Il faut
`AllowOverride All` (ou au moins `FileInfo Indexes`) pour les deux sites.

### Nginx

```nginx
# Frontend
server {
    listen 443 ssl;
    server_name notes.est-agadir.ma;
    root /var/www/examnote/frontend-dist;

    add_header Content-Security-Policy "frame-ancestors 'none'" always;
    add_header X-Frame-Options DENY always;
    add_header X-Content-Type-Options nosniff always;
    add_header Referrer-Policy no-referrer always;

    location /assets/ { add_header Cache-Control "public, max-age=31536000, immutable"; }
    location / {
        add_header Cache-Control "no-cache";
        try_files $uri $uri/ /index.html;
    }
}

# API
server {
    listen 443 ssl;
    server_name api.notes.est-agadir.ma;
    root /var/www/examnote/backend/public;
    index index.php;

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

Une fois le HTTPS en place et vérifié, ajoutez sur les deux sites
`Strict-Transport-Security: max-age=31536000` (Apache :
`Header always set Strict-Transport-Security "max-age=31536000"`).

## 5. Tâches planifiées et sauvegardes

`crontab -e` pour l'utilisateur du serveur web :

```cron
# Purge quotidienne des sessions expirées et rappels d'examen de la veille (18 h)
* * * * * cd /var/www/examnote/backend && php artisan schedule:run >> /dev/null 2>&1

# File d'attente (e-mails « Résultats publiés » et rappels d'examen) si QUEUE_CONNECTION=database :
# un worker relancé chaque minute s'il s'est arrêté (ou un service Supervisor/systemd)
* * * * * cd /var/www/examnote/backend && php artisan queue:work --stop-when-empty --tries=3 >> /dev/null 2>&1

# Sauvegarde de la base chaque nuit à 2 h, conservée 30 jours
0 2 * * * mysqldump --single-transaction examnote | gzip > /var/backups/examnote/examnote-$(date +\%F).sql.gz && find /var/backups/examnote -name '*.sql.gz' -mtime +30 -delete
```

`mysqldump` lit l'utilisateur et le mot de passe dans `~/.my.cnf` (droits `600`),
pour ne pas les écrire dans la crontab. Copiez régulièrement les sauvegardes
hors du serveur, et **essayez au moins une fois de restaurer** une sauvegarde
dans une base de test.

## 6. Vérifications avant d'ouvrir aux utilisateurs

1. `php artisan examnote:verifier-production` : aucune ligne **ERREUR**. La
   commande contrôle APP_ENV, APP_DEBUG, les adresses https, CORS, la base,
   les migrations, l'existence d'un administrateur, l'absence de comptes de
   démonstration, l'envoi d'e-mails, les droits sur les dossiers et les caches.
2. `php artisan examnote:tester-courriel votre@adresse` : l'e-mail arrive.
3. Dans un navigateur : connexion administrateur, puis « Mot de passe oublié »
   sur un compte de test, de la demande jusqu'à la connexion avec le nouveau
   mot de passe.
4. En-têtes : `curl -I https://notes.est-agadir.ma` doit montrer
   `Content-Security-Policy: frame-ancestors 'none'` et `X-Content-Type-Options`;
   `curl -I https://api.notes.est-agadir.ma/api/me` doit répondre `401` avec
   les mêmes en-têtes.
5. `https://api.notes.est-agadir.ma/.env` doit répondre 404 (racine web correcte).

## 7. Mises à jour

```bash
cd /var/www/examnote && git pull
cd backend
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache
composer audit
```

Puis reconstruisez et recopiez le frontend (§4). Faites une sauvegarde de la
base juste avant toute mise à jour qui contient des migrations.
