<?php

namespace Datalogix\GuardianMagicLink\Tests\Feature\Framework\Inertia;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Datalogix\GuardianMagicLink\Notifications\MagicLinkNotification;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Group;

#[Group('inertia')]
class MagicLinkControllerTest extends InertiaTestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->inertia()->basic()->plugin(MagicLinkPlugin::make())->default()];
    }

    public function test_the_login_offers_the_link(): void
    {
        $this->assertPage($this->inertiaGet('/login'), 'Guardian/Login', ['magicLinkUrl' => url('/login/link')]);
    }

    public function test_it_renders_the_page(): void
    {
        $response = $this->inertiaGet('/login/link');

        $this->assertPage($response, 'Guardian/MagicLink', [
            'identifier.key' => 'email',
            'loginUrl' => url('/login'),
            'endpoints.submit' => url('/login/link'),
        ]);
        $this->assertArrayNotHasKey('confirm', $response->json('props.endpoints'));
    }

    public function test_submit_sends_the_link(): void
    {
        Notification::fake();
        $user = $this->createUser();

        $this->inertiaPost('/login/link', ['login' => $user->email])->assertRedirect(url('/login/link'))->assertSessionHas('status');

        Notification::assertSentTo($user, MagicLinkNotification::class);
    }

    public function test_the_link_opens_a_confirmation_and_signs_in_once_confirmed(): void
    {
        Notification::fake();
        $user = $this->createUser();
        $this->inertiaPost('/login/link', ['login' => $user->email]);
        $link = null;
        Notification::assertSentTo($user, MagicLinkNotification::class, function ($notification) use (&$link) {
            $link = $notification->url;

            return true;
        });

        $response = $this->inertiaGet($link);
        $this->assertPage($response, 'Guardian/MagicLink', ['confirmation.email' => $user->email]);
        $this->assertGuest();

        $this->inertiaPost($response->json('props.confirmation.url'))->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_link_used_up_meanwhile_comes_back_with_the_error_of_the_link(): void
    {
        Notification::fake();
        $user = $this->createUser();
        $this->inertiaPost('/login/link', ['login' => $user->email]);
        $link = null;
        Notification::assertSentTo($user, MagicLinkNotification::class, function ($notification) use (&$link) {
            $link = $notification->url;

            return true;
        });
        $url = $this->inertiaGet($link)->json('props.confirmation.url');
        $this->inertiaPost($url);
        $this->app['auth']->guard()->logout();

        $this->inertiaPost($url)->assertRedirect(url('/login/link'))->assertSessionHasErrors('link');
    }

    public function test_a_confirmation_without_the_signature_is_refused(): void
    {
        $this->inertiaPost('/login/link/verify?token=whatever')->assertForbidden();
    }
}
