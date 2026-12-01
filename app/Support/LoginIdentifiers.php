<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Puts the sign-in fields of a request into the form the User model stores
 * them in (lowercase email, digits-only phone, empty becomes null), so that
 * uniqueness rules compare like with like.
 */
final class LoginIdentifiers
{
    /**
     * Only the fields that are present are touched; anything that is not a
     * string is left alone so validation can reject it.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        if (isset($data['email']) && is_string($data['email'])) {
            $email = Str::lower(trim($data['email']));
            $data['email'] = $email === '' ? null : $email;
        }

        if (isset($data['phone']) && is_string($data['phone'])) {
            $phone = PhoneNumber::normalize($data['phone']);
            $data['phone'] = in_array($phone, ['', '+'], true) ? null : $phone;
        }

        return $data;
    }
}
