<?php

namespace Tests\Feature;

use App\Models\SessionDeliberation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les champs de recherche et filtres des listes d'administration agissent
 * réellement côté serveur (ils étaient auparavant ignorés sur les examens,
 * les affectations et les résultats).
 */
class RecherchesListesTest extends TestCase
{
    use RefreshDatabase;

    private string $jeton;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->jeton = $this->postJson('/api/login', ['email' => 'admin@example.com', 'password' => 'Demo@1234'])
            ->json('data.token');
    }

    public function test_la_recherche_des_examens_porte_sur_le_module_et_la_salle(): void
    {
        $parModule = $this->withToken($this->jeton)->getJson('/api/examens?q=M101&per_page=100')->assertOk()->json('data.data');
        // M101 : trois examens normaux et un rattrapage, tous du module « Programmation Web ».
        $this->assertCount(4, $parModule);
        $this->assertSame(['Programmation Web'], array_values(array_unique(array_column($parModule, 'module'))));

        $parSalle = $this->withToken($this->jeton)->getJson('/api/examens?q=C302&per_page=100')->assertOk()->json('data.data');
        $this->assertCount(8, $parSalle); // C302 : salle de la filière GE (3 épreuves × 2 modules de S1, 1 × 2 modules de S2)
        $this->assertSame(['C302'], array_values(array_unique(array_column($parSalle, 'salle'))));
    }

    public function test_la_recherche_des_affectations_porte_sur_le_module_et_l_enseignant(): void
    {
        $parModule = $this->withToken($this->jeton)->getJson('/api/affectations?q=Cloud')->assertOk()->json('data.data');
        $this->assertCount(1, $parModule);
        $this->assertSame('R201', $parModule[0]['module']['code']);

        $parEnseignant = $this->withToken($this->jeton)->getJson('/api/affectations?q=Chakiri&per_page=100')->assertOk()->json('data.data');
        $this->assertNotEmpty($parEnseignant);
        $this->assertLessThan(12, count($parEnseignant));
    }

    public function test_les_resultats_se_filtrent_par_session_et_se_recherchent_par_etudiant(): void
    {
        $session = SessionDeliberation::whereHas('filiere', fn ($q) => $q->where('code', 'DD'))->firstOrFail();

        $resultats = $this->withToken($this->jeton)
            ->getJson('/api/resultats?per_page=100&session_deliberation_id='.$session->id)
            ->assertOk()->json('data.data');
        $this->assertNotEmpty($resultats);
        foreach ($resultats as $resultat) {
            $this->assertSame($session->id, $resultat['session_deliberation_id']);
            // La session est renvoyée pour la colonne « Session » de la liste.
            $this->assertSame('Développement Digital', $resultat['session']['filiere']['nom']);
            $this->assertSame('Semestre 1', $resultat['session']['semestre']['nom']);
        }

        $recherche = $this->withToken($this->jeton)->getJson('/api/resultats?q=ENF-2026-001')->assertOk()->json('data.data');
        $this->assertCount(1, $recherche);
        $this->assertSame('ENF-2026-001', $recherche[0]['matricule']);
    }
}
