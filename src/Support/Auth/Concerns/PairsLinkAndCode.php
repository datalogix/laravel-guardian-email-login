<?php

namespace Datalogix\GuardianEmailLogin\Support\Auth\Concerns;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;
use Illuminate\Contracts\Cache\Repository;

/**
 * The link and the code of the same e-mail, with the `both` mode: whichever is used first, the other stops working.
 * Claimed in the cache, atomically: the code is kept in the session of one browser, the link may be opened in another.
 */
trait PairsLinkAndCode
{
    /**
     * Always true for a link or a code sent alone.
     */
    protected function claimPair(mixed $pair, ?Fortress $fortress = null): bool
    {
        if (! is_string($pair)) {
            return true;
        }

        $plugin = EmailLoginPlugin::for($fortress ?? Guardian::getCurrentOrDefaultFortress());

        // Until both would have expired: a shorter claim would bring the other one back.
        return $this->cache()->add($this->pairKey($pair), true, now()->addMinutes(max($plugin->getLinkExpireMinutes(), $plugin->getCodeExpireMinutes())));
    }

    protected function isPairClaimed(mixed $pair): bool
    {
        return is_string($pair) && $this->cache()->has($this->pairKey($pair));
    }

    /**
     * Gives the other one back, with the one that logged nobody in.
     */
    protected function releasePair(mixed $pair): void
    {
        if (is_string($pair)) {
            $this->cache()->forget($this->pairKey($pair));
        }
    }

    protected function pairKey(string $pair): string
    {
        return 'guardian:email-login:pair:'.hash('sha256', $pair);
    }

    abstract protected function cache(): Repository;
}
