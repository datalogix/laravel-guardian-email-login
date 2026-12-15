## Laravel Guardian Email Login

`datalogix/laravel-guardian-email-login` lets the users of a Guardian fortress log in with a link or a code sent by e-mail, at `/login/email`, instead of the password.

- Add it per fortress with `->plugin(EmailLoginPlugin::make(...))`. No migration: links are kept in the cache, codes in the session.
- `mode`: `link` (default), `code` or `both` (`EmailLoginMode`); `linkExpireMinutes` (15), `codeExpireMinutes` (10), `emailLoginMaxAttempts` (5 a minute per login, one fewer from each IP address, `false` for none).
- A fortress logging in with another identifier than the e-mail needs an `email` column. The authentication steps (like two-factor) still run.
- Without Guardian's login page (`login(routeAction: false)`), guests are sent to the e-mail login page. Its URL is `EmailLoginPlugin::get()->getEmailLoginUrl()`.
- E-mails go through `guardian.queues.codes`; use a fast queue or `sync`.

@verbatim
```php
use Datalogix\GuardianEmailLogin\EmailLoginPlugin;

Fortress::make()->product()->default()->plugin(EmailLoginPlugin::make(mode: 'both', linkExpireMinutes: 30));
```
@endverbatim
