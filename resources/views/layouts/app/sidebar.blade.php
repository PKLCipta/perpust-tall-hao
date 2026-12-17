
@php
    $user = auth()->user();

    // Daftar menu per role: [icon, nama route, pola menu aktif, label]
    $menus = [
        'admin' => [
            ['users', 'admin.users.index', 'admin.users.*', __('messages.user_data')],
            ['folder', 'admin.categories.index', 'admin.categories.*', __('messages.book_categories')],
            ['book-open', 'admin.books.index', 'admin.books.*', __('messages.book_collection')],
            ['archive-box', 'admin.inventory.index', 'admin.inventory.*', __('messages.inventory.title')],
            ['clipboard-document-check', 'admin.loans.index', 'admin.loans.*', __('messages.loan_management')],
            ['clipboard-document-check', 'admin.activity-logs.index', 'admin.activity-logs.*', __('messages.activity_logs')],
            ['chart-bar', 'admin.analytics', 'admin.analytics', __('messages.analytics.title')],
        ],
        'petugas' => [
            ['clipboard-document-check', 'petugas.loans.index', 'petugas.loans.*', __('messages.manage_loans')],
            ['clipboard-document-check', 'petugas.reports.index', 'petugas.reports.*', __('messages.reports')],
            ['chart-bar', 'petugas.analytics', 'petugas.analytics', __('messages.analytics.title')],
        ],
        'peminjam' => [
            ['book-open', 'peminjam.books.index', 'peminjam.books.*', __('messages.book_catalog')],
            ['clipboard-document-check', 'peminjam.loans.index', 'peminjam.loans.*', __('messages.my_loans')],
        ],
    ];

    // Role yang dimiliki user (admin, petugas, peminjam)
    $roles = $user
        ? array_values(array_filter(
            array_keys($menus),
            fn ($role) => $user->{'is' . ucfirst($role)}()
        ))
        : [];

    // Navbar hanya memakai role pertama yang cocok (setara if / elseif)
    $navRole = $roles[0] ?? null;

    $navItems = $menus[$navRole] ?? [];

    if (in_array($navRole, ['admin', 'petugas'])) {
        array_unshift($navItems, ['home', 'dashboard', 'dashboard', __('messages.dashboard')]);
    }
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen bg-white dark:bg-zinc-800">

    {{-- Sidebar --}}
    <flux:sidebar
        sticky
        collapsible
        class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900"
    >
        <flux:sidebar.header class="in-data-flux-sidebar-collapsed-desktop:flex-col">
            <x-app-logo :sidebar="true" href="{{ route('home') }}" wire:navigate />

            <flux:sidebar.collapse
                class="in-data-flux-sidebar-collapsed-desktop:!static in-data-flux-sidebar-collapsed-desktop:!opacity-100"
            />
        </flux:sidebar.header>

        <flux:sidebar.nav>
            <flux:sidebar.group :heading="__('messages.main_menu')" class="grid">

                @auth
                    <flux:sidebar.item
                        icon="home"
                        :href="route('dashboard')"
                        :current="request()->routeIs('dashboard', '*.dashboard')"
                        wire:navigate
                    >
                        {{ __('messages.dashboard') }}
                    </flux:sidebar.item>
                @endauth

                @guest
                    <flux:sidebar.item
                        icon="book-open"
                        :href="route('home')"
                        :current="request()->routeIs('home')"
                        wire:navigate
                    >
                        {{ __('messages.book_catalog') }}
                    </flux:sidebar.item>
                @endguest

                @foreach ($roles as $role)
                    @foreach ($menus[$role] as [$icon, $routeName, $match, $label])
                        <flux:sidebar.item
                            :icon="$icon"
                            :href="route($routeName)"
                            :current="request()->routeIs($match)"
                            wire:navigate
                        >
                            {{ $label }}
                        </flux:sidebar.item>
                    @endforeach
                @endforeach

            </flux:sidebar.group>
        </flux:sidebar.nav>

        <flux:spacer />
    </flux:sidebar>

    {{-- Top Navbar --}}
    <flux:header
        sticky
        x-data="{ navOpen: $persist(true).as('topnav-open') }"
        class="z-30 border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900"
    >
        {{-- Toggle sidebar (mobile) --}}
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        {{-- Toggle navbar (desktop): sembunyikan / tampilkan menu --}}
        <flux:button
            variant="ghost"
            size="sm"
            icon="bars-2"
            class="max-lg:hidden"
            aria-label="Sembunyikan atau tampilkan menu"
            x-on:click="navOpen = ! navOpen"
        />

        {{-- Menu navbar: bisa disembunyikan, menu aktif otomatis ter-highlight --}}
        <flux:navbar
            x-show="navOpen"
            x-transition.opacity
            class="flex-nowrap gap-0 whitespace-nowrap max-lg:hidden"
        >
            @guest
                <flux:navbar.item
                    href="{{ route('home') }}"
                    :current="request()->routeIs('home')"
                    wire:navigate
                >
                    {{ __('messages.book_catalog') }}
                </flux:navbar.item>
            @endguest

            @foreach ($navItems as [, $routeName, $match, $label])
                <flux:navbar.item
                    href="{{ route($routeName) }}"
                    :current="request()->routeIs($match)"
                    wire:navigate
                >
                    {{ $label }}
                </flux:navbar.item>
            @endforeach
        </flux:navbar>

        <flux:spacer />

        {{-- Language Switcher --}}
        <flux:dropdown position="bottom" align="end">
            <flux:button variant="ghost" size="sm">
                {{ app()->getLocale() === 'id' ? 'Indonesia' : 'English' }}
            </flux:button>

            <flux:menu>
                @foreach (['id' => 'Bahasa Indonesia', 'en' => 'English'] as $code => $name)
                    <flux:menu.item
                        href="{{ route('language.switch', $code) }}"
                        :icon="app()->getLocale() === $code ? 'check' : null"
                    >
                        {{ $name }}
                    </flux:menu.item>
                @endforeach
            </flux:menu>
        </flux:dropdown>

        {{-- Menu User --}}
        @auth
            <flux:dropdown position="bottom" align="end">
                <flux:profile :initials="$user->initials()" icon-trailing="chevron-down" />

                <flux:menu>
                    <div class="p-2">
                        <div class="flex items-center gap-2">
                            <flux:avatar :name="$user->name" :initials="$user->initials()" />

                            <div class="min-w-0">
                                <flux:heading class="truncate">{{ $user->name }}</flux:heading>
                                <flux:text class="truncate">{{ $user->email }}</flux:text>
                            </div>
                        </div>
                    </div>

                    <flux:menu.separator />

                    <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                        {{ __('messages.settings') }}
                    </flux:menu.item>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf

                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('messages.logout') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        @endauth

        @guest
            <flux:button href="{{ route('login') }}" variant="ghost" size="sm">
                {{ __('messages.login') }}
            </flux:button>

            <flux:button href="{{ route('register') }}" variant="primary" size="sm">
                {{ __('messages.register') }}
            </flux:button>
        @endguest
    </flux:header>

    {{-- Main Content --}}
    {{ $slot }}

    @persist('toast')
        <flux:toast.group>
            <flux:toast />
        </flux:toast.group>
    @endpersist

    @fluxScripts

</body>
</html>
