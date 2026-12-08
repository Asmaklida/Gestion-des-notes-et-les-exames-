<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\AnneeUniversitaire;
use App\Models\Deliberation;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use App\Models\SessionDeliberation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegressionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_une_mise_a_jour_avec_un_champ_unique_inchange_est_acceptee(): void
    {
        $admin = $this->connexion('admin@example.com');
        $filiere = Filiere::where('code', 'DD')->firstOrFail();
        $user = User::where('email', 'enseignant@example.com')->firstOrFail();

        $this->withToken($admin)->putJson('/api/filieres/'.$filiere->id, [
            'nom' => $filiere->nom,
            'code' => $filiere->code,
            'description' => $filiere->description,
        ])->assertOk();

        $this->withToken($admin)->putJson('/api/utilisateurs/'.$user->id, [
            'nom' => $user->nom,
            'prenom' => $user->prenom,
            'email' => $user->email,
            'role' => $user->role,
        ])->assertOk();
    }

    public function test_un_champ_unique_duplique_reste_refuse_en_mise_a_jour(): void
    {
        $admin = $this->connexion('admin@example.com');
        $filiere = Filiere::where('code', 'DD')->firstOrFail();
        $autre = Filiere::where('code', 'ID')->firstOrFail();

        $this->withToken($admin)->putJson('/api/filieres/'.$filiere->id, [
            'nom' => $filiere->nom,
            'code' => $autre->code,
            'description' => $filiere->description,
        ])->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_la_mise_a_jour_dun_etudiant_valide_email_et_matricule(): void
    {
        $admin = $this->connexion('admin@example.com');
        $etudiant = Etudiant::with('user')->where('matricule', 'ENF-2026-001')->firstOrFail();
        $autre = Etudiant::with('user')->where('matricule', 'ENF-2026-002')->firstOrFail();

        // Champs inchangés : l'e-mail ignore l'utilisateur lié, le matricule l'étudiant.
        $this->withToken($admin)->putJson('/api/etudiants/'.$etudiant->id, [
            'email' => $etudiant->user->email,
            'matricule' => $etudiant->matricule,
        ])->assertOk();

        $this->withToken($admin)->putJson('/api/etudiants/'.$etudiant->id, [
            'email' => $autre->user->email,
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->withToken($admin)->putJson('/api/etudiants/'.$etudiant->id, [
            'matricule' => $autre->matricule,
        ])->assertUnprocessable()->assertJsonValidationErrors('matricule');
    }

    public function test_la_mise_a_jour_dun_enseignant_modifie_nom_prenom_et_email(): void
    {
        $admin = $this->connexion('admin@example.com');
        $enseignant = Enseignant::with('user')
            ->whereHas('user', fn ($q) => $q->where('email', 'enseignant@example.com'))
            ->firstOrFail();

        $this->withToken($admin)->putJson('/api/enseignants/'.$enseignant->id, [
            'nom' => 'NouveauNom',
            'prenom' => 'NouveauPrenom',
            'email' => 'nouvel.enseignant@example.com',
        ])->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $enseignant->user_id,
            'nom' => 'NouveauNom',
            'prenom' => 'NouveauPrenom',
            'email' => 'nouvel.enseignant@example.com',
        ]);
    }

    public function test_les_resultats_publies_restent_figes_malgre_une_modification_de_note(): void
    {
        $etudiant = Etudiant::whereHas('user', fn ($q) => $q->where('email', 'etudiant@example.com'))->firstOrFail();
        $session = SessionDeliberation::where('statut', 'publie')->firstOrFail();
        $deliberation = $session->deliberations()->where('etudiant_id', $etudiant->id)->firstOrFail();
        $snapshot = $deliberation->resultat_snapshot;

        $this->assertNotNull($snapshot['moyenne_generale'] ?? null);

        $note = Note::where('etudiant_id', $etudiant->id)
            ->where('statut', 'valide')
            ->whereNotNull('valeur')
            ->firstOrFail();
        $note->update(['valeur' => 0]);

        $donnees = $this->withToken($this->connexion('etudiant@example.com'))
            ->getJson('/api/resultats/mes-resultats')
            ->assertOk()
            ->json('data.donnees');

        $this->assertSame((float) $snapshot['moyenne_generale'], (float) $donnees['moyenne_generale']);
        $this->assertSame($snapshot['mention'], $donnees['mention']);
        $this->assertCount(count($snapshot['modules']), $donnees['modules']);
    }

    public function test_un_etudiant_ne_peut_pas_ouvrir_une_note_non_publiee(): void
    {
        $etudiant = Etudiant::whereHas('user', fn ($q) => $q->where('email', 'etudiant@example.com'))->firstOrFail();
        $annee = AnneeUniversitaire::where('is_active', true)->firstOrFail();
        $moduleS2 = Module::where('code', 'M201')->firstOrFail();
        $affectation = $moduleS2->affectations()->where('annee_universitaire_id', $annee->id)->firstOrFail();
        $examen = Examen::create([
            'affectation_id' => $affectation->id,
            'date_examen' => '2026-11-02',
            'heure_debut' => '09:00',
            'duree' => 120,
            'salle' => 'X102',
            'type' => 'examen',
            'session' => 'normale',
            'coefficient' => 1,
            'statut' => 'termine',
        ]);
        $note = Note::create([
            'etudiant_id' => $etudiant->id,
            'examen_id' => $examen->id,
            'valeur' => 12,
            'absence' => false,
            'statut' => 'brouillon',
        ]);

        $this->withToken($this->connexion('etudiant@example.com'))
            ->getJson('/api/notes/'.$note->id)
            ->assertForbidden();
    }

    public function test_un_jury_ne_voit_pas_les_examens_hors_de_ses_sessions(): void
    {
        $examens = collect($this->withToken($this->connexion('jury3@example.com'))
            ->getJson('/api/examens?per_page=100')
            ->assertOk()
            ->json('data.data'));

        $this->assertNotEmpty($examens);

        $filieres = Examen::whereIn('id', $examens->pluck('id'))
            ->with('affectation.module.filiere')
            ->get()
            ->map(fn (Examen $examen) => $examen->affectation->module->filiere->code)
            ->unique()
            ->values()
            ->all();

        $this->assertSame(['DD'], $filieres);

        $examenHorsSession = Examen::whereHas('affectation.module', function ($q) {
            $q->where('filiere_id', Filiere::where('code', 'ID')->value('id'));
        })->firstOrFail();

        $this->withToken($this->connexion('jury3@example.com'))
            ->getJson('/api/examens/'.$examenHorsSession->id)
            ->assertForbidden();

        $this->withToken($this->connexion('jury3@example.com'))
            ->getJson('/api/examens/'.$examenHorsSession->id.'/etudiants')
            ->assertForbidden();
    }

    public function test_un_jury_ne_peut_pas_acceder_aux_sessions_dont_il_n_est_pas_membre(): void
    {
        $jury = User::where('email', 'jury3@example.com')->firstOrFail();
        $session = SessionDeliberation::whereHas('filiere', fn ($q) => $q->where('code', 'ID'))
            ->where('statut', 'en_cours')
            ->firstOrFail();

        $this->assertFalse($session->membres()->where('users.id', $jury->id)->exists());

        $jeton = $this->connexion('jury3@example.com');

        $this->withToken($jeton)->getJson('/api/sessions-deliberation/'.$session->id)->assertForbidden();
        $this->withToken($jeton)->getJson('/api/sessions-deliberation/'.$session->id.'/resultats')->assertForbidden();
        $this->withToken($jeton)->getJson('/api/exports/proces-verbal/'.$session->id)->assertForbidden();
        $this->withToken($jeton)->postJson('/api/sessions-deliberation/'.$session->id.'/preparer')->assertForbidden();
        $this->withToken($jeton)->postJson('/api/sessions-deliberation/'.$session->id.'/valider')->assertForbidden();
        $this->withToken($jeton)->putJson('/api/sessions-deliberation/'.$session->id, [
            'filiere_id' => $session->filiere_id,
            'semestre_id' => $session->semestre_id,
            'annee_universitaire_id' => $session->annee_universitaire_id,
            'date_deliberation' => '2026-12-20',
        ])->assertForbidden();
        $this->withToken($jeton)->deleteJson('/api/sessions-deliberation/'.$session->id)->assertForbidden();
    }

    public function test_un_jury_membre_dune_session_ne_peut_pas_etre_supprime(): void
    {
        $jury = User::where('email', 'jury@example.com')->firstOrFail();

        $this->withToken($this->connexion('admin@example.com'))
            ->deleteJson('/api/jurys/'.$jury->id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('users', ['id' => $jury->id]);
    }

    public function test_un_jury_ne_voit_que_les_notes_de_ses_sessions(): void
    {
        $totalJury = $this->withToken($this->connexion('jury3@example.com'))
            ->getJson('/api/notes?per_page=100')
            ->assertOk()
            ->json('data.total');

        $notes = $this->withToken($this->connexion('jury3@example.com'))
            ->getJson('/api/notes?per_page=100')
            ->json('data.data');

        $this->assertGreaterThan(0, $totalJury);
        $this->assertNotEmpty($notes);

        $filieres = Note::whereIn('id', collect($notes)->pluck('id'))
            ->with('examen.affectation.module.filiere')
            ->get()
            ->map(fn (Note $note) => $note->examen->affectation->module->filiere->code)
            ->unique()
            ->values()
            ->all();

        $this->assertSame(['DD'], $filieres);

        $totalAdmin = $this->withToken($this->connexion('admin@example.com'))
            ->getJson('/api/notes?per_page=100')
            ->json('data.total');

        $this->assertLessThan($totalAdmin, $totalJury);
        $this->assertSame(Note::count(), $totalAdmin);
    }

    public function test_un_etudiant_ne_voit_pas_les_notes_hors_de_sa_session_publiee(): void
    {
        $etudiant = Etudiant::whereHas('user', fn ($q) => $q->where('email', 'etudiant@example.com'))->firstOrFail();
        $annee = AnneeUniversitaire::where('is_active', true)->firstOrFail();
        $moduleS2 = Module::where('code', 'M201')->firstOrFail(); // DD, semestre 2
        $affectation = $moduleS2->affectations()->where('annee_universitaire_id', $annee->id)->firstOrFail();

        $examen = Examen::create([
            'affectation_id' => $affectation->id,
            'date_examen' => '2026-11-01',
            'heure_debut' => '09:00',
            'duree' => 120,
            'salle' => 'X101',
            'type' => 'examen',
            'session' => 'normale',
            'coefficient' => 1,
            'statut' => 'termine',
        ]);

        $note = Note::create([
            'etudiant_id' => $etudiant->id,
            'examen_id' => $examen->id,
            'valeur' => 15,
            'absence' => false,
            'statut' => 'valide',
            'validated_at' => now(),
        ]);

        $ids = collect($this->withToken($this->connexion('etudiant@example.com'))
            ->getJson('/api/notes?per_page=100')
            ->assertOk()
            ->json('data.data'))->pluck('id');

        $this->assertFalse($ids->contains($note->id));
    }

    public function test_un_etudiant_ne_voit_pas_les_examens_dune_autre_annee(): void
    {
        $autreAnnee = AnneeUniversitaire::create([
            'libelle' => '2027-2028',
            'date_debut' => '2027-09-01',
            'date_fin' => '2028-08-31',
            'is_active' => false,
        ]);
        $module = Module::where('code', 'M101')->firstOrFail();
        $affectation = Affectation::create([
            'enseignant_id' => Enseignant::firstOrFail()->id,
            'module_id' => $module->id,
            'annee_universitaire_id' => $autreAnnee->id,
        ]);
        $examen = Examen::create([
            'affectation_id' => $affectation->id,
            'date_examen' => '2028-01-10',
            'heure_debut' => '09:00',
            'duree' => 120,
            'salle' => 'Z101',
            'type' => 'examen',
            'session' => 'normale',
            'coefficient' => 1,
            'statut' => 'programme',
        ]);

        $jeton = $this->connexion('etudiant@example.com');

        $ids = collect($this->withToken($jeton)
            ->getJson('/api/examens?per_page=100')
            ->assertOk()
            ->json('data.data'))->pluck('id');

        $this->assertFalse($ids->contains($examen->id));

        $this->withToken($jeton)->getJson('/api/examens/'.$examen->id)->assertForbidden();
    }

    public function test_le_tableau_de_bord_jury_ne_confond_pas_zero_et_resultat_incomplet(): void
    {
        $user = User::where('email', 'jury@example.com')->firstOrFail();
        $sessionIds = SessionDeliberation::whereHas('membres', fn ($q) => $q->where('users.id', $user->id))->pluck('id');

        $cible = Deliberation::whereIn('session_deliberation_id', $sessionIds)
            ->whereNotNull('moyenne_generale')
            ->firstOrFail();
        $cible->update(['moyenne_generale' => 0]);

        $attendus = Deliberation::whereIn('session_deliberation_id', $sessionIds)
            ->get()
            ->filter(fn (Deliberation $deliberation) => $deliberation->moyenne_generale === null)
            ->count();

        $this->withToken($this->connexion('jury@example.com'))
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.statistiques.resultats_incomplets', $attendus);
    }

    public function test_une_requete_invalide_ne_desactive_pas_lannee_active(): void
    {
        $annee = AnneeUniversitaire::where('is_active', true)->firstOrFail();

        $this->withToken($this->connexion('admin@example.com'))
            ->postJson('/api/annees-universitaires', ['is_active' => true])
            ->assertUnprocessable();

        $this->assertTrue((bool) $annee->fresh()->is_active);
        $this->assertSame(1, AnneeUniversitaire::where('is_active', true)->count());
    }

    public function test_activer_une_annee_desactive_les_autres_sans_se_desactiver(): void
    {
        $admin = $this->connexion('admin@example.com');
        $active = AnneeUniversitaire::where('is_active', true)->firstOrFail();
        $autre = AnneeUniversitaire::create([
            'libelle' => '2025-2026',
            'date_debut' => '2025-09-01',
            'date_fin' => '2026-08-31',
            'is_active' => false,
        ]);

        $this->withToken($admin)->putJson('/api/annees-universitaires/'.$autre->id, [
            'libelle' => $autre->libelle,
            'date_debut' => '2025-09-01',
            'date_fin' => '2026-08-31',
            'is_active' => true,
        ])->assertOk();

        $this->assertTrue((bool) $autre->fresh()->is_active);
        $this->assertFalse((bool) $active->fresh()->is_active);
    }

    public function test_le_jury_peut_lister_les_membres_pour_composer_une_session(): void
    {
        $this->withToken($this->connexion('jury@example.com'))->getJson('/api/jurys?per_page=100')
            ->assertOk()->assertJsonFragment(['email' => 'jury2@example.com']);
        $this->app['auth']->forgetGuards();
        // La gestion des comptes jury reste réservée à l'administration.
        $this->withToken($this->connexion('jury2@example.com'))->postJson('/api/jurys', [])->assertForbidden();
    }

    public function test_tableaux_de_bord_heure_progression_enseignant_et_dates_en_francais(): void
    {
        $enseignant = $this->withToken($this->connexion('enseignant@example.com'))->getJson('/api/dashboard')->assertOk();
        $this->assertNotEmpty($enseignant->json('data.graphiques.progression_saisie'));
        $heure = $enseignant->json('data.examens_a_venir.0.heure_debut');
        $this->assertTrue($heure === null || preg_match('/^\d{2}:\d{2}$/', $heure) === 1, "heure « {$heure} »");

        $this->app['auth']->forgetGuards();
        $admin = $this->withToken($this->connexion('admin@example.com'))->getJson('/api/dashboard')->assertOk();
        $this->assertStringStartsWith('il y a', $admin->json('data.activites_recentes.0.date'));
    }

    public function test_un_recalcul_ne_defait_pas_une_decision_modifiee_par_le_jury(): void
    {
        // Session ID en cours : décisions préparées mais pas encore validées.
        $session = SessionDeliberation::whereHas('filiere', fn ($q) => $q->where('code', 'ID'))->firstOrFail();
        $deliberation = Deliberation::where('session_deliberation_id', $session->id)
            ->whereNotNull('moyenne_generale')->whereNull('validated_at')->firstOrFail();
        $autre = $deliberation->decision_proposee === 'admis' ? 'ajourne' : 'admis';

        $this->withToken($this->connexion('jury@example.com'))->putJson('/api/deliberations/'.$deliberation->id, [
            'decision_finale' => $autre, 'justification' => 'Assiduité exemplaire, progression constatée.',
        ])->assertOk();

        // Une note validée plus tard relance la préparation de la session.
        app(\App\Services\DeliberationService::class)->preparerSession($session->refresh());

        $this->assertSame($autre, $deliberation->refresh()->decision_finale);
    }

    public function test_apres_le_rattrapage_aucun_second_rattrapage_n_est_propose(): void
    {
        $calcul = app(\App\Services\CalculMoyenneService::class);
        $this->assertSame('rattrapage', $calcul->decisionProposee(9.0, [], false));
        $this->assertSame('ajourne', $calcul->decisionProposee(9.0, [], true));
        $this->assertSame('admis', $calcul->decisionProposee(11.0, [], true));
    }

    public function test_pas_de_mention_sans_admission(): void
    {
        $calcul = app(\App\Services\CalculMoyenneService::class);
        // Moyenne de 13 mais un module sous le seuil éliminatoire : pas admis, donc pas de mention.
        $modules = [['complet' => true, 'moyenne_brute' => 4.0], ['complet' => true, 'moyenne_brute' => 18.0]];
        $this->assertSame('rattrapage', $calcul->decisionProposee(13.0, $modules));
        $this->assertSame('Aucune mention', $calcul->mention(13.0, 'rattrapage'));
        $this->assertSame('Assez bien', $calcul->mention(13.0, 'admis'));
    }

    private function connexion(string $email): string
    {
        $reponse = $this->postJson('/api/login', [
            'email' => $email,
            'password' => 'Demo@1234',
        ]);

        // Le guard d’authentification reste en cache entre deux requêtes de test :
        // sans cette remise à zéro, le premier jeton utilisé resterait actif.
        $this->app['auth']->forgetGuards();

        return $reponse->json('data.token');
    }
}
