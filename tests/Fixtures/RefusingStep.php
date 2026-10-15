<?php

namespace Datalogix\GuardianMagicLink\Tests\Fixtures;

use Datalogix\Guardian\Support\SignIn;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Steps\AcceptTermsStep;
use Illuminate\Validation\ValidationException;

/**
 * Required for everyone, and refuses to start, like a code that could not be sent.
 */
class RefusingStep extends AcceptTermsStep
{
    public function isRequired(SignIn $signIn): bool
    {
        return true;
    }

    public function start(SignIn $signIn): void
    {
        throw ValidationException::withMessages(['code' => 'Too many codes sent.']);
    }
}
