@if ($token)
    <x-guardian::card
        page="email-login"
        :title="__('Log in with a link')"
        :description="__('Log in as :email?', ['email' => $email])"
    >
        <x-guardian::form wire:submit="confirm">
            <x-guardian::button type="submit" full>{{ __('Log in') }}</x-guardian::button>
        </x-guardian::form>
    </x-guardian::card>
@elseif ($codeStep)
    <x-guardian::card
        page="email-login"
        :title="__('Enter the code')"
        :description="$mode === 'both'
            ? __('Enter the 6-digit code we e-mailed you, or open the link in the e-mail.')
            : __('Enter the 6-digit code we e-mailed you.')"
    >
        <x-guardian::form wire:submit="verifyCode">
            <x-guardian::field
                :label="__('Login code')"
                name="code"
                autocomplete="one-time-code"
                inputmode="numeric"
                autofocus
            />

            <x-guardian::button type="submit" full>{{ __('Log in') }}</x-guardian::button>
            <x-guardian::button
                variant="secondary"
                full
                wire:click="cancelCode"
            >{{ __('Use another login') }}</x-guardian::button>
        </x-guardian::form>
    </x-guardian::card>
@else
    <x-guardian::card
        page="email-login"
        :title="$mode === 'code' ? __('Log in with a code') : __('Log in with a link')"
        :description="match ($mode) {
            'code' => __('We will e-mail you a code that logs you in, no password needed.'),
            'both' => __('We will e-mail you a link and a code that log you in, no password needed.'),
            default => __('We will e-mail you a link that logs you in, no password needed.'),
        }"
    >
        <x-guardian::form wire:submit="submit">
            <x-guardian::identifier :identifier-type="$identifierType" autofocus />

            <x-guardian::button
                type="submit"
                full
            >{{ $mode === 'code' ? __('Send login code') : __('Send login link') }}</x-guardian::button>
        </x-guardian::form>

        @if ($loginUrl = guardian()->getLoginUrl())
            <x-slot:footer>
                <x-guardian::link :href="$loginUrl">{{ __('Log in with password') }}</x-guardian::link>
            </x-slot:footer>
        @endif
    </x-guardian::card>
@endif
