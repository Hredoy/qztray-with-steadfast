<?php

namespace App\Http\Controllers\API\Mobile;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\MobileData;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json(['message' => 'Invalid credentials.'], 422);
        }

        $plainTextToken = Str::random(80);

        $token = $user->apiTokens()->create([
            'name' => $data['device_name'] ?? 'android',
            'token_hash' => hash('sha256', $plainTextToken),
            'last_used_at' => now(),
        ]);

        return response()->json([
            'token' => $plainTextToken,
            'token_type' => 'Bearer',
            'user' => MobileData::user($user),
            'token_meta' => [
                'id' => $token->id,
                'name' => $token->name,
            ],
        ]);
    }

    public function me(Request $request)
    {
        return response()->json([
            'user' => MobileData::user($request->user()),
        ]);
    }

    public function logout(Request $request)
    {
        /** @var ApiToken|null $token */
        $token = $request->attributes->get('apiToken');

        if ($token) {
            $token->delete();
        }

        return response()->json(['message' => 'Logged out.']);
    }
}
