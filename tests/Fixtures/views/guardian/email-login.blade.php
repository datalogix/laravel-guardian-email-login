<div>
    <x-guardian::slot place="email-login.top" /><x-guardian::slot place="email-login.before" />guardian test page:
    email-login {{ $token ? 'confirm '.$email : ($codeStep ? 'code '.$mode : 'request '.$mode) }}<x-guardian::slot
        place="email-login.after"
    />
</div>
