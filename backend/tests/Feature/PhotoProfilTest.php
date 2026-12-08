<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoProfilTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('public');
    }

    private function jeton(string $email = 'etudiant@example.com'): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
    }

    public function test_une_photo_est_recadree_reencodee_et_remplace_la_precedente(): void
    {
        $jeton = $this->jeton();

        $premiere = $this->withToken($jeton)->post('/api/profile/photo', [
            'photo' => UploadedFile::fake()->image('moi.png', 800, 500),
        ], ['Accept' => 'application/json'])->assertOk();

        $user = User::where('email', 'etudiant@example.com')->firstOrFail();
        $ancien = $user->photo;
        $this->assertStringStartsWith('photos/', $ancien);
        $this->assertStringEndsWith('.jpg', $ancien);
        Storage::disk('public')->assertExists($ancien);
        [$largeur, $hauteur] = getimagesizefromstring(Storage::disk('public')->get($ancien));
        $this->assertSame([320, 320], [$largeur, $hauteur]);
        $this->assertStringEndsWith('/storage/'.$ancien, $premiere->json('data.photo_url'));

        // Une nouvelle photo remplace l'ancienne, qui disparaît du disque.
        $this->withToken($jeton)->post('/api/profile/photo', [
            'photo' => UploadedFile::fake()->image('nouvelle.jpg', 400, 400),
        ], ['Accept' => 'application/json'])->assertOk();
        Storage::disk('public')->assertMissing($ancien);

        // L'adresse de la photo est renvoyée avec l'utilisateur connecté.
        $this->withToken($jeton)->getJson('/api/me')->assertJsonPath('data.user.photo_url', fn ($url) => str_contains($url, '/storage/photos/'));
    }

    public function test_seules_les_images_raisonnables_sont_acceptees(): void
    {
        $jeton = $this->jeton();
        $envoyer = fn (UploadedFile $fichier) => $this->withToken($jeton)
            ->post('/api/profile/photo', ['photo' => $fichier], ['Accept' => 'application/json']);

        $envoyer(UploadedFile::fake()->create('script.php', 10, 'application/x-php'))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $envoyer(UploadedFile::fake()->create('releve.pdf', 100, 'application/pdf'))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $envoyer(UploadedFile::fake()->image('enorme.jpg', 500, 500)->size(3000))->assertUnprocessable()->assertJsonValidationErrors('photo');
        $envoyer(UploadedFile::fake()->image('minuscule.png', 20, 20))->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->assertNull(User::where('email', 'etudiant@example.com')->value('photo'));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_supprimer_sa_photo_et_suppression_du_compte(): void
    {
        $jeton = $this->jeton();
        $this->withToken($jeton)->post('/api/profile/photo', [
            'photo' => UploadedFile::fake()->image('moi.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertOk();
        $chemin = User::where('email', 'etudiant@example.com')->value('photo');

        $this->withToken($jeton)->deleteJson('/api/profile/photo')->assertOk()->assertJsonPath('data.photo_url', null);
        Storage::disk('public')->assertMissing($chemin);

        // Un compte supprimé n'abandonne pas sa photo sur le disque.
        $compte = User::create([
            'nom' => 'Temporaire', 'prenom' => 'Compte', 'email' => 'temporaire@example.com',
            'password' => 'Temporaire2027', 'role' => 'administrateur', 'is_active' => true,
        ]);
        Storage::disk('public')->put('photos/temporaire.jpg', 'x');
        $compte->forceFill(['photo' => 'photos/temporaire.jpg'])->save();
        $compte->delete();
        Storage::disk('public')->assertMissing('photos/temporaire.jpg');
    }

    public function test_sans_connexion_aucun_envoi_possible(): void
    {
        $this->post('/api/profile/photo', ['photo' => UploadedFile::fake()->image('moi.jpg', 300, 300)], ['Accept' => 'application/json'])
            ->assertUnauthorized();
        $this->deleteJson('/api/profile/photo')->assertUnauthorized();
    }
}
