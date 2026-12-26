<?php
require_once __DIR__ . '/Autoloader.php';

use App\Helper\Security;
use App\Model\AracRuhsatPaylasimModel;
use App\Model\DosyaPaylasimModel;
use App\Model\SystemLogModel;

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

function ruhsatPaylasimSayfa(string $baslik, string $icerik, int $durum = 200): never
{
    http_response_code($durum);
    header('Content-Type: text/html; charset=utf-8');
    $b = htmlspecialchars($baslik, ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . $b . '</title>'
        . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#e6eaef;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:#191d24}'
        . '.k{background:#fff;border-radius:24px;padding:32px;max-width:420px;width:calc(100% - 32px);box-sizing:border-box;box-shadow:0 12px 32px rgba(25,29,36,.12);text-align:center}'
        . 'h1{font-size:20px;margin:0 0 8px}p{margin:6px 0;color:#5b6573;font-size:14px;word-break:break-word}'
        . 'button{font:inherit;border-radius:14px;padding:12px 14px;width:100%;margin-top:16px;background:#191d24;color:#fff;border:0;cursor:pointer;min-height:44px}</style></head><body><div class="k"><h1>' . $b . '</h1>' . $icerik . '</div></body></html>';
    exit;
}

$h = static fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$token = $_POST['t'] ?? $_GET['t'] ?? '';
$token = is_string($token) ? $token : '';
$ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
$denemeler = new DosyaPaylasimModel();

try {
    if ($denemeler->ipEngelliMi($ip)) {
        ruhsatPaylasimSayfa('Çok fazla deneme', '<p>Lütfen 10 dakika sonra tekrar deneyin.</p>', 429);
    }
} catch (Throwable $e) {
    error_log('ruhsat-paylas deneme sınırı: ' . $e->getMessage());
}

try {
    $model = new AracRuhsatPaylasimModel();
    $paylasim = $model->gecerliPaylasimBul($token);
} catch (Throwable $e) {
    error_log('ruhsat-paylas: ' . $e->getMessage());
    ruhsatPaylasimSayfa('Belge açılamadı', '<p>Lütfen daha sonra tekrar deneyin.</p>', 500);
}

if (!$paylasim) {
    try {
        $denemeler->basarisizDenemeKaydet($ip, $token);
    } catch (Throwable $e) {
        error_log('ruhsat-paylas deneme kaydı: ' . $e->getMessage());
    }
    ruhsatPaylasimSayfa('Bağlantı kullanılamıyor', '<p>Bu bağlantı geçersiz, süresi dolmuş veya iptal edilmiş.</p>', 404);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    ruhsatPaylasimSayfa(
        'Araç Ruhsatı',
        '<p>' . $h($paylasim->plaka) . '</p><p>Son geçerlilik: ' . $h(date('d.m.Y H:i', strtotime((string) $paylasim->bitis_tarihi))) . '</p>'
            . '<form method="post"><input type="hidden" name="t" value="' . $h($token) . '"><button type="submit">Belgeyi görüntüle</button></form>'
    );
}

$yol = __DIR__ . '/files/arac_ruhsat/' . (int) $paylasim->arac_id . '/' . basename((string) $paylasim->ruhsat_dosya_adi);
if (!is_file($yol)) {
    ruhsatPaylasimSayfa('Belge bulunamadı', '<p>Belgeyi gönderen kişiyle iletişime geçin.</p>', 404);
}

try {
    $veri = Security::decryptFile((string) file_get_contents($yol));
    $model->goruntulenmeArtir((int) $paylasim->id);
    (new SystemLogModel())->logActionForFirm(
        (int) $paylasim->firma_id,
        0,
        'Araç Ruhsat Bağlantısı Açıldı',
        "{$paylasim->plaka} plakalı araca ait ruhsat, paylaşım bağlantısı #{$paylasim->id} ile görüntülendi. IP: {$ip}",
        SystemLogModel::LEVEL_IMPORTANT
    );
} catch (Throwable $e) {
    error_log('ruhsat-paylas görüntüleme: ' . $e->getMessage());
    ruhsatPaylasimSayfa('Belge açılamadı', '<p>Lütfen daha sonra tekrar deneyin.</p>', 500);
}

$izinliTipler = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
$izinli = in_array($paylasim->ruhsat_mime_tipi, $izinliTipler, true);
header('Content-Type: ' . ($izinli ? $paylasim->ruhsat_mime_tipi : 'application/octet-stream'));
header('Content-Disposition: ' . ($izinli ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode((string) ($paylasim->ruhsat_orijinal_ad ?: 'ruhsat')));
header('Content-Length: ' . strlen($veri));
echo $veri;
exit;
