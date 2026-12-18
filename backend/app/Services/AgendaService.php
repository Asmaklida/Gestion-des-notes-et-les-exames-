<?php

namespace App\Services;

use App\Models\Affectation;
use App\Models\Examen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Agenda des examens : créneaux, conflits (salle, groupe d'étudiants ou
 * enseignant déjà occupés) et export iCalendar.
 */
class AgendaService
{
    /** Durée retenue quand l'examen n'en précise pas (minutes). */
    public const DUREE_PAR_DEFAUT = 120;

    /** « 11:00 » : fin de l'épreuve, ou null sans heure de début. */
    public function heureFin(Examen $examen): ?string
    {
        $debut = $this->debut($examen);

        return $debut?->copy()->addMinutes($examen->duree ?: self::DUREE_PAR_DEFAUT)->format('H:i');
    }

    /**
     * Conflits entre examens d'une même liste, indexés par identifiant d'examen.
     *
     * @return array<int, list<array{type: string, examen_id: int, message: string}>>
     */
    public function conflits(Collection $examens): array
    {
        $conflits = [];
        $actifs = $examens->filter(fn (Examen $e) => $e->statut !== 'archive' && $this->debut($e))->values();

        foreach ($actifs as $i => $a) {
            foreach ($actifs->slice($i + 1) as $b) {
                foreach ($this->motifs($a, $b) as $type => $message) {
                    $conflits[$a->id][] = ['type' => $type, 'examen_id' => $b->id, 'message' => $message($b)];
                    $conflits[$b->id][] = ['type' => $type, 'examen_id' => $a->id, 'message' => $message($a)];
                }
            }
        }

        return $conflits;
    }

    /**
     * Conflits d'un créneau proposé (création ou modification d'un examen)
     * avec les examens déjà programmés.
     *
     * @return array<string, string> champ => message
     */
    public function conflitsCreneau(array $donnees, ?int $ignorerId = null): array
    {
        if (empty($donnees['heure_debut']) || empty($donnees['date_examen']) || ($donnees['statut'] ?? null) === 'archive') {
            return [];
        }

        $affectation = Affectation::with('module')->find($donnees['affectation_id'] ?? null);
        if (! $affectation) {
            return [];
        }

        $propose = new Examen($donnees);
        $propose->setRelation('affectation', $affectation);

        $existants = Examen::with(['affectation.module', 'affectation.enseignant.user'])
            ->whereDate('date_examen', Carbon::parse($donnees['date_examen'])->toDateString())
            ->where('statut', '!=', 'archive')
            ->when($ignorerId, fn ($q) => $q->whereKeyNot($ignorerId))
            ->get();

        $erreurs = [];
        foreach ($existants as $existant) {
            foreach ($this->motifs($propose, $existant) as $type => $message) {
                $champ = match ($type) {
                    'salle' => 'salle',
                    'enseignant' => 'affectation_id',
                    default => 'heure_debut',
                };
                $erreurs[$champ] ??= $message($existant);
            }
        }

        return $erreurs;
    }

    /** Fichier iCalendar (RFC 5545) des examens donnés. */
    public function ics(Collection $examens): string
    {
        $lignes = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//ExamNote//Agenda des examens//FR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:ExamNote — examens',
            'X-WR-TIMEZONE:'.config('app.timezone'),
        ];

        foreach ($examens as $examen) {
            $module = $examen->affectation?->module;
            $titre = trim(($module?->code ? $module->code.' — ' : '').($module?->nom ?? 'Examen'))
                .' ('.$this->libelleType($examen).')';
            $debut = $this->debut($examen);

            $lignes[] = 'BEGIN:VEVENT';
            $lignes[] = 'UID:examen-'.$examen->id.'@examnote';
            $lignes[] = 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z');
            if ($debut) {
                $lignes[] = 'DTSTART:'.$debut->copy()->utc()->format('Ymd\THis\Z');
                $lignes[] = 'DTEND:'.$debut->copy()->addMinutes($examen->duree ?: self::DUREE_PAR_DEFAUT)->utc()->format('Ymd\THis\Z');
            } else {
                $lignes[] = 'DTSTART;VALUE=DATE:'.$examen->date_examen->format('Ymd');
            }
            $lignes[] = 'SUMMARY:'.$this->echapper($titre);
            if ($examen->salle) {
                $lignes[] = 'LOCATION:'.$this->echapper('Salle '.$examen->salle);
            }
            $description = collect([
                $module?->filiere?->nom,
                $examen->affectation?->enseignant?->nom_complet ? 'Enseignant : '.$examen->affectation->enseignant->nom_complet : null,
                $examen->duree ? 'Durée : '.$examen->duree.' min' : null,
            ])->filter()->implode("\n");
            if ($description !== '') {
                $lignes[] = 'DESCRIPTION:'.$this->echapper($description);
            }
            $lignes[] = 'END:VEVENT';
        }

