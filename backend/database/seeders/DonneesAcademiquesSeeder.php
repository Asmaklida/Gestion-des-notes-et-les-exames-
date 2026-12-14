<?php

namespace Database\Seeders;

use App\Models\Affectation;
use App\Models\AnneeUniversitaire;
use App\Models\Enseignant;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Filiere;
use App\Models\Module;
use App\Models\Note;
use App\Models\Semestre;

class DonneesAcademiquesSeeder extends SeederDemo
{
    public function run(): void
    {
        $annee = AnneeUniversitaire::where('is_active', true)->firstOrFail();
        $enseignants = Enseignant::orderBy('id')->get();

        // Affectation d'un enseignant par module pour l'année en cours.
        foreach (Module::orderBy('id')->get() as $index => $module) {
            Affectation::firstOrCreate([
                'enseignant_id' => $enseignants[$index % $enseignants->count()]->id,
                'module_id' => $module->id,
                'annee_universitaire_id' => $annee->id,
            ]);
        }

        $this->creerExamens($annee);
        $this->creerNotes($annee);
    }

    private function creerExamens(AnneeUniversitaire $annee): void
    {
        $s1 = Semestre::where('numero', 1)->firstOrFail();
        $s2 = Semestre::where('numero', 2)->firstOrFail();

        foreach (Module::where('semestre_id', $s1->id)->orderBy('id')->get() as $module) {
            $affectation = $module->affectations()->where('annee_universitaire_id', $annee->id)->firstOrFail();

            Examen::firstOrCreate(
                ['affectation_id' => $affectation->id, 'type' => 'devoir', 'date_examen' => '2026-10-15'],
                ['session' => 'normale', 'coefficient' => 1, 'statut' => 'termine',
                    'heure_debut' => $this->heure($module), 'duree' => 120, 'salle' => $this->salle($module)]
            );
            Examen::firstOrCreate(
                ['affectation_id' => $affectation->id, 'type' => 'examen', 'date_examen' => '2026-11-20'],
                ['session' => 'normale', 'coefficient' => 2, 'statut' => 'termine',
                    'heure_debut' => $this->heure($module), 'duree' => 180, 'salle' => $this->salle($module)]
            );
            Examen::firstOrCreate(
                ['affectation_id' => $affectation->id, 'type' => 'examen', 'date_examen' => '2027-01-18'],
                ['session' => 'normale', 'coefficient' => 2, 'statut' => 'programme',
                    'heure_debut' => $this->heure($module), 'duree' => 180, 'salle' => $this->salle($module)]
            );
        }

        // Session de rattrapage sur un module : sa note validée remplace la note normale.
        $moduleRattrapage = Module::where('code', 'M101')->firstOrFail();
        $affectation = $moduleRattrapage->affectations()->where('annee_universitaire_id', $annee->id)->firstOrFail();
        Examen::firstOrCreate(
            ['affectation_id' => $affectation->id, 'type' => 'examen', 'date_examen' => '2026-12-10'],
            ['session' => 'rattrapage', 'coefficient' => 2, 'statut' => 'termine',
                'heure_debut' => '10:00', 'duree' => 180, 'salle' => 'A101']
        );

        foreach (Module::where('semestre_id', $s2->id)->get() as $module) {
            $affectation = $module->affectations()->where('annee_universitaire_id', $annee->id)->firstOrFail();
            Examen::firstOrCreate(
                ['affectation_id' => $affectation->id, 'type' => 'examen', 'date_examen' => '2027-02-15'],
                ['session' => 'normale', 'coefficient' => 2, 'statut' => 'programme',
                    'heure_debut' => $this->heure($module), 'duree' => 180, 'salle' => $this->salle($module)]
            );
        }
    }

    /**
     * Créneaux sans conflit pour l'agenda : une salle par filière, et les deux
     * modules d'un même semestre le matin (code en …1) puis l'après-midi.
     */
    public static function heure(Module $module): string
    {
        return str_ends_with($module->code, '1') ? '08:30' : '14:00';
    }

    public static function salle(Module $module): string
    {
        return ['DD' => 'A101', 'ID' => 'B204', 'GE' => 'C302'][$module->filiere?->code] ?? 'A101';
    }

