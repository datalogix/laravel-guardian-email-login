<?php

namespace Datalogix\GuardianMagicLink\Exceptions;

use Datalogix\Guardian\Exceptions\Concerns\HasRateLimitedMessage;
use Illuminate\Validation\ValidationException;

class MagicLinkException extends ValidationException
{
    use HasRateLimitedMessage;

    public static function invalid(): static
    {
        return static::withMessages([
            'login' => [__('This sign-in link is invalid, expired or was already used. Ask for another one.')],
        ]);
    }

    public static function rateLimited(int $seconds): static
    {
        return static::rateLimitedMessage('login', $seconds);
    }
}
