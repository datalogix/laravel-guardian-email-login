<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Testing\Fixtures\Plugins\DashboardPlugin;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [Fortress::make()->basic()->login(false)->plugin(EmailLoginPlugin::make())->plugin(DashboardPlugin::make())]);
});

test('without the login a guest is sent to the email login page', function () {
    $this->get('/dashboard')->assertRedirect(url('/login/email'));
});
