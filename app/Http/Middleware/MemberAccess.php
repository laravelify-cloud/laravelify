<?php

namespace App\Http\Middleware;

use App\Models\Deployment;
use App\Models\Group;
use App\Models\PanelTask;
use App\Models\User;
use App\Models\Website;
use App\Services\MemberGuard;
use App\Services\TerminalSessions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Which addresses an invited account may open. Anything not listed is refused; what it may do on
 * a page is checked by MemberGuard.
 */
class MemberAccess
{
    /** The server-wide tools, and the page that lists the account's own websites for each. */
    private const TOOLS = ['files.index' => 'files', 'terminal.index' => 'terminal', 'database.index' => 'database'];

    public function __construct(private TerminalSessions $terminals) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Livewire's own address is checked per component, and hooks have their own secrets.
        if (! $user instanceof User || $user->hasFullAccess() || $request->is('livewire*', 'hooks/*', 'up')) {
            return $next($request);
        }

        $name = (string) $request->route()?->getName();

        if (isset(self::TOOLS[$name])) {
            return redirect()->route('my-websites', self::TOOLS[$name]);
        }

        abort_unless($this->allowed($request, $user, $name), 403, 'Your access does not include this page. Ask the owner of the panel.');

        return $next($request);
    }

    private function allowed(Request $request, User $user, string $name): bool
    {
        $website = $request->route('website');
        $sees = fn (?string $section = null): bool => $website instanceof Website && $user->canSee($website, $section);

        return match ($name) {
            'dashboard', 'logout', 'setup.two-factor', 'login', 'invite', 'cloud-login', 'cloud-login.confirm',
            'groups.index', 'deployments.index', 'monitoring.index', 'my-websites',
            'account.security', 'account.profile', 'account.access' => true,
            'groups.show' => $request->route('group') instanceof Group && Group::query()->visibleTo($user)->whereKey($request->route('group')->id)->exists(),
            'websites.show' => $sees(),
            'websites.files.download' => $sees('files'),
            'websites.vscode' => $sees('editor'),
            'monitoring.website.live' => $sees('monitoring'),
            'monitoring.server', 'monitoring.server.live' => $user->canSeeServer(),
            'deployments.log' => ($deployment = $request->route('deployment')) instanceof Deployment && $deployment->website !== null && $user->canSee($deployment->website, 'deployments'),
            'tasks.download' => $this->ownsTask($request->route('panelTask'), $user),
            'terminal.sessions.output', 'terminal.sessions.input', 'terminal.sessions.stop' => $this->ownsTerminal((string) $request->route('session'), $user),
            'database.show', 'database.table' => MemberGuard::canSeeDatabase($user, (string) $request->route('database')),
            'database.export' => is_string($request->input('database')) && MemberGuard::canSeeDatabase($user, $request->input('database')),
            default => false,
        };
    }

    /** A zip made in the Files section of a website. */
    private function ownsTask(mixed $task, User $user): bool
    {
        if (! $task instanceof PanelTask || preg_match('/^files:website:(\d+)$/', (string) $task->scope, $match) !== 1) {
            return false;
        }

        $website = Website::query()->find((int) $match[1]);

        return $website !== null && $user->canSee($website, 'files') && $user->foldersOf($website)->allowsTask($task);
    }

    /** A command keeps running after access is taken away; its output does not stay open. */
    private function ownsTerminal(string $session, User $user): bool
    {
        $website = Website::query()->find($this->terminals->websiteId($session));

        return $website !== null && $user->canSee($website, 'terminal');
    }
}
