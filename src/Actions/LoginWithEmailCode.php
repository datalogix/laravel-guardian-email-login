<?php

namespace Datalogix\GuardianEmailLogin\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Actions\Concerns\MarksEmailVerified;
use Datalogix\Guardian\Actions\Concerns\RemapsIdentifierField;
use Datalogix\Guardian\Enums\AccountEvent;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Flow\LoginAttempt;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlow;
use Datalogix\Guardian\Support\Flow\PostAuthenticationFlowResult;
use Datalogix\GuardianEmailLogin\Actions\Concerns\LimitsEachAddress;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Illuminate\Auth\Events\Failed;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class LoginWithEmailCode
{
    use HasRateLimiter;
    use LimitsEachAddress;
    use MarksEmailVerified;
    use RemapsIdentifierField;

    /**
     * Wrong codes an identifier takes in a day from one IP, whatever the codes and browsers: each new code gets a few guesses.
     */
    public const DAILY_MAX_ATTEMPTS = 20;

    /**
     * Wrong codes an identifier takes in a day from every IP together: many addresses guessing get no more than this.
     * Higher than per IP, so a single address guessing for a day does not lock the owner out.
     */
    public const DAILY_ACCOUNT_MAX_ATTEMPTS = 100;

    public function __construct(
        protected EmailCodes $emailCodes,
        protected PostAuthenticationFlow $postAuthenticationFlow,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(array $data = []): PostAuthenticationFlowResult
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();
        $identifier = $this->emailCodes->identifier($fortress) ?? throw EmailLoginException::invalidCode();

        $maxAttempts = EmailLoginPlugin::get()->getEmailLoginFeature()->getMaxAttempts();
        // On the identifier typed, with or without an account: a counter of its own would tell real accounts apart.
        $throttleKey = $this->throttleKey('code|'.$identifier, includeIp: false);
        $addressThrottleKey = $this->throttleKey('code-address|'.$identifier);
        $addressMaxAttempts = $this->addressMaxAttempts($maxAttempts);
        // With the IP: a stranger guessing for a day does not lock the owner out too.
        $dailyThrottleKey = $this->throttleKey('code-daily|'.$identifier);
        $dailyMaxAttempts = $this->shouldThrottle($maxAttempts) ? static::DAILY_MAX_ATTEMPTS : false;
        $accountDailyThrottleKey = $this->throttleKey('code-daily-account|'.$identifier, includeIp: false);
        $accountDailyMaxAttempts = $this->shouldThrottle($maxAttempts) ? static::DAILY_ACCOUNT_MAX_ATTEMPTS : false;
        $onLockout = function (int $seconds, bool $started) use ($fortress): void {
            if ($started) {
                $this->recordFailure($fortress, AccountEvent::LockedOut);
            }

            throw EmailLoginException::codeRateLimited($seconds);
        };

        // Each address first: once over its own limits, it takes nothing more of those the owner shares.
        $this->reserveAttempt($addressThrottleKey, $addressMaxAttempts, $onLockout);
        $this->reserveAttempt($dailyThrottleKey, $dailyMaxAttempts, $onLockout, 86400);
        $this->reserveAttempt($throttleKey, $maxAttempts, $onLockout);
        $this->reserveAttempt($accountDailyThrottleKey, $accountDailyMaxAttempts, $onLockout, 86400);

        $user = $this->emailCodes->consume((string) ($data['code'] ?? ''), $fortress);

        if (! $user instanceof Model) {
            $this->recordFailure($fortress, AccountEvent::LoginFailed, failed: true);

            throw EmailLoginException::invalidCode();
        }

        if (Guardian::cannotAccess($user)) {
            throw EmailLoginException::invalidCode();
        }

        $this->clearAttempts($addressThrottleKey, $addressMaxAttempts);
        $this->clearAttempts($throttleKey, $maxAttempts);

        // The day counts the wrong codes alone, like the second factor does.
        if ($this->shouldThrottle($dailyMaxAttempts)) {
            $this->rateLimiter()->decrement($dailyThrottleKey, 86400);
            $this->rateLimiter()->decrement($accountDailyThrottleKey, 86400);
        }

        // The code reached the address: that is what verifying it means.
        $this->markEmailVerified($user);

        // The authentication steps still run: a code only stands for the password.
        try {
            return $this->postAuthenticationFlow->handle(new LoginAttempt($user, false, 'email_code'), fortress: $fortress);
        } catch (ValidationException $exception) {
            // A step refused to start, like a code of its own that could not be sent: this one is kept to try again.
            $this->emailCodes->release($fortress);

            throw EmailLoginException::withMessages(['code' => Arr::flatten($exception->errors())]);
        }
    }

    /**
     * Like a wrong password, for the accounts that exist. After the response: finding the account takes time
     * only for those, which would tell them apart.
     */
    protected function recordFailure(Fortress $fortress, AccountEvent $event, bool $failed = false): void
    {
        $credentials = $this->remapIdentifierField(['identifier' => $this->emailCodes->identifier($fortress)]);

        defer(function () use ($fortress, $event, $failed, $credentials): void {
            $user = $this->emailCodes->user($fortress);

            if ($failed) {
                event(new Failed($fortress->getGuard(), $user, $credentials));
            }

            if ($user instanceof Model) {
                $fortress->recordAccountEvent($user, $event, ['method' => 'email_code']);
            }
        }, always: true);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:20'],
        ];
    }
}
