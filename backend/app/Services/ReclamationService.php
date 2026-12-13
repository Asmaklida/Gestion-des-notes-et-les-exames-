<?php

namespace App\Services;

use App\Models\Deliberation;
use App\Models\Etudiant;
use App\Models\Note;
use App\Models\Reclamation;
use App\Models\SessionDeliberation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Réclamations sur une note publiée. Un étudiant conteste une note dans le
 * délai prévu ; l'enseignant du module (ou l'administration) la rejette ou
 * l'accepte en corrigeant la note. Une note corrigée rectifie le résultat
 * publié de l'étudiant : c'est la seule exception au gel des sessions
 * publiées, et elle est tracée dans le résultat et dans le journal.
 */
class ReclamationService
{
    public function __construct(
        protected ResultatService $resultats,
        protected CalculMoyenneService $calcul,
        protected JournalService $journal,
        protected NotificationService $notifications
    ) {}

    public function deposer(Etudiant $etudiant, Note $note, string $motif): Reclamation
    {
        $note->loadMissing('examen.affectation.module');

        if ($note->etudiant_id !== $etudiant->id || $note->statut !== 'valide') {
            throw ValidationException::withMessages(['note_id' => 'Cette note ne peut pas faire l’objet d’une réclamation.']);
        }
        $session = $this->sessionPubliee($note);
        if (! $session) {
            throw ValidationException::withMessages(['note_id' => 'Vous pourrez réclamer une fois les résultats publiés.']);
        }
        $limite = $session->published_at->copy()->addDays(config('academique.reclamations.delai_jours', 15))->endOfDay();
        if (now()->greaterThan($limite)) {
            throw ValidationException::withMessages([
                'note_id' => 'Le délai de réclamation est dépassé (jusqu’au '.$limite->format('d/m/Y').').',
            ]);
        }
        if (Reclamation::where('note_id', $note->id)->exists()) {
            throw ValidationException::withMessages(['note_id' => 'Une réclamation a déjà été déposée pour cette note.']);
        }

        $reclamation = DB::transaction(function () use ($etudiant, $note, $motif) {
            $reclamation = Reclamation::create([
                'etudiant_id' => $etudiant->id,
                'note_id' => $note->id,
                'motif' => trim($motif),
                'statut' => 'en_attente',
                'ancienne_valeur' => $note->absence ? null : $note->valeur,
                'ancienne_absence' => (bool) $note->absence,
            ]);
            $this->journal->enregistrer(
                'reclamation.deposee',
                'Réclamation de '.$etudiant->nom_complet.' sur sa note ('
                    .JournalService::valeurNote($note->valeur, (bool) $note->absence).') — '.$this->journal->libelleExamen($note->examen),
                $reclamation,
                ['motif' => $reclamation->motif]
            );

            return $reclamation;
        });

        $this->notifications->reclamationDeposee($reclamation);

        return $reclamation;
    }

    /** Réponse de l'enseignant : rejet motivé, ou acceptation avec la note corrigée. */
    public function traiter(Reclamation $reclamation, string $decision, string $reponse, ?float $nouvelleValeur, User $auteur): Reclamation
    {
        if ($reclamation->statut !== 'en_attente') {
            throw ValidationException::withMessages(['reclamation' => 'Cette réclamation a déjà été traitée.']);
        }

        $note = $reclamation->note()->with(['etudiant.user', 'examen.affectation.module'])->firstOrFail();
        $ancienne = JournalService::valeurNote($note->valeur, (bool) $note->absence);

        if ($decision === 'acceptee' && ! $note->absence && $nouvelleValeur !== null
            && abs((float) $note->valeur - $nouvelleValeur) < 0.001) {
            throw ValidationException::withMessages([
                'nouvelle_valeur' => 'La note corrigée est identique à la note actuelle : rejetez la réclamation ou indiquez la nouvelle note.',
            ]);
        }

        DB::transaction(function () use ($reclamation, $decision, $reponse, $nouvelleValeur, $auteur, $note, $ancienne) {
            $rectification = null;

            if ($decision === 'acceptee') {
                $note->update(['valeur' => $nouvelleValeur, 'absence' => false, 'saisie_par' => $auteur->id]);
                $rectification = $this->rectifierResultats($note->etudiant, $note);
            }

            $reclamation->update([
                'statut' => $decision,
                'reponse' => trim($reponse),
                'nouvelle_valeur' => $decision === 'acceptee' ? $nouvelleValeur : null,
                'rectification' => $rectification,
                'traitee_par' => $auteur->id,
                'traitee_at' => now(),
            ]);

            $libelle = $this->journal->libelleExamen($note->examen);
            $this->journal->enregistrer(
                'reclamation.'.$decision,
                $decision === 'acceptee'
                    ? 'Réclamation de '.$note->etudiant->nom_complet.' acceptée : '.$ancienne.' → '
                        .JournalService::valeurNote($nouvelleValeur, false).' — '.$libelle
                    : 'Réclamation de '.$note->etudiant->nom_complet.' rejetée — '.$libelle,
                $reclamation,
                array_filter([
                    'reponse' => trim($reponse),
                    'modifications' => $decision === 'acceptee' ? [[
                        'etudiant' => $note->etudiant->nom_complet,
                        'matricule' => $note->etudiant->matricule,
                        'avant' => $ancienne,
                        'apres' => JournalService::valeurNote($nouvelleValeur, false),
                    ]] : null,
                ])
            );

            foreach ($rectification ?? [] as $r) {
                $this->journal->enregistrer(
                    'resultat.rectifie',
                    'Résultat de '.$note->etudiant->nom_complet.' rectifié après réclamation : moyenne '
                        .$this->format($r['ancienne_moyenne']).' → '.$this->format($r['nouvelle_moyenne'])
                        .', '.$this->decision($r['ancienne_decision']).' → '.$this->decision($r['nouvelle_decision'])
                        .' — '.$r['session'],
                    Deliberation::find($r['deliberation_id'])
                );
            }
        });

        $reclamation->refresh();
        $this->notifications->reclamationTraitee($reclamation);

        return $reclamation;
    }

