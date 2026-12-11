<?php

namespace App\Http\Middleware;

use App\Support\PanelControls;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePanelFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(PanelControls::allows($feature, $request->is('admin/api/*') ? $request->user('panel') : null), 403, 'Владелец отключил эту функцию.');

        return $next($request);
    }
}
