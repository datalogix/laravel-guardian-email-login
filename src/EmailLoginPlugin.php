<?php

namespace Datalogix\GuardianEmailLogin;

use BackedEnum;
use Closure;
use Datalogix\Guardian\AbstractPlugin;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\GuardianEmailLogin\Enums\EmailLoginMode;
use Datalogix\GuardianEmailLogin\Exceptions\EmailLoginConfigurationException;
use Datalogix\GuardianEmailLogin\Features\EmailLoginFeature;
use Datalogix\GuardianEmailLogin\Framework\Inertia\Controllers\EmailLoginController;
use Datalogix\GuardianEmailLogin\Framework\Livewire\Pages\EmailLogin;
use Illuminate\Database\Eloquent\Model;

/**
 * Logging in with a link or a code sent by e-mail, instead of the password, for a fortress: one instance
 * each, made with `EmailLoginPlugin::make(...)`. `mode` picks what the e-mail brings (`link`, `code` or
 * `both`). The link works once, for `linkExpireMinutes`; the code works once, for `codeExpireMinutes`, in the
 * browser that asked for it; with `both`, using one makes the other stop working. The authentication steps still run.
 */
class EmailLoginPlugin extends AbstractPlugin
{
    protected int $linkExpireMinutes = 15;

    protected EmailLoginMode $mode = EmailLoginMode::Link;

    protected int $codeExpireMinutes = 10;

    /**
     * Links opened a minute per IP address, apart from `emailLoginMaxAttempts`: `false` for no limit.
     */
    protected int|false $emailLoginVerifyMaxAttempts = 6;

    public function getId(): string
    {
        return 'email-login';
    }

    /**
     * While the e-mail login page is on.
     */
    public function isEnabled(): bool
    {
        return $this->getEmailLoginFeature()->isEnabled();
    }

    protected function setUp(Fortress $fortress): void
    {
        Guardian::registerPages(Framework::Livewire, ['email-login' => EmailLogin::class]);
        Guardian::registerPages(Framework::Inertia, ['email-login' => EmailLoginController::class]);

        $fortress->feature(EmailLoginFeature::class);
        $this->getEmailLoginFeature()->configure();

        $fortress
            ->fallbackLoginUrl('email-login', fn (): ?string => $this->getEmailLoginUrl())
            ->pageProps('login', 'email-login', fn (): array => $this->isEnabled() ? ['emailLoginUrl' => $this->getEmailLoginUrl(), 'emailLoginMode' => $this->mode->value] : [])
            // Rendered by the layout, which has no data of the page.
            ->slot('login.after', 'email-login', livewire: fn () => $this->isEnabled() ? view('guardian::email-login-button', ['url' => $this->getEmailLoginUrl(), 'mode' => $this->mode->value])->render() : '', inertia: 'EmailLoginButton') // @phpstan-ignore argument.type (a view of the plugin, which Larastan doesn't load)
            ->sendsEmailsWhen('email-login', fn (): bool => $this->isEnabled())
            // Like asking for a link: only a user mail reaches.
            ->loginMethod('email-login', fn (Model $user): bool => $this->isEnabled() && UserAttributes::canReceiveMail($user));
    }

    /**
     * Only what is passed changes: calling it again keeps the rest.
     *
     * @param  string|Closure|array<int, string>|false|null  $emailLoginRouteAction
     * @param  list<string>|null  $emailLoginAliases
     */
    public function configure(
        ?bool $emailLogin = null,
        string|Closure|array|false|null $emailLoginRouteAction = null,
        ?string $emailLoginRouteSlug = null,
        ?string $emailLoginRouteName = null,
        string|Closure|null $emailLoginResponse = null,
        int|false|null $emailLoginMaxAttempts = null,
        BackedEnum|string|null $emailLoginLayout = null,
        ?array $emailLoginAliases = null,
        int|false|null $emailLoginVerifyMaxAttempts = null,
        ?int $linkExpireMinutes = null,
        EmailLoginMode|string|null $mode = null,
        ?int $codeExpireMinutes = null,
    ): static {
        $this->configureFeature($this->getEmailLoginFeature(), $emailLogin, $emailLoginRouteAction, $emailLoginRouteSlug, $emailLoginRouteName, $emailLoginResponse, $emailLoginMaxAttempts, $emailLoginLayout, $emailLoginAliases);

        // Like `emailLoginMaxAttempts`: below 1 is no limit, rather than one nobody could pass.
        $this->emailLoginVerifyMaxAttempts = is_int($emailLoginVerifyMaxAttempts) && $emailLoginVerifyMaxAttempts < 1 ? false : ($emailLoginVerifyMaxAttempts ?? $this->emailLoginVerifyMaxAttempts);
        $this->linkExpireMinutes = max(1, $linkExpireMinutes ?? $this->linkExpireMinutes);
        $this->codeExpireMinutes = max(1, $codeExpireMinutes ?? $this->codeExpireMinutes);
        $this->mode = match (true) {
            is_string($mode) => EmailLoginMode::tryFrom($mode) ?? throw EmailLoginConfigurationException::unknownMode($this->fortress->getId(), $mode),
            default => $mode ?? $this->mode,
        };

        return $this;
    }

    public function getEmailLoginFeature(): EmailLoginFeature
    {
        return $this->fortress->getFeature(EmailLoginFeature::class);
    }

    public function getEmailLoginVerifyMaxAttempts(): int|false
    {
        return $this->emailLoginVerifyMaxAttempts;
    }

    public function getLinkExpireMinutes(): int
    {
        return $this->linkExpireMinutes;
    }

    public function getMode(): EmailLoginMode
    {
        return $this->mode;
    }

    public function getCodeExpireMinutes(): int
    {
        return $this->codeExpireMinutes;
    }

    public function getEmailLoginUrl(): ?string
    {
        return $this->getEmailLoginFeature()->getUrl();
    }
}
