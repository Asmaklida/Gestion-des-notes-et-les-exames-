<?php

namespace App\Services;

use App\Models\Etudiant;
use App\Models\Examen;
use App\Models\Note;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToArray;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Excel as FormatExcel;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Import des notes d'un examen depuis un fichier Excel ou CSV.
 *
 * L'import n'enregistre rien : il lit le fichier, vérifie chaque ligne et
 * renvoie les notes reconnues. L'enseignant les relit dans la grille de
 * saisie, puis enregistre un brouillon ou valide comme d'habitude ; les
 * règles de NoteController (verrouillage, validation complète) s'appliquent.
 */
class ImportNotesService
{
    /** En-têtes du modèle ; la lecture reconnaît aussi des variantes. */
    public const ENTETES = ['Matricule', 'Nom', 'Prénom', 'Note /20', 'Absent (oui/non)', 'Commentaire', 'Statut'];

    private const VRAI = ['oui', 'o', 'x', 'yes', 'y', '1', 'true', 'vrai', 'abs', 'absent', 'absente'];

    private const FAUX = ['', 'non', 'n', 'no', '0', 'false', 'faux'];

    /** Étudiants inscrits dans la filière, le semestre et l'année du module de l'examen. */
    public function etudiantsDeLExamen(Examen $examen): Collection
    {
        $examen->loadMissing('affectation.module');
        $module = $examen->affectation->module;

        return Etudiant::whereHas('inscriptions', function ($q) use ($module, $examen) {
            $q->where('filiere_id', $module->filiere_id)
                ->where('semestre_id', $module->semestre_id)
                ->where('annee_universitaire_id', $examen->affectation->annee_universitaire_id);
        })->with('user')->orderBy('matricule')->get();
    }

    /** Lignes du modèle : un étudiant par ligne, pré-rempli avec les notes existantes. */
    public function lignesModele(Examen $examen): array
    {
        $notes = Note::where('examen_id', $examen->id)->get()->keyBy('etudiant_id');

        return $this->etudiantsDeLExamen($examen)->map(function (Etudiant $etudiant) use ($notes) {
            $note = $notes->get($etudiant->id);

            return [
                $etudiant->matricule,
                $etudiant->user?->nom ?? '',
                $etudiant->user?->prenom ?? '',
                $note && ! $note->absence && $note->valeur !== null ? (float) $note->valeur : null,
                $note?->absence ? 'oui' : 'non',
                $note?->commentaire ?? '',
                match ($note?->statut) {
                    'valide' => 'Validée (non modifiable)',
                    'brouillon' => 'Brouillon',
                    default => 'À saisir',
                },
            ];
        })->all();
    }

    /**
     * Lit le fichier et renvoie les notes reconnues, les erreurs par ligne et
     * les lignes ignorées (note déjà validée, ligne vide).
     */
    public function analyser(Examen $examen, UploadedFile $fichier, User $user): array
    {
        $feuilles = Excel::toArray(new class($this->separateurCsv($fichier), $this->encodageCsv($fichier)) implements ToArray, WithCustomCsvSettings
        {
            public function __construct(private string $separateur, private string $encodage) {}

            public function array(array $array): void {}

            public function getCsvSettings(): array
            {
                return ['delimiter' => $this->separateur, 'input_encoding' => $this->encodage];
            }
        }, $fichier, null, $this->typeLecteur($fichier));
        $lignes = $feuilles[0] ?? [];

        [$indexEntete, $colonnes] = $this->trouverEntete($lignes);

        $etudiants = $this->etudiantsDeLExamen($examen)
            ->keyBy(fn ($e) => Str::upper(trim((string) $e->matricule)));
        $validees = Note::where('examen_id', $examen->id)->where('statut', 'valide')
            ->pluck('etudiant_id')->flip();
        $peutModifierValidees = $user->estAdministrateur();

        $reconnues = [];
        $erreurs = [];
        $ignorees = [];
        $vus = [];

        foreach (array_slice($lignes, $indexEntete + 1, null, true) as $index => $cellules) {
            $numero = $index + 1; // numéro de ligne affiché par Excel
            $matricule = Str::upper(trim((string) ($cellules[$colonnes['matricule']] ?? '')));
            $brut = $cellules[$colonnes['note']] ?? null;
            $absentBrut = isset($colonnes['absence']) ? ($cellules[$colonnes['absence']] ?? null) : null;
            $commentaire = isset($colonnes['commentaire']) ? trim((string) ($cellules[$colonnes['commentaire']] ?? '')) : '';

            if ($matricule === '') {
                continue; // ligne vide ou de mise en forme
            }

            $etudiant = $etudiants->get($matricule);
            if (! $etudiant) {
                $erreurs[] = ['ligne' => $numero, 'message' => "Matricule {$matricule} : aucun étudiant de cet examen."];

                continue;
            }
            if (isset($vus[$matricule])) {
                $erreurs[] = ['ligne' => $numero, 'message' => "Matricule {$matricule} : déjà présent ligne {$vus[$matricule]}."];

                continue;
            }
            $vus[$matricule] = $numero;

            if ($validees->has($etudiant->id) && ! $peutModifierValidees) {
                $ignorees[] = ['ligne' => $numero, 'message' => "{$etudiant->nom_complet} : note déjà validée, ignorée."];

                continue;
            }

            $absence = $this->lireAbsence($absentBrut);
            if ($absence === null) {
                $erreurs[] = ['ligne' => $numero, 'message' => "{$etudiant->nom_complet} : colonne « Absent » illisible (« {$absentBrut} »), mettez oui ou non."];

                continue;
            }

            [$valeur, $absenceDansNote, $erreur] = $this->lireNote($brut);
            if ($erreur) {
                $erreurs[] = ['ligne' => $numero, 'message' => "{$etudiant->nom_complet} : {$erreur}"];

                continue;
            }
            $absence = $absence || $absenceDansNote;

            if ($absence && $valeur !== null) {
                $erreurs[] = ['ligne' => $numero, 'message' => "{$etudiant->nom_complet} : une note et une absence à la fois, gardez l’une des deux."];

                continue;
            }
            if (! $absence && $valeur === null) {
                $ignorees[] = ['ligne' => $numero, 'message' => "{$etudiant->nom_complet} : aucune note, ligne laissée telle quelle."];

                continue;
            }
            if (mb_strlen($commentaire) > 1000) {
                $erreurs[] = ['ligne' => $numero, 'message' => "{$etudiant->nom_complet} : commentaire trop long (1000 caractères au plus)."];

                continue;
            }

            $reconnues[] = [
                'etudiant_id' => $etudiant->id,
                'matricule' => $etudiant->matricule,
                'nom_complet' => $etudiant->nom_complet,
                'valeur' => $valeur,
                'absence' => $absence,
                'commentaire' => $commentaire === '' ? null : $commentaire,
            ];
        }

        return [
            'notes' => $reconnues,
            'erreurs' => $erreurs,
            'ignorees' => $ignorees,
        ];
    }

