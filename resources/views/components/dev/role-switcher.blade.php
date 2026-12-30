{{--
    Local development only: switch between the demo accounts (and the
    anonymous buyer) from any page. Shown only when the dev quick login is
    on (APP_ENV=local and DEV_LOGIN=true); the POST route checks the same
    and only accepts the fixed list of demo accounts.
--}}
@if (\App\Livewire\Auth\Login::devLoginEnabled())
    @php($currentEmail = auth()->user()?->email)
    <div x-data="{ open: false }" x-on:keydown.escape="open = false" x-on:click.outside="open = false" class="fixed bottom-3 left-3 z-[9999] font-sans text-xs print:hidden">
        <form x-show="open" x-cloak method="POST" action="{{ route('dev.switch') }}" class="mb-2 w-52 rounded-md border border-zinc-300 bg-white p-2 shadow-lg">
            @csrf
            <p class="px-2 pb-1 font-semibold text-zinc-500">{{ __('auth.login.dev_switch_heading') }}</p>
            @foreach (\App\Livewire\Auth\Login::DEV_ACCOUNTS as $email => $labelKey)
                <button type="submit" name="email" value="{{ $email }}" @class(['flex min-h-9 w-full items-center justify-between rounded-sm px-2 text-left text-zinc-900 hover:bg-zinc-100', 'bg-zinc-100 font-semibold' => $currentEmail === $email])>
                    {{ __($labelKey) }}
                    @if ($currentEmail === $email)<span aria-hidden="true">•</span>@endif
                </button>
            @endforeach
            <button type="submit" name="email" value="" @class(['flex min-h-9 w-full items-center justify-between rounded-sm px-2 text-left text-zinc-900 hover:bg-zinc-100', 'bg-zinc-100 font-semibold' => $currentEmail === null])>
                {{ __('auth.login.dev_buyer') }}
                @if ($currentEmail === null)<span aria-hidden="true">•</span>@endif
            </button>
        </form>
        <button type="button" x-on:click="open = ! open" x-bind:aria-expanded="open" class="rounded-full border border-zinc-300 bg-zinc-900 px-3 py-1.5 font-semibold text-white shadow-md hover:bg-zinc-700">
            DEV · {{ $currentEmail ? __(\App\Livewire\Auth\Login::DEV_ACCOUNTS[$currentEmail] ?? 'auth.login.dev_other') : __('auth.login.dev_buyer') }}
        </button>
    </div>
@endif
