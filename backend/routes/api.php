<?php

use App\Http\Controllers\Api\AnalyseController;
use App\Http\Controllers\Api\AnneeUniversitaireController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\DeliberationController;
use App\Http\Controllers\Api\EnseignantController;
use App\Http\Controllers\Api\EtudiantController;
use App\Http\Controllers\Api\ExamenController;
use App\Http\Controllers\Api\ExportController;
use App\Http\Controllers\Api\FiliereController;
use App\Http\Controllers\Api\JournalController;
use App\Http\Controllers\Api\JuryController;
use App\Http\Controllers\Api\ReclamationController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\MotDePasseController;
use App\Http\Controllers\Api\NoteController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ResultatController;
use App\Http\Controllers\Api\SemestreController;
use App\Http\Controllers\Api\SessionDeliberationController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\AffectationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Toutes les réponses Spotify-like passent par App\Support\ApiResponse :
 * { success, message?, data } en cas de succès, { success, message, errors? } sinon.
 */
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

// Mot de passe oublié (public) : limité par adresse IP, en plus de la limite
// d'un e-mail par minute et par compte appliquée par Laravel.
Route::post('/mot-de-passe/oublie', [MotDePasseController::class, 'demander'])->middleware('throttle:3,1');
Route::post('/mot-de-passe/reinitialiser', [MotDePasseController::class, 'reinitialiser'])->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
    // Photo de profil : 10 envois par minute au plus (traitement d'image côté serveur).
    Route::post('/profile/photo', [ProfileController::class, 'photo'])->middleware('throttle:10,1');
    Route::delete('/profile/photo', [ProfileController::class, 'supprimerPhoto']);
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Cloche : notifications de l'utilisateur connecté (tous les rôles).
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/tout-lu', [NotificationController::class, 'toutMarquerLu']);
    Route::post('/notifications/{id}/lue', [NotificationController::class, 'marquerLue']);

    // Consultation commune (filtrée selon le rôle dans les contrôleurs).
    Route::get('/examens', [ExamenController::class, 'index']);
    // Agenda : déclaré avant /examens/{id}.
    Route::get('/examens/agenda', [ExamenController::class, 'agenda']);
    Route::get('/examens/agenda.ics', [ExamenController::class, 'agendaIcs']);
    Route::get('/examens/{id}', [ExamenController::class, 'show']);
    Route::get('/notes', [NoteController::class, 'index']);
    Route::get('/notes/{id}', [NoteController::class, 'show']);
    Route::get('/filieres', [FiliereController::class, 'index']);
    Route::get('/semestres', [SemestreController::class, 'index']);
    Route::get('/annees-universitaires', [AnneeUniversitaireController::class, 'index']);
    Route::get('/modules', [ModuleController::class, 'index']);

    Route::get('/exports/releve/{id}', [ExportController::class, 'releve']);

    // Déclaré avant /resultats/{id} pour éviter une correspondance d'URL.
    Route::get('/reclamations', [ReclamationController::class, 'index'])->middleware('role:etudiant,enseignant,administrateur');
    Route::post('/reclamations', [ReclamationController::class, 'store'])->middleware(['role:etudiant', 'throttle:10,1']);
    Route::post('/reclamations/{id}/traiter', [ReclamationController::class, 'traiter'])->middleware('role:enseignant,administrateur');

    Route::middleware('role:etudiant')->group(function () {
        Route::get('/resultats/mes-resultats', [ResultatController::class, 'mesResultats']);
    });

    // Espace enseignant
    Route::middleware('role:administrateur,enseignant,jury')->group(function () {
        Route::get('/examens/{id}/etudiants', [ExamenController::class, 'etudiants']);
    });
    Route::middleware('role:administrateur,enseignant')->group(function () {
        Route::get('/mes-modules', [ExamenController::class, 'mesModules']);
        Route::get('/mes-examens', [ExamenController::class, 'mesExamens']);
        Route::get('/suivi-notes', [ExamenController::class, 'suivi']);
        Route::post('/notes', [NoteController::class, 'store']);
        Route::post('/notes/valider', [NoteController::class, 'valider']);
        Route::get('/examens/{id}/modele-notes', [NoteController::class, 'modele']);
        Route::post('/examens/{id}/import-notes', [NoteController::class, 'importer']);
        Route::put('/notes/{id}', [NoteController::class, 'update']);
        Route::delete('/notes/{id}', [NoteController::class, 'destroy']);
    });

    // Administration
    Route::middleware('role:administrateur')->group(function () {
        Route::apiResource('etudiants', EtudiantController::class);
        Route::post('/etudiants/{id}/activer', [EtudiantController::class, 'activer']);
        Route::apiResource('enseignants', EnseignantController::class);
        Route::apiResource('jurys', JuryController::class)->except(['index']);
        Route::apiResource('utilisateurs', UserController::class);
        Route::post('/utilisateurs/{id}/toggle-active', [UserController::class, 'toggleActive']);
        Route::apiResource('filieres', FiliereController::class)->except(['index']);
        Route::apiResource('semestres', SemestreController::class)->except(['index']);
        Route::apiResource('annees-universitaires', AnneeUniversitaireController::class)->except(['index']);
        Route::apiResource('modules', ModuleController::class)->except(['index']);
        Route::apiResource('affectations', AffectationController::class);
        Route::post('/examens', [ExamenController::class, 'store']);
        Route::put('/examens/{id}', [ExamenController::class, 'update']);
        Route::delete('/examens/{id}', [ExamenController::class, 'destroy']);
        Route::post('/examens/{id}/rappel', [ExamenController::class, 'rappel'])->middleware('throttle:10,1');
        Route::post('/deliberations/{id}/rouvrir', [DeliberationController::class, 'rouvrir']);
        Route::get('/journal', [JournalController::class, 'index']);
        Route::get('/journal/actions', [JournalController::class, 'actions']);
    });

    // Jury et administration
    Route::middleware('role:administrateur,jury')->group(function () {
        // Liste des membres du jury : nécessaire au jury pour composer une session.
        Route::get('/jurys', [JuryController::class, 'index']);
        Route::apiResource('sessions-deliberation', SessionDeliberationController::class);
        Route::post('/sessions-deliberation/{id}/preparer', [SessionDeliberationController::class, 'preparer']);
        Route::post('/sessions-deliberation/{id}/valider', [SessionDeliberationController::class, 'valider']);
        Route::post('/sessions-deliberation/{id}/publier', [SessionDeliberationController::class, 'publier']);
        Route::get('/sessions-deliberation/{id}/resultats', [SessionDeliberationController::class, 'resultats']);
        Route::get('/deliberations', [DeliberationController::class, 'index']);
        Route::get('/deliberations/{id}', [DeliberationController::class, 'show']);
        Route::put('/deliberations/{id}', [DeliberationController::class, 'update']);
        Route::post('/deliberations/{id}/valider', [DeliberationController::class, 'valider']);
        Route::get('/analyses', [AnalyseController::class, 'index']);
        Route::get('/analyses/{id}', [AnalyseController::class, 'show']);
        Route::get('/resultats', [ResultatController::class, 'index']);
        Route::get('/resultats/{id}', [ResultatController::class, 'show']);
        Route::get('/exports/proces-verbal/{id}', [ExportController::class, 'procesVerbal']);
    });
});

Route::get('/{any}', function (Request $request) {
    return response()->json([
        'success' => false,
        'message' => 'Endpoint API introuvable.',
    ], 404);
})->where('any', '.*');
