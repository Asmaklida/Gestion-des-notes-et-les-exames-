<?php

namespace Tests\Feature;

use App\Models\Affectation;
use App\Models\Examen;
use App\Models\SessionDeliberation;
use App\Models\User;
use App\Services\AnalyseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgendaAnalyseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function connexion(string $email): string
    {
        $jeton = $this->postJson('/api/login', ['email' => $email, 'password' => 'Demo@1234'])->json('data.token');
        $this->app['auth']->forgetGuards();

        return $jeton;
    }

    private function affectation(string $codeModule): Affectation
    {
        return Affectation::whereHas('module', fn ($q) => $q->where('code', $codeModule))
            ->whereHas('anneeUniversitaire', fn ($q) => $q->where('libelle', '2026-2027'))->firstOrFail();
    }

    private function examen(array $donnees = []): array
    {
        return [
            'affectation_id' => $this->affectation('M101')->id,
            'date_examen' => '2027-01-18',
            'heure_debut' => '10:00',
            'duree' => 120,
            'salle' => 'Z01',
            'type' => 'examen',
            'session' => 'normale',
            'coefficient' => 1,
            'statut' => 'programme',
            ...$donnees,
        ];
    }

    public function test_l_agenda_de_l_etudiant_ne_montre_que_les_examens_de_son_inscription(): void
    {
        $examens = $this->withToken($this->connexion('etudiant@example.com'))
            ->getJson('/api/examens/agenda?du=2027-01-01&au=2027-01-31')
            ->assertOk()->json('data.examens');

        $this->assertNotEmpty($examens);
        $this->assertSame(['Développement Digital'], array_values(array_unique(array_column($examens, 'filiere'))));
        $this->assertSame(['2027-01-18'], array_values(array_unique(array_column($examens, 'date_examen'))));
        $this->assertSame('11:30', $examens[0]['heure_fin']); // 08:30 + 180 min
        $this->assertSame([], $examens[0]['conflits']); // conflits : administrateur seulement
    }

    public function test_l_agenda_refuse_une_periode_trop_longue(): void
    {
        $this->withToken($this->connexion('admin@example.com'))
            ->getJson('/api/examens/agenda?du=2026-01-01&au=2026-12-31')
            ->assertStatus(422)->assertJsonValidationErrors('au');
    }

    public function test_les_donnees_de_demonstration_n_ont_aucun_conflit(): void
    {
        $jeton = $this->connexion('admin@example.com');
        foreach ([['2025-09-01', '2025-10-31'], ['2025-11-01', '2025-12-31'], ['2026-10-01', '2026-11-30'], ['2027-01-01', '2027-02-28']] as [$du, $au]) {
            $this->withToken($jeton)->getJson("/api/examens/agenda?du={$du}&au={$au}")
                ->assertOk()->assertJsonPath('data.nombre_conflits', 0);
        }
    }

    public function test_une_salle_occupee_ou_un_groupe_deja_convoque_est_refuse(): void
    {
        $jeton = $this->connexion('admin@example.com');

        // A101 accueille M101 (DD) de 08:30 à 11:30 le 18/01/2027 : R101 (ID) ne peut pas y être à 10:00.
        $this->withToken($jeton)->postJson('/api/examens', $this->examen([
            'affectation_id' => $this->affectation('R101')->id, 'salle' => 'a101',
        ]))->assertStatus(422)->assertJsonValidationErrors('salle')
            ->assertJsonPath('errors.salle.0', 'La salle A101 est déjà occupée de 08:30 à 11:30 (Programmation Web).');

        // Les étudiants de DD S1 passent M101 jusqu'à 11:30 : pas de second examen à 10:00, même dans une autre salle.
        $this->withToken($jeton)->postJson('/api/examens', $this->examen())
            ->assertStatus(422)->assertJsonValidationErrors('heure_debut');

        // Après la fin de l'épreuve, le créneau est libre.
        $id = $this->withToken($jeton)->postJson('/api/examens', $this->examen(['heure_debut' => '11:30']))
            ->assertCreated()->json('data.id');

        // Modifier l'examen ne le met pas en conflit avec lui-même.
        $this->withToken($jeton)->putJson("/api/examens/{$id}", $this->examen(['heure_debut' => '11:45', 'duree' => 90]))
            ->assertOk();

        // L'agenda signale les deux examens d'un conflit créé hors formulaire (import, base…).
        Examen::create($this->examen(['heure_debut' => '12:00', 'affectation_id' => $this->affectation('G101')->id, 'salle' => 'Z01']));
        $agenda = $this->withToken($jeton)->getJson('/api/examens/agenda?du=2027-01-18&au=2027-01-18')->assertOk();
        $agenda->assertJsonPath('data.nombre_conflits', 2);
        $this->assertSame('salle', collect($agenda->json('data.examens'))->firstWhere('id', $id)['conflits'][0]['type']);
    }

    public function test_un_enseignant_ne_peut_pas_surveiller_deux_examens_a_la_fois(): void
    {
        $jeton = $this->connexion('admin@example.com');

        // Karim Benali surveille M101 (DD) de 08:30 à 11:30 le 18/01/2027. Il enseigne aussi G201 (GE, semestre 2) :
        // autre filière, autre salle, mais pas le même enseignant au même moment.
        $g201 = $this->examen(['affectation_id' => $this->affectation('G201')->id]);
        $this->withToken($jeton)->postJson('/api/examens', $g201)
            ->assertStatus(422)->assertJsonValidationErrors('affectation_id')
            ->assertJsonMissingValidationErrors(['salle', 'heure_debut'])
            ->assertJsonPath('errors.affectation_id.0', 'Karim Benali a déjà un examen de 08:30 à 11:30 (Programmation Web).');

        // Après la fin de son épreuve, il est libre.
        $id = $this->withToken($jeton)->postJson('/api/examens', [...$g201, 'heure_debut' => '11:30'])
            ->assertCreated()->json('data.id');

        // Un conflit créé hors formulaire est signalé dans l'agenda, avec son motif.
        Examen::whereKey($id)->update(['heure_debut' => '11:00']);
        $conflits = collect($this->withToken($jeton)->getJson('/api/examens/agenda?du=2027-01-18&au=2027-01-18')
            ->assertOk()->json('data.examens'))->firstWhere('id', $id)['conflits'];
        $this->assertSame(['enseignant'], array_column($conflits, 'type'));
    }

    public function test_l_agenda_s_exporte_au_format_icalendar(): void
    {
        $reponse = $this->withToken($this->connexion('etudiant@example.com'))->get('/api/examens/agenda.ics');

        $reponse->assertOk();
        $this->assertStringStartsWith('text/calendar', $reponse->headers->get('Content-Type'));
        $ics = $reponse->getContent();
        $this->assertStringStartsWith("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('SUMMARY:M101 — Programmation Web (examen)', $ics);
        $this->assertStringContainsString('LOCATION:Salle A101', $ics);
        $this->assertStringNotContainsString('Réseaux', $ics); // pas les examens d'une autre filière
        foreach (explode("\r\n", $ics) as $ligne) {
            $this->assertLessThanOrEqual(75, strlen($ligne));
        }
    }

    public function test_l_analyse_d_une_session_publiee(): void
    {
        $jeton = $this->connexion('admin@example.com');
        $sessions = $this->withToken($jeton)->getJson('/api/analyses')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(2, count($sessions)); // sessions préparées (DD publiée, ID en cours)

        $session = SessionDeliberation::where('statut', 'publie')
            ->whereHas('filiere', fn ($q) => $q->where('code', 'DD'))
            ->whereHas('anneeUniversitaire', fn ($q) => $q->where('libelle', '2026-2027'))->firstOrFail();
        $analyse = $this->withToken($jeton)->getJson("/api/analyses/{$session->id}")->assertOk()->json('data');

        $effectif = $session->deliberations()->count();
        $this->assertSame($effectif, $analyse['statistiques']['effectif']);
        $this->assertSame($effectif, array_sum(array_column($analyse['decisions'], 'total')));
        $this->assertSame($analyse['statistiques']['complets'], array_sum(array_column($analyse['repartition'], 'total')));
        $this->assertSame($analyse['statistiques']['admis'], array_sum(array_column($analyse['mentions'], 'total')));
        $this->assertSame(['M101', 'M102'], array_column($analyse['modules'], 'code'));
        $this->assertLessThanOrEqual($analyse['statistiques']['max'], $analyse['classement'][0]['moyenne']);
        $this->assertSame(1, $analyse['classement'][0]['rang']);
        $this->assertCount(min(5, $analyse['statistiques']['complets']), $analyse['classement']);
    }

    public function test_le_jury_n_analyse_que_ses_sessions_et_l_etudiant_jamais(): void
    {
        $jury = User::where('email', 'jury@example.com')->firstOrFail();
        $session = $jury->sessionsJury()->firstOrFail();

        $this->withToken($this->connexion('jury@example.com'))->getJson("/api/analyses/{$session->id}")->assertOk();

        $session->membres()->detach($jury->id);
        $jeton = $this->connexion('jury@example.com');
        $this->withToken($jeton)->getJson("/api/analyses/{$session->id}")->assertForbidden();
        $this->assertNotContains($session->id, array_column($this->withToken($jeton)->getJson('/api/analyses')->json('data'), 'session_id'));

        $this->withToken($this->connexion('etudiant@example.com'))->getJson('/api/analyses')->assertForbidden();
    }

    public function test_les_statistiques_descriptives(): void
    {
        $stats = app(AnalyseService::class)->statistiques(collect([14.0, 8.0, 12.0, 10.0]));

        $this->assertEquals(['moyenne' => 11.0, 'mediane' => 11.0, 'ecart_type' => 2.24, 'min' => 8.0, 'max' => 14.0], $stats);
        $this->assertSame(12.0, app(AnalyseService::class)->statistiques(collect([12.0, 8.0, 15.0]))['mediane']);
    }
}
