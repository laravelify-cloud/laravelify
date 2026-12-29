<?php

namespace Tests\Feature;

use App\Livewire\Account\Profile;
use App\Livewire\Settings\Telegram as TelegramSettings;
use App\Livewire\Settings\TelegramChats;
use App\Models\Group;
use App\Models\Setting;
use App\Models\TelegramChat;
use App\Models\User;
use App\Models\Website;
use App\Services\Telegram;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramChatsTest extends TestCase
{
    use RefreshDatabase;

    private Website $website;

    private Website $other;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
        $this->website = Website::factory()->create();
        $this->other = Website::factory()->create();

        foreach (['telegram_enabled' => '1', 'telegram_bot_token' => '123456:ABCDEFGHIJKLMNOPQRSTUVWX', 'telegram_chat_id' => '-1001', 'telegram_events' => json_encode(array_keys(Telegram::EVENTS))] as $key => $value) {
            Setting::putValue($key, $value);
        }
    }

    /**
     * @return list<string>
     */
    private function chatsWritten(string $event, ?Website $website): array
    {
        $before = count(Http::recorded());
        app(Telegram::class)->notify($event, 'Hello', [], $website);

        return Http::recorded()->slice($before)->map(fn (array $pair): string => (string) $pair[0]['chat_id'])->values()->all();
    }

    public function test_a_chat_for_one_group_gets_only_its_websites(): void
    {
        TelegramChat::factory()->create(['chat_id' => '-2002', 'all_websites' => false, 'group_ids' => [$this->website->group_id]]);

        $this->assertSame(['-1001', '-2002'], $this->chatsWritten('deploy_failed', $this->website));
        $this->assertSame(['-1001'], $this->chatsWritten('deploy_failed', $this->other));
        $this->assertSame(['-1001'], $this->chatsWritten('disk_high', null));
    }

    public function test_a_chat_gets_only_its_events_and_nothing_while_off(): void
    {
        $chat = TelegramChat::factory()->create(['chat_id' => '-2002', 'events' => ['site_down']]);

        $this->assertSame(['-1001'], $this->chatsWritten('deploy_failed', $this->website));
        $this->assertSame(['-1001', '-2002'], $this->chatsWritten('site_down', $this->website));

        $chat->update(['enabled' => false]);
        $this->assertSame(['-1001'], $this->chatsWritten('site_down', $this->website));
    }

    public function test_someones_own_telegram_follows_their_access(): void
    {
        $member = User::factory()->member(['websites' => [$this->website->id => 'read'], 'sections' => ['deployments' => 'read'], 'server' => true])->create();
        TelegramChat::factory()->create(['user_id' => $member->id, 'chat_id' => '777']);

        $this->assertSame(['-1001', '777'], $this->chatsWritten('deploy_failed', $this->website));
        $this->assertSame(['-1001'], $this->chatsWritten('deploy_failed', $this->other));
        $this->assertSame(['-1001'], $this->chatsWritten('issue_new', $this->website), 'Monitoring was not given.');
        $this->assertSame(['-1001'], $this->chatsWritten('disk_high', null));
    }

    public function test_one_failing_chat_does_not_stop_the_others(): void
    {
        Http::swap(new Factory);
        Http::fake(fn (Request $request) => $request['chat_id'] === '-2002'
            ? Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'])
            : Http::response(['ok' => true]));
        $broken = TelegramChat::factory()->create(['chat_id' => '-2002']);
        TelegramChat::factory()->create(['chat_id' => '-3003']);

        $this->assertSame(['-1001', '-2002', '-3003'], $this->chatsWritten('site_down', $this->website));
        $this->assertStringContainsString('chat not found', $broken->fresh()->last_error);
    }

    public function test_a_chat_with_its_own_bot_does_not_need_the_main_one(): void
    {
        $own = '987654:ZYXWVUTSRQPONMLKJIHGFEDCBA';
        TelegramChat::factory()->create(['chat_id' => '-2002', 'bot_token' => $own]);
        TelegramChat::factory()->create(['chat_id' => '-3003']);
        Setting::putValue('telegram_api_url', 'https://relay.example.com');
        Setting::putValue('telegram_enabled', '0');

        $this->assertSame(['-2002'], $this->chatsWritten('site_down', $this->website));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.telegram.org/bot'.$own.'/sendMessage');
    }

    public function test_the_owner_gives_a_chat_its_own_bot(): void
    {
        Http::swap(new Factory);
        Http::fake(fn (Request $request) => str_contains($request->url(), '987654:')
            ? Http::response(['ok' => true, 'result' => ['username' => 'berberim_bot']])
            : Http::response(['ok' => false, 'description' => 'Unauthorized']));
        $this->actingAs(User::factory()->create(['two_factor_confirmed_at' => now()]));
        $own = '987654:ZYXWVUTSRQPONMLKJIHGFEDCBA';

        $page = Livewire::test(TelegramChats::class)->call('add')
            ->set(['name' => 'Team', 'chatId' => '-100200300', 'allWebsites' => true, 'ownBot' => true])
            ->call('save')->assertHasErrors('botToken')
            ->set('botToken', '111111:ZYXWVUTSRQPONMLKJIHGFEDCBA')
            ->call('save')->assertHasErrors('botToken')
            ->set('botToken', $own)
            ->call('save')->assertHasNoErrors()->assertSee('@berberim_bot');

        $chat = TelegramChat::query()->sole();
        $this->assertSame($own, $chat->bot_token);
        $this->assertStringNotContainsString($own, (string) $chat->getRawOriginal('bot_token'));

        $page->call('edit', $chat->id)->assertSet('botToken', '')->call('save')->assertHasNoErrors();
        $this->assertStringNotContainsString($own, json_encode($page->snapshot).$page->html());
        $this->assertSame($own, $chat->fresh()->bot_token, 'An empty field keeps the saved token.');

        $page->call('edit', $chat->id)->set('ownBot', false)->call('save');
        $this->assertNull($chat->fresh()->bot_token);
    }

    public function test_the_main_chat_gets_only_the_chosen_websites_and_the_server(): void
    {
        $this->actingAs(User::factory()->create(['two_factor_confirmed_at' => now()]));

        Livewire::test(TelegramSettings::class)->assertSet('allWebsites', true)
            ->set('allWebsites', false)
            ->call('save')->assertHasErrors('websiteIds')
            ->set('websiteIds', [(string) $this->website->id])
            ->call('save')->assertHasNoErrors();

        Livewire::test(TelegramSettings::class)->assertSet('allWebsites', false)->assertSet('websiteIds', [$this->website->id]);
        $this->assertSame(['-1001'], $this->chatsWritten('deploy_failed', $this->website));
        $this->assertSame([], $this->chatsWritten('deploy_failed', $this->other));
        $this->assertSame(['-1001'], $this->chatsWritten('disk_high', null));

        Livewire::test(TelegramSettings::class)->set('websiteIds', [])->set('groupIds', [(string) $this->other->group_id])->call('save')->assertHasNoErrors();
        $this->assertSame(['-1001'], $this->chatsWritten('deploy_failed', $this->other));
        $this->assertSame([], $this->chatsWritten('deploy_failed', $this->website));
    }

    public function test_find_chats_uses_the_chats_own_bot_and_leaves_out_old_ones(): void
    {
        $own = '987654:ZYXWVUTSRQPONMLKJIHGFEDCBA';
        $member = fn (int $id, string $title, string $status): array => ['my_chat_member' => ['chat' => ['id' => $id, 'title' => $title, 'type' => 'group'], 'new_chat_member' => ['status' => $status]]];
        Http::swap(new Factory);
        Http::fake([
            '*/bot'.$own.'/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'berberim_bot']]),
            '*/bot'.$own.'/getChat' => Http::response(['ok' => true, 'result' => ['id' => -55, 'title' => 'Saved team', 'type' => 'group']]),
            '*/bot'.$own.'/getUpdates' => Http::response(['ok' => true, 'result' => [
                $member(-1, 'Left group', 'member'), $member(-1, 'Left group', 'left'),
                $member(-2, 'Moved group', 'member'),
                ['message' => ['chat' => ['id' => -2, 'title' => 'Moved group', 'type' => 'group'], 'migrate_to_chat_id' => -1002]],
            ]]),
            '*' => Http::response(['ok' => false, 'description' => 'Unauthorized']),
        ]);
        $this->actingAs(User::factory()->create(['two_factor_confirmed_at' => now()]));
        $chat = TelegramChat::factory()->create(['chat_id' => '-55', 'bot_token' => $own]);

        $page = Livewire::test(TelegramChats::class)->call('edit', $chat->id)->call('detect')->assertSee('/start@berberim_bot');
        $this->assertSame(['-55', '-1002'], array_column($page->get('detected'), 'chat_id'));

        $page->set('ownBot', false)->assertSet('detected', [])->assertSet('detectNote', '');
    }

    public function test_find_chats_explains_a_bot_that_another_app_uses(): void
    {
        Http::swap(new Factory);
        Http::fake([
            '*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'berberim_bot']]),
            '*/getChat' => Http::response(['ok' => true, 'result' => ['id' => -55, 'title' => 'Saved team', 'type' => 'group']]),
            '*/getUpdates' => Http::response(['ok' => false, 'error_code' => 409, 'description' => "Conflict: can't use getUpdates method while webhook is active"], 409),
        ]);
        $this->actingAs(User::factory()->create(['two_factor_confirmed_at' => now()]));

        Livewire::test(TelegramChats::class)->call('add')
            ->set('ownBot', true)->call('detect')->assertHasErrors('botToken')
            ->set(['botToken' => '987654:ZYXWVUTSRQPONMLKJIHGFEDCBA', 'chatId' => '-55'])->call('detect')
            ->assertHasNoErrors()->assertSee('Saved team')->assertSee('Another app already receives');
    }

    public function test_the_owner_adds_a_chat_for_chosen_websites(): void
    {
        $this->actingAs(User::factory()->create([
            'two_factor_secret' => app(TwoFactor::class)->generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]));

        Livewire::test(TelegramChats::class)
            ->call('add')
            ->set(['name' => 'Team', 'chatId' => '-100200300'])
            ->call('save')->assertHasErrors('websiteIds')
            ->set('groupIds', [(string) $this->website->group_id])
            ->call('save')->assertHasNoErrors()
            ->assertSee(Group::query()->find($this->website->group_id)->name);

        $this->assertSame([$this->website->group_id], TelegramChat::query()->sole()->group_ids);
    }

    public function test_a_member_saves_their_own_id_for_their_own_websites_only(): void
    {
        $member = User::factory()->member(['websites' => [$this->website->id => 'read'], 'sections' => ['deployments' => 'read']])->create();
        $this->actingAs($member);

        Livewire::test(Profile::class)
            ->set('chatId', '-100200300')->call('saveTelegram')->assertHasErrors('chatId')
            ->set('chatId', '777')
            ->set('allWebsites', false)
            ->set('websiteIds', [(string) $this->website->id, (string) $this->other->id])
            ->set('events', ['deploy_failed', 'disk_high'])
            ->call('saveTelegram')->assertHasNoErrors();

        $chat = $member->telegramChat()->sole();
        $this->assertSame([$this->website->id], $chat->website_ids);
        $this->assertSame(['deploy_failed'], $chat->events);
    }
}
