<?php

namespace Datalogix\GuardianMagicLink\Framework\Inertia\Controllers;

use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianMagicLink\Actions\RequestMagicLink;
use Datalogix\GuardianMagicLink\Actions\SignInWithMagicLink;
use Datalogix\GuardianMagicLink\Exceptions\MagicLinkException;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Datalogix\GuardianMagicLink\Support\Auth\MagicLinkConfirmation;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class MagicLinkController extends PageController
{
    protected static function page(): string
    {
        return 'magic-link';
    }

    public static function endpoints(): array
    {
        return [
            'submit' => ['post', '', 'submit'],
            'confirm' => ['post', '/verify', 'confirm'],
        ];
    }

    protected function props(Request $request): array
    {
        $confirmation = app(MagicLinkConfirmation::class);
        $email = $confirmation->isOpening($request) ? $confirmation->emailFor((string) $request->query('token')) : null;

        return [
            // Posted to with the query of the link only: its URL comes with the confirmation.
            'endpoints' => Arr::except($this->endpointUrls(), 'confirm'),
            'identifier' => $this->identifier(),
            'loginUrl' => Guardian::loginUrl(),
            'confirmation' => $email === null ? null : [
                'email' => $email,
                'url' => MagicLinkPlugin::get()->getMagicLinkFeature()->getEndpointUrl('confirm').'?'.$request->getQueryString(),
            ],
            'linkError' => $confirmation->isOpening($request) && $email === null ? MagicLinkException::invalid()->getMessage() : null,
        ];
    }

    public function submit(Request $request)
    {
        $action = app(RequestMagicLink::class);
        $data = $request->validate($action::rules());

        $status = $action($data);

        return $this->respond(app(MagicLinkPlugin::get()->getMagicLinkFeature()->getResponse(), ['status' => $status]), $request);
    }

    public function confirm(Request $request)
    {
        // Posted to the URL of the link, so its signature still covers the token.
        if (! $request->hasValidSignature()) {
            abort(403);
        }

        try {
            $result = app(SignInWithMagicLink::class)((string) $request->query('token'));
        } catch (MagicLinkException $exception) {
            // Not under `login`: the page shows it like the error of a link it opened, not of the form.
            return Redirector::redirect(MagicLinkPlugin::get()->magicLinkUrl())->withErrors(['link' => Arr::flatten($exception->errors())]);
        }

        return $this->respond(Guardian::respondToAuthenticationFlow($result, Guardian::getLoginFeature()->getResponse()), $request);
    }
}
