<?php

namespace App\Services;

use App\Models\SiteIssue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Fix with AI": issues written out for the AI chat, and the message that asks to fix them. The
 * draft waits for the chat page, which opens with it ready to send.
 */
class IssueFixer
{
    /** Issues in one chat. */
    public const LIMIT = 10;

    /** Together they are one argument of the agent's command (Linux allows 128 KB). */
    private const TEXT_LIMIT = 9000;

    /**
     * @param  array<string, mixed>|null  $issue
     * @param  array<string, mixed>|null  $event
     * @return array{kind: string, label: string, text: string}
     */
    public function fromGlitchtip(?string $website, ?array $issue, ?array $event): array
    {
        return [
            'kind' => 'issue',
            'label' => ($website ?: 'Issue').' · '.Str::limit((string) ($issue['title'] ?? $event['type'] ?? 'Error'), 48),
            'text' => $this->trim(self::glitchtipText($website, $issue, $event)),
        ];
    }

    /**
     * @return array{kind: string, label: string, text: string}
     */
    public function fromLog(SiteIssue $issue): array
    {
        $website = (string) $issue->website?->name;
        $lines = array_filter([
            'Laravel error of '.$website,
            ($issue->exception ?: $issue->level).': '.$issue->message,
            $issue->file ? 'Where: '.$issue->file.':'.$issue->line : null,
            'Seen: '.$issue->occurrences.' times, last '.$issue->last_seen_at?->toIso8601String(),
            $issue->trace ? "Stack trace:\n".$issue->trace : null,
        ]);

        return ['kind' => 'issue', 'label' => $website.' · '.Str::limit($issue->title(), 48), 'text' => $this->trim(implode("\n", $lines))];
    }

    /**
     * What the agent is asked to do.
     *
     * @param  list<string>  $websites
     */
    public function message(array $websites, int $count): string
    {
        $sites = implode(', ', array_unique(array_filter($websites)));

        return 'Fix '.($count === 1 ? 'the attached issue' : 'the '.$count.' attached issues').($sites !== '' ? ' of '.$sites : '').'. For each one: find the cause in the code (list-issues, read-file), '
            .'fix it in the repository with commit-files (one commit per website, clear message), then follow the deploy (get-deployment) and check the site (check-website). '
            .'Issues with the same cause need one fix. Skip anything that needs a decision from me and ask. At the end, tell me what you changed and why.';
    }

    /**
     * @param  list<array<string, mixed>>  $attachments
     */
    public function draft(int $userId, array $attachments, string $message, string $agent, string $model, string $effort): void
    {
        Cache::put(self::key($userId), compact('attachments', 'message', 'agent', 'model', 'effort'), now()->addMinutes(10));
    }

    /**
     * The waiting draft, once.
     *
     * @return array{attachments: list<array<string, mixed>>, message: string, agent: string, model: string, effort: string}|null
     */
    public function takeDraft(int $userId): ?array
    {
        return Cache::pull(self::key($userId));
    }

    /**
     * An issue as text for the agent.
     *
     * @param  array<string, mixed>|null  $issue
     * @param  array<string, mixed>|null  $event
     */
    public static function glitchtipText(?string $website, ?array $issue, ?array $event): string
    {
        $lines = ['GlitchTip issue'.($website ? ' of '.$website : '').($issue ? ' '.$issue['short_id'] : '')];

        if ($issue) {
            $lines[] = $issue['title'];
            $lines[] = 'Where: '.$issue['culprit'].' · '.$issue['count'].' events, '.$issue['users'].' users · level '.$issue['level'];
        }

        if ($event) {
            $lines[] = 'Message: '.$event['message'];

            if ($event['request']) {
                $lines[] = 'Request: '.$event['request']['method'].' '.$event['request']['url'];
            }

            foreach (array_slice($event['frames'], 0, 10) as $frame) {
                $lines[] = '  at '.$frame['file'].($frame['line'] ? ':'.$frame['line'] : '').($frame['function'] ? ' in '.$frame['function'] : '').($frame['in_app'] ? ' (app code)' : '');

                if ($frame['in_app']) {
                    foreach ($frame['context'] as $code) {
                        $lines[] = '      '.$code['number'].($code['number'] === $frame['line'] ? ' > ' : '   ').$code['code'];
                    }
                }
            }
        }

        return implode("\n", $lines);
    }

    private function trim(string $text): string
    {
        return mb_strcut($text, 0, self::TEXT_LIMIT);
    }

    private static function key(int $userId): string
    {
        return 'ai-chat:draft:'.$userId;
    }
}
