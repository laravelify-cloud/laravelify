<?php

namespace App\Services;

use App\Models\IpReputation;
use App\Models\Setting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Looks IPs up on AbuseIPDB (https://docs.abuseipdb.com), a shared list of addresses reported for
 * abuse. Answers are kept for a day: the free plan allows 1,000 checks a day.
 */
class AbuseIpdb
{
    public const SETTING = 'abuseipdb_key';

    /** From this confidence score (0 to 100) an IP counts as blacklisted. */
    public const BLOCK_SCORE = 75;

    private const URL = 'https://api.abuseipdb.com/api/v2/check';

    private const PAUSE = 'abuseipdb:pause';

    public function configured(): bool
    {
        return filled(Setting::getValue(self::SETTING));
    }

    /** Why checks are paused (the day's limit, a refused key), or null while they work. */
    public function problem(): ?string
    {
        return Cache::get(self::PAUSE);
    }

    /**
     * Save a key once AbuseIPDB takes it.
     *
     * @throws RuntimeException
     */
    public function connect(string $key): void
    {
        $response = $this->request($key, '127.0.0.1');

        // Over the day's limit is still a good key.
        if ($response->failed() && $response->status() !== 429) {
            throw new RuntimeException($this->reason($response));
        }

        Setting::putValue(self::SETTING, $key);
        Cache::forget(self::PAUSE);
    }

    public function disconnect(): void
    {
        Setting::query()->where('key', self::SETTING)->delete();
        Cache::forget(self::PAUSE);
    }

    /**
     * What AbuseIPDB knows about an IP, from the last day or asked now. Null when it cannot be
     * asked; problem() says why.
     */
    public function check(string $ip): ?IpReputation
    {
        $known = IpReputation::query()->where('ip', $ip)->first();

        if ($known?->checked_at->isAfter(now()->subDay())) {
            return $known;
        }

        if (! $this->configured() || $this->problem() !== null) {
            return null;
        }

        try {
            $response = $this->request((string) Setting::getValue(self::SETTING), $ip);
        } catch (Throwable) {
            Cache::put(self::PAUSE, 'AbuseIPDB could not be reached. Trying again in a few minutes.', now()->addMinutes(10));

            return null;
        }

        if ($response->failed() || ! is_numeric($response->json('data.abuseConfidenceScore'))) {
            // One address it does not take says nothing about the next.
            if ($response->status() !== 422) {
                $seconds = $response->status() === 429 ? min(86400, max(60, (int) $response->header('Retry-After'))) : 1800;
                Cache::put(self::PAUSE, $this->reason($response), now()->addSeconds($seconds));
            }

            return null;
        }

        return IpReputation::query()->updateOrCreate(['ip' => $ip], [
            'score' => max(0, min(100, (int) $response->json('data.abuseConfidenceScore'))),
            'reports' => (int) $response->json('data.totalReports'),
            'isp' => mb_substr((string) $response->json('data.isp'), 0, 190) ?: null,
            'checked_at' => now(),
        ]);
    }

    private function request(string $key, string $ip): Response
    {
        return Http::withHeaders(['Key' => $key])->acceptJson()->connectTimeout(4)->timeout(6)
            ->get(self::URL, ['ipAddress' => $ip, 'maxAgeInDays' => 90]);
    }

    private function reason(Response $response): string
    {
        return match ($response->status()) {
            401, 403 => 'AbuseIPDB does not accept this API key.',
            429 => 'The day\'s AbuseIPDB checks are used up. They start again at midnight UTC.',
            default => 'AbuseIPDB answered with an error ('.$response->status().').',
        };
    }
}
