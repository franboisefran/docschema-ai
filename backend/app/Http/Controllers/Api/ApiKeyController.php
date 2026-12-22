<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreApiKeyRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class ApiKeyController extends Controller
{
    public function index(): JsonResponse
    {
        $tokens = PersonalAccessToken::query()
            ->latest()
            ->get()
            ->map(static fn (PersonalAccessToken $token): array => [
                'id' => $token->id,
                'name' => $token->name,
                'abilities' => $token->abilities ?? ['*'],
                'last_used_at' => $token->last_used_at?->toISOString(),
                'expires_at' => $token->expires_at?->toISOString(),
                'created_at' => $token->created_at?->toISOString(),
            ]);

        return response()->json(['data' => $tokens]);
    }

    public function store(StoreApiKeyRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $owner = $request->user() ?? $this->resolveWorkspaceUser();

        $abilities = $validated['abilities'] ?? [
            'templates:read',
            'extractions:read',
            'extractions:write',
            'batches:read',
            'batches:write',
        ];

        $expiresAt = isset($validated['expires_in_days'])
            ? now()->addDays((int) $validated['expires_in_days'])
            : null;

        $newToken = $owner->createToken($validated['name'], $abilities, $expiresAt);

        return response()->json([
            'data' => [
                'id' => $newToken->accessToken->id,
                'name' => $newToken->accessToken->name,
                'abilities' => $newToken->accessToken->abilities ?? $abilities,
                'expires_at' => $newToken->accessToken->expires_at?->toISOString(),
                'created_at' => $newToken->accessToken->created_at?->toISOString(),
            ],
            'meta' => [
                'plain_text_token' => $newToken->plainTextToken,
            ],
        ], 201);
    }

    public function destroy(int $apiKey): JsonResponse
    {
        $token = PersonalAccessToken::query()->findOrFail($apiKey);
        $token->delete();

        return response()->json(status: 204);
    }

    private function resolveWorkspaceUser(): User
    {
        return User::query()->firstOrCreate(
            ['email' => 'integrations@docschema.local'],
            [
                'name' => 'DocSchema Integrations',
                'password' => bcrypt(Str::random(32)),
                'email_verified_at' => now(),
            ],
        );
    }
}
