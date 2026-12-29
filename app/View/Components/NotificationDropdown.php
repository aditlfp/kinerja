<?php

namespace App\View\Components;

use App\Services\WorkOrderInbox;
use Illuminate\View\Component;
use Illuminate\View\View;

class NotificationDropdown extends Component
{
    public function render(): View
    {
        $user = auth()->user();

        $notifications = $user ? WorkOrderInbox::feed($user, 10) : collect();
        $unreadCount = $user ? $user->unreadNotifications()->count()
            + $notifications->filter(fn ($n) => $n->pending_evidence && $n->read_at)->count() : 0;

        return view('components.notification-dropdown', [
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
        ]);
    }
}
