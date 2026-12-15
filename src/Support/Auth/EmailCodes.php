<?php

namespace Datalogix\GuardianEmailLogin\Support\Auth;

use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Security\KeyedHash;
use Datalogix\Guardian\Support\Session\SessionState;
use Datalogix\GuardianEmailLogin\Support\Auth\Concerns\IdentifiesUsers;
use Datalogix\GuardianEmailLogin\Support\Auth\Concerns\PairsLinkAndCode;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The login codes, kept in the session of the browser that asked, apart for each fortress: only a keyed hash,
 * accepted once, and discarded after a few wrong guesses.
 */
class EmailCodes
{
    use IdentifiesUsers;
    use PairsLinkAndCode;

    public const MAX_WRONG_ATTEMPTS = 5;

    /**
     * What `consume()` took, for `release()` to give back.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $consumed = null;

    /**
     * The last code `consume()` was tried on, still known once a wrong guess discarded it.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $attempted = null;

    public function __construct(
        protected SessionState $state,
    ) {}

    /**
     * An identifier without an account gets the same step, with a code nobody has: the page does not tell them apart.
     *
     * @param  (Model&Authenticatable)|null  $user
     * @param  string|null  $pair  Shared with the link of the same e-mail: using one makes the other stop working.
     */
    public function issue(string $identifier, ?Model $user, int $minutes, ?Fortress $fortress = null, ?string $pair = null): ?string
    {
        $code = $user instanceof Model ? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT) : null;

        $this->state->start($this->sessionKey($fortress), [
            'ttl' => $minutes * 60,
            // Keeps the counters of each code apart: two users can get the same digits.
            'id' => Str::random(40),
            'identifier' => $identifier,
            'user' => $user instanceof Model ? $this->entry($user) : null,
            // Keyed, so the session store alone does not reveal the code.
            'hash' => $code === null ? null : KeyedHash::make($code),
            'pair' => $pair,
        ]);

        return $code;
    }

    public function isPending(?Fortress $fortress = null): bool
    {
        return $this->pending($fortress) !== null;
    }

    /**
     * The identifier the code was asked for, as typed: what its wrong guesses are counted under, with or without an account.
     */
    public function identifier(?Fortress $fortress = null): ?string
    {
        return $this->pending($fortress)['identifier'] ?? null;
    }

    /**
     * Who the pending or last tried code was sent to, if anyone: to tell them about the wrong guesses.
     *
     * @return (Model&Authenticatable)|null
     */
    public function user(?Fortress $fortress = null): ?Model
    {
        $pending = $this->pending($fortress) ?? $this->attempted;

        return $pending === null ? null : $this->resolve($pending['user']);
    }

    /**
     * The user of a right code, once: concurrent requests with the same code log in one time.
     *
     * @return (Model&Authenticatable)|null
     */
    public function consume(string $code, ?Fortress $fortress = null): ?Model
    {
        $pending = $this->pending($fortress);

        if ($pending === null) {
            return null;
        }

        $this->attempted = $pending;

        // Counted in the cache, atomically: concurrent guesses would read the same count from the session.
        $attemptsKey = 'guardian:email-code:'.$pending['id'];
        $this->cache()->add($attemptsKey, 0, $pending['ttl']);
        $attempt = (int) $this->cache()->increment($attemptsKey);

        $valid = $attempt <= self::MAX_WRONG_ATTEMPTS
            && is_string($pending['hash'])
            && KeyedHash::check((string) preg_replace('/\s+/', '', $code), $pending['hash'])
            && $this->cache()->add($attemptsKey.':used', true, $pending['ttl'])
            // The link of the same e-mail stops working, unless it was used meanwhile.
            && $this->claimPair($pending['pair'] ?? null, $fortress);

        if ($valid || $attempt >= self::MAX_WRONG_ATTEMPTS) {
            $this->forget($fortress);
        }

        if (! $valid) {
            return null;
        }

        $this->consumed = $pending;

        return $this->resolve($pending['user']);
    }

    /**
     * A consumed code that logged nobody in, the second step refusing to start: usable again until it expires.
     */
    public function release(?Fortress $fortress = null): void
    {
        if ($this->consumed === null || $this->hasExpired($this->consumed)) {
            return;
        }

        $this->state->put($this->sessionKey($fortress), $this->consumed);
        $this->cache()->forget('guardian:email-code:'.$this->consumed['id'].':used');
        $this->releasePair($this->consumed['pair'] ?? null);
        $this->consumed = null;
    }

    public function forget(?Fortress $fortress = null): void
    {
        $this->state->forget($this->sessionKey($fortress));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function pending(?Fortress $fortress = null): ?array
    {
        $pending = $this->state->get($this->sessionKey($fortress));

        if ($pending === null) {
            return null;
        }

        // Also once the link of the same e-mail was used.
        if (! is_string($pending['id'] ?? null) || ! is_string($pending['identifier'] ?? null) || ! is_int($pending['ttl'] ?? null) || $this->hasExpired($pending)
            || $this->isPairClaimed($pending['pair'] ?? null)) {
            $this->forget($fortress);

            return null;
        }

        return $pending;
    }

    /**
     * @param  array<string, mixed>  $pending
     */
    protected function hasExpired(array $pending): bool
    {
        return ! is_int($pending['started_at'] ?? null) || ($pending['started_at'] + $pending['ttl']) < now()->timestamp;
    }

    protected function sessionKey(?Fortress $fortress): string
    {
        return ($fortress ?? Guardian::getCurrentOrDefaultFortress())->sessionKey('email-login.code');
    }

    protected function cache(): Repository
    {
        return Cache::store(config('guardian.cache_store'));
    }
}
