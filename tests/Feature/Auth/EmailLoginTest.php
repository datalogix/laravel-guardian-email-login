<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Auth;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Testing\Fixtures\BareGuard;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailLink;
use Datalogix\GuardianEmailLogin\Actions\RequestEmailLogin;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Framework\Livewire\Pages\EmailLogin as EmailLoginPage;
use Datalogix\GuardianEmailLogin\Notifications\EmailLoginNotification;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinkConfirmation;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinks;
use Datalogix\GuardianEmailLogin\Tests\Concerns\ReadsEmailLoginNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsEmailLoginNotifications::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(EmailLoginPlugin::make())->default()]);
});

beforeEach(function () {
    Notification::fake();
});

/**
 * The page the link opens. Livewire tests do not go through its route, which the HTTP tests cover.
 */
function opening(string $link)
{
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    app()->instance(EmailLinkConfirmation::class, new class extends EmailLinkConfirmation
    {
        public function isOpening(Request $request): bool
        {
            return true;
        }

        public function hasValidSignature(Request $request): bool
        {
            return true;
        }
    });

    return Livewire::withQueryParams(['token' => $query['token']])->test(EmailLoginPage::class);
}

test('opening the link only asks to log in', function () {
    $user = $this->createUser(['email_verified_at' => now()]);
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $link = $this->linkSentTo($user);

    $this->get($link)->assertOk()->assertSee('confirm '.$user->email);
    $this->get($link)->assertOk()->assertSee('confirm '.$user->email);

    $this->assertGuest();
})->group('livewire');

test('confirming logs the user in once', function () {
    $user = $this->createUser(['email_verified_at' => now()]);
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $link = $this->linkSentTo($user);
    Event::fake([AccountEventRecorded::class]);

    opening($link)->assertSet('email', $user->email)->call('confirm')->assertRedirect();
    $this->assertAuthenticatedAs($user);
    Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user)
        && $event->type === AccountEvent::LoggedIn
        && $event->details === ['method' => 'email_link']);

    $this->app['auth']->guard()->logout();

    opening($link)->assertSet('token', null)->assertHasErrors('identifier');
    $this->assertGuest();
})->group('livewire');

test('an account nobody has gets the same answer and no mail', function () {
    $status = app(RequestEmailLogin::class)(['identifier' => 'nobody@example.com']);

    expect($status)->toBe(__(RequestEmailLogin::GENERIC_STATUS));
    Notification::assertNothingSent();
});

test('a tampered link logs nobody in', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    $this->get($this->linkSentTo($user).'x')->assertOk()
        ->assertSee(__('This login link is invalid, expired or was already used. Ask for another one.'))
        ->assertDontSee('confirm '.$user->email);

    $this->assertGuest();
});

test('an expired link logs nobody in', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $link = $this->linkSentTo($user);

    $this->travel(16)->minutes();

    $this->get($link)->assertOk()
        ->assertSee(__('This login link is invalid, expired or was already used. Ask for another one.'))
        ->assertDontSee('confirm '.$user->email);
    $this->assertGuest();
});

test('asking for another link makes the previous one stop working', function () {
    $user = $this->createUser();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $first = $this->linkSentTo($user);
    Notification::fake();
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $second = $this->linkSentTo($user);

    $this->get($first)->assertOk()->assertDontSee('confirm '.$user->email);
    $this->get($second)->assertOk()->assertSee('confirm '.$user->email);
})->group('livewire');

test('the link verifies the email', function () {
    $user = $this->createUser(['email_verified_at' => null]);
    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    opening($this->linkSentTo($user))->call('confirm');

    expect($user->fresh()->email_verified_at)->not->toBeNull();
})->group('livewire');

test('asking is rate limited', function () {
    $user = $this->createUser();

    for ($i = 0; $i < EmailLoginPlugin::get()->getEmailLoginFeature()->getMaxAttempts() - 1; $i++) {
        app(RequestEmailLogin::class)(['identifier' => $user->email]);
    }

    $this->expectRateLimited(EmailLoginException::class);

    app(RequestEmailLogin::class)(['identifier' => $user->email]);
});

test('asking from other addresses counts against the same login', function () {
    $user = $this->createUser();

    for ($i = 0; $i < EmailLoginPlugin::get()->getEmailLoginFeature()->getMaxAttempts(); $i++) {
        $this->app['request']->server->set('REMOTE_ADDR', "10.0.0.{$i}");
        app(RequestEmailLogin::class)(['identifier' => $user->email]);
    }

    $this->app['request']->server->set('REMOTE_ADDR', '10.0.1.1');
    $this->expectRateLimited(EmailLoginException::class);

    app(RequestEmailLogin::class)(['identifier' => $user->email]);
});

test('the mails of a login are capped for the day wherever they are asked from', function () {
    $user = $this->createUser();

    for ($i = 0; $i < RequestEmailLogin::DAILY_DELIVERIES; $i++) {
        $this->app['request']->server->set('REMOTE_ADDR', "10.0.0.{$i}");
        app(RequestEmailLogin::class)(['identifier' => $user->email]);
        $this->travel(61)->seconds();
    }

    Notification::assertSentToTimes($user, EmailLoginNotification::class, RequestEmailLogin::DAILY_DELIVERIES);

    $this->app['request']->server->set('REMOTE_ADDR', '10.0.1.1');
    $this->expectRateLimited(EmailLoginException::class);

    app(RequestEmailLogin::class)(['identifier' => $user->email]);
});

