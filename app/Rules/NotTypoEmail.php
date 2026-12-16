<?php

namespace App\Rules;

use App\Services\EmailTypoChecker;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Rejects addresses on a mistyped provider domain (gamil.com, icoud.com...), suggesting the fix. */
class NotTypoEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ($suggestion = EmailTypoChecker::suggest($value))) {
            $fail("This email looks mistyped. Did you mean {$suggestion}?");
        }
    }
}
