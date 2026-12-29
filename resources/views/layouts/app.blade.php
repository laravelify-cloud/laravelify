<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ request()->cookie('laravelify-theme') === 'light' ? '' : 'dark' }}">
    <head>
        <meta charset="utf-8">
        {{-- The panel is laid out for PCs (1024px and wider): phones and tablets show that layout, zoomed to fit, and can pinch-zoom.
             Pages made for phones too (the layout's "mobile") use the device width; the body carries it across wire:navigate. --}}
        <meta name="viewport" content="{{ ($mobile ?? false) ? 'width=device-width, initial-scale=1, viewport-fit=cover' : 'width=1024' }}">
        <script>
            document.addEventListener('livewire:navigated', function () {
                document.querySelector('meta[name=viewport]').content = document.body.dataset.viewport;
            });
        </script>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>{{ $title ?? config('app.name') }}</title>
        @include('layouts.partials.favicons')
        @include('layouts.partials.theme')
        @include('layouts.partials.browser-time')
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="shell" @if ($mobile ?? false) data-mobile @endif data-viewport="{{ ($mobile ?? false) ? 'width=device-width, initial-scale=1, viewport-fit=cover' : 'width=1024' }}" @unless (auth()->user()->isOwner()) data-access="{{ auth()->user()->accessVersion() }}" data-access-url="{{ route('account.access', [], false) }}" @endunless>
        <div class="flex min-h-screen" x-data="{ nav: false }" @keydown.escape.window="nav = false" x-on:livewire:navigated.window="nav = false">
            <div class="sidebar-scrim lg:hidden" x-cloak x-show="nav" x-transition.opacity @click="nav = false"></div>
            <aside class="sidebar" :class="nav && 'is-open'">
                <a href="{{ route('dashboard') }}" class="sidebar-brand" wire:navigate>
                    <x-brand-mark :size="26" />
                    <span>Laravel<span class="text-accent">ify</span></span>
                </a>

                <nav class="sidebar-nav" aria-label="Main">
                    <p class="nav-section">Workspace</p>
                    <a class="menu-item {{ request()->routeIs('dashboard') ? 'menu-item-active' : '' }}" href="{{ route('dashboard') }}" wire:navigate>
                        <x-menu-icon name="dashboard" />
                        <span>Dashboard</span>
                    </a>
                    <a class="menu-item {{ request()->routeIs('groups.*', 'websites.*') ? 'menu-item-active' : '' }}" href="{{ route('groups.index') }}" wire:navigate>
                        <x-menu-icon name="groups" />
                        <span>Groups</span>
                    </a>
                    <a class="menu-item {{ request()->routeIs('monitoring.index', 'monitoring.errors') ? 'menu-item-active' : '' }}" href="{{ route('monitoring.index') }}" wire:navigate>
                        <x-menu-icon name="chart" />
                        <span>Monitoring</span>
                    </a>
                    @if (auth()->user()->canSeeServer())
                    <a class="menu-item {{ request()->routeIs('monitoring.server') ? 'menu-item-active' : '' }}" href="{{ route('monitoring.server') }}" wire:navigate>
                        <x-menu-icon name="cpu" />
                        <span>Server monitoring</span>
                    </a>
                    @endif
                    <a class="menu-item {{ request()->routeIs('deployments.*') ? 'menu-item-active' : '' }}" href="{{ route('deployments.index') }}" wire:navigate>
                        <x-menu-icon name="deployments" />
                        <span>All deployments</span>
                    </a>

                    <x-nav-section key="tools" label="Tools" :active="request()->routeIs('files.*', 'terminal.*', 'database.*', 'my-websites')">
                        <a class="menu-item {{ request()->routeIs('files.*') ? 'menu-item-active' : '' }}" href="{{ route('files.index') }}" wire:navigate>
                            <x-menu-icon name="files" />
                            <span>File manager</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('terminal.*') ? 'menu-item-active' : '' }}" href="{{ route('terminal.index') }}" wire:navigate>
                            <x-menu-icon name="terminal" />
                            <span>Terminal</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('database.*') ? 'menu-item-active' : '' }}" href="{{ route('database.index') }}" wire:navigate>
                            <x-menu-icon name="database" />
                            <span>Database</span>
                        </a>
                    </x-nav-section>

                    {{-- The rest is about the whole server: only with full access. --}}
                    @if (auth()->user()->hasFullAccess())
                    @php($sidebarLinks = \App\Support\SidebarLinks::custom())
                    @php($hasPhpMyAdmin = \App\Support\SidebarLinks::phpMyAdminAvailable())
                    @php($hasGlitchtip = app(\App\Services\Glitchtip::class)->installed())
                    @php($pluginLinks = \App\Support\SidebarLinks::plugins(request()->getHost()))
                    <x-nav-section key="links" label="Links">
                        <x-slot:action>
                            <a class="nav-section-action" href="{{ route('settings.links') }}" wire:navigate title="Edit links" aria-label="Edit links"><x-menu-icon name="pencil" class="size-3.5" /></a>
                        </x-slot:action>
                        @if ($hasPhpMyAdmin)
                            <a class="menu-item" href="{{ route('tools.phpmyadmin') }}" target="_blank" rel="noopener" title="Opens signed in with a one-time link">
                                <x-menu-icon name="database" />
                                <span>phpMyAdmin</span>
                                <x-menu-icon name="external" class="ml-auto size-3.5 opacity-50" />
                            </a>
                        @endif
                        @if ($hasGlitchtip)
                            <a class="menu-item" href="{{ route('monitoring.index', ['tab' => 'issues']) }}" wire:navigate title="Errors, performance and logs from GlitchTip, in the panel">
                                <x-menu-icon name="bug" />
                                <span>GlitchTip</span>
                            </a>
                        @endif
                        @foreach ($pluginLinks as $link)
                            <a class="menu-item" href="{{ $link['url'] }}" @if ($link['external']) target="_blank" rel="noopener noreferrer" @else wire:navigate @endif title="{{ $link['title'] }}">
                                <x-menu-icon :name="$link['icon']" />
                                <span>{{ $link['label'] }}</span>
                                @if ($link['external'])
                                    <x-menu-icon name="external" class="ml-auto size-3.5 opacity-50" />
                                @endif
                            </a>
                        @endforeach
                        @foreach ($sidebarLinks as $link)
                            <a class="menu-item" href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" title="{{ $link['url'] }}">
                                <x-menu-icon name="link" />
                                <span>{{ $link['label'] }}</span>
                                <x-menu-icon name="external" class="ml-auto size-3.5 opacity-50" />
                            </a>
                        @endforeach
                        @if (! $hasPhpMyAdmin && ! $hasGlitchtip && $pluginLinks === [] && $sidebarLinks === [])
                            <a class="menu-item" href="{{ route('settings.links') }}" wire:navigate>
                                <x-menu-icon name="plus" />
                                <span>Add a link</span>
                            </a>
                        @endif
                    </x-nav-section>

                    @php($backupKind = request()->route('kind') ?? request()->route('schedule')?->kind)
                    <x-nav-section key="backups" label="Backups" :active="request()->routeIs('backups.*')">
                        <a class="menu-item {{ request()->routeIs('backups.databases', 'backups.schedules.*') && ($backupKind ?? 'database') !== 'files' ? 'menu-item-active' : '' }}" href="{{ route('backups.databases') }}" wire:navigate>
                            <x-menu-icon name="database" />
                            <span>Databases</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('backups.files', 'backups.schedules.*') && $backupKind === 'files' ? 'menu-item-active' : '' }}" href="{{ route('backups.files') }}" wire:navigate>
                            <x-menu-icon name="backup" />
                            <span>Files</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('backups.storages') ? 'menu-item-active' : '' }}" href="{{ route('backups.storages') }}" wire:navigate>
                            <x-menu-icon name="s3" />
                            <span>Backup storage</span>
                        </a>
                    </x-nav-section>

                    <x-nav-section key="infrastructure" label="Infrastructure" :active="request()->routeIs('server.*', 'plugins.*', 'sources.*', 'domains.*', 'ai.*', 'workspaces.*', 'tunnels.*')">
                        <a class="menu-item {{ request()->routeIs('server.*') ? 'menu-item-active' : '' }}" href="{{ route('server.index') }}" wire:navigate>
                            <x-menu-icon name="server" />
                            <span>Server</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('plugins.*') ? 'menu-item-active' : '' }}" href="{{ route('plugins.index') }}" wire:navigate>
                            <x-menu-icon name="grid" />
                            <span>Plugins</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('sources.*') ? 'menu-item-active' : '' }}" href="{{ route('sources.index') }}" wire:navigate>
                            <x-menu-icon name="sources" />
                            <span>Sources</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('domains.*') ? 'menu-item-active' : '' }}" href="{{ route('domains.index') }}" wire:navigate>
                            <x-menu-icon name="globe" />
                            <span>Domains</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('ai.*') ? 'menu-item-active' : '' }}" href="{{ route('ai.chat') }}" wire:navigate>
                            <x-menu-icon name="robot" />
                            <span>AI chat</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('workspaces.*') ? 'menu-item-active' : '' }}" href="{{ route('workspaces.index') }}" wire:navigate>
                            <x-menu-icon name="grid" />
                            <span>Workspaces</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('tunnels.*') ? 'menu-item-active' : '' }}" href="{{ route('tunnels.index') }}" wire:navigate>
                            <x-menu-icon name="tunnels" />
                            <span>Tunnels</span>
                        </a>
                    </x-nav-section>

                    <x-nav-section key="security" label="Security" :active="request()->routeIs('security.*')">
                        <a class="menu-item {{ request()->routeIs('security.access') ? 'menu-item-active' : '' }}" href="{{ route('security.access') }}" wire:navigate>
                            <x-menu-icon name="lock" />
                            <span>Access</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('security.users') ? 'menu-item-active' : '' }}" href="{{ route('security.users') }}" wire:navigate>
                            <x-menu-icon name="groups" />
                            <span>Users and invites</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('security.private-keys') ? 'menu-item-active' : '' }}" href="{{ route('security.private-keys') }}" wire:navigate>
                            <x-menu-icon name="keys" />
                            <span>Private keys</span>
                        </a>
                    </x-nav-section>

                    <x-nav-section key="settings" label="Settings" :active="request()->routeIs('settings.*')">
                        <a class="menu-item {{ request()->routeIs('settings.general') ? 'menu-item-active' : '' }}" href="{{ route('settings.general') }}" wire:navigate>
                            <x-menu-icon name="clock" />
                            <span>General</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('settings.telegram') ? 'menu-item-active' : '' }}" href="{{ route('settings.telegram') }}" wire:navigate>
                            <x-menu-icon name="telegram" />
                            <span>Telegram bot</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('settings.links') ? 'menu-item-active' : '' }}" href="{{ route('settings.links') }}" wire:navigate>
                            <x-menu-icon name="link" />
                            <span>Links</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('settings.cloudflare') ? 'menu-item-active' : '' }}" href="{{ route('settings.cloudflare') }}" wire:navigate>
                            <x-menu-icon name="globe" />
                            <span>Cloudflare</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('settings.panel-address') ? 'menu-item-active' : '' }}" href="{{ route('settings.panel-address') }}" wire:navigate>
                            <x-menu-icon name="globe" />
                            <span>Panel address</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('settings.mcp') ? 'menu-item-active' : '' }}" href="{{ route('settings.mcp') }}" wire:navigate>
                            <x-menu-icon name="robot" />
                            <span>MCP</span>
                        </a>
                        <a class="menu-item {{ request()->routeIs('settings.github') ? 'menu-item-active' : '' }}" href="{{ route('settings.github') }}" wire:navigate>
                            <x-menu-icon name="git" />
                            <span>GitHub token</span>
                        </a>
                    </x-nav-section>

                    @endif

                    <x-nav-section key="help" label="Help">
                        <a class="menu-item" href="{{ config('laravelify.docs_url') }}" target="_blank" rel="noopener">
                            <x-menu-icon name="book" />
                            <span>Documentation</span>
                            <x-menu-icon name="external" class="ml-auto size-3.5 opacity-60" />
                        </a>
                        <a class="menu-item" href="{{ config('laravelify.repository_url') }}" target="_blank" rel="noopener">
                            <x-menu-icon name="git" />
                            <span>GitHub</span>
                            <span class="ml-auto font-mono text-[11px] text-muted">{{ config('laravelify.version') }}</span>
                        </a>
                    </x-nav-section>
                </nav>

                <div class="relative border-t border-line pt-2" x-data="{ open: false, dark: document.documentElement.classList.contains('dark') }" @theme-changed.window="dark = $event.detail" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button class="profile-button" type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="menu">
                        <span class="profile-avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                        <span class="flex min-w-0 flex-1 flex-col text-left leading-tight">
                            <span class="truncate">{{ auth()->user()->name }}</span>
                            <span class="truncate text-[11.5px] font-normal text-muted">{{ auth()->user()->email }}</span>
                        </span>
                        <x-menu-icon name="chevrons" class="size-4 text-muted" />
                    </button>
                    <div
                        class="dropdown profile-menu"
                        role="menu"
                        x-cloak
                        x-show="open"
                        x-transition:enter="dropdown-in"
                        x-transition:enter-start="dropdown-from"
                        x-transition:enter-end="dropdown-to"
                        x-transition:leave="dropdown-out"
                        x-transition:leave-start="dropdown-to"
                        x-transition:leave-end="dropdown-from"
                        style="top: auto"
                    >
                        <div class="px-2 pb-2 pt-1.5">
                            <p class="truncate text-[13px] font-medium">{{ auth()->user()->name }}</p>
                            <p class="truncate text-[12px] text-muted">{{ auth()->user()->email }}</p>
                        </div>
                        <div class="flex items-center justify-between gap-2 px-2 pb-1.5">
                            <span class="text-[12px] text-muted">Appearance</span>
                            <div class="segmented" role="group" aria-label="Theme">
                                <button type="button" title="Light" aria-label="Light theme" :aria-pressed="!dark" @click="laravelifyTheme('light'); dark = false"><x-menu-icon name="sun" class="size-4" /></button>
                                <button type="button" title="Dark" aria-label="Dark theme" :aria-pressed="dark" @click="laravelifyTheme('dark'); dark = true"><x-menu-icon name="moon" class="size-4" /></button>
                            </div>
                        </div>
                        <div class="dropdown-sep"></div>
                        <a class="dropdown-option" role="menuitem" href="{{ route('account.profile') }}" wire:navigate>
                            <x-menu-icon name="settings" /> My account
                        </a>
                        <a class="dropdown-option" role="menuitem" href="{{ route('account.security') }}" wire:navigate>
                            <x-menu-icon name="shield" /> Security
                        </a>
                        @if (auth()->user()->hasFullAccess())
                        <a class="dropdown-option" role="menuitem" href="{{ route('settings.github') }}" wire:navigate>
                            <x-menu-icon name="keys" /> Personal access token
                        </a>
                        @endif
                        <form method="POST" action="{{ route('logout') }}" data-command-logout>
                            @csrf
                            <button class="dropdown-option" role="menuitem" type="submit"><x-menu-icon name="logout" /> Log out</button>
                        </form>
                    </div>
                </div>
            </aside>
            <div class="min-w-0 flex-1">
                <header class="topbar">
                    <button class="icon-btn lg:hidden" type="button" @click="nav = true" aria-label="Open navigation">
                        <x-menu-icon name="menu" />
                    </button>
                    <nav class="topbar-crumbs" aria-label="Breadcrumb">
                        <a href="{{ route('dashboard') }}" wire:navigate>Laravelify</a>
                        @if (($title ?? null) && ! request()->routeIs('dashboard'))
                            <span class="sep">/</span>
                            <h1 class="current">{{ $title }}</h1>
                        @else
                            <span class="sep">/</span>
                            <h1 class="current">Dashboard</h1>
                        @endif
                    </nav>
                    <div class="topbar-actions" x-data="{ dark: document.documentElement.classList.contains('dark') }" @theme-changed.window="dark = $event.detail">
                        <button class="search-trigger" type="button" @click="$dispatch('command-palette')" aria-label="Search pages and actions" aria-keyshortcuts="Control+K">
                            <x-menu-icon name="search" />
                            <span>Search or jump to…</span>
                            <kbd class="kbd">Ctrl K</kbd>
                        </button>
                        <button class="icon-btn" type="button" @click="dark = ! dark; laravelifyTheme(dark ? 'dark' : 'light')" :aria-label="dark ? 'Switch to light theme' : 'Switch to dark theme'" :title="dark ? 'Light theme' : 'Dark theme'">
                            <x-menu-icon name="sun" class="size-[18px]" x-show="dark" />
                            <x-menu-icon name="moon" class="size-[18px]" x-show="! dark" x-cloak />
                        </button>
                        <a class="icon-btn" href="{{ config('laravelify.docs_url') }}" target="_blank" rel="noopener" title="Documentation" aria-label="Documentation">
                            <x-menu-icon name="book" class="size-[18px]" />
                        </a>
                    </div>
                </header>
                <main class="page-main mx-auto flex w-full max-w-[96rem] flex-col gap-5 px-4 py-5 sm:px-6 lg:py-7">
                    @if (auth()->user()->hasFullAccess())
                        <livewire:panel-worker-alert />
                    @endif
                    {{ $slot }}
                </main>
            </div>
        </div>
        @include('layouts.partials.command-palette')
        @include('layouts.partials.motion')
        @include('layouts.partials.file-manager')
        @include('layouts.partials.logs')
        @include('layouts.partials.secrets')
        <script>window.laravelifyTime = @js(app(\App\Services\DisplayTime::class)->forBrowser());</script>
        @include('layouts.partials.monitoring')
        @include('layouts.partials.select')
        @include('layouts.partials.toast')
        @if (session('clear-draft'))
            <script>try { localStorage.removeItem(@js(session('clear-draft'))); } catch (e) {}</script>
        @endif
        @livewireScripts
    </body>
</html>
