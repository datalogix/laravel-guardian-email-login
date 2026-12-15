<?php

namespace Datalogix\GuardianEmailLogin\Framework\Livewire\Pages;

use Datalogix\Guardian\Contracts\IdentifierType;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailCode;
use Datalogix\GuardianEmailLogin\Actions\LoginWithEmailLink;
use Datalogix\GuardianEmailLogin\Actions\RequestEmailLogin;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinkConfirmation;
use Livewire\Attributes\Locked;

class EmailLogin extends Page
{
    #[Locked]
    public IdentifierType $identifierType;

    public string $identifier = '';

    #[Locked]
    public ?string $token = null;

    #[Locked]
    public ?string $email = null;

    #[Locked]
    public bool $codeStep = false;

    public string $code = '';

    /**
     * @return void
     */
    public function mount()
    {
        $this->identifierType = Guardian::getIdentifierType();

        $confirmation = app(EmailLinkConfirmation::class);

        if (! $confirmation->isOpening(request())) {
            $this->codeStep = app(EmailCodes::class)->isPending();

            return;
        }

        $this->email = $confirmation->emailFor(request());

        if ($this->email === null) {
            $this->addError('identifier', EmailLoginException::invalid()->getMessage());

            return;
        }

        $this->token = (string) request()->query('token');
    }

    /**
     * @return mixed
     */
    public function submit()
    {
        $action = app(RequestEmailLogin::class);
        $data = $this->validate($action::rules(), [], $action::validationAttributes());

        $status = $action($data);

        return EmailLoginPlugin::get()->getEmailLoginFeature()->makeResponse(['status' => $status]);
    }

    /**
     * @return mixed
     */
    public function verifyCode()
    {
        return $this->forgettingSecrets(function () {
            $action = app(LoginWithEmailCode::class);
            $data = $this->validate($action::rules());

            try {
                $result = $action($data);
            } catch (EmailLoginException $exception) {
                // Discarded after the last wrong guess: back to asking for another one.
                $this->codeStep = app(EmailCodes::class)->isPending();

                if ($this->codeStep) {
                    throw $exception;
                }

                $this->addError('identifier', collect($exception->errors())->flatten()->first());

                return;
            }

            return $result->toResponse(Guardian::getLoginFeature()->getResponse());
        }, 'code');
    }

    public function cancelCode(): void
    {
        app(EmailCodes::class)->forget();

        $this->reset('codeStep', 'code');
    }

    protected function getViewData(): array
    {
        return [
            'mode' => EmailLoginPlugin::get()->getMode()->value,
        ];
    }

    /**
     * @return mixed
     */
    public function confirm()
    {
        try {
            $result = app(LoginWithEmailLink::class)((string) $this->token);
        } catch (EmailLoginException $exception) {
            $this->reset('token', 'email');
            $this->addError('identifier', $exception->getMessage());

            return;
        }

        return $result->toResponse(Guardian::getLoginFeature()->getResponse());
    }
}
