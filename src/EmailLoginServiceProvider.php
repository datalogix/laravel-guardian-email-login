<?php

namespace Datalogix\GuardianEmailLogin;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Plugins\RegistersPluginFiles;
use Illuminate\Support\ServiceProvider;

class EmailLoginServiceProvider extends ServiceProvider
{
    use RegistersPluginFiles;

    public function register(): void
    {
        $this->registerPluginFiles('guardian-email-login', dirname(__DIR__));

        Guardian::registerLoginMethod('email_link', fn (): string => __('Logged in with a link sent by e-mail'));
        Guardian::registerLoginMethod('email_code', fn (): string => __('Logged in with a code sent by e-mail'), fn (): string => __('Failed login: wrong code sent by e-mail'));
    }
}
