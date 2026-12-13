<?php

namespace Tests\Feature;

use App\Models\Deliberation;
use App\Models\Etudiant;
use App\Models\JournalActivite;
use App\Models\Note;
use App\Models\Reclamation;
use App\Models\SessionDeliberation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReclamationsTest extends TestCase
{
    use RefreshDatabase;

    private SessionDeliberation $sessionDD;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->sessionDD = SessionDeliberation::where('statut', 'publie')
            ->whereHas('filiere', fn ($q) => $q->where('code', 'DD'))->firstOrFail();
    }

    private function connexion(string $email): string
    {
        $jeton = $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
        // Le garde d'authentification garde l'utilisateur précédent entre deux requêtes.
        $this->app['auth']->forgetGuards();

        return $jeton;
    }

    /** Note validée de l'étudiant sur l'examen normal de M101 (enseignant : Karim Benali). */
    private function noteM101(string $matricule): Note
    {
        $etudiant = Etudiant::where('matricule', $matricule)->firstOrFail();

        return Note::where('etudiant_id', $etudiant->id)->where('statut', 'valide')
            ->whereHas('examen', fn ($q) => $q->where('session', 'normale')->where('type', 'examen')
                ->whereHas('affectation.module', fn ($m) => $m->where('code', 'M101')))
            ->firstOrFail();
    }

    private function deposer(string $email, Note $note, string $motif = 'Je pense qu’une question n’a pas été comptée dans ma copie.')
    {
        return $this->withToken($this->connexion($email))->postJson('/api/reclamations', ['note_id' => $note->id, 'motif' => $motif]);
    }

    public function test_l_etudiant_depose_une_reclamation_et_l_enseignant_est_prevenu(): void
    {
        $note = $this->noteM101('ENF-2026-001');

        $this->deposer('etudiant@example.com', $note)->assertCreated()
            ->assertJsonPath('data.statut', 'en_attente')
            ->assertJsonPath('data.module', 'Programmation Web');

        $karim = User::where('email', 'enseignant@example.com')->firstOrFail();
        $this->assertTrue($karim->notifications->contains(fn ($n) => ($n->data['titre'] ?? null) === 'Nouvelle réclamation'));
        $this->assertSame(1, JournalActivite::where('action', 'reclamation.deposee')->count());

        // Une seule réclamation par note.
        $this->app['auth']->forgetGuards();
        $this->deposer('etudiant@example.com', $note)->assertUnprocessable()->assertJsonValidationErrors('note_id');
    }

    public function test_une_reclamation_est_refusee_hors_delai_ou_sur_la_note_d_un_autre(): void
    {
        $this->deposer('etudiant@example.com', $this->noteM101('ENF-2026-002'))->assertUnprocessable();

        $this->app['auth']->forgetGuards();
        $this->deposer('etudiant@example.com', $this->noteM101('ENF-2026-001'), 'trop court')
            ->assertUnprocessable()->assertJsonValidationErrors('motif');

        $this->travelTo($this->sessionDD->published_at->copy()->addDays(config('academique.reclamations.delai_jours') + 1));
        $this->app['auth']->forgetGuards();
        $this->deposer('etudiant@example.com', $this->noteM101('ENF-2026-001'))
            ->assertUnprocessable()
            ->assertJsonPath('errors.note_id.0', fn ($m) => str_contains($m, 'délai de réclamation est dépassé'));
    }

    public function test_seul_l_enseignant_du_module_ou_l_administration_traite(): void
    {
        $this->deposer('etudiant@example.com', $this->noteM101('ENF-2026-001'))->assertCreated();
        $reclamation = Reclamation::firstOrFail();

        // Jetons d'abord : le garde d'authentification garde l'utilisateur entre deux requêtes.
        [$autre, $etudiant] = [$this->connexion('enseignant2@example.com'), $this->connexion('etudiant@example.com')];
        foreach ([$autre, $etudiant] as $jeton) {
            $this->app['auth']->forgetGuards();
            $this->withToken($jeton)->postJson('/api/reclamations/'.$reclamation->id.'/traiter', [
                'decision' => 'rejetee', 'reponse' => 'Copie revue.',
            ])->assertForbidden();
        }

        // L'enseignant ne voit que les réclamations de ses examens.
        $this->app['auth']->forgetGuards();
        $this->withToken($autre)->getJson('/api/reclamations')->assertOk()->assertJsonPath('data.total', 0);
    }

    public function test_un_rejet_garde_la_note_et_previent_l_etudiant(): void
    {
        $note = $this->noteM101('ENF-2026-001');
        $this->deposer('etudiant@example.com', $note)->assertCreated();
        $this->app['auth']->forgetGuards();

        $this->withToken($this->connexion('enseignant@example.com'))
            ->postJson('/api/reclamations/'.Reclamation::firstOrFail()->id.'/traiter', [
                'decision' => 'rejetee', 'reponse' => 'Copie revue : le barème a bien été appliqué.',
            ])->assertOk()->assertJsonPath('data.statut', 'rejetee');

        $this->assertSame((float) $note->valeur, (float) $note->refresh()->valeur);
        $ayoub = User::where('email', 'etudiant@example.com')->firstOrFail();
        $this->assertTrue($ayoub->notifications->contains(fn ($n) => ($n->data['titre'] ?? null) === 'Réclamation rejetée'));
    }

    public function test_une_reclamation_acceptee_corrige_la_note_et_rectifie_le_resultat_publie(): void
    {
        $note = $this->noteM101('ENF-2026-007'); // Amine Haddad : 9,17, ajourné
        $amine = $note->etudiant()->with('user')->first();
        $deliberation = Deliberation::where('session_deliberation_id', $this->sessionDD->id)->where('etudiant_id', $amine->id)->firstOrFail();
        $avant = (float) $deliberation->moyenne_generale;

        $this->deposer($amine->user->email, $note)->assertCreated();
        $this->app['auth']->forgetGuards();

        $this->withToken($this->connexion('enseignant@example.com'))
            ->postJson('/api/reclamations/'.Reclamation::firstOrFail()->id.'/traiter', [
                'decision' => 'acceptee', 'reponse' => 'Exercice 3 oublié au report : note corrigée.', 'nouvelle_valeur' => 18,
            ])->assertOk()
            ->assertJsonPath('message', 'Note corrigée et résultat publié rectifié : l’étudiant et le jury sont prévenus.');

        $this->assertSame(18.0, (float) $note->refresh()->valeur);
        $this->assertSame('valide', $note->statut);

        $deliberation->refresh();
        $this->assertGreaterThan($avant, (float) $deliberation->moyenne_generale);
        // Décision non modifiée par le jury : elle suit le nouveau calcul.
        $this->assertSame($deliberation->decision_proposee, $deliberation->decision_finale);
        $this->assertSame($deliberation->decision_finale, $deliberation->resultat_snapshot['decision_publiee']);
        $rectification = $deliberation->resultat_snapshot['rectifications'][0];
        $this->assertEqualsWithDelta($avant, $rectification['ancienne_moyenne'], 0.01);
        $this->assertSame('ajourne', $rectification['ancienne_decision']);

        // Ce que voit l'étudiant : la nouvelle moyenne et la rectification.
        $this->app['auth']->forgetGuards();
        $this->withToken($this->connexion($amine->user->email))->getJson('/api/resultats/mes-resultats')
            ->assertOk()
            ->assertJsonPath('data.decision_finale', $deliberation->decision_finale)
            ->assertJsonCount(1, 'data.rectifications');

        $this->assertSame(1, JournalActivite::where('action', 'resultat.rectifie')->count());
        $fatima = User::where('email', 'jury@example.com')->firstOrFail();
        $this->assertTrue($fatima->notifications->contains(fn ($n) => ($n->data['titre'] ?? null) === 'Résultat rectifié'));
    }

    public function test_une_decision_modifiee_par_le_jury_est_conservee_apres_rectification(): void
    {
        $note = $this->noteM101('ENF-2026-006'); // Nora El Amrani : 6,17, ajournée
        $nora = $note->etudiant()->with('user')->first();
        $deliberation = Deliberation::where('session_deliberation_id', $this->sessionDD->id)->where('etudiant_id', $nora->id)->firstOrFail();
        $snapshot = $deliberation->resultat_snapshot;
        $snapshot['decision_publiee'] = 'rattrapage';
        $deliberation->update(['decision_finale' => 'rattrapage', 'observation' => 'Décision modifiée par le jury', 'justification' => 'Situation particulière.', 'resultat_snapshot' => $snapshot]);

        $this->deposer($nora->user->email, $note)->assertCreated();
        $this->app['auth']->forgetGuards();
        $this->withToken($this->connexion('admin@example.com'))
            ->postJson('/api/reclamations/'.Reclamation::firstOrFail()->id.'/traiter', [
                'decision' => 'acceptee', 'reponse' => 'Erreur de report corrigée.', 'nouvelle_valeur' => (float) $note->valeur + 1,
            ])->assertOk();

        $deliberation->refresh();
        $this->assertSame('rattrapage', $deliberation->decision_finale);
        $this->assertSame('rattrapage', $deliberation->resultat_snapshot['decision_publiee']);
    }

    public function test_une_note_corrigee_identique_est_refusee(): void
    {
        $note = $this->noteM101('ENF-2026-001');
        $this->deposer('etudiant@example.com', $note)->assertCreated();
        $this->app['auth']->forgetGuards();

        $this->withToken($this->connexion('enseignant@example.com'))
            ->postJson('/api/reclamations/'.Reclamation::firstOrFail()->id.'/traiter', [
                'decision' => 'acceptee', 'reponse' => 'Corrigée.', 'nouvelle_valeur' => (float) $note->valeur,
            ])->assertUnprocessable()->assertJsonValidationErrors('nouvelle_valeur');
    }
}
