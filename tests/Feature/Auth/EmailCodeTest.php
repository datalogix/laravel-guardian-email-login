<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Auth;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailCode;
use Datalogix\GuardianEmailLogin\Actions\RequestEmailLogin;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginConfigurationException;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Framework\Livewire\Pages\EmailLogin as EmailLoginPage;
use Datalogix\GuardianEmailLogin\Notifications\EmailLoginNotification;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Datalogix\GuardianEmailLogin\Tests\Concerns\ReadsEmailLoginNotifications;
use Datalogix\GuardianEmailLogin\Tests\Fixtures\RefusingStep;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsEmailLoginNotifications::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(EmailLoginPlugin::make(mode: 'code'))->default()]);
});

beforeEach(function () {
    Notification::fake();
});

function loginWith(string $code): void
{
    app(LoginWithEmailCode::class)(['code' => $code]);
}

function errorsOf(callable $callback): array
{
    try {
        $callback();
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    test()->fail('No validation error was thrown.');
}

/**
 * The messages of the wrong guesses on a login, a new code asked each time the last one is discarded.
 *
 * @return array<int, string>
 */
function wrongGuesses(string $login, int $count): array
{
    $messages = [];

    for ($i = 0; $i < $count; $i++) {
        if (! app(EmailCodes::class)->isPending()) {
            $user = app('auth')->guard()->getProvider()->retrieveByCredentials(['email' => $login]);
            app(EmailCodes::class)->issue($login, $user, 10);
        }

        // Never a right code: no code of an unknown login works, and the one of an account is not six zeros twice.
        $messages[] = errorsOf(fn () => loginWith('00000'.($i % 2)))['code'][0];
    }

    return $messages;
}

test('the e-mail brings a code and no link', function () {
    $user = $this->createUser();

    $status = app(RequestEmailLogin::class)(['identifier' => $user->email]);

    $notification = $this->notificationOf($user);
    expect($status)->toBe(RequestEmailLogin::CODE_STATUS);
    expect($notification->url)->toBeNull();
    expect($notification->code)->toMatch('/^\d{6}$/');
    expect($notification->codeMinutes)->toBe(10);
    expect(app(EmailCodes::class)->isPending())->toBeTrue();
});

test('the code logs in and verifies the e-mail', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    Event::fake([AccountEventRecorded::class, Verified::class]);

    loginWith($this->codeSentTo($user));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->email_verified_at)->not->toBeNull();
    Event::assertDispatched(Verified::class, fn (Verified $event) => $event->user->is($user));
    expect(app(EmailCodes::class)->isPending())->toBeFalse();
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user)
        && $event->type === AccountEvent::LoggedIn
        && $event->details === ['method' => 'email_code']);
});

test('the code works once', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $code = $this->codeSentTo($user);
    loginWith($code);
    $this->app['auth']->guard()->logout();

    $this->expectException(EmailLoginException::class);

    loginWith($code);
});

test('a wrong code is refused under the code', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $wrong = $this->codeSentTo($user) === '000000' ? '111111' : '000000';

    $errors = errorsOf(fn () => loginWith($wrong));

    expect($errors['code'])->toBe([__('This login code is invalid or expired. Check it, or ask for another one.')]);
    $this->assertGuest();
    expect(app(EmailCodes::class)->isPending())->toBeTrue();
});

test('a few wrong codes discard it', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $code = $this->codeSentTo($user);
    $wrong = $code === '000000' ? '111111' : '000000';

    for ($i = 0; $i < EmailCodes::MAX_WRONG_ATTEMPTS; $i++) {
        errorsOf(fn () => loginWith($wrong));
        $this->travel(16)->seconds();
    }

    expect(app(EmailCodes::class)->isPending())->toBeFalse();
    errorsOf(fn () => loginWith($code));
    $this->assertGuest();
});

test('the wrong codes of an account are limited whatever the code', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $wrong = $this->codeSentTo($user) === '000000' ? '111111' : '000000';

    for ($i = 0; $i < EmailCodes::MAX_WRONG_ATTEMPTS; $i++) {
        errorsOf(fn () => loginWith($wrong));
    }

    // A new code, asked again: the attempts of the minute still count.
    app(EmailCodes::class)->issue($user->email, $user, 10);
    $errors = errorsOf(fn () => loginWith($wrong));

    expect($errors['code'][0])->toMatch('/\d+ seconds/');
});

