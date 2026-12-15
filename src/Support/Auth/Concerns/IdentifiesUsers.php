<?php

namespace Datalogix\GuardianEmailLogin\Support\Auth\Concerns;

use Datalogix\Guardian\Guardian;
use Datalogix\Guardian\Support\Database\UserAttributes;
use Datalogix\Guardian\Support\Security\KeyedHash;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Who a link or a code was sent to, kept so that it stops working once the e-mail or the password changes.
 */
trait IdentifiesUsers
{
    /**
     * @param  Model&Authenticatable  $user
     * @return array{id: string, fingerprint: string}
     */
    protected function entry(Model $user): array
    {
        return ['id' => (string) $user->getAuthIdentifier(), 'fingerprint' => KeyedHash::make($this->fingerprint($user))];
    }

    /**
     * The user, while its e-mail and password are those the link was sent with: a link asked before
     * a reset or an e-mail change belongs to whoever had them then.
     *
     * @return (Model&Authenticatable)|null
     */
    protected function resolve(mixed $entry): ?Model
    {
        if (! is_array($entry) || ! is_string($entry['id'] ?? null) || ! is_string($entry['fingerprint'] ?? null)) {
            return null;
        }

        $user = Guardian::findUserProvider()?->retrieveById($entry['id']);

        return $user instanceof Model && KeyedHash::check($this->fingerprint($user), $entry['fingerprint']) ? $user : null;
    }

    /**
     * What is kept keyed-hashed. Also of the fortress and guard that sent it: a token taken to another one
     * finds nobody there, whatever the URL it comes with.
     *
     * @param  Model&Authenticatable  $user
     */
    protected function fingerprint(Model $user): string
    {
        $fortress = Guardian::getCurrentOrDefaultFortress();

        return implode('|', [
            $fortress->getId(),
            $fortress->getGuard(),
            (string) UserAttributes::get($user, 'email'),
            (string) $user->getAuthPassword(),
        ]);
    }
}
