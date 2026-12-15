<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Notifications\EmailLoginNotification;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->inertia()->basic()->plugin(EmailLoginPlugin::make())->default()]);
});

test('the login offers the link', function () {
    $this->assertInertiaPage($this->inertiaGet('/login'), 'Guardian/Login', ['emailLoginUrl' => url('/login/email')]);
});

it('renders the page', function () {
    $response = $this->inertiaGet('/login/email');

    $this->assertInertiaPage($response, 'Guardian/EmailLogin', [
        'identifierField.key' => 'email',
        'loginUrl' => url('/login'),
        'endpoints.submit' => url('/login/email'),
    ]);
    expect($response->json('props.endpoints'))->not->toHaveKey('confirm');
});

test('submit sends the link', function () {
    Notification::fake();
    $user = $this->createUser();

    $this->inertiaPost('/login/email', ['identifier' => $user->email])->assertRedirect(url('/login/email'))->assertSessionHas('status');

    Notification::assertSentTo($user, EmailLoginNotification::class);
});

test('the link opens a confirmation and logs in once confirmed', function () {
    Notification::fake();
    $user = $this->createUser();
    $this->inertiaPost('/login/email', ['identifier' => $user->email]);
    $link = null;
    Notification::assertSentTo($user, EmailLoginNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });

    $response = $this->inertiaGet($link);
    $this->assertInertiaPage($response, 'Guardian/EmailLogin', ['confirmation.email' => $user->email]);
    $this->assertGuest();

    $this->inertiaPost($response->json('props.confirmation.url'))->assertRedirect();
    $this->assertAuthenticatedAs($user);
});

test('a link used up meanwhile comes back with the error of the link', function () {
    Notification::fake();
    $user = $this->createUser();
    $this->inertiaPost('/login/email', ['identifier' => $user->email]);
    $link = null;
    Notification::assertSentTo($user, EmailLoginNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });
    $url = $this->inertiaGet($link)->json('props.confirmation.url');
    $this->inertiaPost($url);
    $this->app['auth']->guard()->logout();

    $this->inertiaPost($url)->assertRedirect(url('/login/email'))->assertSessionHasErrors('link');
});

test('a confirmation without the signature comes back with the error of the link', function () {
    $this->inertiaPost('/login/email/verify?token=whatever')->assertRedirect(url('/login/email'))->assertSessionHasErrors('link');
    $this->assertGuest();
});

test('a tampered link opens the page with its error', function () {
    Notification::fake();
    $user = $this->createUser();
    $this->inertiaPost('/login/email', ['identifier' => $user->email]);
    $link = null;
    Notification::assertSentTo($user, EmailLoginNotification::class, function ($notification) use (&$link): true {
        $link = $notification->url;

        return true;
    });

    $response = $this->inertiaGet($link.'x');

    expect($response->json('props.confirmation'))->toBeNull();
    expect($response->json('props.linkError'))->toBe(__('This login link is invalid, expired or was already used. Ask for another one.'));
});
