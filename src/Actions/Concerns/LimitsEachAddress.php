<?php

namespace Datalogix\GuardianEmailLogin\Actions\Concerns;

trait LimitsEachAddress
{
    /**
     * What one IP address may take of the limit a minute of an identifier: one less, so a stranger always leaves an
     * attempt to the owner. A limit of 1 cannot be shared.
     */
    protected function addressMaxAttempts(int|false|null $maxAttempts): int|false|null
    {
        return is_int($maxAttempts) && $maxAttempts > 1 ? $maxAttempts - 1 : $maxAttempts;
    }
}
