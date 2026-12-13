<?php

namespace App\Services;

use App\Models\Examen;
use App\Models\JournalActivite;
use App\Models\SessionDeliberation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Écrit le journal d'activité : qui a fait quoi, sur quoi, et quand. */
class JournalService
{
    public function enregistrer(string $action, string $description, ?Model $sujet = null, array $details = [], ?User $auteur = null): JournalActivite
    {
        $auteur ??= auth()->user();

        return JournalActivite::create([
            'user_id' => $auteur?->id,
            'auteur' => $auteur?->nom_complet,
            'role' => $auteur?->role,
            'categorie' => JournalActivite::ACTIONS[$action][0] ?? 'autre',
            'action' => $action,
            'description' => mb_substr($description, 0, 500),
            'sujet_type' => $sujet ? $sujet->getMorphClass() : null,
            'sujet_id' => $sujet?->getKey(),
            'details' => $details ?: null,
            'ip' => request()?->ip(),
        ]);
    }

    /** « M101 Programmation Web · Examen du 18/01/2027 » */
    public function libelleExamen(Examen $examen): string
    {
        $examen->loadMissing('affectation.module');
        $module = $examen->affectation?->module;
        $type = ['devoir' => 'Devoir', 'examen' => 'Examen', 'rattrapage' => 'Rattrapage'][$examen->type] ?? ucfirst((string) $examen->type);
        $session = $examen->session === 'rattrapage' && $examen->type !== 'rattrapage' ? ' (rattrapage)' : '';

        return trim(($module?->code ?? '').' '.($module?->nom ?? ''))
            .' · '.$type.$session.' du '.$examen->date_examen?->format('d/m/Y');
    }

    /** « Développement Digital · Semestre 1 · 2026-2027 » */
    public function libelleSession(SessionDeliberation $session): string
    {
        $session->loadMissing(['filiere', 'semestre', 'anneeUniversitaire']);

        return $session->filiere?->nom.' · '.$session->semestre?->nom.' · '.$session->anneeUniversitaire?->libelle;
    }

    /** Valeur lisible d'une note : « 14.50 », « absent » ou « — ». */
    public static function valeurNote($valeur, bool $absence): string
    {
        if ($absence) {
            return 'absent';
        }

        return $valeur === null ? '—' : number_format((float) $valeur, 2);
    }
}
