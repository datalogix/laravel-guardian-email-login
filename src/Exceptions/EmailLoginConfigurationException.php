<?php

namespace Datalogix\GuardianEmailLogin\Exceptions;

use Datalogix\Guardian\Exceptions\ConfigurationException;
use Datalogix\GuardianEmailLogin\Enums\EmailLoginMode;

class EmailLoginConfigurationException extends ConfigurationException
{
    public static function unknownMode(string $fortressId, string $mode): self
    {
        $modes = implode(', ', array_column(EmailLoginMode::cases(), 'value'));

        return new self("The fortress [{$fortressId}] logs in by e-mail with the mode [{$mode}], which is not one of: {$modes}.");
    }
}
