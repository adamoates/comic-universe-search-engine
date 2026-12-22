<?php

namespace App\Http\Controllers;

use App\Models\ComicNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-user release notifications (T10), ported from the notification
 * routes in api/routes/releases.js: the same response shapes and the
 * "Notification not found" message, scoped to the authenticated user.
 * The list shows the newest 100 like Express (which keeps only the last
 * 100), while `unread` counts every unread row, not just the page.
 */
class NotificationController extends Controller
{
    private const LIST_LIMIT = 100;

    /**
     * GET /api/releases/notifications — the user's notifications, newest
     * first, capped at 100, plus the total unread count.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $notifications = ComicNotification::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get();

        $unread = ComicNotification::where('user_id', $user->id)->unread()->count();

        return response()->json([
            'notifications' => $notifications,
            'unread' => $unread,
        ]);
    }

    /**
     * PUT /api/releases/notifications/{id}/read — always scoped to the
     * user, so another user's id is a 404, never a success.
     */
    public function markRead(Request $request, int $id): JsonResponse
    {
        $notification = ComicNotification::where('user_id', $request->user()->id)->where('id', $id)->first();

        if (! $notification) {
            abort(404, 'Notification not found');
        }

        $notification->update(['read' => true]);

        return response()->json(['success' => true]);
    }

    /**
     * PUT /api/releases/notifications/read-all — marks only the
     * caller's rows read. Registered before {id}/read in routes/api.php.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        ComicNotification::where('user_id', $request->user()->id)->update(['read' => true]);

        return response()->json(['success' => true]);
    }
}
