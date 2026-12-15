<?php

namespace Datalogix\GuardianEmailLogin\Framework\Inertia\Controllers;

use Datalogix\Guardian\Framework\Inertia\Controllers\PageController;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailCode;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailLink;
use Datalogix\GuardianEmailLogin\Actions\RequestEmailLogin;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinkConfirmation;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class EmailLoginController extends PageController
{
    protected static function page(): string
    {
        return 'email-login';
    }

    public static function endpoints(): array
    {
        return [
            'submit' => ['post', '', 'submit'],
            'confirm' => ['post', '/verify', 'confirm'],
            'code' => ['post', '/code', 'code'],
            'cancel-code' => ['delete', '/code', 'cancelCode'],
        ];
    }

    protected function props(Request $request): array
    {
        $confirmation = app(EmailLinkConfirmation::class);
        $email = $confirmation->isOpening($request) ? $confirmation->emailFor($request) : null;

        return [
            // Posted to with the query of the link only: its URL comes with the confirmation.
            'endpoints' => Arr::except($this->endpointUrls(), 'confirm'),
            'identifierField' => $this->identifierField(),
            'loginUrl' => Guardian::getLoginUrl(),
            'mode' => EmailLoginPlugin::get()->getMode()->value,
            'codeStep' => ! $confirmation->isOpening($request) && app(EmailCodes::class)->isPending(),
            'confirmation' => $email === null ? null : [
                'email' => $email,
                'url' => EmailLoginPlugin::get()->getEmailLoginFeature()->getEndpointUrl('confirm').'?'.$request->getQueryString(),
            ],
            'linkError' => $confirmation->isOpening($request) && $email === null ? EmailLoginException::invalid()->getMessage() : null,
        ];
    }

    /**
     * @return mixed
     */
    public function submit(Request $request)
    {
        $action = app(RequestEmailLogin::class);
        $data = $request->validate($action::rules(), [], $action::validationAttributes());

        $status = $action($data);

        return $this->respond(EmailLoginPlugin::get()->getEmailLoginFeature()->makeResponse(['status' => $status]), $request);
    }

    /**
     * @return mixed
     */
    public function code(Request $request)
    {
        $action = app(LoginWithEmailCode::class);
        $data = $request->validate($action::rules());

        try {
            $result = $action($data);
        } catch (EmailLoginException $exception) {
            // Discarded after the last wrong guess: back to asking for another one, the error above the form.
            if (app(EmailCodes::class)->isPending()) {
                throw $exception;
            }

            return Redirector::redirect(EmailLoginPlugin::get()->getEmailLoginUrl())->withErrors(['link' => Arr::flatten($exception->errors())]);
        }

        return $this->respond($result->toResponse(Guardian::getLoginFeature()->getResponse()), $request);
    }

    /**
     * @return mixed
     */
    public function cancelCode()
    {
        app(EmailCodes::class)->forget();

        return Redirector::redirect(EmailLoginPlugin::get()->getEmailLoginUrl());
    }

    /**
     * @return mixed
     */
    public function confirm(Request $request)
    {
        try {
            // Posted to the URL of the link, so its signature still covers the token.
            if (! app(EmailLinkConfirmation::class)->hasValidSignature($request)) {
                throw EmailLoginException::invalid();
            }

            $result = app(LoginWithEmailLink::class)((string) $request->query('token'));
        } catch (EmailLoginException $exception) {
            // Not under `identifier`: the page shows it like the error of a link it opened, not of the form.
            return Redirector::redirect(EmailLoginPlugin::get()->getEmailLoginUrl())->withErrors(['link' => Arr::flatten($exception->errors())]);
        }

        return $this->respond($result->toResponse(Guardian::getLoginFeature()->getResponse()), $request);
    }
}
