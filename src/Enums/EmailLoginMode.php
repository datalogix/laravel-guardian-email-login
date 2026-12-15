<?php

namespace Datalogix\GuardianEmailLogin\Enums;

/**
 * What the e-mail brings to log in with: a link, a code typed in the browser that asked for it, or both.
 */
enum EmailLoginMode: string
{
    case Link = 'link';
    case Code = 'code';
    case Both = 'both';

    public function sendsLinks(): bool
    {
        return $this !== self::Code;
    }

    public function sendsCodes(): bool
    {
        return $this !== self::Link;
    }
}
