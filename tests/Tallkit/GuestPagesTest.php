<?php

namespace Datalogix\GuardianMagicLink\Tests\Tallkit;

use Datalogix\Guardian\Fortress;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use PHPUnit\Framework\Attributes\Group;

#[Group('tallkit')]
class GuestPagesTest extends TallkitTestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->product()->plugin(MagicLinkPlugin::make())->emailVerification(isRequired: false)->default()];
    }

    public function test_login_links_to_the_sign_in_link_page(): void
    {
        $this->assertRendersInBothLanguages(fn () => $this->get('/login'), ['E-mail me a sign-in link']);
    }

    public function test_magic_link(): void
    {
        $this->assertRendersInBothLanguages(fn () => $this->get('/login/link'), [
            'Sign in with a link',
            'Send sign-in link',
            'Sign in with password',
        ]);
    }
}
