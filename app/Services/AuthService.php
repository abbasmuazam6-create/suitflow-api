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

        // Anything with an "@" is an email (even one without a dot, like
        // ali@shop); everything else is a phone number.
        if (str_contains($login, '@')) {
            return User::query()->where('email', Str::lower($login))->first();
        }

        return User::query()->whereIn('phone', $this->phoneVariants($login))->first();
    }

    /**
     * The same Pakistani number is written 0300…, 92300… and +92300…; accept
     * any of them for whichever form was stored.
     *
     * @return list<string>
     */
    private function phoneVariants(string $login): array
    {
        $phone = PhoneNumber::normalize($login);
        $digits = ltrim($phone, '+');
        $local = match (true) {
            str_starts_with($digits, '92') && strlen($digits) === 12 => substr($digits, 2),
            str_starts_with($digits, '0') && strlen($digits) === 11 => substr($digits, 1),
            default => null,
        };

        if ($local === null) {
            return [$phone];
        }

        return [$phone, '0'.$local, '92'.$local, '+92'.$local];
    }
}
