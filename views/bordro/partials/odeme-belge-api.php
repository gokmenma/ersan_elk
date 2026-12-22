<?php
if (!isset($action, $userId, $hasBordroAccess) || !$hasBordroAccess) {
    http_response_code(403);
    exit;
}

use App\Helper\BordroYayinGuvenlik;
use App\Service\BordroOdemeBelgeService;
use App\Service\Gate;

BordroYayinGuvenlik::csrfDogrula();
if (!Gate::allows('bordro/list')) {
    http_response_code(403);
    throw new \DomainException('Bu işlem için yetkiniz bulunmuyor.');
}

$odemeBelgeServisi = new BordroOdemeBelgeService((int) ($_SESSION['firma_id'] ?? 0), (int) $userId);
$odemeBelgeMesaji = '';

switch ($action) {
    case 'odeme-belge-listele':
        $odemeBelgeDonemId = BordroYayinGuvenlik::id($_POST['donem_token'] ?? null);
        break;
    case 'odeme-belge-yukle':
        $odemeBelgeDonemId = BordroYayinGuvenlik::id($_POST['donem_token'] ?? null);
        $odemeBelgeAdedi = $odemeBelgeServisi->yukle($odemeBelgeDonemId, $_POST, $_FILES['dosyalar'] ?? []);
        $odemeBelgeMesaji = $odemeBelgeAdedi . ' belge yüklendi.';
        break;
    case 'odeme-belge-sil':
        $odemeBelgeDonemId = BordroYayinGuvenlik::id($_POST['donem_token'] ?? null);
        $odemeBelgeServisi->sil(BordroYayinGuvenlik::id($_POST['token'] ?? null));
        $odemeBelgeMesaji = 'Belge silindi.';
        break;
    default:
        throw new \DomainException('Geçersiz belge işlemi.');
}

echo json_encode([
    'status' => 'success',
    'message' => $odemeBelgeMesaji,
    'data' => $odemeBelgeServisi->listele($odemeBelgeDonemId),
], JSON_UNESCAPED_UNICODE);
