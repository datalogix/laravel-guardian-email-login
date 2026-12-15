<?php

namespace Datalogix\GuardianEmailLogin\Exceptions;

use Datalogix\Guardian\Exceptions\Concerns\HasRateLimitedMessage;
use Illuminate\Validation\ValidationException;

class EmailLoginException extends ValidationException
{
    use HasRateLimitedMessage;

    public static function invalid(): static
    {
        return static::withMessages([
            'identifier' => [__('This login link is invalid, expired or was already used. Ask for another one.')],
        ]);
    }

    public static function invalidCode(): static
    {
        return static::withMessages([
            'code' => [__('This login code is invalid or expired. Check it, or ask for another one.')],
        ]);
    }

    public static function rateLimited(int $seconds): static
    {
        return static::withRateLimitedMessage('identifier', $seconds);
    }

    public static function codeRateLimited(int $seconds): static
    {
        return static::withRateLimitedMessage('code', $seconds);
    }
}
