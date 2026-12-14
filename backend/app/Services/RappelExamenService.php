<?php

namespace App\Services;

use App\Models\Examen;
use App\Models\Inscription;
use App\Models\User;
use App\Notifications\NotificationApplication;
use App\Notifications\RappelExamenEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Rappels d'examen : la veille (tâche planifiée `examens:rappels`) ou à la
 * demande de l'administration, chaque étudiant concerné reçoit une notification
 * dans la cloche et un e-mail récapitulant ses examens du jour.
 */
class RappelExamenService
{
    public function __construct(protected AgendaService $agenda) {}

    /**
     * Rappels des examens programmés à une date (demain par défaut). Un examen
     * déjà rappelé est ignoré, sauf avec $forcer.
     *
     * @return array{examens: int, etudiants: int}
     */
    public function envoyerPourDate(?Carbon $date = null, bool $forcer = false): array
    {
        $date ??= now()->addDay();

        $examens = Examen::with('affectation.module', 'affectation.enseignant.user')
            ->whereDate('date_examen', $date->toDateString())
            ->where('statut', 'programme')
            ->when(! $forcer, fn ($q) => $q->whereNull('rappel_envoye_at'))
            ->orderBy('heure_debut')
            ->get();

        return $this->envoyer($examens);
    }

    /**
     * Rappel immédiat d'un examen (bouton de l'agenda administrateur).
     *
     * @return array{examens: int, etudiants: int}
     */
    public function envoyerPourExamen(Examen $examen): array
    {
        return $this->envoyer(collect([$examen->loadMissing('affectation.module', 'affectation.enseignant.user')]));
    }

    /** @return array{examens: int, etudiants: int} */
    private function envoyer(Collection $examens): array
    {
        // Étudiant => ses examens : un seul e-mail par étudiant, même s'il en a plusieurs.
        $parEtudiant = [];
        foreach ($examens as $examen) {
            foreach ($this->destinataires($examen) as $user) {
                $parEtudiant[$user->id] ??= ['user' => $user, 'examens' => []];
                $parEtudiant[$user->id]['examens'][] = $examen;
            }
        }

        foreach ($parEtudiant as ['user' => $user, 'examens' => $siens]) {
            $lignes = collect($siens)->map(fn (Examen $e) => $this->ligne($e));
            $premier = $siens[0];

            $user->notify(new NotificationApplication(
                'rappel_examen',
                count($siens) > 1 ? 'Rappel : '.count($siens).' examens' : 'Rappel d’examen',
                ucfirst($this->jour($premier)).' — '.$lignes->implode(' ; ').'.',
                '/etudiant/agenda?mois='.$premier->date_examen->format('Y-m'),
            ));

            if (config('academique.rappels.email')) {
                Notification::send($user, new RappelExamenEmail(
                    $this->jour($premier),
                    $lignes->all(),
                    '/etudiant/agenda?mois='.$premier->date_examen->format('Y-m'),
                ));
            }
        }

        Examen::whereKey($examens->pluck('id')->all())->update(['rappel_envoye_at' => now()]);

        return ['examens' => $examens->count(), 'etudiants' => count($parEtudiant)];
    }

    /** Étudiants actifs inscrits dans la filière, le semestre et l'année de l'examen. */
    private function destinataires(Examen $examen): Collection
    {
        $affectation = $examen->affectation;
        $module = $affectation?->module;
        if (! $module) {
            return collect();
        }

        $etudiants = Inscription::where('filiere_id', $module->filiere_id)
            ->where('semestre_id', $module->semestre_id)
            ->where('annee_universitaire_id', $affectation->annee_universitaire_id)
            ->pluck('etudiant_id');

        return User::where('is_active', true)
            ->whereHas('etudiant', fn ($q) => $q->whereIn('id', $etudiants))->get();
    }

    /** « Programmation Web (examen), 08:30 – 11:30, salle A101 » */
    public function ligne(Examen $examen): string
    {
        $type = $examen->session === 'rattrapage' ? 'rattrapage' : $examen->type;
        $horaire = $examen->heure_debut ? substr((string) $examen->heure_debut, 0, 5).' – '.$this->agenda->heureFin($examen) : null;

        return collect([
            ($examen->affectation?->module?->nom ?? 'Examen')." ({$type})",
            $horaire,
            $examen->salle ? "salle {$examen->salle}" : null,
        ])->filter()->implode(', ');
    }

    /** « demain, mardi 15 décembre » ou « lundi 18 janvier 2027 ». */
    private function jour(Examen $examen): string
    {
        $date = $examen->date_examen->copy()->locale('fr');
        $libelle = $date->translatedFormat('l j F Y');

        if ($date->isTomorrow()) {
            return 'demain, '.$libelle;
        }

        return $date->isToday() ? 'aujourd’hui, '.$libelle : $libelle;
    }
}
