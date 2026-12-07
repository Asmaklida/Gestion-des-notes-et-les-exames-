<?php

namespace Tests\Feature;

use App\Models\Etudiant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SessionsSecuriteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function connexion(string $email, string $motDePasse = 'Demo@1234'): string
    {
        $jeton = $this->postJson('/api/login', ['email' => $email, 'password' => $motDePasse])
            ->assertOk()->json('data.token');
        $this->app['auth']->forgetGuards();

        return $jeton;
    }

    /** Vérifie un jeton sans réutiliser l'utilisateur mis en cache par une requête précédente. */
    private function me(string $jeton)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($jeton)->getJson('/api/me');
    }

    public function test_une_connexion_expire_apres_8_heures(): void
    {
        $jeton = $this->connexion('enseignant@example.com');

        $this->travel(7 * 60 + 59)->minutes();
        $this->me($jeton)->assertOk();

        $this->travel(2)->minutes();
        $this->me($jeton)->assertUnauthorized();
    }

    public function test_changer_son_mot_de_passe_ferme_les_autres_sessions_mais_garde_la_sienne(): void
    {
        $autrePoste = $this->connexion('jury@example.com');
        $cePoste = $this->connexion('jury@example.com');

        $this->withToken($cePoste)->putJson('/api/profile', [
            'nom' => 'Zahraoui', 'prenom' => 'Fatima', 'email' => 'jury@example.com',
            'password' => 'NouveauJury2027', 'password_confirmation' => 'NouveauJury2027',
        ])->assertOk();

        $this->me($cePoste)->assertOk();
        $this->me($autrePoste)->assertUnauthorized();
    }

    public function test_modifier_le_profil_sans_changer_le_mot_de_passe_ne_deconnecte_personne(): void
    {
        $autrePoste = $this->connexion('jury@example.com');
        $cePoste = $this->connexion('jury@example.com');

        $this->withToken($cePoste)->putJson('/api/profile', [
            'nom' => 'Zahraoui', 'prenom' => 'Fatima-Zahra', 'email' => 'jury@example.com',
        ])->assertOk();

        $this->me($autrePoste)->assertOk();
    }

    public function test_un_mot_de_passe_reinitialise_par_l_administrateur_ferme_toutes_les_sessions(): void
    {
        $etudiant = Etudiant::with('user')->whereHas('user', fn ($q) => $q->where('email', 'etudiant@example.com'))->firstOrFail();
        $jetonEtudiant = $this->connexion('etudiant@example.com');
        $jetonAdmin = $this->connexion('admin@example.com');

        $this->withToken($jetonAdmin)->putJson('/api/etudiants/'.$etudiant->id, [
            'nom' => $etudiant->user->nom, 'prenom' => $etudiant->user->prenom, 'email' => $etudiant->user->email,
            'matricule' => $etudiant->matricule, 'password' => 'Reinitialise2027',
        ])->assertOk();

        $this->me($jetonEtudiant)->assertUnauthorized();
        $this->me($jetonAdmin)->assertOk();
    }

    public function test_desactiver_un_compte_ferme_ses_sessions(): void
    {
        $jetonEnseignant = $this->connexion('enseignant@example.com');
        $jetonAdmin = $this->connexion('admin@example.com');
        $enseignant = User::where('email', 'enseignant@example.com')->firstOrFail();

        $this->withToken($jetonAdmin)->postJson('/api/utilisateurs/'.$enseignant->id.'/toggle-active')->assertOk();

        $this->assertSame(0, $enseignant->tokens()->count());
        $this->me($jetonEnseignant)->assertUnauthorized();
    }

    public function test_seul_le_frontend_configure_peut_appeler_l_api_depuis_un_navigateur(): void
    {
        config(['cors.allowed_origins' => ['https://notes.example.org']]);

        $this->withHeaders(['Origin' => 'https://notes.example.org'])->getJson('/api/me')
            ->assertHeader('Access-Control-Allow-Origin', 'https://notes.example.org');

        // Un autre site n'est jamais autorisé : le navigateur bloque la réponse
        // puisque l'origine autorisée annoncée n'est pas la sienne.
        $autorisee = $this->withHeaders(['Origin' => 'https://pirate.example.com'])->getJson('/api/me')
            ->headers->get('Access-Control-Allow-Origin');
        $this->assertNotContains($autorisee, ['*', 'https://pirate.example.com']);
    }

    public function test_les_reponses_de_l_api_portent_les_en_tetes_de_securite(): void
    {
        $this->getJson('/api/me')
            ->assertUnauthorized()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
    }
}
