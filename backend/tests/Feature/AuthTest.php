<?php

namespace Tests\Feature;

use App\Models\AnneeUniversitaire;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_un_utilisateur_peut_se_connecter_avec_de_bonnes_identifiants(): void
    {
        $reponse = $this->postJson('/api/login', [
            'email' => 'admin@example.com',
            'password' => 'Demo@1234',
        ]);

        $reponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'administrateur')
            ->assertJsonPath('data.redirect', '/admin/dashboard')
            ->assertJsonStructure(['data' => ['token', 'user']])
            ->assertJsonPath('data.annee_active', '2026-2027');
    }

    public function test_l_annee_active_suit_la_base_et_non_une_valeur_figee(): void
    {
        $token = $this->postJson('/api/login', ['email' => 'etudiant@example.com', 'password' => 'Demo@1234'])
            ->json('data.token');

        AnneeUniversitaire::query()->update(['is_active' => false]);
        AnneeUniversitaire::create([
            'libelle' => '2027-2028', 'date_debut' => '2027-09-01', 'date_fin' => '2028-07-31', 'is_active' => true,
        ]);
        $this->withToken($token)->getJson('/api/me')->assertJsonPath('data.annee_active', '2027-2028');

        // Aucune année active : rien n'est affiché plutôt qu'une année inventée.
        AnneeUniversitaire::query()->update(['is_active' => false]);
        $this->withToken($token)->getJson('/api/me')->assertJsonPath('data.annee_active', null);
    }

    public function test_les_identifiants_incorrects_sont_refuses(): void
    {
        $this->postJson('/api/login', [
            'email' => 'admin@example.com',
            'password' => 'mot-de-passe-errone',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        User::where('email', 'enseignant@example.com')->first()->update(['is_active' => false]);

        $reponse = $this->postJson('/api/login', [
            'email' => 'enseignant@example.com',
            'password' => 'Demo@1234',
        ]);

        $reponse->assertUnprocessable()->assertJsonPath('errors.email.0', 'Ce compte est désactivé. Contactez l’administrateur.');
    }

    public function test_une_requete_sans_token_recoit_une_reponse_json_401(): void
    {
        $this->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('success', false);
    }

    public function test_la_deconnexion_invalide_le_token(): void
    {
        $token = $this->postJson('/api/login', [
            'email' => 'jury@example.com',
            'password' => 'Demo@1234',
        ])->json('data.token');

        $this->avecToken($token)->postJson('/api/logout')->assertOk();
        // Le guard Sanctum met l'utilisateur en cache dans une même requête PHP ;
        // on le réinitialise pour simuler une nouvelle requête HTTP réelle.
        $this->avecToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_le_filtrage_par_role_est_applique_cote_serveur(): void
    {
        $jetons = [
            'administrateur' => $this->connexion('admin@example.com'),
            'enseignant' => $this->connexion('enseignant@example.com'),
            'jury' => $this->connexion('jury@example.com'),
            'etudiant' => $this->connexion('etudiant@example.com'),
        ];

        $this->avecToken($jetons['administrateur'])->getJson('/api/utilisateurs')->assertOk();
        $this->avecToken($jetons['enseignant'])->getJson('/api/utilisateurs')->assertForbidden();
        $this->avecToken($jetons['etudiant'])->postJson('/api/notes', [])->assertForbidden();
        $this->avecToken($jetons['jury'])->getJson('/api/dashboard')->assertOk();
    }

    /** Simule une nouvelle requête HTTP en vidant le cache du guard Sanctum. */
    private function avecToken(string $token): self
    {
        app('auth')->forgetGuards();

        return $this->withToken($token);
    }

    private function connexion(string $email): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
    }
}
