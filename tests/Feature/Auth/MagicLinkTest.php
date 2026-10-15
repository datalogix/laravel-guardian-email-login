<?php

namespace Datalogix\GuardianMagicLink\Tests\Feature\Auth;

use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Events\AccountEventRecorded;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianMagicLink\Actions\RequestMagicLink;
use Datalogix\GuardianMagicLink\Actions\SignInWithMagicLink;
use Datalogix\GuardianMagicLink\Exceptions\MagicLinkException;
use Datalogix\GuardianMagicLink\Framework\Livewire\Pages\MagicLink as MagicLinkPage;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Datalogix\GuardianMagicLink\Notifications\MagicLinkNotification;
use Datalogix\GuardianMagicLink\Support\Auth\MagicLinkConfirmation;
use Datalogix\GuardianMagicLink\Support\Auth\MagicLinks;
use Datalogix\GuardianMagicLink\Tests\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

class MagicLinkTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->product()->plugin(MagicLinkPlugin::make())->default()];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    protected function linkSentTo($user): string
    {
        $url = null;

        Notification::assertSentTo($user, MagicLinkNotification::class, function (MagicLinkNotification $notification) use (&$url) {
            $url = $notification->url;

            return true;
        });

        return $url;
    }

    /**
     * The page the link opens. Livewire tests do not go through its route, which the HTTP tests cover.
     */
    protected function opening(string $link)
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        $this->app->instance(MagicLinkConfirmation::class, new class extends MagicLinkConfirmation
        {
            public function isOpening(Request $request): bool
            {
                return true;
            }
        });

        return Livewire::withQueryParams(['token' => $query['token']])->test(MagicLinkPage::class);
    }

    public function test_opening_the_link_only_asks_to_sign_in(): void
    {
        $user = $this->createUser(['email_verified_at' => now()]);
        app(RequestMagicLink::class)(['login' => $user->email]);
        $link = $this->linkSentTo($user);

        $this->get($link)->assertOk()->assertSee('confirm '.$user->email);
        $this->get($link)->assertOk()->assertSee('confirm '.$user->email);

        $this->assertGuest();
    }

    public function test_confirming_signs_the_user_in_once(): void
    {
        $user = $this->createUser(['email_verified_at' => now()]);
        app(RequestMagicLink::class)(['login' => $user->email]);
        $link = $this->linkSentTo($user);
        Event::fake([AccountEventRecorded::class]);

        $this->opening($link)->assertSet('email', $user->email)->call('confirm')->assertRedirect();
        $this->assertAuthenticatedAs($user);
        Event::assertDispatched(AccountEventRecorded::class, fn (AccountEventRecorded $event) => $event->user->is($user)
            && $event->event === AccountEvent::LoginSucceeded
            && $event->details === ['method' => 'magic_link']);

        $this->app['auth']->guard()->logout();

        $this->opening($link)->assertSet('token', null)->assertHasErrors('login');
        $this->assertGuest();
    }

    public function test_an_account_nobody_has_gets_the_same_answer_and_no_mail(): void
    {
        $status = app(RequestMagicLink::class)(['login' => 'nobody@example.com']);

        $this->assertSame(__(RequestMagicLink::GENERIC_STATUS), $status);
        Notification::assertNothingSent();
    }

    public function test_a_tampered_link_signs_nobody_in(): void
    {
        $user = $this->createUser();
        app(RequestMagicLink::class)(['login' => $user->email]);

        $this->get($this->linkSentTo($user).'x')->assertForbidden();

        $this->assertGuest();
    }

    public function test_an_expired_link_signs_nobody_in(): void
    {
        $user = $this->createUser();
        app(RequestMagicLink::class)(['login' => $user->email]);
        $link = $this->linkSentTo($user);

        $this->travel(16)->minutes();

        $this->get($link)->assertForbidden();
        $this->assertGuest();
    }

    public function test_a_token_finds_nobody_in_another_fortress(): void
    {
        $user = $this->createUser();
        $token = app(MagicLinks::class)->issue($user, 15);

        Guardian::registerFortress(Fortress::make()->basic('members')->path('members')->plugin(MagicLinkPlugin::make()));
        Guardian::setCurrentFortress(Guardian::getFortress('members'));

        $this->assertNull(app(MagicLinks::class)->consume($token));
    }

    public function test_the_link_verifies_the_email(): void
    {
        $user = $this->createUser(['email_verified_at' => null]);
        app(RequestMagicLink::class)(['login' => $user->email]);

        $this->opening($this->linkSentTo($user))->call('confirm');

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_asking_is_rate_limited(): void
    {
        $user = $this->createUser();

        for ($i = 0; $i < MagicLinkPlugin::get()->getMagicLinkFeature()->getMaxAttempts(); $i++) {
            app(RequestMagicLink::class)(['login' => $user->email]);
        }

        $this->expectRateLimitedBy(MagicLinkException::class);

        app(RequestMagicLink::class)(['login' => $user->email]);
    }

    public function test_asking_from_other_addresses_counts_against_the_same_login(): void
    {
        $user = $this->createUser();

        for ($i = 0; $i < MagicLinkPlugin::get()->getMagicLinkFeature()->getMaxAttempts(); $i++) {
            $this->app['request']->server->set('REMOTE_ADDR', "10.0.0.{$i}");
            app(RequestMagicLink::class)(['login' => $user->email]);
        }

        $this->app['request']->server->set('REMOTE_ADDR', '10.0.1.1');
        $this->expectRateLimitedBy(MagicLinkException::class);

        app(RequestMagicLink::class)(['login' => $user->email]);
    }

    public function test_the_mail_says_when_the_link_expires(): void
    {
        $mail = (new MagicLinkNotification('https://app.test/login/link/verify?token=x', 15))->toMail($this->createUser());

        $this->assertSame('https://app.test/login/link/verify?token=x', $mail->actionUrl);
        $this->assertContains(__('This link expires in :count minutes and works only once.', ['count' => 15]), $mail->outroLines);
    }

    public function test_the_link_is_sent_after_the_response_so_existing_accounts_take_no_longer(): void
    {
        $this->withDefer();
        $user = $this->createUser();

        app(RequestMagicLink::class)(['login' => $user->email]);

        Notification::assertNothingSent();

        app(DeferredCallbackCollection::class)->invoke();

        Notification::assertSentTo($user, MagicLinkNotification::class);
    }

    public function test_the_application_can_bind_its_own_notification(): void
    {
        $custom = new class('', 0) extends MagicLinkNotification {};
        $this->app->bind(MagicLinkNotification::class, fn ($app, array $parameters) => new ($custom::class)(...$parameters));
        $user = $this->createUser();

        app(RequestMagicLink::class)(['login' => $user->email]);

        Notification::assertSentTo($user, $custom::class);
    }

    public function test_a_link_asked_before_a_password_reset_signs_nobody_in(): void
    {
        $user = $this->createUser(['email_verified_at' => now()]);
        app(RequestMagicLink::class)(['login' => $user->email]);
        parse_str((string) parse_url($this->linkSentTo($user), PHP_URL_QUERY), $query);

        $user->forceFill(['password' => Hash::make('another-password')])->save();

        $this->expectException(MagicLinkException::class);

        app(SignInWithMagicLink::class)($query['token']);
    }

    public function test_the_livewire_page_sends_the_link(): void
    {
        $user = $this->createUser();

        Livewire::test(MagicLinkPage::class)
            ->set('login', $user->email)
            ->call('submit')
            ->assertRedirect(url('/login/link'));

        Notification::assertSentTo($user, MagicLinkNotification::class);
    }

    public function test_the_page_is_for_guests(): void
    {
        $this->get('/login/link')->assertOk();

        $this->actingAs($this->createUser(['email_verified_at' => now()]))->get('/login/link')->assertRedirect();
    }
}
