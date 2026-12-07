<?php

namespace Tests\Unit;

use App\Models\AnneeUniversitaire;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use App\Models\Semestre;
use App\Models\User;
use App\Services\CalculMoyenneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalculMoyenneServiceTest extends TestCase
{
    use RefreshDatabase;

    protected CalculMoyenneService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->service = app(CalculMoyenneService::class);
    }

    public function test_les_mentions_sont_conformes_aux_seuils(): void
    {
        $this->assertSame('Très bien', $this->service->mention(16));
        $this->assertSame('Bien', $this->service->mention(14));
        $this->assertSame('Assez bien', $this->service->mention(12));
        $this->assertSame('Passable', $this->service->mention(10));
        $this->assertSame('Aucune mention', $this->service->mention(9.99));
        $this->assertSame('Aucune mention', $this->service->mention(null));
    }

    public function test_les_decisions_sont_conformes_aux_seuils(): void
    {
        $this->assertSame('admis', $this->service->decisionProposee(10));
        $this->assertSame('rattrapage', $this->service->decisionProposee(8));
        $this->assertSame('ajourne', $this->service->decisionProposee(7.99));
        $this->assertSame('incomplet', $this->service->decisionProposee(null));

        $moduleEchoue = [['complet' => true, 'moyenne_brute' => 4.0]];
        $this->assertSame('rattrapage', $this->service->decisionProposee(11, $moduleEchoue));
        $this->assertSame('ajourne', $this->service->decisionProposee(7, $moduleEchoue));
    }

    public function test_une_meilleure_note_de_rattrapage_remplace_la_note_normale(): void
    {
        [$etudiant, $module, $annee] = $this->scenarioRattrapage(normale: 6, devoir: 9);
        $this->noteRattrapage($etudiant, $module, ['valeur' => 18]);

        // Le rattrapage remplace l'examen normal (coef. 2) mais pas le devoir (coef. 1).
        $this->assertEqualsWithDelta((9 * 1 + 18 * 2) / 3, $this->service->moyenneModule($etudiant, $module, $annee), 0.01);
    }

    public function test_un_rattrapage_plus_faible_ne_fait_pas_baisser_la_note(): void
    {
        [$etudiant, $module, $annee] = $this->scenarioRattrapage(normale: 9, devoir: 9);
        $this->noteRattrapage($etudiant, $module, ['valeur' => 4]);

        $this->assertEqualsWithDelta(9.0, $this->service->moyenneModule($etudiant, $module, $annee), 0.01);
    }

    public function test_la_politique_remplace_retient_la_note_de_rattrapage_meme_plus_faible(): void
    {
        config(['academique.rattrapage.politique' => 'remplace']);
        [$etudiant, $module, $annee] = $this->scenarioRattrapage(normale: 9, devoir: 9);
        $this->noteRattrapage($etudiant, $module, ['valeur' => 4]);

        $this->assertEqualsWithDelta((9 * 1 + 4 * 2) / 3, $this->service->moyenneModule($etudiant, $module, $annee), 0.01);
    }

    public function test_un_etudiant_sans_note_de_rattrapage_garde_sa_note_normale(): void
    {
        // Régression : l'existence d'un rattrapage rendait « incomplets » les
        // étudiants qui avaient déjà validé le module et ne l'ont pas passé.
        [$etudiant, $module, $annee] = $this->scenarioRattrapage(normale: 15, devoir: 12);

        $this->assertEqualsWithDelta((12 * 1 + 15 * 2) / 3, $this->service->moyenneModule($etudiant, $module, $annee), 0.01);
    }

    public function test_une_absence_au_rattrapage_conserve_la_note_normale(): void
    {
        // Régression : l'enseignant marque « absent » les étudiants non concernés ;
        // cette absence (0/20) écrasait leur note normale.
        [$etudiant, $module, $annee] = $this->scenarioRattrapage(normale: 15, devoir: 12);
        $this->noteRattrapage($etudiant, $module, ['valeur' => null, 'absence' => true]);

        $this->assertEqualsWithDelta((12 * 1 + 15 * 2) / 3, $this->service->moyenneModule($etudiant, $module, $annee), 0.01);
    }

    public function test_un_rattrapage_saisi_mais_non_valide_rend_le_module_incomplet(): void
    {
        [$etudiant, $module, $annee] = $this->scenarioRattrapage(normale: 6, devoir: 9);
        $this->noteRattrapage($etudiant, $module, ['valeur' => 14, 'statut' => 'brouillon', 'validated_at' => null, 'validated_by' => null]);

        $this->assertNull($this->service->moyenneModule($etudiant, $module, $annee));
    }

    /**
     * Module M101 de l'étudiant de démonstration : devoir (coef. 1) et examen
     * normal (coef. 2) validés, examen de rattrapage passé et sans note.
     */
    private function scenarioRattrapage(float $normale, float $devoir): array
    {
        $etudiant = Etudiant::whereHas('user', fn ($q) => $q->where('email', 'etudiant@example.com'))->firstOrFail();
        $module = Module::where('code', 'M101')->firstOrFail();
        $annee = AnneeUniversitaire::where('is_active', true)->firstOrFail();
        $examens = Examen::whereHas('affectation', fn ($q) => $q->where('module_id', $module->id))->get();

        $rattrapage = $examens->where('session', 'rattrapage')->firstOrFail();
        $examenNormal = $examens->where('session', 'normale')->where('type', $rattrapage->type)->firstOrFail();
        $examenDevoir = $examens->where('session', 'normale')->where('type', 'devoir')->firstOrFail();

        // On isole le scénario : seuls ces trois examens, tous passés. Les notes
        // des autres examens sont supprimées d'abord (clé étrangère RESTRICT).
        $autres = $examens->pluck('id')->diff([$rattrapage->id, $examenNormal->id, $examenDevoir->id]);
        Note::whereIn('examen_id', $autres)->delete();
        Examen::whereIn('id', $autres)->delete();
        Examen::whereIn('id', [$rattrapage->id, $examenNormal->id, $examenDevoir->id])
            ->update(['statut' => 'termine', 'date_examen' => now()->subDay()]);
        $examenNormal->update(['coefficient' => 2]);
        $examenDevoir->update(['coefficient' => 1]);
        Note::where('etudiant_id', $etudiant->id)->where('examen_id', $rattrapage->id)->delete();

        $this->noteValidee($etudiant, $examenNormal, ['valeur' => $normale]);
        $this->noteValidee($etudiant, $examenDevoir, ['valeur' => $devoir]);

        return [$etudiant, $module, $annee];
    }

    private function noteRattrapage(Etudiant $etudiant, Module $module, array $attributs): void
    {
        $rattrapage = Examen::whereHas('affectation', fn ($q) => $q->where('module_id', $module->id))
            ->where('session', 'rattrapage')->firstOrFail();

        $this->noteValidee($etudiant, $rattrapage, $attributs);
    }

    private function noteValidee(Etudiant $etudiant, Examen $examen, array $attributs): void
    {
        $admin = User::where('role', 'administrateur')->firstOrFail();

        Note::updateOrCreate(['etudiant_id' => $etudiant->id, 'examen_id' => $examen->id], $attributs + [
            'absence' => false, 'statut' => 'valide', 'validated_by' => $admin->id, 'validated_at' => now(),
        ]);
    }

    public function test_une_note_manquante_rend_le_semestre_incomplet(): void
    {
        $etudiant = Etudiant::where('matricule', 'ENF-2026-021')->firstOrFail();
        $inscription = $etudiant->inscriptions()->firstOrFail();

        $this->assertNull($this->service->moyenneSemestre(
            $etudiant,
            $inscription->filiere,
            $inscription->semestre,
            $inscription->anneeUniversitaire
        ));
    }

    public function test_une_absence_validee_compte_zero_sans_etre_confondue_avec_une_note_manquante(): void
    {
        $etudiant = Etudiant::where('matricule', 'ENF-2026-017')->firstOrFail();
        $module = Module::where('code', 'R101')->firstOrFail();
        $annee = AnneeUniversitaire::where('is_active', true)->firstOrFail();
        $admin = User::where('role', 'administrateur')->firstOrFail();

        $notes = Note::where('etudiant_id', $etudiant->id)
            ->whereIn('examen_id', Examen::whereHas('affectation', fn ($q) => $q->where('module_id', $module->id))->pluck('id'))
            ->where('statut', 'termine')
            ->get();

        $devoir = Examen::whereHas('affectation', fn ($q) => $q->where('module_id', $module->id))
            ->where('type', 'devoir')->where('statut', 'termine')->firstOrFail();
        $examen = Examen::whereHas('affectation', fn ($q) => $q->where('module_id', $module->id))
            ->where('type', 'examen')->where('statut', 'termine')->firstOrFail();

        Note::updateOrCreate(['etudiant_id' => $etudiant->id, 'examen_id' => $devoir->id], [
            'valeur' => null, 'absence' => true, 'statut' => 'valide', 'validated_by' => $admin->id, 'validated_at' => now(),
        ]);
        Note::updateOrCreate(['etudiant_id' => $etudiant->id, 'examen_id' => $examen->id], [
            'valeur' => 12, 'absence' => false, 'statut' => 'valide', 'validated_by' => $admin->id, 'validated_at' => now(),
        ]);

        // (0 × 1 + 12 × 2) / 3 = 8
        $this->assertEqualsWithDelta(8.0, $this->service->moyenneModule($etudiant, $module, $annee), 0.01);
        unset($notes);
    }
}
