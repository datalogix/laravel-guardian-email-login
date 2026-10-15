<?php

namespace Datalogix\GuardianMagicLink\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\GuardianMagicLink\Http\Responses\MagicLinkResponse;
use Illuminate\Support\Facades\Route;

class MagicLinkFeature extends Feature
{
    protected function defaultRouteAction()
    {
        return $this->resolveComponent('magic-link');
    }

    protected function defaultRouteSlug(): string
    {
        return 'login/link';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.login.link';
    }

    protected function defaultResponse(): string
    {
        return MagicLinkResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 5;
    }

    protected function pageName(): string
    {
        return 'magic-link';
    }

    public function registerRoutes(): void
    {
        $this->registerPageRoute($this->getRouteSlug(), RedirectIfAuthenticated::class);

        // The page again, asking to sign in: a scanner that opens the link does not use it up.
        Route::get($this->getRouteSlug().'/verify', $this->getRouteAction())
            ->middleware([RedirectIfAuthenticated::class, 'signed', $this->throttleMiddleware(6)])
            ->name($this->getEndpointName('verify'));
    }
}
