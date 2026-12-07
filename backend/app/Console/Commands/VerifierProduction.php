<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\ComptesDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Contrôle, sur le serveur, les réglages qui doivent changer avant de
 * recevoir de vrais utilisateurs. Chaque point est OK, ATTENTION (à
 * examiner) ou ERREUR (bloquant) ; le code de sortie est 1 s'il y a une erreur.
 */
class VerifierProduction extends Command
{
    protected $signature = 'examnote:verifier-production';

    protected $description = 'Vérifie que la configuration est prête pour la production';

    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private array $resultats = [];

    public function handle(): int
    {
        $this->verifierApplication();
        $this->verifierAdresses();
        $this->verifierBaseDeDonnees();
        $this->verifierCourriels();
        $this->verifierFichiers();
        $this->verifierOptimisations();

        $this->table(['État', 'Point contrôlé', 'Détail'], $this->resultats);

        $erreurs = count(array_filter($this->resultats, fn ($r) => $r[0] === 'ERREUR'));
        $alertes = count(array_filter($this->resultats, fn ($r) => $r[0] === 'ATTENTION'));

        $this->newLine();
        $this->line('À vérifier hors de cette commande : tâche cron « schedule:run », HTTPS et en-têtes du serveur web, sauvegardes de la base, composer audit (voir docs/07-deploiement.md).');

        if ($erreurs > 0) {
            $this->error("{$erreurs} erreur(s) bloquante(s), {$alertes} point(s) à examiner.");

            return self::FAILURE;
        }

        $alertes > 0
            ? $this->warn("Aucune erreur bloquante ; {$alertes} point(s) à examiner.")
            : $this->info('Configuration prête pour la production.');

        return self::SUCCESS;
    }

    private function verifierApplication(): void
    {
        $env = (string) config('app.env');
        $this->noter($env === 'production', 'APP_ENV', $env === 'production' ? 'production' : "« {$env} » : mettez APP_ENV=production");
        $this->noter(! config('app.debug'), 'APP_DEBUG', config('app.debug') ? 'true : les erreurs exposeraient code et secrets, mettez false' : 'false');
        $this->noter(filled(config('app.key')), 'APP_KEY', filled(config('app.key')) ? 'définie' : 'vide : lancez php artisan key:generate');
        $this->noter(! config('app.demo_seed_autorise'), 'DEMO_SEED_AUTORISE', config('app.demo_seed_autorise') ? 'true : les comptes de démonstration pourraient être recréés' : 'false');

        $niveau = (string) config('logging.channels.'.config('logging.default').'.level', config('logging.channels.single.level', 'debug'));
        $this->noter($niveau !== 'debug', 'LOG_LEVEL', $niveau === 'debug' ? 'debug : journaux très volumineux, préférez warning ou error' : $niveau, bloquant: false);

        $expiration = config('sanctum.expiration');
        $this->noter($expiration !== null && (int) $expiration > 0, 'SANCTUM_EXPIRATION', $expiration ? "{$expiration} minutes" : 'aucune : une connexion n’expirerait jamais');
    }

    private function verifierAdresses(): void
    {
        foreach (['APP_URL' => config('app.url'), 'FRONTEND_URL' => config('app.frontend_url')] as $nom => $url) {
            $this->noter($this->estPublique((string) $url), $nom, $this->estPublique((string) $url) ? (string) $url : "« {$url} » : adresse publique en https:// attendue");
        }

        $origines = (array) config('cors.allowed_origins');
        $refusees = array_filter($origines, fn ($o) => $o === '*' || ! $this->estPublique($o));
        $this->noter(
            $origines !== [] && $refusees === [],
            'CORS_ALLOWED_ORIGINS',
            $refusees === [] && $origines !== []
                ? implode(', ', $origines)
                : 'à corriger : '.($origines === [] ? 'aucune origine' : implode(', ', $refusees)).' (uniquement l’adresse https du frontend)'
        );
    }

