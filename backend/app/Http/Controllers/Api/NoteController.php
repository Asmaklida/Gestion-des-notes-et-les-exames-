<?php

namespace App\Http\Controllers\Api;

use App\Exports\ModeleNotesExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\NoteUpdateRequest;
use App\Http\Requests\NotesRequest;
use App\Http\Resources\NoteResource;
use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Note;
use App\Models\SessionDeliberation;
use App\Services\DeliberationService;
use App\Services\ImportNotesService;
use App\Services\JournalService;
use App\Services\NotificationService;
use App\Services\ReclamationService;
use App\Services\ResultatService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class NoteController extends Controller
{
    public function __construct(
        protected ResultatService $resultats,
        protected DeliberationService $deliberations,
        protected NotificationService $notifications,
        protected JournalService $journal
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = Note::with([
            'etudiant.user',
            'examen.affectation.module.filiere',
            'examen.affectation.module.semestre',
            'examen.affectation.enseignant.user',
        ]);

        if ($user->estEnseignant()) {
            if ($user->enseignant) {
                $query->whereHas('examen.affectation', fn ($q) => $q->where('enseignant_id', $user->enseignant->id));
            } else {
                $query->whereRaw('1 = 0');
            }
        } elseif ($user->estEtudiant()) {
            $etudiant = $user->etudiant;

            if (! $etudiant) {
                $query->whereRaw('1 = 0');
            } else {
                // Un étudiant ne voit que ses notes validées rattachées à une
                // session de délibération publiée de son inscription.
                $sessions = SessionDeliberation::query()
                    ->whereNotNull('published_at')
                    ->whereHas('deliberations', fn ($q) => $q->where('etudiant_id', $etudiant->id))
                    ->get();

                $query->where('etudiant_id', $etudiant->id)->where('statut', 'valide');
                $query->with('reclamation');
                $this->restreindreAuxSessions($query, $sessions);
            }
        } elseif ($user->estJury()) {
            // Le jury ne consulte que les notes relevant de ses sessions.
            $sessions = SessionDeliberation::query()
                ->whereHas('membres', fn ($q) => $q->where('users.id', $user->id))
                ->get();

            $this->restreindreAuxSessions($query, $sessions);
        }

        if ($request->filled('examen_id')) {
            $query->where('examen_id', $request->integer('examen_id'));
        }
        if ($request->filled('module_id')) {
            $query->whereHas('examen.affectation', fn ($q) => $q->where('module_id', $request->integer('module_id')));
        }
        if ($request->filled('etudiant_id') && ! $user->estEtudiant()) {
            $query->where('etudiant_id', $request->integer('etudiant_id'));
        }
        if ($request->filled('statut')) {
            $query->where('statut', $request->string('statut'));
        }
        if ($request->filled('annee_universitaire_id')) {
            $query->whereHas('examen.affectation', fn ($q) => $q->where('annee_universitaire_id', $request->integer('annee_universitaire_id')));
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, [], ['id', 'created_at', 'validated_at']),
            NoteResource::class
        );
    }

    /** Enregistrement en lot (brouillon ou validation). */
    public function store(Request $request)
    {
        $donnees = app(NotesRequest::class)->validated();
        $examen = Examen::with('affectation')->findOrFail($donnees['examen_id']);
        $this->assertExamenModifiable($request->user(), $examen);

        $validation = (bool) ($donnees['validation'] ?? false);
        $modifiees = [];
        $changements = [];

        DB::transaction(function () use ($donnees, $examen, $request, $validation, &$modifiees, &$changements) {
            foreach ($donnees['notes'] as $ligne) {
                $existante = Note::where('examen_id', $examen->id)
                    ->where('etudiant_id', $ligne['etudiant_id'])->first();

                if ($existante?->statut === 'valide' && ! $request->user()->estAdministrateur()) {
                    throw ValidationException::withMessages([
                        'notes' => 'Certaines notes sont déjà validées et verrouillées. Demandez une réouverture à l’administrateur.',
                    ]);
                }

                $valeur = $ligne['valeur'] ?? null;
                $absence = (bool) ($ligne['absence'] ?? false);

                if ($valeur === null && ! $absence && $validation) {
                    throw ValidationException::withMessages([
                        'notes' => 'Toutes les notes doivent être renseignées ou marquées absentes avant validation.',
                    ]);
                }

                $note = Note::updateOrCreate(
                    ['examen_id' => $examen->id, 'etudiant_id' => $ligne['etudiant_id']],
                    [
                        'valeur' => $absence ? null : $valeur,
                        'absence' => $absence,
                        'commentaire' => $ligne['commentaire'] ?? null,
                        'statut' => $validation ? 'valide' : 'brouillon',
                        'validated_at' => $validation ? now() : null,
                        'validated_by' => $validation ? $request->user()->id : null,
                        'saisie_par' => $request->user()->id,
                    ]
                );

                $modifiees[] = $note;

                $avant = $existante ? JournalService::valeurNote($existante->valeur, (bool) $existante->absence) : null;
                $apres = JournalService::valeurNote($absence ? null : $valeur, $absence);
                if ($avant !== $apres) {
                    $changements[$ligne['etudiant_id']] = ['avant' => $avant, 'apres' => $apres];
                }
            }

            if ($validation) {
                $this->resultats->recalculerApresNotes($modifiees, $this->deliberations);
            }

            $this->journaliserLot($examen, $validation ? 'notes.validees' : 'notes.brouillon', count($modifiees), $changements);
        });

        if ($validation) {
            $this->notifications->notesValidees($examen, $request->user());
        }

        return ApiResponse::success(
            ['count' => count($modifiees)],
            $validation ? 'Notes validées avec succès.' : 'Brouillon enregistré avec succès.'
        );
    }

    public function show(int $id)
    {
        $note = Note::with(['etudiant.user', 'examen.affectation.module'])->findOrFail($id);
        $this->authorize('voir', $note);

        return ApiResponse::success(new NoteResource($note));
    }

    public function update(Request $request, int $id)
    {
        $note = Note::with('examen.affectation')->findOrFail($id);
        $this->authorize('modifier', $note);
        $donnees = app(NoteUpdateRequest::class)->validated();

        $absence = (bool) ($donnees['absence'] ?? $note->absence);
        $valeur = $donnees['valeur'] ?? ($absence ? null : $note->valeur);

        if ($valeur === null && ! $absence) {
            throw ValidationException::withMessages([
                'valeur' => 'Renseignez une note entre 0 et 20 ou cochez l’absence.',
            ]);
        }

        // Correction d'une note validée (administration) : motif obligatoire, et
        // jamais après publication : un résultat publié ne change que par réclamation.
        $motif = trim((string) ($donnees['motif'] ?? ''));
        if ($note->statut === 'valide') {
            if (app(ReclamationService::class)->sessionPubliee($note)) {
                throw ValidationException::withMessages([
                    'note' => 'Les résultats de ce semestre sont publiés : la note ne peut plus changer que par une réclamation de l’étudiant.',
                ]);
            }
            if (mb_strlen($motif) < 5) {
                throw ValidationException::withMessages([
                    'motif' => 'Indiquez le motif de la correction (au moins 5 caractères).',
                ]);
            }
        }

        DB::transaction(function () use ($note, $donnees, $valeur, $absence, $request, $motif) {
            $avant = JournalService::valeurNote($note->valeur, (bool) $note->absence);
            $apres = JournalService::valeurNote($absence ? null : $valeur, $absence);
            if ($avant !== $apres) {
                $note->loadMissing('etudiant.user');
                $this->journal->enregistrer(
                    'note.modifiee',
                    'Note de '.$note->etudiant->nom_complet.' : '.$avant.' → '.$apres.' — '.$this->journal->libelleExamen($note->examen)
                        .($note->statut === 'valide' ? ' (note déjà validée)' : ''),
                    $note,
                    array_filter([
                        'modifications' => [$this->ligneChangement($note->etudiant, $avant, $apres)],
                        'motif' => $motif ?: null,
                    ])
                );
            }

            $note->update([
                'valeur' => $absence ? null : $valeur,
                'absence' => $absence,
                'commentaire' => $donnees['commentaire'] ?? $note->commentaire,
                'saisie_par' => $request->user()->id,
            ]);

            if ($note->statut === 'valide') {
                $this->resultats->recalculerApresNote($note, $this->deliberations);
            }
        });

        return ApiResponse::success(new NoteResource($note->refresh()), 'Note mise à jour avec succès.');
    }

    public function destroy(int $id)
    {
        $note = Note::with('examen.affectation')->findOrFail($id);
        $this->authorize('modifier', $note);

        if ($note->statut === 'valide') {
            throw ValidationException::withMessages([
                'note' => 'Une note validée ne peut pas être supprimée.',
            ]);
        }

        $note->loadMissing('etudiant.user');
        DB::transaction(function () use ($note) {
            $this->journal->enregistrer(
                'note.supprimee',
                'Note brouillon de '.$note->etudiant->nom_complet.' supprimée ('
                    .JournalService::valeurNote($note->valeur, (bool) $note->absence).') — '.$this->journal->libelleExamen($note->examen),
                $note->examen
            );
            $note->delete();
        });

        return ApiResponse::success(null, 'Note supprimée avec succès.');
    }

    /** Validation d'un examen complet ou d'une sélection d'étudiants. */
    public function valider(Request $request)
    {
        $donnees = $request->validate([
            'examen_id' => ['required', 'exists:examens,id'],
            'etudiant_ids' => ['sometimes', 'array'],
            'etudiant_ids.*' => ['exists:etudiants,id'],
        ], (new NotesRequest())->messages());

        $examen = Examen::with('affectation')->findOrFail($donnees['examen_id']);
        $this->assertExamenModifiable($request->user(), $examen);

        $query = Note::where('examen_id', $examen->id)->where('statut', 'brouillon');
        if (isset($donnees['etudiant_ids'])) {
            $query->whereIn('etudiant_id', $donnees['etudiant_ids']);
        }
        $notes = $query->get();

        if ($notes->isEmpty()) {
            throw ValidationException::withMessages(['notes' => 'Aucune note brouillon à valider.']);
        }
        if ($notes->contains(fn ($note) => ! $note->absence && $note->valeur === null)) {
            throw ValidationException::withMessages([
                'notes' => 'Certaines notes sont manquantes : renseignez-les ou marquez l’absence avant validation.',
            ]);
        }

        $count = 0;
        DB::transaction(function () use ($notes, $request, $examen, &$count) {
            foreach ($notes as $note) {
                $note->update([
                    'statut' => 'valide',
                    'validated_at' => now(),
                    'validated_by' => $request->user()->id,
                ]);
                $count++;
            }
            $this->resultats->recalculerApresNotes($notes, $this->deliberations);
            $this->journaliserLot($examen, 'notes.validees', $count, []);
        });

        $this->notifications->notesValidees($examen, $request->user());

        return ApiResponse::success(['count' => $count], $count.' note(s) validée(s) avec succès.');
    }

    /** Modèle Excel de l'examen : étudiants inscrits et notes déjà saisies. */
    public function modele(Request $request, int $id, ImportNotesService $import)
    {
        $examen = Examen::with('affectation.module')->findOrFail($id);
        $this->assertExamenModifiable($request->user(), $examen);

        $nom = 'notes-'.$examen->affectation->module->code.'-'.$examen->date_examen?->format('Y-m-d').'.xlsx';

        return Excel::download(new ModeleNotesExport($examen, $import), $nom);
    }

    /**
     * Lit un fichier Excel ou CSV et renvoie les notes reconnues, sans rien
     * enregistrer : l'enseignant les relit puis enregistre ou valide.
     */
    public function importer(Request $request, int $id, ImportNotesService $import)
    {
        $examen = Examen::with('affectation.module')->findOrFail($id);
        $this->assertExamenModifiable($request->user(), $examen);

        $request->validate([
            'fichier' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:2048'],
        ], [
            'fichier.required' => 'Choisissez un fichier Excel ou CSV.',
            'fichier.file' => 'Choisissez un fichier Excel ou CSV.',
            'fichier.mimes' => 'Format non pris en charge : utilisez un fichier .xlsx, .xls ou .csv.',
            'fichier.max' => 'Le fichier ne doit pas dépasser 2 Mo.',
        ]);

        $resultat = $import->analyser($examen, $request->file('fichier'), $request->user());
        $nombre = count($resultat['notes']);

        return ApiResponse::success(
            $resultat,
            $nombre.' note(s) lue(s) dans le fichier : vérifiez-les, puis enregistrez ou validez.'
        );
    }

    /**
     * Restreint les notes aux modules/années couverts par les sessions données.
     * Sans session accessible, aucune note ne doit être retournée.
     */
    private function restreindreAuxSessions($query, $sessions): void
    {
        if ($sessions->isEmpty()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('examen.affectation', function ($q) use ($sessions) {
            $q->where(function ($sous) use ($sessions) {
                foreach ($sessions as $session) {
                    $sous->orWhere(function ($scope) use ($session) {
                        $scope->where('annee_universitaire_id', $session->annee_universitaire_id)
                            ->whereHas('module', fn ($m) => $m->where('filiere_id', $session->filiere_id)
                                ->where('semestre_id', $session->semestre_id));
                    });
                }
            });
        });
    }

    /**
     * Une entrée pour un enregistrement en lot, avec le détail des notes dont
     * la valeur a changé (première saisie comprise).
     *
     * @param  array<int, array{avant: ?string, apres: string}>  $changements  par etudiant_id
     */
    private function journaliserLot(Examen $examen, string $action, int $nombre, array $changements): void
    {
        $etudiants = Etudiant::with('user')->whereIn('id', array_keys($changements))->get()->keyBy('id');
        $lignes = [];
        foreach ($changements as $etudiantId => $c) {
            if ($etudiant = $etudiants->get($etudiantId)) {
                $lignes[] = $this->ligneChangement($etudiant, $c['avant'], $c['apres']);
            }
        }

        $corrigees = count(array_filter($lignes, fn ($l) => $l['avant'] !== null));
        $description = ($action === 'notes.validees' ? $nombre.' note(s) validée(s)' : $nombre.' note(s) enregistrée(s) en brouillon')
            .' — '.$this->journal->libelleExamen($examen)
            .($corrigees > 0 ? ' · '.$corrigees.' note(s) modifiée(s)' : '');

        $this->journal->enregistrer($action, $description, $examen, $lignes ? ['modifications' => $lignes] : []);
    }

    private function ligneChangement(Etudiant $etudiant, ?string $avant, string $apres): array
    {
        return [
            'etudiant' => $etudiant->nom_complet,
            'matricule' => $etudiant->matricule,
            'avant' => $avant,
            'apres' => $apres,
        ];
    }

    private function assertExamenModifiable($user, Examen $examen): void
    {
        if (! $user->estAdministrateur()
            && ! ($user->estEnseignant()
                && $user->enseignant?->id === $examen->affectation->enseignant_id)) {
            throw ValidationException::withMessages([
                'examen' => 'Vous n’êtes pas autorisé à modifier les notes de cet examen.',
            ]);
        }
    }
}
