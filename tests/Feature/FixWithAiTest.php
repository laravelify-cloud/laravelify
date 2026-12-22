<?php

namespace Tests\Feature;

use App\Jobs\RunAiChatTurn;
use App\Livewire\Ai\Chat;
use App\Livewire\Monitoring\Glitchtip;
use App\Livewire\Websites\Monitoring;
use App\Models\AiChat;
use App\Models\SiteIssue;
use App\Models\User;
use App\Models\Website;
use App\Services\GlitchtipInsights;
use App\Services\TwoFactor;
use App\Support\AgentStream;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class FixWithAiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->actingAs(User::factory()->create(['two_factor_secret' => app(TwoFactor::class)->generateSecret(), 'two_factor_confirmed_at' => now()]));
    }

    public function test_selected_glitchtip_issues_open_the_chat_with_the_model_and_effort_picked(): void
    {
        $this->fakeInsights();

        Livewire::withoutLazyLoading()->test(Glitchtip::class)
            ->assertSee('Fix with AI')
            ->set('selected', ['1', '2'])
            ->set('aiChoice', 'claude:opus')
            ->set('aiEffort', 'high')
            ->call('fixWithAi')
            ->assertRedirect(route('ai.chat'));

        $chat = Livewire::test(Chat::class)
            ->assertCount('attached', 2)
            ->assertSet('model', 'opus')
            ->assertSet('effort', 'high');
        $this->assertStringContainsString('app/Cart.php:12', $chat->get('attached.0.text'));
        // The second issue's stack trace could not be read: it still goes along.
        $this->assertStringContainsString('Second', $chat->get('attached.1.label'));
        $this->assertStringContainsString('the 2 attached issues of Shop, Blog', $chat->get('message'));

        $chat->call('send')->assertSee('High effort');
        $answer = AiChat::query()->sole()->messages->last();
        $this->assertSame(['opus', 'high'], [$answer->model, $answer->effort]);
        Queue::assertPushed(RunAiChatTurn::class);

        Livewire::test(Chat::class)->assertSet('attached', []);
    }

    public function test_one_issue_is_sent_without_selecting_it(): void
    {
        $this->fakeInsights();

        Livewire::withoutLazyLoading()->test(Glitchtip::class)->call('fixWithAi', ['2'])->assertRedirect(route('ai.chat'));

        Livewire::test(Chat::class)->assertCount('attached', 1);
    }

    public function test_nothing_opens_without_issues_with_too_many_or_with_an_unknown_model(): void
    {
        $this->fakeInsights();
        $page = Livewire::withoutLazyLoading()->test(Glitchtip::class);

        $page->call('fixWithAi')->assertNoRedirect();
        $page->call('fixWithAi', array_map('strval', range(1, 11)))->assertNoRedirect();
        $page->set('aiChoice', 'claude:nope')->call('fixWithAi', ['1'])->assertNoRedirect();
    }

    public function test_laravel_issues_of_a_website_are_sent_but_not_those_of_another(): void
    {
        $website = Website::factory()->create(['name' => 'Shop']);
        $issue = SiteIssue::factory()->create(['website_id' => $website->id, 'trace' => '#0 app/Cart.php(12)']);
        $foreign = SiteIssue::factory()->create();

        Livewire::withoutLazyLoading()->test(Monitoring::class, ['website' => $website])
            ->call('setView', 'issues')
            ->assertSee('Fix with AI')
            ->call('fixWithAi', [$issue->id, $foreign->id])
            ->assertRedirect(route('ai.chat'));

        $chat = Livewire::test(Chat::class)->assertCount('attached', 1);
        $this->assertStringContainsString('#0 app/Cart.php(12)', $chat->get('attached.0.text'));
    }

    public function test_the_model_that_answers_is_read_from_the_stream(): void
    {
        $this->assertContains(['model', 'claude-opus-5-6'], AgentStream::parse('claude', '{"type":"system","subtype":"init","session_id":"s","model":"claude-opus-5-6"}'));
    }

    private function fakeInsights(): void
    {
        $row = fn (string $id, string $title, string $website): array => [
            'id' => $id, 'short_id' => 'X-'.$id, 'title' => $title, 'type' => '', 'culprit' => '', 'level' => 'error', 'status' => 'unresolved',
            'count' => 3, 'users' => 1, 'first_seen' => now()->toIso8601String(), 'last_seen' => now()->toIso8601String(), 'website' => $website, 'trend' => [],
        ];
        $insights = $this->mock(GlitchtipInsights::class);
        $insights->shouldReceive('available')->andReturn(true);
        $insights->shouldReceive('projects')->andReturn([]);
        $insights->shouldReceive('issues')->andReturn(['rows' => [$row('1', 'First', 'Shop'), $row('2', 'Second', 'Blog')], 'next' => null, 'previous' => null, 'total' => 2]);
        $insights->shouldReceive('latestEvent')->with('1')->andReturn([
            'id' => 'e', 'type' => 'RuntimeException', 'message' => 'Cart is empty', 'date' => null, 'request' => null, 'tags' => [],
            'frames' => [['file' => 'app/Cart.php', 'function' => 'show', 'line' => 12, 'in_app' => true, 'context' => []]],
        ]);
        $insights->shouldReceive('latestEvent')->with('2')->andThrow(new RuntimeException('gone'));
    }
}
