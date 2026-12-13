<?php

namespace Database\Seeders;

use App\Models\Examen;
use App\Models\Inscription;
use App\Models\Note;
use App\Models\Reclamation;
use App\Models\SessionDeliberation;
use App\Services\NotificationService;

/**
 * Prépare la base pour une soutenance où chaque rôle se présente seul, dans n'importe quel ordre :
 *  - étudiant : etudiant@example.com, session Développement Digital déjà publiée ;
 *  - enseignant : examen « Administration Linux » (Infrastructure Digitale) avec une note manquante ;
 *  - jury : session Gestion des Entreprises aux notes complètes, prête à délibérer et publier ;
 *  - cloches : notifications réalistes produites par le vrai NotificationService.
 *
 * Volontairement hors de DatabaseSeeder (les tests partent de la base de démonstration standard) :
 *   php artisan migrate:fresh --seed
 *   php artisan db:seed --class=DemoSoutenanceSeeder
 */
class DemoSoutenanceSeeder extends SeederDemo
{
    /** Notes fictives ajoutées pour compléter la session du jury, par matricule puis par examen. */
    private const NOTES_COMPLEMENTAIRES = [14, 12, 15, 13, 12, 14];

    public function run(NotificationService $service): void
    {
        // Données de démonstration : pas d'e-mail « Résultats publiés » (la cloche suffit).
        config(['academique.notifications.email_resultats' => false]);

        // Promotion 2025-2026 (S1 + S2 publiés) : historique et compensation annuelle.
        $this->call(HistoriqueDemoSeeder::class);
        $this->completerSessionJury();
        $this->remplirCloches($service);
        $this->deposerReclamation($service);
        // Le journal reprend aussi la promotion 2025-2026 et la session complétée.
        $this->call(JournalDemoSeeder::class);
    }

    /**
     * Réclamation en attente pour l'enseignant : Ayoub Benali conteste son devoir de
     * Programmation Web (Karim Benali). Si elle est acceptée, son résultat publié est rectifié.
     */
    private function deposerReclamation(NotificationService $service): void
    {
        $note = Note::whereHas('etudiant', fn ($q) => $q->where('matricule', 'ENF-2026-001'))
            ->where('statut', 'valide')
            ->whereHas('examen', fn ($q) => $q->where('type', 'devoir')
                ->whereHas('affectation.module', fn ($m) => $m->where('code', 'M101')))
            ->first();
        if (! $note || Reclamation::where('note_id', $note->id)->exists()) {
            return;
        }

        $reclamation = Reclamation::create([
            'etudiant_id' => $note->etudiant_id,
            'note_id' => $note->id,
            'motif' => 'Bonjour Monsieur, je pense que l’exercice 2 de mon devoir n’a pas été compté : la copie rendue n’a aucune note sur cette page. Pourriez-vous vérifier ?',
            'statut' => 'en_attente',
            'ancienne_valeur' => $note->valeur,
            'ancienne_absence' => (bool) $note->absence,
        ]);
        $service->reclamationDeposee($reclamation);
    }

    /** Session Gestion des Entreprises : toutes les notes des examens passés saisies et validées. */
    private function completerSessionJury(): void
    {
        $session = SessionDeliberation::whereHas('filiere', fn ($q) => $q->where('code', 'GE'))
            ->whereNull('published_at')->first();
        if (! $session) {
            return;
        }

        $etudiants = Inscription::where('filiere_id', $session->filiere_id)
            ->where('semestre_id', $session->semestre_id)
            ->where('annee_universitaire_id', $session->annee_universitaire_id)
            ->pluck('etudiant_id');

        $examens = Examen::with('affectation.enseignant')
            ->where('statut', 'termine')
            ->whereHas('affectation', fn ($q) => $q->where('annee_universitaire_id', $session->annee_universitaire_id)
                ->whereHas('module', fn ($m) => $m->where('filiere_id', $session->filiere_id)->where('semestre_id', $session->semestre_id)))
            ->get();

        $i = 0;
        foreach ($examens as $examen) {
            $auteur = $examen->affectation->enseignant?->user_id;
            $notees = Note::where('examen_id', $examen->id)->pluck('etudiant_id');

            foreach ($etudiants->diff($notees) as $etudiantId) {
                Note::create([
                    'etudiant_id' => $etudiantId,
                    'examen_id' => $examen->id,
                    'valeur' => self::NOTES_COMPLEMENTAIRES[$i++ % count(self::NOTES_COMPLEMENTAIRES)],
                    'absence' => false,
                    'statut' => 'valide',
                    'validated_at' => now(),
                    'validated_by' => $auteur,
                    'saisie_par' => $auteur,
                ]);
            }

            Note::where('examen_id', $examen->id)->where('statut', '!=', 'valide')
                ->update(['statut' => 'valide', 'validated_at' => now(), 'validated_by' => $auteur]);
        }
    }

    private function remplirCloches(NotificationService $service): void
    {
        // « Résultats publiés » existe déjà : DeliberationSeeder publie la session Développement Digital.

        $examens = Examen::with('affectation.module', 'affectation.enseignant.user', 'notes')->orderBy('date_examen')->get();

        // Étudiants : « Nouvel examen » pour le prochain examen programmé de leur filière et semestre.
        $examens->where('statut', 'programme')
            ->groupBy(fn ($e) => $e->affectation->module->filiere_id.'-'.$e->affectation->module->semestre_id)
            ->each(fn ($groupe) => $service->examenProgramme($groupe->first()));

        // Jury des sessions non publiées : « Notes validées » pour un examen terminé, entièrement validé.
        SessionDeliberation::whereNull('published_at')->get()->each(function ($session) use ($examens, $service) {
            $examen = $examens->first(fn ($e) => $e->statut === 'termine'
                && $e->affectation->module->filiere_id == $session->filiere_id
                && $e->affectation->module->semestre_id == $session->semestre_id
                && $e->affectation->annee_universitaire_id == $session->annee_universitaire_id
                && $e->notes->isNotEmpty()
                && $e->notes->every(fn ($n) => $n->statut === 'valide'));
            $auteur = $examen?->affectation->enseignant?->user;
            if ($examen && $auteur) {
                $service->notesValidees($examen, $auteur);
            }
        });
    }
}
