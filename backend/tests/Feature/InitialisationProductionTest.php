<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class InitialisationProductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_seeder_de_demonstration_est_refuse_en_production(): void
    {
        $this->app['env'] = 'production';

        try {
            $this->artisan('db:seed', ['--force' => true]);
            $this->fail('Le seeder de démonstration aurait dû être refusé en production.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('examnote:creer-admin', $e->getMessage());
        }

        $this->assertSame(0, User::count(), 'Aucun compte au mot de passe connu ne doit être créé.');
    }

    public function test_un_seeder_de_demonstration_appele_seul_est_aussi_refuse(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\ComptesDemoSeeder', '--force' => true]);
    }

    public function test_un_serveur_de_demo_peut_autoriser_explicitement_le_seeder(): void
    {
        $this->app['env'] = 'staging';
        config(['app.demo_seed_autorise' => true]);

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'admin@example.com']);
    }

    public function test_creer_admin_cree_un_administrateur_utilisable(): void
    {
        $this->artisan('examnote:creer-admin', ['--email' => 'direction@est.ma', '--nom' => 'Alaoui', '--prenom' => 'Samira'])
            ->expectsQuestion('Mot de passe (8 caractères min., lettres et chiffres)', 'Direction2026')
            ->expectsQuestion('Confirmez le mot de passe', 'Direction2026')
            ->expectsOutput('Administrateur créé : direction@est.ma')
            ->assertSuccessful();

        $admin = User::where('email', 'direction@est.ma')->firstOrFail();
        $this->assertSame('administrateur', $admin->role);
        $this->assertTrue($admin->is_active);
        $this->assertTrue(Hash::check('Direction2026', $admin->password));

        $this->postJson('/api/login', ['email' => 'direction@est.ma', 'password' => 'Direction2026'])->assertOk();
    }

    public function test_creer_admin_refuse_un_mot_de_passe_faible_ou_mal_confirme(): void
    {
        $this->artisan('examnote:creer-admin', ['--email' => 'a@est.ma', '--nom' => 'A', '--prenom' => 'B'])
            ->expectsQuestion('Mot de passe (8 caractères min., lettres et chiffres)', 'motdepasse')
            ->expectsQuestion('Confirmez le mot de passe', 'motdepasse')
            ->assertFailed();

        $this->artisan('examnote:creer-admin', ['--email' => 'a@est.ma', '--nom' => 'A', '--prenom' => 'B'])
            ->expectsQuestion('Mot de passe (8 caractères min., lettres et chiffres)', 'Direction2026')
            ->expectsQuestion('Confirmez le mot de passe', 'Direction2027')
            ->expectsOutput('Les deux mots de passe ne correspondent pas.')
            ->assertFailed();

        $this->assertDatabaseMissing('users', ['email' => 'a@est.ma']);
    }

    public function test_creer_admin_refuse_une_adresse_deja_utilisee(): void
    {
        User::factory()->create(['email' => 'pris@est.ma']);

        $this->artisan('examnote:creer-admin', ['--email' => 'pris@est.ma', '--nom' => 'A', '--prenom' => 'B'])
            ->expectsQuestion('Mot de passe (8 caractères min., lettres et chiffres)', 'Direction2026')
            ->expectsQuestion('Confirmez le mot de passe', 'Direction2026')
            ->expectsOutput('Un compte existe déjà avec cette adresse e-mail.')
            ->assertFailed();
    }
}
