<?php

namespace App\Livewire;

use App\Models\CloudflareTunnel;
use App\Models\Deployment;
use App\Models\Group;
use App\Models\ServerSample;
use App\Models\Website;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

class Dashboard extends PanelComponent
{
    public function render(): View
    {
        $user = auth()->user();
        $full = $user->hasFullAccess();
        $groupCount = Group::query()->visibleTo($user)->count();
        $websiteCount = Website::query()->visibleTo($user)->count();
        $tunnelCount = $full ? CloudflareTunnel::query()->count() : 0;

        return view('livewire.dashboard', [
            'full' => $full,
            'groupCount' => $groupCount,
            'websiteCount' => $websiteCount,
            'tunnelCount' => $tunnelCount,
            'liveWebsiteCount' => Website::query()->visibleTo($user)->where('enabled', true)->count(),
            'week' => $this->deploymentWeek(),
            'server' => ! $user->canSeeServer() ? null : ServerSample::query()->where('at', '>=', now()->subMinutes(15))->latest('at')->first(),
            'onboarding' => ! $full ? [] : $this->onboardingSteps($groupCount, $websiteCount, $tunnelCount),
            'firstGroup' => Group::query()->visibleTo($user)->oldest('id')->first(),
            'deployments' => $this->deployments()->with('website')->latest()->limit(8)->get(),
        ])->layout('layouts.app')->title('Dashboard');
    }

    /**
     * Deployments this account may see: all of them, or those of its websites.
     *
     * @return Builder<Deployment>
     */
    private function deployments(): Builder
    {
        $user = auth()->user();

        return $user->hasFullAccess()
            ? Deployment::query()
            : Deployment::query()->whereIn('website_id', Website::query()->visibleTo($user, 'deployments')->select('id'));
    }

    /**
     * Deploys of the last seven days: how many ran, how many finished well, and how many failed.
     *
     * @return array{total: int, success: int, failed: int, rate: int|null}
     */
    protected function deploymentWeek(): array
    {
        $counts = $this->deployments()
            ->where('created_at', '>=', now()->subDays(7))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $success = (int) ($counts['success'] ?? 0);
        $failed = (int) ($counts['failed'] ?? 0);

        return [
            'total' => (int) $counts->sum(),
            'success' => $success,
            'failed' => $failed,
            'rate' => $success + $failed > 0 ? (int) round($success / ($success + $failed) * 100) : null,
        ];
    }

    /**
     * The first steps of a new panel, in order. Empty once every step is done.
     *
     * @return list<array{title: string, text: string, done: bool}>
     */
    protected function onboardingSteps(int $groupCount, int $websiteCount, int $tunnelCount): array
    {
        $steps = [
            ['title' => 'Create a group', 'text' => 'A group holds the websites of one product or client.', 'done' => $groupCount > 0],
            ['title' => 'Add a website', 'text' => 'Pick a repository and a framework; the panel sets up the rest.', 'done' => $websiteCount > 0],
            ['title' => 'Deploy it', 'text' => 'The first build runs, then every push can deploy on its own.', 'done' => Deployment::query()->where('status', 'success')->exists()],
            ['title' => 'Put it online', 'text' => 'A Cloudflare tunnel serves your domains without opening ports.', 'done' => $tunnelCount > 0],
        ];

        return collect($steps)->every(fn (array $step): bool => $step['done']) ? [] : $steps;
    }
}
