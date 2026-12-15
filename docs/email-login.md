# E-mail login

> Logging in by e-mail for [Laravel Guardian](https://github.com/datalogix/laravel-guardian): users log in with a link or a code sent by e-mail, instead of the password.

## Installation

```bash
composer require datalogix/laravel-guardian-email-login
```

```php
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;

Fortress::make()->product()->default()->plugin(EmailLoginPlugin::make());
```

- There is no migration: links and the counters of codes are kept in the cache of `guardian.cache_store`, codes in the session (see [the configuration of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/fortresses.md#configuration)). Use a cache the servers share.
- The users table needs an `email` column, even when the fortress logs in with another identifier.

## Links

The login page links to the [e-mail login page](#pages), where users type their identifier. If the account exists, it is e-mailed a link.

- The answer is the same with or without an account.
- The link works once, for `linkExpireMinutes` (15). It opens a page with a button to log in, so mail scanners that open links don't use it up.
- It stops working once a newer one is asked for, or the password or the e-mail of the account changes.

## Codes

`mode` picks what the e-mail brings: `link`, `code`, or `both`.

```php
use Datalogix\GuardianEmailLogin\Enums\EmailLoginMode;

EmailLoginPlugin::make(mode: 'code')
EmailLoginPlugin::make(mode: EmailLoginMode::Both, codeExpireMinutes: 5)
```

- The code has 6 digits and works once, for `codeExpireMinutes` (10), only in the browser that asked for it.
- It is dropped after 5 wrong guesses, and stops working once the password or the e-mail changes. Asking again replaces it.
- An identifier without an account gets the same step, with a code nobody has.
- With `both`, using the link makes the code of the same e-mail stop working, and the other way round. A newer request replaces both.

## Logging in

- Logging in verifies the e-mail. The authentication steps, like a second factor, still run. When one can't start, the link or the code is kept to try again.
- Without the login page (`login(routeAction: false)`), guests are sent to this one, which `Guardian::getLoginUrl()` then returns.
- `Guardian::loginMethodsFor($user)` gives `email-login` for the users a mail reaches.

## Limits

By default, an identifier gets 5 requests and 5 guesses a minute (`emailLoginMaxAttempts`); the other limits are fixed. They count the identifier typed, so they are alike with or without an account:

|                  | Per identifier and IP address | Per identifier, from every address |
| ---------------- | ----------------------------- | ---------------------------------- |
| Requests, minute | `emailLoginMaxAttempts` − 1   | `emailLoginMaxAttempts`            |
| Requests, day    | 10                            | 30                                 |
| Guesses, minute  | `emailLoginMaxAttempts` − 1   | `emailLoginMaxAttempts`            |
| Wrong codes, day | 20                            | 100                                |

- Each address can also ask for 10 times `emailLoginMaxAttempts` a minute, whatever the identifier.
- Opening links is limited apart, to `emailLoginVerifyMaxAttempts` (6) a minute per address, even with `emailLoginMaxAttempts: false`.
- `emailLoginMaxAttempts: false` turns all the others off.

### What they don't prevent

- An address over its own limits takes nothing from those of the identifier, so a stranger at one address can't lock the owner out. With `emailLoginMaxAttempts: 1`, one address can use up the minute.
- **From several addresses it remains possible**: 2 are enough to use up a minute, 3 the requests of a day, and 5 the guesses of a day. The owner then can't log in by e-mail until the limit ends, 24 hours at most after its first attempt. Keep another way to log in, like the password, where that matters.
- A stranger sharing the IP address of the owner, like in an office, shares its limits too.

## Options

| Option                        | Default  |                                                                                                               |
| ----------------------------- | -------- | ------------------------------------------------------------------------------------------------------------- |
| `emailLogin`                  | `true`   | `false` turns the page off, and the plugin with it                                                            |
| `emailLoginMaxAttempts`       | `5`      | Requests and guesses a minute per identifier, or `false` (see [limits](#limits))                              |
| `emailLoginVerifyMaxAttempts` | `6`      | Links opened a minute per IP address; `false` (or below 1) for no limit                                       |
| `mode`                        | `'link'` | `'link'`, `'code'` or `'both'` (`EmailLoginMode`); another value throws an `EmailLoginConfigurationException` |
| `linkExpireMinutes`           | `15`     | How long the link works (at least 1)                                                                          |
| `codeExpireMinutes`           | `10`     | How long the code works (at least 1)                                                                          |

The page also takes the other options starting with `emailLogin`: see [the options of a page](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#the-options-of-a-page). `emailLoginResponse` is the answer to asking for the e-mail, not to logging in.

## Pages

| Key           | Path           | Route name         | Menu | URL                                           |
| ------------- | -------------- | ------------------ | ---- | --------------------------------------------- |
| `email-login` | `/login/email` | `auth.login.email` | none | `EmailLoginPlugin::get()->getEmailLoginUrl()` |

- The page asks for the identifier, then the code. The link opens it at `/login/email/verify` (`auth.login.email.verify`), not registered with `mode: 'code'`.
- It adds the `email-login` [slot](https://github.com/datalogix/laravel-guardian/blob/main/docs/writing-plugins.md#features-and-pages) to `login.after`: the button on the login page, the `guardian::email-login-button` view, or the `EmailLoginButton` component of the `slots` folder with Inertia. The login page gets the `emailLoginUrl` and `emailLoginMode` props.
- Its Livewire component is `EmailLogin`, and its Inertia page `Guardian/EmailLogin`. The Inertia page gets `identifierField`, `loginUrl`, `mode`, `codeStep` (a code is pending), `confirmation` (`email` and the `url` to post to, for an opened link) and `linkError`. It posts to `endpoints.submit` and `endpoints.code`, and drops the code with a DELETE to `endpoints.cancel-code`.

## Account events

It records Guardian's own [account events](https://github.com/datalogix/laravel-guardian/blob/main/docs/users.md#account-events), with its `method`:

| Value          | Case                        | Security event | Details                                                                             |
| -------------- | --------------------------- | -------------- | ----------------------------------------------------------------------------------- |
| `logged_in`    | `AccountEvent::LoggedIn`    | No             | `method`: `email_link` or `email_code`                                              |
| `login_failed` | `AccountEvent::LoginFailed` | No             | `method`: `email_code`. A wrong code, for an account that exists                    |
| `locked_out`   | `AccountEvent::LockedOut`   | No             | `method`: `email_code`. The guess that starts a lockout, for an account that exists |

They are kept by default. A wrong code also fires `Illuminate\Auth\Events\Failed`, with or without an account.

## Notifications

| Notification             | Sent when                                                 | Constructor                                                                               | Queue                   |
| ------------------------ | --------------------------------------------------------- | ----------------------------------------------------------------------------------------- | ----------------------- |
| `EmailLoginNotification` | A link or a code is asked for, for an account that exists | `$url` (`null` without links), `$minutes`, `$code` (`null` without codes), `$codeMinutes` | `guardian.queues.codes` |

Use a queue slower jobs don't hold up, or the `sync` connection (see [the configuration of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/fortresses.md#configuration)). See [changing a notification](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#changing-a-notification).

## Publishing

It publishes with [the tags of Guardian](https://github.com/datalogix/laravel-guardian/blob/main/docs/plugins.md#publishing), plus `guardian-email-login-lang`: it has no config.
