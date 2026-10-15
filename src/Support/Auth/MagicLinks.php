<?php

namespace Datalogix\GuardianMagicLink\Support\Auth;

use Datalogix\Guardian\Exceptions\UnsupportedAuthGuardException;
use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\UserAttributes;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The tokens of the sign-in links: only their hash is kept, each one is used once.
 */
class MagicLinks
{
    public function issue(Model $user, int $minutes): string
    {
        $token = Str::random(64);

        $expiresAt = now()->addMinutes($minutes);

        $this->cache()->put($this->key($token), $this->entry($user), $expiresAt);
        $this->cache()->put($this->key($token).':expires', $expiresAt->getTimestamp(), $expiresAt);

        return $token;
    }

    /**
     * The user the token was issued for, leaving it to be used: opening the link only shows who signs in.
     */
    public function peek(string $token): ?Model
    {
        return $token === '' ? null : $this->resolve($this->cache()->get($this->key($token)));
    }

    /**
     * The user the token was issued for, once: concurrent requests with the same link sign in one time.
     */
    public function consume(string $token): ?Model
    {
        if ($token === '') {
            return null;
        }

        $key = $this->key($token);
        $entry = $this->cache()->get($key);

        // Claimed atomically: pull() reads then forgets, so two requests could both read the user.
        if (! is_array($entry) || ! $this->cache()->add($key.':used', true, now()->addMinutes(5))) {
            return null;
        }

        // Its expiry stays until then: release() reads it to give the link back.
        $this->cache()->forget($key);

        return $this->resolve($entry);
    }

    /**
     * A consumed token that signed nobody in, the second step refusing to start: usable again until it expires.
     */
    public function release(string $token, Model $user): void
    {
        $key = $this->key($token);
        // Numeric, not int: Redis gives numbers back as strings.
        $expiresAt = $this->cache()->get($key.':expires');

        if (! is_numeric($expiresAt) || (int) $expiresAt <= now()->getTimestamp()) {
            return;
        }

        $this->cache()->put($key, $this->entry($user), now()->setTimestamp((int) $expiresAt));
        $this->cache()->forget($key.':used');
    }

    /**
     * @return array{id: string, fingerprint: string}
     */
    protected function entry(Model $user): array
    {
        return ['id' => (string) $user->getAuthIdentifier(), 'fingerprint' => $this->fingerprint($user)];
    }

    /**
     * The user, while its e-mail and password are those the link was sent with: a link asked before
     * a reset or an e-mail change belongs to whoever had them then.
     */
    protected function resolve(mixed $entry): ?Model
    {
        if (! is_array($entry) || ! is_string($entry['id'] ?? null) || ! is_string($entry['fingerprint'] ?? null)) {
            return null;
        }

        try {
            $user = Guardian::authProvider()->retrieveById($entry['id']);
        } catch (UnsupportedAuthGuardException) {
            return null;
        }

        return $user instanceof Model && hash_equals($this->fingerprint($user), $entry['fingerprint']) ? $user : null;
    }

    /**
     * Also of the fortress and guard that sent it: a token taken to another one finds nobody there,
     * whatever the URL it comes with.
     */
    protected function fingerprint(Model $user): string
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();

        return hash_hmac('sha256', implode('|', [
            $fortress->getId(),
            $fortress->getGuard(),
            (string) UserAttributes::get($user, 'email'),
            (string) $user->getAuthPassword(),
        ]), (string) config('app.key'));
    }

    protected function key(string $token): string
    {
        return 'guardian:magic-link:'.hash('sha256', $token);
    }

    protected function cache(): Repository
    {
        return Cache::store(config('guardian.cache_store'));
    }
}
