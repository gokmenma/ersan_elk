<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once dirname(__DIR__, 2) . '/bootstrap.php';

use App\Helper\BordroYayinGuvenlik;
use App\Service\BordroOdemeBelgeService;
use App\Service\Gate;

header('Cache-Control: no-store, private, max-age=0');
header('X-Content-Type-Options: nosniff');

try {
    $kullaniciId = (int) ($_SESSION['user_id'] ?? 0);
    $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
    if ($kullaniciId <= 0 || $firmaId <= 0 || !Gate::allows('bordro/list')) {
        http_response_code(403);
        exit('Yetkisiz erişim.');
    }

    $sonuc = (new BordroOdemeBelgeService($firmaId, $kullaniciId))->oku(BordroYayinGuvenlik::id($_GET['token'] ?? null));
    $belge = $sonuc['belge'];
    $satirIci = empty($_GET['indir']) && in_array($belge->mime_tipi, BordroOdemeBelgeService::ONIZLENEBILIR, true);

    header('Content-Type: ' . $belge->mime_tipi);
    header('Content-Length: ' . strlen($sonuc['icerik']));
    header('Content-Disposition: ' . ($satirIci ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($belge->dosya_adi));
    echo $sonuc['icerik'];
} catch (DomainException $e) {
    http_response_code(404);
    echo htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
} catch (Throwable $e) {
    error_log('Bordro ödeme belgesi: ' . $e->getMessage());
    http_response_code(500);
    echo 'Belge görüntülenemedi.';
}
