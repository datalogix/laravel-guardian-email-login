<?php

namespace Datalogix\GuardianEmailLogin\Tests\Fixtures;

use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Testing\Fixtures\Steps\AcceptTermsStep;
use Illuminate\Validation\ValidationException;

/**
 * Required for everyone, and refuses to start, like a code that could not be sent.
 */
class RefusingStep extends AcceptTermsStep
{
    public function isRequired(LoginAttempt $login): bool
    {
        return true;
    }

    public function start(LoginAttempt $login): void
    {
        throw ValidationException::withMessages(['code' => 'Too many codes sent.']);
    }
}
