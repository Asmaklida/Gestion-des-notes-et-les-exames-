<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SessionDeliberation;
use App\Services\AnalyseService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Analyse des résultats : administration (toutes les sessions) et jury (ses sessions). */
class AnalyseController extends Controller
{
    public function __construct(protected AnalyseService $analyse) {}

    /** Sessions préparées, avec moyenne et taux de réussite, pour les comparer. */
    public function index(Request $request)
    {
        $sessions = $this->sessionsVisibles($request)
            ->has('deliberations')
            ->with(['filiere', 'semestre', 'anneeUniversitaire', 'deliberations'])
            ->get()
            ->sortBy(fn (SessionDeliberation $s) => [$s->anneeUniversitaire?->libelle, $s->filiere?->code, $s->semestre?->numero])
            ->map(fn (SessionDeliberation $s) => $this->analyse->resume($s))
            ->values();

        return ApiResponse::success($sessions->all());
    }

    public function show(Request $request, int $id)
    {
        $session = $this->sessionsVisibles($request)->find($id);
        if (! $session) {
            abort(SessionDeliberation::whereKey($id)->exists() ? 403 : 404,
                'Cette session ne fait pas partie de vos sessions de délibération.');
        }

        return ApiResponse::success($this->analyse->analyser($session));
    }

    private function sessionsVisibles(Request $request): Builder
    {
        $user = $request->user();

        return SessionDeliberation::query()
            ->when($user->estJury(), fn ($q) => $q->whereHas('membres', fn ($m) => $m->where('users.id', $user->id)));
    }
}
