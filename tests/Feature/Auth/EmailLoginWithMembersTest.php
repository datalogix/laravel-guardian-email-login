<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinks;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->product()->plugin(EmailLoginPlugin::make())->default(),
        Fortress::make()->basic('members')->path('members')->plugin(EmailLoginPlugin::make()),
    ]);
});

beforeEach(function () {
    Notification::fake();
});

test('a token finds nobody in another fortress', function () {
    $user = $this->createUser();
    $token = app(EmailLinks::class)->issue($user, 15);

    Guardian::setCurrentFortress(Guardian::getFortress('members'));

    expect(app(EmailLinks::class)->consume($token))->toBeNull();
});
