<?php

namespace Tests\Feature;

use App\Models\AnneeUniversitaire;
use App\Models\Etudiant;
use App\Models\Filiere;
use App\Models\Semestre;
use App\Models\SessionDeliberation;
use App\Services\CalculMoyenneService;
use App\Services\ResultatService;
use Database\Seeders\HistoriqueDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Compensation S1/S2 (CNPN Licence 2014, RG 10) et historique des semestres publiés. */
class CompensationHistoriqueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(HistoriqueDemoSeeder::class);
    }

    private function connexion(string $email): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
    }

    private function sessionPassee(int $numeroSemestre): SessionDeliberation
    {
        return SessionDeliberation::whereHas('anneeUniversitaire', fn ($q) => $q->where('libelle', '2025-2026'))
            ->whereHas('semestre', fn ($q) => $q->where('numero', $numeroSemestre))
            ->firstOrFail();
    }

    public function test_un_semestre_sous_10_est_valide_par_compensation_avec_son_semestre_apparie(): void
    {
        $this->withToken($this->connexion('etudiant2025@example.com'))
            ->getJson('/api/resultats/mes-resultats')
            ->assertOk()
            ->assertJsonPath('data.inscription.semestre', 'Semestre 2')
            ->assertJsonPath('data.donnees.moyenne_generale', 8.73)
            ->assertJsonPath('data.decision_finale', 'admis')
            ->assertJsonPath('data.mention', 'Aucune mention')
            ->assertJsonPath('data.compensation.semestre', 'Semestre 1')
            ->assertJsonPath('data.compensation.moyenne_annuelle', 10.2)
            ->assertJsonPath('data.annuel.valide', true)
            ->assertJsonPath('data.annuel.mode', 'compensation')
            ->assertJsonCount(2, 'data.historique')
            ->assertJsonCount(1, 'data.bilans_annuels')
            ->assertJsonPath('data.bilans_annuels.0.annee_universitaire', '2025-2026')
            ->assertJsonPath('data.bilans_annuels.0.mode', 'compensation');
    }

    public function test_l_etudiant_consulte_un_semestre_plus_ancien_de_son_historique(): void
    {
        $s1 = $this->sessionPassee(1);

        $this->withToken($this->connexion('etudiant2025@example.com'))
            ->getJson('/api/resultats/mes-resultats?session_id='.$s1->id)
            ->assertOk()
            ->assertJsonPath('data.session_id', $s1->id)
            ->assertJsonPath('data.inscription.semestre', 'Semestre 1')
            ->assertJsonPath('data.inscription.annee_universitaire', '2025-2026')
            ->assertJsonPath('data.donnees.moyenne_generale', 11.67)
            ->assertJsonPath('data.compensation', null)
            ->assertJsonPath('data.annuel.moyenne_annuelle', 10.2);
    }

    public function test_pas_de_compensation_avec_un_module_sous_la_note_eliminatoire(): void
    {
        $this->withToken($this->connexion('etudiant2025c@example.com'))
            ->getJson('/api/resultats/mes-resultats')
            ->assertOk()
            ->assertJsonPath('data.decision_finale', 'ajourne')
            ->assertJsonPath('data.compensation', null)
            ->assertJsonPath('data.annuel.valide', false)
            ->assertJsonPath('data.annuel.mode', null);
    }

    public function test_deux_semestres_valides_seuls_donnent_une_annee_validee_normalement(): void
    {
        $this->withToken($this->connexion('etudiant2025b@example.com'))
            ->getJson('/api/resultats/mes-resultats')
            ->assertOk()
            ->assertJsonPath('data.compensation', null)
            ->assertJsonPath('data.annuel.mode', 'normale');
    }

    public function test_un_etudiant_ne_peut_pas_ouvrir_le_semestre_d_un_autre(): void
    {
        $this->withToken($this->connexion('etudiant@example.com'))
            ->getJson('/api/resultats/mes-resultats?session_id='.$this->sessionPassee(2)->id)
            ->assertOk()
            ->assertJsonPath('data.disponible', false);
    }

    public function test_le_jury_voit_la_compensation_dans_la_deliberation(): void
    {
        $session = $this->sessionPassee(2);
        $yasmine = Etudiant::where('matricule', 'ENF-2025-001')->firstOrFail();

        $reponse = $this->withToken($this->connexion('jury@example.com'))
            ->getJson('/api/deliberations?session_deliberation_id='.$session->id.'&per_page=50')
            ->assertOk();

        $ligne = collect($reponse->json('data.data') ?? $reponse->json('data'))->firstWhere('etudiant_id', $yasmine->id);
        $this->assertSame('admis', $ligne['decision_proposee']);
        $this->assertSame('Semestre 1', $ligne['resultat_snapshot']['compensation']['semestre']);
    }

    public function test_le_releve_d_un_semestre_choisi_est_telechargeable(): void
    {
        $yasmine = Etudiant::where('matricule', 'ENF-2025-001')->firstOrFail();

        $this->withToken($this->connexion('etudiant2025@example.com'))
            ->get('/api/exports/releve/'.$yasmine->id.'?format=pdf&session_id='.$this->sessionPassee(1)->id)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_la_compensation_peut_etre_desactivee_dans_la_configuration(): void
    {
        config(['academique.compensation.active' => false]);
        $yasmine = Etudiant::where('matricule', 'ENF-2025-001')->firstOrFail();

        $donnees = app(ResultatService::class)->calculerDonneesEtudiant(
            $yasmine,
            Filiere::where('code', 'DD')->firstOrFail(),
            Semestre::where('numero', 2)->firstOrFail(),
            AnneeUniversitaire::where('libelle', '2025-2026')->firstOrFail()
        );

        $this->assertSame('rattrapage', $donnees['decision_proposee']);
        $this->assertNull($donnees['compensation']);
    }

    public function test_regles_de_compensation(): void
    {
        $calcul = app(CalculMoyenneService::class);
        $module = fn (float $m) => ['complet' => true, 'moyenne_brute' => $m];

        $this->assertSame(2, $calcul->numeroSemestreApparie(1));
        $this->assertSame(5, $calcul->numeroSemestreApparie(6));

        $this->assertTrue($calcul->compensationPossible(11.0, [$module(11)], 9.0, [$module(9)]));
        $this->assertFalse($calcul->compensationPossible(11.0, [$module(11)], 8.9, [$module(8.9)]), 'moyenne annuelle < 10');
        $this->assertFalse($calcul->compensationPossible(14.0, [$module(14)], 8.0, [$module(4.5)]), 'module sous 5');
        $this->assertFalse($calcul->compensationPossible(12.0, [$module(12)], null, []), 'semestre incomplet');
    }
}
