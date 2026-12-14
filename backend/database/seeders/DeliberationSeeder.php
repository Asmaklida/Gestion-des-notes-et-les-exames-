<?php

namespace Database\Seeders;

use App\Models\AnneeUniversitaire;
use App\Models\Filiere;
use App\Models\Semestre;
use App\Models\SessionDeliberation;
use App\Models\User;
use App\Services\DeliberationService;

class DeliberationSeeder extends SeederDemo
{
    public function run(): void
    {
        // Données de démonstration : pas d'e-mail « Résultats publiés » aux étudiants (la cloche suffit).
        config(['academique.notifications.email_resultats' => false]);

        /** @var DeliberationService $service */
        $service = app(DeliberationService::class);
        $annee = AnneeUniversitaire::where('is_active', true)->firstOrFail();
        $s1 = Semestre::where('numero', 1)->firstOrFail();
        $jury = User::where('role', 'jury')->orderBy('id')->get();
        $admin = User::where('role', 'administrateur')->firstOrFail();

        // Session publiée : résultats complets et validés (démo étudiant).
        $sessionDD = $this->session('DD', $s1->id, $annee->id, '2026-12-15', 'publie', $jury);
        $service->preparerSession($sessionDD);
        $service->validerTous($sessionDD, $admin);
        $service->publier($sessionDD, $admin);
        $sessionDD->update([
            'date_deliberation' => '2026-12-15',
            'published_at' => '2026-12-16 10:30:00',
        ]);

        // Session en cours : quelques décisions validées, des résultats incomplets.
        $sessionID = $this->session('ID', $s1->id, $annee->id, '2027-01-10', 'en_cours', $jury->take(2));
        $service->preparerSession($sessionID);
        $sessionID->deliberations()->whereNotNull('decision_finale')->limit(4)->get()
            ->each(fn ($d) => $service->valider($d, $jury->first()));

        // Session en cours : délibération à préparer par le jury.
        $this->session('GE', $s1->id, $annee->id, '2027-01-15', 'brouillon', $jury->take(2));
    }

    private function session(
        string $codeFiliere,
        int $semestreId,
        int $anneeId,
        string $date,
        string $statut,
        $membres
    ): SessionDeliberation {
        $filiere = Filiere::where('code', $codeFiliere)->firstOrFail();

        $session = SessionDeliberation::firstOrCreate(
            ['filiere_id' => $filiere->id, 'semestre_id' => $semestreId, 'annee_universitaire_id' => $anneeId],
            ['date_deliberation' => $date, 'statut' => $statut]
        );

        $session->membres()->sync($membres->pluck('id')->all());

        return $session;
    }
}
