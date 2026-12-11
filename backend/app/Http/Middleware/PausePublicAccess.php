<?php

namespace App\Http\Middleware;

use App\Support\PanelControls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PausePublicAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('admin', 'admin/*', 'up', 'api/tbank/webhook', 'api/billing/card/return') && PanelControls::paused()) {
            PanelControls::abortForPause();
        }

        return $next($request);
    }
}
