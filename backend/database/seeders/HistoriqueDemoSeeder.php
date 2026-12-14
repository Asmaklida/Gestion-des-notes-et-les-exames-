<?php

namespace Database\Seeders;

use App\Models\Affectation;
use App\Models\AnneeUniversitaire;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Filiere;
use App\Models\Inscription;
use App\Models\Module;
use App\Models\Note;
use App\Models\Semestre;
use App\Models\SessionDeliberation;
use App\Models\User;
use App\Services\DeliberationService;
use Illuminate\Support\Facades\Hash;

/**
 * Année passée (2025-2026) en Développement Digital, S1 et S2 délibérés et publiés,
 * pour montrer l'historique des semestres et la compensation (CNPN Licence 2014, RG 10).
 * Les décisions sont calculées par le vrai DeliberationService, jamais écrites à la main.
 *
 *  - Yasmine Alaoui : S1 11,67 et S2 8,73 → S2 validé par compensation (moyenne annuelle 10,20) ;
 *  - Omar Fassi     : S1 et S2 au-dessus de 10 → validés normalement ;
 *  - Kenza Bennani  : un module à 4 en S2 → pas de compensation possible.
 *
 * Dépend de la base de démonstration standard (DatabaseSeeder).
 */
class HistoriqueDemoSeeder extends SeederDemo
{
    /** Notes [devoir, examen] par module, pour chaque étudiant. */
    private const ETUDIANTS = [
        ['etudiant2025@example.com', 'Alaoui', 'Yasmine', 'ENF-2025-001', [
            'M101' => [12, 11], 'M102' => [12, 12], 'M201' => [9, 8], 'M202' => [10, 9],
        ]],
        ['etudiant2025b@example.com', 'Fassi', 'Omar', 'ENF-2025-002', [
            'M101' => [14, 15], 'M102' => [13, 14], 'M201' => [15, 14], 'M202' => [12, 13],
        ]],
        ['etudiant2025c@example.com', 'Bennani', 'Kenza', 'ENF-2025-003', [
            'M101' => [9, 9], 'M102' => [9, 9], 'M201' => [4, 4], 'M202' => [10, 10],
        ]],
    ];

    /** Dates des épreuves [devoir, examen] et de publication, par numéro de semestre. */
    private const CALENDRIER = [
        1 => ['2025-10-15', '2025-11-20', '2026-01-20'],
        2 => ['2026-03-16', '2026-05-20', '2026-06-25'],
    ];

    public function run(DeliberationService $service): void
    {
        // Données de démonstration : pas d'e-mail « Résultats publiés » (la cloche suffit).
        config(['academique.notifications.email_resultats' => false]);

        $annee = AnneeUniversitaire::firstOrCreate(
            ['libelle' => '2025-2026'],
            ['date_debut' => '2025-09-01', 'date_fin' => '2026-08-31', 'is_active' => false]
        );
        $filiere = Filiere::where('code', 'DD')->firstOrFail();
        $semestres = Semestre::whereIn('numero', [1, 2])->orderBy('numero')->get();
        $jury = User::where('role', 'jury')->orderBy('id')->firstOrFail();

        $etudiants = collect(self::ETUDIANTS)->map(fn ($e) => $this->etudiant($e, $filiere, $semestres, $annee));

        foreach ($semestres as $semestre) {
            [$dateDevoir, $dateExamen, $datePublication] = self::CALENDRIER[$semestre->numero];

            foreach (Module::where('filiere_id', $filiere->id)->where('semestre_id', $semestre->id)->orderBy('code')->get() as $module) {
                $affectation = $this->affectation($module, $annee);
                $devoir = $this->examen($affectation, 'devoir', $dateDevoir, 1);
                $examen = $this->examen($affectation, 'examen', $dateExamen, 2);

                foreach ($etudiants as [$etudiant, $notes]) {
                    [$noteDevoir, $noteExamen] = $notes[$module->code];
                    $this->note($etudiant, $devoir, $noteDevoir, $affectation);
                    $this->note($etudiant, $examen, $noteExamen, $affectation);
                }
            }
        }

        // S1 puis S2 : la compensation se calcule à la délibération du second semestre.
        foreach ($semestres as $semestre) {
            $datePublication = self::CALENDRIER[$semestre->numero][2];
            $session = SessionDeliberation::firstOrCreate(
                ['filiere_id' => $filiere->id, 'semestre_id' => $semestre->id, 'annee_universitaire_id' => $annee->id],
                ['date_deliberation' => $datePublication, 'statut' => 'brouillon']
            );
            $session->membres()->syncWithoutDetaching([$jury->id]);

            if (! $session->published_at) {
                $service->preparerSession($session);
                $service->validerTous($session, $jury);
                $service->publier($session, $jury);
                $session->update(['published_at' => $datePublication.' 10:00:00']);
            }
        }
    }

    /** @return array{0: Etudiant, 1: array} */
    private function etudiant(array $donnees, Filiere $filiere, $semestres, AnneeUniversitaire $annee): array
    {
        [$email, $nom, $prenom, $matricule, $notes] = $donnees;

        $user = User::firstOrCreate(['email' => $email], [
            'nom' => $nom,
            'prenom' => $prenom,
            'password' => Hash::make(ComptesDemoSeeder::MOT_DE_PASSE),
            'role' => 'etudiant',
            'is_active' => true,
        ]);
        $etudiant = Etudiant::firstOrCreate(['user_id' => $user->id], [
            'matricule' => $matricule,
            'date_naissance' => '2004-03-12',
            'telephone' => '0611223344',
        ]);

        foreach ($semestres as $semestre) {
            Inscription::firstOrCreate([
                'etudiant_id' => $etudiant->id,
                'filiere_id' => $filiere->id,
                'semestre_id' => $semestre->id,
                'annee_universitaire_id' => $annee->id,
            ]);
        }

        return [$etudiant, $notes];
    }

    /** Même enseignant que pour l'année en cours, à défaut le premier. */
    private function affectation(Module $module, AnneeUniversitaire $annee): Affectation
    {
        $enseignantId = $module->affectations()->orderBy('id')->value('enseignant_id')
            ?? Enseignant::orderBy('id')->value('id');

        return Affectation::firstOrCreate([
            'enseignant_id' => $enseignantId,
            'module_id' => $module->id,
            'annee_universitaire_id' => $annee->id,
        ]);
    }

    private function examen(Affectation $affectation, string $type, string $date, int $coefficient): Examen
    {
        return Examen::firstOrCreate(
            ['affectation_id' => $affectation->id, 'type' => $type, 'date_examen' => $date],
            ['session' => 'normale', 'coefficient' => $coefficient, 'statut' => 'termine',
                'heure_debut' => DonneesAcademiquesSeeder::heure($affectation->module), 'duree' => 120,
                'salle' => DonneesAcademiquesSeeder::salle($affectation->module)]
        );
    }

    private function note(Etudiant $etudiant, Examen $examen, float $valeur, Affectation $affectation): void
    {
        $auteur = Enseignant::find($affectation->enseignant_id)?->user_id;

        Note::updateOrCreate(
            ['etudiant_id' => $etudiant->id, 'examen_id' => $examen->id],
            ['valeur' => $valeur, 'absence' => false, 'statut' => 'valide',
                'validated_at' => $examen->date_examen, 'validated_by' => $auteur, 'saisie_par' => $auteur]
        );
    }
}
