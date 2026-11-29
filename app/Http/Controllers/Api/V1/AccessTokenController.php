<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IssueTokenRequest;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Issues and revokes Sanctum personal access tokens. Each device gets its
 * own token, so signing out of one client never affects the others.
 */
class AccessTokenController extends Controller
{
    public const TOKEN_TTL_DAYS = 30;

    public function store(IssueTokenRequest $request): JsonResponse
    {
        $user = $request->authenticatedUser();
        $expiresAt = now()->addDays(self::TOKEN_TTL_DAYS);

        $token = $user->createToken($request->string('device_name')->trim()->value(), ['*'], $expiresAt);

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toIso8601String(),
            'user' => new UserResource($user),
        ], Response::HTTP_CREATED);
    }

    public function destroy(Request $request): Response
    {
        // The API is stateless (no session guard), so the request is always
        // authenticated by a personal access token: revoke only that one.
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