    /** Type de lecteur d'après l'extension (un CSV peut arriver en text/plain). */
    private function typeLecteur(UploadedFile $fichier): string
    {
        return match (Str::lower($fichier->getClientOriginalExtension())) {
            'xls' => FormatExcel::XLS,
            'csv', 'txt' => FormatExcel::CSV,
            default => FormatExcel::XLSX,
        };
    }

    /** Excel en français enregistre les CSV avec « ; » : on garde le séparateur le plus présent. */
    private function separateurCsv(UploadedFile $fichier): string
    {
        $debut = (string) @file_get_contents($fichier->getRealPath(), false, null, 0, 4096);

        return substr_count($debut, ';') > substr_count($debut, ',') ? ';' : ',';
    }

    /** « CSV (séparateur : point-virgule) » d'Excel est en Windows-1252, pas en UTF-8. */
    private function encodageCsv(UploadedFile $fichier): string
    {
        $contenu = (string) @file_get_contents($fichier->getRealPath());

        return mb_check_encoding($contenu, 'UTF-8') ? 'UTF-8' : 'Windows-1252';
    }

    /** Cherche la ligne d'en-tête (dans les 10 premières) et la position des colonnes. */
    private function trouverEntete(array $lignes): array
    {
        foreach (array_slice($lignes, 0, 10, true) as $index => $cellules) {
            $colonnes = [];
            foreach ($cellules as $position => $valeur) {
                $nom = Str::of(str_replace("\u{FEFF}", '', (string) $valeur))->ascii()->lower()->trim()->value();
                match (true) {
                    $nom === '' => null,
                    str_starts_with($nom, 'matricule') => $colonnes['matricule'] ??= $position,
                    str_starts_with($nom, 'note') => $colonnes['note'] ??= $position,
                    str_starts_with($nom, 'abs') => $colonnes['absence'] ??= $position,
                    str_starts_with($nom, 'comment') || str_starts_with($nom, 'observation') => $colonnes['commentaire'] ??= $position,
                    default => null,
                };
            }
            if (isset($colonnes['matricule'], $colonnes['note'])) {
                return [$index, $colonnes];
            }
        }

        throw ValidationException::withMessages([
            'fichier' => 'Colonnes « Matricule » et « Note » introuvables : partez du modèle Excel.',
        ]);
    }

    /** true / false, ou null si la valeur n'est pas reconnue. */
    private function lireAbsence(mixed $brut): ?bool
    {
        if (is_bool($brut)) {
            return $brut;
        }
        $texte = Str::of((string) $brut)->ascii()->lower()->trim()->value();

        return match (true) {
            in_array($texte, self::VRAI, true) => true,
            in_array($texte, self::FAUX, true) => false,
            default => null,
        };
    }

    /** [valeur|null, absence, erreur|null] ; « ABS » dans la colonne Note vaut absence. */
    private function lireNote(mixed $brut): array
    {
        if ($brut === null || (is_string($brut) && trim($brut) === '')) {
            return [null, false, null];
        }
        if (is_string($brut)) {
            $texte = Str::of($brut)->ascii()->lower()->trim()->value();
            if (in_array($texte, ['abs', 'absent', 'absente', 'a'], true)) {
                return [null, true, null];
            }
            $brut = str_replace([' ', ','], ['', '.'], $texte);
            if (! is_numeric($brut)) {
                return [null, false, "note « {$texte} » illisible, mettez un nombre entre 0 et 20 ou ABS."];
            }
        }
        if (! is_numeric($brut)) {
            return [null, false, 'note illisible, mettez un nombre entre 0 et 20 ou ABS.'];
        }

        $valeur = round((float) $brut, 2);
        if ($valeur < 0 || $valeur > 20) {
            return [null, false, "note {$valeur} hors de l’échelle, elle doit être comprise entre 0 et 20."];
        }

        return [$valeur, false, null];
    }
}
