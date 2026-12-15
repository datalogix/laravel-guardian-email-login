@if ($url)
    <div class="text-center text-sm">
        <a href="{{ $url }}" class="text-zinc-600 underline underline-offset-4 hover:no-underline dark:text-zinc-400">
            {{ $mode === 'code' ? __('E-mail me a login code') : __('E-mail me a login link') }}
        </a>
    </div>
@endif
