<?php

namespace App\Models;

use App\Jobs\RunDeployment;
use App\Services\PortAllocator;
use App\Support\ServerAddress;
use App\Support\SiteTypes;
use Database\Factories\WebsiteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Website extends Model
{
    /** Basic auth asks for a username and password. */
    public const BASIC_AUTH_PASSWORD = 'password';

    /** Basic auth asks for the panel admin's 6-digit authenticator code, remembered for a day. */
    public const BASIC_AUTH_CODE = 'code';

    /** @use HasFactory<WebsiteFactory> */
    use HasFactory;

    protected $fillable = [
        'group_id',
        'parent_id',
        'environment',
        'cloudflare_tunnel_id',
        'github_app_id',
        'name',
        'enabled',
        'slug',
        'type',
        'domain',
        'aliases',
        'redirects',
        'repository',
        'branch',
        'php_version', 'php_options',
        'node_version',
        'runtime_version',
        'install_command',
        'build_command',
        'start_command',
        'public_dir',
        'port',
        'http_port',
        'reverb_port',
        'enable_reverb',
        'provision_database',
        'db_engine',
        'db_name',
        'db_username',
        'db_password',
        'deploy_path',
        'env_content',
        'nginx_config',
        'process_config',
        'webhook_secret',
        'auto_deploy',
        'last_webhook_at',
        'last_webhook_result',
        'hide_from_search',
        'seed_example',
        'preview_token',
        'preview_host',
        'preview_tunnel_id',
        'code_server_port',
        'code_server_token',
        'live_key',
        'live_host',
        'live_port',
        'live_tunnel_id',
        'block_crawlers',
        'basic_auth_enabled',
        'basic_auth_user',
        'basic_auth_hash',
        'basic_auth_password',
        'basic_auth_except',
        'basic_auth_mode',
        'monitor_retention_days',
        'monitor_slow_ms',
        'monitor_error_threshold',
        'blocked_ips',
        'auto_block_after',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'basic_auth_hash',
        'basic_auth_password',
        'db_password',
        'live_key',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'seed_example' => 'boolean',
            'aliases' => 'array',
            'redirects' => 'array',
            'php_options' => 'array',
            'enable_reverb' => 'boolean',
            'provision_database' => 'boolean',
            'db_password' => 'encrypted',
            'basic_auth_password' => 'encrypted',
            'port' => 'integer',
            'http_port' => 'integer',
            'reverb_port' => 'integer',
            'auto_deploy' => 'boolean',
            'last_webhook_at' => 'datetime',
            'hide_from_search' => 'boolean',
            'block_crawlers' => 'boolean',
            'basic_auth_enabled' => 'boolean',
            'monitor_retention_days' => 'integer',
            'monitor_slow_ms' => 'integer',
            'monitor_error_threshold' => 'integer',
            'auto_block_after' => 'integer',
        ];
    }

    /**
     * Only the websites an account may see (and one section of them, when given).
     *
     * @param  Builder<Website>  $query
     */
    public function scopeVisibleTo(Builder $query, ?User $user, ?string $section = null): void
    {
        if ($user?->hasFullAccess()) {
            return;
        }

        $ids = $user === null ? [] : self::query()->get(['id', 'parent_id', 'group_id'])
            ->filter(fn (Website $website): bool => $user->canSee($website, $section))->modelKeys();

        $query->whereKey($ids);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isLaravel(): bool
    {
        return $this->type === 'laravel';
    }

    public function isNextjs(): bool
    {
        return $this->type === 'nextjs';
    }

    /**
     * The framework's definition (label, group, defaults) from the type catalog.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return SiteTypes::get($this->type);
    }

    public function typeLabel(): string
    {
        return SiteTypes::label($this->type);
    }

    /**
     * php (nginx → PHP-FPM), node (a server under PM2), or static (nginx serves files).
     */
    public function runtime(): string
    {
        return SiteTypes::runtime($this->type);
    }

    public function isPhp(): bool
    {
        return $this->runtime() === SiteTypes::RUNTIME_PHP;
    }

    public function isNode(): bool
    {
        return $this->runtime() === SiteTypes::RUNTIME_NODE;
    }

    /** A Dockerfile site: built and run as a container by host-apply.sh, not by PM2. */
    public function isDocker(): bool
    {
        return $this->type === 'docker';
    }

    public function isStatic(): bool
    {
        return $this->runtime() === SiteTypes::RUNTIME_STATIC;
    }

    /**
     * Whether the site needs Node.js to build or run (everything except PHP and plain HTML).
     */
    public function usesNode(): bool
    {
        return $this->toolchain() === 'node' && ($this->isNode() || ($this->isStatic() && $this->type !== 'static'));
    }

    /** node, or the type's own toolchain: python, go, bun, hugo. */
    public function toolchain(): string
    {
        return SiteTypes::toolchain($this->type);
    }

    public function hasToolchain(): bool
    {
        return $this->toolchain() !== 'node';
    }

    /** The toolchain version: the one saved, else the toolchain's default. */
    public function runtimeVersion(): ?string
    {
        if (! $this->hasToolchain()) {
            return null;
        }

        return filled($this->runtime_version) ? (string) $this->runtime_version : SiteTypes::TOOLCHAINS[$this->toolchain()]['default'];
    }

    /** "Python 3.12", "Go 1.24", or null for PHP and Node.js sites. */
    public function runtimeLabel(): ?string
    {
        return $this->hasToolchain() ? SiteTypes::TOOLCHAINS[$this->toolchain()]['label'].' '.$this->runtimeVersion() : null;
    }

    /**
     * The command line that runs something with the site's tools: its toolchain (with Node.js
     * too), or Node.js alone.
     *
     * @return list<string>
     */
    public function toolCommand(string ...$command): array
    {
        return $this->hasToolchain()
            ? ['bash', base_path('scripts/with-toolchain.sh'), $this->toolchain(), (string) $this->runtimeVersion(), ...$command]
            : ['bash', base_path('scripts/with-node.sh'), (string) ($this->node_version ?: '22'), ...$command];
    }

    /**
     * Only Laravel has Supervisor workers; Node sites have a PM2 file; the rest have none.
     */
    public function hasProcessFile(): bool
    {
        return $this->isLaravel() || $this->isNode();
    }

    public function installCommand(): ?string
    {
        return filled($this->install_command) ? (string) $this->install_command : ($this->hasToolchain() ? ($this->definition()['install'] ?? null) : null);
    }

    /**
     * The build command: the one saved on the site, else the type's default.
     */
    public function buildCommand(): ?string
    {
        return filled($this->build_command) ? (string) $this->build_command : ($this->definition()['build'] ?? null);
    }

    /**
     * The command PM2 runs: the one saved on the site, else the type's default.
     */
    public function startCommand(): ?string
    {
        return filled($this->start_command) ? (string) $this->start_command : ($this->definition()['start'] ?? null);
    }

    /**
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The main website this one is an environment of (development, staging…).
     *
     * @return BelongsTo<Website, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Website::class, 'parent_id');
    }

    /**
     * @return HasMany<Website, $this>
     */
    public function environments(): HasMany
    {
        return $this->hasMany(Website::class, 'parent_id')->orderBy('name');
    }

    /**
     * The name shown for this website's environment: its own, or "production" for a main website.
     */
    public function environmentName(): string
    {
        return $this->environment ?: ($this->parent_id ? 'environment' : 'production');
    }

    /**
     * @return BelongsTo<CloudflareTunnel, $this>
     */
    public function tunnel(): BelongsTo
    {
        return $this->belongsTo(CloudflareTunnel::class, 'cloudflare_tunnel_id');
    }

    /**
     * @return BelongsTo<GithubApp, $this>
     */
    public function githubApp(): BelongsTo
    {
        return $this->belongsTo(GithubApp::class);
    }

    /**
     * The newest deploy, for the status in lists.
     *
     * @return HasOne<Deployment, $this>
     */
    public function latestDeployment(): HasOne
    {
        return $this->hasOne(Deployment::class)->latestOfMany('id');
    }

    /**
     * @return HasMany<Deployment, $this>
     */
    public function deployments(): HasMany
    {
        // Newest first; deploys started in the same second keep their order by id.
        return $this->hasMany(Deployment::class)->latest()->latest('id');
    }

    /**
     * @return HasMany<SiteRequest, $this>
     */
    public function siteRequests(): HasMany
    {
        return $this->hasMany(SiteRequest::class);
    }

    /**
     * @return HasMany<SiteIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(SiteIssue::class);
    }

    /**
     * @return HasMany<UptimeCheck, $this>
     */
    public function uptimeChecks(): HasMany
    {
        return $this->hasMany(UptimeCheck::class);
    }

    /**
     * @return HasMany<Heartbeat, $this>
     */
    public function heartbeats(): HasMany
    {
        return $this->hasMany(Heartbeat::class);
    }

    public function hasActiveDeployment(): bool
    {
        return $this->deployments()->whereIn('status', ['queued', 'running'])->exists();
    }

    /**
     * @param  array{commit_message?: ?string, commit_author?: ?string}  $commit
     */
    public function queueDeployment(string $trigger, ?string $commitSha = null, array $commit = []): ?Deployment
    {
        // A turned-off site keeps its code as it is until it is turned on again.
        if (! $this->enabled || $this->hasActiveDeployment()) {
            return null;
        }

        $deployment = $this->deployments()->create([
            'status' => 'queued',
            'trigger' => $trigger,
            'commit_sha' => $commitSha,
            'branch' => $this->branch,
            'commit_message' => isset($commit['commit_message']) ? mb_substr((string) $commit['commit_message'], 0, 2000) : null,
            'commit_author' => isset($commit['commit_author']) ? mb_substr((string) $commit['commit_author'], 0, 190) : null,
            'log' => '',
        ]);

        RunDeployment::dispatch($deployment->id);

        return $deployment;
    }

    /**
     * Put the code of an earlier deployment live again: a deploy of that commit (install,
     * migrations, restart as usual). The code live now is saved first, so it can be looked at
     * or put back later. The next push deploys the newest commit again.
     */
    public function queueRollback(Deployment $to): ?Deployment
    {
        if (! $to->commit_sha || $to->website_id !== $this->id) {
            return null;
        }

        $first = strtok((string) $to->commit_message, "\n") ?: '';

        $deployment = $this->queueDeployment('rollback', null, [
            'commit_message' => 'Roll back to '.substr($to->commit_sha, 0, 7).($first !== '' ? ': '.$first : ''),
            'commit_author' => $to->commit_author,
        ]);
        $deployment?->update(['target_sha' => $to->commit_sha]);

        return $deployment;
    }

    /** The deployment whose code is live now: the newest one that finished. */
    public function liveDeployment(): ?Deployment
    {
        return $this->deployments()->where('status', 'success')->whereNotNull('commit_sha')->first();
    }

    public function recordWebhook(string $result): void
    {
        $this->forceFill([
            'last_webhook_at' => now(),
            'last_webhook_result' => mb_substr($result, 0, 190),
        ])->save();
    }

    /**
     * Every domain that opens this website: the main one first, then the extra ones.
     *
     * @return list<string>
     */
    public function domains(): array
    {
        return array_values(array_unique(array_filter([$this->domain, ...(array) ($this->aliases ?? [])])));
    }

    /**
     * Domains that only redirect somewhere else (apply.coupons → supercell.apply.coupons).
     *
     * @return list<string>
     */
    public function redirectHosts(?string $via = null): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($rule): ?string => is_array($rule) && isset($rule['from']) && ! str_starts_with((string) $rule['from'], '/') && ($via === null || ($rule['via'] ?? 'tunnel') === $via) ? (string) $rule['from'] : null,
            (array) ($this->redirects ?? []),
        ))));
    }

    /**
     * Every hostname that belongs to this website, whichever way it reaches the server: no other website may take one.
     *
     * @return list<string>
     */
    public function claimedHostnames(): array
    {
        return array_values(array_unique([...$this->domains(), ...$this->redirectHosts()]));
    }

    /**
     * Every hostname that arrives through the Cloudflare tunnel: its domains and the domains that redirect
     * through the tunnel. These need a tunnel route and a DNS record. (Redirects served on the server's
     * own IP, port 80, are not here.)
     *
     * @return list<string>
     */
    public function hostnames(): array
    {
        return array_values(array_unique([...$this->domains(), ...$this->redirectHosts('tunnel')]));
    }

    /**
     * The address the server itself checks the site on: a port site on 127.0.0.1 (a provider's
     * firewall may block its public IP from inside), anything else on its public address.
     */
    public function checkUrl(): ?string
    {
        if ($this->http_port && ! $this->domain) {
            return 'http://127.0.0.1:'.$this->http_port;
        }

        return $this->publicUrl();
    }

    public function publicUrl(): ?string
    {
        if ($this->http_port) {
            $host = $this->domain ?: (ServerAddress::publicIp() ?? '127.0.0.1');

            return 'http://'.$host.':'.$this->http_port;
        }

        if ($this->domain) {
            return ($this->cloudflare_tunnel_id ? 'https' : 'http').'://'.$this->domain;
        }

        return null;
    }

    /**
     * A port for a new website that nothing else uses (other websites, services, or anything
     * listening on the server). The column is kept for the callers; every port field counts.
     */
    public static function nextPort(string $column, int $start): int
    {
        return app(PortAllocator::class)->next($start);
    }
}
