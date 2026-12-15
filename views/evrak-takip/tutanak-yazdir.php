<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Helper\Security;
use App\Model\FirmaModel;
use App\Model\PersonelTutanakModel;
use App\Service\Gate;

if (empty($_SESSION['loggedin']) || empty($_SESSION['firma_id'])) {
    http_response_code(401);
    exit('Oturum gerekli.');
}
if (!Gate::allows('evrak-takip/tutanaklar')) {
    http_response_code(403);
    exit('Bu işlem için yetkiniz yok.');
}

$h = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$Model = new PersonelTutanakModel();
$t = $Model->findForFirm((int) Security::decrypt((string) ($_GET['id'] ?? '')));
if (!$t) {
    http_response_code(404);
    exit('Tutanak bulunamadı.');
}

if (($_GET['dosya'] ?? '') === '1') {
    $yol = (string) ($t->imzali_dosya_yolu ?? '');
    $kok = realpath(dirname(__DIR__, 2) . '/uploads/evrak-takip/tutanak');
    $tam = $yol !== '' ? realpath(dirname(__DIR__, 2) . '/' . $yol) : false;
    if (!$tam || !$kok || strpos($tam, $kok . DIRECTORY_SEPARATOR) !== 0 || !is_file($tam)) {
        http_response_code(404);
        exit('Dosya bulunamadı.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tam) ?: 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="tutanak_' . (int) $t->id . '.' . pathinfo($tam, PATHINFO_EXTENSION) . '"');
    header('Content-Length: ' . filesize($tam));
    header('X-Content-Type-Options: nosniff');
    readfile($tam);
    exit;
}

$personel = $Model->personelFirmaDogrula((int) $t->personel_id);
$firma = (new FirmaModel())->getFirma((int) $_SESSION['firma_id']);
$firmaUnvan = '';
if ($firma) {
    $firmaUnvan = is_array($firma) ? ($firma['firma_unvan'] ?? $firma['firma_adi'] ?? '') : ($firma->firma_unvan ?? $firma->firma_adi ?? '');
}
$firmaUnvan = $firmaUnvan !== '' ? $firmaUnvan : (string) ($_SESSION['firma_adi'] ?? '');
$firmaAdres = is_array($firma ?? null) ? ($firma['adres'] ?? '') : ($firma->adres ?? '');

$ust = null;
if (!empty($t->ust_tutanak_id)) {
    $ust = $Model->findForFirm((int) $t->ust_tutanak_id);
}

$baslik = PersonelTutanakModel::TURLER[$t->tutanak_turu]['etiket'];
$ad = $personel->adi_soyadi ?? $t->personel_adi;
$tc = $personel->tc_kimlik_no ?? '';
$gorev = $personel->gorev ?? '';

?><!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title><?= $h($baslik . ' - ' . $ad) ?></title>
<style>
@page { size: A4; margin: 18mm 18mm 16mm 18mm; }
* { box-sizing: border-box; }
body { font-family: "Times New Roman", Times, serif; font-size: 12pt; line-height: 1.5; color: #000; margin: 0; }
.sayfa { max-width: 760px; margin: 0 auto; padding: 16px; }
h1 { font-size: 14pt; text-align: center; margin: 0 0 14px; text-transform: uppercase; }
h2 { font-size: 12pt; margin: 16px 0 6px; text-transform: uppercase; }
p { margin: 0 0 10px; text-align: justify; }
table.kv { border-collapse: collapse; margin: 4px 0 8px; }
table.kv td { padding: 2px 6px 2px 0; vertical-align: top; }
table.kv td:first-child { white-space: nowrap; width: 150px; }
.ust td { padding: 2px 0; }
.alan { border: 1px solid #000; padding: 8px 10px; margin: 6px 0 12px; }
.imzalar { display: flex; gap: 24px; margin-top: 10px; }
.imza { flex: 1; min-height: 110px; }
.sag { text-align: right; }
.notlar { font-size: 10.5pt; margin-top: 18px; }
.arac { position: fixed; top: 10px; right: 10px; }
.arac button { padding: 6px 14px; font-size: 13px; cursor: pointer; }
@media print { .arac { display: none; } .sayfa { padding: 0; max-width: none; } }
</style>
</head>
<body>
<div class="arac"><button type="button" onclick="window.print()">Yazdır</button></div>
<div class="sayfa">
<?= \App\Service\TutanakMetinService::govde($t, $personel, ['unvan' => $firmaUnvan, 'adres' => (string) $firmaAdres], $ust) ?>
</div>
</body>
</html>