    private function creerNotes(AnneeUniversitaire $annee): void
    {
        $admin = \App\Models\User::where('role', 'administrateur')->firstOrFail();
        $etudiants = Etudiant::with('inscriptions.filiere')->orderBy('matricule')->get();

        // Cas volontairement incomplets pour démontrer « Résultat incomplet ».
        $incomplets = [20 => 'manquante', 24 => 'brouillon', 33 => 'manquante', 37 => 'brouillon'];
        $sansNotes = [39];

        foreach ($etudiants as $etudiant) {
            $index = (int) substr($etudiant->matricule, -3) - 1;
            $filiere = $etudiant->inscriptions->first()?->filiere;
            if (! $filiere) {
                continue;
            }

            if (in_array($index, $sansNotes, true)) {
                continue;
            }

            $examens = Examen::whereHas('affectation', function ($q) use ($filiere, $annee) {
                $q->where('annee_universitaire_id', $annee->id)
                  ->whereHas('module', fn ($m) => $m->where('filiere_id', $filiere->id)
                      ->where('semestre_id', Semestre::where('numero', 1)->value('id')));
            })->whereIn('statut', ['termine'])->orderBy('date_examen')->get();

            foreach ($examens as $position => $examen) {
                $estIncomplet = isset($incomplets[$index])
                    && $position === $examens->count() - 1;

                if ($estIncomplet && $incomplets[$index] === 'manquante') {
                    continue; // Note absente : résultat incomplet.
                }

                $valeur = $this->valeurPour($index, $position);
                $absence = $index % 11 === 5 && $position === 0;

                Note::updateOrCreate(
                    ['etudiant_id' => $etudiant->id, 'examen_id' => $examen->id],
                    [
                        'valeur' => $absence ? null : $valeur,
                        'absence' => $absence,
                        'commentaire' => $absence ? 'Absence justifiée non encore régularisée.'
                            : ($valeur < 10 ? 'Progression à renforcer.' : null),
                        'statut' => $estIncomplet && $incomplets[$index] === 'brouillon' ? 'brouillon' : 'valide',
                        'validated_at' => $estIncomplet && $incomplets[$index] === 'brouillon' ? null : now(),
                        'validated_by' => $estIncomplet && $incomplets[$index] === 'brouillon' ? null : $admin->id,
                        'saisie_par' => $admin->id,
                    ]
                );
            }

            // Rattrapage du module M101 : notes validées qui remplacent la session normale.
            if ($filiere->code === 'DD' && ! isset($incomplets[$index])) {
                $examenRattrapage = Examen::where('session', 'rattrapage')->first();
                if ($examenRattrapage) {
                    Note::updateOrCreate(
                        ['etudiant_id' => $etudiant->id, 'examen_id' => $examenRattrapage->id],
                        [
                            'valeur' => min(20, $this->valeurPour($index, 0) + 2),
                            'absence' => false,
                            'statut' => 'valide',
                            'validated_at' => now(),
                            'validated_by' => $admin->id,
                            'saisie_par' => $admin->id,
                        ]
                    );
                }
            }
        }

        // Quelques notes en brouillon sur un examen programmé (saisie anticipée).
        $etudiantDemo = Etudiant::where('matricule', 'ENF-2026-002')->first();
        $examenFutur = Examen::where('statut', 'programme')->where('date_examen', '2027-01-18')->first();
        if ($etudiantDemo && $examenFutur) {
            Note::firstOrCreate(
                ['etudiant_id' => $etudiantDemo->id, 'examen_id' => $examenFutur->id],
                ['valeur' => 13.5, 'statut' => 'brouillon', 'saisie_par' => $admin->id]
            );
        }
    }

    /** Valeurs déterministes pour obtenir des profils variés (admis / rattrapage / ajourné). */
    private function valeurPour(int $index, int $position): float
    {
        if ($index === 0) {
            return (float) (14 + ($position % 3));
        }
        if ($index % 5 === 0) {
            return (float) (5 + (($index + $position) % 3));
        }
        if ($index % 6 === 0) {
            return (float) (8 + (($index + $position) % 2));
        }

        return (float) (11 + (($index * 3 + $position * 2) % 8));
    }
}
