<?php
require_once dirname(__DIR__, 2) . '/Autoloader.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Model\IkIlanModel;
use App\Service\IkIlanQrService;

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__, 2));
$dotenv->safeLoad();

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function qrYanit(int $kod): void
{
    http_response_code($kod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false]);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    qrYanit(405);
}

$beklenenAnahtar = trim((string) ($_ENV['KARIYER_API_KEY'] ?? ''), " \t\n\r\0\x0B\"'");
$firmaId = (int) ($_ENV['KARIYER_FIRMA_ID'] ?? 0);
if ($beklenenAnahtar === '' || $firmaId <= 0) {
    error_log('kariyer-qr.php: KARIYER_API_KEY veya KARIYER_FIRMA_ID tanımlı değil.');
    qrYanit(503);
}

$basliklar = function_exists('getallheaders') ? array_change_key_case((array) getallheaders(), CASE_LOWER) : [];
$gelenAnahtar = (string) ($basliklar['x-api-key'] ?? $_SERVER['HTTP_X_API_KEY'] ?? '');
if ($gelenAnahtar === '' || !hash_equals($beklenenAnahtar, $gelenAnahtar)) {
    qrYanit(401);
}

try {
    $token = strtolower(trim((string) ($_GET['token'] ?? '')));
    $model = new IkIlanModel();
    $ilan = $model->tokenIleBul($token);
    if (!$ilan || (int) $ilan->firma_id !== $firmaId) {
        qrYanit(404);
    }

    $hedef = trim((string) ($_GET['url'] ?? ''));
    $parca = parse_url($hedef);
    $yolSonu = '/kariyer/' . $token;
    if (!$parca || !in_array($parca['scheme'] ?? '', ['http', 'https'], true) || empty($parca['host'])
        || isset($parca['query']) || isset($parca['fragment']) || isset($parca['user'])
        || substr((string) ($parca['path'] ?? ''), -strlen($yolSonu)) !== $yolSonu) {
        qrYanit(422);
    }

    $png = IkIlanQrService::png($hedef, IkIlanQrService::logoYolu($model->firmaLogoYolu($firmaId)));
    header('Content-Type: image/png');
    header('Content-Length: ' . strlen($png));
    echo $png;
} catch (Throwable $ex) {
    error_log('kariyer-qr.php hatası: ' . $ex->getMessage());
    qrYanit(500);
}