test('one address does not use up the requests of the owner', function () {
    $user = $this->createUser();
    $sent = 0;

    // More than the caps of the login, for the minute and the day, if they all counted.
    for ($i = 0; $i < RequestEmailLogin::DAILY_DELIVERIES * 2; $i++) {
        try {
            app(RequestEmailLogin::class)(['identifier' => $user->email]);
            $sent++;
        } catch (EmailLoginException) {
            $this->travel(5)->seconds();
        }
    }

    expect($sent)->toBe(RequestEmailLogin::DAILY_ADDRESS_DELIVERIES);

    $this->app['request']->server->set('REMOTE_ADDR', '10.0.0.2');
    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    Notification::assertSentToTimes($user, EmailLoginNotification::class, $sent + 1);
});

test('one address leaves a request a minute to the owner', function () {
    $user = $this->createUser();

    for ($i = 0; $i < 10; $i++) {
        rescue(fn () => app(RequestEmailLogin::class)(['identifier' => $user->email]), report: false);
    }

    $this->app['request']->server->set('REMOTE_ADDR', '10.0.0.2');
    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    Notification::assertSentToTimes($user, EmailLoginNotification::class, EmailLoginPlugin::get()->getEmailLoginFeature()->getMaxAttempts());
});

test('the day of mails is capped alike with or without an account', function () {
    $user = $this->createUser();
    $answers = [];

    foreach ([$user->email, 'nobody@example.com'] as $identifier) {
        for ($i = 0; $i <= RequestEmailLogin::DAILY_DELIVERIES; $i++) {
            try {
                $answers[$identifier][] = app(RequestEmailLogin::class)(['identifier' => $identifier]);
            } catch (EmailLoginException $exception) {
                $answers[$identifier][] = preg_replace('/\d+/', 'N', $exception->getMessage());
            }

            $this->travel(61)->seconds();
        }
    }

    expect($answers['nobody@example.com'])->toBe($answers[$user->email]);
    expect(end($answers[$user->email]))->toMatch('/N seconds/');
});

test('the mail says when the link expires', function () {
    $mail = (new EmailLoginNotification('https://app.test/login/email/verify?token=x', 15))->toMail($this->createUser());

    expect($mail->actionUrl)->toBe('https://app.test/login/email/verify?token=x');
    expect($mail->outroLines)->toContain(__('This link expires in :count minutes and works only once.', ['count' => 15]));
});

test('the mail with a code asks not to share it', function () {
    $user = $this->createUser();
    $code = (new EmailLoginNotification(null, 15, '123456'))->toMail($user);
    $link = (new EmailLoginNotification('https://app.test/login/email/verify?token=x', 15))->toMail($user);

    expect($code->introLines)->toContain(__('Never share this code with anyone.'));
    expect($code->introLines)->toContain(__("If you didn't ask for it, you can ignore this e-mail."));
    expect($code->introLines)->not->toContain(__("If you didn't ask for it, no action is needed: nobody can log in without this e-mail."));
    expect($link->outroLines)->not->toContain(__('Never share this code with anyone.'));
    expect($link->outroLines)->toContain(__("If you didn't ask for it, no action is needed: nobody can log in without this e-mail."));
});

test('the link is sent after the response so existing accounts take no longer', function () {
    $this->withDefer();
    $user = $this->createUser();

    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    Notification::assertNothingSent();

    app(DeferredCallbackCollection::class)->invoke();

    Notification::assertSentTo($user, EmailLoginNotification::class);
});

test('the application can bind its own notification', function () {
    $custom = new class('', 0) extends EmailLoginNotification {};
    $this->app->bind(EmailLoginNotification::class, fn ($app, array $parameters) => new ($custom::class)(...$parameters));
    $user = $this->createUser();

    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    Notification::assertSentTo($user, $custom::class);
});

test('a link asked before a password reset logs nobody in', function () {
    $user = $this->createUser(['email_verified_at' => now()]);
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    parse_str((string) parse_url($this->linkSentTo($user), PHP_URL_QUERY), $query);

    $user->forceFill(['password' => Hash::make('another-password')])->save();

    $this->expectException(EmailLoginException::class);

    app(LoginWithEmailLink::class)($query['token']);
});

test('the livewire page sends the link', function () {
    $user = $this->createUser();

    Livewire::test(EmailLoginPage::class)
        ->set('identifier', $user->email)
        ->call('submit')
        ->assertRedirect(url('/login/email'));

    Notification::assertSentTo($user, EmailLoginNotification::class);
})->group('livewire');

test('the page is for guests', function () {
    $this->get('/login/email')->assertOk();

    $this->actingAs($this->createUser(['email_verified_at' => now()]))->get('/login/email')->assertRedirect();
});

test('a guard without a provider finds nobody', function () {
    $user = $this->createUser();
    Auth::extend('bare', fn () => new BareGuard);
    config(['auth.guards.bare' => ['driver' => 'bare']]);
    Guardian::setCurrentFortress(Fortress::make()->basic('bare')->guard('bare')->plugin(EmailLoginPlugin::make()));
    $token = app(EmailLinks::class)->issue($user, 15);

    expect(app(RequestEmailLogin::class)(['identifier' => $user->email]))->toBe(__(RequestEmailLogin::GENERIC_STATUS));
    Notification::assertNothingSent();
    expect(app(EmailLinks::class)->peek($token))->toBeNull();
});

test('the livewire page refuses a link that stopped working while open', function () {
    $user = $this->createUser(['email_verified_at' => now()]);
    app(RequestEmailLogin::class)(['identifier' => $user->email]);
    $page = opening($this->linkSentTo($user));
    app(EmailLinks::class)->issue($user, 15);

    $page->call('confirm')->assertSet('token', null)->assertSet('email', null)->assertHasErrors('identifier');
    $this->assertGuest();
})->group('livewire');
