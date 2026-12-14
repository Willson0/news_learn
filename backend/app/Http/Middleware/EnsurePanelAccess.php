<?php

namespace App\Http\Middleware;

use App\Models\PanelAdmin;
use App\Support\PanelControls;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePanelAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var PanelAdmin $admin */
        $admin = $request->user('panel');
        if (! $admin->enabled || $admin->access_version !== (int) $request->session()->get('panel_access_version', 0)) {
            Auth::guard('panel')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['message' => 'Войдите в админку снова.'], 401);
        }

        if (! $admin->is_owner && PanelControls::paused()) {
            PanelControls::abortForPause();
        }

        return $next($request);
    }
}
