<?php

namespace Datalogix\GuardianMagicLink\Tests\Feature;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Framework\Livewire\LivewireAdapter;
use Datalogix\Guardian\Http\Middleware\SetUpFortress;
use Datalogix\GuardianMagicLink\Framework\Livewire\Pages\MagicLink;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Datalogix\GuardianMagicLink\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Attributes\WithFortresses;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;

class MagicLinkPluginTest extends TestCase
{
    protected function fortresses(): array
    {
        return [
            Fortress::make()->basic()->plugin(MagicLinkPlugin::make()),
            Fortress::make()->admin()->plugin(MagicLinkPlugin::make()),
        ];
    }

    protected function withMagicLinkOnly(): array
    {
        return [Fortress::make()->basic()->login(false)->plugin(MagicLinkPlugin::make())->passwordUpdate()];
    }

    #[WithFortresses('withMagicLinkOnly')]
    public function test_without_the_login_a_guest_is_sent_to_the_sign_in_link_page(): void
    {
        $this->get('/account/password')->assertRedirect(url('/login/link'));
    }

    public function test_the_fortress_e_mails_its_users(): void
    {
        $this->assertTrue(Fortress::make()->id('app')->plugin(MagicLinkPlugin::make())->sendsEmails());
        $this->assertFalse(Fortress::make()->id('app')->plugin(MagicLinkPlugin::make(routeAction: false))->sendsEmails());
    }

    #[Group('livewire')]
    public function test_its_livewire_page_is_discovered(): void
    {
        $fortress = Fortress::make()->livewire()->basic('pages')->plugin(MagicLinkPlugin::make());

        $this->assertContains(MagicLink::class, (new LivewireAdapter)->components($fortress));
    }

    public function test_each_fortress_counts_its_own_requests(): void
    {
        $prefixes = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->gatherMiddleware())
            ->filter(fn (array $middleware) => collect($middleware)->contains(fn ($name) => is_string($name) && Str::startsWith($name, SetUpFortress::class)))
            ->flatten()
            ->filter(fn ($middleware) => is_string($middleware) && Str::startsWith($middleware, 'throttle:'))
            ->map(fn (string $middleware) => explode(',', $middleware)[2] ?? null)
            ->all();

        $this->assertContains('guardian:default:magic-link:', $prefixes);
        $this->assertContains('guardian:admin:magic-link:', $prefixes);
    }
}
