<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\PanelAdmin;
use App\Support\PanelControls;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OwnerController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'features' => PanelControls::features(),
            'paused' => PanelControls::paused(),
            'panel_admins' => PanelAdmin::where('is_owner', false)->orderBy('login')->get(['id', 'login', 'enabled']),
        ]);
    }

    public function updateFeature(Request $request, string $feature): JsonResponse
    {
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        AppSetting::put('panel_'.$feature, $enabled);
        Log::notice('Owner updated a panel feature.', [
            'owner_id' => $request->user('panel')->id,
            'feature' => $feature,
            'enabled' => $enabled,
        ]);

        return $this->show();
    }

    public function updatePause(Request $request): JsonResponse
    {
        $paused = (bool) $request->validate(['paused' => ['required', 'boolean']])['paused'];

        PanelControls::setPaused($paused);
        Log::notice('Owner updated project availability.', [
            'owner_id' => $request->user('panel')->id,
            'paused' => $paused,
        ]);

        return $this->show();
    }

    public function updatePanelAdmin(Request $request, PanelAdmin $panelAdmin): JsonResponse
    {
        abort_if($panelAdmin->is_owner, 403, 'Доступ владельца меняется на сервере.');
        $enabled = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        $updated = PanelAdmin::whereKey($panelAdmin->id)->where('is_owner', false)->where('enabled', ! $enabled)
            ->update(['enabled' => $enabled, 'access_version' => DB::raw('access_version + 1')]);

        if ($updated) {
            Log::notice('Owner updated a panel administrator.', [
                'owner_id' => $request->user('panel')->id,
                'panel_admin_id' => $panelAdmin->id,
                'enabled' => $enabled,
            ]);
        }

        return $this->show();
    }
}
