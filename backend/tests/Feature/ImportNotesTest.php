<?php

namespace Tests\Feature;

use App\Models\Examen;
use App\Models\Note;
use App\Models\User;
use App\Services\ImportNotesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class ImportNotesTest extends TestCase
{
    use RefreshDatabase;

    protected Examen $examen;

    /** @var string[] matricules des étudiants de l'examen, dans l'ordre */
    protected array $matricules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $enseignant = User::where('email', 'enseignant@example.com')->firstOrFail()->enseignant;
        $this->examen = Examen::whereHas('affectation', fn ($q) => $q->where('enseignant_id', $enseignant->id))
            ->where('statut', 'programme')->firstOrFail();
        $this->matricules = app(ImportNotesService::class)->etudiantsDeLExamen($this->examen)
            ->pluck('matricule')->all();
    }

    public function test_le_modele_contient_les_etudiants_de_l_examen(): void
    {
        $reponse = $this->withToken($this->connexion('enseignant@example.com'))
            ->get("/api/examens/{$this->examen->id}/modele-notes")
            ->assertOk();

        $feuille = IOFactory::load($reponse->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();

        $this->assertSame(ImportNotesService::ENTETES, $feuille[0]);
        $this->assertCount(count($this->matricules) + 1, $feuille);
        $this->assertSame($this->matricules[0], $feuille[1][0]);
    }

    public function test_l_import_lit_les_notes_sans_les_enregistrer(): void
    {
        [$a, $b, $c, $d, $e] = array_slice($this->matricules, 0, 5);
        $fichier = $this->xlsx([
            ['Matricule', 'Nom', 'Prénom', 'Note /20', 'Absent (oui/non)', 'Commentaire'],
            [$a, '', '', 14.5, 'non', 'Très bien'],
            [strtolower($b), '', '', '12,75', '', ''],
            [$c, '', '', 'ABS', '', ''],
            [$d, '', '', null, 'oui', ''],
            [$e, '', '', null, 'non', ''],
            ['INCONNU-1', '', '', 10, 'non', ''],
            [$a, '', '', 11, 'non', ''],
            ['', '', '', '', '', ''],
        ]);
        $avant = Note::count();

        $reponse = $this->withToken($this->connexion('enseignant@example.com'))
            ->post("/api/examens/{$this->examen->id}/import-notes", ['fichier' => $fichier], ['Accept' => 'application/json'])
            ->assertOk();

        $notes = collect($reponse->json('data.notes'))->keyBy('matricule');
        $this->assertCount(4, $notes);
        $this->assertSame(14.5, $notes[$a]['valeur']);
        $this->assertSame('Très bien', $notes[$a]['commentaire']);
        $this->assertSame(12.75, $notes[$b]['valeur']);
        $this->assertTrue($notes[$c]['absence']);
        $this->assertNull($notes[$c]['valeur']);
        $this->assertTrue($notes[$d]['absence']);

        $erreurs = collect($reponse->json('data.erreurs'));
        $this->assertSame([7, 8], $erreurs->pluck('ligne')->all());
        $this->assertStringContainsString('INCONNU-1', $erreurs[0]['message']);
        $this->assertStringContainsString('déjà présent ligne 2', $erreurs[1]['message']);
        $this->assertCount(1, $reponse->json('data.ignorees'));

        $this->assertSame($avant, Note::count(), 'L’import ne doit rien enregistrer.');
    }

    public function test_les_notes_illisibles_ou_hors_echelle_sont_signalees(): void
    {
        [$a, $b, $c] = array_slice($this->matricules, 0, 3);
        $fichier = $this->xlsx([
            ['Matricule', 'Note'],
            [$a, 25],
            [$b, 'douze'],
            [$c, -1],
        ]);

        $reponse = $this->withToken($this->connexion('enseignant@example.com'))
            ->post("/api/examens/{$this->examen->id}/import-notes", ['fichier' => $fichier], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertCount(0, $reponse->json('data.notes'));
        $this->assertCount(3, $reponse->json('data.erreurs'));
        $this->assertStringContainsString('entre 0 et 20', $reponse->json('data.erreurs.0.message'));
    }

    public function test_une_note_deja_validee_est_ignoree_pour_l_enseignant(): void
    {
        $etudiant = app(ImportNotesService::class)->etudiantsDeLExamen($this->examen)->first();
        Note::create([
            'examen_id' => $this->examen->id, 'etudiant_id' => $etudiant->id, 'valeur' => 9,
            'absence' => false, 'statut' => 'valide', 'validated_at' => now(),
        ]);

        $reponse = $this->withToken($this->connexion('enseignant@example.com'))
            ->post("/api/examens/{$this->examen->id}/import-notes", [
                'fichier' => $this->xlsx([['Matricule', 'Note'], [$etudiant->matricule, 15]]),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertCount(0, $reponse->json('data.notes'));
        $this->assertStringContainsString('déjà validée', $reponse->json('data.ignorees.0.message'));
    }

    public function test_un_csv_au_point_virgule_d_excel_francais_est_accepte(): void
    {
        [$a, $b] = array_slice($this->matricules, 0, 2);
        $contenu = mb_convert_encoding("Matricule;Nom;Note /20;Absent (oui/non);Commentaire\r\n{$a};X;13,5;non;Très appliqué\r\n{$b};Y;;oui;\r\n", 'Windows-1252', 'UTF-8');

        $reponse = $this->withToken($this->connexion('enseignant@example.com'))
            ->post("/api/examens/{$this->examen->id}/import-notes", [
                'fichier' => UploadedFile::fake()->createWithContent('notes.csv', $contenu),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertSame(13.5, $reponse->json('data.notes.0.valeur'));
        $this->assertSame('Très appliqué', $reponse->json('data.notes.0.commentaire'));
        $this->assertTrue($reponse->json('data.notes.1.absence'));
    }

    public function test_un_fichier_sans_colonnes_reconnues_est_refuse(): void
    {
        $this->withToken($this->connexion('enseignant@example.com'))
            ->post("/api/examens/{$this->examen->id}/import-notes", [
                'fichier' => $this->xlsx([['Nom', 'Valeur'], ['Benali', 12]]),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fichier');
    }

    public function test_un_format_non_pris_en_charge_est_refuse(): void
    {
        $this->withToken($this->connexion('enseignant@example.com'))
            ->post("/api/examens/{$this->examen->id}/import-notes", [
                'fichier' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fichier');
    }

    public function test_seul_l_enseignant_de_l_examen_peut_importer(): void
    {
        $fichier = $this->xlsx([['Matricule', 'Note'], [$this->matricules[0], 12]]);

        $this->withToken($this->connexion('enseignant2@example.com'))
            ->post("/api/examens/{$this->examen->id}/import-notes", ['fichier' => $fichier], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('examen');

        $this->withToken($this->connexion('enseignant2@example.com'))
            ->getJson("/api/examens/{$this->examen->id}/modele-notes")
            ->assertUnprocessable();

        // Les tests gardent l'utilisateur authentifié entre deux requêtes : on
        // l'oublie juste avant d'utiliser le jeton de l'autre compte.
        $etudiant = $this->connexion('etudiant@example.com');
        $this->app['auth']->forgetGuards();

        $this->withToken($etudiant)
            ->post("/api/examens/{$this->examen->id}/import-notes", ['fichier' => $fichier], ['Accept' => 'application/json'])
            ->assertForbidden();
    }

    /** Fichier .xlsx construit à partir de lignes. */
    private function xlsx(array $lignes): UploadedFile
    {
        $classeur = new Spreadsheet();
        $classeur->getActiveSheet()->fromArray($lignes, null, 'A1', true);
        $chemin = tempnam(sys_get_temp_dir(), 'notes').'.xlsx';
        IOFactory::createWriter($classeur, 'Xlsx')->save($chemin);

        return new UploadedFile($chemin, 'notes.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function connexion(string $email): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
    }
}