        $lignes[] = 'END:VCALENDAR';

        return collect($lignes)->map(fn ($l) => $this->plier($l))->implode("\r\n")."\r\n";
    }

    /**
     * Motifs de conflit entre deux examens dont les créneaux se chevauchent :
     * même salle, même groupe d'étudiants (filière, semestre, année) ou même
     * enseignant (il ne peut pas surveiller deux épreuves à la fois).
     *
     * @return array<string, callable(Examen): string>
     */
    private function motifs(Examen $a, Examen $b): array
    {
        if (! $this->chevauchent($a, $b)) {
            return [];
        }

        $motifs = [];
        $salleA = mb_strtolower(trim((string) $a->salle));
        if ($salleA !== '' && $salleA === mb_strtolower(trim((string) $b->salle))) {
            $motifs['salle'] = fn (Examen $autre) => sprintf(
                'La salle %s est déjà occupée de %s à %s (%s).',
                $autre->salle, $this->debut($autre)->format('H:i'), $this->heureFin($autre), $this->nomModule($autre)
            );
        }

        $moduleA = $a->affectation?->module;
        $moduleB = $b->affectation?->module;
        if ($moduleA && $moduleB
            && $moduleA->filiere_id === $moduleB->filiere_id
            && $moduleA->semestre_id === $moduleB->semestre_id
            && $a->affectation->annee_universitaire_id === $b->affectation->annee_universitaire_id) {
            $motifs['groupe'] = fn (Examen $autre) => sprintf(
                'Les étudiants de ce semestre ont déjà un examen de %s à %s (%s).',
                $this->debut($autre)->format('H:i'), $this->heureFin($autre), $this->nomModule($autre)
            );
        }

        $enseignantA = $a->affectation?->enseignant_id;
        if ($enseignantA && $enseignantA === $b->affectation?->enseignant_id) {
            $motifs['enseignant'] = fn (Examen $autre) => sprintf(
                '%s a déjà un examen de %s à %s (%s).',
                $autre->affectation?->enseignant?->nom_complet ?: 'L’enseignant',
                $this->debut($autre)->format('H:i'), $this->heureFin($autre), $this->nomModule($autre)
            );
        }

        return $motifs;
    }

    private function chevauchent(Examen $a, Examen $b): bool
    {
        $debutA = $this->debut($a);
        $debutB = $this->debut($b);
        if (! $debutA || ! $debutB) {
            return false;
        }

        $finA = $debutA->copy()->addMinutes($a->duree ?: self::DUREE_PAR_DEFAUT);
        $finB = $debutB->copy()->addMinutes($b->duree ?: self::DUREE_PAR_DEFAUT);

        return $debutA->lt($finB) && $debutB->lt($finA);
    }

    private function debut(Examen $examen): ?Carbon
    {
        if (! $examen->heure_debut || ! $examen->date_examen) {
            return null;
        }

        return Carbon::parse($examen->date_examen->format('Y-m-d').' '.substr($examen->heure_debut, 0, 5), config('app.timezone'));
    }

    private function nomModule(Examen $examen): string
    {
        return $examen->affectation?->module?->nom ?? 'autre examen';
    }

    private function libelleType(Examen $examen): string
    {
        return match ($examen->type) {
            'devoir' => 'devoir',
            'rattrapage' => 'rattrapage',
            default => $examen->session === 'rattrapage' ? 'rattrapage' : 'examen',
        };
    }

    private function echapper(string $texte): string
    {
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $texte);
    }

    /** Lignes de 75 octets au plus, sans couper un caractère UTF-8 (RFC 5545 § 3.1). */
    private function plier(string $ligne): string
    {
        $morceaux = [];
        while (strlen($ligne) > (count($morceaux) ? 74 : 75)) {
            $coupe = mb_strcut($ligne, 0, count($morceaux) ? 74 : 75, 'UTF-8');
            $morceaux[] = $coupe;
            $ligne = substr($ligne, strlen($coupe));
        }
        $morceaux[] = $ligne;

        return implode("\r\n ", $morceaux);
    }
}
