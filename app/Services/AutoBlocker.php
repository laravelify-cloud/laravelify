<?php

namespace App\Services;

use App\Models\IpBlock;
use App\Models\IpReputation;
use App\Models\SiteRequest;
use App\Models\Website;
use App\Support\ServerAddress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;
use Throwable;

/**
 * Blocks the IPs that keep sending suspicious requests to a website (its nginx answers them with
 * 403) and says so on Telegram. With an AbuseIPDB key, an IP blacklisted there is blocked at its
 * first suspicious request. Off until it is turned on for the website.
 */
class AutoBlocker
{
    /** The choices of the Security view: suspicious requests before an IP is blocked. */
    public const CHOICES = [3, 5, 10, 25];

    /** Days of requests an IP is judged by, so slow scanners count too. */
    public const DAYS = 7;

    /** IPs blocked in one run (a minute), and in all on one website. */
    private const PER_RUN = 50;

    private const MOST = 2000;

    private const LISTED = 15;

    /** IPs asked about at AbuseIPDB in one run. */
    private const LOOKUPS = 10;

    /**
     * Never blocked: this server, private networks, and Cloudflare (behind its proxy without a
     * tunnel its address stands for every visitor). https://www.cloudflare.com/ips
     */
    private const NEVER = [
        '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '169.254.0.0/16', '100.64.0.0/10', '::1/128', 'fc00::/7', 'fe80::/10',
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20',
        '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public function __construct(private HostWriter $host, private Telegram $telegram, private AbuseIpdb $abuse) {}

    /**
     * @return list<string> What was done, for the command's output.
     */
    public function run(Website $website): array
    {
        if (! $website->auto_block_after || ! $website->enabled || Cache::has($this->pauseKey($website))) {
            return [];
        }

        // The list may have been changed since the caller loaded the website.
        $website->refresh();
        $blocked = SiteSecurity::parseIps((string) $website->blocked_ips);
        $room = min(self::PER_RUN, self::MOST - count($blocked));

        if ($room <= 0) {
            return [];
        }

        $released = IpBlock::query()->where('website_id', $website->id)->whereNotNull('released_at')->pluck('ip')->all();
        $never = [...self::NEVER, ...$blocked, ...$released, ...$this->ownAddresses()];
        $attackers = $this->attackers($website)
            ->filter(fn (SiteRequest $attacker): bool => filter_var($attacker->ip, FILTER_VALIDATE_IP) !== false && ! IpUtils::checkIp($attacker->ip, $never));
        $reputations = $this->reputations($attackers);
        $attackers = $attackers
            ->filter(fn (SiteRequest $attacker): bool => (int) $attacker->hits >= $website->auto_block_after || $reputations->get($attacker->ip)?->isAbusive())
            ->take($room)
            ->values();

        if ($attackers->isEmpty()) {
            return [];
        }

        $before = $website->blocked_ips;
        $website->update(['blocked_ips' => implode("\n", [...$blocked, ...$attackers->pluck('ip')])]);

        try {
            $this->host->writeNginx($website);
        } catch (Throwable $exception) {
            // Not blocked, so not listed as blocked: tried again later.
            $website->update(['blocked_ips' => $before]);
            Cache::put($this->pauseKey($website), true, now()->addMinutes(10));

            throw $exception;
        }

        $threats = $this->threats($website, $attackers);

        foreach ($attackers as $attacker) {
            IpBlock::query()->updateOrCreate(['website_id' => $website->id, 'ip' => $attacker->ip], [
                'country' => $attacker->country,
                'requests' => (int) $attacker->hits,
                'threats' => $threats[$attacker->ip] ?? null,
                'blocked_at' => now(),
            ]);
        }

        $this->notify($website, $attackers, $threats, $reputations);

        return $attackers->map(fn (SiteRequest $attacker): string => $website->name.': blocked '.$attacker->ip)->all();
    }

    /**
     * A person unblocked these IPs: they are not blocked by themselves again.
     *
     * @param  list<string>  $ips
     */
    public function release(Website $website, array $ips): void
    {
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                IpBlock::query()->updateOrCreate(['website_id' => $website->id, 'ip' => $ip], ['released_at' => now()]);
            }
        }
    }

    /**
     * Probes for files like wp-login.php count only when the site does not have them: on a site
     * that answers them, they are its visitors.
     *
     * @return Collection<int, SiteRequest>
     */
    private function attackers(Website $website): Collection
    {
        return SiteRequest::query()
            ->where('website_id', $website->id)
            ->where('at', '>=', now()->subDays(self::DAYS))
            ->where(fn (Builder $query) => $query
                ->where('risk', '>=', 65)
                ->orWhere(fn (Builder $probe) => $probe->where('risk', '>=', 40)->where('status', '>=', 400)))
            ->selectRaw('ip, count(*) as hits, max(risk) as risk, max(country) as country')
            ->groupBy('ip')
            ->when(! $this->abuse->configured(), fn (Builder $query) => $query->havingRaw('count(*) >= ?', [(int) $website->auto_block_after]))
            ->orderByDesc('risk')
            ->orderByDesc('hits')
            ->get();
    }

    /**
     * What AbuseIPDB says about these IPs: every answer it gave in the last day, and a few new
     * ones each run.
     *
     * @param  Collection<int, SiteRequest>  $attackers
     * @return Collection<string, IpReputation>
     */
    private function reputations(Collection $attackers): Collection
    {
        if (! $this->abuse->configured()) {
            return collect();
        }

        $known = IpReputation::query()->where('checked_at', '>', now()->subDay())->whereIn('ip', $attackers->pluck('ip'))->get()->keyBy('ip');

        foreach ($attackers->pluck('ip')->diff($known->keys())->take(self::LOOKUPS) as $ip) {
            $reputation = $this->abuse->check($ip);

            if ($reputation) {
                $known->put($ip, $reputation);
            } elseif ($this->abuse->problem() !== null) {
                break;
            }
        }

        return $known;
    }

    /**
     * @param  Collection<int, SiteRequest>  $attackers
     * @return array<string, string>
     */
    private function threats(Website $website, Collection $attackers): array
    {
        return SiteRequest::query()
            ->where('website_id', $website->id)
            ->where('at', '>=', now()->subDays(self::DAYS))
            ->whereIn('ip', $attackers->pluck('ip'))
            ->whereNotNull('threat')
            ->distinct()
            ->get(['ip', 'threat'])
            ->groupBy('ip')
            ->map(fn (Collection $rows): string => $rows->flatMap(fn (SiteRequest $row): array => explode(',', (string) $row->threat))->unique()->implode(','))
            ->all();
    }

    /**
     * This server, and everyone signed in to the panel.
     *
     * @return list<string>
     */
    private function ownAddresses(): array
    {
        $addresses = [ServerAddress::publicIp()];

        if (config('session.driver') === 'database') {
            $addresses = [...$addresses, ...DB::table(config('session.table', 'sessions'))->whereNotNull('user_id')->distinct()->pluck('ip_address')->all()];
        }

        return array_values(array_filter($addresses, fn (mixed $address): bool => filter_var($address, FILTER_VALIDATE_IP) !== false));
    }

    /**
     * @param  Collection<int, SiteRequest>  $attackers
     * @param  array<string, string>  $threats
     * @param  Collection<string, IpReputation>  $reputations
     */
    private function notify(Website $website, Collection $attackers, array $threats, Collection $reputations): void
    {
        $count = $attackers->count();
        $lines = $attackers->take(self::LISTED)->map(fn (SiteRequest $attacker): string => '• <code>'.Telegram::escape($attacker->ip).'</code>'
            .($attacker->country ? ' ('.Telegram::escape($attacker->country).')' : '')
            .' · '.number_format((int) $attacker->hits).((int) $attacker->hits === 1 ? ' request' : ' requests').' · '.Telegram::escape(ThreatDetector::label($threats[$attacker->ip] ?? ''))
            .($reputations->has($attacker->ip) ? ' · AbuseIPDB '.$reputations->get($attacker->ip)->score.'%' : ''));

        if ($count > self::LISTED) {
            $lines->push('• and '.($count - self::LISTED).' more');
        }

        $html = '⛔ Laravelify: Blocked '.$count.' suspicious '.($count === 1 ? 'IP' : 'IPs').' on <b>'.Telegram::escape($website->name).'</b>'."\n\n"
            .$lines->implode("\n")."\n\n"
            .'They now get a 403 on this website. Unblock one in Monitoring → Security.';

        $this->telegram->notify('ip_blocked', $html, [
            ['text' => 'Open security', 'url' => route('websites.show', ['website' => $website, 'tab' => 'monitoring', 'view' => 'security'])],
        ], $website);
    }

    private function pauseKey(Website $website): string
    {
        return 'auto-block:failed:'.$website->id;
    }
}
