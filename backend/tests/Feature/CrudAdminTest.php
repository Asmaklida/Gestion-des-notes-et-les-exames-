<?php

namespace Tests\Feature;

use App\Models\Filiere;
use App\Models\Module;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CrudAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_un_administrateur_creer_une_filiere(): void
    {
        $this->withToken($this->connexionAdmin())
            ->postJson('/api/filieres', [
                'nom' => 'Intelligence artificielle',
                'code' => 'IA',
                'description' => 'Nouvelle formation.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.code', 'IA');

        $this->assertDatabaseHas('filieres', ['code' => 'IA']);
    }

    public function test_le_code_dune_filiere_est_unique(): void
    {
        $this->withToken($this->connexionAdmin())
            ->postJson('/api/filieres', ['nom' => 'Doublon', 'code' => 'DD'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    public function test_une_filiere_avec_modules_ne_peut_pas_etre_supprimee(): void
    {
        $filiere = Filiere::where('code', 'DD')->firstOrFail();

        $this->withToken($this->connexionAdmin())
            ->deleteJson('/api/filieres/'.$filiere->id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('filieres', ['id' => $filiere->id]);
    }

    public function test_un_utilisateur_peut_etre_desactive_sans_supprimer_son_profil(): void
    {
        $user = User::where('email', 'enseignant@example.com')->firstOrFail();

        $this->withToken($this->connexionAdmin())
            ->postJson('/api/utilisateurs/'.$user->id.'/toggle-active')
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_active' => false]);
        $this->assertDatabaseHas('enseignants', ['user_id' => $user->id]);
    }

    public function test_un_administrateur_ne_peut_pas_desactiver_son_propre_compte(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();

        $this->withToken($this->connexionAdmin())
            ->postJson('/api/utilisateurs/'.$admin->id.'/toggle-active')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('is_active');
    }

    public function test_la_pagination_est_normalisee(): void
    {
        $reponse = $this->withToken($this->connexionAdmin())
            ->getJson('/api/etudiants?per_page=5')
            ->assertOk();

        $reponse->assertJsonStructure(['success', 'data' => ['data', 'current_page', 'last_page', 'per_page', 'total']]);
        $this->assertCount(5, $reponse->json('data.data'));
    }

    /** Les quatre chemins de création de compte et leurs données minimales. */
    public static function cheminsDeCreation(): array
    {
        return [
            'utilisateur' => ['/api/utilisateurs', ['role' => 'administrateur']],
            'etudiant' => ['/api/etudiants', ['matricule' => 'TEST-0001']],
            'enseignant' => ['/api/enseignants', []],
            'jury' => ['/api/jurys', []],
        ];
    }

    #[DataProvider('cheminsDeCreation')]
    public function test_la_creation_dun_compte_exige_un_mot_de_passe(string $url, array $extra): void
    {
        $email = 'nouveau.compte@example.com';
        $donnees = ['nom' => 'Test', 'prenom' => 'Compte', 'email' => $email] + $extra;
        $token = $this->connexionAdmin();

        // Sans mot de passe : refusé (plus de mot de passe par défaut partagé).
        $this->withToken($token)->postJson($url, $donnees)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        // Mot de passe trop faible : refusé.
        $this->withToken($token)->postJson($url, $donnees + ['password' => 'motdepasse'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');

        $this->assertDatabaseMissing('users', ['email' => $email]);

        // Mot de passe conforme : créé, et utilisable pour se connecter.
        $this->withToken($token)->postJson($url, $donnees + ['password' => 'Initial2026'])
            ->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $email, 'password' => 'Initial2026'])->assertOk();
        $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->assertUnprocessable();
    }

    public function test_la_modification_dun_compte_ne_demande_pas_de_mot_de_passe(): void
    {
        $user = User::where('email', 'enseignant@example.com')->firstOrFail();

        $this->withToken($this->connexionAdmin())
            ->putJson('/api/utilisateurs/'.$user->id, [
                'nom' => 'Renommé', 'prenom' => $user->prenom, 'email' => $user->email, 'role' => $user->role,
            ])
            ->assertOk();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'nom' => 'Renommé']);
    }

    private function connexionAdmin(): string
    {
        return $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'Demo@1234'])
            ->json('data.token');
    }
}
