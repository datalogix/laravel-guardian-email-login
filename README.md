# Laravel Guardian Magic Link

> Sign-in links for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): users sign in with a link sent by e-mail, instead of the password.

## Installation

```bash
composer require datalogix/laravel-guardian-magic-link
```

Add the plugin to each fortress that offers it:

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianMagicLink\MagicLinkPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(MagicLinkPlugin::make()));
```

Its options are the named arguments of `make()`. `MagicLinkPlugin::get()` is the plugin of the current fortress, and `MagicLinkPlugin::for($fortress)` the one of a given fortress. `configure()` changes its options later, with the same arguments: only those passed change. The links are kept in the cache: there is no migration.

## How it works

The login page links to `/login/link` (`MagicLinkPlugin::get()->magicLinkUrl()`), where users type their login. If the account exists, its e-mail gets a link that works once, for 15 minutes (`expireMinutes: 30` to change it). The answer is the same either way, and the e-mail is sent after the response, so it doesn't tell which accounts exist. Each login gets 5 links a minute, wherever they are asked from (`maxAttempts: 10`), and each IP address 10 times that.

```php
MagicLinkPlugin::make(expireMinutes: 30, maxAttempts: 10)
```

The link opens a page asking to sign in as that account: only the button uses it up, so the mail scanners that open links to check them don't. Signing in verifies the e-mail. The link stops working once the password or the e-mail of the account changes. The e-mail goes to the `guardian.queues.codes` queue: use a queue slower jobs don't hold up, or the `sync` connection.

The authentication steps still run, as a link only stands for the password: a second factor still asks for its code. When a step refuses to start, like a code that could not be sent, the link is kept to try again.

Without the login page (`login(routeAction: false)`), the signed-in pages send guests to the sign-in link page instead.

A fortress signing in with another login than the e-mail needs an `email` column, as the link goes there. These sign-ins are recorded with their own method (`AccountEventRecorded`, `method` `magic_link`), told apart in the account activity when the activity plugin is installed ("Signed in with a link sent by e-mail").

## The e-mail

It is a `MagicLinkNotification`, made from the container with the `$url` and the `$minutes` it works: bind a subclass of your own to change it.

```php
use Datalogix\GuardianMagicLink\Notifications\MagicLinkNotification;
use Illuminate\Notifications\Messages\MailMessage;

class AcmeMagicLink extends MagicLinkNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return parent::toMail($notifiable)->subject('Your Acme sign-in link');
    }
}

$this->app->bind(MagicLinkNotification::class, AcmeMagicLink::class);
```

## Pages

| Key | Livewire component | Inertia page |
| --- | --- | --- |
| `magic-link` | `MagicLink` | `Guardian/MagicLink` |

Its route, response, limit and layout are `routeAction`, `routeSlug`, `routeName`, `response`, `maxAttempts` and `layout`. The Inertia page posts the sign-in it asks to confirm to `confirmation.url`.

The link on the login page is the `guardian::magic-link-button` view in Livewire, and the `MagicLinkButton` component of the `slots` folder in Inertia.

The plugin publishes with the tags of Guardian, so publishing those of Guardian brings its files too: `guardian-views` (Livewire views), `guardian-inertia-vue` and `guardian-inertia-react` (Inertia pages). Its translations have a tag of their own, and go to `lang/vendor/guardian-magic-link`. It ships a Brazilian Portuguese one.

```bash
php artisan vendor:publish --tag=guardian-magic-link-lang
```

## Testing

```bash
composer test
```

During development, the core is installed from `../laravel-guardian` through a path repository.
