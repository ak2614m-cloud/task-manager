<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        // New accounts are always normal users. Admins are created by the seeder.
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'], // hashed by the model cast
            'role_id' => Role::firstOrCreate(['name' => 'user'])->id,
        ]);

        $token = auth('api')->login($user);

        return $this->tokenResponse($token, $user, 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        // attempt() checks the password hash for us (like password_verify)
        $token = auth('api')->attempt($credentials);

        if (! $token) {
            return response()->json(['message' => 'Wrong email or password.'], 401);
        }

        return $this->tokenResponse($token, auth('api')->user());
    }

    public function me()
    {
        return response()->json($this->userData(auth('api')->user()));
    }

    // Swap the current token for a new one. Works even if the token has just
    // expired, as long as it is still inside the refresh window (JWT_REFRESH_TTL).
    // The old token is blacklisted.
    public function refresh()
    {
        try {
            $token = auth('api')->refresh();
        } catch (\Exception $e) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $user = auth('api')->setToken($token)->user();

        return $this->tokenResponse($token, $user);
    }

    // Puts the token on the blacklist so it can't be used again
    public function logout()
    {
        auth('api')->logout();

        return response()->json(['message' => 'Logged out.']);
    }

    private function tokenResponse(string $token, User $user, int $status = 200)
    {
        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => auth('api')->factory()->getTTL() * 60, // in seconds
            'user' => $this->userData($user),
        ], $status);
    }

    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->name,
        ];
    }
}
