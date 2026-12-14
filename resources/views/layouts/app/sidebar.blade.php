
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen bg-white dark:bg-zinc-800">

    <flux:sidebar sticky collapsible="mobile"
        class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">

        <flux:sidebar.header>
            <x-app-logo :sidebar="true" href="{{ route('home') }}" wire:navigate />
            <flux:sidebar.collapse class="lg:hidden" />
        </flux:sidebar.header>

        <flux:sidebar.nav>
            <flux:sidebar.group :heading="__('messages.main_menu')" class="grid">

                {{-- Dashboard: hanya pengguna yang login --}}
                @auth
                    <flux:sidebar.item
                        icon="home"
                        :href="route('dashboard')"
                        :current="request()->routeIs('dashboard') || request()->routeIs('*.dashboard')"
                        wire:navigate
                    >
                        {{ __('messages.dashboard') }}
                    </flux:sidebar.item>
                @endauth

                {{-- Menu Pengunjung --}}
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

                {{-- Menu Admin --}}
                @auth
                    @if (auth()->user()->isAdmin())

                        <flux:sidebar.item
                            icon="users"
                            :href="route('admin.users.index')"
                            :current="request()->routeIs('admin.users.*')"
                            wire:navigate
                        >
                            {{ __('messages.user_data') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item
                            icon="folder"
                            :href="route('admin.categories.index')"
                            :current="request()->routeIs('admin.categories.*')"
                            wire:navigate
                        >
                            {{ __('messages.book_categories') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item
                            icon="book-open"
                            :href="route('admin.books.index')"
                            :current="request()->routeIs('admin.books.*')"
                            wire:navigate
                        >
                            {{ __('messages.book_collection') }}
                        </flux:sidebar.item>

                        {{-- Inventaris khusus Admin --}}
                        <flux:sidebar.item
                            icon="archive-box"
                            :href="route('admin.inventory.index')"
                            :current="request()->routeIs('admin.inventory.*')"
                            wire:navigate
                        >
                            Inventaris
                        </flux:sidebar.item>

                        <flux:sidebar.item
                            icon="clipboard-document-check"
                            :href="route('admin.loans.index')"
                            :current="request()->routeIs('admin.loans.*')"
                            wire:navigate
                        >
                            {{ __('messages.loan_management') }}
                        </flux:sidebar.item>

                        {{-- Log Aktivitas khusus Admin --}}
                        <flux:sidebar.item
                            icon="clipboard-document-check"
                            :href="route('admin.activity-logs.index')"
                            :current="request()->routeIs('admin.activity-logs.*')"
                            wire:navigate
                        >
                            {{ __('messages.activity_logs') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item
                            icon="chart-bar"
                            :href="route('admin.analytics')"
                            :current="request()->routeIs('admin.analytics')"
                            wire:navigate
                        >
                            Analitik & Laporan
                        </flux:sidebar.item>

                    @endif
                @endauth

                {{-- Menu Petugas --}}
                @auth
                    @if (auth()->user()->isPetugas())

                        <flux:sidebar.item
                            icon="clipboard-document-check"
                            :href="route('petugas.loans.index')"
                            :current="request()->routeIs('petugas.loans.*')"
                            wire:navigate
                        >
                            {{ __('messages.manage_loans') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item
                            icon="clipboard-document-check"
                            :href="route('petugas.reports.index')"
                            :current="request()->routeIs('petugas.reports.*')"
                            wire:navigate
                        >
                            {{ __('messages.reports') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item
                            icon="chart-bar"
                            :href="route('petugas.analytics')"
                            :current="request()->routeIs('petugas.analytics')"
                            wire:navigate
                        >
                            Analitik
                        </flux:sidebar.item>

                    @endif
                @endauth

                {{-- Menu Peminjam --}}
                @auth
                    @if (auth()->user()->isPeminjam())

                        <flux:sidebar.item
                            icon="book-open"
                            :href="route('peminjam.books.index')"
                            :current="request()->routeIs('peminjam.books.*')"
                            wire:navigate
                        >
                            {{ __('messages.book_catalog') }}
                        </flux:sidebar.item>

                        <flux:sidebar.item
                            icon="clipboard-document-check"
                            :href="route('peminjam.loans.index')"
                            :current="request()->routeIs('peminjam.loans.*')"
                            wire:navigate
                        >
                            {{ __('messages.my_loans') }}
                        </flux:sidebar.item>

                    @endif
                @endauth

            </flux:sidebar.group>
        </flux:sidebar.nav>

        <flux:spacer />

        {{-- Pilihan Bahasa Desktop --}}
        <flux:dropdown position="top" align="start">

            <flux:button variant="ghost" class="w-full justify-start">
                {{ app()->getLocale() === 'id' ? 'Bahasa Indonesia' : 'English' }}
            </flux:button>

            <flux:menu>
                <flux:menu.item href="{{ route('language.switch', 'id') }}">
                    Bahasa Indonesia
                </flux:menu.item>

                <flux:menu.item href="{{ route('language.switch', 'en') }}">
                    English
                </flux:menu.item>
            </flux:menu>

        </flux:dropdown>

        {{-- User Menu Desktop --}}
        @auth
            <x-desktop-user-menu
                class="hidden lg:block"
                :name="auth()->user()->name"
            />
        @endauth

        {{-- Login dan Register Desktop --}}
        @guest
            <div class="hidden lg:flex flex-col gap-2 p-2">

                <flux:button
                    href="{{ route('login') }}"
                    variant="filled"
                    class="w-full"
                >
                    {{ __('messages.login') }}
                </flux:button>

                <flux:button
                    href="{{ route('register') }}"
                    variant="primary"
                    class="w-full"
                >
                    {{ __('messages.register') }}
                </flux:button>

            </div>
        @endguest

    </flux:sidebar>

    {{-- Header Mobile --}}
    <flux:header class="lg:hidden">

        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <flux:spacer />

        {{-- Mobile User Menu --}}
        @auth
            <flux:dropdown position="top" align="end">

                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>

                    <flux:menu.radio.group>

                        <div class="p-0 text-sm font-normal">

                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">

                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">

                                    <flux:heading class="truncate">
                                        {{ auth()->user()->name }}
                                    </flux:heading>

                                    <flux:text class="truncate">
                                        {{ auth()->user()->email }}
                                    </flux:text>

                                </div>

                            </div>

                        </div>

                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    {{-- Pilihan Bahasa Mobile --}}
                    <flux:menu.item
                        href="{{ route('language.switch', 'id') }}"
                        :icon="app()->getLocale() === 'id' ? 'check' : null"
                    >
                        Bahasa Indonesia
                    </flux:menu.item>

                    <flux:menu.item
                        href="{{ route('language.switch', 'en') }}"
                        :icon="app()->getLocale() === 'en' ? 'check' : null"
                    >
                        English
                    </flux:menu.item>

                    <flux:menu.separator />

                    {{-- Pengaturan Profil --}}
                    <flux:menu.radio.group>

                        <flux:menu.item
                            :href="route('profile.edit')"
                            icon="cog"
                            wire:navigate
                        >
                            {{ __('messages.settings') }}
                        </flux:menu.item>

                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    {{-- Logout --}}
                    <form method="POST" action="{{ route('logout') }}" class="w-full">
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

        {{-- Login dan Register Mobile --}}
        @guest
            <div class="flex items-center gap-2">

                <flux:button
                    href="{{ route('login') }}"
                    variant="ghost"
                    size="sm"
                >
                    {{ __('messages.login') }}
                </flux:button>

                <flux:button
                    href="{{ route('register') }}"
                    variant="primary"
                    size="sm"
                >
                    {{ __('messages.register') }}
                </flux:button>

            </div>
        @endguest

    </flux:header>

    {{ $slot }}

    @persist('toast')
        <flux:toast.group>
            <flux:toast />
        </flux:toast.group>
    @endpersist

    @fluxScripts

</body>
</html>
