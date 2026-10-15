<?php

namespace Datalogix\GuardianMagicLink;

use BackedEnum;
use Closure;
use Datalogix\Guardian\Enums\Framework;
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianMagicLink\Features\MagicLinkFeature;
use Datalogix\GuardianMagicLink\Framework\Inertia\Controllers\MagicLinkController;
use Datalogix\GuardianMagicLink\Framework\Livewire\Pages\MagicLink;
use Datalogix\GuardianPluginKit\AbstractPlugin;

/**
 * Signing in with a link sent by e-mail, instead of the password, for a fortress: one instance each,
 * made with `MagicLinkPlugin::make(...)`. The link works once, for `expireMinutes`, and the
 * authentication steps still run.
 */
class MagicLinkPlugin extends AbstractPlugin
{
    protected Fortress $fortress;

    /**
     * @var array<string, mixed>
     */
    protected array $options;

    protected int $expireMinutes = 15;

    /**
     * Takes what `configure()` takes.
     */
    public function __construct(
        string|Closure|array|false|null $routeAction = null,
        ?string $routeSlug = null,
        ?string $routeName = null,
        string|Closure|null $response = null,
        int|false|null $maxAttempts = null,
        BackedEnum|string|null $layout = null,
        ?int $expireMinutes = null,
    ) {
        $this->options = array_filter(get_defined_vars(), fn ($value) => $value !== null);
    }

    public function getId(): string
    {
        return 'magic-link';
    }

    public static function for(Fortress $fortress): static
    {
        return $fortress->getPlugin(static::class);
    }

    public function register(Fortress $fortress): void
    {
        $this->fortress = $fortress;

        Guardian::registerPages(Framework::Livewire, ['magic-link' => MagicLink::class]);
        Guardian::registerPages(Framework::Inertia, ['magic-link' => MagicLinkController::class]);

        $fortress->feature(MagicLinkFeature::class);

        $this->configure(...$this->options);

        $fortress
            ->fallbackSignInUrl('magic-link', fn () => $this->magicLinkUrl())
            ->pageProps('login', fn () => ['magicLinkUrl' => $this->magicLinkUrl()])
            // Rendered by the layout, which has no data of the page.
            ->slot('login.after', livewire: fn () => view('guardian::magic-link-button', ['url' => $this->magicLinkUrl()])->render(), inertia: 'MagicLinkButton')
            ->sendsEmailsWhen('magic-link', fn () => $this->getMagicLinkFeature()->hasFeature());
    }

    /**
     * Only what is passed changes: calling it again keeps the rest.
     */
    public function configure(
        string|Closure|array|false|null $routeAction = null,
        ?string $routeSlug = null,
        ?string $routeName = null,
        string|Closure|null $response = null,
        int|false|null $maxAttempts = null,
        BackedEnum|string|null $layout = null,
        ?int $expireMinutes = null,
    ): static {
        $this->getMagicLinkFeature()->configure($routeAction, $routeSlug, $routeName, $response, $maxAttempts, $layout);

        $this->expireMinutes = max(1, $expireMinutes ?? $this->expireMinutes);

        return $this;
    }

    public function getFortress(): Fortress
    {
        return $this->fortress;
    }

    public function getMagicLinkFeature(): MagicLinkFeature
    {
        return $this->fortress->getFeature(MagicLinkFeature::class);
    }

    public function getMagicLinkExpireMinutes(): int
    {
        return $this->expireMinutes;
    }

    public function magicLinkUrl(): ?string
    {
        return $this->getMagicLinkFeature()->getUrl();
    }
}
