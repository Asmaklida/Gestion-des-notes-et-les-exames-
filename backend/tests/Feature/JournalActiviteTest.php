<?php

namespace Tests\Feature;

use App\Models\Deliberation;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\JournalActivite;
use App\Models\Note;
use App\Models\SessionDeliberation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class JournalActiviteTest extends TestCase
{
    use RefreshDatabase;

    private Examen $examen;

    private Etudiant $etudiant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $enseignant = User::where('email', 'enseignant@example.com')->firstOrFail()->enseignant;
        $this->examen = Examen::whereHas('affectation', fn ($q) => $q->where('enseignant_id', $enseignant->id))
            ->where('statut', 'programme')->firstOrFail();
        $this->etudiant = Etudiant::whereHas('user', fn ($q) => $q->where('email', 'etudiant@example.com'))->firstOrFail();
    }

    private function connexion(string $email): string
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
    }

    private function derniere(string $action): JournalActivite
    {
        return JournalActivite::where('action', $action)->latest('id')->firstOrFail();
    }

    public function test_la_saisie_puis_la_correction_d_une_note_sont_tracees_avec_avant_et_apres(): void
    {
        $jeton = $this->connexion('enseignant@example.com');
        $envoyer = fn ($valeur, $validation = false) => $this->withToken($jeton)->postJson('/api/notes', [
            'examen_id' => $this->examen->id,
            'validation' => $validation,
            'notes' => [['etudiant_id' => $this->etudiant->id, 'valeur' => $valeur]],
        ])->assertOk();

        $envoyer(12);
        $entree = $this->derniere('notes.brouillon');
        $this->assertSame('Karim Benali', $entree->auteur);
        $this->assertSame('enseignant', $entree->role);
        $this->assertSame('notes', $entree->categorie);
        // MySQL réordonne les clés des colonnes JSON : on compare sans tenir compte de l'ordre.
        $this->assertEquals([['etudiant' => $this->etudiant->nom_complet, 'matricule' => $this->etudiant->matricule, 'avant' => null, 'apres' => '12.00']], $entree->details['modifications']);

        $envoyer(14.5, true);
        $entree = $this->derniere('notes.validees');
        $this->assertStringContainsString('1 note(s) modifiée(s)', $entree->description);
        $this->assertSame('12.00', $entree->details['modifications'][0]['avant']);
        $this->assertSame('14.50', $entree->details['modifications'][0]['apres']);
        $this->assertSame(Examen::class, $entree->sujet_type);
        $this->assertSame($this->examen->id, $entree->sujet_id);
    }

    public function test_la_modification_d_une_note_validee_par_l_administrateur_est_tracee(): void
    {
        // Une note d'un semestre non publié : après publication, seule une réclamation peut la changer.
        $note = Note::where('statut', 'valide')->whereNotNull('valeur')
            ->whereHas('examen.affectation.module.filiere', fn ($q) => $q->where('code', 'ID'))
            ->with('etudiant.user')->firstOrFail();
        $avant = number_format((float) $note->valeur, 2);

        $this->withToken($this->connexion('admin@example.com'))
            ->putJson('/api/notes/'.$note->id, ['valeur' => 3, 'motif' => 'Erreur de report'])->assertOk();

        $entree = $this->derniere('note.modifiee');
        $this->assertSame('administrateur', $entree->role);
        $this->assertStringContainsString($note->etudiant->nom_complet.' : '.$avant.' → 3.00', $entree->description);
        $this->assertStringContainsString('(note déjà validée)', $entree->description);
    }

    public function test_une_decision_modifiee_par_le_jury_garde_la_justification(): void
    {
        $deliberation = Deliberation::with('etudiant.user')
            ->whereHas('session', fn ($q) => $q->where('statut', 'en_cours'))
            ->whereNull('validated_at')
            ->whereIn('decision_proposee', ['admis', 'ajourne', 'rattrapage'])
            ->firstOrFail();
        $autre = $deliberation->decision_proposee === 'admis' ? 'ajourne' : 'admis';

        $this->withToken($this->connexion('jury@example.com'))
            ->putJson('/api/deliberations/'.$deliberation->id, [
                'decision_finale' => $autre,
                'justification' => 'Assiduité exemplaire.',
            ])->assertOk();

        $entree = $this->derniere('decision.modifiee');
        $this->assertSame('jury', $entree->role);
        $this->assertSame('deliberations', $entree->categorie);
        $this->assertStringContainsString('Décision de '.$deliberation->etudiant->nom_complet, $entree->description);
        $this->assertSame($autre, $entree->details['apres']);
        $this->assertSame('Assiduité exemplaire.', $entree->details['justification']);
    }

    public function test_la_publication_est_tracee(): void
    {
        // Session Gestion des Entreprises complétée par le jeu de la soutenance.
        $this->seed(\Database\Seeders\DemoSoutenanceSeeder::class);
        $session = SessionDeliberation::whereHas('filiere', fn ($q) => $q->where('code', 'GE'))->firstOrFail();
        $jeton = $this->connexion('admin@example.com');

        $this->withToken($jeton)->postJson('/api/sessions-deliberation/'.$session->id.'/preparer')->assertOk();
        $this->withToken($jeton)->postJson('/api/sessions-deliberation/'.$session->id.'/valider')->assertOk();
        $this->withToken($jeton)->postJson('/api/sessions-deliberation/'.$session->id.'/publier')->assertOk();

        $this->assertStringContainsString('Gestion des Entreprises', $this->derniere('session.preparee')->description);
        $this->assertStringContainsString('décision(s) validée(s) en lot', $this->derniere('session.validee')->description);
        $publiee = $this->derniere('session.publiee');
        $this->assertSame('administrateur', $publiee->role);
        $this->assertSame(SessionDeliberation::class, $publiee->sujet_type);
        $this->assertSame($session->id, $publiee->sujet_id);
    }

    public function test_seul_l_administrateur_consulte_le_journal_et_les_filtres_fonctionnent(): void
    {
        // Jetons d'abord : le garde d'authentification garde l'utilisateur entre deux requêtes.
        $jetons = array_map(fn ($e) => $this->connexion($e.'@example.com'), ['enseignant', 'jury', 'admin']);
        [$enseignant, $jury, $admin] = $jetons;
        foreach ([$enseignant, $jury] as $jeton) {
            $this->app['auth']->forgetGuards();
            $this->withToken($jeton)->getJson('/api/journal')->assertForbidden();
        }
        $this->app['auth']->forgetGuards();
        // Le jeu de démonstration remplit déjà le journal (saisies des enseignants, publications).
        $tout = $this->withToken($admin)->getJson('/api/journal?per_page=100')->assertOk()->json('data');
        $this->assertGreaterThan(0, $tout['total']);
        $this->assertSame(['id', 'date', 'auteur', 'role', 'categorie', 'action', 'libelle', 'description', 'details', 'ip'], array_keys($tout['data'][0]));

        $notes = $this->withToken($admin)->getJson('/api/journal?categorie=notes&per_page=100')->json('data.data');
        $this->assertNotEmpty($notes);
        $this->assertSame(['notes'], array_values(array_unique(array_column($notes, 'categorie'))));

        $recherche = $this->withToken($admin)->getJson('/api/journal?q=Programmation&per_page=100')->json('data.data');
        $this->assertNotEmpty($recherche);
        foreach ($recherche as $ligne) {
            $this->assertStringContainsString('Programmation', $ligne['description']);
        }

        $this->withToken($admin)->getJson('/api/journal?categorie=inconnue')->assertUnprocessable();
        $this->withToken($admin)->getJson('/api/journal/actions')->assertOk()->assertJsonFragment(['value' => 'decision.modifiee']);
    }

    public function test_une_entree_ne_peut_etre_ni_modifiee_ni_supprimee(): void
    {
        $entree = JournalActivite::firstOrFail();

        try {
            $entree->update(['description' => 'falsifiée']);
            $this->fail('La modification aurait dû être refusée.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $entree->delete();
    }

    public function test_desactiver_un_compte_est_trace(): void
    {
        $cible = User::where('email', 'etudiant37@example.com')->firstOrFail();

        $this->withToken($this->connexion('admin@example.com'))
            ->postJson('/api/utilisateurs/'.$cible->id.'/toggle-active')->assertOk();

        $entree = $this->derniere('compte.desactive');
        $this->assertStringContainsString($cible->nom_complet, $entree->description);
        $this->assertSame('comptes', $entree->categorie);
    }
}
