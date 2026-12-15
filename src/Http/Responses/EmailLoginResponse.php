<?php

namespace Datalogix\GuardianEmailLogin\Http\Responses;

use Datalogix\Guardian\Support\Routing\Redirector;
use Datalogix\Guardian\Support\Status;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Illuminate\Contracts\Support\Responsable;

class EmailLoginResponse implements Responsable
{
    public function __construct(
        protected string $status,
    ) {}

    public function toResponse($request)
    {
        Status::flash($this->status, 'success');

        return Redirector::redirect(EmailLoginPlugin::get()->getEmailLoginUrl());
    }
}
