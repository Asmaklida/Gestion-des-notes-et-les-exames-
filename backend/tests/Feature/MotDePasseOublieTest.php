<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\MotDePasseController;
use App\Models\User;
use App\Notifications\ReinitialisationMotDePasse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class MotDePasseOublieTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_une_demande_envoie_un_lien_vers_le_frontend(): void
    {
        Notification::fake();
        config(['app.frontend_url' => 'https://examnote.test']);
        $user = User::where('email', 'etudiant@example.com')->firstOrFail();

        $this->postJson('/api/mot-de-passe/oublie', ['email' => 'etudiant@example.com'])
            ->assertOk()
            ->assertJsonPath('message', MotDePasseController::MESSAGE_ENVOI);

        Notification::assertSentTo($user, ReinitialisationMotDePasse::class, function ($notification) use ($user) {
            $lien = $notification->lien($user);
            $courriel = $notification->toMail($user);

            return str_starts_with($lien, 'https://examnote.test/reinitialiser-mot-de-passe?token=')
                && str_contains($lien, 'email=etudiant%40example.com')
                && $courriel->subject === 'Réinitialisation de votre mot de passe ExamNote'
                && $notification->locale === 'fr';
        });
    }

    public function test_la_reponse_ne_revele_pas_si_le_compte_existe(): void
    {
        Notification::fake();
        $inactif = User::where('role', 'etudiant')->firstOrFail();
        $inactif->update(['is_active' => false]);

        $connu = $this->postJson('/api/mot-de-passe/oublie', ['email' => 'jury@example.com'])->json();
        $inconnu = $this->postJson('/api/mot-de-passe/oublie', ['email' => 'personne@example.com'])->json();
        $desactive = $this->postJson('/api/mot-de-passe/oublie', ['email' => $inactif->email])->json();

        $this->assertSame($connu, $inconnu);
        $this->assertSame($connu, $desactive);
        // Seul le compte actif reçoit un e-mail.
        Notification::assertSentTimes(ReinitialisationMotDePasse::class, 1);
        Notification::assertNotSentTo($inactif, ReinitialisationMotDePasse::class);
    }

    public function test_le_lien_change_le_mot_de_passe_et_ferme_les_sessions(): void
    {
        $user = User::where('email', 'enseignant@example.com')->firstOrFail();
        $ancienJeton = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Demo@1234'])->json('data.token');
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/mot-de-passe/reinitialiser', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NouveauSecret2027',
            'password_confirmation' => 'NouveauSecret2027',
        ])->assertOk();

        $this->assertTrue(Hash::check('NouveauSecret2027', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($ancienJeton)->getJson('/api/me')->assertUnauthorized();

        // Le lien ne sert qu'une fois.
        $this->postJson('/api/mot-de-passe/reinitialiser', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'EncoreAutre2028',
            'password_confirmation' => 'EncoreAutre2028',
        ])->assertUnprocessable()->assertJsonPath('message', MotDePasseController::MESSAGE_LIEN_INVALIDE);
    }

    public function test_un_lien_faux_ou_expire_est_refuse(): void
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $donnees = ['email' => $user->email, 'password' => 'Valable2027', 'password_confirmation' => 'Valable2027'];

        $this->postJson('/api/mot-de-passe/reinitialiser', $donnees + ['token' => 'faux'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('token');

        $token = Password::broker()->createToken($user);
        $this->travel(61)->minutes();
        $this->postJson('/api/mot-de-passe/reinitialiser', $donnees + ['token' => $token])
            ->assertUnprocessable()
            ->assertJsonPath('message', MotDePasseController::MESSAGE_LIEN_INVALIDE);

        $this->assertTrue(Hash::check('Demo@1234', $user->fresh()->password));
    }

    public function test_le_nouveau_mot_de_passe_doit_etre_solide_et_confirme(): void
    {
        $user = User::where('email', 'admin@example.com')->firstOrFail();
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/mot-de-passe/reinitialiser', [
            'token' => $token, 'email' => $user->email,
            'password' => 'sanschiffre', 'password_confirmation' => 'sanschiffre',
        ])->assertUnprocessable()->assertJsonPath('errors.password.0', 'Le mot de passe doit contenir au moins un chiffre.');

        $this->postJson('/api/mot-de-passe/reinitialiser', [
            'token' => $token, 'email' => $user->email,
            'password' => 'Valable2027', 'password_confirmation' => 'Different2027',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_les_demandes_sont_limitees(): void
    {
        Notification::fake();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/mot-de-passe/oublie', ['email' => 'jury@example.com'])->assertOk();
        }
        $refus = $this->postJson('/api/mot-de-passe/oublie', ['email' => 'jury@example.com'])->assertStatus(429);
        // Message en français avec le délai réel (et non « Too Many Attempts. »).
        $this->assertMatchesRegularExpression('/^Trop de tentatives\. Réessayez dans \d+ secondes?\.$/u', $refus->json('message'));
        $this->assertNotNull($refus->headers->get('Retry-After'));

        // Et un seul e-mail par minute pour un même compte, malgré trois demandes.
        Notification::assertSentTimes(ReinitialisationMotDePasse::class, 1);
    }
}
