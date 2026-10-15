<?php

namespace Datalogix\GuardianMagicLink\Http\Responses;

use Datalogix\Guardian\Response\Notifier;
use Datalogix\Guardian\Response\Redirector;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Illuminate\Contracts\Support\Responsable;

class MagicLinkResponse implements Responsable
{
    public function __construct(
        protected string $status,
    ) {}

    public function toResponse($request)
    {
        Notifier::notify($this->status, 'success');

        return Redirector::redirect(MagicLinkPlugin::get()->magicLinkUrl());
    }
}
