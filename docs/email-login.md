# E-mail login

Logging in by e-mail for Laravel Guardian: users log in with a link or a code sent by e-mail, instead of the password.

## Installation

```bash
composer require datalogix/laravel-guardian-email-login
```

Add the plugin to each fortress that offers it:

```php
use Datalogix\Guardian\Fortress;
use Datalogix\Guardian\Guardian;
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;

Guardian::registerFortress(Fortress::make()->product()->default()->plugin(EmailLoginPlugin::make()));
```

There is no migration: links are kept in the cache, codes in the session. The users table needs an `email` column, even when the fortress logs in with another identifier.

## Links

The login page links to `/login/email` (`EmailLoginPlugin::get()->getEmailLoginUrl()`), where users type their identifier. If the account exists, it is e-mailed a link.

- The answer is the same with or without an account.
- The link works once, for 15 minutes. It opens a page with a button to log in, so mail scanners that open links don't use it up.
- It stops working once a newer one is asked for, or the password or the e-mail of the account changes.

## Codes

`mode` picks what the e-mail brings: `link`, `code`, or `both`.

```php
use Datalogix\GuardianEmailLogin\Enums\EmailLoginMode;

EmailLoginPlugin::make(mode: 'code')
EmailLoginPlugin::make(mode: EmailLoginMode::Both, codeExpireMinutes: 5)
```

- The code has 6 digits and works once, for 10 minutes, only in the browser that asked for it.
- It is dropped after 5 wrong guesses, and stops working once the password or the e-mail changes. Asking again replaces it.
- An identifier without an account gets the same step, with a code nobody has.
- With `both`, using the link makes the code of the same e-mail stop working, and the other way round. A newer request replaces both.

## Logging in

- Logging in verifies the e-mail. The authentication steps, like a second factor, still run. When one can't start, the link or the code is kept to try again.
- Without the login page (`login(routeAction: false)`), guests are sent to this one, which `Guardian::getLoginUrl()` then returns.
- `Guardian::loginMethodsFor($user)` gives `email-login` for the users a mail reaches.

## Limits

They count the identifier typed, so they are alike with or without an account:

|                  | Per identifier and IP address | Per identifier, from every address |
| ---------------- | ----------------------------- | ---------------------------------- |
| Requests, minute | 4                             | 5 (`emailLoginMaxAttempts`)        |
| Requests, day    | 10                            | 30                                 |
| Guesses, minute  | 4                             | 5 (`emailLoginMaxAttempts`)        |
| Wrong codes, day | 20                            | 100                                |

- An address gets one request or guess a minute less than `emailLoginMaxAttempts`. Once over its own limits, it takes nothing from those of the identifier, so a stranger at one address can't lock the owner out.
- **From several addresses it remains possible**: 2 are enough to use up a minute, 3 the requests of a day, and 5 the guesses of a day. The owner then can't log in by e-mail until the limit ends, 24 hours at most after its first attempt. Keep another way to log in, like the password, where that matters.
- A stranger sharing the IP address of the owner, like in an office, shares its limits too. With `emailLoginMaxAttempts: 1`, one address can use up the minute.
- Each address can also ask for 10 times `emailLoginMaxAttempts` a minute, whatever the identifier.
- The daily limits are fixed. `emailLoginMaxAttempts: false` turns all of these off.
- Opening links is limited apart, to 6 a minute per address (`emailLoginVerifyMaxAttempts`), even with `emailLoginMaxAttempts: false`.

## Options

| Option                        | Default | Description                                                                          |
| ----------------------------- | ------- | ------------------------------------------------------------------------------------ |
| `emailLogin`                  | `true`  | `false` turns the page off, and the plugin with it                                   |
| `emailLoginVerifyMaxAttempts` | `6`     | Links opened a minute per IP address; `false` (or below 1) for no limit              |
| `mode`                        | `link`  | `link`, `code` or `both`; another value throws an `EmailLoginConfigurationException` |
| `linkExpireMinutes`           | `15`    | How long the link works                                                              |
| `codeExpireMinutes`           | `10`    | How long the code works                                                              |

`emailLoginRouteSlug`, `emailLoginLayout`...: see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page). `emailLoginMaxAttempts` is 5 a minute (see [limits](#limits)), and `emailLoginResponse` is the answer to asking for the e-mail, not to logging in.

## Pages

| Key           | Livewire component | Inertia page          |
| ------------- | ------------------ | --------------------- |
| `email-login` | `EmailLogin`       | `Guardian/EmailLogin` |

- The link opens the same page at `/login/email/verify`, not registered with `mode: 'code'`.
- The Inertia page gets `identifierField`, `loginUrl`, `mode`, `codeStep` (a code is pending), `confirmation` (`email` and the `url` to post to, for an opened link) and `linkError`. It posts to `endpoints.submit` and `endpoints.code`, and drops the code with a DELETE to `endpoints.cancel-code`.
- The button on the login page is the `guardian::email-login-button` view, or the `EmailLoginButton` component of the `slots` folder with Inertia. It reads the `emailLoginUrl` and `emailLoginMode` props.

## Account events

| [Account event](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events) | `method`                   | When                                                        |
| ----------------------------------------------------------------------------------------------------- | -------------------------- | ----------------------------------------------------------- |
| `LoggedIn`                                                                                            | `email_link`, `email_code` | The user logged in                                          |
| `LoginFailed`                                                                                         | `email_code`               | A wrong code, for an account that exists                    |
| `LockedOut`                                                                                           | `email_code`               | The guess that starts a lockout, for an account that exists |

A wrong code also fires `Illuminate\Auth\Events\Failed`, with or without an account.

## Notifications

| Notification             | Data                                                                                      | Queue                   |
| ------------------------ | ----------------------------------------------------------------------------------------- | ----------------------- |
| `EmailLoginNotification` | `$url` (`null` without links), `$minutes`, `$code` (`null` without codes), `$codeMinutes` | `guardian.queues.codes` |

Use a queue slower jobs don't hold up, or the `sync` connection. See [changing a notification](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#changing-a-notification).

## Documentation

- [Using a plugin](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#using-a-plugin)
- [Publishing](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing): the tag of this plugin is `guardian-email-login-lang`; it has no config
