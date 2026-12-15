@if ($url)
    <tk:button
        class="w-full"
        :href="$url"
        variant="ghost"
        :label="$mode === 'code' ? __('E-mail me a login code') : __('E-mail me a login link')"
    />
@endif
