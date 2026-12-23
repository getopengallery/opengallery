{{-- Full menu panel (links + account), opened by a menu button. Expects Alpine "open". --}}
<nav id="site-menu" x-show="open" x-cloak x-transition.opacity.duration.150ms class="max-h-[calc(100dvh-7rem)] overflow-y-auto overscroll-contain border-t border-line" aria-label="{{ __('Main') }}">
    <div class="og-container flex flex-col py-2">
        @foreach (\App\Support\Navigation::links() as $link)
            <a href="{{ $link['href'] }}" @class(['py-2.5 text-body', 'text-ink underline decoration-2 underline-offset-8' => $link['active'], 'text-muted hover:text-ink' => ! $link['active']]) @if ($link['active']) aria-current="page" @endif>{{ $link['label'] }}</a>
        @endforeach

        <div class="mt-2 border-t border-line pt-2">
            @auth
                <p class="flex items-center gap-2 py-2.5 font-medium text-ink">
                    <x-avatar :user="Auth::user()" size="sm" />
                    <span class="min-w-0 truncate">{{ Auth::user()->name }}</span>
                </p>
                <a href="{{ route('profile.edit') }}" class="block py-2.5 text-muted hover:text-ink" @if (request()->routeIs('profile.*')) aria-current="page" @endif>{{ __('Profile') }}</a>
                @if ($adminUrl = \App\Support\Navigation::adminUrl())
                    <a href="{{ $adminUrl }}" class="block py-2.5 text-muted hover:text-ink">{{ __('Admin') }}</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="py-2.5 text-muted hover:text-ink">{{ __('Log out') }}</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="block py-2.5 text-muted hover:text-ink">{{ __('Log in') }}</a>
                @if (config('gallery.registration_enabled'))
                    <a href="{{ route('register') }}" class="og-btn-primary my-1 w-full py-2.5">{{ __('Create account') }}</a>
                @endif
            @endauth
        </div>
    </div>
</nav>
