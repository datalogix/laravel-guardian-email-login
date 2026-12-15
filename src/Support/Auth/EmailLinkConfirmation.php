<?php

namespace Datalogix\GuardianEmailLogin\Support\Auth;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Illuminate\Http\Request;

class EmailLinkConfirmation
{
    public function isOpening(Request $request): bool
    {
        return $request->routeIs(Guardian::generateRouteName(EmailLoginPlugin::get()->getEmailLoginFeature()->getEndpointName('verify')));
    }

    /**
     * The e-mail of the account the opened link logs in to, or null when it no longer works.
     */
    public function emailFor(Request $request): ?string
    {
        // Checked here rather than by the `signed` middleware: its bare 403 would hide why the link failed.
        if (! $this->hasValidSignature($request)) {
            return null;
        }

        $user = app(EmailLinks::class)->peek((string) $request->query('token'));

        return $user === null ? null : (string) UserAttributes::get($user, 'email');
    }

    public function hasValidSignature(Request $request): bool
    {
        return $request->hasValidSignature();
    }
}
