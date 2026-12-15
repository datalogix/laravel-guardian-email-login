<?php

namespace Datalogix\GuardianEmailLogin\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Actions\Concerns\RemapsIdentifierField;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianEmailLogin\Actions\Concerns\LimitsEachAddress;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Datalogix\GuardianEmailLogin\Enums\EmailLoginMode;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginException;
use Datalogix\GuardianEmailLogin\Notifications\EmailLoginNotification;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailCodes;
use Datalogix\GuardianEmailLogin\Support\Auth\EmailLinks;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

class RequestEmailLogin
{
    use HasRateLimiter;
    use LimitsEachAddress;
    use RemapsIdentifierField;

    /**
     * Mails an identifier is sent in a day, wherever they are asked from: whoever knows the address could otherwise
     * keep filling its inbox.
     */
    public const DAILY_DELIVERIES = 30;

    /**
     * Those one IP address may ask for an identifier in a day: fewer, so it alone does not use up the mails of the owner.
     */
    public const DAILY_ADDRESS_DELIVERIES = 10;

    public const GENERIC_STATUS = 'If an account exists with those details, we have emailed a login link.';

    public const CODE_STATUS = 'If an account exists with those details, we have emailed a login code.';

    public const BOTH_STATUS = 'If an account exists with those details, we have emailed a login link and code.';

    /**
     * @param  array<string, mixed>  $data
     */
    public function __invoke(array $data = []): string
    {
        $identifier = (string) Guardian::getIdentifierType()->normalize($data['identifier'] ?? '');
        $maxAttempts = EmailLoginPlugin::get()->getEmailLoginFeature()->getMaxAttempts();
        $onLockout = fn (int $seconds): never => throw EmailLoginException::rateLimited($seconds);

        $dailyDeliveries = $this->shouldThrottle($maxAttempts) ? static::DAILY_DELIVERIES : false;
        $dailyAddressDeliveries = $this->shouldThrottle($maxAttempts) ? static::DAILY_ADDRESS_DELIVERIES : false;

        // Each address first: once over its own limits, it takes nothing more of those the owner shares. On the identifier
        // typed, with or without an account, so no limit tells them apart.
        $this->reserveAttempt($this->throttleKey(), $this->ipMaxAttempts($maxAttempts), $onLockout);
        $this->reserveAttempt($this->throttleKey('address|'.$identifier), $this->addressMaxAttempts($maxAttempts), $onLockout);
        $this->reserveAttempt($this->throttleKey('address-daily|'.$identifier), $dailyAddressDeliveries, $onLockout, 86400);

        // Wherever it is asked from: unlike a reset, no broker throttles the mails.
        $this->reserveAttempt($this->throttleKey($identifier, includeIp: false), $maxAttempts, $onLockout);
        $this->reserveAttempt($this->throttleKey('daily|'.$identifier, includeIp: false), $dailyDeliveries, $onLockout, 86400);

        return $this->send($data, $identifier);
    }

    /**
     * The same answer, in the same time, whether or not the account exists.
     *
     * @param  array<string, mixed>  $data
     */
    protected function send(array $data, string $identifier): string
    {
        return app(Timebox::class)->call(function () use ($data, $identifier) {
            $plugin = EmailLoginPlugin::get();
            $mode = $plugin->getMode();
            $user = $this->retrieveUser($data);
            $user = $user instanceof Model && ! Guardian::cannotAccess($user) && UserAttributes::canReceiveMail($user) ? $user : null;

            // The link and the code of one e-mail: using one makes the other stop working.
            $pair = $mode === EmailLoginMode::Both && $user instanceof Model ? Str::random(40) : null;

            // Asked for every identifier, so the page goes on to the code whether or not the account exists.
            $code = $mode->sendsCodes() ? app(EmailCodes::class)->issue($identifier, $user, $plugin->getCodeExpireMinutes(), pair: $pair) : null;

            if ($user instanceof Model) {
                $notification = app(EmailLoginNotification::class, [
                    'url' => $mode->sendsLinks() ? $this->url($user, $pair) : null,
                    'minutes' => $plugin->getLinkExpireMinutes(),
                    'code' => $code,
                    'codeMinutes' => $plugin->getCodeExpireMinutes(),
                ]);

                // After the response: sending takes time only for accounts that exist, which would tell them apart.
                defer(fn () => $user->notify($notification), always: true); // @phpstan-ignore method.notFound (canReceiveMail() checked it)
            }

            return match ($mode) {
                EmailLoginMode::Link => static::GENERIC_STATUS,
                EmailLoginMode::Code => static::CODE_STATUS,
                EmailLoginMode::Both => static::BOTH_STATUS,
            };
        }, config('auth.timebox_duration', 200000));
    }

    /**
     * @param  Model&Authenticatable  $user
     */
    protected function url(Model $user, ?string $pair = null): string
    {
        $minutes = EmailLoginPlugin::get()->getLinkExpireMinutes();

        return URL::temporarySignedRoute(
            Guardian::generateRouteName(EmailLoginPlugin::get()->getEmailLoginFeature()->getEndpointName('verify')),
            now()->addMinutes($minutes),
            ['token' => app(EmailLinks::class)->issue($user, $minutes, $pair)],
        );
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Authenticatable|null
     */
    protected function retrieveUser(array $data): mixed
    {
        return Guardian::findUserProvider()?->retrieveByCredentials($this->remapIdentifierField(['identifier' => $data['identifier'] ?? '']));
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'identifier' => Guardian::getIdentifierType()->rules(),
        ];
    }
}
