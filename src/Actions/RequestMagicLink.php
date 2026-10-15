<?php

namespace Datalogix\GuardianMagicLink\Actions;

use Datalogix\Guardian\Actions\Concerns\HasRateLimiter;
use Datalogix\Guardian\Actions\Concerns\RemapsLoginField;
use Datalogix\Guardian\Actions\Contracts\HasValidationRules;
use Datalogix\Guardian\Exceptions\UnsupportedAuthGuardException;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\UserAttributes;
use Datalogix\GuardianMagicLink\Exceptions\MagicLinkException;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;
use Datalogix\GuardianMagicLink\Notifications\MagicLinkNotification;
use Datalogix\GuardianMagicLink\Support\Auth\MagicLinks;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Timebox;

class RequestMagicLink implements HasValidationRules
{
    use HasRateLimiter;
    use RemapsLoginField;

    public const GENERIC_STATUS = 'If an account exists for that login, we have emailed a sign-in link.';

    public function __invoke(array $data = []): string
    {
        $login = (string) Guardian::getIdentifierKey()->normalize($data['login'] ?? '');
        $maxAttempts = MagicLinkPlugin::get()->getMagicLinkFeature()->getMaxAttempts();
        $onLockout = fn (int $seconds) => throw MagicLinkException::rateLimited($seconds);

        // Limited per login wherever it is asked from, and per IP: unlike a reset, no broker throttles the mails.
        return $this->throttleAction(
            fn () => $this->throttleAction(fn () => $this->send($data), $onLockout, $login, $maxAttempts, includeIp: false),
            $onLockout,
            maxAttempts: $this->ipMaxAttempts($maxAttempts),
        );
    }

    /**
     * The same answer, in the same time, whether or not the account exists.
     */
    protected function send(array $data): string
    {
        return app(Timebox::class)->call(function () use ($data) {
            $user = $this->retrieveUser($data);

            if ($user instanceof Model && ! Guardian::cannotAccess($user) && UserAttributes::canReceiveMail($user)) {
                $notification = app(MagicLinkNotification::class, [
                    'url' => $this->url($user),
                    'minutes' => MagicLinkPlugin::get()->getMagicLinkExpireMinutes(),
                ]);

                // After the response: sending takes time only for accounts that exist, which would tell them apart.
                defer(fn () => $user->notify($notification), always: true);
            }

            return static::GENERIC_STATUS;
        }, config('auth.timebox_duration', 200000));
    }

    protected function url(Model $user): string
    {
        $minutes = MagicLinkPlugin::get()->getMagicLinkExpireMinutes();

        return URL::temporarySignedRoute(
            Guardian::generateRouteName(MagicLinkPlugin::get()->getMagicLinkFeature()->getEndpointName('verify')),
            now()->addMinutes($minutes),
            ['token' => app(MagicLinks::class)->issue($user, $minutes)],
        );
    }

    protected function retrieveUser(array $data): mixed
    {
        try {
            return Guardian::authProvider()->retrieveByCredentials($this->remapLoginField(['login' => $data['login'] ?? '']));
        } catch (UnsupportedAuthGuardException) {
            return null;
        }
    }

    public static function rules(): array
    {
        return [
            'login' => Guardian::getIdentifierKey()->rules(),
        ];
    }
}
