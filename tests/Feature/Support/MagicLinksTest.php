<?php

namespace Datalogix\GuardianMagicLink\Tests\Feature\Support;

use Datalogix\GuardianMagicLink\Support\Auth\MagicLinks;
use Datalogix\GuardianMagicLink\Tests\TestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

class MagicLinksTest extends TestCase
{
    public function test_a_token_is_consumed_once(): void
    {
        $user = $this->createUser();
        $links = app(MagicLinks::class);
        $token = $links->issue($user, 15);

        $this->assertTrue($user->is($links->consume($token)));
        $this->assertNull($links->consume($token));
    }

    public function test_a_request_that_read_the_token_before_another_consumed_it_signs_nobody_in(): void
    {
        $user = $this->createUser();
        $links = app(MagicLinks::class);
        $token = $links->issue($user, 15);
        $key = 'guardian:magic-link:'.hash('sha256', $token);
        $entry = Cache::store(config('guardian.cache_store'))->get($key);

        $this->assertNotNull($links->consume($token));

        // The second request still reads the user: the first one had not forgotten it yet.
        Cache::store(config('guardian.cache_store'))->put($key, $entry, now()->addMinutes(15));

        $this->assertNull($links->consume($token));
    }

    public function test_a_released_token_works_again_with_a_store_that_gives_numbers_back_as_strings(): void
    {
        $user = $this->createUser();
        $links = app(MagicLinks::class);
        $token = $links->issue($user, 15);
        $key = 'guardian:magic-link:'.hash('sha256', $token);
        $links->consume($token);

        // As Redis does.
        $store = Cache::store(config('guardian.cache_store'));
        $store->put($key.':expires', (string) $store->get($key.':expires'), now()->addMinutes(15));
        $links->release($token, $user);

        $this->assertTrue($user->is($links->consume($token)));
    }

    public function test_a_link_asked_before_the_password_changed_signs_nobody_in(): void
    {
        $user = $this->createUser();
        $links = app(MagicLinks::class);
        $token = $links->issue($user, 15);

        $user->forceFill(['password' => Hash::make('another-password')])->save();

        $this->assertNull($links->peek($token));
        $this->assertNull($links->consume($token));
    }

    public function test_a_link_asked_before_the_email_changed_signs_nobody_in(): void
    {
        $user = $this->createUser(['email' => 'before@example.com']);
        $links = app(MagicLinks::class);
        $token = $links->issue($user, 15);

        $user->forceFill(['email' => 'after@example.com'])->save();

        $this->assertNull($links->consume($token));
    }
}
