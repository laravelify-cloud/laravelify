<?php

namespace App\Livewire\Concerns;

use App\Models\AiChat;
use App\Services\AiAssistant;
use App\Services\IssueFixer;
use Illuminate\Support\Facades\Auth;

/**
 * Selected issues, and the agent, model, and effort they are sent to the AI chat with
 * (resources/views/components/ai-fix-bar.blade.php).
 */
trait FixesWithAi
{
    /** @var list<string> */
    public array $selected = [];

    /** "agent:model" */
    public string $aiChoice = 'claude:default';

    /** Claude's effort, '' for its own default. */
    public string $aiEffort = '';

    /** Starts with what this person used last. */
    public function mountFixesWithAi(): void
    {
        $chat = AiChat::query()->where('user_id', Auth::id())->latest('id')->first(['agent', 'model', 'effort']);

        if ($chat && isset(AiAssistant::AGENTS[$chat->agent]['models'][(string) $chat->model])) {
            $this->aiChoice = $chat->agent.':'.$chat->model;
            $this->aiEffort = (string) $chat->effort;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $attachments
     * @param  list<string>  $websites
     */
    protected function openFixChat(array $attachments, array $websites): void
    {
        [$agent, $model] = array_pad(explode(':', $this->aiChoice, 2), 2, '');

        if ($attachments === []) {
            $this->toast('Those issues are no longer here. Refresh and pick them again.', 'warning');

            return;
        }

        if (! isset(AiAssistant::AGENTS[$agent]['models'][$model])) {
            $this->toast('Pick an AI model first.', 'warning');

            return;
        }

        $fixer = app(IssueFixer::class);
        $effort = isset(AiAssistant::AGENTS[$agent]['efforts'][$this->aiEffort]) ? $this->aiEffort : '';
        $fixer->draft((int) Auth::id(), $attachments, $fixer->message($websites, count($attachments)), $agent, $model, $effort);
        $this->redirectRoute('ai.chat', navigate: true);
    }

    /**
     * @param  list<string|int>  $ids
     * @return list<string>|null Null (with a message) when there are none or too many.
     */
    protected function issuesToFix(array $ids): ?array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));

        if ($ids === [] || count($ids) > IssueFixer::LIMIT) {
            $this->toast($ids === [] ? 'Select an issue first.' : 'Select up to '.IssueFixer::LIMIT.' issues at a time.', 'warning');

            return null;
        }

        return $ids;
    }
}
