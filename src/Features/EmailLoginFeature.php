<?php

namespace Datalogix\GuardianEmailLogin\Features;

use Datalogix\Guardian\Features\Feature;
use Datalogix\Guardian\Http\Middleware\RedirectIfAuthenticated;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Http\Responses\EmailLoginResponse;
use Illuminate\Support\Facades\Route;

class EmailLoginFeature extends Feature
{
    protected function defaultRouteSlug(): string
    {
        return 'login/email';
    }

    protected function defaultRouteName(): string
    {
        return 'auth.login.email';
    }

    protected function defaultResponse(): string
    {
        return EmailLoginResponse::class;
    }

    protected function defaultMaxAttempts(): int|false
    {
        return 5;
    }

    protected function page(): string
    {
        return 'email-login';
    }

    public function registerRoutes(): void
    {
        $this->registerPageRoute($this->getRouteSlug(), RedirectIfAuthenticated::class);

        $plugin = EmailLoginPlugin::for($this->fortress);

        if (! $plugin->getMode()->sendsLinks()) {
            return;
        }

        $maxAttempts = $plugin->getEmailLoginVerifyMaxAttempts();

        // The page again, asking to log in: a scanner that opens the link does not use it up.
        // Not `signed`: the page checks the signature, to say why a link failed instead of a bare 403.
        Route::get($this->getRouteSlug().'/verify', $this->getRouteAction())
            ->middleware($maxAttempts === false ? [RedirectIfAuthenticated::class] : [RedirectIfAuthenticated::class, $this->throttleMiddleware($maxAttempts)])
            ->name($this->getEndpointName('verify'));
    }
}
