<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\Guardian\Testing\Fixtures\Steps\AcceptTermsStep;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailLink;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinks;
use Datalogix\GuardianEmailLogin\Tests\Fixtures\RefusingStep;

use function Orchestra\Testbench\Pest\defineEnvironment;

// A link only stands for the password: the authentication steps, like a second factor, still run.

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(EmailLoginPlugin::make())->authenticationStep('terms', AcceptTermsStep::class)->default()]);
});

test('the authentication steps still run', function () {
    $user = $this->createUser(['name' => 'Needs Terms', 'email_verified_at' => now()]);
    $token = app(EmailLinks::class)->issue($user, 15);

    expect(app(LoginWithEmailLink::class)($token))->toEqual(PostAuthenticationFlowResult::pending('terms'));

    expect(Guardian::isAuthenticated())->toBeFalse();
});

test('a link whose step refuses to start is kept to try again', function () {
    Guardian::getDefaultFortress()->authenticationStep('refusing', RefusingStep::class);
    $user = $this->createUser(['email_verified_at' => now()]);
    $token = app(EmailLinks::class)->issue($user, 15);

    try {
        app(LoginWithEmailLink::class)($token);
        $this->fail('The step refused, but the user was logged in.');
    } catch (EmailLoginException $exception) {
        expect($exception->errors()['identifier'])->toBe(['Too many codes sent.']);
    }

    expect($user->is(app(EmailLinks::class)->peek($token)))->toBeTrue();
});
