<?php

namespace Datalogix\GuardianEmailLogin\Tests\Blade;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(EmailLoginPlugin::make(mode: 'code'))->emailVerification(isRequired: false)->default()]);
});

test('the email code page', function () {
    $this->assertRendersInBothLanguages(fn () => $this->get('/login'), ['E-mail me a login code']);
    $this->assertRendersInBothLanguages(fn () => $this->get('/login/email'), [
        'Log in with a code',
        'Send login code',
    ]);

    app(EmailCodes::class)->issue(($user = $this->createUser())->email, $user, 10);

    $this->assertRendersInBothLanguages(fn () => $this->get('/login/email'), [
        'Enter the code',
        'Enter the 6-digit code we e-mailed you.',
        'Use another login',
    ]);
    $this->get('/login/email')
        ->assertSee('name="code"', false)
        ->assertSee('wire:submit="verifyCode"', false)
        ->assertSee('wire:click="cancelCode"', false)
        ->assertDontSee('Send login code')
        ->assertDontSee('Log in with password');
});
