<?php

namespace Tests\Feature;

use App\Livewire\Settings\General;
use App\Livewire\Websites\Monitoring;
use App\Models\IpBlock;
use App\Models\IpReputation;
use App\Models\Setting;
use App\Models\SiteRequest;
use App\Models\User;
use App\Models\Website;
use App\Services\AbuseIpdb;
use App\Services\AutoBlocker;
use App\Services\HostWriter;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class AutoBlockerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['laravelify.host_commands' => false]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        Setting::putValue('telegram_enabled', '1');
        Setting::putValue('telegram_bot_token', '123456789:AAHfakeTokenForTests_abcdefghij');
        Setting::putValue('telegram_chat_id', '-100123');
        Setting::putValue('telegram_events', json_encode(['ip_blocked']));
    }

    public function test_scanners_are_blocked_and_listed_in_one_telegram_message(): void
    {
        $website = $this->website(['blocked_ips' => '198.51.100.1']);
        $this->probes($website, '203.0.113.5', 5, ['country' => 'DE']);
        $this->probes($website, '203.0.113.6', 7);
        $this->probes($website, '203.0.113.7', 4);

        app(AutoBlocker::class)->run($website);
        app(AutoBlocker::class)->run($website);

        $this->assertSame("198.51.100.1\n203.0.113.6\n203.0.113.5", $website->fresh()->blocked_ips);
        $this->assertSame(5, IpBlock::query()->where('ip', '203.0.113.5')->sole()->requests);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request['text'], 'Blocked 2 suspicious IPs')
            && str_contains($request['text'], '<code>203.0.113.5</code> (DE) · 5 requests')
            && str_contains($request['text'], '203.0.113.6')
            && ! str_contains($request['text'], '203.0.113.7'));
    }

    public function test_nothing_is_blocked_while_it_is_off(): void
    {
        $website = $this->website(['auto_block_after' => null]);
        $this->probes($website, '203.0.113.5', 50);

        $this->assertSame([], app(AutoBlocker::class)->run($website));
        $this->assertNull($website->fresh()->blocked_ips);
    }

    public function test_the_server_cloudflare_blocked_ranges_and_signed_in_people_are_never_blocked(): void
    {
        config(['session.driver' => 'database']);
        $website = $this->website(['blocked_ips' => '198.51.100.0/24']);
        DB::table('sessions')->insert(['id' => 'a', 'user_id' => User::factory()->create()->id, 'ip_address' => '203.0.113.9', 'payload' => '', 'last_activity' => time()]);

        foreach (['127.0.0.1', '10.0.0.4', '172.68.10.1', '2606:4700::1', '198.51.100.20', '203.0.113.9'] as $ip) {
            $this->probes($website, $ip, 9);
        }

        $this->assertSame([], app(AutoBlocker::class)->run($website));
        Http::assertNothingSent();
    }

    public function test_probes_for_files_the_site_answers_and_old_requests_do_not_count(): void
    {
        $website = $this->website();
        $this->probes($website, '203.0.113.5', 9, ['status' => 200]);
        $this->probes($website, '203.0.113.6', 9, ['at' => now()->subDays(8)]);
        SiteRequest::factory()->count(5)->threat()->create(['website_id' => $website->id, 'ip' => '203.0.113.7', 'status' => 200, 'at' => now()]);

        app(AutoBlocker::class)->run($website);

        $this->assertSame('203.0.113.7', $website->fresh()->blocked_ips);
    }

    public function test_an_ip_nginx_did_not_take_is_not_reported_as_blocked(): void
    {
        $website = $this->website();
        $this->probes($website, '203.0.113.5', 9);
        $this->mock(HostWriter::class)->shouldReceive('writeNginx')->once()->andThrow(new RuntimeException('nginx: test failed'));

        try {
            app(AutoBlocker::class)->run($website);
            $this->fail('The nginx error was hidden.');
        } catch (RuntimeException $exception) {
            $this->assertSame('nginx: test failed', $exception->getMessage());
        }

        $this->assertNull($website->fresh()->blocked_ips);
        $this->assertSame(0, IpBlock::query()->count());
        Http::assertNothingSent();
        // Paused, so a broken nginx is not applied every minute.
        $this->assertSame([], app(AutoBlocker::class)->run($website));
    }

    public function test_it_is_turned_on_in_the_security_view_and_an_unblocked_ip_stays_unblocked(): void
    {
        $this->actingAs(User::factory()->create(['two_factor_secret' => app(TwoFactor::class)->generateSecret(), 'two_factor_confirmed_at' => now()]));
        $website = $this->website(['auto_block_after' => null]);
        $other = $this->website(['auto_block_after' => null]);
        $this->probes($website, '203.0.113.5', 9);

        $component = Livewire::withoutLazyLoading()->test(Monitoring::class, ['website' => $website])
            ->call('setView', 'security')
            ->set('auto_block_after', '7')
            ->assertSee('Block automatically');
        $this->assertNull($website->fresh()->auto_block_after);

        $component->set('auto_block_after', '5');
        $this->assertSame([5, null], [$website->fresh()->auto_block_after, $other->fresh()->auto_block_after]);

        $component->call('autoBlockEverywhere');
        $this->assertSame(5, $other->fresh()->auto_block_after);

        app(AutoBlocker::class)->run($website->fresh());
        $this->assertSame('203.0.113.5', $website->fresh()->blocked_ips);

        Livewire::withoutLazyLoading()->test(Monitoring::class, ['website' => $website->fresh()])->call('unblockIp', '203.0.113.5');
        app(AutoBlocker::class)->run($website->fresh());
        $this->assertNull($website->fresh()->blocked_ips);
    }

    public function test_an_ip_blacklisted_on_abuseipdb_is_blocked_at_its_first_suspicious_request(): void
    {
        Setting::putValue(AbuseIpdb::SETTING, 'testkey');
        Http::fake(['api.abuseipdb.com/*' => fn (Request $request) => Http::response(['data' => ['abuseConfidenceScore' => $request['ipAddress'] === '203.0.113.5' ? 75 : 74, 'totalReports' => 40, 'isp' => 'Bad Host']])]);
        $website = $this->website();
        $this->probes($website, '203.0.113.5', 1);
        $this->probes($website, '203.0.113.6', 1);
        SiteRequest::factory()->create(['website_id' => $website->id, 'ip' => '203.0.113.8']);

        app(AutoBlocker::class)->run($website);
        app(AutoBlocker::class)->run($website);

        $this->assertSame('203.0.113.5', $website->fresh()->blocked_ips);
        Http::assertSent(fn (Request $request): bool => str_contains((string) ($request['text'] ?? ''), '1 request · Scanner probe · AbuseIPDB 75%'));
        // One check for each suspicious IP (kept for the second run), one message, none for a normal visitor.
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Key', 'testkey') && $request['ipAddress'] === '203.0.113.6');
    }

    public function test_the_request_count_still_blocks_when_abuseipdb_is_over_its_limit(): void
    {
        Setting::putValue(AbuseIpdb::SETTING, 'testkey');
        Http::fake(['api.abuseipdb.com/*' => Http::response(['errors' => []], 429, ['Retry-After' => '3600'])]);
        $website = $this->website();
        $this->probes($website, '203.0.113.5', 5);
        $this->probes($website, '203.0.113.6', 1);

        app(AutoBlocker::class)->run($website);

        $this->assertSame('203.0.113.5', $website->fresh()->blocked_ips);
        $this->assertStringContainsString('used up', (string) app(AbuseIpdb::class)->problem());
        // It stopped asking after the first refusal: one check and one message.
        Http::assertSentCount(2);
        $this->travel(61)->minutes();
        $this->assertNull(app(AbuseIpdb::class)->problem());
    }

    public function test_an_abuseipdb_key_is_saved_only_when_it_works_and_the_security_view_shows_scores(): void
    {
        $this->actingAs(User::factory()->create(['two_factor_secret' => app(TwoFactor::class)->generateSecret(), 'two_factor_confirmed_at' => now()]));
        Http::fake(['api.abuseipdb.com/*' => fn (Request $request) => $request->hasHeader('Key', 'goodkey')
            ? Http::response(['data' => ['abuseConfidenceScore' => 92, 'totalReports' => 7]])
            : Http::response(['errors' => []], 401)]);

        Livewire::test(General::class)->set('abuseipdb_key', 'badkey')->call('saveAbuseIpdb')->assertHasErrors('abuseipdb_key');
        $this->assertFalse(app(AbuseIpdb::class)->configured());

        Livewire::test(General::class)->set('abuseipdb_key', 'goodkey')->call('saveAbuseIpdb')->assertHasNoErrors()->assertSet('abuseipdb_key', '')->assertDontSee('goodkey');
        $this->assertSame('goodkey', Setting::getValue(AbuseIpdb::SETTING));

        $website = $this->website();
        $this->probes($website, '8.8.8.8', 1);
        $component = Livewire::withoutLazyLoading()->test(Monitoring::class, ['website' => $website])->call('setView', 'security')->call('checkIp', '8.8.8.8')->assertSee('92%');
        $component->call('checkIp', '10.0.0.1');
        $this->assertSame(['8.8.8.8'], IpReputation::query()->pluck('ip')->all());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function website(array $attributes = []): Website
    {
        return Website::factory()->create(['auto_block_after' => 5, 'nginx_config' => "server {\n    listen 80;\n    server_name app.test;\n}\n", ...$attributes])->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function probes(Website $website, string $ip, int $count, array $attributes = []): void
    {
        SiteRequest::factory()->count($count)->threat('scanner', 40)->create(['website_id' => $website->id, 'ip' => $ip, 'at' => now(), ...$attributes]);
    }
}
