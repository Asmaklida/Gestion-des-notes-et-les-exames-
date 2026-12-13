<?php

namespace App\Services;

use App\Models\Examen;
use App\Models\Inscription;
use App\Models\SessionDeliberation;
use App\Models\User;
use App\Notifications\NotificationApplication;
use App\Notifications\ResultatsPubliesEmail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Décide qui est prévenu de quoi. Seuls les comptes actifs sont notifiés.
 */
class NotificationService
{
    /** Résultats publiés : chaque étudiant de la session. */
    public function resultatsPublies(SessionDeliberation $session): void
    {
        $session->loadMissing('filiere', 'semestre');
        $destinataires = User::whereHas('etudiant.deliberations', fn ($q) => $q->where('session_deliberation_id', $session->id))
            ->where('is_active', true)->get();

        $this->envoyer($destinataires, new NotificationApplication(
            'resultats_publies',
            'Résultats publiés',
            "Les résultats de {$session->filiere?->nom} · {$session->semestre?->nom} sont disponibles.",
            '/etudiant/resultats',
        ));

        if (config('academique.notifications.email_resultats') && $destinataires->isNotEmpty()) {
            Notification::send($destinataires, new ResultatsPubliesEmail($session));
        }
    }

    /** Notes d'un examen validées : les membres du jury de la session concernée. */
    public function notesValidees(Examen $examen, User $auteur): void
    {
        $examen->loadMissing('affectation.module');
        $affectation = $examen->affectation;
        $module = $affectation?->module;
        if (! $module) {
            return;
        }

        $destinataires = User::where('is_active', true)
            ->whereKeyNot($auteur->id)
            ->whereHas('sessionsJury', fn ($q) => $q
                ->where('filiere_id', $module->filiere_id)
                ->where('semestre_id', $module->semestre_id)
                ->where('annee_universitaire_id', $affectation->annee_universitaire_id)
                ->whereNull('published_at'))
            ->get();

        $this->envoyer($destinataires, new NotificationApplication(
            'notes_validees',
            'Notes validées',
            "{$auteur->prenom} {$auteur->nom} a validé les notes de {$module->nom} ({$this->libelleExamen($examen)}).",
            '/jury/preparation',
        ));
    }

    /** Nouvel examen : les étudiants inscrits dans la filière, le semestre et l'année du module. */
    public function examenProgramme(Examen $examen): void
    {
        $examen->loadMissing('affectation.module');
        $affectation = $examen->affectation;
        $module = $affectation?->module;
        if (! $module) {
            return;
        }

        $etudiants = Inscription::where('filiere_id', $module->filiere_id)
            ->where('semestre_id', $module->semestre_id)
            ->where('annee_universitaire_id', $affectation->annee_universitaire_id)
            ->pluck('etudiant_id');
        $destinataires = User::where('is_active', true)
            ->whereHas('etudiant', fn ($q) => $q->whereIn('id', $etudiants))->get();

        $details = array_filter([
            $examen->heure_debut ? 'à '.substr((string) $examen->heure_debut, 0, 5) : null,
            $examen->salle ? "salle {$examen->salle}" : null,
        ]);

        $this->envoyer($destinataires, new NotificationApplication(
            'examen_programme',
            'Nouvel examen',
            "{$module->nom} : {$this->libelleExamen($examen)}".($details ? ', '.implode(', ', $details) : '').'.',
            '/etudiant/examens',
        ));
    }

    private function libelleExamen(Examen $examen): string
    {
        $type = ['devoir' => 'devoir', 'examen' => 'examen', 'rattrapage' => 'rattrapage'][$examen->type] ?? $examen->type;

        return $type.' du '.$examen->date_examen?->format('d/m/Y');
    }

    private function envoyer(Collection $destinataires, NotificationApplication $notification): void
    {
        if ($destinataires->isNotEmpty()) {
            Notification::send($destinataires, $notification);
        }
    }
}
