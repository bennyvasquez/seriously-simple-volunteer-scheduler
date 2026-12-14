<?php

namespace App\Http\Requests;

use Laravel\Fortify\Http\Requests\LoginRequest;

/** Fortify's password sign-in request with its own message for an empty password. Everywhere else an empty password is a new one, and lang/en/validation.php says "Choose a password." FortifyServiceProvider puts it in place of Fortify's. */
class PasswordLoginRequest extends LoginRequest
{
    /** @return array<string, string> */
    public function messages(): array
    {
        return ['password.required' => 'Enter your password.'];
    }
}
