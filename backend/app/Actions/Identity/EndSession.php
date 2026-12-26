<?php

namespace App\Actions\Identity;

use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class EndSession
{
    public function execute(Session $session, string $traceId): void
    {
        $userId = Auth::guard('web')->id();
        Auth::guard('web')->logout();
        $session->invalidate();
        $session->regenerateToken();
        Auth::forgetGuards();
        Log::info('identity_session_ended', ['user_id' => $userId, 'trace_id' => $traceId]);
    }
}
