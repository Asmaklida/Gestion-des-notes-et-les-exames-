<?php

namespace App\Http\Controllers\Api;

use App\Exports\ProcesVerbalExport;
use App\Exports\ReleveExport;
use App\Http\Controllers\Controller;
use App\Models\Etudiant;
use App\Models\SessionDeliberation;
use App\Services\ResultatService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PDF;

class ExportController extends Controller
{
    public function __construct(protected ResultatService $resultats) {}

    /** Relevé de notes individuel (PDF ou Excel). */
    public function releve(Request $request, int $etudiantId)
    {
        $etudiant = Etudiant::with('user')->findOrFail($etudiantId);

        if ($request->user()->estEtudiant() && $request->user()->etudiant?->id !== $etudiant->id) {
            return ApiResponse::error('Vous ne pouvez télécharger que votre propre relevé de notes.', 403);
        }

        $sessionId = $request->filled('session_id') ? $request->integer('session_id') : null;
        $resultat = $this->resultats->resultatPourEtudiant($etudiant, $sessionId);
        if (! $resultat['disponible']) {
            throw ValidationException::withMessages(['export' => $resultat['message']]);
        }

        $format = strtolower((string) $request->query('format', 'pdf'));

        if ($format === 'xlsx') {
            return Excel::download(
                new ReleveExport($etudiant->id, $this->resultats, $sessionId),
                'releve-'.$etudiant->matricule.'.xlsx'
            );
        }

        $pdf = PDF::loadView('pdf.releve', ['resultat' => $resultat])
            ->setPaper('a4', 'portrait');

        return $pdf->download('releve-'.$etudiant->matricule.'.pdf');
    }

    /** Procès-verbal de délibération (PDF ou Excel). */
    public function procesVerbal(Request $request, int $sessionId)
    {
        $session = SessionDeliberation::with([
            'filiere', 'semestre', 'anneeUniversitaire',
            'membres', 'deliberations.etudiant.user',
        ])->findOrFail($sessionId);
        $this->authorize('voirSession', $session);

        $format = strtolower((string) $request->query('format', 'pdf'));

        if ($format === 'xlsx') {
            return Excel::download(new ProcesVerbalExport($session->id), 'proces-verbal-'.$session->id.'.xlsx');
        }

        $deliberations = $session->deliberations()->with('etudiant.user')->get();
        $stats = [
            'total' => $deliberations->count(),
            'admis' => $deliberations->where('decision_finale', 'admis')->count(),
            'rattrapage' => $deliberations->where('decision_finale', 'rattrapage')->count(),
            'ajourne' => $deliberations->where('decision_finale', 'ajourne')->count(),
        ];

        $pdf = PDF::loadView('pdf.proces-verbal', [
            'session' => $session,
            'deliberations' => $deliberations,
            'stats' => $stats,
        ])->setPaper('a4', 'landscape');

        return $pdf->download('proces-verbal-'.$session->id.'.pdf');
    }
}
