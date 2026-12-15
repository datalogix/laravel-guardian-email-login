<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailCode;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailLink;
use Datalogix\GuardianEmailLogin\Actions\RequestEmailLogin;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Enums\EmailLoginMode;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinks;
use Datalogix\GuardianEmailLogin\Tests\Concerns\ReadsEmailLoginNotifications;
use Datalogix\GuardianEmailLogin\Tests\Fixtures\RefusingStep;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsEmailLoginNotifications::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(EmailLoginPlugin::make(mode: EmailLoginMode::Both))->default()]);
});

beforeEach(function () {
    Notification::fake();
});

test('both bring the link and the code', function () {
    $user = $this->createUser();

    $status = app(RequestEmailLogin::class)(['identifier' => $user->email]);

    $notification = $this->notificationOf($user);
    expect($status)->toBe(RequestEmailLogin::BOTH_STATUS);
    expect($notification->url)->not->toBeNull();
    expect($notification->code)->not->toBeNull();
    expect(Route::getRoutes()->getByName('auth.login.email.verify'))->not->toBeNull();
});

test('the link and the code of one e-mail log in once together', function () {
    $user = $this->createUser(['email_verified_at' => now()]);
    $other = $this->createUser(['email' => 'other@example.com', 'email_verified_at' => now()]);
    $tokenOf = function ($user): string {
        parse_str((string) parse_url($this->linkSentTo($user), PHP_URL_QUERY), $query);

        return $query['token'];
    };

    // The link first: the code stops working.
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    app(LoginWithEmailLink::class)($tokenOf($user));
    $this->app['auth']->guard()->logout();
    expect(app(EmailCodes::class)->isPending())->toBeFalse();

    // The code first, in a newer request: the link stops working, and the older one does not touch them.
    Notification::fake();
    app(RequestEmailLogin::class)(['identifier' => $other->email]);
    $token = $tokenOf($other);
    app(LoginWithEmailCode::class)(['code' => $this->codeSentTo($other)]);
    $this->assertAuthenticatedAs($other);
    $this->app['auth']->guard()->logout();
    expect(app(EmailLinks::class)->peek($token))->toBeNull();

    expect(fn () => app(LoginWithEmailLink::class)($token))->toThrow(EmailLoginException::class);
});

test('a link whose step refuses to start gives the code back', function () {
    Guardian::getDefaultFortress()->authenticationStep('refusing', RefusingStep::class);
    $user = $this->createUser(['email_verified_at' => now()]);
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    parse_str((string) parse_url($this->linkSentTo($user), PHP_URL_QUERY), $query);

    expect(fn () => app(LoginWithEmailLink::class)($query['token']))->toThrow(EmailLoginException::class);

    expect(app(EmailCodes::class)->isPending())->toBeTrue();
    expect(app(EmailLinks::class)->peek($query['token']))->not->toBeNull();
});
