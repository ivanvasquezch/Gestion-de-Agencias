<?php

namespace App\Actions\Identity;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class StartSession
{
    public function execute(#[SensitiveParameter] array $credentials, Session $session, string $traceId): User
    {
        $guard = Auth::guard('web');
        $authenticated = $guard->attemptWhen($credentials, fn (User $user): bool => $user->enabled, false);

        if (! $authenticated) {
            throw ValidationException::withMessages(['email' => 'Las credenciales no son válidas.']);
        }

        $session->regenerate();
        $user = $guard->user();
        Log::info('identity_session_started', ['user_id' => $user->id, 'trace_id' => $traceId]);

        return $user;
    }
}
