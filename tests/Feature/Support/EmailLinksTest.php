<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Support;

use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinks;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

test('a token is consumed once', function () {
    $user = $this->createUser();
    $links = app(EmailLinks::class);
    $token = $links->issue($user, 15);

    expect($user->is($links->consume($token)))->toBeTrue();
    expect($links->consume($token))->toBeNull();
});

test('a request that read the token before another consumed it logs nobody in', function () {
    $user = $this->createUser();
    $links = app(EmailLinks::class);
    $token = $links->issue($user, 15);
    $key = 'guardian:email-link:'.hash('sha256', $token);
    $entry = Cache::store(config('guardian.cache_store'))->get($key);

    expect($links->consume($token))->not->toBeNull();

    // The second request still reads the user: the first one had not forgotten it yet.
    Cache::store(config('guardian.cache_store'))->put($key, $entry, now()->addMinutes(15));

    expect($links->consume($token))->toBeNull();
});

test('a released token works again with a store that gives numbers back as strings', function () {
    $user = $this->createUser();
    $links = app(EmailLinks::class);
    $token = $links->issue($user, 15);
    $key = 'guardian:email-link:'.hash('sha256', $token);
    $links->consume($token);

    // As Redis does.
    $store = Cache::store(config('guardian.cache_store'));
    $store->put($key.':expires', (string) $store->get($key.':expires'), now()->addMinutes(15));
    $links->release($token, $user);

    expect($user->is($links->consume($token)))->toBeTrue();
});

test('only the last token of a user works', function () {
    $user = $this->createUser();
    $links = app(EmailLinks::class);
    $first = $links->issue($user, 15);
    $second = $links->issue($user, 15);

    expect($links->peek($first))->toBeNull();
    expect($links->consume($first))->toBeNull();
    expect($user->is($links->consume($second)))->toBeTrue();
});

test('a released token stays used once another one was asked', function () {
    $user = $this->createUser();
    $links = app(EmailLinks::class);
    $first = $links->issue($user, 15);
    $links->consume($first);
    $second = $links->issue($user, 15);

    $links->release($first, $user);

    expect($links->consume($first))->toBeNull();
    expect($user->is($links->consume($second)))->toBeTrue();
});

test('the tokens of other users keep working', function () {
    $user = $this->createUser();
    $other = $this->createUser(['email' => 'other@example.com']);
    $links = app(EmailLinks::class);
    $token = $links->issue($user, 15);
    $links->issue($other, 15);

    expect($user->is($links->consume($token)))->toBeTrue();
});

test('a link asked before the password changed logs nobody in', function () {
    $user = $this->createUser();
    $links = app(EmailLinks::class);
    $token = $links->issue($user, 15);

    $user->forceFill(['password' => Hash::make('another-password')])->save();

    expect($links->peek($token))->toBeNull();
    expect($links->consume($token))->toBeNull();
});

test('a link asked before the email changed logs nobody in', function () {
    $user = $this->createUser(['email' => 'before@example.com']);
    $links = app(EmailLinks::class);
    $token = $links->issue($user, 15);

    $user->forceFill(['email' => 'after@example.com'])->save();

    expect($links->consume($token))->toBeNull();
});

test('an empty token finds nobody', function () {
    $links = app(EmailLinks::class);

    expect($links->peek(''))->toBeNull();
    expect($links->consume(''))->toBeNull();
});