    /**
     * Recalcule les résultats publiés de l'étudiant touchés par la note : le
     * semestre du module et son semestre apparié (la compensation annuelle peut
     * changer). La décision suit le nouveau calcul, sauf si le jury l'avait
     * modifiée en la justifiant : elle est alors conservée.
     *
     * @return array<int, array<string, mixed>> une ligne par résultat modifié
     */
    public function rectifierResultats(Etudiant $etudiant, Note $note): array
    {
        $note->loadMissing('examen.affectation.module');
        $module = $note->examen->affectation->module;
        $sessions = SessionDeliberation::with(['filiere', 'semestre', 'anneeUniversitaire'])
            ->whereNotNull('published_at')
            ->where('filiere_id', $module->filiere_id)
            ->where('annee_universitaire_id', $note->examen->affectation->annee_universitaire_id)
            ->whereHas('deliberations', fn ($q) => $q->where('etudiant_id', $etudiant->id))
            ->get()
            // Le semestre du module d'abord : sa nouvelle moyenne sert à l'autre.
            ->sortBy(fn ($s) => $s->semestre_id === $module->semestre_id ? 0 : 1);

        $lignes = [];
        foreach ($sessions as $session) {
            $deliberation = Deliberation::where('session_deliberation_id', $session->id)
                ->where('etudiant_id', $etudiant->id)->first();
            if (! $deliberation) {
                continue;
            }

            $donnees = $this->resultats->calculerDonneesEtudiant($etudiant, $session->filiere, $session->semestre, $session->anneeUniversitaire);
            $snapshot = $deliberation->resultat_snapshot ?? [];
            $ancienneMoyenne = $deliberation->moyenne_generale === null ? null : (float) $deliberation->moyenne_generale;
            $ancienneDecision = $snapshot['decision_publiee'] ?? $deliberation->decision_finale;

            $modifieeParLeJury = $deliberation->observation === 'Décision modifiée par le jury';
            $nouvelleDecision = match (true) {
                $donnees['decision_proposee'] === 'incomplet', $modifieeParLeJury => $ancienneDecision,
                default => $donnees['decision_proposee'],
            };
            $nouvelleMoyenne = $donnees['moyenne_brute'];

            $inchange = $this->egal($ancienneMoyenne, $nouvelleMoyenne)
                && $ancienneDecision === $nouvelleDecision
                && ($snapshot['compensation'] ?? null) == $donnees['compensation']
                && ($snapshot['modules'] ?? null) == $donnees['modules'];
            if ($inchange) {
                continue;
            }

            $ligne = [
                'deliberation_id' => $deliberation->id,
                'session_id' => $session->id,
                'session' => $this->journal->libelleSession($session),
                'le' => now()->toIso8601String(),
                'ancienne_moyenne' => $ancienneMoyenne === null ? null : round($ancienneMoyenne, 2),
                'nouvelle_moyenne' => $nouvelleMoyenne === null ? null : round($nouvelleMoyenne, 2),
                'ancienne_decision' => $ancienneDecision,
                'nouvelle_decision' => $nouvelleDecision,
            ];

            $snapshot = array_merge($snapshot, [
                'moyenne_generale' => $donnees['moyenne_generale'],
                'mention' => $this->calcul->mention($nouvelleMoyenne, $nouvelleDecision),
                'modules' => $donnees['modules'],
                'decision_proposee' => $donnees['decision_proposee'],
                'compensation' => $donnees['compensation'],
                'decision_publiee' => $nouvelleDecision,
                'rectifications' => [...($snapshot['rectifications'] ?? []), $ligne],
            ]);

            $deliberation->update([
                'moyenne_generale' => $nouvelleMoyenne,
                'decision_proposee' => $donnees['decision_proposee'],
                'decision_finale' => $nouvelleDecision,
                'resultat_snapshot' => $snapshot,
            ]);

            $lignes[] = $ligne;
        }

        return $lignes;
    }

    /** Session publiée où figure cette note pour son étudiant (même filière, semestre et année). */
    public function sessionPubliee(Note $note): ?SessionDeliberation
    {
        $note->loadMissing('examen.affectation.module');
        $affectation = $note->examen?->affectation;
        $module = $affectation?->module;
        if (! $module) {
            return null;
        }

        return SessionDeliberation::whereNotNull('published_at')
            ->where('filiere_id', $module->filiere_id)
            ->where('semestre_id', $module->semestre_id)
            ->where('annee_universitaire_id', $affectation->annee_universitaire_id)
            ->whereHas('deliberations', fn ($q) => $q->where('etudiant_id', $note->etudiant_id))
            ->latest('published_at')
            ->first();
    }

    private function egal(?float $a, ?float $b): bool
    {
        return $a === null || $b === null ? $a === $b : abs($a - $b) < 0.0001;
    }

    private function format(?float $v): string
    {
        return $v === null ? '—' : number_format($v, 2);
    }

    private function decision(?string $code): string
    {
        return $code ? config('academique.decisions.'.$code, $code) : '—';
    }
}