test('the wrong codes are limited alike with or without an account', function () {
    // The seconds left are compared: a second passing between the two would tell them apart.
    $this->freezeTime();
    $user = $this->createUser();
    $unknown = 'nobody@example.com';

    $ofTheAccount = wrongGuesses($user->email, 6);
    $this->app['session']->flush();
    $ofNobody = wrongGuesses($unknown, 6);

    expect($ofNobody)->toBe($ofTheAccount);
    expect($ofNobody[5])->toMatch('/\d+ seconds/');
});

test('the wrong codes of an account are recorded', function () {
    $user = $this->createUser();
    Event::fake([AccountEventRecorded::class, Failed::class]);

    wrongGuesses($user->email, 6);

    Event::assertDispatchedTimes(Failed::class, 4);
    Event::assertDispatched(Failed::class, fn (Failed $event) => $event->user?->is($user) && $event->credentials === ['email' => $user->email]);
    $recorded = Event::dispatched(AccountEventRecorded::class)->map(fn (array $args) => $args[0]);
    expect($recorded->map(fn (AccountEventRecorded $event) => $event->type)->all())->toBe([...array_fill(0, 4, AccountEvent::LoginFailed), AccountEvent::LockedOut]);
    expect($recorded->every(fn (AccountEventRecorded $event) => $event->user->is($user) && $event->details === ['method' => 'email_code']))->toBeTrue();
    expect(AccountEvent::LoginFailed->describe(['method' => 'email_code']))->toBe('Failed login: wrong code sent by e-mail');
});

test('the wrong codes of an unknown login record nothing on an account', function () {
    Event::fake([AccountEventRecorded::class, Failed::class]);

    wrongGuesses('nobody@example.com', 6);

    Event::assertDispatchedTimes(Failed::class, 4);
    Event::assertDispatched(Failed::class, fn (Failed $event) => $event->user === null);
    Event::assertNotDispatched(AccountEventRecorded::class);
});

test('the day of wrong codes blocks one IP and not the owner', function () {
    $user = $this->createUser();

    for ($minute = 0; $minute < LoginWithEmailCode::DAILY_MAX_ATTEMPTS / 4; $minute++) {
        wrongGuesses($user->email, 4);
        $this->travel(61)->seconds();
    }

    expect(wrongGuesses($user->email, 1)[0])->toMatch('/\d+ seconds/');

    $this->app['request']->server->set('REMOTE_ADDR', '10.0.0.2');
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    loginWith($this->codeSentTo($user));

    $this->assertAuthenticatedAs($user);
});

test('an address over its limits takes no guess of the owner', function () {
    $user = $this->createUser();

    for ($minute = 0; $minute < LoginWithEmailCode::DAILY_MAX_ATTEMPTS / 4; $minute++) {
        wrongGuesses($user->email, 4);
        $this->travel(61)->seconds();
    }

    // Still guessing once over the day: in the minute the owner logs in.
    wrongGuesses($user->email, 10);

    $this->app['request']->server->set('REMOTE_ADDR', '10.0.0.2');
    $this->app['session']->flush();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    loginWith($this->codeSentTo($user));

    $this->assertAuthenticatedAs($user);
});

test('the day of wrong codes from many IPs blocks the login', function () {
    $user = $this->createUser();

    // Each address stays under its own cap for the day.
    for ($ip = 0; $ip < LoginWithEmailCode::DAILY_ACCOUNT_MAX_ATTEMPTS / LoginWithEmailCode::DAILY_MAX_ATTEMPTS; $ip++) {
        $this->app['request']->server->set('REMOTE_ADDR', "10.0.0.{$ip}");

        for ($minute = 0; $minute < LoginWithEmailCode::DAILY_MAX_ATTEMPTS / 4; $minute++) {
            wrongGuesses($user->email, 4);
            $this->travel(61)->seconds();
        }
    }

    $this->app['request']->server->set('REMOTE_ADDR', '10.0.1.1');
    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    expect(errorsOf(fn () => loginWith($this->codeSentTo($user)))['code'][0])->toMatch('/\d+ seconds/');
    $this->assertGuest();
});

test('the code works only in the browser that asked', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $code = $this->codeSentTo($user);

    $this->app['session']->flush();

    expect(errorsOf(fn () => loginWith($code)))->toHaveKey('code');
    $this->assertGuest();
});