    private function verifierBaseDeDonnees(): void
    {
        $connexion = (string) config('database.default');
        $config = (array) config("database.connections.{$connexion}");
        $pilote = (string) ($config['driver'] ?? '?');

        $this->noter(in_array($pilote, ['mysql', 'mariadb'], true), 'Base de données', in_array($pilote, ['mysql', 'mariadb'], true) ? $pilote : "{$pilote} : MySQL ou MariaDB attendu");
        if ($pilote !== 'sqlite') {
            $utilisateur = (string) ($config['username'] ?? '');
            $this->noter($utilisateur !== 'root' && $utilisateur !== '', 'DB_USERNAME', $utilisateur === 'root' ? 'root : utilisez un utilisateur dédié, limité à la base' : ($utilisateur ?: 'vide'));
            $this->noter(filled($config['password'] ?? null), 'DB_PASSWORD', filled($config['password'] ?? null) ? 'défini' : 'vide');
        }

        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->noter(false, 'Connexion à la base', 'impossible : '.$e->getMessage());

            return;
        }
        $this->noter(true, 'Connexion à la base', 'réussie');

        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            $this->noter(false, 'Migrations', 'jamais lancées : php artisan migrate --force');

            return;
        }
        $enAttente = array_diff(
            array_keys($migrator->getMigrationFiles(database_path('migrations'))),
            $migrator->getRepository()->getRan()
        );
        $this->noter($enAttente === [], 'Migrations', $enAttente === [] ? 'à jour' : count($enAttente).' en attente : php artisan migrate --force');
        if ($enAttente !== []) {
            return;
        }

        $admins = User::where('role', 'administrateur')->where('is_active', true)->count();
        $this->noter($admins > 0, 'Administrateur', $admins > 0 ? "{$admins} compte(s) actif(s)" : 'aucun : php artisan examnote:creer-admin');

        // Comptes de démonstration : adresses @example.com au mot de passe public.
        $demo = User::where('email', 'like', '%@example.com')->limit(100)->get(['email', 'password'])
            ->filter(fn ($u) => Hash::check(ComptesDemoSeeder::MOT_DE_PASSE, $u->password));
        $this->noter(
            $demo->isEmpty(),
            'Comptes de démonstration',
            $demo->isEmpty() ? 'aucun' : $demo->count().' compte(s) avec le mot de passe public (ex. '.$demo->first()->email.') : supprimez-les ou changez leur mot de passe'
        );
    }

    private function verifierCourriels(): void
    {
        $mailer = (string) config('mail.default');
        $this->noter(
            ! in_array($mailer, ['log', 'array'], true),
            'MAIL_MAILER',
            in_array($mailer, ['log', 'array'], true) ? "{$mailer} : aucun e-mail ne part, « mot de passe oublié » est inutilisable" : $mailer
        );

        $expediteur = (string) config('mail.from.address');
        $exemple = $expediteur === '' || str_ends_with($expediteur, '@example.com');
        $this->noter(! $exemple, 'MAIL_FROM_ADDRESS', $exemple ? "« {$expediteur} » : adresse réelle attendue" : $expediteur);
        if (! $exemple && ! in_array($mailer, ['log', 'array'], true)) {
            $this->noter(true, 'Envoi réel', 'à confirmer avec php artisan examnote:tester-courriel <adresse>', bloquant: false, attention: true);
        }
    }

    private function verifierFichiers(): void
    {
        foreach (['storage' => storage_path(), 'bootstrap/cache' => base_path('bootstrap/cache')] as $nom => $chemin) {
            $this->noter(is_writable($chemin), "Dossier {$nom}", is_writable($chemin) ? 'accessible en écriture' : 'non accessible en écriture par le serveur web');
        }
    }

    private function verifierOptimisations(): void
    {
        $this->noter(app()->configurationIsCached(), 'Cache de configuration', app()->configurationIsCached() ? 'actif' : 'absent : php artisan config:cache (à relancer après chaque modification de .env)', bloquant: false);
        $this->noter(app()->routesAreCached(), 'Cache des routes', app()->routesAreCached() ? 'actif' : 'absent : php artisan route:cache', bloquant: false);
    }

    private function estPublique(string $url): bool
    {
        $hote = (string) parse_url($url, PHP_URL_HOST);

        return str_starts_with($url, 'https://')
            && $hote !== ''
            && ! in_array($hote, ['localhost', '127.0.0.1', '::1'], true)
            && ! str_ends_with($hote, '.test')
            && ! str_ends_with($hote, '.local');
    }

    private function noter(bool $ok, string $point, string $detail, bool $bloquant = true, bool $attention = false): void
    {
        $etat = $ok && ! $attention ? 'OK' : ($bloquant && ! $ok ? 'ERREUR' : 'ATTENTION');
        $this->resultats[] = [$etat, $point, $detail];
    }
}
