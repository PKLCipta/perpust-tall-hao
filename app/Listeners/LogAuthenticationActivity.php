<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Spatie\Activitylog\Models\Activity;

class LogAuthenticationActivity
{
    public function handle(object $event): void
    {
        if ($event instanceof Login) {
            $user = $event->user;

            activity('authentication')
                ->causedBy($user)
                ->event('login')
                ->withProperties([
                    'role' => $user->role,
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ])
                ->log($user->name . ' berhasil login');

            return;
        }

        if ($event instanceof Logout) {
            $user = $event->user;

            if (! $user) {
                return;
            }

            activity('authentication')
                ->causedBy($user)
                ->event('logout')
                ->withProperties([
                    'role' => $user->role,
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ])
                ->log($user->name . ' berhasil logout');
        }
    }
}
