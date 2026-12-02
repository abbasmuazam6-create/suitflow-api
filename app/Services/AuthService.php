<?php

namespace App\Services;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    /**
     * Sign a user in with an email address or phone number and issue an API token.
     *
     * @return array{user: User, token: string}
     *
     * @throws ValidationException when the credentials are wrong
     * @throws AuthorizationException when the account or its business is disabled
     */
    public function login(string $login, string $password, ?string $deviceName = null): array
    {
        $user = $this->findUser($login);

        if ($user === null || ! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages([
                'login' => ['These credentials do not match our records.'],
            ]);
        }

        if (! $user->is_active) {
            throw new AuthorizationException('This account has been disabled.');
        }

        if (! $user->is_super_admin) {
            $business = $user->business;

            if ($business === null || ! $business->isActive()) {
                throw new AuthorizationException('This business is not active.');
            }
        }

        $token = $user->createToken($deviceName ?: 'mobile')->plainTextToken;

        return ['user' => $user, 'token' => $token];
    }

    /**
     * Find a user by what they typed in the sign-in box: an email address or a
     * phone number, in any of the formats it may have been written in.
     */
    public function findUser(string $login): ?User
    {
        $login = trim($login);

        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            return User::query()->where('email', Str::lower($login))->first();
        }

        return User::query()->where('phone', PhoneNumber::normalize($login))->first();
    }
}
