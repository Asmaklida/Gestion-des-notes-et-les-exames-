<?php

namespace App\Exports;

use App\Models\Examen;
use App\Services\ImportNotesService;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Modèle de saisie : les étudiants de l'examen, avec les notes déjà saisies. */
class ModeleNotesExport implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    public function __construct(
        protected Examen $examen,
        protected ImportNotesService $import
    ) {}

    public function headings(): array
    {
        return ImportNotesService::ENTETES;
    }

    public function array(): array
    {
        return $this->import->lignesModele($this->examen);
    }

    public function title(): string
    {
        return 'Notes';
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
