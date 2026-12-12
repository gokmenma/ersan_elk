<?php

session_start();
require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Helper\Date;
use App\Helper\Helper;
use App\Helper\Security;
use App\Model\DemirbasModel;
use App\Model\DemirbasServisModel;
use App\Model\DemirbasZimmetModel;
use App\Model\TanimlamalarModel;
use App\Model\DemirbasHareketModel;
use App\Model\SystemLogModel;
use App\Model\PersonelModel;
use App\Service\Gate;
use App\Model\DemirbasZimmetFotoModel;
use App\Model\PermissionPolicyModel;

$Demirbas = new DemirbasModel();
$Servis = new DemirbasServisModel();
$Zimmet = new DemirbasZimmetModel();
$Tanimlamalar = new TanimlamalarModel();
$Hareket = new DemirbasHareketModel();
$SystemLog = new SystemLogModel();
$Personel = new PersonelModel();
$ZimmetFoto = new DemirbasZimmetFotoModel();

// Zimmet teslim/iade fotoğraflarını şifreleyerek diske yazan ve meta bilgisini kaydeden yardımcı
$zimmetFotoIsle = function ($zimmetId, $hareketId, $fileKey, $tur) use ($ZimmetFoto) {
    if (empty($_FILES[$fileKey]) || !is_array($_FILES[$fileKey]['name'])) {
        return 0;
    }

    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'application/pdf'];
    $maxSize = 8 * 1024 * 1024;
    $yukleyenId = $_SESSION['user_id'] ?? null;
    $dir = dirname(__DIR__, 2) . '/files/demirbas_zimmet_foto/' . $zimmetId . '/';
    $kaydedilen = 0;

    $names = $_FILES[$fileKey]['name'];
    foreach ($names as $i => $orijinalAd) {
        if (($_FILES[$fileKey]['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }

        $tmpName = $_FILES[$fileKey]['tmp_name'][$i];
        $boyut = $_FILES[$fileKey]['size'][$i];

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $tmpName);
        finfo_close($finfo);

        if (!in_array($mimeType, $allowedTypes)) {
            throw new Exception('Desteklenmeyen dosya türü. Sadece JPG, PNG, WEBP, PDF yüklenebilir.');
        }
        if ($boyut > $maxSize) {
            throw new Exception('Her dosya en fazla 8MB olabilir.');
        }

        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $binaryData = file_get_contents($tmpName);
        if ($binaryData === false) {
            throw new Exception('Dosya okunamadı.');
        }

        $yeniDosyaAdi = bin2hex(random_bytes(16)) . '.enc';
        if (file_put_contents($dir . $yeniDosyaAdi, Security::encryptFile($binaryData)) === false) {
            throw new Exception('Şifreli dosya kaydedilemedi.');
        }

        $ZimmetFoto->addFoto($zimmetId, $hareketId, $tur, $yeniDosyaAdi, $orijinalAd, $mimeType, $boyut, $yukleyenId);
        $kaydedilen++;
    }

    return $kaydedilen;
};



$action = $_POST["action"] ?? $_GET["action"] ?? null;

if (!is_string($action) || trim($action) === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Demirbaş API aksiyonu belirtilmedi.']);
    exit;
}

$permissionPolicy = new PermissionPolicyModel();
if ($permissionPolicy->isReady()) {
    Gate::authorizeApiPolicy('demirbas/api', $action);
} elseif (!Gate::allowsAny([
    'demirbas/list', 'demirbas/sayac-deposu', 'demirbas/aparat-deposu',
    'demirbas/zimmet', 'demirbas/servis', 'demirbas/raporlar',
])) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Bu demirbaş işlemi için yetkiniz bulunmamaktadır.']);
    exit;
}

if (in_array($action, [
    'demirbas-listesi', 'zimmet-listesi', 'servis-listesi', 'hareket-gecmisi',
    'sayac-kaski-tarih-list', 'sayac-kaski-date-details', 'sayac-kaski-ozet', 'sayac-global-summary',
    'sayac-personel-all-summary', 'sayac-personel-list', 'sayac-personel-summary', 'sayac-personel-history',
    'sayac-personel-daily-details', 'sayac-depo-hareketleri', 'sayac-depo-hareketleri-grouped',
    'sayac-depo-hareketleri-detay', 'get-filtered-sayac-ids', 'get-filtered-hareket-ids',
    'demirbas-ara', 'personel-ara', 'get-unique-values', 'kategori-listesi', 'sayac-seri-kontrol',
], true)) {
    session_write_close();
}

// JSON yanıt helper
function jsonResponse($status, $message, $data = null)
{
    $response = [
        "status" => $status,
        "message" => $message
    ];
    if ($data !== null) {
        $response = array_merge($response, $data);
    }
    echo json_encode($response);
    exit;
}

function getCategoryIdsByKeywords($db, $firmaId, $keywords)
{
    $sql = $db->prepare("SELECT id, tur_adi FROM tanimlamalar WHERE grup = 'demirbas_kategorisi' AND firma_id = ? AND silinme_tarihi IS NULL");
    $sql->execute([$firmaId]);
    $rows = $sql->fetchAll(PDO::FETCH_OBJ);

    $ids = [];
    foreach ($rows as $row) {
        $name = mb_strtolower((string) ($row->tur_adi ?? ''), 'UTF-8');
        foreach ($keywords as $kw) {
            if (str_contains($name, mb_strtolower($kw, 'UTF-8'))) {
                $ids[] = (int) $row->id;
                break;
            }
        }
    }

    return array_values(array_unique($ids));
}

function sayacRozet(string $renk, string $metin): string
{
    return '<span class="badge bg-' . $renk . '-subtle text-' . $renk . ' border border-' . $renk . '-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">' . $metin . '</span>';
}

function sayacAksiyonButonu(string $sinif, string $renk, string $ikon, string $baslik, array $veri = []): string
{
    $attrs = '';
    foreach ($veri as $k => $v) {
        $attrs .= ' data-' . $k . '="' . htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8') . '"';
    }
    return '<button type="button" class="btn btn-subtle-' . $renk . ' table-action-btn ' . $sinif . '" title="' . htmlspecialchars($baslik, ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($baslik, ENT_QUOTES, 'UTF-8') . '"' . $attrs . '><i class="bx ' . $ikon . '"></i></button>';
}

function sayacDepoSatiri(object $d): array
{
    $e = static fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    $encId = Security::encrypt($d->id);
    $miktar = (isset($d->miktar) && $d->miktar > 0) ? (int) $d->miktar : 1;
    $kalan = (int) ($d->kalan_miktar ?? 1);
    $minStok = (int) ($d->minimun_stok_uyari_miktari ?? 0);
    $isHurda = str_contains(mb_strtolower((string) $d->demirbas_adi, 'UTF-8'), 'hurda');

    if ($isHurda) {
        $stok = sayacRozet('danger', 'Hurda (' . $kalan . '/' . $miktar . ')');
    } elseif ($kalan == 0) {
        $stok = sayacRozet('danger', 'Stok Yok');
    } elseif ($minStok > 0 && $kalan <= $minStok) {
        $stok = sayacRozet('danger', 'Stok Azaldı (' . $kalan . '/' . $miktar . ')');
    } elseif ($kalan < $miktar) {
        $stok = sayacRozet('warning', $kalan . '/' . $miktar);
    } else {
        $stok = sayacRozet('success', $kalan . '/' . $miktar);
    }

    $durumText = $d->durum ?? 'aktif';
    if (strtolower($durumText) === 'aktif' && $kalan <= 0) {
        $durumText = 'personelde';
    }
    if ($isHurda) {
        $durumText = 'hurda';
    }
    $durumMap = [
        'aktif' => ['success', 'Yeni'],
        'pasif' => ['secondary', 'Pasif'],
        'arizali' => ['warning', 'Arızalı'],
        'hurda' => ['danger', 'Hurda'],
        'personelde' => ['warning', 'Personelde'],
        'kaskiye teslim edildi' => ['info', "KASKİ'ye İade Edildi"],
    ];
    [$durumRenk, $durumEtiket] = $durumMap[strtolower($durumText)] ?? ['secondary', $e($durumText)];
    $durumBadge = sayacRozet($durumRenk, $durumEtiket);

    $displaySeriNo = $d->seri_no ?? '';
    $displayAdi = (string) $d->demirbas_adi;
    $isAbone = false;
    if (preg_match('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', $displayAdi, $matches)) {
        if (empty($d->seri_no) || $d->seri_no == '-') {
            $displaySeriNo = $matches[1];
            $isAbone = true;
        }
        $displayAdi = preg_replace('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', '', $displayAdi);
    }

    $marka = trim(($d->marka ?? '') . ' ' . ($d->model ?? ''));
    $markaHtml = $marka !== '' && $marka !== '0 0' ? '<span class="text-nowrap">' . $e($marka) . '</span>' : '<span class="text-secondary">-</span>';
    $seriEtiket = $isAbone ? '<span class="font-size-12 text-secondary ms-1">(Abone)</span>' : '';

    $resimHtml = '';
    if (!empty($d->resim_yolu) && file_exists(dirname(__DIR__, 2) . '/' . $d->resim_yolu)) {
        $resimHtml = '<img src="' . $e($d->resim_yolu) . '" class="demirbas-img-thumb" alt="">';
    }
    $adiHtml = '<div class="d-flex align-items-center gap-2">' . $resimHtml . '<span class="fw-medium text-dark">' . $e($displayAdi) . '</span></div>';

    $tarihKaynak = $d->edinme_tarihi ?: $d->kayit_tarihi;
    $tarih = $tarihKaynak ? date('d.m.Y', strtotime($tarihKaynak)) : '-';

    $aksiyonlar = '';
    if ($kalan > 0) {
        $aksiyonlar .= sayacAksiyonButonu('sayac-row-zimmet', 'warning', 'bx-transfer', 'Personele Zimmetle', ['id' => $encId, 'name' => $displayAdi, 'durum' => strtolower($durumText)]);
        $aksiyonlar .= sayacAksiyonButonu('sayac-row-kaski', 'info', 'bx-buildings', 'Kaskiye Teslim Et', ['id' => $encId, 'name' => $displayAdi]);
    }
    $aksiyonlar .= sayacAksiyonButonu('demirbas-gecmis', 'primary', 'bx-history', 'İşlem Geçmişi', ['id' => $encId, 'raw-id' => $d->id, 'name' => $displayAdi]);
    $aksiyonlar .= sayacAksiyonButonu('sayac-row-sil', 'danger', 'bx-trash', 'Sil', ['id' => $encId, 'name' => $displayAdi]);

    return [
        "DT_RowId" => "row-" . $encId,
        "DT_RowData" => [
            "id" => $encId,
            "kat-adi" => $d->kategori_adi ?? 'Kategorisiz',
            "durum" => strtolower($durumText),
            "bosta" => ($kalan > 0) ? '1' : '0',
            "zimmetli" => ($kalan < $miktar) ? '1' : '0'
        ],
        "checkbox" => '<div class="custom-checkbox-container d-inline-block"><input type="checkbox" class="custom-checkbox-input sayac-select" value="' . $encId . '" id="chk_' . (int) $d->id . '"><label class="custom-checkbox-label" for="chk_' . (int) $d->id . '"></label></div>',
        "demirbas_adi" => $adiHtml,
        "marka_model" => $markaHtml,
        "seri_no" => $displaySeriNo !== '' ? '<span class="text-nowrap">' . $e($displaySeriNo) . $seriEtiket . '</span>' : '-',
        "stok" => '<span class="text-nowrap">' . $stok . '</span>',
        "durum" => '<span class="text-nowrap">' . $durumBadge . '</span>',
        "aciklama" => trim((string) ($d->aciklama ?? '')) !== '' && $d->aciklama !== '0' ? '<span class="font-size-12 text-secondary">' . $e($d->aciklama) . '</span>' : '<span class="text-secondary">-</span>',
        "tarih" => '<span class="text-nowrap">' . $tarih . '</span>',
        "islemler" => '<div class="action-btn-group">' . $aksiyonlar . '</div>',
    ];
}

function sayacGirisTarihiSql(string $alias = ''): string
{
    $p = $alias !== '' ? $alias . '.' : '';
    return "COALESCE(STR_TO_DATE(NULLIF(NULLIF({$p}edinme_tarihi, ''), '0'), '%d.%m.%Y'), STR_TO_DATE(NULLIF(NULLIF({$p}edinme_tarihi, ''), '0'), '%Y-%m-%d'), DATE({$p}kayit_tarihi))";
}

function buildInClause($items)
{
    return implode(',', array_fill(0, count($items), '?'));
}

function normalizeDateForSql(?string $value): ?string
{
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }

    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $value, $m)) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }

    $ts = strtotime($value);
    if ($ts === false) {
        return null;
    }

    return date('Y-m-d', $ts);
}

function parseColumnSearchValue(string $raw): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return ['mode' => 'contains', 'values' => []];
    }

    if (strpos($raw, ':') === false) {
        return ['mode' => 'contains', 'values' => [$raw]];
    }

    [$mode, $valuePart] = explode(':', $raw, 2);
    $mode = trim((string) $mode);
    $valuePart = trim((string) $valuePart);

    if ($valuePart === '') {
        return ['mode' => $mode !== '' ? $mode : 'contains', 'values' => []];
    }

    $values = array_values(array_filter(array_map('trim', explode('|', $valuePart)), static function ($v) {
        return $v !== '';
    }));

    return ['mode' => $mode !== '' ? $mode : 'contains', 'values' => $values];
}

function applyColumnSearchConditions(array $columns, array $columnMap, array &$params, string &$whereSql): void
{
    foreach ($columns as $colIdx => $col) {
        $rawValue = trim((string) ($col['search']['value'] ?? ''));
        if ($rawValue === '' || !isset($columnMap[$colIdx])) {
            continue;
        }

        $mapEntry = $columnMap[$colIdx];
        $field = is_array($mapEntry) ? ($mapEntry['field'] ?? '') : (string) $mapEntry;
        if ($field === '') {
            continue;
        }

        $type = is_array($mapEntry) ? ($mapEntry['type'] ?? 'string') : 'string';
        $parsed = parseColumnSearchValue($rawValue);
        $mode = $parsed['mode'];
        $values = $parsed['values'];
        $value = $values[0] ?? '';
        $value2 = $values[1] ?? '';

        if ($mode === 'null') {
            $whereSql .= " AND ($field IS NULL OR $field = '')";
            continue;
        }
        if ($mode === 'not_null') {
            $whereSql .= " AND ($field IS NOT NULL AND $field <> '')";
            continue;
        }

        if ($type === 'number') {
            if ($value === '') {
                continue;
            }
            $numeric = (float) str_replace(',', '.', preg_replace('/[^\d,.-]/', '', $value));
            $expr = "CAST($field AS DECIMAL(20,4))";
            switch ($mode) {
                case 'equals':
                    $whereSql .= " AND $expr = ?";
                    $params[] = $numeric;
                    break;
                case 'not_equals':
                    $whereSql .= " AND $expr <> ?";
                    $params[] = $numeric;
                    break;
                case 'greater_than':
                    $whereSql .= " AND $expr > ?";
                    $params[] = $numeric;
                    break;
                case 'less_than':
                    $whereSql .= " AND $expr < ?";
                    $params[] = $numeric;
                    break;
                case 'greater_equal':
                    $whereSql .= " AND $expr >= ?";
                    $params[] = $numeric;
                    break;
                case 'less_equal':
                    $whereSql .= " AND $expr <= ?";
                    $params[] = $numeric;
                    break;
                case 'contains':
                default:
                    $whereSql .= " AND $field LIKE ?";
                    $params[] = '%' . $value . '%';
                    break;
            }
            continue;
        }

        if ($type === 'date') {
            if ($value === '') {
                continue;
            }
            $d1 = normalizeDateForSql($value);
            $d2 = normalizeDateForSql($value2);

            if (!$d1 && !in_array($mode, ['contains', 'starts_with', 'ends_with', 'not_contains', 'equals', 'not_equals'], true)) {
                continue;
            }

            switch ($mode) {
                case 'equals':
                    if ($d1) {
                        $whereSql .= " AND DATE($field) = ?";
                        $params[] = $d1;
                    } else {
                        $whereSql .= " AND $field LIKE ?";
                        $params[] = '%' . $value . '%';
                    }
                    break;
                case 'before':
                    if ($d1) {
                        $whereSql .= " AND DATE($field) <= ?";
                        $params[] = $d1;
                    }
                    break;
                case 'after':
                    if ($d1) {
                        $whereSql .= " AND DATE($field) >= ?";
                        $params[] = $d1;
                    }
                    break;
                case 'between':
                    if ($d1 && $d2) {
                        $whereSql .= " AND DATE($field) BETWEEN ? AND ?";
                        $params[] = $d1;
                        $params[] = $d2;
                    }
                    break;
                case 'not_contains':
                    $whereSql .= " AND $field NOT LIKE ?";
                    $params[] = '%' . $value . '%';
                    break;
                case 'starts_with':
                    $whereSql .= " AND $field LIKE ?";
                    $params[] = $value . '%';
                    break;
                case 'ends_with':
                    $whereSql .= " AND $field LIKE ?";
                    $params[] = '%' . $value;
                    break;
                case 'not_equals':
                    if ($d1) {
                        $whereSql .= " AND DATE($field) <> ?";
                        $params[] = $d1;
                    } else {
                        $whereSql .= " AND $field <> ?";
                        $params[] = $value;
                    }
                    break;
                case 'contains':
                default:
                    $whereSql .= " AND $field LIKE ?";
                    $params[] = '%' . $value . '%';
                    break;
            }
            continue;
        }

        if ($mode === 'not_contains') {
            $whereSql .= " AND $field NOT LIKE ?";
            $params[] = '%' . $value . '%';
        } elseif ($mode === 'starts_with') {
            $whereSql .= " AND $field LIKE ?";
            $params[] = $value . '%';
        } elseif ($mode === 'ends_with') {
            $whereSql .= " AND $field LIKE ?";
            $params[] = '%' . $value;
        } elseif ($mode === 'equals') {
            $whereSql .= " AND $field = ?";
            $params[] = $value;
        } elseif ($mode === 'not_equals') {
            $whereSql .= " AND $field <> ?";
            $params[] = $value;
        } elseif ($mode === 'multi') {
            if (!empty($values)) {
                $or = [];
                foreach ($values as $v) {
                    $or[] = "$field LIKE ?";
                    $params[] = '%' . $v . '%';
                }
                $whereSql .= ' AND (' . implode(' OR ', $or) . ')';
            }
        } else {
            $whereSql .= " AND $field LIKE ?";
            $params[] = '%' . $value . '%';
        }
    }
}

// ============== DEMİRBAŞ İŞLEMLERİ ==============

