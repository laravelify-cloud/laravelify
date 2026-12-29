@php
    $publicUrl = $website->publicUrl();
    $repositoryUrl = preg_match('#^https?://#', (string) $website->repository) === 1 ? preg_replace('/\.git$/', '', (string) $website->repository) : null;
    $navGroups = [
        'settings' => ['Settings', ['general' => ['General', 'settings'], 'environment' => ['Environment', 'variables'], 'runtime' => ['Runtime', 'runtime'], 'php' => ['PHP', 'tune'], 'nginx' => ['Nginx', 'nginx'], 'security' => ['Security', 'shield'], 'redirects' => ['Redirects', 'arrow-up-right']]],
        'observe' => ['Observe', ['monitoring' => ['Monitoring', 'chart'], 'deployments' => ['Deployments', 'deployments'], 'logs' => ['Logs', 'logs'], 'glitchtip' => ['GlitchTip', 'bug'], 'health' => ['Health', 'pulse'], 'processes' => ['Processes', 'processes'], 'terminal' => ['Terminal', 'terminal'], 'files' => ['Files', 'files']]],
        'operations' => ['Operations', ['danger' => ['Danger zone', 'danger']]],
    ];

    if (! $website->isPhp()) {
        unset($navGroups['settings'][1]['php']);
    }

    if (! $website->hasProcessFile()) {
        unset($navGroups['observe'][1]['processes']);
    }

    // An invited account sees only the sections it was given.
    foreach ($navGroups as $groupKey => [$groupLabel, $items]) {
        $navGroups[$groupKey][1] = array_filter($items, fn (string $key): bool => $sees[$key], ARRAY_FILTER_USE_KEY);
    }

    $navGroups = array_filter($navGroups, fn (array $group): bool => $group[1] !== []);
    $tabs = collect($navGroups)->flatMap(fn (array $group): array => array_keys($group[1]))->values();
    $readOnlyTabs = $tabs->reject(fn (string $key): bool => $changes[$key])->values();
@endphp

<div
    x-data="websitePage(@js($tabs))"
    class="flex flex-col gap-6"
    @input="markDirty($event)"
    @change="markDirty($event)"
    @saved.window="clearDirty()"
