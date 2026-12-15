<?php

namespace Datalogix\GuardianEmailLogin\Tests\Blade;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

pest()->group('livewire');

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(EmailLoginPlugin::make())->emailVerification(isRequired: false)->default()]);
});

test('login links to the email login page', function () {
    $this->assertRendersInBothLanguages(fn () => $this->get('/login'), ['E-mail me a login link']);
});

test('the email login page', function () {
    $this->assertRendersInBothLanguages(fn () => $this->get('/login/email'), [
        'Log in with a link',
        'Send login link',
        'Log in with password',
    ]);
});

test('the slots are placed like those of the inertia page', function () {
    Guardian::getCurrentOrDefaultFortress()
        ->slot('email-login.before', 'before', livewire: fn () => '<p>slot: before</p>')
        ->slot('email-login.after', 'after', livewire: fn () => '<p>slot: after</p>');

    $this->get('/login/email')->assertOk()->assertSeeInOrder([
        'Log in with a link',
        'slot: before',
        'name="identifier"',
        'slot: after',
        'Log in with password',
    ], false);
});
