import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

/*
 * Tests de bout en bout (navigateur réel) : `npm run test:e2e`.
 *
 * Playwright démarre SES PROPRES serveurs, isolés de l'environnement de
 * développement :
 *  - une API Laravel sur le port 8099, branchée sur une base SQLite jetable
 *    (backend/database/e2e.sqlite) recréée et remplie avec les données de
 *    démonstration à chaque exécution ;
 *  - le frontend Vite sur le port 5199, pointé vers cette API.
 * La base MySQL de développement n'est jamais utilisée : les tests peuvent
 * créer, modifier et supprimer librement.
 */
const ici = path.dirname(fileURLToPath(import.meta.url));
const backend = path.resolve(ici, '../backend');
const PORT_API = 8099;
const PORT_WEB = 5199;
// E-mails « envoyés » par l'API de test (MAIL_MAILER=log) : lus par les tests.
export const JOURNAL_COURRIELS = path.join(backend, 'storage', 'logs', 'e2e-courriels.log');

const ENV_API = {
  APP_ENV: 'e2e',
  APP_DEBUG: 'true',
  // Clé fixe propre aux tests jetables (aucune donnée réelle n'est chiffrée avec).
  APP_KEY: 'base64:ZTJlLWNsZS1maXhlLXBvdXItdGVzdHMtamV0YWJsZXM=',
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: path.join(backend, 'database', 'e2e.sqlite'),
  // Cache en mémoire par requête : la limite de 5 connexions/minute ne
  // s'applique pas aux dizaines de connexions des tests.
  CACHE_DRIVER: 'array',
  SESSION_DRIVER: 'array',
  QUEUE_CONNECTION: 'sync',
  BCRYPT_ROUNDS: '4',
  // Les seeders de démo refusent tout environnement autre que local/testing
  // sans cette autorisation explicite.
  DEMO_SEED_AUTORISE: 'true',
  MAIL_MAILER: 'log',
  // Jamais de redirection de démo pendant les tests (cf. MAIL_REDIRECTION du .env local).
  MAIL_REDIRECTION: '',
  MAIL_LOG_CHANNEL: 'courriels',
  MAIL_LOG_PATH: JOURNAL_COURRIELS,
  FRONTEND_URL: `http://127.0.0.1:${PORT_WEB}`,
  // Explicite : sinon la valeur du .env de développement s'appliquerait et
  // l'API refuserait le frontend de test.
  CORS_ALLOWED_ORIGINS: `http://127.0.0.1:${PORT_WEB}`,
};

export default defineConfig({
  testDir: './e2e',
  // Une seule base partagée : exécution en série pour des scénarios déterministes.
  fullyParallel: false,
  workers: 1,
  retries: 0,
  // Sur la CI, un test.only oublié ferait passer la suite en n'exécutant qu'un test.
  forbidOnly: Boolean(process.env.CI),
  timeout: 45_000,
  expect: { timeout: 10_000 },
  reporter: [['list'], ['html', { open: 'never', outputFolder: 'playwright-report' }]],
  use: {
    baseURL: `http://127.0.0.1:${PORT_WEB}`,
    locale: 'fr-FR',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  webServer: [
    {
      // Base vierge + données de démo, puis serveur PHP (même routeur qu'`artisan serve`).
      command: [
        'php -r "file_put_contents(\'../database/e2e.sqlite\', \'\'); @unlink(\'../storage/logs/e2e-courriels.log\');"',
        'php ../artisan migrate:fresh --seed --force',
        // Lien public/storage : sert les photos de profil envoyées.
        'php ../artisan storage:link',
        // `php -S` traite une requête à la fois : sans OPcache (désactivé par défaut
        // en CLI, notamment avec XAMPP) chaque appel coûte 1 à 2 s et une page qui
        // en lance huit fait dépasser les délais. Activé ici seulement ; si
        // l'extension manque, PHP affiche un avertissement et continue.
        `php -d zend_extension=opcache -d opcache.enable_cli=1 -S 127.0.0.1:${PORT_API} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
      ].join(' && '),
      cwd: path.join(backend, 'public'),
      env: ENV_API,
      // Prêt dès que l'API répond (401 sans jeton : Playwright l'accepte).
      url: `http://127.0.0.1:${PORT_API}/api/me`,
      reuseExistingServer: false,
      timeout: 180_000,
      stdout: 'ignore',
      // Journal du serveur PHP masqué ; les erreurs Laravel vont dans storage/logs.
      stderr: 'ignore',
    },
    {
      // --bypass-lock : Vite 8 refuse un 2e serveur du même projet ; celui-ci a son
      // propre port et sa propre API, il peut tourner à côté du serveur de dev.
      command: `npx vite --host 127.0.0.1 --port ${PORT_WEB} --strictPort --bypass-lock`,
      cwd: ici,
      env: { VITE_API_URL: `http://127.0.0.1:${PORT_API}/api` },
      url: `http://127.0.0.1:${PORT_WEB}`,
      reuseExistingServer: false,
      timeout: 120_000,
    },
  ],
});