>
    @include('livewire.partials.followed-tasks')
    @if ($deploying)
        <span hidden wire:poll.2s></span>
    @endif

    {{-- Resource header --}}
    <div class="page-header">
        <div class="min-w-0">
            <p class="flex flex-wrap items-center gap-1.5 text-[13px] text-muted">
                <a class="transition-colors hover:text-ink" href="{{ route('groups.index') }}" wire:navigate>Groups</a>
                <x-menu-icon name="chevron-right" class="size-3.5 opacity-60" />
                <a class="transition-colors hover:text-ink" href="{{ route('groups.show', $website->group) }}" wire:navigate>{{ $website->group->name }}</a>
            </p>
            <div class="mt-1 flex min-w-0 flex-wrap items-center gap-2.5">
                <h2 class="page-title truncate">{{ $website->name }}</h2>
                <span class="pill">{{ $website->typeLabel() }}</span>
                @unless ($website->enabled)
                    <span class="status-badge" style="--status-color: var(--color-muted)">Turned off</span>
                @endunless
                @if ($latestDeployment)
                    <x-status-badge :status="$latestDeployment->status" />
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            {{-- Links --}}
            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                <button class="app-tab" type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" title="Open website links">
                    <x-menu-icon name="external" class="size-3.5 opacity-70" />
                    Links
                    <x-menu-icon name="chevron-down" class="chevron" />
                </button>
                <div
                    class="dropdown dropdown-right"
                    role="menu"
                    x-cloak
                    x-show="open"
                    x-transition:enter="dropdown-in"
                    x-transition:enter-start="dropdown-from"
                    x-transition:enter-end="dropdown-to"
                    x-transition:leave="dropdown-out"
                    x-transition:leave-start="dropdown-to"
                    x-transition:leave-end="dropdown-from"
                    style="width: 22rem"
                >
                    @if ($publicUrl)
                        <a class="dropdown-option" role="menuitem" href="{{ $publicUrl }}" target="_blank" rel="noreferrer" @click="open = false">
                            <span class="tag-success">Live</span>
                            <span class="min-w-0 flex-1 truncate">{{ preg_replace('#^https?://#', '', $publicUrl) }}</span>
                            <x-menu-icon name="external" class="ml-auto size-3.5" />
                        </a>
                    @else
                        <span class="dropdown-option cursor-default text-muted">No public address yet. Set a domain or port.</span>
                    @endif
                    @if ($repositoryUrl)
                        <a class="dropdown-option" role="menuitem" href="{{ $repositoryUrl }}" target="_blank" rel="noreferrer" @click="open = false">
                            <x-menu-icon name="git" />
                            <span class="min-w-0 flex-1 truncate">{{ preg_replace('#^https?://(www\.)?#', '', $repositoryUrl) }}</span>
                            <span class="tag-neutral normal-case">{{ $website->branch }}</span>
                        </a>
                    @endif
                    <div class="dropdown-sep"></div>
                    @if ($full)
                        <button class="dropdown-option" role="menuitem" type="button" @click="copyToClipboard(@js($webhookUrl), 'Webhook URL copied.'); open = false">
                            <x-menu-icon name="webhook" />
                            <span class="flex-1">Copy webhook URL</span>
                        </button>
                    @endif
                    <button class="dropdown-option" role="menuitem" type="button" @click="copyToClipboard(@js((string) $website->deploy_path), 'Path copied.'); open = false" title="{{ $website->deploy_path }}">
                        <x-menu-icon name="files" />
                        <span class="min-w-0 flex-1 truncate font-mono text-[12px] text-muted">{{ $website->deploy_path }}</span>
                        <x-menu-icon name="copy" class="ml-auto size-3.5" />
                    </button>
                </div>
            </div>

            @if (! $full && $sees['database'] && filled($website->db_name) && in_array($website->db_engine, [null, '', \App\Support\DatabaseEngines::MYSQL], true) && \App\Services\MemberGuard::canSeeDatabase(auth()->user(), $website->db_name))
                <a class="app-tab" href="{{ route('database.show', $website->db_name) }}" wire:navigate title="The tables and rows of this website">
                    <x-menu-icon name="database" class="size-3.5 opacity-70" />
                    Database
                </a>
            @endif

            @if ($changes['editor'] && app(\App\Services\ProjectWorkspace::class)->supports($website))
                <a class="app-tab" href="{{ route('websites.vscode', $website) }}" target="_blank" rel="noopener" title="VS Code with the AI chat, terminal and Git. Commit and push to deploy; it stops by itself after 30 minutes idle.">
                    <x-menu-icon name="files" class="size-3.5 opacity-70" />
                    Code editor
                    <x-menu-icon name="external" class="size-3 opacity-60" />
                </a>
            @endif

            {{-- Preview: the site at a random path of the panel's own address --}}
            @php
                $previews = app(\App\Services\PanelPreview::class);
                $previewUrl = $previews->url($website);
                $previewMode = $previews->mode($website);
                $canSubdomain = $previews->canUseSubdomain($website);
            @endphp
            @if ($full && ($previewUrl || $website->domain || $website->http_port))
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                    <button class="app-tab" type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" title="Preview through the panel's address">
                        <span class="preview-dot {{ $previewUrl ? 'is-on' : '' }}"></span>
                        Preview
                        <x-menu-icon name="chevron-down" class="chevron" />
                    </button>
                    <div
                        class="dropdown dropdown-right"
                        role="menu"
                        x-cloak
                        x-show="open"
                        x-transition:enter="dropdown-in"
                        x-transition:enter-start="dropdown-from"
                        x-transition:enter-end="dropdown-to"
                        x-transition:leave="dropdown-out"
                        x-transition:leave-start="dropdown-to"
                        x-transition:leave-end="dropdown-from"
                        style="width: 22rem"
                    >
                        @if ($previewUrl)
                            <a class="dropdown-option" role="menuitem" href="{{ $previewUrl }}" target="_blank" rel="noreferrer" @click="open = false">
                                <span class="tag-success">On</span>
                                <span class="min-w-0 flex-1 truncate font-mono text-[12px]">{{ preg_replace('#^https?://#', '', $previewUrl) }}</span>
                                <x-menu-icon name="external" class="ml-auto size-3.5" />
                            </a>
                            <button class="dropdown-option" role="menuitem" type="button" @click="copyToClipboard(@js($previewUrl), 'Preview link copied.'); open = false">
                                <x-menu-icon name="copy" />
                                <span class="flex-1">Copy preview link</span>
                            </button>
                            <p class="preview-kind">{{ $previewMode === 'subdomain' ? 'Own subdomain through the Cloudflare tunnel: the app runs exactly as on its domain.' : 'A path of the panel\'s address: apps that build their own links may leave it.' }}</p>
                            <div class="dropdown-sep"></div>
                            <button class="dropdown-option" role="menuitem" type="button" wire:click="enablePreview(true)" @click="open = false" title="The old link stops working">
                                <x-menu-icon name="refresh" />
                                <span class="flex-1">New random address</span>
                            </button>
                            @if ($previewMode === 'path' && $canSubdomain)
                                <button class="dropdown-option" role="menuitem" type="button" wire:click="enablePreview(true, 'subdomain')" @click="open = false">
                                    <x-menu-icon name="external" />
                                    <span class="flex-1">Switch to a random subdomain</span>
                                </button>
                            @elseif ($previewMode === 'subdomain')
                                <button class="dropdown-option" role="menuitem" type="button" wire:click="enablePreview(true, 'path')" @click="open = false">
                                    <x-menu-icon name="external" />
                                    <span class="flex-1">Switch to a panel path (/p/…)</span>
                                </button>
                            @endif
                            <button class="dropdown-option text-danger" role="menuitem" type="button" wire:click="disablePreview" @click="open = false">
                                <x-menu-icon name="pause" />
                                <span class="flex-1">Turn off preview</span>
                            </button>
                        @else
                            <div class="preview-intro">
                                <b>Preview is off</b>
                                <p>Opens this website at a random, hard-to-guess address, handy before its domain or DNS is ready. Anyone with the link can open it.</p>
                            </div>
                            @if ($canSubdomain)
                                <button class="dropdown-option is-rich" role="menuitem" type="button" wire:click="enablePreview(false, 'subdomain')" @click="open = false">
                                    <x-menu-icon name="play" class="size-4" />
                                    <span class="option-text">
                                        <span class="option-title">Random subdomain <span class="tag-success">Best</span></span>
                                        <span class="option-desc">Like calm-river-4f2a.yourdomain.com, through the Cloudflare tunnel.</span>
                                    </span>
                                </button>
                            @endif
                            <button class="dropdown-option is-rich" role="menuitem" type="button" wire:click="enablePreview(false, 'path')" @click="open = false">
                                <x-menu-icon name="play" class="size-4" />
                                <span class="option-text">
                                    <span class="option-title">Panel path</span>
                                    <span class="option-desc font-mono">{{ preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')) }}/p/…</span>
                                </span>
                            </button>
                            @unless ($canSubdomain)
                                <p class="preview-kind">Save a Cloudflare API token (Settings → Cloudflare) to preview on a random subdomain instead: apps then work exactly as on their own domain.</p>
                            @endunless
                        @endif
                    </div>
                </div>
            @endif

            {{-- Deploy --}}
            @if ($changes['deployments'])
            <div class="split-action" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                <button class="btn btn-primary" type="button" wire:click="deploy" @disabled($deploying) title="{{ $deploying ? 'A deploy is already running' : 'Deploy the latest commit' }}">
                    @if ($deploying)
                        <span class="loader-spinner" style="width: 13px; height: 13px; border-width: 2px; border-color: rgb(255 255 255 / 0.3); border-top-color: #fff"></span>
                        Deploying
                    @else
                        <x-menu-icon name="rocket" /> Deploy
                    @endif
                </button>
                <button class="btn btn-primary split-caret" type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" aria-label="More deploy actions">
                    <x-menu-icon name="chevron-down" class="size-3.5" />
                </button>
                <div
                    class="dropdown dropdown-right"
                    role="menu"
                    x-cloak
                    x-show="open"
                    x-transition:enter="dropdown-in"
                    x-transition:enter-start="dropdown-from"
                    x-transition:enter-end="dropdown-to"
                    x-transition:leave="dropdown-out"
                    x-transition:leave-start="dropdown-to"
                    x-transition:leave-end="dropdown-from"
                >
                    <button class="dropdown-option" role="menuitem" type="button" @click="setTab('deployments'); open = false">
                        <x-menu-icon name="deployments" /> View deployment logs
                    </button>
                    <button class="dropdown-option" role="menuitem" type="button" wire:click="deploy" @click="open = false" @disabled($deploying) @class(['opacity-40' => $deploying])>
                        <x-menu-icon name="rocket" /> Deploy now
                    </button>
                    <div class="dropdown-sep"></div>
                    <button class="dropdown-option is-danger" role="menuitem" type="button" wire:click="stopDeploy" @click="open = false" @disabled(! $deploying) @class(['opacity-40' => ! $deploying])>
                        <x-menu-icon name="stop" /> Stop deploy
                    </button>
                </div>
            </div>
            @endif
        </div>
    </div>

    @error('website') <p class="error">{{ $message }}</p> @enderror
    @error('deploy') <p class="error">{{ $message }}</p> @enderror

    <livewire:websites.environments :website="$website" :key="'environments-'.$website->id" />

    <div class="grid items-start gap-8 xl:grid-cols-[210px_minmax(0,1fr)]">
        {{-- Phones and tablets: the sections as one strip to swipe through --}}
        <nav class="site-tabs" aria-label="Website sections" x-init="$nextTick(() => $el.querySelector('.is-active')?.scrollIntoView({ inline: 'center', block: 'nearest' }))">
            @foreach ($navGroups as [$groupLabel, $items])
                @foreach ($items as $key => [$label, $icon])
                    <button type="button" :class="tab === '{{ $key }}' && 'is-active'" @click="setTab('{{ $key }}'); $el.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' })">
                        <x-menu-icon name="{{ $icon }}" class="size-4" /> {{ $label }}
                    </button>
                @endforeach
            @endforeach
        </nav>

        {{-- Grouped settings sidebar --}}
        <aside class="submenu max-xl:hidden xl:sticky xl:top-[4.5rem]">
            <nav class="flex flex-col gap-px" aria-label="Website settings">
                @foreach ($navGroups as $groupKey => [$groupLabel, $items])
                    @if (! $loop->first)
                        <div class="menu-divider"></div>
                    @endif
                    <button class="nav-section-toggle" type="button" @click="groups.{{ $groupKey }} = !groups.{{ $groupKey }}" :aria-expanded="groups.{{ $groupKey }}">
                        <span>{{ $groupLabel }}</span>
                        <x-menu-icon name="chevron-down" class="size-3 transition-transform" x-bind:class="!groups.{{ $groupKey }} && '-rotate-90'" />
                    </button>
                    <div class="flex flex-col gap-px" x-show="groups.{{ $groupKey }}" x-collapse>
                        @foreach ($items as $key => [$label, $icon])
                            <button class="menu-item" type="button" :class="tab === '{{ $key }}' && 'menu-item-active'" @click="setTab('{{ $key }}')">
                                <x-menu-icon name="{{ $icon }}" />
                                <span>{{ $label }}</span>
                            </button>
                        @endforeach
                    </div>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-col gap-6">
            @if ($tabs->isEmpty())
                <x-callout type="info" title="No sections to show">Your access includes this website, but none of its sections. Ask the owner of the panel.</x-callout>
            @elseif ($readOnlyTabs->isNotEmpty())
                <p class="flex items-center gap-2 text-[13px] text-muted" x-show="@js($readOnlyTabs).includes(tab)" x-cloak>
                    <x-menu-icon name="eye" class="size-4" /> You can look at this section, not change it.
                </p>
            @endif

            {{-- General --}}
            @if ($sees['general'])
            <fieldset class="contents" @disabled(! $changes['general'])>
            <x-layer-card title="General" helper="Name, address, and where the code comes from." x-show="tab === 'general'" x-cloak>
                <x-slot:actions>
                    <button class="btn btn-primary" type="submit" form="website-general">Save</button>
                </x-slot:actions>
                <form id="website-general" class="grid gap-4 md:grid-cols-2" wire:submit="saveGeneral">
                    <label class="field">
                        <span>Name</span>
                        <input class="input" wire:model="name" required>
                        @error('name') <small class="error">{{ $message }}</small> @enderror
                    </label>
                    <label class="field">
                        <span>Domain</span>
                        <input class="input" wire:model="domain" placeholder="app.example.com (optional)">
                        @error('domain') <small class="error">{{ $message }}</small> @enderror
                    </label>
                    <div class="field">
                        <span>Other domains</span>
                        <textarea class="input min-h-20 font-mono text-[13px]" wire:model="aliases_text" spellcheck="false" placeholder="www.example.com&#10;second-domain.com"></textarea>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                            <small class="text-muted">One per line. Every domain opens this same website, and nginx{{ $website->tunnel ? ', the tunnel' : '' }} answers on all of them.</small>
                            <button class="text-[12.5px] text-accent hover:underline" type="button"
                                x-data
                                x-show="isApexDomain($wire.domain) && !($wire.aliases_text || '').split(/\s+/).includes('www.' + ($wire.domain || '').trim().toLowerCase().replace(/^www\./, ''))"
                                @click="$wire.aliases_text = (($wire.aliases_text || '').trim() + '\nwww.' + ($wire.domain || '').trim().toLowerCase().replace(/^www\./, '')).trim()">
                                + Add www.{{ preg_replace('/^www\./', '', (string) $website->domain) ?: 'your-domain' }}
                            </button>
                        </div>
                        @error('aliases') <small class="error">{{ $message }}</small> @enderror
                    </div>
                    <div class="field">
                        <label class="label" for="website-http-port">HTTP port</label>
                        <div class="flex gap-2">
                            <input class="input min-w-0 flex-1" id="website-http-port" wire:model="http_port" inputmode="numeric" placeholder="8081">
                            @include('livewire.websites.partials.ports-modal', ['model' => 'http_port'])
                        </div>
                        <small class="text-muted">Used when the domain is empty.</small>
                        @error('http_port') <small class="error">{{ $message }}</small> @enderror
                    </div>
                    <label class="field">
                        <span>Branch</span>
                        <input class="input" wire:model="branch" required>
                        @error('branch') <small class="error">{{ $message }}</small> @enderror
                    </label>
                    <label class="field md:col-span-2">
                        <span>Git repository</span>
                        <input class="input font-mono" wire:model="repository" @disabled(! $full) placeholder="https://github.com/org/repo.git">
                        @error('repository') <small class="error">{{ $message }}</small> @enderror
                    </label>
                    <label class="field">
                        <span>GitHub App</span>
                        <select class="select" wire:model="github_app_id" @disabled(! $full)>
                            <option value="">Personal access token or public repository</option>
                            @foreach ($sources as $source)
                                <option value="{{ $source->id }}">{{ $source->name }}</option>
                            @endforeach
                        </select>
                        @error('github_app_id') <small class="error">{{ $message }}</small> @enderror
                    </label>
                    <label class="field">
                        <span>Cloudflare tunnel</span>
                        <select class="select" wire:model="cloudflare_tunnel_id" @disabled(! $full)>
                            <option value="">None</option>
                            @foreach ($tunnels as $tunnel)
                                <option value="{{ $tunnel->id }}">{{ $tunnel->name }}</option>
                            @endforeach
                        </select>
                        @error('cloudflare_tunnel_id') <small class="error">{{ $message }}</small> @enderror
                        @if ($website->domain && ! $website->cloudflare_tunnel_id && $tunnels->isNotEmpty())
                            <small class="tunnel-warning">
                                <x-menu-icon name="danger" class="size-3.5 shrink-0" />
                                <span>No tunnel: {{ $website->domain }} gets no tunnel route and no DNS record, so it does not open. Choose {{ $tunnels->first()->name }} and save; the route and record are added for you.</span>
                            </small>
                        @endif
                    </label>
                </form>
            </x-layer-card>
            </fieldset>
            @endif

            @if ($full && ($website->isPhp() || $website->isNode()))
                @php
                    $dbEngine = $website->db_engine ?: \App\Support\DatabaseEngines::MYSQL;
                @endphp
                <x-layer-card title="Database" :helper="$website->db_name ? 'A '.\App\Support\DatabaseEngines::label($dbEngine).' database for this site.' : 'A database for this site. PostgreSQL and MongoDB are installed on this server the first time a site needs them.'" x-show="tab === 'general'" x-cloak>
                    <x-slot:actions>
                        @if ($website->db_name)
                            <button class="btn" type="button" wire:click="provisionDatabase">Re-provision</button>
                        @else
                            @foreach ([...\App\Support\DatabaseEngines::available(), ...array_filter(\App\Services\DatabaseServers::INSTALLABLE, fn ($engine) => ! \App\Support\DatabaseEngines::has($engine))] as $engine)
                                <button class="btn" type="button" wire:click="provisionDatabase('{{ $engine }}')" title="{{ \App\Support\DatabaseEngines::has($engine) ? \App\Support\DatabaseEngines::hint($engine) : 'Not installed on this server yet: asks to install it first.' }}">
                                    Create {{ \App\Support\DatabaseEngines::label($engine) }}
                                    @unless (\App\Support\DatabaseEngines::has($engine))
                                        <span class="db-not-installed">not installed</span>
                                    @endunless
                                </button>
                            @endforeach
                        @endif
                    </x-slot:actions>
                    @if ($website->db_name && $dbEngine === \App\Support\DatabaseEngines::SQLITE)
                        <dl class="grid gap-3 text-[13px] sm:grid-cols-2">
                            <div><dt class="text-muted">Engine</dt><dd class="mt-0.5">SQLite</dd></div>
                            <div><dt class="text-muted">File</dt><dd class="mt-0.5 break-all font-mono">{{ app(\App\Services\DatabaseProvisioner::class)->sqlitePath($website) }}</dd></div>
                        </dl>
                    @elseif ($website->db_name)
                        <dl class="grid gap-3 text-[13px] sm:grid-cols-2">
                            <div><dt class="text-muted">Engine</dt><dd class="mt-0.5">{{ \App\Support\DatabaseEngines::label($dbEngine) }}</dd></div>
                            <div><dt class="text-muted">Database</dt><dd class="mt-0.5 font-mono">{{ $website->db_name }}</dd></div>
                            <div><dt class="text-muted">User</dt><dd class="mt-0.5 font-mono">{{ $website->db_username }}</dd></div>
                            <div class="sm:col-span-2" x-data="secretText('db_password')">
                                <dt class="text-muted">Password</dt>
                                <dd class="mt-0.5 flex items-center gap-1.5">
                                    <code class="min-w-0 truncate" x-text="shown ? value : '••••••••••••••••'"></code>
                                    <button class="icon-btn" type="button" @click="toggle()" :title="shown ? 'Hide' : 'Show (asks for your authenticator code)'">
                                        <x-menu-icon name="eye" class="size-4" x-show="!shown" />
                                        <x-menu-icon name="eye-off" class="size-4" x-cloak x-show="shown" />
                                    </button>
                                    <button class="icon-btn" type="button" title="Copy" @click="copy()"><x-menu-icon name="copy" class="size-4" /></button>
                                </dd>
                            </div>
                        </dl>
                    @else
                        <p class="text-[13px] text-muted">Not provisioned yet.</p>
                    @endif
                    @error('database') <p class="error mt-2">{{ $message }}</p> @enderror
                </x-layer-card>
            @endif

            {{-- Environment --}}
            @if ($sees['environment'])
            <x-layer-card title="Environment" helper="{{ $website->isStatic() ? 'Written to the site\'s .env file. Build tools read it while the site builds.' : 'Written to the site\'s .env file on save.' }}" flush x-show="tab === 'environment'" x-cloak>
                <x-slot:actions>
                    @if ($changes['environment'])
                        <button class="btn btn-primary" type="submit" form="website-environment">Save</button>
                    @endif
                </x-slot:actions>
                @if (! $envUnlocked)
                    <div class="env-locked">
                        <x-menu-icon name="lock" class="size-6" />
                        <p>The .env holds this website's secrets: passwords, keys and tokens.</p>
                        <button class="btn btn-primary" type="button" x-data @click="if (await Alpine.store('secretGate').request($wire)) $wire.loadEnvironment()"><x-menu-icon name="eye" /> Show and edit with your authenticator code</button>
                    </div>
                @endif
                <form id="website-environment" wire:submit="saveEnvironment" @if (! $envUnlocked) hidden @endif>
                    <textarea class="textarea textarea-flush" wire:model="env_content" @readonly(! $changes['environment']) spellcheck="false" aria-label=".env contents"></textarea>
                    @error('env_content') <p class="error px-4 pb-3">{{ $message }}</p> @enderror
                </form>
            </x-layer-card>
            @endif

            {{-- Runtime --}}
            @if ($sees['runtime'])
            <fieldset class="contents" @disabled(! $changes['runtime'])>
            <x-layer-card title="Runtime" helper="{{ $website->isPhp() ? 'PHP version, web root, and Reverb websockets.' : ($website->isNode() ? 'Node.js version, port, and the install, build, and start commands.' : ($website->usesNode() ? 'Node.js version and how the site is built and which folder is served.' : 'Which folder nginx serves.')) }}" x-show="tab === 'runtime'" x-cloak>
                <x-slot:actions>
                    <button class="btn" type="button" wire:click="regenerate" wire:confirm="Replace nginx{{ $website->hasProcessFile() ? ' and the process file' : '' }} with the template?">Regenerate files</button>
                    <button class="btn btn-primary" type="submit" form="website-runtime">Save</button>
                </x-slot:actions>
                <form id="website-runtime" class="flex flex-col gap-5" wire:submit="saveRuntime">
                    <p class="text-[12.5px] text-muted">
                        <span class="font-medium text-ink">{{ $website->typeLabel() }}</span>
                        · {{ $website->isPhp() ? 'nginx → PHP-FPM' : ($website->isNode() ? 'nginx → PM2' : 'nginx serves static files') }}
                    </p>

                    @if ($website->isPhp())
                        <div class="field">
                            <span>PHP version</span>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($phpVersions as $version)
                                    <button class="choice {{ $php_version === $version ? 'active' : '' }}" type="button" wire:click="$set('php_version', '{{ $version }}')">{{ $version }}</button>
                                @endforeach
                            </div>
                            @error('php_version') <small class="error">{{ $message }}</small> @enderror
                        </div>
                        @if ($website->isLaravel())
                            <label class="flex items-center gap-2.5 text-[13.5px]">
                                <input type="checkbox" wire:model="enable_reverb">
                                <span>Reverb on port {{ $website->reverb_port ?: 'assigned when enabled' }}</span>
                            </label>
                        @else
                            <label class="field max-w-md">
                                <span>Web root folder</span>
                                <input class="input font-mono" wire:model="public_dir" placeholder="public">
                                <small class="text-muted">Inside the repository. Use <code>.</code> for the repository root. Regenerate nginx to apply.</small>
                                @error('public_dir') <small class="error">{{ $message }}</small> @enderror
                            </label>
                        @endif
                    @endif

                    @if ($website->usesNode())
                        <div class="field">
                            <span>Node.js version</span>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($nodeVersions as $version)
                                    <button class="choice {{ $node_version === $version ? 'active' : '' }}" type="button" wire:click="$set('node_version', '{{ $version }}')">{{ $version }}</button>
                                @endforeach
                            </div>
                            <input class="input mt-2 w-40 font-mono" wire:model.live.debounce.400ms="node_version" placeholder="or any: 19.0.0" aria-label="Another Node.js version" spellcheck="false">
                            <small class="text-muted">Any Node.js from 14 on, like 19 or 19.0.0. A version the server does not have is installed on the next deploy.</small>
                            @error('node_version') <small class="error">{{ $message }}</small> @enderror
                        </div>
                    @endif

                    @if ($website->hasToolchain())
                        @php
                            $toolchain = \App\Support\SiteTypes::TOOLCHAINS[$website->toolchain()];
                        @endphp
                        <div class="field">
                            <span>{{ $toolchain['label'] }} version</span>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($toolchain['versions'] as $version)
                                    <button class="choice {{ $runtime_version === $version ? 'active' : '' }}" type="button" wire:click="$set('runtime_version', '{{ $version }}')">{{ $version }}</button>
                                @endforeach
                            </div>
                            <input class="input mt-2 w-40 font-mono" wire:model.live.debounce.400ms="runtime_version" aria-label="Another {{ $toolchain['label'] }} version" spellcheck="false">
                            <small class="text-muted">Installed on the next deploy if the server does not have it.</small>
                            @error('runtime_version') <small class="error">{{ $message }}</small> @enderror
                        </div>
                    @endif

                    @if ($website->isNode())
                        <div class="field max-w-md">
                            <label class="label" for="website-pm2-port">PM2 port</label>
                            <div class="flex gap-2">
                                <input class="input min-w-0 flex-1" id="website-pm2-port" type="number" wire:model="port">
                                @include('livewire.websites.partials.ports-modal', ['model' => 'port'])
                            </div>
                            <small class="text-muted">The app listens here (it gets it as <code>PORT</code>); nginx proxies the domain to it. Regenerate the files to apply a change.</small>
                            @error('port') <small class="error">{{ $message }}</small> @enderror
                        </div>
                    @endif

                    @if ($website->usesNode())
                        <div class="grid gap-4 md:grid-cols-2">
                            <label class="field">
                                <span>Install command</span>
                                <input class="input font-mono" wire:model="install_command" placeholder="auto: from your lockfile">
                                @error('install_command') <small class="error">{{ $message }}</small> @enderror
                            </label>
                            <label class="field">
                                <span>Build command</span>
                                <input class="input font-mono" wire:model="build_command" placeholder="{{ $website->definition()['build'] ?? 'none' }}">
                                @error('build_command') <small class="error">{{ $message }}</small> @enderror
                            </label>
                            @if ($website->isNode() && ! $website->isNextjs())
                                <label class="field md:col-span-2">
                                    <span>Start command</span>
                                    <input class="input font-mono" wire:model="start_command" placeholder="{{ $website->definition()['start'] ?? 'npm start' }}">
                                    <small class="text-muted">PM2 runs this from the site folder. Regenerate the files to apply a change, then deploy.</small>
                                    @error('start_command') <small class="error">{{ $message }}</small> @enderror
                                </label>
                            @endif
                        </div>
                    @endif

                    @if ($website->isStatic())
                        <label class="field max-w-md">
                            <span>{{ $website->type === 'static' ? 'Folder to serve' : 'Output folder' }}</span>
                            <input class="input font-mono" wire:model="public_dir" placeholder="{{ $website->type === 'static' ? '. (the repository root)' : 'auto: '.implode(', ', $website->definition()['output'] ?? ['dist']) }}">
                            <small class="text-muted">{{ $website->type === 'static' ? 'A folder inside the repository. Regenerate nginx to apply a change.' : 'Where the build writes its files. Leave empty to detect it after each build.' }}</small>
                            @error('public_dir') <small class="error">{{ $message }}</small> @enderror
                        </label>
                    @endif
                </form>
            </x-layer-card>
            </fieldset>
            @endif

            {{-- Nginx --}}
            @if ($website->isPhp() && $sees['php'])
                <section x-show="tab === 'php'" x-cloak>
                    <livewire:websites.php-config lazy :website="$website" :key="'site-php-'.$website->id" />
                </section>
            @endif

            @if ($sees['nginx'])
            <fieldset class="contents" @disabled(! $changes['nginx'])>
            <x-layer-card title="Nginx" helper="The site file. Saving tests and reloads nginx." flush x-show="tab === 'nginx'" x-cloak>
                <x-slot:actions>
                    <button class="btn btn-primary" type="submit" form="website-nginx">Save and apply</button>
                </x-slot:actions>
                <form id="website-nginx" wire:submit="saveNginx">
                    <textarea class="textarea textarea-flush" wire:model="nginx_config" spellcheck="false" aria-label="nginx site file"></textarea>
                    @error('nginx_config') <p class="error px-4 pb-3">{{ $message }}</p> @enderror
                </form>
            </x-layer-card>
            </fieldset>
            @endif

            {{-- Redirects --}}
            @if ($sees['redirects'])
            <fieldset class="contents" @disabled(! $changes['redirects'])>
            <form x-show="tab === 'redirects'" x-cloak wire:submit="saveRedirects">
                <x-layer-card title="Redirects" helper="Send a domain, or a page, somewhere else. Saving rewrites nginx and adds redirecting domains to the tunnel and DNS.">
                    <x-slot:actions>
                        <button class="btn" type="button" wire:click="addRedirect('path')">Add page redirect</button>
                        <button class="btn" type="button" wire:click="addRedirect('domain')">Add domain redirect</button>
                        <button class="btn btn-primary" type="submit">Save and apply</button>
                    </x-slot:actions>
                    @error('redirects') <p class="error mb-3">{{ $message }}</p> @enderror
                    <div class="flex flex-col gap-3">
                        @forelse ($redirect_rows as $index => $row)
                            <div class="rounded-lg border border-line bg-recessed p-3" wire:key="redirect-{{ $index }}">
                                <div class="grid gap-2 sm:grid-cols-[1fr_auto_1fr]">
                                    <input class="input font-mono text-[13px]" type="text" wire:model="redirect_rows.{{ $index }}.from" spellcheck="false" placeholder="apply.coupons  or  /old-page" aria-label="Redirect from">
                                    <span class="hidden items-center text-muted sm:flex">→</span>
                                    <input class="input font-mono text-[13px]" type="text" wire:model="redirect_rows.{{ $index }}.to" spellcheck="false" placeholder="{{ str_starts_with((string) ($row['from'] ?? ''), '/') ? '/new-page  or  https://example.com/page' : ($website->domain ? 'blank = https://'.$website->domain : 'https://example.com') }}" aria-label="Redirect to">
                                </div>
                                <div class="mt-2 flex flex-wrap items-center gap-3 text-[12.5px]">
                                    <select class="select h-8 w-auto" wire:model="redirect_rows.{{ $index }}.code" aria-label="Redirect type">
                                        @foreach (\App\Support\Redirects::CODES as $code => $label)
                                            <option value="{{ $code }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @if (str_starts_with((string) ($row['from'] ?? ''), '/'))
                                        <select class="select h-8 w-auto" wire:model="redirect_rows.{{ $index }}.match" aria-label="Match">
                                            <option value="exact">Only this exact page</option>
                                            <option value="prefix">This folder and everything under it</option>
                                        </select>
                                    @else
                                        <select class="select h-8 w-auto" wire:model="redirect_rows.{{ $index }}.via" aria-label="How the domain reaches this server">
                                            @foreach (\App\Support\Redirects::VIA as $via => $label)
                                                <option value="{{ $via }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <label class="flex items-center gap-1.5"><input type="checkbox" wire:model="redirect_rows.{{ $index }}.keep_path"> Keep the path and query (example.com/a → target/a)</label>
                                    @endif
                                    <button class="btn btn-ghost ml-auto" type="button" wire:click="removeRedirect({{ $index }})"><x-menu-icon name="trash" class="size-4" /> Remove</button>
                                </div>
                                @error('redirects.'.$index) <p class="error mt-2">{{ $message }}</p> @enderror
                            </div>
                        @empty
                            <p class="text-[13px] text-muted">No redirects yet. A domain redirect sends another domain (like <code>apply.coupons</code> or <code>www.apply.coupons</code>) to this site or any URL; a page redirect sends <code>/old-page</code> to a new page.</p>
                        @endforelse
                    </div>
                </x-layer-card>
            </form>
            </fieldset>
            @endif

            {{-- Security --}}
            @if ($sees['security'])
            <fieldset class="contents" @disabled(! $changes['security'])>
            <form class="flex flex-col gap-6" wire:submit="saveSecurity" x-show="tab === 'security'" x-cloak>
                @error('security') <div class="callout"><x-menu-icon name="danger" class="size-4 shrink-0 text-warning" /><p class="min-w-0 flex-1">{{ $message }}</p></div> @enderror

                <x-layer-card title="Search engines" helper="Keep this site out of Google and other search results, for staging sites, admin panels, and APIs.">
                    <x-slot:actions>
                        <button class="btn btn-primary" type="submit">Save and apply</button>
                    </x-slot:actions>
                    <div class="flex flex-col gap-3">
                        <label class="flex items-start justify-between gap-4 rounded-lg border border-line bg-recessed px-3 py-2.5">
                            <span>
                                <span class="flex items-center gap-2 text-[13.5px] font-medium"><x-menu-icon name="eye" class="size-4 text-muted" /> Hide from search engines</span>
                                <span class="mt-0.5 block text-[12px] text-muted">Sends <code>X-Robots-Tag: noindex, nofollow</code> on every response and serves a <code>robots.txt</code> that disallows everything (unless your nginx config already serves its own).</span>
                            </span>
                            <input class="mt-1" type="checkbox" wire:model="hide_from_search">
                        </label>
                        <label class="flex items-start justify-between gap-4 rounded-lg border border-line bg-recessed px-3 py-2.5">
                            <span>
                                <span class="flex items-center gap-2 text-[13.5px] font-medium"><x-menu-icon name="robot" class="size-4 text-muted" /> Refuse known crawlers</span>
                                <span class="mt-0.5 block text-[12px] text-muted">Answers 403 to Googlebot, Bingbot, Yandex, Baidu, SEO tools (Ahrefs, Semrush), and AI crawlers (GPTBot, ClaudeBot, CCBot, Bytespider…). Link previews in Telegram, WhatsApp, and Facebook keep working.</span>
                            </span>
                            <input class="mt-1" type="checkbox" wire:model="block_crawlers">
                        </label>
                    </div>
                </x-layer-card>

                <x-layer-card title="Basic auth" helper="Ask before anyone can open the site: a username and password, or your 6-digit authenticator code.">
                    <x-slot:actions>
                        <label class="flex items-center gap-2 text-[13px] font-medium text-ink">
                            <input type="checkbox" wire:model.live="basic_auth_enabled"> Require a password
                        </label>
                    </x-slot:actions>
                    <div @class(['grid gap-4 md:grid-cols-2 transition-opacity', 'opacity-50' => ! $basic_auth_enabled])>
                        <div class="grid gap-2 md:col-span-2" role="radiogroup" aria-label="How visitors sign in">
                            <label class="flex items-start gap-2.5 rounded-lg border border-line bg-recessed px-3 py-2.5">
                                <input type="radio" class="mt-0.5" wire:model.live="basic_auth_mode" value="{{ \App\Models\Website::BASIC_AUTH_PASSWORD }}" @disabled(! $basic_auth_enabled)>
                                <span><span class="block text-[13.5px] font-medium">Username and password</span><span class="block text-[12px] text-muted">The same login for everyone you share it with.</span></span>
                            </label>
                            <label class="flex items-start gap-2.5 rounded-lg border border-line bg-recessed px-3 py-2.5">
                                <input type="radio" class="mt-0.5" wire:model.live="basic_auth_mode" value="{{ \App\Models\Website::BASIC_AUTH_CODE }}" @disabled(! $basic_auth_enabled)>
                                <span><span class="block text-[13.5px] font-medium">Authenticator code (2FA)</span><span class="block text-[12px] text-muted">The browser asks once a day: type the 6-digit code from your authenticator app in the username or password field. The same code as for the panel; wrong tries are limited.</span></span>
                            </label>
                        </div>
                        @if ($basic_auth_mode !== \App\Models\Website::BASIC_AUTH_CODE)
                        <label class="field">
                            <span>Username</span>
                            <input class="input font-mono" wire:model="basic_auth_user" autocomplete="off" placeholder="team" @disabled(! $basic_auth_enabled)>
                            @error('basic_auth_user') <small class="error">{{ $message }}</small> @enderror
                        </label>
                        <x-secret-input
                            label="Password"
                            model="basic_auth_password"
                            secret="basic_auth_password"
                            :saved="(bool) $website->basic_auth_password"
                            :placeholder="$website->basic_auth_hash ? null : 'At least 8 characters'"
                            :disabled="! $basic_auth_enabled"
                        />
                        @endif
                        <label class="field md:col-span-2">
                            <span>Paths without a password <span class="font-normal text-muted">(optional, one per line)</span></span>
                            <textarea class="textarea font-mono" style="min-height: 6.5rem" wire:model="basic_auth_except" placeholder="/api/&#10;/hooks/&#10;/socket.io/" spellcheck="false" @disabled(! $basic_auth_enabled)></textarea>
                            <small class="text-muted">Prefix match: <code>/api/</code> also opens <code>/api/v1/orders</code>. Add webhook, callback, and API paths that servers call without a browser. <code>/.well-known/acme-challenge/</code> is always open for SSL renewals.</small>
                            @error('basic_auth_except') <small class="error">{{ $message }}</small> @enderror
                        </label>
                    </div>
                    @if ($website->basic_auth_enabled && $website->basic_auth_mode === \App\Models\Website::BASIC_AUTH_CODE)
                        <p class="mt-4 flex items-center gap-2 text-[12.5px] text-muted">
                            <span class="status-badge" style="--status-color: var(--color-success)">Active</span>
                            Visitors are asked for a 6-digit authenticator code, then let in for a day. Your code works, and the code of everyone you gave this website to.
                        </p>
                    @elseif ($website->basic_auth_enabled && $website->basic_auth_hash)
                        <p class="mt-4 flex items-center gap-2 text-[12.5px] text-muted">
                            <span class="status-badge" style="--status-color: var(--color-success)">Active</span>
                            Visitors are asked to sign in as <code>{{ $website->basic_auth_user }}</code>.
                        </p>
                    @endif
                </x-layer-card>

                <x-layer-card title="Blocked IPs" helper="Visitors from these addresses get 403. Works behind a Cloudflare tunnel too. Block attackers in one click from Monitoring → Security.">
                    <label class="field">
                        <span>IPs and ranges <span class="font-normal text-muted">(one per line)</span></span>
                        <textarea class="textarea font-mono" style="min-height: 6.5rem" wire:model="blocked_ips" placeholder="203.0.113.7&#10;198.51.100.0/24&#10;2001:db8::/32" spellcheck="false"></textarea>
                        <small class="text-muted">IPv4 or IPv6, optionally with a CIDR range from /8.</small>
                        @error('blocked_ips') <small class="error">{{ $message }}</small> @enderror
                    </label>
                </x-layer-card>
            </form>
            </fieldset>
            @endif

            {{-- Processes --}}
            @if ($sees['processes'])
            <fieldset class="contents" @disabled(! $changes['processes'])>
            <x-layer-card title="Processes" helper="{{ $website->isLaravel() ? 'Supervisor programs for queues and schedulers.' : 'The PM2 ecosystem file.' }}" flush x-show="tab === 'processes'" x-cloak>
                <x-slot:actions>
                    <button class="btn btn-primary" type="submit" form="website-processes">Save and apply</button>
                </x-slot:actions>
                <form id="website-processes" wire:submit="saveProcess">
                    <textarea class="textarea textarea-flush" wire:model="process_config" spellcheck="false" aria-label="{{ $website->isLaravel() ? 'Supervisor programs' : 'PM2 ecosystem file' }}"></textarea>
                    @error('process_config') <p class="error px-4 pb-3">{{ $message }}</p> @enderror
                </form>
            </x-layer-card>
            </fieldset>
            @endif

            {{-- Deployments --}}
            @if ($sees['deployments'])
            <div class="flex flex-col gap-6" x-show="tab === 'deployments'" x-cloak>
                <x-layer-card title="Deployments" helper="{{ number_format($deployments->total()) }} {{ $deployments->total() === 1 ? 'build' : 'builds' }}, newest first, 20 per page. Click a row to read its log; Roll back puts an earlier deploy live again." flush>
                    <x-slot:actions>
                        @if ($changes['deployments'] && count($selectedDeployments) > 0)
                            <x-confirm-delete
                                title="Delete selected deployments?"
                                name="delete"
                                action="deleteDeployments"
                                :button="'Delete '.count($selectedDeployments)"
                                :actions="['The selected deployment records will be permanently deleted.']"
                            />
                        @endif
                        @if ($changes['deployments'])
                            <button class="btn btn-primary" type="button" wire:click="deploy" @disabled($deploying)><x-menu-icon name="rocket" /> Deploy now</button>
                        @endif
                    </x-slot:actions>
                    @error('deployments') <p class="error px-4 pt-3">{{ $message }}</p> @enderror
                    <div class="overflow-x-auto">
                        <table class="table max-sm:table-fixed">
                            <thead>
                                <tr>
                                    <th class="w-10">
                                        <input type="checkbox" aria-label="Select all deployments" @checked($deployments->isNotEmpty() && count($selectedDeployments) === $deployments->count()) wire:click="toggleDeploymentSelection" @disabled(! $changes['deployments'])>
                                    </th>
                                    <th class="max-sm:w-28">Status</th>
                                    <th>Commit</th>
                                    <th class="max-sm:hidden">Trigger</th>
                                    <th class="max-sm:hidden">Duration</th>
                                    <th class="max-sm:hidden">Started</th>
                                    <th class="w-1"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $liveId = $website->liveDeployment()?->id; @endphp
                                @forelse ($deployments as $deployment)
                                    <tr
                                        wire:key="deployment-{{ $deployment->id }}"
                                        @class(['deploy-row', 'is-current' => $selectedDeployment?->id === $deployment->id])
                                        wire:click="$set('deploymentId', {{ $deployment->id }})"
                                    >
                                        <td @click.stop><input type="checkbox" aria-label="Select deployment {{ $deployment->id }}" wire:model.live="selectedDeployments" value="{{ $deployment->id }}" @disabled(! $changes['deployments'])></td>
                                        <td><x-status-badge :status="$deployment->status" /></td>
                                        <td class="max-w-[26rem]">
                                            <div class="flex min-w-0 items-center gap-2">
                                                @if ($deployment->commit_sha)
                                                    <code class="shrink-0">{{ substr($deployment->commit_sha, 0, 7) }}</code>
                                                @endif
                                                @if ($deployment->id === $liveId)
                                                    <span class="deploy-live" title="This deployment's code is live now">Live</span>
                                                @endif
                                                @if ($deployment->trigger === 'rollback')
                                                    <span class="deploy-rollback" title="A rollback to an earlier deployment"><x-menu-icon name="restore" class="size-3" /> Rollback</span>
                                                @endif
                                                <span class="truncate" title="{{ $deployment->commit_message }}">{{ $deployment->commit_message ? strtok($deployment->commit_message, "\n") : ($deployment->commit_sha ? '' : '-') }}</span>
                                            </div>
                                            @if ($deployment->commit_author || $deployment->branch)
                                                <p class="truncate text-[12px] text-muted">{{ collect([$deployment->commit_author, $deployment->branch ? 'on '.$deployment->branch : null])->filter()->implode(' ') }}</p>
                                            @endif
                                            {{-- Phones: when, how long, and why, their columns are hidden. --}}
                                            <p class="truncate text-[12px] text-muted sm:hidden">@ago($deployment->created_at){{ $deployment->durationLabel() ? ' · '.$deployment->durationLabel() : '' }} · {{ ucfirst($deployment->trigger) }}</p>
                                        </td>
                                        <td class="capitalize text-muted max-sm:hidden">{{ $deployment->trigger }}</td>
                                        <td class="tabular-nums text-muted max-sm:hidden">{{ $deployment->durationLabel() ?? '-' }}</td>
                                        <td class="whitespace-nowrap text-muted max-sm:hidden" title="@datetime($deployment->created_at)">@ago($deployment->created_at)</td>
                                        <td class="whitespace-nowrap text-right" @click.stop>
                                            <div class="row-actions justify-end">
                                                @if ($deployment->snapshot_path && $sees['files'])
                                                    <button class="btn btn-sm" type="button" wire:click="downloadSnapshot({{ $deployment->id }})" title="Download the code this rollback replaced (.tar.gz)"><x-menu-icon name="download" class="size-4" /> Replaced code</button>
                                                @endif
                                                @if ($changes['deployments'] && $deployment->status === 'success' && $deployment->commit_sha && $deployment->id !== $liveId)
                                                    <button class="btn btn-sm" type="button" wire:click="rollBack({{ $deployment->id }})" @disabled($deploying)
                                                        wire:confirm="Roll back to {{ substr($deployment->commit_sha, 0, 7) }}? Its code goes live again (install, migrations and restart run as in a deploy). The code live now is saved first, so you can download it or roll forward to it later. The next push deploys the newest commit again.">
                                                        <x-menu-icon name="restore" class="size-4" /> Roll back to this
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="table-empty">No deployments yet. Deploy the site to see its build log here.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <x-pager :rows="$deployments" name="deploys" noun="deployments" />
                </x-layer-card>

                @if ($selectedDeployment)
                    @php
                        $isLive = in_array($selectedDeployment->status, ['queued', 'running'], true);
                    @endphp
                    <section
                        class="logs-viewer"
                        wire:key="deployment-log-{{ $selectedDeployment->id }}"
                        x-data="{ fullscreen: false, consoleRunning: @js($isLive) }"
                        :class="{ 'is-fullscreen': fullscreen }"
                        @keydown.escape.window="fullscreen = false"
                        @console-state.window="consoleRunning = $event.detail.running; $nextTick(() => window.dispatchEvent(new Event('resize')))"
                    >
                        <div class="logs-viewer-toolbar">
                            <div class="logs-viewer-primary">
                                <div class="logs-viewer-actions">
                                    <button class="logs-viewer-btn" type="button" @click="fullscreen = !fullscreen; $nextTick(() => window.dispatchEvent(new Event('resize')))" :title="fullscreen ? 'Exit fullscreen (Esc)' : 'Fullscreen'">
                                        <x-menu-icon name="expand" x-show="!fullscreen" />
                                        <x-menu-icon name="shrink" x-show="fullscreen" x-cloak />
                                    </button>
                                    <button class="logs-viewer-btn" type="button" @click="$dispatch('console-copy')" title="Copy logs"><x-menu-icon name="copy" /></button>
                                    <button class="logs-viewer-btn" type="button" @click="$dispatch('console-download')" title="Download logs"><x-menu-icon name="download" /></button>
                                </div>
                                <x-status-badge :status="$selectedDeployment->status" />
                                <span class="logs-viewer-meta hidden md:flex">
                                    <span class="capitalize">{{ $selectedDeployment->trigger }}</span>
                                    @if ($selectedDeployment->commit_sha)
                                        <code>{{ substr($selectedDeployment->commit_sha, 0, 7) }}</code>
                                    @endif
                                    <span title="@datetime($selectedDeployment->created_at)">@ago($selectedDeployment->created_at)</span>
                                    @if ($selectedDeployment->durationLabel())
                                        <span class="tabular-nums">{{ $isLive ? 'running ' : 'took ' }}{{ $selectedDeployment->durationLabel() }}</span>
                                    @endif
                                </span>
                            </div>
                            <div class="logs-viewer-end">
                                <span class="flex items-center gap-1.5 text-[12px] text-muted" x-cloak x-show="consoleRunning">
                                    <span class="loader-spinner" style="width: 11px; height: 11px; border-width: 2px"></span> Live
                                </span>
                            </div>
                        </div>
                        <div
                            class="live-terminal live-terminal-tall min-h-0 flex-1"
                            wire:ignore
                            x-data="liveTerminal({ mode: 'log', url: @js(route('deployments.log', $selectedDeployment)), name: @js(\Illuminate\Support\Str::slug($website->name).'-deployment-'.$selectedDeployment->id) })"
                            @console-copy.window="copy()"
                            @console-download.window="download()"
                        >
                            <div class="live-terminal-screen" x-ref="screen"></div>
                        </div>
                    </section>
                @endif

                @if ($changes['deployments'])
                <x-layer-card title="Continuous deployment" helper="Every push to {{ $website->branch }} on GitHub deploys this site.">
                    <x-slot:actions>
                        <label class="flex items-center gap-2 text-[13px] font-medium text-ink">
                            <input type="checkbox" @checked($website->auto_deploy) wire:click="toggleAutoDeploy">
                            Auto deploy on push
                        </label>
                    </x-slot:actions>

                    @php
                        $viaApp = $deployApp !== null && $deployApp->isConnected();
                    @endphp

                    <div class="mb-4 flex flex-wrap items-center gap-3 rounded-lg border border-line bg-recessed px-3 py-2.5 text-[13px]">
                        <span class="status-badge" style="--status-color: {{ ! $website->auto_deploy ? 'var(--color-muted)' : ($website->last_webhook_at || $viaApp ? 'var(--color-success)' : 'var(--color-warning)') }}">
                            {{ ! $website->auto_deploy ? 'Paused' : ($viaApp ? 'Automatic' : ($website->last_webhook_at ? 'Connected' : 'Waiting for GitHub')) }}
                        </span>
                        @if ($website->last_webhook_at)
                            <span class="min-w-0 flex-1">{{ $website->last_webhook_result }}</span>
                            <span class="text-[12px] text-muted" title="@datetime($website->last_webhook_at)">@ago($website->last_webhook_at)</span>
                        @elseif ($viaApp)
                            <span class="min-w-0 flex-1 text-muted">Ready. Push to <code>{{ $website->branch }}</code> and it deploys; the first push shows up here.</span>
                        @else
                            <span class="min-w-0 flex-1 text-muted">No delivery yet. Add the webhook below in GitHub; its first ping shows up here.</span>
                        @endif
                    </div>

                    @if ($viaApp)
                        <x-callout type="success" title="Set up by the GitHub App {{ $deployApp->name }}">
                            GitHub sends every push to the App, and the App's webhook deploys this site. Nothing to add in the repository. If pushes do not arrive, check that the App is installed on this repository (GitHub → Settings → Applications → {{ $deployApp->name }} → Repository access).
                        </x-callout>
                    @endif

                    @if ($full)
                    <div @if ($viaApp) x-data="{ manual: false }" @endif>
                    @if ($viaApp)
                        <button class="mt-3 text-[12.5px] text-muted hover:text-ink" type="button" @click="manual = ! manual">
                            <x-menu-icon name="chevron-right" class="inline size-3.5 transition-transform" ::class="manual && 'rotate-90'" /> Use a repository webhook instead
                        </button>
                    @endif
                    <div @if ($viaApp) class="mt-3" x-show="manual" x-cloak @endif>
                    <dl class="flex flex-col gap-3 text-[13px]">
                        <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center">
                            <dt class="w-28 shrink-0 text-muted">Payload URL</dt>
                            <dd class="flex min-w-0 flex-1 items-center gap-2">
                                <code class="min-w-0 flex-1 truncate">{{ $webhookUrl }}</code>
                                <button class="icon-btn" type="button" title="Copy" @click="copyToClipboard(@js($webhookUrl), 'Webhook URL copied.')"><x-menu-icon name="copy" class="size-4" /></button>
                            </dd>
                        </div>
                        <div class="flex flex-col gap-1.5 sm:flex-row sm:items-center">
                            <dt class="w-28 shrink-0 text-muted">Secret</dt>
                            <dd class="flex min-w-0 flex-1 items-center gap-2" x-data="secretText('webhook_secret')">
                                <code class="min-w-0 flex-1 truncate" x-text="shown ? value : '••••••••••••••••••••'"></code>
                                <button class="icon-btn" type="button" :title="shown ? 'Hide' : 'Show (asks for your authenticator code)'" @click="toggle()">
                                    <x-menu-icon name="eye" class="size-4" x-show="!shown" />
                                    <x-menu-icon name="eye-off" class="size-4" x-cloak x-show="shown" />
                                </button>
                                <button class="icon-btn" type="button" title="Copy" @click="copy()"><x-menu-icon name="copy" class="size-4" /></button>
                            </dd>
                        </div>
                    </dl>
                    <ol class="mt-4 flex list-decimal flex-col gap-1.5 border-t border-line pt-4 pl-4 text-[12.5px] text-muted">
                        <li>In GitHub open the repository → <b class="text-ink-dim">Settings → Webhooks → Add webhook</b>.</li>
                        <li>Paste the payload URL, set content type to <code>application/json</code>, and paste the secret.</li>
                        <li>Choose <b class="text-ink-dim">Just the push event</b> and save. GitHub sends a ping, which appears above.</li>
                        <li>Push to <code>{{ $website->branch }}</code>: the site pulls, installs, migrates, and caches, and Telegram tells you how it went.</li>
                    </ol>
                    @unless ($viaApp)
                        <p class="mt-3 text-[12px] text-muted">Sites connected through a GitHub App deploy from the App's webhook instead and need no setup here.</p>
                    @endunless
                    </div>
                    </div>
                    @endif
                </x-layer-card>
                @endif
            </div>
            @endif

            @if ($sees['monitoring'])
            <section x-show="tab === 'monitoring'" x-cloak>
                <livewire:websites.monitoring :website="$website" :key="'site-monitoring-'.$website->id" />
            </section>
            @endif

            @if ($sees['logs'])
            <section x-show="tab === 'logs'" x-cloak>
                <livewire:websites.logs lazy :website="$website" :key="'site-logs-'.$website->id" />
            </section>
            @endif

            {{-- GlitchTip: where this website's error tracking stands, its errors, and how to send them --}}
            @if ($sees['glitchtip'])
            <div class="flex flex-col gap-6" x-show="tab === 'glitchtip'" x-cloak>
                <x-layer-card title="Status" helper="What is set up for this website's error tracking, and what is left.">
                    @if ($full && ($errorTracking['connected'] || $errorTracking['canSetUp']))
                        <x-slot:actions>
                            @if ($errorTracking['connected'])
                                <a class="btn" href="{{ $errorTracking['url'] }}" target="_blank" rel="noopener"><x-menu-icon name="external" /> Open in GlitchTip</a>
                            @endif
                            @if ($errorTracking['canSetUp'])
                                <button
                                    class="btn btn-primary"
                                    type="button"
                                    wire:click="setUpErrorTracking"
                                    wire:loading.attr="disabled"
                                    wire:target="setUpErrorTracking"
                                    wire:confirm="Add the Sentry SDK to {{ $website->name }}? Laravelify installs the package, adds its setup to the code, commits and pushes it to {{ $website->branch }}, then deploys."
                                    title="Install the Sentry SDK in the code, commit, push, and deploy"
                                ><x-menu-icon name="bolt" /> Install SDK in the code</button>
                            @endif
                        </x-slot:actions>
                    @endif
                    <ul class="glitchtip-checks">
                        @foreach ($errorTracking['checks'] as $check)
                            <li @class(['is-ok' => $check['ok'] === true, 'is-todo' => $check['ok'] === false, 'is-waiting' => $check['ok'] === null])>
                                <span class="glitchtip-check-icon" aria-hidden="true">
                                    <x-menu-icon :name="match ($check['ok']) { true => 'check', false => 'close', null => 'clock' }" class="size-3.5" />
                                </span>
                                <span class="min-w-0">
                                    <b class="block text-[13.5px]">{{ $check['label'] }}</b>
                                    <small class="block break-words text-muted">{{ $check['detail'] }}</small>
                                </span>
                                <span class="sr-only">{{ match ($check['ok']) { true => 'Done', false => 'Not done', null => 'Waiting' } }}</span>
                            </li>
                        @endforeach
                    </ul>
                </x-layer-card>

                @if (! $errorTracking['installed'])
                    <x-layer-card title="Error tracking" helper="See every error of this website, from its server and from visitors' browsers, grouped, with the line that failed.">
                        <div class="errors-intro">
                            <ul>
                                <li><x-menu-icon name="bug" class="size-4" /> Laravel, PHP, Node, Next.js and browser apps (React, Vue, Svelte, Angular, plain HTML)</li>
                                <li><x-menu-icon name="check" class="size-4" /> Errors grouped, with how often and for how many visitors, and the stack trace</li>
                                <li><x-menu-icon name="shield" class="size-4" /> On this server: GlitchTip (open source), nothing is sent to anyone else. About 250 MB of RAM</li>
                            </ul>
                            @if ($errorTracking['installing'])
                                {{-- Refreshes every 2 seconds until the install finishes, on every open tab. --}}
                                <div class="flex flex-col gap-2" wire:poll.2s role="status" aria-live="polite">
                                    <div class="flex items-center justify-between gap-3 text-[13px]">
                                        <span class="flex items-center gap-2 font-medium">
                                            <span class="size-3.5 animate-spin rounded-full border-2 border-current border-t-transparent"></span>
                                            {{ $errorTracking['installing']['step'] }}
                                        </span>
                                        <span class="tabular-nums text-muted">{{ $errorTracking['installing']['progress'] }}%</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-recessed">
                                        <div class="h-full rounded-full bg-accent transition-all duration-700" style="width: {{ max(3, $errorTracking['installing']['progress']) }}%"></div>
                                    </div>
                                    <p class="text-[12.5px] text-muted">Installing GlitchTip for the whole server: PostgreSQL, GlitchTip, its Python packages, and its database. This takes a few minutes; you can leave this page.</p>
                                </div>
                                <button class="btn btn-primary" type="button" disabled><x-menu-icon name="bolt" /> Installing…</button>
                            @elseif ($full)
                                <button class="btn btn-primary" type="button" wire:click="enableErrorTracking" wire:loading.attr="disabled" wire:target="enableErrorTracking"><x-menu-icon name="bolt" /> Turn on error tracking</button>
                                <p class="text-[12.5px] text-muted">Installs GlitchTip for the whole server in a few minutes, at {{ rtrim((string) config('app.url'), '/') }}/glitchtip.</p>
                            @endif
                        </div>
                    </x-layer-card>
                @elseif (! $errorTracking['connected'])
                    <x-layer-card title="Error tracking" helper="Error tracking is on for this server. Connect this website to give it a project and its key.">
                        <div class="errors-intro">
                            <p class="text-[13.5px]">The key goes into this website's .env{{ $errorTracking['keys'] ? ' as '.implode(' and ', $errorTracking['keys']) : '' }}, where the Sentry SDK reads it. Then add the SDK with the steps that show here.</p>
                            <button class="btn btn-primary" type="button" wire:click="connectErrorTracking" wire:loading.attr="disabled" @disabled(! $changes['glitchtip'])><x-menu-icon name="bolt" /> Connect {{ $website->name }}</button>
                        </div>
                    </x-layer-card>

                    <x-layer-card title="Send this website's errors" helper="The steps for {{ \App\Support\SiteTypes::label($website->type) }}. Connect first: the key then shows here and goes into .env.">
                        @include('livewire.websites.partials.error-guide')
                    </x-layer-card>
                @else
                    @if ($errorTracking['problem'])
                        <p class="error">{{ $errorTracking['problem'] }}</p>
                    @endif
                    <livewire:monitoring.glitchtip :locked-project="(int) $website->glitchtip_project_id" section="issues" wire:key="glitchtip-{{ $website->id }}" />

                    <x-layer-card title="Send this website's errors" helper="Add the Sentry SDK (GlitchTip speaks its language) with these steps, then commit and deploy.">
                        <div class="flex flex-col gap-4">
                            <div class="field">
                                <span>Key (DSN){{ $errorTracking['keys'] ? ', already in .env as '.implode(' and ', $errorTracking['keys']) : '' }}</span>
                                <div class="copy-field">
                                    <input class="input font-mono text-[12.5px]" value="{{ $errorTracking['dsn'] }}" readonly aria-label="DSN">
                                    <x-copy-button :text="\Illuminate\Support\Js::from((string) $errorTracking['dsn'])" />
                                </div>
                            </div>
                            @include('livewire.websites.partials.error-guide')
                        </div>
                    </x-layer-card>

                    @if ($errorTracking['login']['email'])
                        <x-layer-card title="GlitchTip sign-in" helper="Open in GlitchTip signs you in by itself. This is its admin, for signing in elsewhere; if you change the password in GlitchTip, the panel cannot sign you in any more.">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="field">
                                    <span>Email</span>
                                    <div class="copy-field"><input class="input" value="{{ $errorTracking['login']['email'] }}" readonly aria-label="GlitchTip email"><x-copy-button :text="\Illuminate\Support\Js::from((string) $errorTracking['login']['email'])" /></div>
                                </div>
                                @if ($errorTracking['login']['password'])
                                    <div class="field" x-data="secretText('glitchtip_password')">
                                        <span>Password</span>
                                        <div class="flex items-center gap-1.5">
                                            <code class="min-w-0 flex-1 truncate" x-text="shown ? value : '••••••••••••••••'"></code>
                                            <button class="icon-btn" type="button" @click="toggle()" :title="shown ? 'Hide' : 'Show (asks for your authenticator code)'"><x-menu-icon name="eye" class="size-4" x-show="!shown" /><x-menu-icon name="eye-off" class="size-4" x-cloak x-show="shown" /></button>
                                            <button class="icon-btn" type="button" title="Copy" @click="copy()"><x-menu-icon name="copy" class="size-4" /></button>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </x-layer-card>
                    @endif
                @endif

                @if ($full && $errorTracking['installed'])
                    <x-layer-card title="Turn off error tracking" helper="For the whole server, not only this website.">
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <p class="min-w-0 flex-1 text-[13px] text-muted">Removes GlitchTip from this server with every error it kept, and takes the key out of each website's .env. The Sentry SDK stays in the code and sends nothing without a key. You can turn error tracking on again later; it starts empty.</p>
                            <x-confirm-delete
                                title="Turn off error tracking?"
                                name="glitchtip"
                                action="disableErrorTracking"
                                button="Turn off error tracking"
                                :actions="['GlitchTip stops and is removed from this server, with its database: every error, project, and release in it.', 'Each website\'s GlitchTip key leaves its .env. Websites stop sending errors from their next deploy.', 'The Sentry SDK and its setup stay in the websites\' code.', 'PostgreSQL itself stays installed.']"
                            />
                        </div>
                    </x-layer-card>
                @endif
            </div>
            @endif

            @if ($sees['health'])
            <section x-show="tab === 'health'" x-cloak>
                <livewire:websites.health :website="$website" :key="'site-health-'.$website->id" />
            </section>
            @endif

            @if ($sees['terminal'])
            <section x-show="tab === 'terminal'" x-cloak>
                <livewire:websites.terminal lazy :website="$website" :key="'site-terminal-'.$website->id" />
            </section>
            @endif

            @if ($sees['files'])
            <section x-show="tab === 'files'" x-cloak>
                <livewire:websites.files lazy :website="$website" :key="'site-files-'.$website->id" />
            </section>
            @endif

            {{-- Danger zone --}}
            @if ($sees['danger'])
            <x-layer-card title="Danger zone" helper="Turning off can be undone; deleting cannot." x-show="tab === 'danger'" x-cloak>
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-line pb-4 mb-4">
                    <div class="min-w-0">
                        <p class="font-medium">{{ $website->enabled ? 'Turn off this website' : 'Turn on this website' }}</p>
                        <p class="text-[13px] text-muted">
                            @if ($website->enabled)
                                Its address shows a turned-off page, its workers stop, and deploys and pushes wait. Files, database, and settings stay as they are.
                            @else
                                It is turned off. Turning it on serves it again and starts its workers, with the code it had.
                            @endif
                        </p>
                    </div>
                    @if ($website->enabled)
                        <button class="btn" type="button" wire:click="setEnabled(false)" wire:confirm="Turn off {{ $website->name }}?" wire:loading.attr="disabled" wire:target="setEnabled"><x-menu-icon name="pause" /> Turn off</button>
                    @else
                        <button class="btn btn-primary" type="button" wire:click="setEnabled(true)" wire:loading.attr="disabled" wire:target="setEnabled"><x-menu-icon name="play" /> Turn on</button>
                    @endif
                </div>
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="min-w-0">
                        <p class="font-medium">Delete this website</p>
                        <p class="text-[13px] text-muted">Removes {{ $website->name }}, its nginx site, and its process file. The Git repository is left in place.</p>
                    </div>
                    <x-confirm-delete
                        title="Confirm website deletion?"
                        :name="$website->name"
                        action="destroy"
                        :actions="['This website, its nginx site, and its process file will be permanently deleted.']"
                    />
                </div>
            </x-layer-card>
            @endif
        </div>
    </div>
    @if ($full)
    <x-modal-frame open="$wire.installEngine !== ''" close="$wire.set('installEngine', '')">
        @php
            $installLabel = $installEngine !== '' ? \App\Support\DatabaseEngines::label($installEngine) : '';
            $installedEngines = \App\Support\DatabaseEngines::available();
        @endphp
        <div class="grid gap-4">
            <div class="modal-head">
                <div class="min-w-0">
                    <p class="text-[12px] text-muted">Database</p>
                    <h2 class="mt-1">{{ $installLabel }} is not installed on this server</h2>
                </div>
                <button class="icon-btn" type="button" wire:click="$set('installEngine', '')" aria-label="Close"><x-menu-icon name="close" /></button>
            </div>
            <p class="text-[13.5px]">Do you want to install {{ $installLabel }} on your server now? It takes a few minutes and runs in the background. When it is done, {{ $website->name }} gets its {{ $installLabel }} database.</p>
            <p class="text-[12.5px] text-muted">{{ $installLabel }} runs on this server only (127.0.0.1), with its own login for the panel. Other websites can use it too afterwards.{{ $installEngine === 'mongodb' ? ' It comes from MongoDB\'s own package repository.' : '' }}</p>
            @if ($installedEngines !== [])
                <p class="text-[12.5px] text-muted">Or use an engine this server already has:</p>
            @endif
            <div class="flex flex-wrap justify-end gap-2">
                @foreach ($installedEngines as $engine)
                    <button class="btn" type="button" wire:click="provisionDatabase('{{ $engine }}')">Use {{ \App\Support\DatabaseEngines::label($engine) }}</button>
                @endforeach
                <button class="btn btn-primary" type="button" wire:click="installDatabaseEngine"><x-menu-icon name="download" /> Install {{ $installLabel }}</button>
            </div>
        </div>
    </x-modal-frame>
    @endif
</div>