// Demirbaş Kaydet/Güncelle
// Stokta kalan demirbaşları Select2 AJAX için ara
if ($action == "search-in-stock") {
    header('Content-Type: application/json; charset=utf-8');
    if (empty($_SESSION['user_id']) || (!Gate::allows('personel_duzenle') && !Gate::allows('personel_detay') && !Gate::allows('demirbas_yonetimi'))) {
        http_response_code(403);
        echo json_encode(['results' => []]);
        exit;
    }
    $term = trim((string) ($_GET['q'] ?? $_GET['term'] ?? ''));
    $items = $Demirbas->searchInStock($term, 30);
    $results = [];
    foreach ($items as $d) {
        $label = ($d->demirbas_no ?? '-') . ' - ' . ($d->demirbas_adi ?? '') . ' (' . ($d->kategori_adi ?? '-') . ') - Kalan: ' . ($d->kalan_miktar ?? 1);
        $results[] = [
            'id' => $d->id,
            'text' => $label,
            'kalan' => (int) ($d->kalan_miktar ?? 1)
        ];
    }
    echo json_encode(['results' => $results], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($action == "demirbas-kaydet") {
    $id = Security::decrypt($_POST["demirbas_id"]);

    try {
        // Seri No Çakışma Kontrolü
        if (!empty($_POST["seri_no"])) {
            $duplicateId = $Demirbas->checkSeriNo($_POST["seri_no"], $id);
            if ($duplicateId) {
                jsonResponse("error", "Bu seri numarası (" . $_POST["seri_no"] . ") zaten başka bir demirbaş kaydında kullanılmaktadır.");
            }
        }

        $resimYolu = null;
        if ($id > 0) {
            $existing = $Demirbas->find($id);
            if ($existing) {
                $resimYolu = $existing->resim_yolu;
            }
        }

        // Dosya Yükleme İşlemi
        if (isset($_FILES['resim_yolu']) && $_FILES['resim_yolu']['error'] == 0) {
            $allowedImageMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detectedMime = finfo_file($finfo, $_FILES['resim_yolu']['tmp_name']);
            finfo_close($finfo);

            if (!in_array($detectedMime, $allowedImageMimes)) {
                throw new Exception("Geçersiz dosya türü. Sadece JPEG, PNG, WebP veya GIF yüklenebilir.");
            }

            if ($_FILES['resim_yolu']['size'] > 5 * 1024 * 1024) {
                throw new Exception("Her dosya en fazla 5MB olabilir.");
            }

            $baseDir = dirname(__DIR__, 2);
            $uploadDir = $baseDir . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'images' . DIRECTORY_SEPARATOR . 'demirbas' . DIRECTORY_SEPARATOR;

            if (!file_exists($uploadDir)) {
                if (!mkdir($uploadDir, 0777, true)) {
                    throw new Exception("Klasör oluşturulamadı: " . $uploadDir);
                }
            }

            $mimeToExt = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
            $fileExtension = $mimeToExt[$detectedMime];
            $fileName = uniqid('demirbas_') . '.' . $fileExtension;
            $uploadPath = $uploadDir . $fileName;

            if (move_uploaded_file($_FILES['resim_yolu']['tmp_name'], $uploadPath)) {
                if ($resimYolu && file_exists($baseDir . '/' . $resimYolu)) {
                    @unlink($baseDir . '/' . $resimYolu);
                }
                $resimYolu = 'assets/images/demirbas/' . $fileName;
            } else {
                $error = error_get_last();
                throw new Exception("Dosya yüklenemedi: " . ($error['message'] ?? 'Bilinmeyen hata'));
            }
        }

        $miktar = intval($_POST["miktar"] ?? 1);

        $data = [
            "id" => $id,
            "firma_id" => $_SESSION['firma_id'] ?? 0,
            "demirbas_no" => !empty($_POST["demirbas_no"]) ? $_POST["demirbas_no"] : 'S' . date('ymdHis') . rand(10, 99),
            "kategori_id" => !empty($_POST["kategori_id"]) ? $_POST["kategori_id"] : null,
            "demirbas_adi" => $_POST["demirbas_adi"],
            "marka" => $_POST["marka"] ?? null,
            "model" => $_POST["model"] ?? null,
            "seri_no" => $_POST["seri_no"] ?? null,
            "edinme_tarihi" => $_POST["edinme_tarihi"] ?? null,
            "edinme_tutari" => Helper::formattedMoneyToNumber($_POST["edinme_tutari"] ?? 0),
            "miktar" => $miktar,
            "minimun_stok_uyari_miktari" => intval($_POST["minimun_stok_uyari_miktari"] ?? 0),
            "durum" => $_POST["durum"] ?? 'aktif',
            "aciklama" => $_POST["aciklama"] ?? null,
            "lokasyon" => $_POST["lokasyon"] ?? 'bizim_depo',
            "resim_yolu" => $resimYolu,
            "otomatik_zimmet_is_emri_ids" => !empty($_POST["otomatik_zimmet_is_emri_ids"]) ? implode(',', $_POST["otomatik_zimmet_is_emri_ids"]) : null,
            "otomatik_iade_is_emri_ids" => !empty($_POST["otomatik_iade_is_emri_ids"]) ? implode(',', $_POST["otomatik_iade_is_emri_ids"]) : null,
            "otomatik_zimmetten_dus_is_emri_ids" => !empty($_POST["otomatik_zimmetten_dus_is_emri_ids"]) ? implode(',', $_POST["otomatik_zimmetten_dus_is_emri_ids"]) : null,
        ];

        // Yeni kayıtta kalan_miktar = miktar
        if ($id == 0) {
            $data["kalan_miktar"] = $miktar;
            $data["kayit_yapan"] = $_SESSION["id"] ?? null;
        } else {
            // Güncelleme: miktar değiştiğinde kalan_miktar'ı da güncelle
            $existing = $Demirbas->find($id);
            if ($existing) {
                $miktarFark = $miktar - ($existing->miktar ?? 1);
                $data["kalan_miktar"] = ($existing->kalan_miktar ?? 1) + $miktarFark;
                if ($data["kalan_miktar"] < 0) {
                    $data["kalan_miktar"] = 0;
                }
            }
        }

        $lastInsertId = $Demirbas->saveWithAttr($data) ?? $_POST["demirbas_id"];

        // Log action
        $logAction = ($id > 0) ? "Demirbaş Düzenleme" : "Demirbaş Ekleme";
        $logDesc = $_POST["demirbas_adi"] . " isimli demirbaş kaydedildi. ID: " . Security::decrypt($lastInsertId);
        $SystemLog->logAction($_SESSION['id'] ?? 0, $logAction, $logDesc, SystemLogModel::LEVEL_IMPORTANT);

        $son_kayit = $Demirbas->getTableRow(Security::decrypt($lastInsertId));

        jsonResponse("success", "Demirbaş başarıyla kaydedildi.", ["son_kayit" => $son_kayit]);
    } catch (PDOException $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Toplu Seri ile Demirbaş Kaydet
if ($action == "demirbas-toplu-kaydet") {
    try {
        $seriListesi = json_decode($_POST["seri_listesi"] ?? "[]", true);

        if (empty($seriListesi)) {
            jsonResponse("error", "Seri numarası listesi boş.");
        }

        if (count($seriListesi) > 500) {
            jsonResponse("error", "Tek seferde en fazla 500 adet seri girilebilir.");
        }

        $baseData = [
            "firma_id" => $_SESSION['firma_id'] ?? 0,
            "demirbas_no" => !empty($_POST["demirbas_no"]) ? $_POST["demirbas_no"] : 'S' . date('ymdHis') . rand(10, 99),
            "kategori_id" => !empty($_POST["kategori_id"]) ? $_POST["kategori_id"] : null,
            "demirbas_adi" => $_POST["demirbas_adi"],
            "marka" => $_POST["marka"] ?? null,
            "model" => $_POST["model"] ?? null,
            "edinme_tarihi" => $_POST["edinme_tarihi"] ?? null,
            "edinme_tutari" => Helper::formattedMoneyToNumber($_POST["edinme_tutari"] ?? 0),
            "durum" => $_POST["durum"] ?? 'aktif',
            "aciklama" => $_POST["aciklama"] ?? null,
            "lokasyon" => $_POST["lokasyon"] ?? 'bizim_depo',
            "otomatik_zimmet_is_emri_ids" => !empty($_POST["otomatik_zimmet_is_emri_ids"]) ? implode(',', $_POST["otomatik_zimmet_is_emri_ids"]) : null,
            "otomatik_iade_is_emri_ids" => !empty($_POST["otomatik_iade_is_emri_ids"]) ? implode(',', $_POST["otomatik_iade_is_emri_ids"]) : null,
            "otomatik_zimmetten_dus_is_emri_ids" => !empty($_POST["otomatik_zimmetten_dus_is_emri_ids"]) ? implode(',', $_POST["otomatik_zimmetten_dus_is_emri_ids"]) : null,
        ];

        $successCount = 0;
        $errorCount = 0;
        $errors = [];

        $Demirbas->db->beginTransaction();

        foreach ($seriListesi as $seriNo) {
            try {
                $data = array_merge($baseData, [
                    "id" => 0,
                    "seri_no" => $seriNo,
                    "miktar" => 1,
                    "kalan_miktar" => 1,
                    "kayit_yapan" => $_SESSION["id"] ?? null,
                ]);

                $Demirbas->saveWithAttr($data);
                $successCount++;
            } catch (Exception $e) {
                $errorCount++;
                $errors[] = "Seri $seriNo: " . $e->getMessage();
            }
        }

        $Demirbas->db->commit();

        $message = "$successCount adet demirbaş başarıyla oluşturuldu.";
        if ($errorCount > 0) {
            $message .= " $errorCount adet hata oluştu.";
        }

        jsonResponse("success", $message, ["toplam" => $successCount, "hatalar" => $errors]);
    } catch (Exception $ex) {
        if ($Demirbas->db->inTransaction()) {
            $Demirbas->db->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Kaskiye Teslim (Sayaçları Kaskiye teslim et - stoktan çıkış)
if ($action == "kasiye-teslim") {
    try {
        $demirbas_id_raw = $_POST["demirbas_id"] ?? '';
        $demirbas_id = $demirbas_id_raw ? intval(Security::decrypt($demirbas_id_raw)) : 0;
        $tarih = $_POST["tarih"] ?? date('d.m.Y');
        
        $teslim_eden_id = intval($_POST["teslim_eden"] ?? ($_SESSION['personel_id'] ?? 0));
        $teslim_eden = $_SESSION["adi_soyadi"] ?? 'Sistem Kullanıcısı';
        if ($teslim_eden_id > 0) {
            $pName = $Demirbas->db->query("SELECT adi_soyadi FROM personel WHERE id = $teslim_eden_id")->fetchColumn();
            if ($pName) $teslim_eden = $pName;
        }
        
        $aciklama = $_POST["aciklama"] ?? null;

        if ($demirbas_id <= 0 || empty($tarih)) {
            jsonResponse("error", "Geçersiz parametreler. Lütfen formu eksiksiz doldurun.");
        }
        if ($teslim_eden_id <= 0) {
            jsonResponse("error", "Lütfen teslim eden personeli seçin.");
        }

        $formatted_tarih = Date::Ymd($tarih, 'Y-m-d');
        $demirbas = $Demirbas->find($demirbas_id);
        if (!$demirbas) {
            jsonResponse("error", "Sayaç kaydı bulunamadı.");
        }
        $teslimMiktari = (int)($demirbas->kalan_miktar ?? $demirbas->miktar ?? 0);
        if ($teslimMiktari <= 0) {
            $teslimMiktari = (int)($demirbas->miktar ?? 0);
        }
        if ($teslimMiktari <= 0) {
            $teslimMiktari = 1;
        }

        // Durumu güncelle, lokasyon değiştir, stoğu sıfırla
        $sqlUpdate = $Demirbas->db->prepare("UPDATE demirbas SET durum = 'Kaskiye Teslim Edildi', lokasyon = 'kaski', kaskiye_teslim_tarihi = ?, kaskiye_teslim_eden = ?, aciklama = ?, kalan_miktar = 0, miktar = 0 WHERE id = ?");
        $sqlUpdate->execute([$formatted_tarih, $teslim_eden, $aciklama, $demirbas_id]);

        $sqlMov = $Demirbas->db->prepare("INSERT INTO demirbas_hareketler (demirbas_id, hareket_tipi, miktar, tarih, aciklama, islem_yapan_id, kaynak, personel_id) VALUES (?, 'sarf', ?, ?, ?, ?, 'sistem', ?)");
        $desc = "KASKİ'ye Teslim Edildi. Teslim Eden: $teslim_eden. " . ($aciklama ? "Not: $aciklama" : "");
        // Teslim eden sadece bilgilendirme için tutulur; personel hareket bakiyesine yazılmaz.
        $sqlMov->execute([$demirbas_id, $teslimMiktari, $formatted_tarih, $desc, $_SESSION['id'] ?? 0, null]);

        jsonResponse("success", "Sayaç başarıyla Kaskiye teslim edildi. Durum güncellendi.");
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Toplu Kaskiye Teslim
if ($action == "toplu-kasiye-teslim") {
    try {
        $ids_json = $_POST['ids'] ?? '[]';
        $ids = json_decode($ids_json, true);
        $tarih = $_POST["tarih"] ?? date('d.m.Y');
        
        $teslim_eden_id = intval($_POST["teslim_eden"] ?? ($_SESSION['personel_id'] ?? 0));
        $teslim_eden = $_SESSION["adi_soyadi"] ?? 'Sistem Kullanıcısı';
        if ($teslim_eden_id > 0) {
            $pName = $Demirbas->db->query("SELECT adi_soyadi FROM personel WHERE id = $teslim_eden_id")->fetchColumn();
            if ($pName) $teslim_eden = $pName;
        }
        
        $aciklama = $_POST["aciklama"] ?? null;

        if (empty($ids) || empty($tarih)) {
            jsonResponse("error", "Seçili sayaç bulunamadı veya tarih eksik.");
        }
        if ($teslim_eden_id <= 0) {
            jsonResponse("error", "Lütfen teslim eden personeli seçin.");
        }

        $formatted_tarih = Date::Ymd($tarih, 'Y-m-d');
        $successCount = 0;

        $sqlUpdate = $Demirbas->db->prepare("UPDATE demirbas SET durum = 'Kaskiye Teslim Edildi', lokasyon = 'kaski', kaskiye_teslim_tarihi = ?, kaskiye_teslim_eden = ?, aciklama = ?, kalan_miktar = 0, miktar = 0 WHERE id = ?");
        $sqlMov = $Demirbas->db->prepare("INSERT INTO demirbas_hareketler (demirbas_id, hareket_tipi, miktar, tarih, aciklama, islem_yapan_id, kaynak, personel_id) VALUES (?, 'sarf', ?, ?, ?, ?, 'sistem', ?)");

        foreach ($ids as $id_raw) {
            $id = intval(Security::decrypt($id_raw));
            if ($id > 0) {
                $demirbas = $Demirbas->find($id);
                if (!$demirbas) {
                    continue;
                }
                $teslimMiktari = (int)($demirbas->kalan_miktar ?? $demirbas->miktar ?? 0);
                if ($teslimMiktari <= 0) {
                    $teslimMiktari = (int)($demirbas->miktar ?? 0);
                }
                if ($teslimMiktari <= 0) {
                    $teslimMiktari = 1;
                }

                $sqlUpdate->execute([$formatted_tarih, $teslim_eden, $aciklama, $id]);
                
                $desc = "Toplu KASKİ'ye Teslim. Teslim Eden: $teslim_eden. " . ($aciklama ? "Not: $aciklama" : "");
                // Teslim eden sadece açıklamada yer alır; personel hareketi oluşturulmaz.
                $sqlMov->execute([$id, $teslimMiktari, $formatted_tarih, $desc, $_SESSION['id'] ?? 0, null]);

                $successCount++;
            }
        }

        jsonResponse("success", "Toplam $successCount adet sayaç Kaskiye teslim edildi.");
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Get Filtered IDs for Select All Logic
if ($action == "get-filtered-sayac-ids") {
    try {
        $tab = $_POST["tab"] ?? 'sayac_bizim_depo';
        $idsRaw = $tab === 'sayac_bizim_depo'
            ? $Demirbas->getDatatableIds(array_merge($_POST, ['lokasyon' => 'bizim_depo']), 'sayac')
            : $Demirbas->getFilteredIds($_POST, $tab);
        $ids = array_map(fn($id) => Security::encrypt($id), $idsRaw);
        jsonResponse("success", "Başarılı", ["ids" => $ids]);
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Get Filtered IDs for Movements
if ($action == "get-filtered-hareket-ids") {
    try {
        $idsRaw = $Hareket->getFilteredIds($_POST);
        // Hareket tablosunda numeric ID kullanıldığı için şifrelemeye gerek yok veya frontend ile uyumlu olmalı
        // Ancak güvenlik için şifreli gönderelim, backend'de çözeriz.
        $ids = array_map(fn($id) => Security::encrypt($id), $idsRaw);
        jsonResponse("success", "Başarılı", ["ids" => $ids]);
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Search Actions handled below (personel-ara, demirbas-ara)

// Zimmet Ver
if ($action == "zimmet-ver") {
    try {
        $personel_id = intval($_POST['personel_id']);
        $teslim_miktar = intval($_POST['teslim_miktar'] ?? 1);
        $tarih = $_POST['teslim_tarihi'] ?? date('Y-m-d');
        $aciklama = $_POST['aciklama'] ?? '';
        
        if (empty($personel_id)) {
            jsonResponse("error", "Personel seçimi zorunludur.");
        }

        $isTopluSecim = !empty($_POST['is_toplu_secim']) && $_POST['is_toplu_secim'] == "1";
        $secilenIds = [];
        if ($isTopluSecim && !empty($_POST['secilen_ids'])) {
            $secilenIds = json_decode($_POST['secilen_ids'], true) ?: [];
        }

        $koliSeriler = $_POST['koli_seriler'] ?? [];
        if (is_string($koliSeriler)) {
            $koliSeriler = json_decode($koliSeriler, true) ?: [];
        }
        $isKoliMod = ($_POST['koli_mod'] ?? '') === '1' && is_array($koliSeriler) && count($koliSeriler) > 0;

        if ($isKoliMod) {
            $durumlar = $Demirbas->getSayacSeriDurumlari($koliSeriler);
            $atlananlar = [];
            $successCount = 0;

            $Demirbas->db->beginTransaction();
            foreach ($durumlar as $seri => $d) {
                if ($d['durum'] !== 'uygun') {
                    $atlananlar[] = $seri . ' (' . $d['mesaj'] . ')';
                    continue;
                }
                try {
                    $Zimmet->zimmetVer([
                        "demirbas_id" => (int) $d['id'],
                        "personel_id" => $personel_id,
                        "teslim_miktar" => 1,
                        "teslim_tarihi" => $tarih,
                        "aciklama" => $aciklama,
                        "teslim_eden_id" => $_SESSION['id'] ?? null,
                        "kaynak" => "manuel"
                    ]);
                    $successCount++;
                } catch (Exception $itemException) {
                    $atlananlar[] = $seri . ' (' . $itemException->getMessage() . ')';
                }
            }

            if ($successCount === 0) {
                $Demirbas->db->rollBack();
                jsonResponse("error", "Hiçbir sayaç zimmetlenemedi. Uygun olmayan seriler: " . implode(', ', array_slice($atlananlar, 0, 20)));
            }

            $Demirbas->db->commit();
            $SystemLog->logAction(
                $_SESSION['id'] ?? 0,
                "Sayaç Koli Zimmet",
                "Personel #{$personel_id} için seri numarasıyla {$successCount} sayaç zimmetlendi" . (count($atlananlar) ? ", " . count($atlananlar) . " seri atlandı." : "."),
                SystemLogModel::LEVEL_IMPORTANT
            );

            $mesaj = "Toplam $successCount adet sayaç personele zimmetlendi.";
            if (!empty($atlananlar)) {
                $mesaj .= " Atlanan " . count($atlananlar) . " seri: " . implode(', ', array_slice($atlananlar, 0, 20)) . (count($atlananlar) > 20 ? ' …' : '');
            }
            jsonResponse("success", $mesaj, ['zimmetlenen' => $successCount, 'atlanan' => count($atlananlar)]);
        }

        $Demirbas->db->beginTransaction();
        $successCount = 0;

        if ($isTopluSecim && count($secilenIds) > 0) {
            foreach ($secilenIds as $enc_id) {
                $id = intval(Security::decrypt($enc_id));
                if ($id > 0) {
                    try {
                        $Zimmet->zimmetVer([
                            "demirbas_id" => $id,
                            "personel_id" => $personel_id,
                            "teslim_miktar" => 1,
                            "teslim_tarihi" => $tarih,
                            "aciklama" => $aciklama,
                            "teslim_eden_id" => $_SESSION['id'] ?? null,
                            "kaynak" => "manuel"
                        ]);
                        $successCount++;
                    } catch (Exception $itemException) {
                        // Toplu işlemde daha önce kaydedilmiş veya stoku kalmamış sayaçları atla.
                        continue;
                    }
                }
            }
        } elseif (!empty($_POST['demirbas_id'])) {
            // Tekli
            $id = intval($_POST['demirbas_id']);
            if ($id > 0) {
                $Zimmet->zimmetVer([
                    "demirbas_id" => $id,
                    "personel_id" => $personel_id,
                    "teslim_miktar" => $teslim_miktar,
                    "teslim_tarihi" => $tarih,
                    "aciklama" => $aciklama,
                    "teslim_eden_id" => $_SESSION['id'] ?? null,
                    "kaynak" => "manuel"
                ]);
                $successCount++;
            }
        }

        $Demirbas->db->commit();
        jsonResponse("success", "Toplam $successCount adet sayaç personele zimmetlendi.");
    } catch (Exception $ex) {
        if ($Demirbas->db->inTransaction()) $Demirbas->db->rollBack();
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Kaski Depodan Bizim Depoya Çek
if ($action == "kaskiden-depoya-cek") {
    try {
        $ids_json = $_POST['ids'] ?? '[]';
        $ids = json_decode($ids_json, true);

        if (empty($ids)) {
            jsonResponse("error", "Lütfen çekilmek istenilen sayaçları seçin.");
        }

        $successCount = 0;
        foreach ($ids as $id_raw) {
            $id = intval(Security::decrypt($id_raw));
            if ($id > 0) {
                $Demirbas->db->prepare("UPDATE demirbas SET lokasyon = 'bizim_depo' WHERE id = ?")->execute([$id]);
                $successCount++;
            }
        }

        jsonResponse("success", "$successCount adet sayaç başarıyla Bizim Depo'ya çekildi.");
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Sayaç Montaj Yap (Zimmetten düş ve hurda oluştur)
if ($action == "sayac-montaj-yap") {
    try {
        $zimmet_id = intval(Security::decrypt($_POST["zimmet_id"]));
        $miktar = intval($_POST["miktar"] ?? 1);
        $aciklama = $_POST["aciklama"] ?? 'Montaj yapıldı, hurda girişi sağlandı.';
        $tarih = $_POST["tarih"] ?? date('Y-m-d');
        
        $zimmet = $Zimmet->find($zimmet_id);
        if (!$zimmet) {
            jsonResponse("error", "Zimmet kaydı bulunamadı.");
        }

        $Demirbas->db->beginTransaction();
        
        // 1. Zimmetten sarf et (Montaj Geçmişi Oluştur)
        $Hareket->saveWithAttr([
            "id" => 0,
            "zimmet_id" => $zimmet_id,
            "demirbas_id" => $zimmet->demirbas_id,
            "personel_id" => $zimmet->personel_id,
            "hareket_tipi" => 'sarf',
            "miktar" => $miktar,
            "aciklama" => $aciklama,
            "islem_yapan_id" => $_SESSION["id"] ?? null,
            "tarih" => $tarih
        ]);

        $Demirbas->db->commit();
        jsonResponse("success", "Montaj işlemi tamamlandı, hurda takibe alındı.");
    } catch (Exception $ex) {
        if ($Demirbas->db->inTransaction()) $Demirbas->db->rollBack();
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Sayaç Depo Hareketleri (Hareketler Sekmesi İçin)
if ($action == "sayac-depo-hareketleri") {
    try {
        $start = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $search = $_POST['search']['value'] ?? '';
        $status_filter = $_POST['status_filter'] ?? '';
        $columns = $_POST['columns'] ?? [];

        $firmaId = $_SESSION['firma_id'] ?? 0;
        $params = [$firmaId];
        $whereSql = " WHERE d.firma_id = ? AND h.silinme_tarihi IS NULL";

        // Sadece Sayaç kategorisindeki hareketleri göster
        $sayacCatIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (!empty($sayacCatIds)) {
            $in = buildInClause($sayacCatIds);
            $whereSql .= " AND d.kategori_id IN ($in)";
            foreach ($sayacCatIds as $catId) {
                $params[] = $catId;
            }
        }

        if (!empty($search)) {
            $whereSql .= " AND (d.demirbas_adi LIKE ? OR d.seri_no LIKE ? OR p.adi_soyadi LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }

        if (!empty($columns) && is_array($columns)) {
            applyColumnSearchConditions($columns, [
                1 => ['field' => 'h.id', 'type' => 'number'],
                2 => ['field' => 'h.hareket_tipi', 'type' => 'string'],
                3 => ['field' => 'd.demirbas_adi', 'type' => 'string'],
                4 => ['field' => 'd.seri_no', 'type' => 'string'],
                5 => ['field' => 'h.miktar', 'type' => 'number'],
                6 => ['field' => 'COALESCE(p.adi_soyadi, d.lokasyon)', 'type' => 'string'],
                7 => ['field' => 'h.aciklama', 'type' => 'string'],
                8 => ['field' => 'h.tarih', 'type' => 'date']
            ], $params, $whereSql);
        }

        if ($status_filter === 'kaski') {
            // Sekmeyi hareket bazlı ayır: iade satırları KASKI sekmesine düşmesin.
            $whereSql .= " AND h.hareket_tipi <> 'iade'"
                . " AND (LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'"
                . " OR (h.hareket_tipi = 'sarf' AND (d.lokasyon = 'kaski' OR LOWER(COALESCE(d.durum, '')) = 'kaskiye teslim edildi')))";
        } elseif ($status_filter === 'depo') {
            // İade hareketleri sonradan lokasyon değişse bile depo sekmesinde görünmeli.
            $whereSql .= " AND (d.lokasyon = 'bizim_depo' OR h.hareket_tipi = 'iade')";
        } elseif ($status_filter === 'zimmet') {
            $whereSql .= " AND h.hareket_tipi = 'zimmet'";
        }

        $sql = "SELECT h.*, d.demirbas_adi, d.seri_no, p.adi_soyadi as personel_adi, d.lokasyon
                FROM demirbas_hareketler h
                INNER JOIN demirbas d ON h.demirbas_id = d.id
                LEFT JOIN personel p ON h.personel_id = p.id
                $whereSql
                ORDER BY h.tarih DESC, h.id DESC
                LIMIT $start, $length";

        $stmt = $Demirbas->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $data = [];
        foreach ($rows as $row) {
            $displaySeriNo = $row->seri_no;
            $displayDemirbasAdi = $row->demirbas_adi;
            
            // Abone No bilgisini ayıkla
            if (preg_match('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', $displayDemirbasAdi, $matches)) {
                $aboneNo = $matches[1];
                if (empty($displaySeriNo) || $displaySeriNo == '-') {
                    $displaySeriNo = $aboneNo;
                }
                $displayDemirbasAdi = preg_replace('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', '', $displayDemirbasAdi);
            }

            $data[] = [
                "checkbox" => '<div class="form-check d-flex justify-content-center m-0"><input class="form-check-input hareket-select" type="checkbox" value="' . $row->id . '"></div>',
                "id" => $row->id,
                "hareket_tipi" => DemirbasHareketModel::getHareketTipiBadge($row->hareket_tipi, $row->aciklama),
                "demirbas_adi" => htmlspecialchars((string) $displayDemirbasAdi, ENT_QUOTES, 'UTF-8'),
                "seri_no" => $displaySeriNo ? '<span class="text-nowrap">' . htmlspecialchars((string) $displaySeriNo, ENT_QUOTES, 'UTF-8') . '</span>' : '-',
                "miktar" => '<span class="fw-semibold">' . (int)$row->miktar . '</span>',
                "lokasyon_personel" => htmlspecialchars((string) ($row->personel_adi ?: ($row->lokasyon === 'kaski' ? 'Kaski Depo' : 'Bizim Depo')), ENT_QUOTES, 'UTF-8'),
                "aciklama" => '<small class="text-muted">' . htmlspecialchars($row->aciklama ?? '') . '</small>',
                "tarih" => date('d.m.Y H:i', strtotime($row->tarih)),
                "islem" => '<div class="action-btn-group">' . sayacAksiyonButonu('hareket-sil-btn', 'danger', 'bx-trash', 'Hareketi Sil', ['id' => (int) $row->id]) . '</div>',
            ];
        }

        $totalSql = "SELECT COUNT(h.id) FROM demirbas_hareketler h INNER JOIN demirbas d ON h.demirbas_id = d.id $whereSql";
        $stmtTotal = $Demirbas->db->prepare($totalSql);
        $stmtTotal->execute($params);
        $recordsFiltered = $stmtTotal->fetchColumn();

        echo json_encode([
            "draw" => intval($_POST['draw'] ?? 1),
            "recordsTotal" => (int)$recordsFiltered,
            "recordsFiltered" => (int)$recordsFiltered,
            "data" => $data
        ]);
        exit;
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Sayaç Depo Hareketleri - Gruplanmış (Tarih Bazlı)
if ($action == "sayac-depo-hareketleri-grouped") {
    try {
        $start = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 10);
        $status_filter = $_POST['status_filter'] ?? '';
        $columns = $_POST['columns'] ?? [];

        $firmaId = $_SESSION['firma_id'] ?? 0;
        $params = [$firmaId];
        $whereSql = " WHERE h.silinme_tarihi IS NULL AND d.firma_id = ?";

        // Sadece Sayaç kategorisindeki hareketleri göster
        $sayacCatIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (!empty($sayacCatIds)) {
            $in = buildInClause($sayacCatIds);
            $whereSql .= " AND d.kategori_id IN ($in)";
            foreach ($sayacCatIds as $catId) {
                $params[] = $catId;
            }
        }

        if ($status_filter === 'kaski') {
            // Sekmeyi hareket bazlı ayır: iade satırları KASKI sekmesine düşmesin.
            $whereSql .= " AND h.hareket_tipi <> 'iade'"
                . " AND (LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'"
                . " OR (h.hareket_tipi = 'sarf' AND (d.lokasyon = 'kaski' OR LOWER(COALESCE(d.durum, '')) = 'kaskiye teslim edildi')))";
        } elseif ($status_filter === 'depo') {
            // İade hareketleri sonradan lokasyon değişse bile depo sekmesinde görünmeli.
            $whereSql .= " AND (d.lokasyon = 'bizim_depo' OR h.hareket_tipi = 'iade')";
        } elseif ($status_filter === 'zimmet') {
            $whereSql .= " AND h.hareket_tipi = 'zimmet'";
        }

        if (!empty($columns) && is_array($columns)) {
            applyColumnSearchConditions($columns, [
                2 => ['field' => 'p.adi_soyadi', 'type' => 'string'],
                3 => ['field' => 'DATE(h.tarih)', 'type' => 'date'],
                8 => ['field' => 'DATE(h.tarih)', 'type' => 'date']
            ], $params, $whereSql);
        }

        $sql = "SELECT p.adi_soyadi as personel_adi, h.personel_id, DATE(h.tarih) as gun, COUNT(*) as adet, SUM(h.miktar) as toplam_miktar
                FROM demirbas_hareketler h
                INNER JOIN demirbas d ON h.demirbas_id = d.id
                LEFT JOIN personel p ON h.personel_id = p.id
                $whereSql
                GROUP BY h.personel_id, gun
                ORDER BY gun DESC, personel_adi ASC
                LIMIT $start, $length";

        $stmt = $Demirbas->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $data = [];
        foreach ($rows as $row) {
            $pAdi = $row->personel_adi ?: 'Genel Depo';
            $data[] = [
                "checkbox" => "",
                "id" => '-',
                "hareket_tipi" => '<span class="fw-medium text-dark"><i class="bx bx-user me-1 text-secondary"></i>' . htmlspecialchars((string) $pAdi, ENT_QUOTES, 'UTF-8') . '</span>',
                "demirbas_adi" => '<span class="fw-medium text-nowrap">' . date('d.m.Y', strtotime($row->gun)) . '</span>',
                "seri_no" => '-',
                "miktar" => '<span class="fw-semibold">' . (int)$row->toplam_miktar . '</span>',
                "lokasyon_personel" => '<span class="badge-group">' . (int) $row->adet . ' İşlem</span>',
                "aciklama" => '-',
                "tarih" => '<span class="text-nowrap">' . date('d.m.Y', strtotime($row->gun)) . '</span>',
                "islem" => '<div class="action-btn-group"><button type="button" class="btn btn-subtle-primary table-action-btn view-details-group" title="Detayları Göster" aria-label="Detayları Göster"><i class="bx bx-chevron-down"></i></button></div>',
                "DT_RowClass" => "group-row",
                "gun" => $row->gun,
                "personel_id" => $row->personel_id
            ];
        }

        $totalSql = "SELECT COUNT(*) FROM (SELECT h.id FROM demirbas_hareketler h INNER JOIN demirbas d ON h.demirbas_id = d.id $whereSql GROUP BY h.personel_id, DATE(h.tarih)) as sub";
        $stmtTotal = $Demirbas->db->prepare($totalSql);
        $stmtTotal->execute($params);
        $recordsFiltered = $stmtTotal->fetchColumn();

        echo json_encode([
            "draw" => intval($_POST['draw'] ?? 1),
            "recordsTotal" => (int)$recordsFiltered,
            "recordsFiltered" => (int)$recordsFiltered,
            "data" => $data
        ]);
        exit;
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Gruplanmış Hareket Detayı
if ($action == "sayac-depo-hareketleri-detay") {
    try {
        $gun = $_POST['gun'] ?? '';
        $personel_id = $_POST['personel_id'] ?? null;
        $status_filter = $_POST['status_filter'] ?? '';

        $params = [$_SESSION['firma_id'] ?? 0, $gun];
        $whereSql = " WHERE h.silinme_tarihi IS NULL AND d.firma_id = ? AND DATE(h.tarih) = ?";

        if ($personel_id === "null" || is_null($personel_id) || $personel_id === "") {
            $whereSql .= " AND h.personel_id IS NULL";
        } else {
            $whereSql .= " AND h.personel_id = ?";
            $params[] = $personel_id;
        }

        if ($status_filter === 'kaski') {
            // Detay listesi de ana listeyle aynı ayrımı kullansın.
            $whereSql .= " AND h.hareket_tipi <> 'iade'"
                . " AND (LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'"
                . " OR (h.hareket_tipi = 'sarf' AND (d.lokasyon = 'kaski' OR LOWER(COALESCE(d.durum, '')) = 'kaskiye teslim edildi')))";
        } elseif ($status_filter === 'depo') {
            $whereSql .= " AND (d.lokasyon = 'bizim_depo' OR h.hareket_tipi = 'iade')";
        } elseif ($status_filter === 'zimmet') {
            $whereSql .= " AND h.hareket_tipi = 'zimmet'";
        }

        $sql = "SELECT h.*, d.demirbas_adi, d.seri_no, p.adi_soyadi as personel_adi, d.lokasyon
                FROM demirbas_hareketler h
                INNER JOIN demirbas d ON h.demirbas_id = d.id
                LEFT JOIN personel p ON h.personel_id = p.id
                $whereSql
                ORDER BY h.tarih DESC, h.id DESC";

        $stmt = $Demirbas->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $html = '<div class="p-2 bg-light border-top border-bottom"><table class="table table-sm table-bordered table-hover align-middle mb-0 bg-white">';
        $html .= '<thead class="table-light"><tr>
                 <th class="text-center" style="width:30px"><i class="bx bx-check-square"></i></th>
                 <th style="width:60px">ID</th>
                 <th style="width:120px">İşlem</th>
                 <th>Sayaç / Demirbaş</th>
                 <th>Seri / Abone</th>
                 <th class="text-center" style="width:60px">Adet</th>
                 <th>Sorumlu / Yer</th>
                 <th>Açıklama</th>
                 <th class="text-center" style="width:60px">Saat</th>
                 <th class="text-center" style="width:80px">İşlem</th>
                 </tr></thead><tbody>';

        foreach ($rows as $row) {
            $tipBadge = DemirbasHareketModel::getHareketTipiBadge($row->hareket_tipi, $row->aciklama);
            $lokP = $row->personel_adi ?: ($row->lokasyon === 'kaski' ? 'Kaski Depo' : 'Bizim Depo');
            
            $displaySeriNo = $row->seri_no;
            $displayDemirbasAdi = $row->demirbas_adi;
            if (preg_match('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', $displayDemirbasAdi, $matches)) {
                $aboneNo = $matches[1];
                if (empty($displaySeriNo) || $displaySeriNo == '-') $displaySeriNo = $aboneNo;
                $displayDemirbasAdi = preg_replace('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', '', $displayDemirbasAdi);
            }

            $html .= '<tr>';
            $html .= '<td class="text-center"><div class="form-check d-flex justify-content-center m-0"><input class="form-check-input hareket-select" type="checkbox" value="' . $row->id . '"></div></td>';
            $html .= '<td>'.$row->id.'</td>';
            $html .= '<td>'.$tipBadge.'</td>';
            $html .= '<td>'.htmlspecialchars((string) $displayDemirbasAdi, ENT_QUOTES, 'UTF-8').'</td>';
            $html .= '<td class="text-nowrap">'.($displaySeriNo ? htmlspecialchars((string) $displaySeriNo, ENT_QUOTES, 'UTF-8') : '-').'</td>';
                        $html .= '<td class="text-center fw-bold text-primary">'.(int)$row->miktar.'</td>';
            $html .= '<td>'.htmlspecialchars((string) $lokP, ENT_QUOTES, 'UTF-8').'</td>';
                        $html .= '<td><small class="text-muted">'.htmlspecialchars($row->aciklama ?? '').'</small></td>';
            $html .= '<td class="text-center">'.date('H:i', strtotime($row->tarih)).'</td>';
            $html .= '<td class="text-center"><div class="action-btn-group">' . sayacAksiyonButonu('hareket-sil-btn', 'danger', 'bx-trash', 'Hareketi Sil', ['id' => (int) $row->id]) . '</div></td>';
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';

        jsonResponse("success", "Başarılı", ["html" => $html]);
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Demirbaş bilgilerini getir
if ($action == "demirbas-getir") {
    $id = Security::decrypt($_POST["demirbas_id"]);

    try {
        $data = $Demirbas->find($id);
        if ($data) {
            // Eski text alanlarını yeni ID alanlarına otomatik eşle (geriye uyumluluk)
            if (empty($data->otomatik_zimmet_is_emri_ids) && !empty($data->otomatik_zimmet_is_emri)) {
                $matchSql = $Demirbas->db->prepare("SELECT id FROM tanimlamalar WHERE TRIM(is_emri_sonucu) = ? AND grup = 'is_turu' AND firma_id = ? AND silinme_tarihi IS NULL LIMIT 1");
                $matchSql->execute([trim($data->otomatik_zimmet_is_emri), $_SESSION['firma_id']]);
                $matchId = $matchSql->fetchColumn();
                if ($matchId) {
                    $data->otomatik_zimmet_is_emri_ids = (string) $matchId;
                    $Demirbas->db->prepare("UPDATE demirbas SET otomatik_zimmet_is_emri_ids = ? WHERE id = ?")->execute([$matchId, $id]);
                }
            }
            if (empty($data->otomatik_iade_is_emri_ids) && !empty($data->otomatik_iade_is_emri)) {
                $matchSql = $Demirbas->db->prepare("SELECT id FROM tanimlamalar WHERE TRIM(is_emri_sonucu) = ? AND grup = 'is_turu' AND firma_id = ? AND silinme_tarihi IS NULL LIMIT 1");
                $matchSql->execute([trim($data->otomatik_iade_is_emri), $_SESSION['firma_id']]);
                $matchId = $matchSql->fetchColumn();
                if ($matchId) {
                    $data->otomatik_iade_is_emri_ids = (string) $matchId;
                    $Demirbas->db->prepare("UPDATE demirbas SET otomatik_iade_is_emri_ids = ? WHERE id = ?")->execute([$matchId, $id]);
                }
            }
            jsonResponse("success", "Başarılı", ["data" => $data]);
        } else {
            jsonResponse("error", "Demirbaş bulunamadı.");
        }
    } catch (PDOException $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Toplu Demirbaş Sil
if ($action == "bulk-demirbas-sil") {
    Gate::can('demirbas_toplu_islem_sil');
    $ids = $_POST["ids"] ?? [];
    
    // JSON dizesi olarak gelmiş olabilir (max_input_vars aşımı için stringified gönderiyoruz)
    if (!empty($ids) && is_string($ids)) {
        $ids = json_decode($ids, true) ?: [];
    }
    
    $allFiltered = intval($_POST["all_filtered"] ?? 0);

    if ($allFiltered === 1) {
        $tab = $_POST["tab"] ?? 'demirbas';
        $idsRaw = $tab === 'sayac_bizim_depo'
            ? $Demirbas->getDatatableIds(array_merge($_POST, ['lokasyon' => 'bizim_depo']), 'sayac')
            : $Demirbas->getFilteredIds($_POST, $tab);
        // Delete metodu encrypted id beklediği için encrypt edelim
        $ids = array_map(fn($id) => Security::encrypt($id), $idsRaw);
    }

    if (empty($ids)) {
        jsonResponse("error", "Lütfen silmek için en az bir kayıt seçin.");
    }

    // Büyük veriler için zaman limitini kaldır (11.000+ kayıt için)
    set_time_limit(0);

    try {
        $successCount = 0;
        $errorCount = 0;
        $hatalar = [];

        $Demirbas->db->beginTransaction();

        // Silinmeden önce detaylarını topla (günlük kaydı için)
        $details = [];
        $idsRawForDetails = array_map(fn($enc) => Security::decrypt($enc), $ids);
        if (!empty($idsRawForDetails)) {
            $placeholders = implode(',', array_fill(0, count($idsRawForDetails), '?'));
            $sqlDetails = $Demirbas->db->prepare("SELECT demirbas_adi, seri_no FROM demirbas WHERE id IN ($placeholders)");
            $sqlDetails->execute($idsRawForDetails);
            $details = $sqlDetails->fetchAll(PDO::FETCH_OBJ);
        }

        foreach ($ids as $enc_id) {
            $id = Security::decrypt($enc_id);
            if (!$id)
                continue;

            $zimmetler = $Zimmet->getByDemirbas($id);
            if (count($zimmetler) > 0) {
                $errorCount++;
                continue;
            }

            if ($Demirbas->delete($enc_id)) {
                $successCount++;
            } else {
                $errorCount++;
            }
        }

        $Demirbas->db->commit();

        if ($successCount > 0) {
            // Detaylı log mesajı oluştur
            $logItems = [];
            foreach ($details as $idx => $d) {
                if ($idx < 100) { // İlk 100 kaydı detaylı yaz
                    $logItems[] = $d->demirbas_adi . ($d->seri_no ? " (SN: " . $d->seri_no . ")" : "");
                } else {
                    $moreCount = count($details) - 100;
                    $logItems[] = "... ve $moreCount adet daha";
                    break;
                }
            }
            $detailStr = implode(", ", $logItems);

            $logMsg = "[$successCount] adet sayaç/demirbaş toplu silme işlemi ile sistemden silindi. Silinenler: $detailStr";
            if ($errorCount > 0) {
                $logMsg .= " | ($errorCount kayıt zimmet geçmişi sebebiyle silinemedi.)";
            }
            $SystemLog->logAction($_SESSION['id'], "Toplu Silme", $logMsg, SystemLogModel::LEVEL_CRITICAL);

            $msg = "$successCount kayıt başarıyla silindi.";
            if ($errorCount > 0) {
                $msg .= " ($errorCount kayıt zimmet geçmişi olduğu için silinemedi!)";
            }
            jsonResponse("success", $msg);
        } else {
            jsonResponse("error", "Seçilen kayıtlar zimmet geçmişi olduğu için silinemedi.");
        }
    } catch (Exception $ex) {
        if ($Demirbas->db->inTransaction()) {
            $Demirbas->db->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Toplu Hareket Sil
if ($action == "bulk-hareket-sil") {
    Gate::can('demirbas_toplu_islem_sil');
    $allFiltered = intval($_POST["all_filtered"] ?? 0);
    if ($allFiltered === 1) {
        // Pagination parametrelerini temizleyelim ki model tümünü çeksin
        unset($_POST['length'], $_POST['start']);
        $idsRaw = $Hareket->getFilteredIds($_POST);
        $ids = array_map(fn($id) => Security::encrypt($id), $idsRaw);
    } else {
        $ids = $_POST["ids"] ?? [];
        if (!empty($ids) && is_string($ids)) {
            $ids = json_decode($ids, true) ?: [];
        }
    }

    if (empty($ids)) {
        jsonResponse("error", "Lütfen silmek için en az bir kayıt seçin.");
    }

    // Zaman ve bellek limitlerini büyük işlemler için artır
    set_time_limit(0);
    ini_set('memory_limit', '512M');

    try {
        $successCount = 0;
        $errorCount = 0;
        $Demirbas->db->beginTransaction();

        foreach ($ids as $idEnc) {
            // ID şifreli olabilir (Tümünü Seç modunda) veya düz sayı olabilir (Sayfadaki seçimde)
            $id = is_numeric($idEnc) ? (int)$idEnc : (int)Security::decrypt($idEnc);
            if ($id <= 0) continue;

            // Revert state logic for Kaski deliveries and Personnel assignments
            $stmtH = $Demirbas->db->prepare("SELECT demirbas_id, aciklama, hareket_tipi, zimmet_id FROM demirbas_hareketler WHERE id = ?");
            $stmtH->execute([$id]);
            $hareket = $stmtH->fetch(PDO::FETCH_ASSOC);

            if ($hareket) {
                $aciklamaLower = mb_strtolower($hareket['aciklama'] ?? '', 'UTF-8');
                $tip = $hareket['hareket_tipi'] ?? '';
                $zimmetId = $hareket['zimmet_id'] ?? 0;

                if ($tip === 'zimmet' && $zimmetId > 0) {
                    // Zimmet silme işlemi (Stok ve durumu kendi içinde halleder)
                    $Zimmet->delete($zimmetId, false);
                } elseif (str_contains($aciklamaLower, 'kaski') && (str_contains($aciklamaLower, 'teslim') || str_contains($aciklamaLower, 'iade'))) {
                    // Kaski iadesini geri al
                    $Demirbas->db->prepare("UPDATE demirbas SET durum = 'aktif', lokasyon = 'bizim_depo', kaskiye_teslim_tarihi = NULL, kaskiye_teslim_eden = NULL, miktar = 1, kalan_miktar = 1 WHERE id = ?")->execute([$hareket['demirbas_id']]);
                }
            }

            $stmt = $Demirbas->db->prepare("UPDATE demirbas_hareketler SET silinme_tarihi = NOW(), silen_kisi_id = ? WHERE id = ?");
            if ($stmt->execute([$_SESSION['id'] ?? 0, $id])) {
                $successCount++;
            } else {
                $errorCount++;
            }
        }

        $Demirbas->db->commit();
        
        // Log kaydı
        $SystemLog->logAction($_SESSION['id'] ?? 0, "Toplu Hareket Silme", "[$successCount] adet sayaç hareket kaydı toplu olarak silindi.", SystemLogModel::LEVEL_CRITICAL);

        jsonResponse("success", "$successCount adet hareket kaydı başarıyla silindi. Kaski teslimatları geri alındı.");
    } catch (Exception $ex) {
        if ($Demirbas->db->inTransaction()) {
            $Demirbas->db->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Tekil Hareket Sil
if ($action == "hareket-sil" || $action == "gecmis-hareket-sil") {
    Gate::can('demirbas_toplu_islem_sil');
    $id = $_POST["hareket_id"] ?? $_POST["id"] ?? null;
    if (!$id) jsonResponse("error", "Geçersiz hareket ID.");

    try {
        // Revert state logic for Kaski deliveries and Personnel assignments
        $qHareket = $Demirbas->db->prepare("SELECT demirbas_id, aciklama, hareket_tipi, zimmet_id FROM demirbas_hareketler WHERE id = ?");
        $qHareket->execute([$id]);
        $hareket = $qHareket->fetch(PDO::FETCH_ASSOC);

        if ($hareket) {
            $aciklamaLower = mb_strtolower($hareket['aciklama'] ?? '', 'UTF-8');
            $tip = $hareket['hareket_tipi'] ?? '';
            $zimmetId = $hareket['zimmet_id'] ?? 0;

            if ($tip === 'zimmet' && $zimmetId > 0) {
                // Zimmet silme işlemi (Stok ve durumu kendi içinde halleder)
                $Zimmet->delete($zimmetId, false);
            } elseif (str_contains($aciklamaLower, 'kaski') && (str_contains($aciklamaLower, 'teslim') || str_contains($aciklamaLower, 'iade'))) {
                // Meter is back in stock
                $Demirbas->db->prepare("UPDATE demirbas SET durum = 'aktif', lokasyon = 'bizim_depo', kaskiye_teslim_tarihi = NULL, kaskiye_teslim_eden = NULL, miktar = 1, kalan_miktar = 1 WHERE id = ?")->execute([$hareket['demirbas_id']]);
            }
        }

        $stmt = $Demirbas->db->prepare("UPDATE demirbas_hareketler SET silinme_tarihi = NOW(), silen_kisi_id = ? WHERE id = ?");
        if ($stmt->execute([$_SESSION['id'] ?? 0, $id])) {
            jsonResponse("success", "Hareket kaydı silindi ve işlem geri alındı.");
        } else {
            jsonResponse("error", "Silme işlemi başarısız.");
        }
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Demirbaş Sil
if ($action == "demirbas-sil") {
    $id = $_POST["id"] ?? null;

    try {
        $zimmetler = $Zimmet->getByDemirbas(Security::decrypt($id));
        if (count($zimmetler) > 0) {
            jsonResponse("error", "Bu demirbaşın zimmet geçmişi (aktif veya eski) bulunmaktadır. Geçmiş verilerin korunması için silme işlemine izin verilmez. Bunun yerine durumunu 'pasif' olarak güncelleyebilirsiniz.");
        }

        $result = $Demirbas->delete($id);
        if ($result === true) {
            jsonResponse("success", "Demirbaş başarıyla silindi.");
        } else {
            jsonResponse("error", "Silme işlemi başarısız.");
        }
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Demirbaş listesi (Server-side Datatables)
if ($action == "demirbas-listesi") {
    try {
        $tab = $_POST['tab'] ?? 'demirbas';

        $result = $Demirbas->getDatatableList($_POST, $tab);
        $start = intval($_POST['start'] ?? 0);

        $isSayacDepo = ($tab === 'sayac' && ($_POST['lokasyon'] ?? '') === 'bizim_depo');

        $data = [];
        foreach ($result['data'] as $d) {
            $start++;
            if ($isSayacDepo) {
                $data[] = sayacDepoSatiri($d);
                continue;
            }
            if (!empty($d->id)) {
                // DOM Parsing just to extract td contents cleanly is overkill
                // Let's implement it better: we just return data arrays and datatable renders it,
                // OR we can just return what we expect. Let's return the columns directly.

                $enc_id = Security::encrypt($d->id);
                $miktar = (isset($d->miktar) && $d->miktar > 0) ? $d->miktar : (($tab === 'sayac') ? 1 : ($d->miktar ?? 1));
                $kalan = $d->kalan_miktar ?? 1;
                $minStok = $d->minimun_stok_uyari_miktari ?? 0;

                // Stok durumu badge
                $isIsimHurda = str_contains(mb_strtolower($d->demirbas_adi, 'UTF-8'), 'hurda');
                if ($isIsimHurda) {
                    $stokBadge = '<span class="badge" style="background: #ef4444; color: #fff; padding: 4px 8px; border-radius: 6px; font-weight: 700;">Hurda (' . (int)$kalan . '/' . (int)$miktar . ')</span>';
                } else {
                    if ($kalan == 0) {
                        $stokBadge = '<span class="badge" style="background: #ef4444; color: #fff; padding: 4px 8px; border-radius: 6px; font-weight: 700;">Stok Yok</span>';
                    } elseif ($minStok > 0 && $kalan <= $minStok) {
                        $stokBadge = '<span class="badge" style="background: #ef4444; color: #fff; padding: 4px 8px; border-radius: 6px; font-weight: 700;">Stok Azaldı (' . $kalan . '/' . $miktar . ')</span>';
                    } elseif ($kalan < $miktar) {
                        $stokBadge = '<span class="badge" style="background: #f59e0b; color: #fff; padding: 4px 8px; border-radius: 6px; font-weight: 700;"> ' . $kalan . '/' . $miktar . '</span>';
                    } else {
                        $stokBadge = '<span class="badge" style="background: #10b981; color: #fff; padding: 4px 8px; border-radius: 6px; font-weight: 700;">' . $kalan . '/' . $miktar . '</span>';
                    }
                }

                // Durum badge (İsimde 'hurda' geçiyorsa otomatik hurda say)
                $durumText = $d->durum ?? 'aktif';
                if (strtolower($durumText) === 'aktif' && $kalan <= 0) {
                    $durumText = 'personelde';
                }
                $isSayacTab = ($tab === 'sayac');
                $isIsimHurda = str_contains(mb_strtolower($d->demirbas_adi, 'UTF-8'), 'hurda');
                
                if ($isIsimHurda) {
                    $durumBadge = '<span class="badge" style="background: #ef4444; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;">Hurda</span>';
                    $durumText = 'hurda';
                } else {
                    $durumMap = [
                        'aktif' => '<span class="badge" style="background: #10b981; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;">' . ($isSayacTab ? 'Yeni' : 'Boşta') . '</span>',
                        'pasif' => '<span class="badge" style="background: #64748b; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;">Pasif</span>',
                        'arizali' => '<span class="badge" style="background: #f59e0b; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;">Arızalı</span>',
                        'hurda' => '<span class="badge" style="background: #ef4444; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;">Hurda</span>',
                        'personelde' => '<span class="badge" style="background: #f59e0b; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;">Personelde</span>',
                        'kaskiye teslim edildi' => '<span class="badge" style="background: #06b6d4; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;">KASKİ\'ye İade Edildi</span>',
                    ];
                    $durumBadge = $durumMap[strtolower($durumText)] ?? '<span class="badge bg-soft-secondary text-secondary">' . $durumText . '</span>';
                }

                $actions = '';

                // Dropdown menu for actions
                if ($tab === 'sayac' || $tab === 'aparat' || $tab === 'demirbas') {
                    $actions = '<div class="dropdown d-inline-block">
                                    <button class="btn btn-soft-secondary btn-sm dropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bx bx-dots-horizontal-rounded"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0">';

                    if ($tab === 'sayac' && $kalan > 0) {
                        $actions .= '<li><a class="dropdown-item py-2 sayac-kasiye-teslim text-info" href="javascript:void(0);" data-id="' . $enc_id . '" data-name="' . htmlspecialchars($d->demirbas_adi) . '">
                                        <i class="bx bx-buildings me-2"></i> Kaskiye Teslim Et
                                    </a></li>';
                        $actions .= '<li><hr class="dropdown-divider"></li>';
                    }

                    if ($kalan > 0) {
                        $actions .= '<li><a class="dropdown-item py-2 zimmet-ver text-warning" href="javascript:void(0);" data-id="' . $enc_id . '" data-raw-id="' . $d->id . '" data-name="' . htmlspecialchars($d->demirbas_adi) . '" data-kalan="' . $kalan . '">
                                        <i class="bx bx-transfer me-2"></i> Zimmet Ver
                                    </a></li>';
                    }

                    $actions .= '<li><a class="dropdown-item py-2 duzenle text-primary" href="javascript:void(0);" data-id="' . $enc_id . '">
                                    <i class="bx bx-edit me-2"></i> Düzenle
                                </a></li>';

                    $actions .= '<li><a class="dropdown-item py-2 demirbas-gecmis text-dark" href="javascript:void(0);" data-raw-id="' . $d->id . '" data-id="' . $enc_id . '" data-name="' . htmlspecialchars($d->demirbas_adi) . '">
                                    <i class="bx bx-history me-2"></i> İşlem Geçmişi
                                </a></li>';

                    $actions .= '<li><hr class="dropdown-divider"></li>';

                    $actions .= '<li><a class="dropdown-item py-2 demirbas-sil text-danger" href="javascript:void(0);" data-id="' . $enc_id . '" data-name="' . htmlspecialchars($d->demirbas_adi) . '">
                                    <i class="bx bx-trash me-2"></i> Sil
                                </a></li>';

                    $actions .= '</ul></div>';
                } else {
                    // Fallback for other tabs if any
                    if ($tab === 'sayac' && $kalan > 0) {
                        $actions .= '<button type="button" class="btn btn-sm btn-soft-info waves-effect waves-light sayac-kasiye-teslim" data-id="' . $enc_id . '" data-name="' . htmlspecialchars($d->demirbas_adi) . '" title="Kaskiye Teslim"><i class="bx bx-buildings"></i></button> ';
                    }

                    if ($kalan > 0) {
                        $actions .= '<button type="button" class="btn btn-sm btn-soft-warning waves-effect waves-light zimmet-ver" data-id="' . $enc_id . '" data-raw-id="' . $d->id . '" data-name="' . htmlspecialchars($d->demirbas_adi) . '" data-kalan="' . $kalan . '" title="Zimmet Ver"><i class="bx bx-transfer"></i></button> ';
                    }

                    $actions .= '<button type="button" class="btn btn-sm btn-soft-primary waves-effect waves-light duzenle" data-id="' . $enc_id . '" title="Düzenle"><i class="bx bx-edit"></i></button> ';
                    $actions .= '<button type="button" class="btn btn-sm btn-soft-dark waves-effect waves-light demirbas-gecmis" data-raw-id="' . $d->id . '" data-id="' . $enc_id . '" data-name="' . htmlspecialchars($d->demirbas_adi) . '" title="İşlem Geçmişi"><i class="bx bx-history"></i></button> ';
                    $actions .= '<button type="button" class="btn btn-sm btn-soft-danger waves-effect waves-light demirbas-sil" data-id="' . $enc_id . '" data-name="' . htmlspecialchars($d->demirbas_adi) . '" title="Sil"><i class="bx bx-trash"></i></button>';
                }

                // Determine Kaskiye Teslim button for Sayac vs others
                $katBadgesHtml = '<span class="badge bg-soft-primary text-primary">' . ($d->kategori_adi ?? 'Kategorisiz') . '</span>';

                // Abone No ayıklama ve Seri No sütununa taşıma
                $displaySeriNo = $d->seri_no ?? '-';
                $displayDemirbasAdi = $d->demirbas_adi;
                $isAbone = false;
                
                if (preg_match('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', $displayDemirbasAdi, $matches)) {
                    $aboneNo = $matches[1];
                    if (empty($d->seri_no) || $d->seri_no == '-') {
                        $displaySeriNo = $aboneNo;
                        $isAbone = true;
                    }
                    $displayDemirbasAdi = preg_replace('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', '', $displayDemirbasAdi);
                }

                $markaHtml = '<div>' . ($d->marka ?? '-') . ' ' . ($d->model ?? '') . '</div><small class="text-muted">' . ($d->seri_no ? 'SN: ' . $d->seri_no : ($isAbone ? 'Abone: ' . $displaySeriNo : '')) . '</small>';
                
                $imgHtml = '';
                if (!empty($d->resim_yolu) && file_exists(dirname(__DIR__, 2) . '/' . $d->resim_yolu)) {
                    $imgHtml = '<img src="' . htmlspecialchars($d->resim_yolu) . '" class="demirbas-img-thumb" alt="">';
                } else {
                    $imgHtml = '<div class="d-flex align-items-center justify-content-center bg-light text-secondary rounded border" style="width: 38px; height: 38px; min-width: 38px; box-shadow: 0 2px 4px rgba(0,0,0,0.05);"><i class="bx bx-package fs-4"></i></div>';
                }
                $demirbasAdiHtml = '<div class="demirbas-info-box">' . $imgHtml . '<div class="ms-2"><a href="#" data-id="' . $enc_id . '" class="text-dark duzenle fw-medium">' . htmlspecialchars($displayDemirbasAdi) . '</a></div></div>';

                $data[] = [
                    "DT_RowId" => "row-" . $enc_id,
                    "DT_RowData" => [
                        "id" => $enc_id,
                        "kat-adi" => $d->kategori_adi ?? 'Kategorisiz',
                        "durum" => strtolower($durumText),
                        "bosta" => ($kalan > 0) ? '1' : '0',
                        "zimmetli" => ($kalan < $miktar) ? '1' : '0'
                    ],
                    "checkbox" => '
                                <div class="custom-checkbox-container d-inline-block">
                                    <input type="checkbox" class="custom-checkbox-input sayac-select" value="' . $enc_id . '" id="chk_' . $d->id . '">
                                    <label class="custom-checkbox-label" for="chk_' . $d->id . '"></label>
                                </div>',
                    "sira_no" => '<div class="text-center">' . $start . '</div>',
                    "id" => '<div class="text-center">' . $start . '</div>',
                    "demirbas_no" => '<div class="text-center">' . ($d->demirbas_no ?? '-') . '</div>',
                    "kategori_adi" => $katBadgesHtml,
                    "demirbas_adi" => $demirbasAdiHtml,
                    "marka_model" => $markaHtml,
                    "marka_sade" => '<div>' . ($d->marka ?? '-') . ' ' . ($d->model ?? '') . '</div>',
                    "seri_no" => $displaySeriNo,
                    "stok" => '<div class="text-center">' . $stokBadge . '</div>',
                    "durum" => '<div class="text-center">' . $durumBadge . '</div>',
                    "tutar" => '<div class="text-end">' . Helper::formattedMoney($d->edinme_tutari ?? 0) . ' ₺' . '</div>',
                    "tarih" => (($d->edinme_tarihi ? date('d.m.Y', strtotime($d->edinme_tarihi)) : ($d->kayit_tarihi ? date('d.m.Y', strtotime($d->kayit_tarihi)) : '-'))),
                    "islemler" => '<div class="text-center text-nowrap">' . $actions . '</div>'
                ];
            }
        }

        echo json_encode([
            "draw" => intval($_POST['draw'] ?? 0),
            "recordsTotal" => $result['recordsTotal'],
            "recordsFiltered" => $result['recordsFiltered'],
            "data" => $data
        ]);
        exit;
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Toplu Kaskiye Teslim
if ($action == "bulk-kasiye-teslim") {
    try {
        $ids_raw = $_POST["ids"] ?? [];
        $tarih = $_POST["tarih"] ?? date('d.m.Y');
        $teslim_eden_id = intval($_POST["teslim_eden"] ?? ($_SESSION['personel_id'] ?? 0));
        $teslim_eden = $_SESSION["adi_soyadi"] ?? 'Sistem Kullanıcısı';
        if ($teslim_eden_id > 0) {
            $pName = $Demirbas->db->query("SELECT adi_soyadi FROM personel WHERE id = $teslim_eden_id")->fetchColumn();
            if ($pName) $teslim_eden = $pName;
        }
        $aciklama = $_POST["aciklama"] ?? null;

        if (empty($ids_raw) || empty($tarih)) {
            jsonResponse("error", "Lütfen en az bir sayaç seçin ve tarih girin.");
        }
        if ($teslim_eden_id <= 0) {
            jsonResponse("error", "Lütfen teslim eden personeli seçin.");
        }

        $formatted_tarih = Date::Ymd($tarih, 'Y-m-d');
        $successCount = 0;
        $errorCount = 0;

        $Demirbas->db->beginTransaction();

        $sqlUpdate = $Demirbas->db->prepare("UPDATE demirbas SET durum = 'Kaskiye Teslim Edildi', lokasyon = 'kaski', kaskiye_teslim_tarihi = ?, kaskiye_teslim_eden = ?, aciklama = ?, kalan_miktar = 0, miktar = 0 WHERE id = ?");
        $sqlMov = $Demirbas->db->prepare("INSERT INTO demirbas_hareketler (demirbas_id, hareket_tipi, miktar, tarih, aciklama, islem_yapan_id, kaynak, personel_id) VALUES (?, 'sarf', ?, ?, ?, ?, 'sistem', ?)");

        foreach ($ids_raw as $enc_id) {
            $id = Security::decrypt($enc_id);
            if (!$id)
                continue;

            $demirbas = $Demirbas->find($id);
            if (!$demirbas)
                continue;

            $teslimMiktari = (int)($demirbas->kalan_miktar ?? $demirbas->miktar ?? 0);
            if ($teslimMiktari <= 0) {
                $teslimMiktari = (int)($demirbas->miktar ?? 0);
            }
            if ($teslimMiktari <= 0) {
                $teslimMiktari = 1;
            }

            $sqlUpdate->execute([$formatted_tarih, $teslim_eden, ($aciklama ?? null), $id]);
            $desc = "KASKİ'ye Teslim. Teslim Eden: $teslim_eden. " . ($aciklama ? "Not: $aciklama" : "");
            // Teslim eden sadece bilgilendirme amaçlıdır.
            $sqlMov->execute([$id, $teslimMiktari, $formatted_tarih, $desc, ($_SESSION['id'] ?? 0), null]);
            
            $successCount++;
        }

        $Demirbas->db->commit();

        jsonResponse("success", "$successCount sayaç başarıyla Kaskiye teslim edildi.");
    } catch (Exception $ex) {
        if ($Demirbas->db->inTransaction()) {
            $Demirbas->db->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// ============== ZİMMET İŞLEMLERİ ==============

// Zimmet listesini getir
if ($action == "zimmet-listesi") {
    try {
        $result = $Zimmet->getDatatableList($_POST);

        // Aparat zimmetleri için hareket toplamlarını tek sorguda çek (N+1 önleme)
        $hareketOzetMap = [];
        $zimmetIds = array_map(fn($row) => (int) ($row->id ?? 0), $result['data'] ?? []);
        $zimmetIds = array_values(array_filter($zimmetIds));
        if (!empty($zimmetIds)) {
            $placeholders = implode(',', array_fill(0, count($zimmetIds), '?'));
            $sqlHareketOzet = $Demirbas->db->prepare(" 
                SELECT 
                    zimmet_id,
                    COALESCE(SUM(CASE WHEN hareket_tipi = 'iade' AND (aciklama IS NULL OR aciklama NOT LIKE '[DEPO_IADE]%') THEN miktar ELSE 0 END), 0) as toplam_saha_iade,
                    COALESCE(SUM(CASE WHEN hareket_tipi = 'iade' AND aciklama LIKE '[DEPO_IADE]%' THEN miktar ELSE 0 END), 0) as toplam_depo_iade,
                    COALESCE(SUM(CASE WHEN hareket_tipi = 'sarf' THEN miktar ELSE 0 END), 0) as toplam_sarf,
                    COALESCE(SUM(CASE WHEN hareket_tipi = 'kayip' THEN miktar ELSE 0 END), 0) as toplam_kayip
                FROM demirbas_hareketler
                WHERE silinme_tarihi IS NULL AND zimmet_id IN ($placeholders)
                GROUP BY zimmet_id
            ");
            $sqlHareketOzet->execute($zimmetIds);
            $hareketRows = $sqlHareketOzet->fetchAll(PDO::FETCH_OBJ);
            foreach ($hareketRows as $hr) {
                $hareketOzetMap[(int) $hr->zimmet_id] = [
                    'saha_iade' => (int) ($hr->toplam_saha_iade ?? 0),
                    'depo_iade' => (int) ($hr->toplam_depo_iade ?? 0),
                    'sarf' => (int) ($hr->toplam_sarf ?? 0),
                    'kayip' => (int) ($hr->toplam_kayip ?? 0)
                ];
            }
        }

        $data = [];
        foreach ($result['data'] as $z) {
            $enc_id = Security::encrypt($z->id);
            $teslimTarihi = date('d.m.Y', strtotime($z->teslim_tarihi));

            // Aparat kategorisi kontrolü
            $katAdiLower = mb_strtolower($z->kategori_adi ?? '', 'UTF-8');
            $isAparat = str_contains($katAdiLower, 'aparat');
            $effectiveDurum = $z->durum;

            // Aparatlar için etkin durumu hareket bakiyesine göre hesapla
            if ($isAparat && !in_array($z->durum, ['kayip', 'arizali'], true)) {
                $hz = $hareketOzetMap[(int) $z->id] ?? ['saha_iade' => 0, 'depo_iade' => 0, 'sarf' => 0, 'kayip' => 0];
                $aparatKalan = (int) ($z->teslim_miktar ?? 0)
                    + (int) ($hz['saha_iade'] ?? 0)
                    - (int) ($hz['depo_iade'] ?? 0)
                    - ((int) ($hz['sarf'] ?? 0) + (int) ($hz['kayip'] ?? 0));
                $effectiveDurum = $aparatKalan > 0 ? 'teslim' : 'iade';
            }

            // Durum badge - Aparat kategorisi için "İade Edildi" yerine "Tüketildi"
            if ($isAparat) {
                $durumBadges = [
                    'teslim' => '<span class="badge zimmet-detay" style="cursor:pointer; background: #f59e0b; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;" data-id="' . $enc_id . '">Zimmetli</span>',
                    'iade' => '<span class="badge zimmet-detay" style="cursor:pointer; background: #ef4444; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;" data-id="' . $enc_id . '">Tüketildi</span>',
                    'kayip' => '<span class="badge zimmet-detay" style="cursor:pointer; background: #ef4444; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;" data-id="' . $enc_id . '">Kayıp</span>',
                    'arizali' => '<span class="badge zimmet-detay" style="cursor:pointer; background: #64748b; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;" data-id="' . $enc_id . '">Arızalı</span>'
                ];
            } else {
                $durumBadges = [
                    'teslim' => '<span class="badge zimmet-detay" style="cursor:pointer; background: #f59e0b; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;" data-id="' . $enc_id . '">Zimmetli</span>',
                    'iade' => '<span class="badge zimmet-detay" style="cursor:pointer; background: #10b981; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;" data-id="' . $enc_id . '">İade Edildi</span>',
                    'kayip' => '<span class="badge zimmet-detay" style="cursor:pointer; background: #ef4444; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;" data-id="' . $enc_id . '">Kayıp</span>',
                    'arizali' => '<span class="badge zimmet-detay" style="cursor:pointer; background: #64748b; color: #fff; padding: 5px 12px; border-radius: 50px; font-weight: 600;" data-id="' . $enc_id . '">Arızalı</span>'
                ];
            }
            $durumBadge = $durumBadges[$effectiveDurum] ?? '<span class="badge bg-info">Bilinmiyor</span>';

            // Sayaç kategorisi kontrolü
            $isSayac = str_contains($katAdiLower, 'sayaç') || str_contains($katAdiLower, 'sayac');

            $iadeButton = '';
            if ($effectiveDurum === 'teslim') {
                if ($isAparat) {
                    $iadeButton = '
                        <a href="#" data-id="' . $enc_id . '" data-demirbas="' . htmlspecialchars($z->demirbas_adi) . '" data-personel="' . htmlspecialchars($z->personel_adi) . '" data-miktar="' . $z->teslim_miktar . '" data-is-aparat="1" data-is-sayac="0" data-islem-turu="tuketim" class="dropdown-item zimmet-iade">
                            <span class="mdi mdi-minus-circle font-size-18 text-info me-1"></span> Tüketildi İşaretle
                        </a>
                        <a href="#" data-id="' . $enc_id . '" data-demirbas="' . htmlspecialchars($z->demirbas_adi) . '" data-personel="' . htmlspecialchars($z->personel_adi) . '" data-miktar="' . $z->teslim_miktar . '" data-is-aparat="1" data-is-sayac="0" data-islem-turu="depo_iade" class="dropdown-item zimmet-iade">
                            <span class="mdi mdi-warehouse font-size-18 text-success me-1"></span> Depoya İade Al
                        </a>';
                } else {
                    $iadeButton = '<a href="#" data-id="' . $enc_id . '" data-demirbas="' . htmlspecialchars($z->demirbas_adi) . '" data-personel="' . htmlspecialchars($z->personel_adi) . '" data-miktar="' . $z->teslim_miktar . '" data-is-aparat="0" data-is-sayac="' . ($isSayac ? '1' : '0') . '" data-islem-turu="iade" class="dropdown-item zimmet-iade">
                        <span class="mdi mdi-undo font-size-18 text-success me-1"></span> İade Al
                    </a>';
                }
            }


            $actions = '<div class="dropdown">
                            <a class="dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                                <i class="bx bx-dots-vertical-rounded font-size-24 text-dark"></i>
                            </a>
                            <div class="dropdown-menu dropdown-menu-end">
                                ' . $iadeButton . '
                                <a href="#" data-id="' . $enc_id . '" class="dropdown-item zimmet-duzenle">
                                    <span class="mdi mdi-pencil font-size-18 text-primary me-1"></span> Düzenle
                                </a>
                                <a href="#" data-id="' . $enc_id . '" class="dropdown-item zimmet-detay">
                                    <span class="mdi mdi-eye font-size-18 text-info me-1"></span> Detay
                                </a>
                                ' . ($effectiveDurum !== 'iade' ? '
                                <a href="#" class="dropdown-item zimmet-sil" data-id="' . $enc_id . '">
                                    <span class="mdi mdi-delete font-size-18 text-danger me-1"></span> Sil
                                </a>' : '') . '
                            </div>
                        </div>';

            $disabledCheckbox = ($effectiveDurum === 'iade') ? 'disabled' : '';
            $mukerrerSeri = (int) ($z->mukerrer_seri ?? 0) === 1;
            $seriNo = trim((string) ($z->seri_no ?? ''));
            $mukerrerUyari = $mukerrerSeri
                ? '<div class="mt-1"><span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-size-10 fw-semibold"><i class="bx bx-error-circle me-1"></i>Mükerrer seri numarası</span></div>'
                : '';
            $data[] = [
                "checkbox" => '
                    <div class="custom-checkbox-container">
                        <input type="checkbox" ' . $disabledCheckbox . ' class="custom-checkbox-input zimmet-select" id="zimmet_check_' . $z->id . '" value="' . $enc_id . '">
                        <label for="zimmet_check_' . $z->id . '" class="custom-checkbox-label"></label>
                    </div>',
                "id" => $z->id,
                "enc_id" => $enc_id,
                "kategori_adi" => '<span class="badge bg-soft-primary text-primary">' . ($z->kategori_adi ?? '-') . '</span>',
                "demirbas_adi" => ($z->demirbas_adi ?? '-'),
                "marka_model" => '<div>' . htmlspecialchars(($z->marka ?? '-') . ' ' . ($z->model ?? ''), ENT_QUOTES, 'UTF-8') . '</div>'
                    . ($seriNo !== '' ? '<small class="text-muted">SN: ' . htmlspecialchars($seriNo, ENT_QUOTES, 'UTF-8') . '</small>' : '')
                    . $mukerrerUyari,
                "personel_adi" => ($z->personel_adi ?? '-'),
                "seri_no" => $z->seri_no ?? '-',
                "mukerrer_seri" => $mukerrerSeri ? 1 : 0,
                "teslim_miktar" => '<div class="text-center">' . $z->teslim_miktar . '</div>',
                "teslim_tarihi" => $teslimTarihi,
                "durum" => '<div class="text-center">' . $durumBadge . '</div>',
                "islemler" => '<div class="text-center">' . $actions . '</div>'
            ];
        }

        echo json_encode([
            "draw" => intval($_POST['draw'] ?? 0),
            "recordsTotal" => $result['recordsTotal'],
            "recordsFiltered" => $result['recordsFiltered'],
            "data" => $data
        ]);
        exit;
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Zimmet Ver (Yeni zimmet kaydı)
if ($action == "zimmet-kaydet") {
    try {
        $demirbas_id = intval($_POST["demirbas_id"]);
        $data = [
            "demirbas_id" => $demirbas_id,
            "personel_id" => intval($_POST["personel_id"]),
            "teslim_tarihi" => Date::Ymd($_POST["teslim_tarihi"], 'Y-m-d'),
            "teslim_miktar" => intval($_POST["teslim_miktar"] ?? 1),
            "aciklama" => $_POST["aciklama"] ?? null,
            "teslim_eden_id" => $_SESSION["id"] ?? null
        ];

        $lastId = $Zimmet->zimmetVer($data);
        $decryptedZimmetId = (int) Security::decrypt($lastId);
        $son_kayit = $Zimmet->getTableRow($decryptedZimmetId);

        // Kategori Kontrolü (Sayaç ve Aparat olmasın)
        $d = $Demirbas->find($demirbas_id);
        $isSayac = false;
        $isAparat = false;
        if ($d && $d->kategori_id) {
            $katSql = $Zimmet->getDb()->prepare("SELECT tur_adi FROM tanimlamalar WHERE id = ? AND grup = 'demirbas_kategorisi' LIMIT 1");
            $katSql->execute([$d->kategori_id]);
            $katResult = $katSql->fetch(PDO::FETCH_OBJ);
            $katAdi = $katResult->tur_adi ?? '';
            $katAdiLower = mb_strtolower($katAdi, 'UTF-8');
            $isSayac = str_contains($katAdiLower, 'sayaç') || str_contains($katAdiLower, 'sayac');
            $isAparat = str_contains($katAdiLower, 'aparat');
        }

        $fotoMesaj = "";
        if (!$isSayac && !$isAparat && isset($_FILES['teslim_fotograflari'])) {
            // Son oluşturulan hareket_id değerini al
            $stmtHareket = $Zimmet->getDb()->prepare("SELECT id FROM demirbas_hareketler WHERE zimmet_id = ? AND hareket_tipi = 'zimmet' ORDER BY id DESC LIMIT 1");
            $stmtHareket->execute([$decryptedZimmetId]);
            $hareketId = (int) $stmtHareket->fetchColumn();

            $fotoSayisi = $zimmetFotoIsle($decryptedZimmetId, $hareketId, 'teslim_fotograflari', 'teslim');
            if ($fotoSayisi > 0) {
                $fotoMesaj = " {$fotoSayisi} adet teslim fotoğrafı şifreli olarak kaydedildi.";
            }
        }

        jsonResponse("success", "Zimmet işlemi başarıyla tamamlandı. Stok güncellendi." . $fotoMesaj, ["son_kayit" => $son_kayit]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Toplu Aparat Zimmet Kaydet
if ($action == "toplu-aparat-zimmet-kaydet") {
    try {
        $items = json_decode($_POST["items"] ?? "[]", true);
        $personel_id = intval($_POST["personel_id"] ?? 0);
        $teslim_tarihi = Date::Ymd($_POST["teslim_tarihi"], 'Y-m-d');
        $aciklama = $_POST["aciklama"] ?? null;

        if (empty($items)) {
            jsonResponse("error", "Zimmetlenecek aparat listesi boş.");
        }

        if ($personel_id <= 0) {
            jsonResponse("error", "Lütfen personel seçiniz.");
        }

        if (empty($teslim_tarihi)) {
            jsonResponse("error", "Teslim tarihi zorunludur.");
        }

        $Zimmet->getDb()->beginTransaction();
        $successCount = 0;
        $errorCount = 0;
        $errors = [];

        foreach ($items as $item) {
            $rawId = $item['demirbas_id'] ?? 0;
            // Eğer encrypted ise decrypt et, değilse direkt kullan
            $demirbas_id = is_numeric($rawId) ? intval($rawId) : intval(Security::decrypt($rawId));
            $miktar = intval($item['miktar'] ?? 1);

            if ($demirbas_id <= 0 || $miktar <= 0) {
                $errorCount++;
                $errors[] = "Geçersiz veri: ID=$demirbas_id, Miktar=$miktar";
                continue;
            }

            try {
                $data = [
                    "demirbas_id" => $demirbas_id,
                    "personel_id" => $personel_id,
                    "teslim_tarihi" => $teslim_tarihi,
                    "teslim_miktar" => $miktar,
                    "aciklama" => $aciklama,
                    "teslim_eden_id" => $_SESSION["id"] ?? null,
                    "kaynak" => "manuel"
                ];

                $Zimmet->zimmetVer($data);
                $successCount++;
            } catch (Exception $e) {
                $errorCount++;
                $errors[] = $e->getMessage();
            }
        }

        $Zimmet->getDb()->commit();

        $message = "$successCount adet aparat başarıyla zimmetlendi.";
        if ($errorCount > 0) {
            $message .= " $errorCount adet hata oluştu.";
        }

        jsonResponse("success", $message, ["toplam" => $successCount, "hatalar" => $errors]);
    } catch (Exception $ex) {
        if ($Zimmet->getDb()->inTransaction()) {
            $Zimmet->getDb()->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Koli Kontrol (Zimmet Modalı İçin)
if ($action == "sayac-seri-kontrol") {
    try {
        $seriler = $_POST['seriler'] ?? [];
        if (is_string($seriler)) {
            $seriler = json_decode($seriler, true) ?: [];
        }
        if (!is_array($seriler) || empty($seriler)) {
            jsonResponse("error", "Kontrol edilecek seri numarası bulunamadı.");
        }

        $durumlar = $Demirbas->getSayacSeriDurumlari($seriler);
        $ozet = ['uygun' => 0, 'uygunsuz' => 0];
        $veri = [];
        foreach ($durumlar as $seri => $d) {
            $d['durum'] === 'uygun' ? $ozet['uygun']++ : $ozet['uygunsuz']++;
            $veri[] = ['seri' => (string) $seri, 'durum' => $d['durum'], 'mesaj' => $d['mesaj']];
        }

        jsonResponse("success", "Kontrol tamamlandı.", ['data' => $veri, 'ozet' => $ozet]);
    } catch (Exception $ex) {
        error_log('sayac-seri-kontrol: ' . $ex->getMessage());
        jsonResponse("error", "Seri kontrolü yapılamadı.");
    }
}

if ($action == "koli-kontrol") {
    try {
        $seriler = json_decode($_POST["seriler"] ?? "[]", true);
        if (empty($seriler)) {
            jsonResponse("error", "Seri listesi boş.");
        }

        $records = $Demirbas->getZimmetCardsBySerials($seriler);

        // Aynı seri numarası birden fazla demirbaş kartında bulunabilir.
        // Tüm kartları koru; uygun olan kartı seçerken mükerrer sayısını da istemciye bildir.
        $dbResults = [];
        foreach ($records as $rec) {
            $dbResults[$rec['seri_no']][] = $rec;
        }

        $response = [];
        foreach ($seriler as $seri) {
            if (isset($dbResults[$seri])) {
                $seriRecords = $dbResults[$seri];
                $rec = null;
                foreach ($seriRecords as $candidate) {
                    $kalan = intval($candidate['kalan_miktar']);
                    $durum = strtolower($candidate['durum']);
                    if ($kalan > 0 && !in_array($durum, ['hurda', 'arizali'], true)) {
                        $rec = $candidate;
                        break;
                    }
                }

                if ($rec !== null) {
                    $response[$seri] = [
                        "status" => "ok",
                        "id" => $rec['id'],
                        "duplicate_count" => max(0, count($seriRecords) - 1)
                    ];
                } else {
                    $response[$seri] = [
                        "status" => "not_in_stock",
                        "id" => $seriRecords[0]['id'],
                        "duplicate_count" => max(0, count($seriRecords) - 1)
                    ];
                }
            } else {
                $response[$seri] = ["status" => "missing"];
            }
        }

        jsonResponse("success", "Kontrol tamamlandı", ["data" => $response]);

    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Zimmet Koli Kaydet (Çoklu Koli)
if ($action == "zimmet-koli-kaydet-coklu") {
    try {
        $koli_detaylari = json_decode($_POST["koli_detaylari"] ?? "[]", true);
        $koli_baslangiclar = json_decode($_POST["koli_baslangiclar"] ?? "[]", true);
        $personel_id = intval($_POST["personel_id"]);
        $teslim_tarihi = Date::Ymd($_POST["teslim_tarihi"], 'Y-m-d');
        $aciklama = $_POST["aciklama"] ?? null;

        if ((empty($koli_baslangiclar) && empty($koli_detaylari)) || $personel_id <= 0) {
            jsonResponse("error", "Eksik bilgi.");
        }

        $tumSeriler = [];
        $koliMap = []; // Hangi seri hangi koliye ait
        $koliTarihMap = []; // Hangi koli hangi tarihe ait

        if (!empty($koli_detaylari)) {
            foreach ($koli_detaylari as $detay) {
                $baslangic = $detay['baslangic'] ?? '';
                $tarih = $detay['tarih'] ?? '';
                if (!preg_match('/^(.*?)(\d+)$/', $baslangic, $matches)) continue;

                $prefix = $matches[1];
                $number = intval($matches[2]);
                $digits = strlen($matches[2]);

                $adet = intval($detay['adet'] ?? 10);
                for ($i = 0; $i < $adet; $i++) {
                    $nextNum = str_pad($number + $i, $digits, "0", STR_PAD_LEFT);
                    $seri = $prefix . $nextNum;
                    $tumSeriler[] = $seri;
                    $koliMap[$seri] = $baslangic;
                }
                $koliTarihMap[$baslangic] = $tarih ? Date::Ymd($tarih, 'Y-m-d') : $teslim_tarihi;
            }
        } else {
            foreach ($koli_baslangiclar as $baslangic) {
                if (!preg_match('/^(.*?)(\d+)$/', $baslangic, $matches)) continue;
                $prefix = $matches[1];
                $number = intval($matches[2]);
                $digits = strlen($matches[2]);
                for ($i = 0; $i < 10; $i++) {
                    $nextNum = str_pad($number + $i, $digits, "0", STR_PAD_LEFT);
                    $seri = $prefix . $nextNum;
                    $tumSeriler[] = $seri;
                    $koliMap[$seri] = $baslangic;
                }
                $koliTarihMap[$baslangic] = $teslim_tarihi;
            }
        }

        if (empty($tumSeriler)) {
            jsonResponse("error", "İşlenecek seri numarası bulunamadı.");
        }
        $tumSeriler = array_values(array_unique($tumSeriler));

        $records = $Demirbas->getZimmetCardsBySerials($tumSeriler);

        // Her seri için stokta bulunan tek bir kart seç. Aynı seri için tüm kartları
        // işlemek, transaction içinde yapay bir ikinci zimmet denemesine yol açıyordu.
        $dbRecordsMap = [];
        foreach ($records as $rec) {
            if ((int) $rec['kalan_miktar'] > 0 && !isset($dbRecordsMap[$rec['seri_no']])) {
                $dbRecordsMap[$rec['seri_no']] = $rec;
            }
        }

        $eksikSeriler = [];
        foreach ($tumSeriler as $seri) {
            if (!isset($dbRecordsMap[$seri]) || $dbRecordsMap[$seri]['kalan_miktar'] <= 0) {
                $eksikSeriler[] = $seri;
            }
        }

        if (!empty($eksikSeriler)) {
            jsonResponse("error", "Bazı sayaçlar stokta bulunamadı: " . implode(", ", array_slice($eksikSeriler, 0, 5)) . (count($eksikSeriler) > 5 ? "..." : ""));
        }

        // İşlem
        $Zimmet->getDb()->beginTransaction();
        $successCount = 0;

        foreach ($tumSeriler as $seri) {
            $rec = $dbRecordsMap[$seri];
            $koliBaslangic = $koliMap[$seri] ?? '?';
            $ozelTarih = $koliTarihMap[$koliBaslangic] ?? $teslim_tarihi;

            $data = [
                "demirbas_id" => $rec['id'],
                "personel_id" => $personel_id,
                "teslim_tarihi" => $ozelTarih,
                "teslim_miktar" => 1,
                "aciklama" => $aciklama ? "$aciklama (Koli: $koliBaslangic)" : "Koli: $koliBaslangic",
                "teslim_eden_id" => $_SESSION["id"] ?? null
            ];

            $Zimmet->zimmetVer($data);
            $successCount++;
        }

        $Zimmet->getDb()->commit();

        jsonResponse("success", "$successCount adet sayaç başarıyla zimmetlendi.");

    } catch (Exception $ex) {
        if ($Zimmet->getDb()->inTransaction()) {
            $Zimmet->getDb()->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Zimmet İade
if ($action == "zimmet-iade") {
    $zimmet_id = Security::decrypt($_POST["zimmet_id"]);

    try {
        $iade_tarihi = $_POST["iade_tarihi"];
        $iade_miktar = intval($_POST["iade_miktar"] ?? 1);
        $aciklama = $_POST["iade_aciklama"] ?? null;

        $zimmetKaydi = $Zimmet->find($zimmet_id);
        if (!$zimmetKaydi) {
            jsonResponse("error", "Zimmet kaydı bulunamadı.");
        }

        if ($iade_miktar <= 0) {
            jsonResponse("error", "İşlem miktarı en az 1 olmalıdır.");
        }

        $sqlKat = $Demirbas->db->prepare("SELECT COALESCE(k.tur_adi, '') as kategori_adi
                                          FROM demirbas d
                                          LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
                                          WHERE d.id = ? LIMIT 1");
        $sqlKat->execute([$zimmetKaydi->demirbas_id]);
        $kategoriAdi = (string) ($sqlKat->fetchColumn() ?? '');
        $isAparat = str_contains(mb_strtolower($kategoriAdi, 'UTF-8'), 'aparat');

        if ($isAparat) {
            // Aparat etkin bakiyesi: teslim + sahadan iade - depoya iade - sarf - kayıp
            $sqlOzet = $Demirbas->db->prepare(" 
                SELECT
                    COALESCE(SUM(CASE WHEN hareket_tipi = 'iade' AND (aciklama IS NULL OR aciklama NOT LIKE '[DEPO_IADE]%') THEN miktar ELSE 0 END), 0) as saha_iade,
                    COALESCE(SUM(CASE WHEN hareket_tipi = 'iade' AND aciklama LIKE '[DEPO_IADE]%' THEN miktar ELSE 0 END), 0) as depo_iade,
                    COALESCE(SUM(CASE WHEN hareket_tipi = 'sarf' THEN miktar ELSE 0 END), 0) as sarf,
                    COALESCE(SUM(CASE WHEN hareket_tipi = 'kayip' THEN miktar ELSE 0 END), 0) as kayip
                FROM demirbas_hareketler
                WHERE zimmet_id = ? AND silinme_tarihi IS NULL
            ");
            $sqlOzet->execute([$zimmet_id]);
            $ozet = $sqlOzet->fetch(PDO::FETCH_OBJ) ?: (object) ['saha_iade' => 0, 'depo_iade' => 0, 'sarf' => 0, 'kayip' => 0];

            $kalanAparat = (int) ($zimmetKaydi->teslim_miktar ?? 0)
                + (int) ($ozet->saha_iade ?? 0)
                - (int) ($ozet->depo_iade ?? 0)
                - (int) ($ozet->sarf ?? 0)
                - (int) ($ozet->kayip ?? 0);

            if ($kalanAparat <= 0) {
                jsonResponse("error", "Bu kayıtta tüketim için aktif aparat bakiyesi bulunmuyor.");
            }
            if ($iade_miktar > $kalanAparat) {
                jsonResponse("error", "İşlem miktarı personelin mevcut aparat bakiyesinden fazla olamaz. Mevcut: $kalanAparat");
            }
        } else {
            if ($zimmetKaydi->durum !== 'teslim') {
                jsonResponse("error", "Sadece aktif zimmet kayıtlarında işlem yapılabilir.");
            }
            $kalanZimmet = (int) ($zimmetKaydi->teslim_miktar ?? 0) - (int) ($zimmetKaydi->iade_miktar ?? 0);
            if ($iade_miktar > $kalanZimmet) {
                jsonResponse("error", "İşlem miktarı zimmette kalan miktardan fazla olamaz. Kalan: $kalanZimmet");
            }
        }

        if ($isAparat) {
            $result = $Zimmet->tuketimYap($zimmet_id, $iade_tarihi, $iade_miktar, $aciklama);
        } else {
            $result = $Zimmet->iadeYap($zimmet_id, $iade_tarihi, $iade_miktar, $aciklama);
        }

        if ($result) {
            if ($isAparat) {
                jsonResponse("success", "Tüketim işlemi başarıyla tamamlandı. Personel zimmeti güncellendi.");
            }

            // Demirbaş iade fotoğraflarını işle (Sayaç değilse)
            $isSayac = str_contains(mb_strtolower($kategoriAdi, 'UTF-8'), 'sayaç') || str_contains(mb_strtolower($kategoriAdi, 'UTF-8'), 'sayac');
            $fotoMesaj = "";
            if (!$isSayac && isset($_FILES['iade_fotograflari'])) {
                // Son oluşturulan iade hareket_id değerini al
                $stmtHareket = $Zimmet->getDb()->prepare("SELECT id FROM demirbas_hareketler WHERE zimmet_id = ? AND hareket_tipi = 'iade' ORDER BY id DESC LIMIT 1");
                $stmtHareket->execute([$zimmet_id]);
                $hareketId = (int) $stmtHareket->fetchColumn();

                $fotoSayisi = $zimmetFotoIsle($zimmet_id, $hareketId, 'iade_fotograflari', 'iade');
                if ($fotoSayisi > 0) {
                    $fotoMesaj = " {$fotoSayisi} adet iade fotoğrafı şifreli olarak kaydedildi.";
                }
            }

            jsonResponse("success", "İade işlemi başarıyla tamamlandı. Stok güncellendi." . $fotoMesaj);
        } else {
            jsonResponse("error", "İşlem başarısız.");
        }
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Aparat Depoya İade (personelden depoya geri alma)
if ($action == "zimmet-depoya-iade") {
    $zimmet_id = Security::decrypt($_POST["zimmet_id"] ?? '');

    try {
        $iade_tarihi = $_POST["iade_tarihi"] ?? date('d.m.Y');
        $iade_miktar = intval($_POST["iade_miktar"] ?? 1);
        $aciklama = trim($_POST["iade_aciklama"] ?? '');

        $zimmetKaydi = $Zimmet->find($zimmet_id);
        if (!$zimmetKaydi) {
            jsonResponse("error", "Zimmet kaydı bulunamadı.");
        }

        $sqlKat = $Demirbas->db->prepare("SELECT COALESCE(k.tur_adi, '') as kategori_adi
                                          FROM demirbas d
                                          LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
                                          WHERE d.id = ? LIMIT 1");
        $sqlKat->execute([$zimmetKaydi->demirbas_id]);
        $kategoriAdi = (string) ($sqlKat->fetchColumn() ?? '');
        $isAparat = str_contains(mb_strtolower($kategoriAdi, 'UTF-8'), 'aparat');
        if (!$isAparat) {
            jsonResponse("error", "Depoya iade alma işlemi sadece aparat kategorisinde kullanılabilir.");
        }

        if ($iade_miktar <= 0) {
            jsonResponse("error", "İade miktarı en az 1 olmalıdır.");
        }

        // Aparat etkin bakiyesini hesapla: teslim + sahadan iade - depoya iade - sarf - kayıp
        $sqlOzet = $Demirbas->db->prepare(" 
            SELECT
                COALESCE(SUM(CASE WHEN hareket_tipi = 'iade' AND (aciklama IS NULL OR aciklama NOT LIKE '[DEPO_IADE]%') THEN miktar ELSE 0 END), 0) as saha_iade,
                COALESCE(SUM(CASE WHEN hareket_tipi = 'iade' AND aciklama LIKE '[DEPO_IADE]%' THEN miktar ELSE 0 END), 0) as depo_iade,
                COALESCE(SUM(CASE WHEN hareket_tipi = 'sarf' THEN miktar ELSE 0 END), 0) as sarf,
                COALESCE(SUM(CASE WHEN hareket_tipi = 'kayip' THEN miktar ELSE 0 END), 0) as kayip
            FROM demirbas_hareketler
            WHERE zimmet_id = ? AND silinme_tarihi IS NULL
        ");
        $sqlOzet->execute([$zimmet_id]);
        $ozet = $sqlOzet->fetch(PDO::FETCH_OBJ) ?: (object) ['saha_iade' => 0, 'depo_iade' => 0, 'sarf' => 0, 'kayip' => 0];

        $kalanAparat = (int) ($zimmetKaydi->teslim_miktar ?? 0)
            + (int) ($ozet->saha_iade ?? 0)
            - (int) ($ozet->depo_iade ?? 0)
            - (int) ($ozet->sarf ?? 0)
            - (int) ($ozet->kayip ?? 0);

        if ($kalanAparat <= 0) {
            jsonResponse("error", "Sadece aktif zimmet kayıtlarında depoya iade yapılabilir.");
        }

        if ($iade_miktar > $kalanAparat) {
            jsonResponse("error", "İade miktarı personelin mevcut aparat bakiyesinden fazla olamaz. Mevcut: $kalanAparat");
        }

        $prefixAciklama = '[DEPO_IADE] ' . ($aciklama !== '' ? $aciklama : 'Aparat depoya iade alındı');
        $result = $Zimmet->iadeYap($zimmet_id, $iade_tarihi, $iade_miktar, $prefixAciklama);

        if ($result) {
            jsonResponse("success", "Depoya iade alma işlemi tamamlandı. Personel zimmeti azaldı, depo stoğu arttı.");
        }

        jsonResponse("error", "Depoya iade alma işlemi başarısız.");
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Hurda Sayaç - Personelin zimmetindeki hurda sayaçları getir
if ($action == "hurda-zimmet-listesi") {
    try {
        $personel_id = intval($_POST["personel_id"] ?? 0);
        if ($personel_id <= 0) {
            jsonResponse("error", "Geçersiz personel.");
        }

        // Sayaç kategorilerini bul
        $sqlKat = $Demirbas->db->prepare("SELECT id FROM tanimlamalar WHERE grup = 'demirbas_kategorisi' AND (LOWER(tur_adi) LIKE '%sayaç%' OR LOWER(tur_adi) LIKE '%sayac%') AND firma_id = ?");
        $sqlKat->execute([$_SESSION['firma_id']]);
        $sayacKatIds = $sqlKat->fetchAll(PDO::FETCH_COLUMN);

        if (empty($sayacKatIds)) {
            jsonResponse("success", "OK", ["data" => []]);
        }

        $katPlaceholders = implode(',', array_fill(0, count($sayacKatIds), '?'));
        $params = $sayacKatIds;
        $params[] = $personel_id;
        $params[] = $_SESSION['firma_id'];

        $sql = $Demirbas->db->prepare("
            SELECT z.id, z.teslim_miktar, z.teslim_tarihi,
                   d.demirbas_adi, d.marka, d.model, d.seri_no, d.durum as demirbas_durum,
                   (SELECT COALESCE(SUM(miktar), 0) FROM demirbas_hareketler WHERE zimmet_id = z.id AND hareket_tipi IN ('iade', 'sarf', 'kayip') AND silinme_tarihi IS NULL) as iade_miktar,
                   (z.teslim_miktar - (SELECT COALESCE(SUM(miktar), 0) FROM demirbas_hareketler WHERE zimmet_id = z.id AND hareket_tipi IN ('iade', 'sarf', 'kayip') AND silinme_tarihi IS NULL)) as kalan_miktar
            FROM demirbas_zimmet z
            INNER JOIN demirbas d ON z.demirbas_id = d.id
            WHERE d.kategori_id IN ($katPlaceholders) 
              AND z.personel_id = ?
              AND z.durum = 'teslim'
              AND d.firma_id = ?
              AND LOWER(d.durum) = 'hurda'
              AND z.silinme_tarihi IS NULL
            ORDER BY z.teslim_tarihi DESC
        ");
        $sql->execute($params);
        $zimmetler = $sql->fetchAll(PDO::FETCH_OBJ);

        $result = [];
        foreach ($zimmetler as $z) {
            if ($z->kalan_miktar <= 0)
                continue;
            $result[] = [
                "id" => Security::encrypt($z->id),
                "demirbas_adi" => $z->demirbas_adi,
                "marka_model" => trim(($z->marka ?? '') . ' ' . ($z->model ?? '')),
                "seri_no" => $z->seri_no ?? '-',
                "kalan_miktar" => $z->kalan_miktar,
                "teslim_tarihi" => date('d.m.Y', strtotime($z->teslim_tarihi)),
            ];
        }

        jsonResponse("success", "OK", ["data" => $result]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Hurda Sayaç İade Al (Personelden depoya)
if ($action == "hurda-sayac-iade") {
    try {
        $mode = $_POST["mode"] ?? "manual"; // manual veya select
        $directKaski = ($_POST["direct_kaski"] ?? '0') === '1';

        if ($mode === "select") {
            // Seçili zimmetlerden iade
            $selectedIds = json_decode($_POST["selected_ids"] ?? "[]", true);
            $iade_tarihi = $_POST["hurda_iade_tarihi"] ?? date('d.m.Y');
            $aciklama = $_POST["hurda_aciklama"] ?? null;

            if (empty($selectedIds)) {
                jsonResponse("error", "Lütfen en az bir hurda sayaç seçin.");
            }

            $Zimmet->getDb()->beginTransaction();
            $successCount = 0;

            foreach ($selectedIds as $enc_id) {
                $zimmet_id = Security::decrypt($enc_id);
                if (!$zimmet_id)
                    continue;

                $zimmetBilgi = $Zimmet->find($zimmet_id);
                if (!$zimmetBilgi || $zimmetBilgi->durum !== 'teslim')
                    continue;

                $kalanMiktar = (int) $zimmetBilgi->teslim_miktar - (int) ($zimmetBilgi->iade_miktar ?? 0);
                if ($kalanMiktar <= 0)
                    continue;

                if ($directKaski) {
                    $Zimmet->tuketimYap(
                        $zimmet_id,
                        $iade_tarihi,
                        $kalanMiktar,
                        $aciklama ? "[KASKI_TESLIM] Hurda Sayaç KASKI Teslim: " . $aciklama : "[KASKI_TESLIM] Hurda Sayaç KASKI Teslim"
                    );
                } else {
                    $Zimmet->iadeYap(
                        $zimmet_id,
                        $iade_tarihi,
                        $kalanMiktar,
                        $aciklama ? "Hurda Sayaç İade: " . $aciklama : "Hurda Sayaç İade (Manuel)",
                        null,
                        null,
                        'manuel'
                    );
                }
                $successCount++;
            }

            $Zimmet->getDb()->commit();
            if ($directKaski) {
                jsonResponse("success", "$successCount adet hurda sayaç başarıyla KASKI'ye teslim edildi.");
            }
            jsonResponse("success", "$successCount adet hurda sayaç başarıyla depoya iade alındı.");

        } else {
            // Manuel giriş (doğrudan depoya hurda sayaç ekle)
            $personel_id = intval($_POST["hurda_personel_id"] ?? 0);
            $iade_tarihi = $_POST["hurda_iade_tarihi"] ?? date('d.m.Y');
            $adet = intval($_POST["hurda_iade_adet"] ?? 1);
            $sayac_adi = $_POST["hurda_sayac_adi"] ?? '';
            $aciklama = $_POST["hurda_aciklama"] ?? null;

            if ($personel_id <= 0) {
                jsonResponse("error", "Lütfen bir personel seçin.");
            }
            if ($adet <= 0) {
                jsonResponse("error", "Adet en az 1 olmalıdır.");
            }

            // Sayaç kategori ID'sini bul
            $sqlKat = $Demirbas->db->prepare("SELECT id FROM tanimlamalar WHERE grup = 'demirbas_kategorisi' AND (LOWER(tur_adi) LIKE '%sayaç%' OR LOWER(tur_adi) LIKE '%sayac%') AND firma_id = ? LIMIT 1");
            $sqlKat->execute([$_SESSION['firma_id']]);
            $sayacKatId = $sqlKat->fetchColumn();

            if (!$sayacKatId) {
                jsonResponse("error", "Sayaç kategorisi bulunamadı. Lütfen tanımlamalardan bir sayaç kategorisi oluşturun.");
            }

            $formatted_tarih = Date::Ymd($iade_tarihi, 'Y-m-d');
            if (empty($sayac_adi)) {
                $sayac_adi = "Hurda Sayaç (Manuel İade)";
            }

            $personelAdi = null;
            if ($personel_id > 0) {
                $sqlPersonel = $Demirbas->db->prepare("SELECT adi_soyadi FROM personel WHERE id = ? LIMIT 1");
                $sqlPersonel->execute([$personel_id]);
                $personelAdi = $sqlPersonel->fetchColumn() ?: null;
            }

            $kayitAciklama = $aciklama ? "Manuel Hurda İade: " . $aciklama : "Manuel Hurda Sayaç İade";
            if (!empty($personelAdi)) {
                $kayitAciklama .= " (Teslim Eden: " . $personelAdi . ")";
            }

            $Demirbas->db->beginTransaction();

            if ($directKaski) {
                // Doğrudan KASKI: iade kaydı oluşturmadan tek adım sarf hareketi
                $sqlInsert = $Demirbas->db->prepare(" 
                    INSERT INTO demirbas 
                    (firma_id, kategori_id, demirbas_adi, miktar, kalan_miktar, durum, lokasyon, aciklama, kayit_yapan, edinme_tarihi, kaskiye_teslim_tarihi, kaskiye_teslim_eden)
                    VALUES (?, ?, ?, 0, 0, 'Kaskiye Teslim Edildi', 'kaski', ?, ?, ?, ?, ?)
                ");
                $sqlInsert->execute([
                    $_SESSION['firma_id'],
                    $sayacKatId,
                    $sayac_adi,
                    $kayitAciklama,
                    $_SESSION['id'] ?? null,
                    $formatted_tarih,
                    $formatted_tarih,
                    $personelAdi ?: null
                ]);
                $yeniDemirbasId = $Demirbas->db->lastInsertId();

                $kaskiAciklama = $aciklama ? "[KASKI_TESLIM] Manuel hurda KASKI teslim: " . $aciklama : "[KASKI_TESLIM] Manuel hurda KASKI teslim";
                if (!empty($personelAdi)) {
                    $kaskiAciklama .= " (Teslim Eden: " . $personelAdi . ")";
                }

                $sqlHareket = $Demirbas->db->prepare(" 
                    INSERT INTO demirbas_hareketler
                    (demirbas_id, hareket_tipi, miktar, tarih, aciklama, islem_yapan_id, kaynak, personel_id)
                    VALUES (?, 'sarf', ?, ?, ?, ?, 'manuel', ?)
                ");
                $sqlHareket->execute([
                    $yeniDemirbasId,
                    $adet,
                    $formatted_tarih,
                    $kaskiAciklama,
                    $_SESSION['id'] ?? 0,
                    null
                ]);
            } else {
                // Depoya alma: iade hareketi üretmeden sadece hurda stok kaydı oluştur
                $sqlInsert = $Demirbas->db->prepare(" 
                    INSERT INTO demirbas 
                    (firma_id, kategori_id, demirbas_adi, miktar, kalan_miktar, durum, lokasyon, aciklama, kayit_yapan, edinme_tarihi)
                    VALUES (?, ?, ?, ?, ?, 'hurda', 'bizim_depo', ?, ?, ?)
                ");
                $sqlInsert->execute([
                    $_SESSION['firma_id'],
                    $sayacKatId,
                    $sayac_adi,
                    $adet,
                    $adet,
                    $kayitAciklama,
                    $_SESSION['id'] ?? null,
                    $formatted_tarih
                ]);
                $yeniDemirbasId = $Demirbas->db->lastInsertId();

                // Personel bakiyesini düşürmek için iade hareketi oluştur
                $iadeAciklama = $aciklama ? "[HURDA_IADE] Manuel hurda depoya iade: " . $aciklama : "[HURDA_IADE] Manuel hurda depoya iade";
                if (!empty($personelAdi)) {
                    $iadeAciklama .= " (Teslim Eden: " . $personelAdi . ")";
                }
                $sqlHareket = $Demirbas->db->prepare("
                    INSERT INTO demirbas_hareketler
                    (demirbas_id, hareket_tipi, miktar, tarih, aciklama, islem_yapan_id, kaynak, personel_id)
                    VALUES (?, 'iade', ?, ?, ?, ?, 'manuel', ?)
                ");
                $sqlHareket->execute([
                    $yeniDemirbasId,
                    $adet,
                    $formatted_tarih,
                    $iadeAciklama,
                    $_SESSION['id'] ?? 0,
                    $personel_id
                ]);
            }

            $Demirbas->db->commit();

            if ($directKaski) {
                jsonResponse("success", "$adet adet hurda sayaç doğrudan KASKI'ye teslim edildi.", ["yeni_id" => Security::encrypt($yeniDemirbasId)]);
            }
            jsonResponse("success", "$adet adet hurda sayaç depoya başarıyla eklendi.", ["yeni_id" => Security::encrypt($yeniDemirbasId)]);
        }
    } catch (Exception $ex) {
        if ($Demirbas->db->inTransaction()) {
            $Demirbas->db->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Zimmet Sil
if ($action == "zimmet-sil") {
    $id = $_POST["id"] ?? null;

    try {
        // Zimmet bilgisini al
        $zimmet = $Zimmet->find(Security::decrypt($id));

        if (!$zimmet) {
            jsonResponse("error", "Zimmet kaydı bulunamadı.");
        }

        if ($zimmet->durum === 'iade') {
            jsonResponse("error", "İade alınmış (arşiv) kayıtları silemezsiniz.");
        }

        $result = $Zimmet->delete($id);
        if ($result === true) {
            jsonResponse("success", "Zimmet kaydı başarıyla silindi. Stok bilgisi güncellendi.");
        } else {
            jsonResponse("error", "Silme işlemi başarısız.");
        }
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Zimmet Toplu Sil
if ($action == "bulk-zimmet-sil") {
    Gate::can('demirbas_toplu_islem_sil');
    try {
        $ids_raw = $_POST["ids"] ?? [];
        if (empty($ids_raw)) {
            jsonResponse("error", "Lütfen en az bir zimmet kaydı seçin.");
        }

        $successCount = 0;
        $errorCount = 0;

        $Zimmet->getDb()->beginTransaction();

        foreach ($ids_raw as $enc_id) {
            $id = Security::decrypt($enc_id);
            if (!$id)
                continue;

            $zimmet = $Zimmet->find($id);
            if (!$zimmet) {
                continue;
            }

            // User requested to NOT allow deleting iade records in bulk? 
            // "iade alındı durumundaki kayıtların seçilmesine ve silinmesine... izin verme"
            if ($zimmet->durum === 'iade') {
                $errorCount++;
                continue;
            }

            $result = $Zimmet->delete($enc_id);
            if ($result === true) {
                $successCount++;
            } else {
                $errorCount++;
            }
        }

        $Zimmet->getDb()->commit();

        $message = "$successCount adet aktif zimmet kaydı başarıyla silindi ve stoklar güncellendi.";
        if ($errorCount > 0) {
            $message .= " $errorCount kayıt iade edildi durumunda olduğu için veya hata nedeniyle silinemedi.";
        }

        jsonResponse("success", $message);
    } catch (Exception $ex) {
        if ($Zimmet->getDb()->inTransaction()) {
            $Zimmet->getDb()->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Zimmet Toplu İade
if ($action == "bulk-zimmet-iade") {
    Gate::can('demirbas_toplu_islem_sil');
    try {
        $ids_raw = $_POST["ids"] ?? [];
        $iade_tarihi = $_POST["iade_tarihi"] ?? date('d.m.Y');
        $aciklama = $_POST["aciklama"] ?? 'Toplu İade Alındı';

        if (empty($ids_raw)) {
            jsonResponse("error", "Lütfen en az bir zimmet kaydı seçin.");
        }

        $successCount = 0;
        $errorCount = 0;

        $Zimmet->getDb()->beginTransaction();

        foreach ($ids_raw as $enc_id) {
            $id = Security::decrypt($enc_id);
            if (!$id)
                continue;

            $zimmet = $Zimmet->find($id);
            if (!$zimmet)
                continue;

            if ($zimmet->durum !== 'teslim') {
                $errorCount++;
                continue;
            }

            $teslim_miktar = (int) ($zimmet->teslim_miktar ?? 1);
            $mevcut_iade = (int) ($zimmet->iade_miktar ?? 0);
            $kalan_zimmet = $teslim_miktar - $mevcut_iade;

            if ($kalan_zimmet > 0) {
                $result = $Zimmet->iadeYap($id, $iade_tarihi, $kalan_zimmet, $aciklama);
                if ($result === true) {
                    $successCount++;
                } else {
                    $errorCount++;
                }
            } else {
                $successCount++;
            }
        }

        $Zimmet->getDb()->commit();

        $message = "$successCount adet zimmet kaydı başarıyla iade alındı.";
        if ($errorCount > 0) {
            $message .= " $errorCount kayıt iade alınırken hata oluştu.";
        }

        jsonResponse("success", $message);
    } catch (Exception $ex) {
        if ($Zimmet->getDb()->inTransaction()) {
            $Zimmet->getDb()->rollBack();
        }
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// Zimmet Hareket Sil (İadeyi Geri Al)
if ($action == "zimmet-hareket-sil") {
    $id = Security::decrypt($_POST["id"] ?? null);

    try {
        if (!$id) {
            jsonResponse("error", "Geçersiz hareket ID.");
        }

        $result = $Zimmet->iadeSil($id);
        if ($result === true) {
            jsonResponse("success", "İşlem başarıyla geri alındı. Stok ve zimmet durumu güncellendi.");
        } else {
            jsonResponse("error", "İşlem başarısız.");
        }
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Zimmet Hareket Toplu Sil
if ($action == "zimmet-hareket-toplu-sil") {
    $ids = $_POST["ids"] ?? [];

    try {
        if (empty($ids) || !is_array($ids)) {
            jsonResponse("error", "Lütfen en az bir işlem seçin.");
        }

        $successCount = 0;
        $errorCount = 0;
        
        $Zimmet->getDb()->beginTransaction();
        
        foreach($ids as $enc_id) {
            $id = Security::decrypt($enc_id);
            if(!$id) continue;
            
            $result = $Zimmet->iadeSil($id);
            if ($result === true) {
                $successCount++;
            } else {
                $errorCount++;
            }
        }
        
        $Zimmet->getDb()->commit();
        
        $message = "$successCount işlem başarıyla geri alındı. Stok ve zimmet durumu güncellendi.";
        if($errorCount > 0) {
            $message .= " $errorCount işlem başarısız oldu.";
        }

        jsonResponse("success", $message);
    } catch (Exception $ex) {
        if ($Zimmet->getDb()->inTransaction()) {
            $Zimmet->getDb()->rollBack();
        }
        jsonResponse("error", $ex->getMessage());
    }
}


// Zimmet Detay
if ($action == "zimmet-detay") {
    $id = Security::decrypt($_POST["id"] ?? $_GET["id"]);

    try {
        $zimmet = $Zimmet->find($id);
        if ($zimmet) {
            // Hareket tablosundan personel genel bakiyesini al
            $bakiye = $Hareket->getPersonelDemirbasBakiye($zimmet->personel_id, $zimmet->demirbas_id);

            // Bu zimmet kaydına ait özel hareket geçmişini al
            $hareketler = $Hareket->getZimmetHareketleri($id);

            // Bu zimmet kaydına ait tüm fotoğrafları al
            $fotolar = $ZimmetFoto->getByZimmet($zimmet->id);

            // Hareket verilerini formatla
            $toplamIade = 0;
            $toplamDepoIade = 0;
            $toplamSarf = 0;
            foreach ($hareketler as $h) {
                if ($h->hareket_tipi === 'iade') {
                    $isDepoIade = strpos((string) ($h->aciklama ?? ''), '[DEPO_IADE]') === 0;
                    if ($isDepoIade) {
                        $toplamDepoIade += (int) ($h->miktar ?? 0);
                    } else {
                        $toplamIade += (int) ($h->miktar ?? 0);
                    }
                }
                if ($h->hareket_tipi === 'sarf' || $h->hareket_tipi === 'kayip') {
                    $toplamSarf += (int) ($h->miktar ?? 0);
                }

                // Fotoğrafları bu harekete göre filtrele
                $h->fotolar = [];
                foreach ($fotolar as $foto) {
                    if ((int)$foto->hareket_id === (int)$h->id) {
                        $h->fotolar[] = [
                            'id' => Security::encrypt($foto->id),
                            'foto_turu' => $foto->foto_turu,
                            'orijinal_ad' => $foto->orijinal_ad,
                            'mime_tipi' => $foto->mime_tipi,
                            'boyutu' => $foto->boyutu,
                            'is_pdf' => ($foto->mime_tipi === 'application/pdf')
                        ];
                    }
                }

                $h->id = Security::encrypt($h->id);
                $h->tarih_format = date('d.m.Y', strtotime($h->tarih));
                $h->hareket_badge = DemirbasHareketModel::getHareketTipiBadge($h->hareket_tipi, $h->aciklama);
                $h->kaynak_badge = DemirbasHareketModel::getKaynakBadge($h->kaynak);
            }


            // Personel bilgisini al
            $personel = $Zimmet->getDb()->query("SELECT * FROM personel WHERE id = {$zimmet->personel_id}")->fetch(PDO::FETCH_OBJ);
            $zimmet->personel_detay = $personel;

            // Personel+Demirbaş geçmişini 'demirbas_hareketler' tablosundan alıyoruz
            $gecmis = $Hareket->getPersonelHareketleri($zimmet->personel_id, $zimmet->demirbas_id, 100);

            // Geçmiş verilerini formatla
            foreach ($gecmis as $g) {
                $g->tarih_format = date('d.m.Y', strtotime($g->tarih));
                $g->hareket_badge = DemirbasHareketModel::getHareketTipiBadge($g->hareket_tipi, $g->aciklama);
                $g->personel_adi = $personel->adi_soyadi ?? ''; // js de personel_adi var
                $g->personel_telefon = $personel->cep_telefonu ?? '';
            }

            // Şu anki zimmet detaylarını da zenginleştir
            $demirbasForKat = $Demirbas->find($zimmet->demirbas_id);
            $detayKatAdi = '';
            if ($demirbasForKat && $demirbasForKat->kategori_id) {
                $katSql = $Zimmet->getDb()->prepare("SELECT tur_adi FROM tanimlamalar WHERE id = ? AND grup = 'demirbas_kategorisi' LIMIT 1");
                $katSql->execute([$demirbasForKat->kategori_id]);
                $katResult = $katSql->fetch(PDO::FETCH_OBJ);
                $detayKatAdi = $katResult->tur_adi ?? '';
            }
            $isDetayAparat = str_contains(mb_strtolower($detayKatAdi, 'UTF-8'), 'aparat');

            if ($isDetayAparat) {
                $encZimmetId = Security::encrypt($zimmet->id);
                $aparatKalan = (int) ($zimmet->teslim_miktar ?? 0) + $toplamIade - $toplamDepoIade - $toplamSarf;
                if ($aparatKalan > 0) {
                    $zimmet->durum = 'teslim';
                    $zimmet->durum_badge = '<span class="badge bg-warning zimmet-detay-ac" style="cursor:pointer;" data-id="' . $encZimmetId . '">Zimmetli</span>';
                } else {
                    $zimmet->durum = 'iade';
                    $zimmet->durum_badge = '<span class="badge bg-danger zimmet-detay-ac" style="cursor:pointer;" data-id="' . $encZimmetId . '">Tüketildi</span>';
                }
            } else {
                $durumBadges = [
                    'teslim' => '<span class="badge bg-warning zimmet-detay-ac" style="cursor:pointer;" data-id="'.Security::encrypt($zimmet->id).'">Zimmetli</span>',
                    'iade' => '<span class="badge bg-success zimmet-detay-ac" style="cursor:pointer;" data-id="'.Security::encrypt($zimmet->id).'">İade Edildi</span>',
                    'kayip' => '<span class="badge bg-danger zimmet-detay-ac" style="cursor:pointer;" data-id="'.Security::encrypt($zimmet->id).'">Kayıp</span>',
                    'arizali' => '<span class="badge bg-secondary zimmet-detay-ac" style="cursor:pointer;" data-id="'.Security::encrypt($zimmet->id).'">Arızalı</span>'
                ];
                $zimmet->durum_badge = $durumBadges[$zimmet->durum] ?? '<span class="badge bg-info">Bilinmiyor</span>';
            }
            $zimmet->teslim_tarihi_format = date('d.m.Y', strtotime($zimmet->teslim_tarihi));
            $zimmet->is_aparat = $isDetayAparat ? 1 : 0;

            // Sayaç kontrolü
            $isDetaySayac = str_contains(mb_strtolower($detayKatAdi, 'UTF-8'), 'sayaç') || str_contains(mb_strtolower($detayKatAdi, 'UTF-8'), 'sayac');
            $zimmet->is_sayac = $isDetaySayac ? 1 : 0;


            // Demirbaş bilgilerini al
            $demirbas = $Demirbas->find($zimmet->demirbas_id);
            $zimmet->demirbas_detay = $demirbas;

            jsonResponse("success", "Başarılı", [
                "data" => $zimmet,
                "gecmis" => $gecmis,
                "hareketler" => $hareketler,
                "bakiye" => $bakiye
            ]);
        } else {
            jsonResponse("error", "Zimmet bulunamadı.");
        }
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}


// Zimmet Fotoğrafı Sil
if ($action == "zimmet-foto-sil") {
    $fotoId = $_POST['id'] ?? '';
    if (!is_numeric($fotoId)) {
        $fotoId = Security::decrypt($fotoId);
    }
    $fotoId = (int) $fotoId;

    try {
        if ($fotoId <= 0) {
            throw new Exception("Geçersiz fotoğraf ID.");
        }

        $foto = $ZimmetFoto->getById($fotoId);
        if (!$foto) {
            throw new Exception("Fotoğraf bulunamadı veya yetkiniz yok.");
        }

        $fotoYolu = dirname(__DIR__, 2) . '/files/demirbas_zimmet_foto/' . $foto->zimmet_id . '/' . $foto->dosya_adi;
        if (is_file($fotoYolu)) {
            unlink($fotoYolu);
        }

        $ZimmetFoto->softDeleteFoto($fotoId);

        $SystemLog->logAction($_SESSION['user_id'] ?? 0, 'Demirbaş Zimmet Fotoğraf Silme', "Zimmet (#{$foto->zimmet_id}) için bir {$foto->foto_turu} fotoğrafı silindi.", SystemLogModel::LEVEL_IMPORTANT);

        jsonResponse("success", "Fotoğraf başarıyla silindi.");
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Zimmet Düzenle - Detay Getir
if ($action == "zimmet-duzenle-get") {
    $id = $_POST['id'] ?? '';
    if (!is_numeric($id)) {
        $id = Security::decrypt($id);
    }
    $id = (int) $id;

    try {
        if ($id <= 0) {
            throw new Exception("Geçersiz zimmet ID.");
        }

        $zimmet = $Zimmet->find($id);
        if (!$zimmet) {
            throw new Exception("Zimmet kaydı bulunamadı.");
        }

        $demirbas = $Demirbas->find($zimmet->demirbas_id);
        $personel = $Personel->find($zimmet->personel_id);
        $hareketler = $Hareket->getZimmetHareketleri($id);
        $fotolar = $ZimmetFoto->getByZimmet($id);

        $fotoList = [];
        foreach ($fotolar as $foto) {
            $fotoList[] = [
                'id' => Security::encrypt($foto->id),
                'raw_id' => $foto->id,
                'foto_turu' => $foto->foto_turu,
                'orijinal_ad' => $foto->orijinal_ad,
                'mime_tipi' => $foto->mime_tipi,
                'is_pdf' => ($foto->mime_tipi === 'application/pdf')
            ];
        }

        $iadeHareket = null;
        if (!empty($hareketler)) {
            foreach ($hareketler as $h) {
                if (in_array($h->hareket_tipi, ['iade', 'sarf', 'kayip'])) {
                    $iadeHareket = $h;
                    break;
                }
            }
        }

        jsonResponse("success", "Zimmet detayları yüklendi.", [
            'data' => [
                'zimmet' => $zimmet,
                'enc_id' => Security::encrypt($id),
                'teslim_tarihi_fmt' => Date::dmY($zimmet->teslim_tarihi),
                'iade_tarihi_fmt' => ($iadeHareket && !empty($iadeHareket->tarih)) ? Date::dmY($iadeHareket->tarih) : '',
                'iade_aciklama' => $iadeHareket ? ($iadeHareket->aciklama ?? '') : '',
                'demirbas_adi' => $demirbas->demirbas_adi ?? '-',
                'personel_adi' => $personel->adi_soyadi ?? '-',
                'durum_badge' => ($zimmet->durum === 'teslim') ? '<span class="badge bg-warning">Zimmetli</span>' : '<span class="badge bg-success">İade Edildi</span>',
                'is_iade' => ($zimmet->durum !== 'teslim' || $iadeHareket !== null) ? 1 : 0,
                'fotolar' => $fotoList
            ]
        ]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Zimmet Düzenle - Kaydet
if ($action == "zimmet-duzenle-save") {
    $id = $_POST['zimmet_id'] ?? '';
    $teslim_tarihi = $_POST['teslim_tarihi'] ?? '';
    $teslim_miktar = (int) ($_POST['teslim_miktar'] ?? 1);
    $aciklama = trim($_POST['aciklama'] ?? '');
    $iade_tarihi = $_POST['iade_tarihi'] ?? '';
    $iade_aciklama = trim($_POST['iade_aciklama'] ?? '');

    try {
        $updateResult = $Zimmet->updateZimmetDetails($id, $teslim_tarihi, $teslim_miktar, $aciklama, $iade_tarihi, $iade_aciklama);
        $id = $updateResult['zimmet']->id;
        $zimmetHareketId = $updateResult['zimmetHareketId'];
        $iadeHareketId = $updateResult['iadeHareketId'];

        $fotoMesaj = "";
        // Yeni teslim fotoğraflarını işle
        if (isset($_FILES['teslim_fotograflari']) && !empty($_FILES['teslim_fotograflari']['name'][0])) {
            $tSayisi = $zimmetFotoIsle($id, $zimmetHareketId, 'teslim_fotograflari', 'teslim');
            if ($tSayisi > 0) {
                $fotoMesaj .= " {$tSayisi} adet teslim fotoğrafı yüklendi.";
            }
        }

        // Yeni iade fotoğraflarını işle
        if (isset($_FILES['iade_fotograflari']) && !empty($_FILES['iade_fotograflari']['name'][0])) {
            $iSayisi = $zimmetFotoIsle($id, $iadeHareketId, 'iade_fotograflari', 'iade');
            if ($iSayisi > 0) {
                $fotoMesaj .= " {$iSayisi} adet iade fotoğrafı yüklendi.";
            }
        }

        $SystemLog->logAction($_SESSION['user_id'] ?? 0, 'Demirbaş Zimmet Güncelleme', "Zimmet (#{$id}) bilgileri güncellendi." . $fotoMesaj, SystemLogModel::LEVEL_IMPORTANT);

        jsonResponse("success", "Zimmet kaydı başarıyla güncellendi." . $fotoMesaj);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}


// Excel'den Yükle
if ($action == "excel-upload") {
    if (!isset($_FILES['excelFile']) || $_FILES['excelFile']['error'] != 0) {
        jsonResponse("error", "Lütfen geçerli bir Excel dosyası seçin.");
    }

    try {
        $vendorAutoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
        if (file_exists($vendorAutoload)) {
            require_once $vendorAutoload;
        } else {
            throw new Exception("Excel kütüphanesi bulunamadı.");
        }

        $inputFileName = $_FILES['excelFile']['tmp_name'];
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($inputFileName);
        $worksheet = $spreadsheet->getActiveSheet();
        $rows = $worksheet->toArray();

        // İlk satır başlıklar, atla
        $header = array_shift($rows);

        // Tüm mevcut kategorileri ön-yükle (performans için)
        $mevcutKategoriler = [];
        $katSql = $Tanimlamalar->getDb()->prepare("SELECT id, tur_adi FROM tanimlamalar WHERE grup = 'demirbas_kategorisi' AND firma_id = ? AND silinme_tarihi IS NULL");
        $katSql->execute([$_SESSION['firma_id']]);
        $katSonuclar = $katSql->fetchAll(PDO::FETCH_OBJ);
        foreach ($katSonuclar as $k) {
            $mevcutKategoriler[mb_strtolower(trim($k->tur_adi), 'UTF-8')] = $k->id;
        }

        $successCount = 0;
        $errorCount = 0;
        $skippedCount = 0;
        $errors = [];
        $skipped = [];

        foreach ($rows as $index => $row) {
            if (empty($row[1]))
                continue; // Demirbaş adı boşsa atla

            $satirNo = $index + 2; // Excel satır numarası (1. satır başlık)

            // Kategori eşleşme kontrolü
            $kategoriId = null;
            if (!empty($row[8])) {
                $katAdi = trim($row[8]);
                $katAdiLower = mb_strtolower($katAdi, 'UTF-8');

                if (isset($mevcutKategoriler[$katAdiLower])) {
                    $kategoriId = $mevcutKategoriler[$katAdiLower];
                } else {
                    // Kategori eşleşmedi, satırı atla
                    $skippedCount++;
                    $skipped[] = [
                        'satir' => $satirNo,
                        'demirbas_adi' => $row[1],
                        'kategori' => $katAdi,
                        'neden' => "\"$katAdi\" kategorisi tanımlamalar tablosunda bulunamadı."
                    ];
                    continue;
                }
            } else {
                // Kategori belirtilmemişse satırı atla
                $skippedCount++;
                $skipped[] = [
                    'satir' => $satirNo,
                    'demirbas_adi' => $row[1],
                    'kategori' => '-',
                    'neden' => "Kategori bilgisi boş bırakılmış."
                ];
                continue;
            }

            try {
                $data = [
                    "id" => 0,
                    "demirbas_no" => $row[0] ?? null,
                    "firma_id" => $_SESSION['firma_id'] ?? 0,
                    "demirbas_adi" => $row[1],
                    "kategori_id" => $kategoriId,
                    "marka" => $row[2] ?? null,
                    "model" => $row[3] ?? null,
                    "seri_no" => $row[4] ?? null,
                    "miktar" => intval($row[5] ?? 1),
                    "kalan_miktar" => intval($row[5] ?? 1),
                    "edinme_tutari" => floatval($row[6] ?? 0),
                    "edinme_tarihi" => !empty($row[7]) ? date('Y-m-d', strtotime($row[7])) : null,
                    "durum" => 'aktif',
                    "kayit_yapan" => $_SESSION["id"] ?? null
                ];

                $Demirbas->saveWithAttr($data);
                $successCount++;
            } catch (Exception $e) {
                $errorCount++;
                $errors[] = "Satır " . $satirNo . ": " . $e->getMessage();
            }
        }

        $message = "$successCount adet demirbaş başarıyla yüklendi.";
        if ($skippedCount > 0) {
            $message .= " $skippedCount satır kategori eşleşmediği için atlandı.";
        }
        if ($errorCount > 0) {
            $message .= " $errorCount hata oluştu.";
        }

        // Mevcut kategori listesini de gönder (bilgilendirme amaçlı)
        $mevcutKategoriAdlari = array_map(function ($k) {
            return $k->tur_adi;
        }, $katSonuclar);

        jsonResponse("success", $message, [
            "errors" => $errors,
            "skipped" => $skipped,
            "skippedCount" => $skippedCount,
            "successCount" => $successCount,
            "mevcutKategoriler" => $mevcutKategoriAdlari
        ]);
    } catch (Exception $ex) {
        jsonResponse("error", "Hata: " . $ex->getMessage());
    }
}

// ============== ARAMA İŞLEMLERİ ==============

// Select2 için personel arama
if ($action == "personel-ara") {
    $search = $_GET["q"] ?? $_POST["q"] ?? "";
    $type = $_GET["type"] ?? $_POST["type"] ?? "all";

    try {
        $Personel = new \App\Model\PersonelModel();
        $results = $Personel->searchForZimmet($search, $type);
        echo json_encode(["results" => $results]);
    } catch (Exception $ex) {
        echo json_encode(["results" => []]);
    }
    exit;
}

// Select2 için demirbaş arama
if ($action == "demirbas-ara") {
    $search = $_GET["q"] ?? $_POST["q"] ?? "";
    $type = $_GET["type"] ?? $_POST["type"] ?? "demirbas";

    try {
        $results = $Demirbas->getForSelect($search, $type);
        echo json_encode(["results" => $results]);
    } catch (Exception $ex) {
        echo json_encode(["results" => []]);
    }
    exit;
}

// Aparat Zimmet Kayıtları (Belirli bir aparata ait personel zimmet kayıtları)
if ($action == "aparat-zimmet-kayitlari") {
    $demirbas_id = intval($_POST["demirbas_id"] ?? 0);

    try {
        if ($demirbas_id <= 0) {
            jsonResponse("error", "Geçersiz demirbaş ID.");
        }

        // Demirbaş bilgisi
        $demirbas = $Demirbas->find($demirbas_id);
        if (!$demirbas) {
            jsonResponse("error", "Demirbaş bulunamadı.");
        }

        // Bu aparata ait zimmet kayıtları
        $sqlZimmetler = $Zimmet->getDb()->prepare("
            SELECT 
                z.id, z.demirbas_id, z.personel_id, z.teslim_tarihi, z.teslim_miktar, z.durum, z.aciklama, z.teslim_eden_id, z.kayit_tarihi, z.guncelleme_tarihi, z.silinme_tarihi,
                (SELECT COALESCE(SUM(miktar), 0) FROM demirbas_hareketler WHERE zimmet_id = z.id AND hareket_tipi IN ('iade', 'sarf', 'kayip') AND silinme_tarihi IS NULL) as iade_miktar,
                (SELECT MAX(tarih) FROM demirbas_hareketler WHERE zimmet_id = z.id AND hareket_tipi IN ('iade', 'sarf', 'kayip') AND silinme_tarihi IS NULL) as iade_tarihi,
                p.adi_soyadi AS personel_adi,
                p.cep_telefonu AS personel_telefon
            FROM demirbas_zimmet z
            LEFT JOIN personel p ON z.personel_id = p.id
            WHERE z.demirbas_id = ? AND z.silinme_tarihi IS NULL
            ORDER BY z.kayit_tarihi DESC
        ");
        $sqlZimmetler->execute([$demirbas_id]);
        $zimmetler = $sqlZimmetler->fetchAll(PDO::FETCH_OBJ);

        // Kategori bilgisi (aparat kontrolü)
        $katAdi = '';
        if ($demirbas->kategori_id) {
            $katSql = $Zimmet->getDb()->prepare("SELECT tur_adi FROM tanimlamalar WHERE id = ? LIMIT 1");
            $katSql->execute([$demirbas->kategori_id]);
            $katResult = $katSql->fetch(PDO::FETCH_OBJ);
            $katAdi = $katResult->tur_adi ?? '';
        }
        $isAparat = str_contains(mb_strtolower($katAdi, 'UTF-8'), 'aparat');

        // Formatla
        foreach ($zimmetler as $z) {
            $z->enc_id = Security::encrypt($z->id);
            $z->teslim_tarihi_format = date('d.m.Y', strtotime($z->teslim_tarihi));
            $z->iade_tarihi_format = $z->iade_tarihi ? date('d.m.Y', strtotime($z->iade_tarihi)) : '-';

            if ($isAparat) {
                $durumBadges = [
                    'teslim' => '<span class="badge bg-warning">Zimmetli</span>',
                    'iade' => '<span class="badge bg-danger">Tüketildi</span>',
                    'kayip' => '<span class="badge bg-danger">Kayıp</span>',
                    'arizali' => '<span class="badge bg-secondary">Arızalı</span>'
                ];
            } else {
                $durumBadges = [
                    'teslim' => '<span class="badge bg-warning">Zimmetli</span>',
                    'iade' => '<span class="badge bg-success">İade Edildi</span>',
                    'kayip' => '<span class="badge bg-danger">Kayıp</span>',
                    'arizali' => '<span class="badge bg-secondary">Arızalı</span>'
                ];
            }
            $z->durum_badge = $durumBadges[$z->durum] ?? '<span class="badge bg-info">Bilinmiyor</span>';
        }

        // Özet
        $toplam = count($zimmetler);
        $aktif = count(array_filter($zimmetler, fn($z) => $z->durum === 'teslim'));
        $tuketilen = count(array_filter($zimmetler, fn($z) => $z->durum === 'iade'));

        jsonResponse("success", "Başarılı", [
            "demirbas" => $demirbas,
            "zimmetler" => $zimmetler,
            "ozet" => [
                "toplam" => $toplam,
                "aktif" => $aktif,
                "tuketilen" => $tuketilen
            ]
        ]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }

}

// Kategori listesi
if ($action == "kategori-listesi") {
    try {
        $kategoriler = $Tanimlamalar->getDemirbasKategorileri();
        jsonResponse("success", "Başarılı", ["data" => $kategoriler]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// İş emri sonuçlarını getir (otomatik zimmet ayarları için)
if ($action == "is-emri-sonuclari") {
    try {
        require_once dirname(__DIR__, 2) . '/App/Model/TanimlamalarModel.php';
        $Tanimlamalar = new \App\Model\TanimlamalarModel();
        $sonuclar = $Tanimlamalar->getIsEmriSonuclari();

        $options = [['id' => '', 'text' => 'Seçiniz (Yok)']];
        foreach ($sonuclar as $sonuc) {
            $options[] = ['id' => $sonuc, 'text' => $sonuc];
        }

        jsonResponse("success", "Başarılı", ["data" => $options]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Hareket Geçmişi - Personel bazlı
if ($action == "hareket-gecmisi") {
    $personel_id = intval($_POST["personel_id"] ?? $_GET["personel_id"] ?? 0);
    $demirbas_id = intval($_POST["demirbas_id"] ?? $_GET["demirbas_id"] ?? 0);

    try {
        if ($personel_id > 0) {
            // Bakiyeyi hesapla
            $bakiyeler = $Hareket->getPersonelTumBakiyeler($personel_id);

            // Hareket geçmişini al
            $hareketler = $Hareket->getPersonelHareketleri($personel_id, $demirbas_id > 0 ? $demirbas_id : null, 200);

            // Formatla
            foreach ($hareketler as $h) {
                $h->tarih_format = date('d.m.Y', strtotime($h->tarih));
                $h->hareket_badge = DemirbasHareketModel::getHareketTipiBadge($h->hareket_tipi);
                $h->kaynak_badge = DemirbasHareketModel::getKaynakBadge($h->kaynak);
            }

            jsonResponse("success", "Başarılı", [
                "bakiyeler" => $bakiyeler,
                "hareketler" => $hareketler
            ]);
        } elseif ($demirbas_id > 0) {
            // Demirbaş DataTables server-side
            $demirbas_kaydi = $Demirbas->find($demirbas_id);
            $katAdi2 = '';
            if ($demirbas_kaydi && $demirbas_kaydi->kategori_id) {
                $katSql2 = $Demirbas->getDb()->prepare("SELECT tur_adi FROM tanimlamalar WHERE id = ? LIMIT 1");
                $katSql2->execute([$demirbas_kaydi->kategori_id]);
                $katResult2 = $katSql2->fetch(PDO::FETCH_OBJ);
                $katAdi2 = $katResult2->tur_adi ?? '';
            }
            $isDemirbasAparat = str_contains(mb_strtolower($katAdi2, 'UTF-8'), 'aparat');

            // Eğer POST içinde start ve length varsa DataTable server-side talebidir
            if (($_POST['export'] ?? '') === 'excel') {
                $exp = $Hareket->getDemirbasHareketleriDatatable(array_merge($_POST, ['start' => 0, 'length' => 0]), $demirbas_id, $isDemirbasAparat);
                $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('İşlem Geçmişi');
                $basliklar = ['İşlem Tipi', 'Miktar', 'Tarih', 'İlgili Personel', 'Açıklama', 'İşlem Yapan'];
                foreach ($basliklar as $i => $baslik) {
                    $sheet->setCellValue([$i + 1, 1], $baslik);
                }
                $satir = 2;
                foreach ($exp['data'] as $h) {
                    $sheet->setCellValue([1, $satir], (string) $h->hareket_tipi);
                    $sheet->setCellValue([2, $satir], $h->miktar);
                    $sheet->setCellValue([3, $satir], date('d.m.Y', strtotime($h->tarih)));
                    $sheet->setCellValue([4, $satir], (string) ($h->personel_adi ?? ''));
                    $sheet->setCellValue([5, $satir], (string) ($h->aciklama ?? ''));
                    $sheet->setCellValue([6, $satir], (string) ($h->islem_yapan_adi ?? ''));
                    $satir++;
                }
                $sheet->getStyle('A1:F1')->getFont()->setBold(true);
                foreach (range('A', 'F') as $kolon) {
                    $sheet->getColumnDimension($kolon)->setAutoSize(true);
                }
                if (ob_get_length()) {
                    ob_end_clean();
                }
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                header('Content-Disposition: attachment; filename="demirbas_islem_gecmisi_' . $demirbas_id . '_' . date('Y-m-d') . '.xlsx"');
                header('Cache-Control: max-age=0');
                \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');
                exit;
            }

            if (isset($_POST['draw'])) {
                $result = $Hareket->getDemirbasHareketleriDatatable($_POST, $demirbas_id, $isDemirbasAparat);
                $silebilir = Gate::allows('demirbas_toplu_islem_sil');

                $data = [];
                foreach ($result['data'] as $h) {
                    $tarih_format = date('d.m.Y', strtotime($h->tarih));
                    $hareket_badge = DemirbasHareketModel::getHareketTipiBadge($h->hareket_tipi);
                    $kaynak_badge = DemirbasHareketModel::getKaynakBadge($h->kaynak);

                    $data[] = [
                        $hareket_badge,
                        '<div class="text-center fw-bold">' . $h->miktar . '</div>',
                        $tarih_format,
                        $h->personel_adi ?? '-',
                        '<span class="small">' . ($h->aciklama ?? '') . '</span>',
                        '<div class="text-end small">' . ($h->islem_yapan_adi ?? $kaynak_badge ?? '-') . '</div>',
                        $silebilir ? '<div class="text-center"><button type="button" class="btn btn-soft-danger btn-sm gecmis-hareket-sil" data-id="' . (int) $h->id . '" title="Sil"><i class="bx bx-trash"></i></button></div>' : ''
                    ];
                }

                echo json_encode([
                    "draw" => intval($_POST['draw'] ?? 0),
                    "recordsTotal" => $result['recordsTotal'],
                    "recordsFiltered" => $result['recordsFiltered'],
                    "data" => $data
                ]);
                exit;
            } else {
                // Standart AJAX isteği (mevcut yapıyı bozmamak için - personel bazlı vs.)
                $hareketler = $Hareket->getDemirbasHareketleri($demirbas_id);
                $gosterilecekHareketler = [];
                foreach ($hareketler as $h) {
                    if ($isDemirbasAparat && $h->kaynak === 'puantaj_excel') {
                        continue;
                    }

                    $h->tarih_format = date('d.m.Y', strtotime($h->tarih));
                    $h->hareket_badge = DemirbasHareketModel::getHareketTipiBadge($h->hareket_tipi);
                    $h->kaynak_badge = DemirbasHareketModel::getKaynakBadge($h->kaynak);

                    $gosterilecekHareketler[] = $h;
                }

                jsonResponse("success", "Başarılı", ["hareketler" => $gosterilecekHareketler]);
            }
        } else {
            jsonResponse("error", "Personel veya demirbaş ID gereklidir.");
        }
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Personel Demirbaş Bakiyesi
if ($action == "personel-bakiye") {
    $personel_id = intval($_POST["personel_id"] ?? $_GET["personel_id"] ?? 0);

    try {
        if ($personel_id > 0) {
            $bakiyeler = $Hareket->getPersonelTumBakiyeler($personel_id);
            jsonResponse("success", "Başarılı", ["bakiyeler" => $bakiyeler]);
        } else {
            jsonResponse("error", "Personel ID gereklidir.");
        }
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// ============== PERSONEL BAZLI SAYAÇ/APARAT DEPOSU API ==============

// KASKİ Tarih Bazlı Hareket Listesi


// KASKİ Tarih Bazlı Detay Listesi (Accordion için)
if ($action == "sayac-kaski-date-details") {
    try {
        $tarih = $_POST['tarih']; // YYYY-MM-DD
                $islemTipi = trim((string)($_POST['islem_tipi'] ?? ''));
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        
        if (empty($tarih)) {
            jsonResponse("error", "Tarih bilgisi eksik.");
        }

                $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
                if (empty($catIds)) {
                        jsonResponse("success", "Başarılı", ["html" => '<div class="text-center text-muted p-3">Kayıt bulunamadı.</div>']);
                }
                $in = buildInClause($catIds);

                if ($islemTipi === 'KASKİ İşlemi') {
                        $sql = "SELECT h.id, d.demirbas_adi, d.seri_no, u.adi_soyadi as islem_yapan_adi, h.aciklama
                                        FROM demirbas_hareketler h
                                        INNER JOIN demirbas d ON h.demirbas_id = d.id
                                        LEFT JOIN personel u ON h.islem_yapan_id = u.id
                                        WHERE h.silinme_tarihi IS NULL
                                            AND d.firma_id = ?
                                            AND d.kategori_id IN ($in)
                                            AND DATE(h.tarih) = ?
                                            AND h.hareket_tipi = 'sarf'
                                            AND (
                                                        LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'
                                                        OR (LOWER(COALESCE(d.durum,'')) = 'kaskiye teslim edildi' AND DATE(d.kaskiye_teslim_tarihi) = ?)
                                                    )
                                        ORDER BY h.id ASC
                                        LIMIT 501";
                        $params = array_merge([$firmaId], $catIds, [$tarih, $tarih]);
                } else {
                        $sql = "SELECT d.id, d.demirbas_adi, d.seri_no, u.adi_soyadi as islem_yapan_adi, d.aciklama
                                        FROM demirbas d
                                        LEFT JOIN personel u ON d.kayit_yapan = u.id
                                        WHERE d.firma_id = ?
                                            AND d.kategori_id IN ($in)
                                            AND d.silinme_tarihi IS NULL
                                            AND " . sayacGirisTarihiSql('d') . " = ?
                                            AND LOWER(COALESCE(d.durum,'')) NOT LIKE '%hurda%'
                                            AND LOWER(COALESCE(d.demirbas_adi,'')) NOT LIKE '%hurda%'
                                        ORDER BY d.id ASC
                                        LIMIT 501";
                        $params = array_merge([$firmaId], $catIds, [$tarih]);
                }

                $stmt = $Demirbas->db->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $sinirAsildi = count($rows) > 500;
        if ($sinirAsildi) {
            $rows = array_slice($rows, 0, 500);
        }
        $e = static fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');

        $html = '<div class="p-3 bg-light rounded">'
            . ($sinirAsildi ? '<div class="font-size-12 text-secondary mb-2"><i class="bx bx-info-circle me-1"></i>Bu tarihteki kayıtların ilk 500 tanesi gösteriliyor; tamamı için Excel\'e aktarın.</div>' : '')
            . '<table class="table table-sm table-bordered align-middle mb-0 bg-white">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width: 70px;">ID</th>
                            <th>Sayaç Adı</th>
                            <th>Seri / Abone No</th>
                            <th>İşlem Yapan</th>
                            <th>Açıklama</th>
                        </tr>
                    </thead>
                    <tbody>';
        
        if (empty($rows)) {
            $html .= '<tr><td colspan="5" class="text-center text-muted py-3">Bu tarihte kayıt bulunamadı.</td></tr>';
        } else {
            foreach ($rows as $r) {
                $displaySeriNo = $r['seri_no'];
                $displayDemirbasAdi = $r['demirbas_adi'];
                
                if (preg_match('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', $displayDemirbasAdi, $matches)) {
                    $aboneNo = $matches[1];
                    if (empty($displaySeriNo) || $displaySeriNo == '-') {
                        $displaySeriNo = $aboneNo;
                    }
                    $displayDemirbasAdi = preg_replace('/\s*\/\s*Abone(?:\s*No)?[:\s]+(\d+)/i', '', $displayDemirbasAdi);
                }

                $aciklama = trim((string) ($r['aciklama'] ?? ''));
                $html .= '<tr>
                            <td class="text-center">' . (int) $r['id'] . '</td>
                            <td class="fw-medium">' . $e($displayDemirbasAdi) . '</td>
                            <td class="text-nowrap">' . ($displaySeriNo ? $e($displaySeriNo) : '-') . '</td>
                            <td>' . ($r['islem_yapan_adi'] ? $e($r['islem_yapan_adi']) : 'Sistem') . '</td>
                            <td class="font-size-12 text-secondary">' . ($aciklama !== '' && $aciklama !== '0' ? $e($aciklama) : '-') . '</td>
                          </tr>';
            }
        }
        $html .= '</tbody></table></div>';

        jsonResponse("success", "Başarılı", ["html" => $html]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

if ($action == "sayac-global-summary") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (empty($catIds)) {
            jsonResponse("success", "Başarılı", [
                'yeni_depoda' => 0,
                'hurda_depoda' => 0,
                'yeni_personelde' => 0,
                'hurda_personelde' => 0,
                'toplam_alinan' => 0,
                'toplam_hurda' => 0,
                'hurda_kaskiye' => 0,
                'kayip_yeni' => 0,
                'takilan' => 0
            ]);
        }

        // Sayaç akışı: KASKI'den alınan yeni -> personele verilen -> takılan -> personelde hurda -> depoya teslim hurda -> KASKI'ye teslim hurda
        $inStr = implode(',', array_map('intval', $catIds));

        $sqlStats = $Demirbas->db->prepare("
            SELECT
                (SELECT COUNT(d1.id)
                 FROM demirbas d1
                 WHERE d1.kategori_id IN ($inStr)
                   AND d1.firma_id = ?
                   AND d1.silinme_tarihi IS NULL
                   AND LOWER(COALESCE(d1.durum, '')) NOT LIKE '%hurda%'
                   AND LOWER(COALESCE(d1.demirbas_adi, '')) NOT LIKE '%hurda%') as toplam_alinan,

                (SELECT COALESCE(SUM(GREATEST(
                    d7.miktar
                    - COALESCE((SELECT SUM(hz.miktar) FROM demirbas_hareketler hz WHERE hz.demirbas_id = d7.id AND hz.hareket_tipi = 'zimmet' AND hz.silinme_tarihi IS NULL), 0)
                    + COALESCE((SELECT SUM(hi.miktar) FROM demirbas_hareketler hi WHERE hi.demirbas_id = d7.id AND hi.hareket_tipi = 'iade' AND hi.silinme_tarihi IS NULL AND (hi.aciklama LIKE '[DEPO_IADE]%' OR hi.aciklama LIKE '[IADE]%' OR hi.aciklama IS NULL OR hi.aciklama = '')), 0)
                , 0)), 0)
                 FROM demirbas d7
                 WHERE d7.kategori_id IN ($inStr)
                   AND d7.firma_id = ?
                   AND d7.silinme_tarihi IS NULL
                   AND (d7.lokasyon = 'bizim_depo' OR d7.lokasyon IS NULL OR d7.lokasyon = '')
                   AND (LOWER(COALESCE(d7.durum, '')) LIKE '%hurda%' OR LOWER(COALESCE(d7.demirbas_adi, '')) LIKE '%hurda%')
                   AND NOT EXISTS (
                       SELECT 1 FROM demirbas_zimmet z7
                       WHERE z7.demirbas_id = d7.id AND z7.durum = 'teslim' AND z7.silinme_tarihi IS NULL
                   )
                   AND NOT EXISTS (
                       SELECT 1 FROM demirbas_hareketler h8
                       WHERE h8.demirbas_id = d7.id AND h8.silinme_tarihi IS NULL
                       AND h8.aciklama LIKE '%kask%'
                       AND (h8.aciklama LIKE '%KASKİ%' OR h8.aciklama LIKE '%KASKI%' OR h8.aciklama LIKE '%kaskiye%' OR h8.aciklama LIKE '%Kaskiye%')
                   )
                   AND EXISTS (
                       SELECT 1 FROM demirbas_hareketler h9
                       WHERE h9.demirbas_id = d7.id AND h9.silinme_tarihi IS NULL
                       AND h9.hareket_tipi = 'iade' AND h9.personel_id IS NOT NULL
                   )
                ) as hurda_depoda_stok,

                ha.yeni_personelde,
                ha.takilan,
                ha.kayip_yeni,
                ha.hurda_depoya_alinan,
                ha.hurda_kaskiye
            FROM (
                SELECT
                    COALESCE(SUM(CASE WHEN h.personel_id IS NOT NULL
                            AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                            AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                        THEN (CASE
                            WHEN h.hareket_tipi = 'zimmet' THEN h.miktar
                            WHEN h.hareket_tipi IN ('sarf', 'kayip') THEN -h.miktar
                            WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN -h.miktar
                            ELSE 0 END)
                        ELSE 0 END), 0) as yeni_personelde,

                    COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                            AND h.personel_id IS NOT NULL
                            AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                            AND LOWER(COALESCE(d.durum, '')) <> 'kaskiye teslim edildi'
                        THEN h.miktar ELSE 0 END), 0) as takilan,

                    COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip'
                            AND h.personel_id IS NOT NULL
                            AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                            AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                        THEN h.miktar ELSE 0 END), 0) as kayip_yeni,

                    COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade'
                            AND h.personel_id IS NOT NULL
                            AND (
                                LOWER(COALESCE(d.durum, '')) LIKE '%hurda%'
                                OR LOWER(COALESCE(d.demirbas_adi, '')) LIKE '%hurda%'
                                OR LOWER(COALESCE(h.aciklama, '')) LIKE '%hurda%'
                            )
                            AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%')
                        THEN h.miktar ELSE 0 END), 0) as hurda_depoya_alinan,

                    COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                            AND (
                                LOWER(COALESCE(d.durum, '')) LIKE '%hurda%'
                                OR LOWER(COALESCE(d.demirbas_adi, '')) LIKE '%hurda%'
                                OR LOWER(COALESCE(h.aciklama, '')) LIKE '%hurda%'
                            )
                            AND (
                                LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'
                                OR d.lokasyon = 'kaski'
                                OR LOWER(COALESCE(d.durum, '')) = 'kaskiye teslim edildi'
                            )
                        THEN h.miktar ELSE 0 END), 0) as hurda_kaskiye
                FROM demirbas_hareketler h
                INNER JOIN demirbas d ON d.id = h.demirbas_id
                WHERE d.kategori_id IN ($inStr)
                  AND d.firma_id = ?
                  AND h.silinme_tarihi IS NULL
            ) ha
        ");

        $sqlStats->execute([$firmaId, $firmaId, $firmaId]);
        $res = $sqlStats->fetch(PDO::FETCH_OBJ);

        $toplamAlinanYeni = max(0, (int)($res->toplam_alinan ?? 0));
        $yPersonelde = max(0, (int)($res->yeni_personelde ?? 0));
        $takilan = max(0, (int)($res->takilan ?? 0));
        $kayipYeni = max(0, (int)($res->kayip_yeni ?? 0));

        $hurdaDepoyaAlinan = max(0, (int)($res->hurda_depoya_alinan ?? 0));
        $kaskiTeslimTotal = max(0, (int)($res->hurda_kaskiye ?? 0));

        // Akışa göre türetilen KPI'lar
        $yDepoda = max(0, $toplamAlinanYeni - $yPersonelde - $takilan - $kayipYeni);
        
        // Hurda KPI'ları
        $toplamHurda = $takilan;
        $hDepoda = max(0, (int)($res->hurda_depoda_stok ?? 0));
        $hPersonelde = max(0, $takilan - $hurdaDepoyaAlinan - max(0, $kaskiTeslimTotal - $hurdaDepoyaAlinan));
        $kaskiTeslim = $kaskiTeslimTotal;

        jsonResponse("success", "Başarılı", [
            'yeni_depoda' => $yDepoda,
            'hurda_depoda' => $hDepoda,
            'yeni_personelde' => $yPersonelde,
            'hurda_personelde' => $hPersonelde,
            'toplam_alinan' => $toplamAlinanYeni,
            'toplam_hurda' => $toplamHurda,
            'hurda_kaskiye' => $kaskiTeslimTotal,
            'kayip_yeni' => $kayipYeni,
            'takilan' => $takilan
        ]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// KASKİ Özet (Toplam Alınan Yeni + Toplam Teslim Edilen Hurda)
if ($action == "sayac-kaski-ozet") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (empty($catIds)) {
            jsonResponse("success", "Başarılı", [
                'toplam_alinan_yeni' => 0,
                'toplam_teslim_hurda' => 0
            ]);
        }

        $inStr = implode(',', array_map('intval', $catIds));

        $sqlStats = $Demirbas->db->prepare("
            SELECT
                (SELECT COUNT(d1.id)
                 FROM demirbas d1
                 WHERE d1.kategori_id IN ($inStr)
                   AND d1.firma_id = ?
                   AND d1.silinme_tarihi IS NULL
                   AND LOWER(COALESCE(d1.durum,'')) NOT LIKE '%hurda%'
                   AND LOWER(COALESCE(d1.demirbas_adi,'')) NOT LIKE '%hurda%') as toplam_alinan,

                (SELECT COALESCE(SUM(h6.miktar), 0)
                 FROM demirbas_hareketler h6
                 INNER JOIN demirbas d4 ON d4.id = h6.demirbas_id
                 WHERE d4.kategori_id IN ($inStr)
                   AND d4.firma_id = ?
                   AND h6.silinme_tarihi IS NULL
                   AND h6.hareket_tipi = 'sarf'
                   AND (
                        LOWER(COALESCE(h6.aciklama, '')) LIKE '%kask%'
                        OR d4.lokasyon = 'kaski'
                        OR LOWER(COALESCE(d4.durum, '')) = 'kaskiye teslim edildi'
                   )) as kaski_teslim
        ");

        $sqlStats->execute([$firmaId, $firmaId]);
        $res = $sqlStats->fetch(PDO::FETCH_OBJ);

        $kaskiTeslimCount = (int)$res->kaski_teslim;
        $toplamAlinan = (int)($res->toplam_alinan ?? 0);

        jsonResponse("success", "Başarılı", [
            'toplam_alinan_yeni' => $toplamAlinan,
            'toplam_teslim_hurda' => $kaskiTeslimCount
        ]);
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

// KASKİ Tarih Bazlı Döküm (DataTable)
if ($action == "sayac-kaski-tarih-list") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $draw = intval($_POST['draw'] ?? 0);
        $start = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 25);
        $search = trim($_POST['search']['value'] ?? '');
        $columns = $_POST['columns'] ?? [];

        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (empty($catIds)) {
            echo json_encode(['draw' => $draw, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []]);
            exit;
        }

        $in = buildInClause($catIds);

        $unionSql = "
            SELECT " . sayacGirisTarihiSql() . " as tarih, 'Yeni Sayaç Girişi' as islem_tipi, COUNT(id) as adet, 'gelen' as yon
            FROM demirbas
                        WHERE kategori_id IN ($in) AND firma_id = ? AND silinme_tarihi IS NULL
                            AND LOWER(COALESCE(durum,'')) NOT LIKE '%hurda%'
                            AND LOWER(COALESCE(demirbas_adi,'')) NOT LIKE '%hurda%'
            GROUP BY " . sayacGirisTarihiSql() . "

            UNION ALL

            SELECT DATE(h.tarih) as tarih, 'KASKİ İşlemi' as islem_tipi, SUM(h.miktar) as adet, 'giden' as yon
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON h.demirbas_id = d.id
            WHERE d.kategori_id IN ($in) AND d.firma_id = ? AND h.silinme_tarihi IS NULL
                            AND h.hareket_tipi = 'sarf'
                            AND (
                                        LOWER(COALESCE(h.aciklama,'')) LIKE '%kask%'
                                        OR (LOWER(COALESCE(d.durum,'')) = 'kaskiye teslim edildi' AND DATE(d.kaskiye_teslim_tarihi) = DATE(h.tarih))
                                    )
            GROUP BY DATE(h.tarih), islem_tipi, yon
        ";

        $wrapWhere = "";
        $wrapParams = array_merge($catIds, [$firmaId], $catIds, [$firmaId]);
        if ($search !== '') {
            $wrapWhere = " WHERE DATE_FORMAT(sub.tarih, '%d.%m.%Y') LIKE ? OR sub.islem_tipi LIKE ?";
            $wrapParams[] = '%' . $search . '%';
            $wrapParams[] = '%' . $search . '%';
        }

        if (!empty($columns) && is_array($columns)) {
            $kolonSql = '';
            $kolonParams = [];
            applyColumnSearchConditions($columns, [
                1 => ['field' => 'sub.tarih', 'type' => 'date'],
                2 => ['field' => 'sub.islem_tipi', 'type' => 'string'],
                3 => ['field' => "(CASE WHEN sub.yon = 'gelen' THEN 'Giriş' ELSE 'Çıkış' END)", 'type' => 'string'],
                4 => ['field' => 'sub.adet', 'type' => 'number'],
            ], $kolonParams, $kolonSql);
            if ($kolonSql !== '') {
                $wrapWhere = ($wrapWhere === '' ? ' WHERE 1=1' : ' WHERE (' . substr($wrapWhere, 7) . ')') . $kolonSql;
                $wrapParams = array_merge($wrapParams, $kolonParams);
            }
        }

        $countSql = $Demirbas->db->prepare("SELECT COUNT(*) FROM ($unionSql) sub $wrapWhere");
        $countSql->execute($wrapParams);
        $total = (int) $countSql->fetchColumn();

        $dataSql = $Demirbas->db->prepare("SELECT * FROM ($unionSql) sub $wrapWhere ORDER BY sub.tarih DESC LIMIT $length OFFSET $start");
        $dataSql->execute($wrapParams);
        $rows = $dataSql->fetchAll(PDO::FETCH_OBJ);

        $data = [];
        foreach ($rows as $r) {
            $yonBadge = $r->yon === 'gelen'
                ? sayacRozet('success', '<i class="bx bx-down-arrow-alt me-1"></i>Giriş')
                : sayacRozet('danger', '<i class="bx bx-up-arrow-alt me-1"></i>Çıkış');
            $data[] = [
                'tarih' => '<span class="text-nowrap fw-medium">' . Date::dmY($r->tarih) . '</span>',
                'islem_tarih_raw' => $r->tarih,
                'islem_tipi_raw' => $r->islem_tipi,
                'islem_tipi' => htmlspecialchars((string) $r->islem_tipi, ENT_QUOTES, 'UTF-8'),
                'yon' => '<span class="text-nowrap">' . $yonBadge . '</span>',
                'adet' => '<span class="fw-semibold">' . (int)$r->adet . '</span>'
            ];
        }

        echo json_encode(['draw' => $draw, 'recordsTotal' => $total, 'recordsFiltered' => $total, 'data' => $data]);
        exit;
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

// Tüm Personel Toplam Özet (Personel Sekmesi Üst KPI)
if ($action == "sayac-personel-all-summary") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (empty($catIds)) {
            jsonResponse("success", "Başarılı", [
                'toplam_verilen' => 0, 'toplam_takilan' => 0, 'elde_kalan_yeni' => 0,
                'toplam_hurda' => 0, 'toplam_teslim_hurda' => 0, 'elde_kalan_hurda' => 0
            ]);
        }

        $in = buildInClause($catIds);
        $params = array_merge($catIds, [$firmaId]);

        $sql = $Demirbas->db->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    THEN h.miktar ELSE 0 END), 0) as toplam_verilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0) as toplam_takilan,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as elde_kalan_yeni,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0)
                + COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND (LOWER(COALESCE(d.durum, '')) LIKE '%hurda%' OR LOWER(COALESCE(d.demirbas_adi, '')) LIKE '%hurda%')
                    THEN h.miktar ELSE 0 END), 0) as toplam_hurda,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%') THEN h.miktar ELSE 0 END), 0) as toplam_teslim_hurda,
                (COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0)
                + COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND (LOWER(COALESCE(d.durum, '')) LIKE '%hurda%' OR LOWER(COALESCE(d.demirbas_adi, '')) LIKE '%hurda%')
                    THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%') THEN h.miktar ELSE 0 END), 0)) as elde_kalan_hurda
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
                        WHERE h.silinme_tarihi IS NULL
                            AND d.kategori_id IN ($in)
                            AND d.firma_id = ?
                            AND h.personel_id IS NOT NULL
                            AND NOT (
                                        h.hareket_tipi = 'sarf'
                                        AND (
                                                LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'
                                                OR LOWER(COALESCE(d.durum, '')) = 'kaskiye teslim edildi'
                                        )
                            )
        ");
        $sql->execute($params);
        $r = $sql->fetch(PDO::FETCH_OBJ);

        jsonResponse("success", "Başarılı", [
            'toplam_verilen' => (int)($r->toplam_verilen ?? 0),
            'toplam_takilan' => (int)($r->toplam_takilan ?? 0),
            'elde_kalan_yeni' => max(0, (int)($r->elde_kalan_yeni ?? 0)),
            'toplam_hurda' => max(0, (int)($r->toplam_hurda ?? 0)),
            'toplam_teslim_hurda' => max(0, (int)($r->toplam_teslim_hurda ?? 0)),
            'elde_kalan_hurda' => max(0, (int)($r->elde_kalan_hurda ?? 0))
        ]);
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

// Sayaç Personel Listesi (Personel Bazlı Gruplanmış)
if ($action == "sayac-personel-list") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $draw = (int) ($_POST['draw'] ?? 1);
        $start = max(0, (int) ($_POST['start'] ?? 0));
        $length = (int) ($_POST['length'] ?? 25);
        $search = trim($_POST['search']['value'] ?? '');
        $columns = $_POST['columns'] ?? [];

        $yeniKosul = "LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%' AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'";
        $hurdaKosul = "(LOWER(COALESCE(d.durum, '')) LIKE '%hurda%' OR LOWER(COALESCE(d.demirbas_adi, '')) LIKE '%hurda%')";
        $kaskiDisi = "LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'";

        $ozetSql = "
            SELECT
                h.personel_id,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' AND $yeniKosul THEN h.miktar ELSE 0 END), 0) as aldigi_yeni,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf' AND $yeniKosul AND $kaskiDisi THEN h.miktar ELSE 0 END), 0) as taktigi,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip' AND $yeniKosul THEN h.miktar ELSE 0 END), 0) as kayip_yeni,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as depo_iade,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' AND $hurdaKosul THEN h.miktar ELSE 0 END), 0) as hurda_zimmet,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%') THEN h.miktar ELSE 0 END), 0) as teslim_hurda
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
            WHERE h.silinme_tarihi IS NULL
              AND h.personel_id IS NOT NULL
              AND d.firma_id = ?
              AND d.kategori_id IN (
                  SELECT k.id FROM tanimlamalar k
                  WHERE k.grup = 'demirbas_kategorisi'
                    AND (LOWER(k.tur_adi) LIKE '%sayaç%' OR LOWER(k.tur_adi) LIKE '%sayac%')
              )
              AND NOT (
                  h.hareket_tipi = 'sarf'
                  AND (
                      LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'
                      OR LOWER(COALESCE(d.durum, '')) = 'kaskiye teslim edildi'
                  )
              )
            GROUP BY h.personel_id
        ";

        $listeSql = "
            SELECT
                o.personel_id,
                p.adi_soyadi as p_adi,
                COALESCE(p.adi_soyadi, CONCAT('Personel #', o.personel_id)) as personel_adi,
                o.aldigi_yeni,
                o.taktigi,
                (o.aldigi_yeni - o.taktigi - o.kayip_yeni - o.depo_iade) as elinde_yeni,
                (o.taktigi + o.hurda_zimmet) as aldigi_hurda,
                o.teslim_hurda,
                (o.taktigi + o.hurda_zimmet - o.teslim_hurda) as elinde_hurda
            FROM ($ozetSql) o
            LEFT JOIN personel p ON p.id = o.personel_id
        ";

        $params = [$firmaId];
        $whereSql = " WHERE 1=1";
        if ($search !== '') {
            $whereSql .= " AND y.p_adi LIKE ?";
            $params[] = '%' . $search . '%';
        }
        if (!empty($columns) && is_array($columns)) {
            applyColumnSearchConditions($columns, [
                1 => ['field' => 'y.personel_adi', 'type' => 'string'],
                2 => ['field' => 'y.aldigi_yeni', 'type' => 'number'],
                3 => ['field' => 'y.taktigi', 'type' => 'number'],
                4 => ['field' => 'GREATEST(y.elinde_yeni, 0)', 'type' => 'number'],
                5 => ['field' => 'y.aldigi_hurda', 'type' => 'number'],
                6 => ['field' => 'y.teslim_hurda', 'type' => 'number'],
                7 => ['field' => 'GREATEST(y.elinde_hurda, 0)', 'type' => 'number'],
            ], $params, $whereSql);
        }

        $siralama = [
            1 => 'y.p_adi',
            2 => 'y.aldigi_yeni',
            3 => 'y.taktigi',
            4 => 'y.elinde_yeni',
            5 => 'y.aldigi_hurda',
            6 => 'y.teslim_hurda',
            7 => 'y.elinde_hurda',
        ];
        $orderCol = (int) ($_POST['order'][0]['column'] ?? 1);
        $orderDir = (($_POST['order'][0]['dir'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';
        $orderSql = isset($siralama[$orderCol]) ? $siralama[$orderCol] . ' ' . $orderDir : 'y.p_adi ASC';
        if ($orderCol !== 1) {
            $orderSql .= ', y.p_adi ASC';
        }

        $sql = $Demirbas->db->prepare("SELECT y.* FROM ($listeSql) y $whereSql ORDER BY $orderSql");
        $sql->execute($params);
        $tumSatirlar = $sql->fetchAll(PDO::FETCH_OBJ);

        $filtered = count($tumSatirlar);
        $rows = $length > 0 ? array_slice($tumSatirlar, $start, $length) : array_slice($tumSatirlar, $start);

        $data = [];
        $i = $start;
        foreach ($rows as $r) {
            $i++;
            $elindeYeni = max(0, (int) $r->elinde_yeni);
            $elindeHurda = max(0, (int) $r->elinde_hurda);
            $personelId = (int) $r->personel_id;
            $adi = htmlspecialchars((string) $r->personel_adi, ENT_QUOTES, 'UTF-8');
            $data[] = [
                'sira' => '<span class="row-index-badge">' . $i . '</span>',
                'personel_id' => $personelId,
                'personel_adi' => '<span class="personel-detay-link fw-medium text-dark text-nowrap" role="button" tabindex="0" data-personel-id="' . $personelId . '" data-personel-adi="' . $adi . '">' . $adi . '</span>',
                'aldigi_yeni' => '<span class="fw-semibold">' . (int) $r->aldigi_yeni . '</span>',
                'taktigi' => '<span class="fw-semibold text-success">' . (int) $r->taktigi . '</span>',
                'elinde_yeni' => $elindeYeni > 0 ? sayacRozet('warning', (string) $elindeYeni) : '<span class="text-secondary">0</span>',
                'aldigi_hurda' => '<span class="fw-semibold">' . (int) $r->aldigi_hurda . '</span>',
                'teslim_hurda' => '<span class="text-secondary">' . (int) $r->teslim_hurda . '</span>',
                'elinde_hurda' => $elindeHurda > 0
                    ? '<span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold hurda-iade-trigger" role="button" title="Hurda iade al" data-personel-id="' . $personelId . '">' . $elindeHurda . '</span>'
                    : '<span class="text-secondary">0</span>'
            ];
        }

        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json');
        echo json_encode([
            'draw' => (int) $draw,
            'recordsTotal' => (int) $filtered,
            'recordsFiltered' => (int) $filtered,
            'data' => $data
        ]);
        exit;
    } catch (Exception $ex) {
        if (ob_get_length()) ob_clean();
        error_log('sayac-personel-list: ' . $ex->getMessage());
        jsonResponse("error", "Personel listesi alınamadı.");
    }
}


// Detaylı Günlük Personel İşlemleri (Accordion için)
if ($action == "sayac-personel-daily-details") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $personelId = intval($_POST['personel_id'] ?? 0);
        $date = $_POST['date'] ?? '';

        if ($personelId <= 0 || empty($date)) {
            jsonResponse('error', 'Personel ve Tarih seçimi zorunludur.');
        }

        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (empty($catIds)) {
            jsonResponse('success', 'Başarılı', ['data' => []]);
        }

        $in = buildInClause($catIds);
        $sql = $Demirbas->db->prepare(" 
            SELECT
                h.tarih,
                h.hareket_tipi,
                h.miktar,
                h.aciklama,
                d.demirbas_adi,
                d.marka,
                d.model,
                d.seri_no,
                d.durum as d_durum
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
            WHERE h.silinme_tarihi IS NULL
              AND h.personel_id = ?
              AND DATE(h.tarih) = ?
              AND d.kategori_id IN ($in)
              AND d.firma_id = ?
            ORDER BY h.tarih DESC
        ");
        $sql->execute(array_merge([$personelId, $date], $catIds, [$firmaId]));
        $rows = $sql->fetchAll(PDO::FETCH_OBJ);

        $data = [];
        $durumMap = [
            'aktif' => '<span class="badge" style="background: #10b981; color: #fff; padding: 4px 10px; border-radius: 50px; font-weight: 600; font-size:11px;">Boşta</span>',
            'pasif' => '<span class="badge" style="background: #64748b; color: #fff; padding: 4px 10px; border-radius: 50px; font-weight: 600; font-size:11px;">Pasif</span>',
            'arizali' => '<span class="badge" style="background: #f59e0b; color: #fff; padding: 4px 10px; border-radius: 50px; font-weight: 600; font-size:11px;">Arızalı</span>',
            'hurda' => '<span class="badge" style="background: #ef4444; color: #fff; padding: 4px 10px; border-radius: 50px; font-weight: 600; font-size:11px;">Hurda</span>',
            'kaskiye teslim edildi' => '<span class="badge" style="background: #06b6d4; color: #fff; padding: 4px 10px; border-radius: 50px; font-weight: 600; font-size:11px;">Kaskiye Teslim</span>',
        ];

        foreach ($rows as $r) {
            $data[] = [
                'tarih' => date('H:i', strtotime($r->tarih)),
                'tip' => DemirbasHareketModel::getHareketTipiBadge($r->hareket_tipi),
                'miktar' => (int) $r->miktar,
                'demirbas' => htmlspecialchars((string) $r->demirbas_adi),
                'marka_model' => htmlspecialchars((string) ($r->marka . ' ' . $r->model)),
                'seri_no' => htmlspecialchars((string) ($r->seri_no ?? '-')),
                'aciklama' => htmlspecialchars((string) ($r->aciklama ?? '')),
                'durum_badge' => $durumMap[strtolower($r->d_durum ?? 'aktif')] ?? '<span class="badge bg-secondary">' . $r->d_durum . '</span>'
            ];
        }

        jsonResponse('success', 'Başarılı', ['data' => $data]);
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

if ($action == "sayac-personel-summary") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $personelId = intval($_POST['personel_id'] ?? 0);
        if ($personelId <= 0) {
            jsonResponse('error', 'Personel seçimi zorunludur.');
        }

        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (empty($catIds)) {
            jsonResponse('success', 'Başarılı', ['summary' => [
                'bizden_toplam_aldigi' => 0,
                'toplam_taktigi' => 0,
                'elinde_kalan_yeni' => 0,
                'toplam_hurda' => 0,
                'teslim_edilen_hurda' => 0,
                'elinde_kalan_hurda' => 0
            ]]);
        }

        $in = buildInClause($catIds);
        $params = array_merge($catIds, [$firmaId, $personelId]);

        $sql = $Demirbas->db->prepare(" 
            SELECT
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    THEN h.miktar ELSE 0 END), 0) as bizden_toplam_aldigi,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0) as toplam_taktigi,
                (COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0)
                + COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND (LOWER(COALESCE(d.durum, '')) LIKE '%hurda%' OR LOWER(COALESCE(d.demirbas_adi, '')) LIKE '%hurda%')
                    THEN h.miktar ELSE 0 END), 0)) as toplam_hurda,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%') THEN h.miktar ELSE 0 END), 0) as teslim_edilen_hurda,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as elinde_kalan_yeni,
                (COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0)
                + COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND (LOWER(COALESCE(d.durum, '')) LIKE '%hurda%' OR LOWER(COALESCE(d.demirbas_adi, '')) LIKE '%hurda%')
                    THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%') THEN h.miktar ELSE 0 END), 0)) as elinde_kalan_hurda
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
                        WHERE h.silinme_tarihi IS NULL
                            AND h.personel_id = ?
                            AND d.kategori_id IN ($in)
                            AND d.firma_id = ?
                            AND NOT (
                                        h.hareket_tipi = 'sarf'
                                        AND (
                                                LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'
                                                OR LOWER(COALESCE(d.durum, '')) = 'kaskiye teslim edildi'
                                        )
                            )
        ");
        // personel id başa gelecek şekilde yeniden sırala
        $sql->execute(array_merge([$personelId], $catIds, [$firmaId]));
        $row = $sql->fetch(PDO::FETCH_OBJ) ?: (object) [];

        jsonResponse('success', 'Başarılı', ['summary' => [
            'bizden_toplam_aldigi' => (int) ($row->bizden_toplam_aldigi ?? 0),
            'toplam_taktigi' => (int) ($row->toplam_taktigi ?? 0),
            'elinde_kalan_yeni' => max(0, (int) ($row->elinde_kalan_yeni ?? 0)),
            'toplam_hurda' => max(0, (int) ($row->toplam_hurda ?? 0)),
            'teslim_edilen_hurda' => max(0, (int) ($row->teslim_edilen_hurda ?? 0)),
            'elinde_kalan_hurda' => max(0, (int) ($row->elinde_kalan_hurda ?? 0))
        ]]);
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

if ($action == "sayac-personel-history") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $personelId = intval($_POST['personel_id'] ?? 0);
        if ($personelId <= 0) {
            jsonResponse('error', 'Personel seçimi zorunludur.');
        }

        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (empty($catIds)) {
            jsonResponse('success', 'Başarılı', ['rows' => []]);
        }

        $in = buildInClause($catIds);
        $sql = $Demirbas->db->prepare(" 
            SELECT
                DATE(h.tarih) as gun,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    THEN h.miktar ELSE 0 END), 0) as alinan,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0) as taktigi,
                (COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf'
                    AND LOWER(COALESCE(d.durum, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(d.demirbas_adi, '')) NOT LIKE '%hurda%'
                    AND LOWER(COALESCE(h.aciklama, '')) NOT LIKE '%kask%'
                    THEN h.miktar ELSE 0 END), 0)
                + COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet'
                    AND (LOWER(COALESCE(d.durum, '')) LIKE '%hurda%' OR LOWER(COALESCE(d.demirbas_adi, '')) LIKE '%hurda%')
                    THEN h.miktar ELSE 0 END), 0)) as hurda_alinan,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%') THEN h.miktar ELSE 0 END), 0) as hurda_teslim,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip' THEN h.miktar ELSE 0 END), 0) as kayip
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
                        WHERE h.silinme_tarihi IS NULL
                            AND h.personel_id = ?
                            AND d.kategori_id IN ($in)
                            AND d.firma_id = ?
                            AND NOT (
                                        h.hareket_tipi = 'sarf'
                                        AND (
                                                LOWER(COALESCE(h.aciklama, '')) LIKE '%kask%'
                                                OR LOWER(COALESCE(d.durum, '')) = 'kaskiye teslim edildi'
                                        )
                            )
            GROUP BY DATE(h.tarih)
            ORDER BY DATE(h.tarih) DESC
            LIMIT 180
        ");
        $sql->execute(array_merge([$personelId], $catIds, [$firmaId]));
        $rows = $sql->fetchAll(PDO::FETCH_OBJ);

        foreach ($rows as $r) {
            $r->gun_format = Date::engtodt($r->gun);
            $r->net = (int) $r->alinan - (int) $r->taktigi - (int) $r->hurda_teslim - (int) $r->kayip;
        }

        jsonResponse('success', 'Başarılı', ['rows' => $rows]);
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

if ($action == "sayac-hareketler-list") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $draw = intval($_POST['draw'] ?? 0);
        $start = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 25);

        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['sayaç', 'sayac']);
        if (empty($catIds)) {
            echo json_encode(['draw' => $draw, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => []]);
            exit;
        }

        $in = buildInClause($catIds);
        $countSql = $Demirbas->db->prepare(" 
            SELECT COUNT(*)
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
            WHERE h.silinme_tarihi IS NULL AND d.kategori_id IN ($in) AND d.firma_id = ?
        ");
        $countSql->execute(array_merge($catIds, [$firmaId]));
        $total = (int) $countSql->fetchColumn();

        $sql = $Demirbas->db->prepare(" 
            SELECT
                h.tarih,
                h.hareket_tipi,
                h.miktar,
                h.aciklama,
                COALESCE(p.adi_soyadi, '-') as personel_adi,
                COALESCE(d.demirbas_adi, '-') as demirbas_adi
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
            LEFT JOIN personel p ON p.id = h.personel_id
            WHERE h.silinme_tarihi IS NULL AND d.kategori_id IN ($in) AND d.firma_id = ?
            ORDER BY h.tarih DESC
            LIMIT ? OFFSET ?
        ");
        $sql->execute(array_merge($catIds, [$firmaId, $length, $start]));
        $rows = $sql->fetchAll(PDO::FETCH_OBJ);

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                'tarih' => Date::engtodt(date('Y-m-d', strtotime($r->tarih))),
                'personel' => htmlspecialchars((string) $r->personel_adi),
                'demirbas' => htmlspecialchars((string) $r->demirbas_adi),
                'tip' => DemirbasHareketModel::getHareketTipiBadge($r->hareket_tipi),
                'miktar' => (int) $r->miktar,
                'aciklama' => htmlspecialchars((string) ($r->aciklama ?? ''))
            ];
        }

        echo json_encode(['draw' => $draw, 'recordsTotal' => $total, 'recordsFiltered' => $total, 'data' => $data]);
        exit;
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

if ($action == "aparat-global-summary") {
    try {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $catIds = getCategoryIdsByKeywords($Demirbas->db, $firmaId, ['aparat']);
        if (empty($catIds)) {
            jsonResponse("success", "Başarılı", ['depoda' => 0, 'personelde' => 0, 'tuketilen' => 0, 'toplam_cesit' => 0]);
        }

        $in = buildInClause($catIds);
        $params = array_merge($catIds, [$firmaId]);

        $sql1 = $Demirbas->db->prepare("SELECT COALESCE(SUM(kalan_miktar),0) as depoda, COUNT(*) as toplam_cesit FROM demirbas WHERE kategori_id IN ($in) AND firma_id = ? AND silinme_tarihi IS NULL");
        $sql1->execute($params);
        $dep = $sql1->fetch(PDO::FETCH_OBJ) ?: (object) ['depoda' => 0, 'toplam_cesit' => 0];

        $sql2 = $Demirbas->db->prepare(" 
            SELECT
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END),0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi IN ('sarf','kayip') THEN h.miktar ELSE 0 END),0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END),0) as personelde,
                COALESCE(SUM(CASE WHEN h.hareket_tipi IN ('sarf','kayip') THEN h.miktar ELSE 0 END),0) as tuketilen
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
            WHERE h.silinme_tarihi IS NULL AND d.kategori_id IN ($in) AND d.firma_id = ?
        ");
        $sql2->execute($params);
        $mov = $sql2->fetch(PDO::FETCH_OBJ) ?: (object) ['personelde' => 0, 'tuketilen' => 0];

        jsonResponse("success", "Başarılı", [
            'depoda' => (int) ($dep->depoda ?? 0),
            'personelde' => max(0, (int) ($mov->personelde ?? 0)),
            'tuketilen' => max(0, (int) ($mov->tuketilen ?? 0)),
            'toplam_cesit' => (int) ($dep->toplam_cesit ?? 0)
        ]);
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

if ($action == "aparat-personel-list") {
    try {
        $_POST['action'] = 'aparat-personel-ozet';
        $personel_id = intval($_POST['personel_id'] ?? 0);
        $draw = intval($_POST['draw'] ?? 0);
        $start = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 25);

        $whereFilter = $personel_id > 0 ? fn($r) => (int) ($r->personel_id ?? 0) === $personel_id : fn($r) => true;

        $where = " WHERE d.firma_id = ? AND h.silinme_tarihi IS NULL AND LOWER(COALESCE(k.tur_adi, '')) LIKE '%aparat%' ";
        $params = [$_SESSION['firma_id']];
        if ($personel_id > 0) {
            $where .= " AND h.personel_id = ? ";
            $params[] = $personel_id;
        }

        $sql = $Demirbas->db->prepare(" 
            SELECT
                h.personel_id,
                p.adi_soyadi as personel_adi,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END), 0) as toplam_verilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf' THEN h.miktar ELSE 0 END), 0) as toplam_tuketilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as toplam_depo_iade,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip' THEN h.miktar ELSE 0 END), 0) as toplam_kayip,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi IN ('sarf', 'kayip') THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as kalan_miktar
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON h.demirbas_id = d.id
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            LEFT JOIN personel p ON h.personel_id = p.id
            $where
            GROUP BY h.personel_id, p.adi_soyadi
            ORDER BY p.adi_soyadi ASC
        ");
        $sql->execute($params);
        $allRows = array_values(array_filter($sql->fetchAll(PDO::FETCH_OBJ), $whereFilter));

        $total = count($allRows);
        $rows = array_slice($allRows, $start, $length);
        $data = [];
        $i = $start;
        foreach ($rows as $r) {
            $i++;
            $data[] = [
                'sira' => $i,
                'personel_id' => (int) $r->personel_id,
                'personel_adi' => htmlspecialchars((string) ($r->personel_adi ?? ('Personel #' . $r->personel_id))),
                'toplam_verilen' => (int) ($r->toplam_verilen ?? 0),
                'toplam_tuketilen' => (int) ($r->toplam_tuketilen ?? 0),
                'toplam_depo_iade' => (int) ($r->toplam_depo_iade ?? 0),
                'toplam_kayip' => (int) ($r->toplam_kayip ?? 0),
                'kalan_miktar' => max(0, (int) ($r->kalan_miktar ?? 0))
            ];
        }

        echo json_encode(['draw' => $draw, 'recordsTotal' => $total, 'recordsFiltered' => $total, 'data' => $data]);
        exit;
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}


if ($action == "aparat-personel-summary") {
    try {
        $_POST['personel_id'] = intval($_POST['personel_id'] ?? 0);
        $personel_id = intval($_POST['personel_id']);
        if ($personel_id <= 0) {
            jsonResponse('error', 'Personel seçimi zorunludur.');
        }

        $where = " WHERE d.firma_id = ? AND h.silinme_tarihi IS NULL AND LOWER(COALESCE(k.tur_adi, '')) LIKE '%aparat%' AND h.personel_id = ? ";
        $sql = $Demirbas->db->prepare(" 
            SELECT
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END), 0) as toplam_verilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf' THEN h.miktar ELSE 0 END), 0) as toplam_tuketilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as toplam_depo_iade,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip' THEN h.miktar ELSE 0 END), 0) as toplam_kayip,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi IN ('sarf', 'kayip') THEN h.miktar ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as kalan_miktar
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON h.demirbas_id = d.id
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            $where
        ");
        $sql->execute([$_SESSION['firma_id'], $personel_id]);
        $r = $sql->fetch(PDO::FETCH_OBJ) ?: (object) [];

        jsonResponse('success', 'Başarılı', ['summary' => [
            'toplam_verilen' => (int) ($r->toplam_verilen ?? 0),
            'toplam_tuketilen' => (int) ($r->toplam_tuketilen ?? 0),
            'toplam_depo_iade' => (int) ($r->toplam_depo_iade ?? 0),
            'toplam_kayip' => (int) ($r->toplam_kayip ?? 0),
            'kalan_miktar' => max(0, (int) ($r->kalan_miktar ?? 0))
        ]]);
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

if ($action == "aparat-personel-history") {
    try {
        $personelId = intval($_POST['personel_id'] ?? 0);
        if ($personelId <= 0) {
            jsonResponse('error', 'Personel seçimi zorunludur.');
        }

        $sql = $Demirbas->db->prepare(" 
            SELECT
                DATE(h.tarih) as gun,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END), 0) as verilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf' THEN h.miktar ELSE 0 END), 0) as tuketilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as depo_iade,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip' THEN h.miktar ELSE 0 END), 0) as kayip
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON h.demirbas_id = d.id
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE h.silinme_tarihi IS NULL
              AND h.personel_id = ?
              AND d.firma_id = ?
              AND LOWER(COALESCE(k.tur_adi, '')) LIKE '%aparat%'
            GROUP BY DATE(h.tarih)
            ORDER BY DATE(h.tarih) DESC
            LIMIT 180
        ");
        $sql->execute([$personelId, $_SESSION['firma_id']]);
        $rows = $sql->fetchAll(PDO::FETCH_OBJ);
        foreach ($rows as $r) {
            $r->gun_format = Date::engtodt($r->gun);
            $r->net = (int) $r->verilen - (int) $r->tuketilen - (int) $r->depo_iade - (int) $r->kayip;
        }

        jsonResponse('success', 'Başarılı', ['rows' => $rows]);
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}

if ($action == "aparat-hareketler-list") {
    try {
        $draw = intval($_POST['draw'] ?? 0);
        $start = intval($_POST['start'] ?? 0);
        $length = intval($_POST['length'] ?? 25);
        $status_filter = $_POST['status_filter'] ?? '';

        $whereSearch = "";
        $whereParams = [$_SESSION['firma_id']];
        if (!empty($status_filter)) {
            $whereSearch .= " AND h.hareket_tipi = ? ";
            $whereParams[] = $status_filter;
        }

        $sqlCount = $Demirbas->db->prepare(" 
            SELECT COUNT(*)
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE h.silinme_tarihi IS NULL AND d.firma_id = ? AND LOWER(COALESCE(k.tur_adi, '')) LIKE '%aparat%' $whereSearch
        ");
        $sqlCount->execute($whereParams);
        $total = (int) $sqlCount->fetchColumn();

        $sql = $Demirbas->db->prepare(" 
            SELECT
                h.tarih,
                h.hareket_tipi,
                h.miktar,
                h.aciklama,
                COALESCE(p.adi_soyadi, '-') as personel_adi,
                COALESCE(d.demirbas_adi, '-') as demirbas_adi
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON d.id = h.demirbas_id
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            LEFT JOIN personel p ON p.id = h.personel_id
            WHERE h.silinme_tarihi IS NULL AND d.firma_id = ? AND LOWER(COALESCE(k.tur_adi, '')) LIKE '%aparat%' $whereSearch
            ORDER BY h.tarih DESC
            LIMIT ? OFFSET ?
        ");
        $sqlParams = array_merge($whereParams, [$length, $start]);
        $sql->execute($sqlParams);
        $rows = $sql->fetchAll(PDO::FETCH_OBJ);

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                'tarih' => Date::engtodt(date('Y-m-d', strtotime($r->tarih))),
                'personel' => htmlspecialchars((string) $r->personel_adi),
                'demirbas' => htmlspecialchars((string) $r->demirbas_adi),
                'tip' => DemirbasHareketModel::getHareketTipiBadge($r->hareket_tipi),
                'miktar' => (int) $r->miktar,
                'aciklama' => htmlspecialchars((string) ($r->aciklama ?? ''))
            ];
        }

        echo json_encode(['draw' => $draw, 'recordsTotal' => $total, 'recordsFiltered' => $total, 'data' => $data]);
        exit;
    } catch (Exception $ex) {
        jsonResponse('error', $ex->getMessage());
    }
}
// ============== SERVİS KAYDI İŞLEMLERİ ==============

if ($action == "servis-listesi") {
    $result = $Servis->getDatatableList($_POST);
    $data = [];

    $start = intval($_POST['start'] ?? 0);
    $i = $start;
    foreach ($result['data'] as $row) {
        $i++;

        $demirbasAdiHtml = '<b>' . htmlspecialchars($row->demirbas_adi ?? 'Silinmiş Demirbaş', ENT_QUOTES, 'UTF-8') . '</b>';
        $subDetails = [];
        if (!empty($row->demirbas_no)) {
            $subDetails[] = htmlspecialchars($row->demirbas_no, ENT_QUOTES, 'UTF-8');
        }
        if (!empty($row->seri_no)) {
            $subDetails[] = 'SN: ' . htmlspecialchars($row->seri_no, ENT_QUOTES, 'UTF-8');
        }
        if (!empty($subDetails)) {
            $demirbasAdiHtml .= '<br><small class="text-muted">' . implode(' | ', $subDetails) . '</small>';
        }

        $encId = Security::encrypt($row->id);
        $faturaVar = !empty($row->fatura_dosya_adi);
        $data[] = [
            "sira" => '<span class="row-index-badge">' . $i . '</span>',
            "enc_id" => $encId,
            "demirbas_adi" => $demirbasAdiHtml,
            "servis_tarihi" => Date::engtodt($row->servis_tarihi),
            "iade_tarihi" => $row->iade_tarihi
                ? Date::engtodt($row->iade_tarihi)
                : '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Serviste</span>',
            "servis_adi" => htmlspecialchars($row->servis_adi ?? '-', ENT_QUOTES, 'UTF-8'),
            "teslim_eden" => htmlspecialchars($row->teslim_eden_adi ?? '-', ENT_QUOTES, 'UTF-8'),
            "islem_detay" => '<div class="fw-medium text-wrap" style="min-width:260px;max-width:380px;white-space:normal">' . htmlspecialchars($row->servis_nedeni ?? '-', ENT_QUOTES, 'UTF-8') . '</div><div class="font-size-12 text-secondary text-wrap" style="min-width:260px;max-width:380px;white-space:normal">' . htmlspecialchars($row->yapilan_islemler ?? '-', ENT_QUOTES, 'UTF-8') . '</div>',
            "tutar" => '<span class="text-nowrap fw-semibold">' . Helper::formattedMoney($row->tutar) . '</span>',
            "islemler" => '
                <div class="action-btn-group">'
                . ($faturaVar ? '<a href="views/demirbas/servis-fatura-goruntule.php?id=' . rawurlencode($encId) . '" target="_blank" rel="noopener" class="btn btn-subtle-primary table-action-btn" title="Faturayı Görüntüle"><i class="bx bx-file"></i></a>' : '') . '
                    <button type="button" class="btn btn-subtle-warning table-action-btn servis-duzenle" data-id="' . $encId . '" title="Düzenle">
                        <i class="bx bx-edit"></i>
                    </button>
                    <button type="button" class="btn btn-subtle-danger table-action-btn servis-sil" data-id="' . $encId . '" title="Sil">
                        <i class="bx bx-trash"></i>
                    </button>
                </div>'
        ];
    }

    $baslangic = !empty($_POST['baslangic']) ? Date::dttoeng($_POST['baslangic']) : null;
    $bitis = !empty($_POST['bitis']) ? Date::dttoeng($_POST['bitis']) : null;
    $stats = $Servis->getStats($baslangic, $bitis);

    echo json_encode([
        "draw" => $result['draw'],
        "recordsTotal" => $result['recordsTotal'],
        "recordsFiltered" => $result['recordsFiltered'],
        "data" => $data,
        "stats" => [
            "toplam_kayit" => $stats->toplam_kayit ?? 0,
            "aktif_sayisi" => $stats->servisteki_sayisi ?? 0,
            "biten_sayisi" => $stats->biten_sayisi ?? 0,
            "toplam_maliyet" => Helper::formattedMoney($stats->toplam_maliyet ?? 0)
        ]
    ]);
    exit;
}

if ($action == "servis-detay") {
    $id = Security::decrypt($_POST['id']);
    $kayit = $Servis->findForCompany($id);

    if ($kayit) {
        $demirbas = $Demirbas->find($kayit->demirbas_id);
        $kayit->demirbas_adi = $demirbas->demirbas_adi;
        $kayit->demirbas_no = $demirbas->demirbas_no;
        $kayit->servis_tarihi_formatted = Date::engtodt($kayit->servis_tarihi);
        $kayit->iade_tarihi_formatted = $kayit->iade_tarihi ? Date::engtodt($kayit->iade_tarihi) : '';
        $kayit->tutar = Helper::formattedMoney($kayit->tutar);
        $kayit->fatura_dosyasi_var = !empty($kayit->fatura_dosya_adi);
        $kayit->fatura_goruntule_url = $kayit->fatura_dosyasi_var
            ? '/views/demirbas/servis-fatura-goruntule.php?id=' . rawurlencode(Security::encrypt($kayit->id))
            : null;
        unset($kayit->fatura_dosya_adi);

        jsonResponse("success", "Veri getirildi", ["data" => $kayit]);
    } else {
        jsonResponse("error", "Kayıt bulunamadı");
    }
}

if ($action == "servis-kaydet") {
    $id = Security::decrypt($_POST['id'] ?? '');

    $mevcutKayit = $id ? $Servis->findForCompany($id) : null;
    if ($id && !$mevcutKayit) {
        jsonResponse("error", "Servis kaydı bulunamadı veya bu kayıt için yetkiniz yok.");
    }

    $faturaDosyasi = $_FILES['fatura_dosyasi'] ?? null;
    $faturaHazir = null;
    if ($faturaDosyasi && ($faturaDosyasi['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($faturaDosyasi['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($faturaDosyasi['tmp_name'])) {
            jsonResponse("error", "Servis faturası yüklenemedi.");
        }

        $allowedTypes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
        $maxSize = 8 * 1024 * 1024;
        $mimeType = (string) (new finfo(FILEINFO_MIME_TYPE))->file($faturaDosyasi['tmp_name']);
        if (!in_array($mimeType, $allowedTypes, true)) {
            jsonResponse("error", "Servis faturası PDF, JPG, PNG veya WEBP formatında olmalıdır.");
        }
        if (($faturaDosyasi['size'] ?? 0) <= 0 || $faturaDosyasi['size'] > $maxSize) {
            jsonResponse("error", "Servis faturası en fazla 8 MB olabilir.");
        }

        $binaryData = file_get_contents($faturaDosyasi['tmp_name']);
        if ($binaryData === false) {
            jsonResponse("error", "Servis faturası okunamadı.");
        }
        $faturaHazir = [
            'binary' => Security::encryptFile($binaryData),
            'dosya_adi' => bin2hex(random_bytes(16)) . '.enc',
            'orijinal_adi' => basename((string) $faturaDosyasi['name']),
            'mime_tipi' => $mimeType,
            'boyut' => (int) $faturaDosyasi['size']
        ];
    }

    $data = [
        "id" => $id ?: 0,
        "firma_id" => $_SESSION['firma_id'],
        "demirbas_id" => $_POST['demirbas_id'],
        "teslim_eden_personel_id" => $_POST['teslim_eden_personel_id'] ?? null,
        "servis_tarihi" => Date::dttoeng($_POST['servis_tarihi']),
        "iade_tarihi" => !empty($_POST['iade_tarihi']) ? Date::dttoeng($_POST['iade_tarihi']) : null,
        "servis_adi" => $_POST['servis_adi'] ?? null,
        "servis_nedeni" => $_POST['servis_nedeni'] ?? null,
        "yapilan_islemler" => $_POST['yapilan_islemler'] ?? null,
        "tutar" => Helper::formattedMoneyToNumber($_POST['tutar'] ?? 0),
        "fatura_no" => $_POST['fatura_no'] ?? null,
        "olusturan_kullanici_id" => $_SESSION['id'] ?? null
    ];

    try {
        $kayitEncId = $Servis->saveWithAttr($data);
        $kayitId = $id ?: (int) Security::decrypt($kayitEncId);

        if ($faturaHazir) {
            $baseFaturaDir = dirname(__DIR__, 2) . '/files/demirbas_servis_fatura/';
            if (!is_dir($baseFaturaDir)) {
                @mkdir($baseFaturaDir, 0777, true);
                @chmod($baseFaturaDir, 0777);
            }
            $dir = $baseFaturaDir . $kayitId . '/';
            if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
                throw new Exception('Fatura klasörü oluşturulamadı.');
            }
            $hedef = $dir . $faturaHazir['dosya_adi'];
            if (file_put_contents($hedef, $faturaHazir['binary'], LOCK_EX) === false) {
                throw new Exception('Fatura dosyası kaydedilemedi.');
            }
            if (!$Servis->updateFaturaDosyasi($kayitId, $faturaHazir['dosya_adi'], $faturaHazir['orijinal_adi'], $faturaHazir['mime_tipi'], $faturaHazir['boyut'])) {
                @unlink($hedef);
                throw new Exception('Fatura bilgileri kaydedilemedi.');
            }
            if ($mevcutKayit && !empty($mevcutKayit->fatura_dosya_adi)) {
                $eskiDosya = $dir . basename($mevcutKayit->fatura_dosya_adi);
                if (is_file($eskiDosya) && $eskiDosya !== $hedef) {
                    @unlink($eskiDosya);
                }
            }
        }

        // Demirbaş durumunu güncelle
        // Eğer iade tarihi boşsa 'serviste', doluysa 'aktif' yap
        $new_status = empty($data['iade_tarihi']) ? 'serviste' : 'aktif';

        $Demirbas->saveWithAttr([
            "id" => $data['demirbas_id'],
            "durum" => $new_status
        ]);

        jsonResponse("success", "Servis kaydı başarıyla kaydedildi.");
    } catch (Exception $e) {
        jsonResponse("error", "Kaydedilemedi: " . $e->getMessage());
    }
}

if ($action == "servis-sil") {
    $id = Security::decrypt($_POST['id']);
    try {
        // Silmeden önce demirbaş ID'sini al
        $kayit = $Servis->findForCompany($id);
        if ($kayit) {
            $demirbas_id = $kayit->demirbas_id;
            $Servis->softDelete($id);

            // Eğer silinen kayıt aktif bir servis kaydıysa (iade edilmemişse), demirbaşı 'aktif'e çek
            if (empty($kayit->iade_tarihi)) {
                $Demirbas->saveWithAttr([
                    "id" => $demirbas_id,
                    "durum" => 'aktif'
                ]);
            }
        }

        jsonResponse("success", "Kayıt silindi.");
    } catch (Exception $e) {
        jsonResponse("error", "Silinemedi: " . $e->getMessage());
    }
}

// Zimmet grafik istatistikleri
if ($action == "zimmet-stats-chart") {
    try {
        $personel_id = intval($_POST["personel_id"] ?? 0);
        $where = " WHERE d.firma_id = ? ";
        $params = [$_SESSION['firma_id']];
        if ($personel_id > 0) {
            $where .= " AND z.personel_id = ? ";
            $params[] = $personel_id;
        }

        // Kategori Bazlı Dağılım
        $sqlKat = $Demirbas->db->prepare("
            SELECT COALESCE(k.tur_adi, 'Kategorisiz') as label, COUNT(*) as value
            FROM demirbas_zimmet z
            INNER JOIN demirbas d ON z.demirbas_id = d.id
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            $where
            GROUP BY COALESCE(k.tur_adi, 'Kategorisiz')
        ");
        $sqlKat->execute($params);
        $katData = $sqlKat->fetchAll(PDO::FETCH_OBJ);

        // Durum Bazlı Dağılım
        $sqlDurum = $Demirbas->db->prepare("
            SELECT z.durum as label, COUNT(*) as value
            FROM demirbas_zimmet z
            INNER JOIN demirbas d ON z.demirbas_id = d.id
            $where
            GROUP BY z.durum
        ");
        $sqlDurum->execute($params);
        $durumData = $sqlDurum->fetchAll(PDO::FETCH_OBJ);

        // Durum label'larını türkçeleştir
        $durumMap = [
            'teslim' => 'Zimmetli',
            'iade' => 'İade Edildi',
            'kayip' => 'Kayıp',
            'arizali' => 'Arızalı'
        ];
        $durumDataFormatted = [];
        foreach ($durumData as $d) {
            $durumDataFormatted[] = [
                'label' => $durumMap[strtolower($d->label)] ?? $d->label,
                'value' => intval($d->value)
            ];
        }

        jsonResponse("success", "Başarılı", [
            "katData" => $katData,
            "durumData" => $durumDataFormatted
        ]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Aparat personel özetleri (toplam verilen / tüketilen / iade alınan / kalan)
if ($action == "aparat-personel-ozet") {
    try {
        $personel_id = intval($_POST["personel_id"] ?? 0);

        $where = " WHERE d.firma_id = ? AND h.silinme_tarihi IS NULL AND LOWER(COALESCE(k.tur_adi, '')) LIKE '%aparat%' ";
        $params = [$_SESSION['firma_id']];

        if ($personel_id > 0) {
            $where .= " AND h.personel_id = ? ";
            $params[] = $personel_id;
        }

        $sql = $Demirbas->db->prepare(" 
            SELECT 
                h.personel_id,
                p.adi_soyadi as personel_adi,
                COUNT(*) as islem_sayisi,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END), 0) as toplam_verilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'sarf' THEN h.miktar ELSE 0 END), 0) as toplam_tuketilen,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%') THEN h.miktar ELSE 0 END), 0) as toplam_iade,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) as toplam_depo_iade,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'kayip' THEN h.miktar ELSE 0 END), 0) as toplam_kayip,
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END), 0) +
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND (h.aciklama IS NULL OR h.aciklama NOT LIKE '[DEPO_IADE]%') THEN h.miktar ELSE 0 END), 0) -
                COALESCE(SUM(CASE WHEN h.hareket_tipi = 'iade' AND h.aciklama LIKE '[DEPO_IADE]%' THEN h.miktar ELSE 0 END), 0) -
                COALESCE(SUM(CASE WHEN h.hareket_tipi IN ('sarf', 'kayip') THEN h.miktar ELSE 0 END), 0) as kalan_miktar
            FROM demirbas_hareketler h
            INNER JOIN demirbas d ON h.demirbas_id = d.id
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            LEFT JOIN personel p ON h.personel_id = p.id
            $where
            GROUP BY h.personel_id, p.adi_soyadi
            HAVING toplam_verilen > 0 OR toplam_tuketilen > 0 OR toplam_iade > 0 OR kalan_miktar != 0
            ORDER BY p.adi_soyadi ASC
        ");
        $sql->execute($params);
        $rows = $sql->fetchAll(PDO::FETCH_OBJ);

        $totals = [
            'islem_sayisi' => 0,
            'toplam_verilen' => 0,
            'toplam_tuketilen' => 0,
            'toplam_iade' => 0,
            'toplam_depo_iade' => 0,
            'kalan_miktar' => 0
        ];

        foreach ($rows as $r) {
            $totals['islem_sayisi'] += (int) ($r->islem_sayisi ?? 0);
            $totals['toplam_verilen'] += (int) ($r->toplam_verilen ?? 0);
            $totals['toplam_tuketilen'] += (int) ($r->toplam_tuketilen ?? 0);
            $totals['toplam_iade'] += (int) ($r->toplam_iade ?? 0);
            $totals['toplam_depo_iade'] += (int) ($r->toplam_depo_iade ?? 0);
            $totals['kalan_miktar'] += (int) ($r->kalan_miktar ?? 0);
        }

        jsonResponse("success", "Başarılı", [
            'rows' => $rows,
            'totals' => $totals
        ]);
    } catch (Exception $ex) {
        jsonResponse("error", $ex->getMessage());
    }
}

// Gelişmiş filtreler için benzersiz değerleri getir
if ($action == "get-unique-values") {
    $column = $_POST['column'] ?? '';
    if (empty($column))
        jsonResponse("error", "Column missing");

    try {
        $firma_id = $_SESSION['firma_id'];
        $tab = $_POST['tab'] ?? '';
        $rows = [];

        if ($column === 'durum') {
            if ($tab === 'sayac' || $tab === 'aparat' || $tab === 'demirbas') {
                $sql = "SELECT DISTINCT durum as val FROM demirbas WHERE silinme_tarihi IS NULL AND firma_id = ? ORDER BY val ASC";
            } else {
                $sql = "SELECT DISTINCT z.durum as val FROM demirbas_zimmet z 
                        LEFT JOIN demirbas d ON z.demirbas_id = d.id 
                        WHERE z.silinme_tarihi IS NULL AND d.firma_id = ? ORDER BY val ASC";
            }
            $stmt = $Demirbas->db->prepare($sql);
            $stmt->execute([$firma_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($column === 'kategori_adi') {
            $sql = "SELECT DISTINCT k.tur_adi as val FROM demirbas d
                    INNER JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
                    WHERE d.firma_id = ? ORDER BY val ASC";
            $stmt = $Demirbas->db->prepare($sql);
            $stmt->execute([$firma_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($column === 'personel_adi') {
            $sql = "SELECT DISTINCT p.adi_soyadi as val FROM demirbas_zimmet z
                    INNER JOIN personel p ON z.personel_id = p.id
                    LEFT JOIN demirbas d ON z.demirbas_id = d.id
                    WHERE z.silinme_tarihi IS NULL AND d.firma_id = ? ORDER BY val ASC";
            $stmt = $Demirbas->db->prepare($sql);
            $stmt->execute([$firma_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } elseif ($column === 'marka_model' || $column === 'marka_sade') {
            $sql = "SELECT DISTINCT d.marka as val FROM demirbas d 
                    WHERE d.firma_id = ? AND d.marka IS NOT NULL AND d.marka != '' ORDER BY val ASC";
            $stmt = $Demirbas->db->prepare($sql);
            $stmt->execute([$firma_id]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            jsonResponse("error", "Invalid column: " . $column);
        }

        $results = [];
        $isSayacTab = ($tab === 'sayac');

        $durumMap = [
            'aktif' => ($isSayacTab ? 'Yeni' : 'Boşta'),
            'pasif' => 'Pasif',
            'arizali' => 'Arızalı',
            'hurda' => 'Hurda',
            'personelde' => 'Personelde',
            'kaskiye teslim edildi' => 'KASKİ\'ye İade Edildi',
            // Zimmet tablosu için
            'teslim' => 'Zimmetli',
            'iade' => 'İade Edildi',
            'kayip' => 'Kayıp'
        ];

        foreach ($rows as $r) {
            $val = $r['val'] ?? '(Boş)';
            if ($column === 'durum') {
                $results[] = $durumMap[strtolower($val)] ?? $val;
            } else {
                $results[] = $val;
            }
        }

        jsonResponse("success", "OK", ["data" => array_values(array_unique($results))]);
    } catch (Exception $e) {
        jsonResponse("error", $e->getMessage());
    }
}
