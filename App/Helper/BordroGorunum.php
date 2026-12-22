<?php

namespace App\Helper;

use App\Model\SettingsModel;

class BordroGorunum
{
    public const ELDEN_GIZLI_AYARI = 'bordro_elden_gizli';

    private static array $cache = [];

    public static function eldenGizli(): bool
    {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        if (!isset(self::$cache[$firmaId])) {
            try {
                self::$cache[$firmaId] = (new SettingsModel())->getSettings(self::ELDEN_GIZLI_AYARI, $firmaId) === '1';
            } catch (\Throwable $e) {
                error_log('Bordro görünüm ayarı okunamadı: ' . $e->getMessage());
                self::$cache[$firmaId] = false;
            }
        }
        return self::$cache[$firmaId];
    }
}
