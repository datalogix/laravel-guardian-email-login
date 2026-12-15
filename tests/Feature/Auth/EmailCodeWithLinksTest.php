<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianEmailLogin\Actions\RequestEmailLogin;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Datalogix\GuardianEmailLogin\Tests\Concerns\ReadsEmailLoginNotifications;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

uses(ReadsEmailLoginNotifications::class);

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->product()->plugin(EmailLoginPlugin::make())->default()]);
});

beforeEach(function () {
    Notification::fake();
});

test('links alone send no code', function () {
    $user = $this->createUser();

    app(RequestEmailLogin::class)(['identifier' => $user->email]);

    expect($this->notificationOf($user)->code)->toBeNull();
    expect(app(EmailCodes::class)->isPending())->toBeFalse();
});
