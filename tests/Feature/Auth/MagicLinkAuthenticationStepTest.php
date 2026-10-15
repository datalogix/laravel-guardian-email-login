<?php

namespace Datalogix\GuardianMagicLink\Tests\Feature\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\AuthenticationFlowResult;
use Datalogix\GuardianMagicLink\Actions\SignInWithMagicLink;
use Datalogix\GuardianMagicLink\Exceptions\MagicLinkException;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Datalogix\GuardianMagicLink\Support\Auth\MagicLinks;
use Datalogix\GuardianMagicLink\Tests\Fixtures\RefusingStep;
use Datalogix\GuardianMagicLink\Tests\TestCase;
use Datalogix\GuardianPluginKit\Testing\Fixtures\Steps\AcceptTermsStep;

/**
 * A link only stands for the password: the authentication steps, like a second factor, still run.
 */
class MagicLinkAuthenticationStepTest extends TestCase
{
    protected function fortresses(): array
    {
        return [Fortress::make()->product()->plugin(MagicLinkPlugin::make())->authenticationStep('terms', AcceptTermsStep::class)->default()];
    }

    public function test_the_authentication_steps_still_run(): void
    {
        $user = $this->createUser(['name' => 'Needs Terms', 'email_verified_at' => now()]);
        $token = app(MagicLinks::class)->issue($user, 15);

        $this->assertEquals(AuthenticationFlowResult::pending('terms'), app(SignInWithMagicLink::class)($token));

        $this->assertFalse(Guardian::isAuthenticated());
    }

    public function test_a_link_whose_step_refuses_to_start_is_kept_to_try_again(): void
    {
        Guardian::getDefaultFortress()->authenticationStep('refusing', RefusingStep::class);
        $user = $this->createUser(['email_verified_at' => now()]);
        $token = app(MagicLinks::class)->issue($user, 15);

        try {
            app(SignInWithMagicLink::class)($token);
            $this->fail('The step refused, but the user was signed in.');
        } catch (MagicLinkException $exception) {
            $this->assertSame(['Too many codes sent.'], $exception->errors()['login']);
        }

        $this->assertTrue($user->is(app(MagicLinks::class)->peek($token)));
    }
}
