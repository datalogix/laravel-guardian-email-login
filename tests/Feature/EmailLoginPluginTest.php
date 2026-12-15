<?php

namespace Datalogix\GuardianEmailLogin\Tests\Feature;

use Closure;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Livewire\LivewireAdapter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Http\Middleware\SetUpFortress;
use Datalogix\Guardian\Http\Middleware\ThrottleRequests;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Features\EmailLoginFeature;
use Datalogix\GuardianEmailLogin\Framework\Livewire\Pages\EmailLogin;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Orchestra\Testbench\Pest\defineEnvironment;

defineEnvironment(function () {
    $this->withFortresses(fn (): array => [
        Fortress::make()->basic()->plugin(EmailLoginPlugin::make()),
        Fortress::make()->admin()->plugin(EmailLoginPlugin::make(emailLoginVerifyMaxAttempts: 2)),
    ]);
});

test('a user mail reaches logs in by e-mail', function () {
    expect(Guardian::loginMethodsFor($this->createUser()))->toContain('email-login');
});

test('the fortress e-mails its users', function () {
    expect(Fortress::make()->id('app')->plugin(EmailLoginPlugin::make())->sendsEmails())->toBeTrue();
    expect(Fortress::make()->id('app')->plugin(EmailLoginPlugin::make(emailLogin: false))->sendsEmails())->toBeFalse();
});

test('its livewire page is discovered', function () {
    $fortress = Fortress::make()->livewire()->basic('pages')->plugin(EmailLoginPlugin::make());

    expect((new LivewireAdapter)->components($fortress))->toContain(EmailLogin::class);
})->group('livewire');

test('each fortress counts its own requests', function () {
    $prefixes = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route) => $route->gatherMiddleware())
        ->filter(fn (array $middleware) => collect($middleware)->contains(fn ($name) => is_string($name) && Str::startsWith($name, SetUpFortress::class)))
        ->flatten()
        ->filter(fn ($middleware) => is_string($middleware) && Str::startsWith($middleware, ['throttle:', ThrottleRequests::class.':']))
        ->map(fn (string $middleware) => explode(',', $middleware)[2] ?? null)
        ->all();

    expect($prefixes)->toContain('guardian:default:email-login:');
    expect($prefixes)->toContain('guardian:admin:email-login:');
});

it('knows its fortress', function () {
    expect(EmailLoginPlugin::for(Guardian::getFortress('admin'))->getFortress())->toBe(Guardian::getFortress('admin'));
});

test('turned off, it leaves no login method, button or props', function () {
    $plugin = EmailLoginPlugin::for(Guardian::getDefaultFortress())->configure(emailLogin: false);
    $fortress = $plugin->getFortress();

    expect($plugin->isEnabled())->toBeFalse()
        ->and(EmailLoginPlugin::enabledFor($fortress))->toBeFalse()
        ->and(Guardian::loginMethodsFor($this->createUser()))->not->toContain('email-login')
        ->and($fortress->getPageProps('login'))->not->toHaveKey('emailLoginMode')
        ->and(array_map(fn (string|Closure $slot) => value($slot), $fortress->getLivewireSlots('login.after')))->each->toBe('');
});

test('opening links has a limit of its own', function () {
    $throttleOf = fn (string $name) => collect(Route::getRoutes()->getByName($name)->gatherMiddleware())
        ->first(fn ($middleware) => is_string($middleware) && Str::startsWith($middleware, ThrottleRequests::class.':'));

    expect($throttleOf('auth.login.email.verify'))->toContain(':6,1,')
        ->and($throttleOf('guardian.admin.auth.login.email.verify'))->toContain(':2,1,');

    $plugin = EmailLoginPlugin::for(Guardian::getDefaultFortress())->configure(emailLoginVerifyMaxAttempts: 0);
    expect($plugin->getEmailLoginVerifyMaxAttempts())->toBeFalse();

    Route::name('unlimited.')->group(fn () => $plugin->getFortress()->getFeature(EmailLoginFeature::class)->registerRoutes());
    Route::getRoutes()->refreshNameLookups();
    expect($throttleOf('unlimited.auth.login.email.verify'))->toBeNull();
});
