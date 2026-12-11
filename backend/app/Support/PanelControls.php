<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\PanelAdmin;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class PanelControls
{
    public const CHAT_MODERATION = 'chat_moderation';

    public const REPORT_STATUSES = 'report_statuses';

    public const REPORT_CATEGORIES = 'report_categories';

    public const ADMIN_ACCESS = 'admin_access';

    public const FEATURES = [
        self::CHAT_MODERATION,
        self::REPORT_STATUSES,
        self::REPORT_CATEGORIES,
        self::ADMIN_ACCESS,
    ];

    public static function allows(string $feature, ?PanelAdmin $admin = null): bool
    {
        return $admin?->is_owner || AppSetting::get('panel_'.$feature, true);
    }

    /** @return array<string, bool> */
    public static function features(?PanelAdmin $admin = null): array
    {
        $features = [];
        foreach (self::FEATURES as $feature) {
            $features[$feature] = self::allows($feature, $admin);
        }

        return $features;
    }

    public static function paused(): bool
    {
        $path = self::pausePath();
        clearstatcache(true, $path);

        return is_file($path);
    }

    public static function setPaused(bool $paused): void
    {
        $path = self::pausePath();

        if ($paused) {
            abort_if(File::put($path, "paused\n", true) === false, 500, 'Не удалось приостановить работу проекта.');
        } elseif (self::paused()) {
            abort_if(! File::delete($path) && self::paused(), 500, 'Не удалось возобновить работу проекта.');
        }
    }

    public static function abortForPause(): never
    {
        throw new ServiceUnavailableHttpException(null, 'Проект временно недоступен. Попробуйте позже.', headers: [
            'Cache-Control' => 'no-store',
        ]);
    }

    private static function pausePath(): string
    {
        return storage_path('framework/karta-paused');
    }
}
