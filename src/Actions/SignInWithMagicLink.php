<?php

namespace Datalogix\GuardianMagicLink\Actions;

use Datalogix\Guardian\Actions\Concerns\HasModelColumns;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\Guardian\Support\PostAuthenticationFlow;
use Datalogix\GuardianMagicLink\Exceptions\MagicLinkException;
use Datalogix\GuardianMagicLink\Support\Auth\MagicLinks;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class SignInWithMagicLink
{
    use HasModelColumns;

    public function __construct(
        protected MagicLinks $magicLinks,
        protected PostAuthenticationFlow $postAuthenticationFlow,
    ) {}

    public function __invoke(string $token): AuthenticationFlowResult
    {
        $user = $this->magicLinks->consume($token);

        if ($user === null || Guardian::cannotAccess($user)) {
            throw MagicLinkException::invalid();
        }

        // The link reached the address: that is what verifying it means.
        $this->markEmailVerified($user);

        // The authentication steps still run: a link only stands for the password.
        try {
            return $this->postAuthenticationFlow->handle($user, false, 'magic_link');
        } catch (ValidationException $exception) {
            // A step refused to start, like a code that could not be sent: the link is kept to try again.
            $this->magicLinks->release($token, $user);

            throw MagicLinkException::withMessages(['login' => Arr::flatten($exception->errors())]);
        }
    }
}
