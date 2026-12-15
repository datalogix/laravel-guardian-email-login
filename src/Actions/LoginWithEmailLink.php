<?php

namespace Datalogix\GuardianEmailLogin\Actions;

use Datalogix\Guardian\Actions\Concerns\MarksEmailVerified;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class LoginWithEmailLink
{
    use MarksEmailVerified;

    public function __construct(
        protected EmailLinks $emailLinks,
        protected PostAuthenticationFlow $postAuthenticationFlow,
    ) {}

    public function __invoke(string $token): PostAuthenticationFlowResult
    {
        $user = $this->emailLinks->consume($token);

        if (! $user instanceof Model || Guardian::cannotAccess($user)) {
            throw EmailLoginException::invalid();
        }

        // The link reached the address: that is what verifying it means.
        $this->markEmailVerified($user);

        // The authentication steps still run: a link only stands for the password.
        try {
            return $this->postAuthenticationFlow->handle(new LoginAttempt($user, false, 'email_link'));
        } catch (ValidationException $exception) {
            // A step refused to start, like a code that could not be sent: the link is kept to try again.
            $this->emailLinks->release($token, $user);

            throw EmailLoginException::withMessages(['identifier' => Arr::flatten($exception->errors())]);
        }
    }
}
