<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Cloche de l'application : notifications de l'utilisateur connecté uniquement.
 */
class NotificationController extends Controller
{
    private const LIMITE = 30;

    public function index(Request $request)
    {
        $user = $request->user();

        return ApiResponse::success([
            'non_lues' => $user->unreadNotifications()->count(),
            'notifications' => $user->notifications()->limit(self::LIMITE)->get()
                ->map(fn (DatabaseNotification $n) => $this->format($n))->values(),
        ]);
    }

    public function marquerLue(Request $request, string $id)
    {
        // Recherche limitée aux notifications de l'utilisateur : 404 pour celles des autres.
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return ApiResponse::success($this->format($notification->refresh()));
    }

    public function toutMarquerLu(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return ApiResponse::success(['non_lues' => 0], 'Toutes les notifications sont marquées comme lues.');
    }

    private function format(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->data['type'] ?? null,
            'titre' => $notification->data['titre'] ?? '',
            'message' => $notification->data['message'] ?? '',
            'lien' => $notification->data['lien'] ?? null,
            'lue' => $notification->read_at !== null,
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
