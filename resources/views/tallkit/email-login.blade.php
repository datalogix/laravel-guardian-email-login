<div class="space-y-6">
    <x-guardian::slot place="email-login.top" />

    @if ($token)
        <tk:form.section
            title:level="1"
            :toast="false"
            :title="__('Log in with a link')"
            :subtitle="__('Log in as :email?', ['email' => $email])"
            action="confirm"
        >
            <x-guardian::slot place="email-login.before" />

            <tk:submit :label="__('Log in')" class="w-full" variant="accent" />
        </tk:form.section>
    @elseif ($codeStep)
        <tk:form.section
            title:level="1"
            :toast="false"
            :title="__('Enter the code')"
            :subtitle="$mode === 'both'
                ? __('Enter the 6-digit code we e-mailed you, or open the link in the e-mail.')
                : __('Enter the 6-digit code we e-mailed you.')"
            action="verifyCode"
        >
            <x-guardian::slot place="email-login.before" />

            <tk:otp :label="__('Login code')" name="code" autofocus />

            <tk:submit :label="__('Log in')" class="w-full" variant="accent" />

            <tk:button :label="__('Use another login')" class="w-full" variant="ghost" action="cancelCode" />
        </tk:form.section>
    @else
        <tk:form.section
            title:level="1"
            :toast="false"
            :title="$mode === 'code' ? __('Log in with a code') : __('Log in with a link')"
            :subtitle="match ($mode) {
                'code' => __('We will e-mail you a code that logs you in, no password needed.'),
                'both' => __('We will e-mail you a link and a code that log you in, no password needed.'),
                default => __('We will e-mail you a link that logs you in, no password needed.'),
            }"
        >
            <x-guardian::slot place="email-login.before" />

            <x-guardian::identifier :identifier-type="$identifierType" autofocus />

            <tk:submit
                :label="$mode === 'code' ? __('Send login code') : __('Send login link')"
                class="w-full"
                variant="accent"
            />
        </tk:form.section>
    @endif

    <x-guardian::slot place="email-login.after" />

    {{-- Only on the page that asks for the identifier. --}}
    @if (! $token && ! $codeStep && ($loginUrl = guardian()->getLoginUrl()))
        <tk:separator />

        <div class="flex justify-center">
            <tk:link :label="__('Log in with password')" :href="$loginUrl" />
        </div>
    @endif
</div>
