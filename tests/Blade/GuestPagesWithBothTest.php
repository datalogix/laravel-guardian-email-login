<?php

namespace Datalogix\GuardianEmailLogin\Tests\Blade;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(EmailLoginPlugin::make(mode: 'both'))->emailVerification(isRequired: false)->default()]);
});

test('both modes tell of the link and the code', function () {
    $this->get('/login/email')->assertOk()
        ->assertSee(__('We will e-mail you a link and a code that log you in, no password needed.'))
        ->assertSee(__('Send login link'))
        ->assertDontSee('name="code"', false);

    app(EmailCodes::class)->issue(($user = $this->createUser())->email, $user, 10);

    $this->get('/login/email')->assertOk()->assertSee(__('Enter the 6-digit code we e-mailed you, or open the link in the e-mail.'));
});
