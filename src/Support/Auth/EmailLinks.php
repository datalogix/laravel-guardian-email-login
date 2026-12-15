<?php

namespace Datalogix\GuardianEmailLogin\Support\Auth;

use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\Support\Auth\Concerns\IdentifiesUsers;
use Datalogix\GuardianEmailLogin\Support\Auth\Concerns\PairsLinkAndCode;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The tokens of the login links: only their hash is kept, each one is used once, and only
 * the last one asked for a user works.
 */
class EmailLinks
{
    use IdentifiesUsers;
    use PairsLinkAndCode;

    /**
     * The pair of each token `consume()` took, for `release()` to give back.
     *
     * @var array<string, string|null>
     */
    protected array $consumedPairs = [];

    /**
     * @param  Model&Authenticatable  $user
     * @param  string|null  $pair  Shared with the code of the same e-mail: using one makes the other stop working.
     */
    public function issue(Model $user, int $minutes, ?string $pair = null): string
    {
        $token = Str::random(64);

        $expiresAt = now()->addMinutes($minutes);

        $this->cache()->put($this->key($token), $this->entry($user) + ['pair' => $pair], $expiresAt);
        $this->cache()->put($this->key($token).':expires', $expiresAt->getTimestamp(), $expiresAt);
        $this->cache()->put($this->currentKey((string) $user->getAuthIdentifier()), $this->key($token), $expiresAt);

        return $token;
    }

    /**
     * The user the token was issued for, leaving it to be used: opening the link only shows who logs in.
     *
     * @return (Model&Authenticatable)|null
     */
    public function peek(string $token): ?Model
    {
        if ($token === '') {
            return null;
        }

        $entry = $this->cache()->get($this->key($token));

        return $this->isCurrent($token, $entry) && ! $this->isPairClaimed($entry['pair'] ?? null) ? $this->resolve($entry) : null;
    }

    /**
     * The user the token was issued for, once: concurrent requests with the same link log in one time.
     *
     * @return (Model&Authenticatable)|null
     */
    public function consume(string $token): ?Model
    {
        if ($token === '') {
            return null;
        }

        $key = $this->key($token);
        $entry = $this->cache()->get($key);

        // Claimed atomically: pull() reads then forgets, so two requests could both read the user.
        if (! $this->isCurrent($token, $entry) || ! $this->cache()->add($key.':used', true, now()->addMinutes(5))) {
            return null;
        }

        // Its expiry stays until then: release() reads it to give the link back.
        $this->cache()->forget($key);

        // The code of the same e-mail stops working, unless it was used first.
        if (! $this->claimPair($entry['pair'] ?? null)) {
            return null;
        }

        $this->consumedPairs[$key] = $entry['pair'] ?? null;

        return $this->resolve($entry);
    }

    /**
     * A consumed token that logged nobody in, the second step refusing to start: usable again until it expires.
     *
     * @param  Model&Authenticatable  $user
     */
    public function release(string $token, Model $user): void
    {
        $key = $this->key($token);
        // Numeric, not int: Redis gives numbers back as strings.
        $expiresAt = $this->cache()->get($key.':expires');

        // Not once another link was asked meanwhile: it would bring the older one back.
        if (! is_numeric($expiresAt) || (int) $expiresAt <= now()->getTimestamp()
            || $this->cache()->get($this->currentKey((string) $user->getAuthIdentifier())) !== $key) {
            return;
        }

        $pair = $this->consumedPairs[$key] ?? null;

        $this->cache()->put($key, $this->entry($user) + ['pair' => $pair], now()->setTimestamp((int) $expiresAt));
        $this->cache()->forget($key.':used');
        $this->releasePair($pair);
    }

    /**
     * Whether no newer link was asked for the user of the entry since this token.
     */
    protected function isCurrent(string $token, mixed $entry): bool
    {
        return is_array($entry) && is_string($entry['id'] ?? null)
            && $this->cache()->get($this->currentKey($entry['id'])) === $this->key($token);
    }

    /**
     * Per fortress and guard, as the fingerprint: a link asked in one leaves those of the others working.
     */
    protected function currentKey(string $id): string
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();

        return 'guardian:email-link:current:'.hash('sha256', implode('|', [$fortress->getId(), $fortress->getGuard(), $id]));
    }

    protected function key(string $token): string
    {
        return 'guardian:email-link:'.hash('sha256', $token);
    }

    protected function cache(): Repository
    {
        return Cache::store(config('guardian.cache_store'));
    }
}