test('a login without an account gets the same step and no code works', function () {
    $status = app(RequestEmailLogin::class)(['identifier' => 'nobody@example.com']);

    Notification::assertNothingSent();
    expect($status)->toBe(RequestEmailLogin::CODE_STATUS);
    expect(app(EmailCodes::class)->isPending())->toBeTrue();
    expect(errorsOf(fn () => loginWith('123456')))->toHaveKey('code');
});

test('the code expires', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $code = $this->codeSentTo($user);

    $this->travel(11)->minutes();

    expect(app(EmailCodes::class)->isPending())->toBeFalse();
    expect(errorsOf(fn () => loginWith($code)))->toHaveKey('code');
});

test('the code stops working once the password changes', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $code = $this->codeSentTo($user);

    $user->forceFill(['password' => Hash::make('another-password')])->save();

    expect(errorsOf(fn () => loginWith($code)))->toHaveKey('code');
    $this->assertGuest();
});

test('a code whose step refuses to start is kept to try again', function () {
    Guardian::getDefaultFortress()->authenticationStep('refusing', RefusingStep::class);
    $user = $this->createUser(['email_verified_at' => now()]);
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $code = $this->codeSentTo($user);

    expect(errorsOf(fn () => loginWith($code))['code'])->toBe(['Too many codes sent.']);

    expect(app(EmailCodes::class)->isPending())->toBeTrue();
});

test('without links the link route is not registered', function () {
    expect(Route::getRoutes()->getByName('auth.login.email.verify'))->toBeNull();
});

test('an unknown mode is refused', function () {
    $this->expectException(EmailLoginConfigurationException::class);

    Fortress::make()->id('other')->plugin(EmailLoginPlugin::make(mode: 'sms'));
});

test('the e-mail tells the code and how long it works', function () {
    $mail = (new EmailLoginNotification(url: null, minutes: 15, code: '123456', codeMinutes: 10))->toMail($this->createUser());

    expect($mail->subject)->toBe(__('Your login code'));
    expect($mail->actionUrl)->toBeNull();
    expect(implode(' ', $mail->introLines))->toContain('123456');
});

test('the livewire page asks for the code once sent', function () {
    $user = $this->createUser();

    Livewire::test(EmailLoginPage::class)->set('identifier', $user->email)->call('submit')->assertRedirect(url('/login/email'));

    Livewire::test(EmailLoginPage::class)
        ->assertSet('codeStep', true)
        ->set('code', $this->codeSentTo($user))
        ->call('verifyCode')
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
})->group('livewire');

test('the livewire page goes back to the login after the last wrong code', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $wrong = $this->codeSentTo($user) === '000000' ? '111111' : '000000';
    $page = Livewire::test(EmailLoginPage::class);

    for ($i = 0; $i < EmailCodes::MAX_WRONG_ATTEMPTS - 1; $i++) {
        $page->set('code', $wrong)->call('verifyCode')->assertHasErrors('code')->assertSet('codeStep', true);
    }

    $this->travel(61)->seconds();

    $page->set('code', $wrong)->call('verifyCode')->assertSet('codeStep', false)->assertHasErrors('identifier');
})->group('livewire');

test('the livewire page asks for another login', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    Livewire::test(EmailLoginPage::class)->assertSet('codeStep', true)->call('cancelCode')->assertSet('codeStep', false);

    expect(app(EmailCodes::class)->isPending())->toBeFalse();
})->group('livewire');

test('the page shows the code step while a code is pending', function () {
    $this->get('/login/email')->assertOk()->assertSee('request code');

    app(EmailCodes::class)->issue(($user = $this->createUser())->email, $user, 10);

    $this->get('/login/email')->assertOk()->assertSee('code code');
})->group('livewire');

test('without a code pending nothing is consumed or released', function () {
    $codes = app(EmailCodes::class);
    $codes->release();

    expect($codes->consume('123456'))->toBeNull();
    expect($codes->isPending())->toBeFalse();
});

test('the code of a user who cannot access the fortress logs nobody in', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $code = $this->codeSentTo($user);
    $user->forceFill(['can_access' => false])->save();

    expect(errorsOf(fn () => loginWith($code)))->toHaveKey('code');
    $this->assertGuest();
});
