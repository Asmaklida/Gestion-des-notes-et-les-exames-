<?php

namespace App\Exports;

use App\Http\Resources\DeliberationResource;
use App\Models\SessionDeliberation;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProcesVerbalExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles
{
    public function __construct(protected int $sessionId) {}

    public function headings(): array
    {
        return ['Matricule', 'Nom et prénom', 'Moyenne générale', 'Mention', 'Décision proposée',
            'Décision finale', 'Validée', 'Justification'];
    }

    public function array(): array
    {
        $session = SessionDeliberation::with(['filiere', 'semestre', 'anneeUniversitaire', 'deliberations.etudiant.user'])
            ->findOrFail($this->sessionId);

        // ResourceCollection::resolve() renvoie un tableau : on le réencapsule
        // dans une collection pour appliquer la transformation des lignes.
        return collect(DeliberationResource::collection($session->deliberations)->resolve())
            ->map(fn ($d) => [
                $d['matricule'],
                $d['nom_complet'],
                $d['moyenne_generale'] ?? 'Résultat incomplet',
                $d['mention'],
                ($d['decision_proposee'] ?? '').(! empty($d['resultat_snapshot']['compensation']) ? ' (par compensation)' : ''),
                $d['decision_finale'] ?? '',
                $d['est_validee'] ? 'Oui' : 'Non',
                $d['justification'] ?? '',
            ])->all();
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
