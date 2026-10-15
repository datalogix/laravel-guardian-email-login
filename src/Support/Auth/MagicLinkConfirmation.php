<?php

namespace Datalogix\GuardianMagicLink\Support\Auth;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\UserAttributes;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Illuminate\Http\Request;

class MagicLinkConfirmation
{
    public function isOpening(Request $request): bool
    {
        return $request->routeIs(Guardian::generateRouteName(MagicLinkPlugin::get()->getMagicLinkFeature()->getEndpointName('verify')));
    }

    /**
     * The e-mail of the account the link signs in to, or null when it no longer works.
     */
    public function emailFor(string $token): ?string
    {
        $user = app(MagicLinks::class)->peek($token);

        return $user === null ? null : (string) UserAttributes::get($user, 'email');
    }
}
