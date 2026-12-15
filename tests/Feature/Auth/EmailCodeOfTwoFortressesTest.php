<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Illuminate\Support\Facades\Notification;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->plugin(EmailLoginPlugin::make(mode: 'code')),
        Fortress::make()->admin()->plugin(EmailLoginPlugin::make(mode: 'code')),
    ]);
});

beforeEach(function () {
    Notification::fake();
});

test('a code pending in one fortress is not seen by another', function () {
    $user = $this->createUser();
    $codes = app(EmailCodes::class);
    $code = $codes->issue($user->email, $user, 10, Guardian::getFortress('default'));

    expect($codes->isPending(Guardian::getFortress('admin')))->toBeFalse();
    expect($codes->consume($code, Guardian::getFortress('admin')))->toBeNull();
    $this->get('/admin/login/email')->assertOk()->assertSee('request code');
    $this->get('/login/email')->assertOk()->assertSee('code code');
    expect($codes->isPending(Guardian::getFortress('default')))->toBeTrue();
})->group('livewire');
