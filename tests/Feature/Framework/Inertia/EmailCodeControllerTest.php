<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Datalogix\GuardianEmailLogin\Tests\Concerns\ReadsEmailLoginNotifications;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsEmailLoginNotifications::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->plugin(EmailLoginPlugin::make(mode: 'code'))->default()]);
});

beforeEach(function () {
    Notification::fake();
});

test('the login offers the code', function () {
    $this->assertInertiaPage($this->inertiaGet('/login'), 'Guardian/Login', ['emailLoginMode' => 'code']);
});

test('the page asks for the login then for the code', function () {
    $user = $this->createUser();

    $this->assertInertiaPage($this->inertiaGet('/login/email'), 'Guardian/EmailLogin', [
        'mode' => 'code',
        'codeStep' => false,
        'endpoints.code' => url('/login/email/code'),
        'endpoints.cancel-code' => url('/login/email/code'),
    ]);

    $this->inertiaPost('/login/email', ['identifier' => $user->email])->assertRedirect(url('/login/email'));

    $this->assertInertiaPage($this->inertiaGet('/login/email'), 'Guardian/EmailLogin', ['codeStep' => true]);
});

test('the code logs in', function () {
    $user = $this->createUser();
    $this->inertiaPost('/login/email', ['identifier' => $user->email]);

    $this->inertiaPost('/login/email/code', ['code' => $this->codeSentTo($user)])->assertRedirect();

    $this->assertAuthenticatedAs($user);
});

test('a wrong code stays on the code', function () {
    $user = $this->createUser();
    $this->inertiaPost('/login/email', ['identifier' => $user->email]);
    $wrong = $this->codeSentTo($user) === '000000' ? '111111' : '000000';

    $this->from('/login/email')->inertiaPost('/login/email/code', ['code' => $wrong])->assertSessionHasErrors('code');

    $this->assertGuest();
});

test('the last wrong code goes back to the login with the error above', function () {
    $user = $this->createUser();
    $this->inertiaPost('/login/email', ['identifier' => $user->email]);
    $wrong = $this->codeSentTo($user) === '000000' ? '111111' : '000000';

    for ($i = 0; $i < EmailCodes::MAX_WRONG_ATTEMPTS - 1; $i++) {
        $this->from('/login/email')->inertiaPost('/login/email/code', ['code' => $wrong]);
    }

    $this->travel(61)->seconds();

    $this->inertiaPost('/login/email/code', ['code' => $wrong])->assertRedirect(url('/login/email'))->assertSessionHasErrors('link');
});

test('another login drops the code', function () {
    $user = $this->createUser();
    $this->inertiaPost('/login/email', ['identifier' => $user->email]);

    $this->inertiaDelete('/login/email/code')->assertRedirect(url('/login/email'));

    $this->assertInertiaPage($this->inertiaGet('/login/email'), 'Guardian/EmailLogin', ['codeStep' => false]);
});
