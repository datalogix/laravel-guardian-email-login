<?php

namespace Datalogix\GuardianEmailLogin\Tests\Unit;

use Datalogix\Guardian\Testing\Concerns\ChecksPageTranslations;
use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    use ChecksPageTranslations;

    protected static function packagePath(): string
    {
        return dirname(__DIR__, 2);
    }

    protected static function knownPageLines(): array
    {
        return ['E-mail me a login link'];
    }

    protected static function knownViewLines(): array
    {
        return ['Log in as :email?'];
    }

    protected static function knownPhpLines(): array
    {
        return ['Failed login: wrong code sent by e-mail'];
    }
}
