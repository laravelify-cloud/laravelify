<?php

namespace App\Http\Middleware;

use App\Models\Invitation;
use App\Services\AccessGate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The browser sign-in prompt in front of the whole panel (Security → Access), before the
 * panel's own login. Webhooks and the health check stay open so deploys and heartbeats work.
 */
class PanelAccess
{
    public function __construct(private AccessGate $gate) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('hooks/*') || $request->is('up')) {
            return $next($request);
        }

        // An invited person has no code yet: a link that still works opens the panel's own pages for an hour.
        if ($request->is('invite/*') && $request->hasSession() && Invitation::findOpen((string) $request->segment(2)) !== null) {
            $request->session()->put(AccessGate::SESSION_KEY, max((int) $request->session()->get(AccessGate::SESSION_KEY, 0), now()->addHour()->getTimestamp()));

            return $next($request);
        }

        return $this->gate->check($request, 'panel') ?? $next($request);
    }
}
