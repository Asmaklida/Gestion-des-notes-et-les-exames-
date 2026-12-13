<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\JournalActiviteResource;
use App\Models\JournalActivite;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

/** Consultation du journal d'activité (administrateur, lecture seule). */
class JournalController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'categorie' => ['nullable', 'in:notes,deliberations,reclamations,comptes'],
            'action' => ['nullable', 'string', 'max:40'],
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date'],
        ]);

        $query = JournalActivite::query();

        if ($request->filled('categorie')) {
            $query->where('categorie', $request->string('categorie'));
        }
        if ($request->filled('action')) {
            $query->where('action', $request->string('action'));
        }
        if ($request->filled('du')) {
            $query->where('created_at', '>=', $request->date('du')->startOfDay());
        }
        if ($request->filled('au')) {
            $query->where('created_at', '<=', $request->date('au')->endOfDay());
        }

        return ApiResponse::paginate(
            $this->liste($request, $query, ['description', 'auteur'], ['id', 'created_at']),
            JournalActiviteResource::class
        );
    }

    /** Actions disponibles pour les filtres de la page. */
    public function actions()
    {
        return ApiResponse::success(collect(JournalActivite::ACTIONS)
            ->map(fn ($a, $code) => ['value' => $code, 'categorie' => $a[0], 'label' => $a[1]])
            ->values());
    }
}
