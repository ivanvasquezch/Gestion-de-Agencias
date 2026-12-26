<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\EndSession;
use App\Actions\Identity\StartSession;
use App\Domain\Identity\AuthenticatedUserResponse;
use App\Domain\Identity\LoginRequest;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SessionController extends Controller
{
    public function login(LoginRequest $request, StartSession $start): JsonResponse
    {
        $user = $start->execute($request->validated(), $request->session(), $request->attributes->get('trace_id'));

        return (new AuthenticatedUserResponse($user))->response()->header('Cache-Control', 'no-store, private');
    }

    public function logout(Request $request, EndSession $end): Response
    {
        $end->execute($request->session(), $request->attributes->get('trace_id'));

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    public function getCurrentUser(Request $request): JsonResponse
    {
        return (new AuthenticatedUserResponse($request->user()))->response()->header('Cache-Control', 'no-store, private');
    }
}
