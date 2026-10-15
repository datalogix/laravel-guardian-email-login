<?php

namespace Datalogix\GuardianMagicLink\Framework\Livewire\Pages;

use Datalogix\Guardian\Contracts\Identifier;
use Datalogix\Guardian\Framework\Livewire\Pages\Page;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianMagicLink\Actions\RequestMagicLink;
use Datalogix\GuardianMagicLink\Actions\SignInWithMagicLink;
use Datalogix\GuardianMagicLink\Exceptions\MagicLinkException;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Datalogix\GuardianMagicLink\Support\Auth\MagicLinkConfirmation;
use Livewire\Attributes\Locked;

class MagicLink extends Page
{
    #[Locked]
    public Identifier $identifierKey;

    public string $login = '';

    #[Locked]
    public ?string $token = null;

    #[Locked]
    public ?string $email = null;

    public function mount()
    {
        $this->identifierKey = Guardian::getIdentifierKey();

        $confirmation = app(MagicLinkConfirmation::class);

        if (! $confirmation->isOpening(request())) {
            return;
        }

        $token = (string) request()->query('token');
        $this->email = $confirmation->emailFor($token);

        if ($this->email === null) {
            $this->addError('login', MagicLinkException::invalid()->getMessage());

            return;
        }

        $this->token = $token;
    }

    public function submit()
    {
        $action = app(RequestMagicLink::class);
        $data = $this->validate($action::rules());

        $status = $action($data);

        return app(MagicLinkPlugin::get()->getMagicLinkFeature()->getResponse(), ['status' => $status]);
    }

    public function confirm()
    {
        try {
            $result = app(SignInWithMagicLink::class)((string) $this->token);
        } catch (MagicLinkException $exception) {
            $this->reset('token', 'email');
            $this->addError('login', $exception->getMessage());

            return;
        }

        return Guardian::respondToAuthenticationFlow($result, Guardian::getLoginFeature()->getResponse());
    }
}
