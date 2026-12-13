<?php

namespace Database\Seeders;

use App\Models\Examen;
use App\Models\JournalActivite;
use App\Models\Reclamation;
use App\Models\SessionDeliberation;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Journal d'activité de démonstration, reconstruit à partir des données déjà
 * créées : saisie et validation des notes par l'enseignant de chaque examen,
 * publication des sessions par le jury. Rien d'inventé au-delà des dates.
 */
class JournalDemoSeeder extends SeederDemo
{
    public function run(JournalService $journal): void
    {
        DB::table('journal_activites')->delete();
        $lignes = [];

        Examen::with(['affectation.module', 'affectation.enseignant.user', 'notes'])->get()
            ->each(function (Examen $examen) use ($journal, &$lignes) {
                $enseignant = $examen->affectation?->enseignant?->user;
                if (! $enseignant || $examen->notes->isEmpty() || ! $examen->date_examen) {
                    return;
                }
                $validees = $examen->notes->where('statut', 'valide')->count();
                $brouillons = $examen->notes->count() - $validees;
                $libelle = $journal->libelleExamen($examen);

                if ($brouillons > 0) {
                    $this->ajouter($lignes, $enseignant, 'notes.brouillon',
                        $brouillons.' note(s) enregistrée(s) en brouillon — '.$libelle, $examen,
                        $examen->date_examen->copy()->addDay()->setTime(17 + $examen->id % 3, ($examen->id * 11) % 60));
                }
                if ($validees > 0) {
                    $this->ajouter($lignes, $enseignant, 'notes.validees',
                        $validees.' note(s) validée(s) — '.$libelle, $examen,
                        $examen->date_examen->copy()->addDays(3)->setTime(14 + $examen->id % 4, ($examen->id * 7) % 60));
                }
            });

        SessionDeliberation::with(['membres', 'filiere', 'semestre', 'anneeUniversitaire'])
            ->whereNotNull('published_at')->get()
            ->each(function (SessionDeliberation $session) use ($journal, &$lignes) {
                $auteur = $session->membres->first() ?? User::where('role', 'jury')->first();
                $this->ajouter($lignes, $auteur, 'session.publiee',
                    'Résultats publiés — '.$journal->libelleSession($session).' · '
                        .$session->deliberations()->count().' étudiant(s)', $session,
                    Carbon::parse($session->published_at));
            });

        Reclamation::with(['etudiant.user', 'note.examen.affectation.module'])->get()
            ->each(function (Reclamation $reclamation) use ($journal, &$lignes) {
                $note = $reclamation->note;
                $this->ajouter($lignes, $reclamation->etudiant->user, 'reclamation.deposee',
                    'Réclamation de '.$reclamation->etudiant->nom_complet.' sur sa note ('
                        .JournalService::valeurNote($note->valeur, (bool) $note->absence).') — '.$journal->libelleExamen($note->examen),
                    $reclamation, now()->subMinutes(2));
            });

        foreach (array_chunk($lignes, 200) as $lot) {
            DB::table('journal_activites')->insert($lot);
        }
    }

    private function ajouter(array &$lignes, ?User $auteur, string $action, string $description, $sujet, Carbon $date): void
    {
        // Dates de démonstration parfois dans le futur : ramenées à aujourd'hui.
        if ($date->isFuture()) {
            $date = now()->subMinutes(count($lignes) + 5);
        }

        $lignes[] = [
            'user_id' => $auteur?->id,
            'auteur' => $auteur?->nom_complet,
            'role' => $auteur?->role,
            'categorie' => JournalActivite::ACTIONS[$action][0],
            'action' => $action,
            'description' => $description,
            'sujet_type' => $sujet->getMorphClass(),
            'sujet_id' => $sujet->getKey(),
            'details' => null,
            'ip' => '127.0.0.1',
            'created_at' => $date,
        ];
    }
}
