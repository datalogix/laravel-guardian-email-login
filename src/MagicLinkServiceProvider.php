<?php

namespace Datalogix\GuardianMagicLink;

use Datalogix\Guardian\Framework\Inertia\InertiaAdapter;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\EventTypes;
use Illuminate\Support\ServiceProvider;

class MagicLinkServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->callAfterResolving(EventTypes::class, fn (EventTypes $types) => $types
            ->addSignInMethod('magic_link', fn () => __('Signed in with a link sent by e-mail')));
    }

    public function boot(): void
    {
        // The tags of Guardian: publishing its views or pages publishes those of the plugin too.
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'guardian');
        $this->publishes([
            __DIR__.'/../resources/views' => $this->app->resourcePath('views/vendor/guardian'),
        ], 'guardian-views');

        $pages = $this->app->resourcePath('js/pages/'.InertiaAdapter::DEFAULT_PREFIX);
        $this->publishes([__DIR__.'/../resources/js/vue' => $pages], 'guardian-inertia-vue');
        $this->publishes([__DIR__.'/../resources/js/react' => $pages], 'guardian-inertia-react');

        // Like Guardian's: its own folder, as the files of both would have the same names.
        $this->loadJsonTranslationsFrom(__DIR__.'/../resources/lang');
        $this->loadJsonTranslationsFrom($this->app->langPath('vendor/guardian-magic-link'));
        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/guardian-magic-link'),
        ], 'guardian-magic-link-lang');
        Guardian::registerPageLines(__DIR__.'/../resources/lines.json');
    }
}
