<?php

session_start();
require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Helper\Helper;
use App\Helper\Security;
use App\Service\Gate;
use App\Model\TanimlamalarModel;
use App\Model\SettingsModel;
use App\Model\MenuModel;
use App\Model\SystemLogModel;
use App\Model\PermissionPolicyModel;
use App\Model\SozlesmeDonemModel;

$Tanimlamalar = new TanimlamalarModel();
$Settings = new SettingsModel();
$firma_id = $_SESSION["firma_id"];
$action = (string) ($_POST['action'] ?? '');

/**firma id boş ise işlem yapma */
if ($firma_id == 0 || $firma_id == null) {
    echo json_encode(["status" => "error", "message" => "Firma bilgileri bulunamadı."]);
    exit;
}

$permissionPolicy = new PermissionPolicyModel();
if ($permissionPolicy->isReady()) {
    Gate::authorizeApiPolicy('tanimlamalar/api', $action);
} elseif (!Gate::allowsAny([
    'tanimlamalar/gelir-gider-turu', 'tanimlamalar/ekip-kodu', 'tanimlamalar/is-turu',
    'tanimlamalar/izin-turu', 'tanimlamalar/unvan-ucret',
    'tanimlamalar/demirbas-kategorileri', 'tanimlamalar/defter-kodu',
    'tanimlamalar/donem-tanimlari',
])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Tanımlama işlemleri için yetkiniz bulunmamaktadır.'], JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// SÖZLEŞME / ÇALIŞMA DÖNEMLERİ API İŞLEMLERİ
// ==========================================
$SozlesmeDonem = new SozlesmeDonemModel();
$userId = (int) ($_SESSION['user_id'] ?? $_SESSION['user']->id ?? 0);

// 1. Dönem Listesi (DataTables Ajax)
if ($action === 'donem-liste') {
    try {
        $result = $SozlesmeDonem->ajaxList($_POST, (int)$firma_id);
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        echo json_encode([
            'draw' => (int)($_POST['draw'] ?? 0),
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
            'data' => [],
            'error' => 'Dönem listesi alınamadı: ' . $e->getMessage()
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// 2. Tekil Dönem Getir (Düzenleme Modalı İçin)
if ($action === 'donem-getir') {
    $rawId = (int) Security::decrypt($_POST['id'] ?? '');
    if ($rawId <= 0) {
        $rawId = (int) ($_POST['raw_id'] ?? 0);
    }

    $donem = $SozlesmeDonem->getDonemById($rawId, (int)$firma_id);
    if ($donem) {
        echo json_encode([
            'status' => 'success',
            'data' => [
                'id' => Security::encrypt($donem->id),
                'raw_id' => (int)$donem->id,
                'donem_adi' => $donem->donem_adi,
                'baslangic_tarihi' => $donem->baslangic_tarihi,
                'bitis_tarihi' => $donem->bitis_tarihi,
                'is_active' => (int)$donem->is_active,
                'aciklama' => $donem->aciklama ?? ''
            ]
        ], JSON_UNESCAPED_UNICODE);
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Dönem kaydı bulunamadı.'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// 3. Dönem Kaydet / Güncelle
if ($action === 'donem-kaydet') {
    $encId = $_POST['id'] ?? '';
    $rawId = 0;
    if (!empty($encId)) {
        $rawId = (int) Security::decrypt($encId);
        if ($rawId <= 0) {
            $rawId = (int) ($_POST['raw_id'] ?? 0);
        }
    }

    $data = [
        'id' => $rawId,
        'donem_adi' => $_POST['donem_adi'] ?? '',
        'baslangic_tarihi' => $_POST['baslangic_tarihi'] ?? '',
        'bitis_tarihi' => $_POST['bitis_tarihi'] ?? '',
        'is_active' => !empty($_POST['is_active']) ? 1 : 0,
        'aciklama' => $_POST['aciklama'] ?? ''
    ];

    $res = $SozlesmeDonem->saveDonem($data, (int)$firma_id, $userId);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// 4. Dönemi Aktif Yap
if ($action === 'donem-aktif-yap') {
    $encId = $_POST['id'] ?? '';
    $rawId = (int) Security::decrypt($encId);
    if ($rawId <= 0) {
        $rawId = (int) ($_POST['raw_id'] ?? 0);
    }

    $res = $SozlesmeDonem->setActive($rawId, (int)$firma_id, $userId);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// 5. Dönem Sil (Soft Delete)
if ($action === 'donem-sil') {
    $encId = $_POST['id'] ?? '';
    $rawId = (int) Security::decrypt($encId);
    if ($rawId <= 0) {
        $rawId = (int) ($_POST['raw_id'] ?? 0);
    }

    $res = $SozlesmeDonem->deleteDonem($rawId, (int)$firma_id, $userId);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// 6. Dönem Özet KPI Verisi
if ($action === 'donem-ozet') {
    $summary = $SozlesmeDonem->summary((int)$firma_id);
    echo json_encode(['status' => 'success', 'summary' => $summary], JSON_UNESCAPED_UNICODE);
    exit;
}

// 7. Topbar'dan Hızlı Dönem Değiştirme
if ($action === 'topbar-donem-degistir') {
    $encId = $_POST['id'] ?? '';
    $rawId = (int) Security::decrypt($encId);
    if ($rawId <= 0) {
        $rawId = (int) ($_POST['raw_id'] ?? 0);
    }

    $res = $SozlesmeDonem->setActive($rawId, (int)$firma_id, $userId);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}


/**
 * İş türü ücret geçmişini günceller.
 */
function upsertIsTuruUcretGecmisi(PDO $db, int $firmaId, int $isTuruId, float $ucret, float $aracliUcret, string $baslangicTarihi, float $okumaUcret = 0): void
{
    $baslangicDate = date('Y-m-d', strtotime($baslangicTarihi));
    $oncekiGun = date('Y-m-d', strtotime($baslangicDate . ' -1 day'));

    // Aynı başlangıç tarihli kayıt varsa güncelle
    $sameStart = $db->prepare("\n        SELECT id\n        FROM is_turu_ucret_gecmisi\n        WHERE firma_id = ? AND is_turu_id = ? AND gecerlilik_baslangic = ? AND silinme_tarihi IS NULL\n        ORDER BY id DESC\n        LIMIT 1\n    ");
    $sameStart->execute([$firmaId, $isTuruId, $baslangicDate]);
    $sameStartId = intval($sameStart->fetchColumn() ?: 0);

    if ($sameStartId > 0) {
        $db->prepare("\n            UPDATE is_turu_ucret_gecmisi\n            SET ucret = ?, aracli_ucret = ?, okuma_ucret = ?, guncelleme_tarihi = NOW()\n            WHERE id = ?\n        ")->execute([$ucret, $aracliUcret, $okumaUcret, $sameStartId]);
        return;
    }

    // Başlangıçtan önce başlayan açık kaydın bitişini bir gün önceye çek
    $db->prepare("\n        UPDATE is_turu_ucret_gecmisi\n        SET gecerlilik_bitis = ?, guncelleme_tarihi = NOW()\n        WHERE firma_id = ?\n        AND is_turu_id = ?\n        AND silinme_tarihi IS NULL\n        AND gecerlilik_baslangic < ?\n        AND (gecerlilik_bitis IS NULL OR gecerlilik_bitis >= ?)\n    ")->execute([$oncekiGun, $firmaId, $isTuruId, $baslangicDate, $baslangicDate]);

    $db->prepare("\n        INSERT INTO is_turu_ucret_gecmisi\n        (firma_id, is_turu_id, ucret, aracli_ucret, okuma_ucret, gecerlilik_baslangic, gecerlilik_bitis, olusturma_tarihi)\n        VALUES (?, ?, ?, ?, ?, ?, NULL, NOW())\n    ")->execute([$firmaId, $isTuruId, $ucret, $aracliUcret, $okumaUcret, $baslangicDate]);
}

/**
 * İş türünün bugüne denk gelen aktif ücretini tanimlamalar tablosuna yazar.
 */
function syncIsTuruCurrentUcret(PDO $db, int $firmaId, int $isTuruId): void
{
    $today = date('Y-m-d');
    $stmt = $db->prepare("\n        SELECT ucret, aracli_ucret\n        FROM is_turu_ucret_gecmisi\n        WHERE firma_id = ? AND is_turu_id = ? AND silinme_tarihi IS NULL\n          AND gecerlilik_baslangic <= ?\n          AND (gecerlilik_bitis IS NULL OR gecerlilik_bitis >= ?)\n        ORDER BY gecerlilik_baslangic DESC, id DESC\n        LIMIT 1\n    ");
    $stmt->execute([$firmaId, $isTuruId, $today, $today]);
    $active = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$active) {
        return;
    }

    $db->prepare("\n        UPDATE tanimlamalar\n        SET is_turu_ucret = ?, aracli_personel_is_turu_ucret = ?\n        WHERE id = ? AND firma_id = ? AND grup = 'is_turu' AND silinme_tarihi IS NULL\n    ")->execute([
        floatval($active['ucret'] ?? 0),
        floatval($active['aracli_ucret'] ?? 0),
        $isTuruId,
        $firmaId
    ]);
}


//Gelir gider türü kaydet
if (isset($_POST["action"]) && $_POST["action"] == "gelir-gider-turu-kaydet") {
    $id = Security::decrypt($_POST["tur_id"]);
    $son_kayit = null;
    try {

        $data = [
            "id" => $id,
            "type" => $_POST["type"],
            "tur_adi" => $_POST["gelir_gider_turu"],
            "aciklama" => $_POST["aciklama"],
        ];
        //yeni kayıt olduğu zaman kayıt yapanı al
        if ($id == 0) {
            $data["kayit_yapan"] = $_SESSION["id"];
        }

        $lastInsertId = $Tanimlamalar->saveWithAttr($data) ?? $_POST["tur_id"];
        $status = "success";
        $message = "İşlem başarılı bir şekilde gerçekleştirildi.";

        //tabloya eklemek için eklenen veya güncellen kaydı getir
        $son_kayit = $Tanimlamalar->getTableRow(Security::decrypt($lastInsertId));

    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }
    $res = [
        "status" => $status,
        "message" => $message,
        "son_kayit" => $son_kayit
    ];

    echo json_encode($res);
}

// Ekip Kodu Kaydet
if (isset($_POST["action"]) && $_POST["action"] == "ekip-kodu-kaydet") {
    $id = Security::decrypt($_POST["ekip_id"]);
    $tur_adi = $_POST["ekip_kodu"];
    $ekip_bolge = $_POST["ekip_bolge"] ?? '';
    $son_kayit = null;
    $plainId = 0;


    /**Ekip kodu tanımlıysa kayıt yapma */
    $isExistingTur = $Tanimlamalar->getEkipKoduVarmi($tur_adi, $id);
    if ($isExistingTur) {
        $status = "error";
        $message = "Bu ekip kodu zaten tanımlı. Başka bir kod giriniz!";
        echo json_encode(["status" => $status, "message" => $message]);
        exit;
    }

    /**Bölge kuralı validasyonu */
    if (!empty($ekip_bolge)) {
        $kurallarJson = $Settings->getSettings('ekip_kodu_bolge_kurallari') ?? '{}';
        $bolgeKurallari = json_decode($kurallarJson, true) ?: [];

        if (isset($bolgeKurallari[$ekip_bolge])) {
            // Ekip kodundan sayıyı çıkar (örn: "ER-SAN ELEKTRİK EKİP-10" -> 10)
            if (preg_match('/(\d+)$/', $tur_adi, $matches)) {
                $ekipNo = intval($matches[1]);
                $kural = $bolgeKurallari[$ekip_bolge];

                if ($ekipNo < $kural['min'] || $ekipNo > $kural['max']) {
                    $status = "error";
                    $message = "{$ekip_bolge} bölgesi için ekip numarası {$kural['min']} ile {$kural['max']} arasında olmalıdır. Girilen: {$ekipNo}";
                    echo json_encode(["status" => $status, "message" => $message]);
                    exit;
                }
            } else {
                $status = "error";
                $message = "Ekip kodunun sonunda bir sayı bulunmalıdır (örn: ER-SAN ELEKTRİK EKİP-10)";
                echo json_encode(["status" => $status, "message" => $message]);
                exit;
            }
        }
    }





    try {
        $data = [
            "id" => $id,
            "firma_id" => $firma_id,
            "type" => 0, // Ekip kodu için type 0
            "grup" => "ekip_kodu",
            "ekip_bolge" => $_POST["ekip_bolge"],
            "tur_adi" => $_POST["ekip_kodu"],
            "birden_fazla_personel_kullanabilir" => isset($_POST["birden_fazla_personel_kullanabilir"]) ? 1 : 0,
            "aciklama" => $_POST["aciklama"],
        ];

        if ($id == 0) {
            $data["kayit_yapan"] = $_SESSION["id"] ?? 0;
            $plainId = $Tanimlamalar->saveWithAttr($data);
        } else {
            $Tanimlamalar->saveWithAttr($data);
            $plainId = $id;
        }

        $status = "success";
        $message = "İşlem başarılı bir şekilde gerçekleştirildi.";



    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }
    $res = [
        "status" => $status,
        "message" => $message,
        "son_kayit" => $son_kayit,
        "id" => $plainId,
        "is_update" => ($id != 0)
    ];

    echo json_encode($res);
}

// Ekip Kodu Getir
if (isset($_POST["action"]) && $_POST["action"] == "ekip-kodu-getir") {
    $id = Security::decrypt($_POST["id"]);
    try {
        $data = $Tanimlamalar->find($id);
        // Map tur_adi to ekip_kodu for frontend compatibility
        $data->ekip_kodu = $data->tur_adi;
        $data->encrypted_id = $_POST["id"];
        $status = "success";
    } catch (PDOException $ex) {
        $status = "error";
        $data = null;
    }
    echo json_encode(["status" => $status, "data" => $data]);
}

// Ekip Kodu Geçmişini Getir
if (isset($_POST["action"]) && $_POST["action"] == "ekip-kodu-gecmis-getir") {
    $id = Security::decrypt($_POST["id"]);
    try {
        $data = $Tanimlamalar->getEkipGecmisi($id);
        $status = "success";
    } catch (PDOException $ex) {
        $status = "error";
        $data = [];
    }
    echo json_encode(["status" => $status, "data" => $data]);
}

// Ekip Kodu Sil
if (isset($_POST["action"]) && $_POST["action"] == "ekip-kodu-sil") {
    $id = Security::decrypt($_POST["id"]);
    try {

        /**Eğer yapilan_isler veya endeks_okuma veya personel tablosundan bu ekip id kullanılıyorsa silmeye izin verme */

        /** Önce peronel tablosunu kontrol et */
        $ekipKoduKullaniliyormu = $Tanimlamalar->ekipKoduKullaniliyormu($id);
        if ($ekipKoduKullaniliyormu) {
            $status = "error";
            $message = "Bu ekip kodu kullanılıyor. Silinemez.";
            echo json_encode(["status" => $status, "message" => $message]);
            exit;
        }


        $Tanimlamalar->softDelete($id);
        $status = "success";
        $message = "Kayıt silindi.";
    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }
    echo json_encode(["status" => $status, "message" => $message, "deleted_id" => $id]);
}

// İş Türü Kaydet
if (isset($_POST["action"]) && $_POST["action"] == "is-turu-kaydet") {
    $id = Security::decrypt($_POST["is_turu_id"]);
    $son_kayit = null;
    $plainId = 0;
    try {
        $yeniUcret = floatval(Helper::formattedMoneyToNumber($_POST["is_turu_ucret"] ?? "0"));
        $yeniAracliUcret = floatval(Helper::formattedMoneyToNumber($_POST["aracli_personel_is_turu_ucret"] ?? "0"));
        $yeniOkumaUcret = floatval(Helper::formattedMoneyToNumber($_POST["okuma_is_turu_ucret"] ?? "0"));

        $data = [
            "id" => $id,
            "firma_id" => $firma_id,
            "type" => 0, // İş türü için type 0
            "grup" => "is_turu",
            "is_turu_ucret" => $yeniUcret,
            "aracli_personel_is_turu_ucret" => $yeniAracliUcret,
            "okuma_is_turu_ucret" => $yeniOkumaUcret,
            "is_emri_sonucu" => $_POST["is_emri_sonucu"] ?? "",
            "tur_adi" => $_POST["is_turu"] ?? "",
            "rapor_sekmesi" => $_POST["rapor_sekmesi"] ?? "",
            "sonuc_tipi" => in_array($_POST["sonuc_tipi"] ?? '', ['olumlu', 'olumsuz']) ? $_POST["sonuc_tipi"] : 'olumlu',
            "aparat_islemi" => in_array($_POST["aparat_islemi"] ?? '', ['kesme', 'acma', 'hurda'], true) ? $_POST["aparat_islemi"] : '',
            "aparat_hurda" => ($_POST["aparat_islemi"] ?? '') === 'hurda' ? 1 : 0,
            "aciklama" => $_POST["aciklama"] ?? "",
        ];

        $eskiKayit = $id > 0 ? $Tanimlamalar->find($id) : null;

        if ($id == 0) {
            $data["kayit_yapan"] = $_SESSION["id"] ?? 0;
            $plainId = intval(Security::decrypt($Tanimlamalar->saveWithAttr($data)));
        } else {
            $Tanimlamalar->saveWithAttr($data);
            $plainId = $id;
        }

        $ucretBaslangic = $_POST["ucret_gecerlilik_baslangic"] ?? date('Y-m-d');

        // Yeni kayıtta her zaman ücret geçmişine açılış kaydı oluştur.
        // Güncellemede ise ücret değişmişse yeni dönem kaydı aç.
        $ucretDegisti = true;
        if ($eskiKayit) {
            $eskiUcret = floatval(Helper::formattedMoneyToNumber($eskiKayit->is_turu_ucret ?? 0));
            $eskiAracli = floatval(Helper::formattedMoneyToNumber($eskiKayit->aracli_personel_is_turu_ucret ?? 0));
            $eskiOkuma = floatval(Helper::formattedMoneyToNumber($eskiKayit->okuma_is_turu_ucret ?? 0));
            $ucretDegisti = (abs($eskiUcret - $yeniUcret) > 0.0001)
                || (abs($eskiAracli - $yeniAracliUcret) > 0.0001)
                || (abs($eskiOkuma - $yeniOkumaUcret) > 0.0001);
        }

        if ($plainId > 0 && ($id == 0 || $ucretDegisti)) {
            upsertIsTuruUcretGecmisi(
                $Tanimlamalar->getDb(),
                intval($firma_id),
                intval($plainId),
                $yeniUcret,
                $yeniAracliUcret,
                $ucretBaslangic,
                $yeniOkumaUcret
            );
        }

        $status = "success";
        $message = "İşlem başarılı bir şekilde gerçekleştirildi.";



    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }
    $res = [
        "status" => $status,
        "message" => $message,
        "son_kayit" => $son_kayit,
        "id" => $plainId,
        "is_update" => ($id != 0)
    ];

    echo json_encode($res);
}

// İş Türü Getir
if (isset($_POST["action"]) && $_POST["action"] == "is-turu-getir") {
    $id = Security::decrypt($_POST["id"]);
    try {
        $data = $Tanimlamalar->find($id);
        // Map tur_adi to is_turu for frontend compatibility
        $data->is_turu = $data->tur_adi;
        $data->sonuc_tipi = $data->sonuc_tipi ?? 'olumlu';
        $data->encrypted_id = $_POST["id"];
        $status = "success";
    } catch (PDOException $ex) {
        $status = "error";
        $data = null;
    }
    echo json_encode(["status" => $status, "data" => $data]);
}

// İş Türü Ücret Geçmişini Getir
if (isset($_POST["action"]) && $_POST["action"] == "is-turu-ucret-gecmisi-getir") {
    Gate::can('is_turu_ucret_tanimla');

    $isTuruId = Security::decrypt($_POST["id"] ?? 0);
    try {
        $db = $Tanimlamalar->getDb();
        $stmt = $db->prepare("\n            SELECT id, ucret, aracli_ucret, gecerlilik_baslangic, gecerlilik_bitis\n            FROM is_turu_ucret_gecmisi\n            WHERE firma_id = ? AND is_turu_id = ? AND silinme_tarihi IS NULL\n            ORDER BY gecerlilik_baslangic DESC, id DESC\n        ");
        $stmt->execute([intval($firma_id), intval($isTuruId)]);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];

        foreach ($rows as $row) {
            $row->encrypted_id = Security::encrypt($row->id);
        }

        echo json_encode(["status" => "success", "data" => $rows]);
    } catch (PDOException $ex) {
        echo json_encode(["status" => "error", "message" => $ex->getMessage(), "data" => []]);
    }
    exit;
}

// İş Türü Ücret Geçmişi Kaydet
if (isset($_POST["action"]) && $_POST["action"] == "is-turu-ucret-gecmisi-kaydet") {
    Gate::can('is_turu_ucret_tanimla');

    $isTuruId = Security::decrypt($_POST["is_turu_id"] ?? 0);
    $gecmisEncId = $_POST["gecmis_id"] ?? '0';
    $gecmisId = ($gecmisEncId === '0' || $gecmisEncId === 0) ? 0 : intval(Security::decrypt($gecmisEncId));

    $ucret = floatval(Helper::formattedMoneyToNumber($_POST["ucret"] ?? "0"));
    $aracliUcret = floatval(Helper::formattedMoneyToNumber($_POST["aracli_ucret"] ?? "0"));

    $normalizeDate = static function ($value) {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return '';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return $raw;
        }

        if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $raw)) {
            $parts = explode('.', $raw);
            return $parts[2] . '-' . $parts[1] . '-' . $parts[0];
        }

        $ts = strtotime($raw);
        if ($ts === false) {
            return '';
        }

        return date('Y-m-d', $ts);
    };

    $baslangic = $normalizeDate($_POST["gecerlilik_baslangic"] ?? '');
    $bitisInput = trim($_POST["gecerlilik_bitis"] ?? '');
    $bitis = $bitisInput !== '' ? $normalizeDate($bitisInput) : null;

    if (intval($isTuruId) <= 0 || $baslangic === '') {
        echo json_encode(["status" => "error", "message" => "Geçerli iş türü ve başlangıç tarihi zorunludur."]);
        exit;
    }

    if ($bitis !== null && $bitis < $baslangic) {
        echo json_encode(["status" => "error", "message" => "Bitiş tarihi, başlangıç tarihinden küçük olamaz."]);
        exit;
    }

    try {
        $db = $Tanimlamalar->getDb();

        $isTuruKontrol = $db->prepare("\n            SELECT id FROM tanimlamalar\n            WHERE id = ? AND firma_id = ? AND grup = 'is_turu' AND silinme_tarihi IS NULL\n            LIMIT 1\n        ");
        $isTuruKontrol->execute([intval($isTuruId), intval($firma_id)]);
        if (!$isTuruKontrol->fetchColumn()) {
            echo json_encode(["status" => "error", "message" => "İş türü bulunamadı."]);
            exit;
        }

        $newEndForOverlap = $bitis ?? '9999-12-31';
        $overlap = $db->prepare("\n            SELECT id\n            FROM is_turu_ucret_gecmisi\n            WHERE firma_id = ?\n              AND is_turu_id = ?\n              AND silinme_tarihi IS NULL\n              AND id <> ?\n              AND gecerlilik_baslangic <= ?\n              AND COALESCE(gecerlilik_bitis, '9999-12-31') >= ?\n            LIMIT 1\n        ");
        $overlap->execute([intval($firma_id), intval($isTuruId), intval($gecmisId), $newEndForOverlap, $baslangic]);

        if ($overlap->fetchColumn()) {
            echo json_encode(["status" => "error", "message" => "Bu tarih aralığı mevcut bir ücret dönemi ile çakışıyor."]);
            exit;
        }

        if (intval($gecmisId) > 0) {
            $stmt = $db->prepare("\n                UPDATE is_turu_ucret_gecmisi\n                SET ucret = ?, aracli_ucret = ?, gecerlilik_baslangic = ?, gecerlilik_bitis = ?, guncelleme_tarihi = NOW()\n                WHERE id = ? AND firma_id = ? AND is_turu_id = ? AND silinme_tarihi IS NULL\n            ");
            $stmt->execute([$ucret, $aracliUcret, $baslangic, $bitis, intval($gecmisId), intval($firma_id), intval($isTuruId)]);
        } else {
            $stmt = $db->prepare("\n                INSERT INTO is_turu_ucret_gecmisi\n                (firma_id, is_turu_id, ucret, aracli_ucret, gecerlilik_baslangic, gecerlilik_bitis, olusturma_tarihi)\n                VALUES (?, ?, ?, ?, ?, ?, NOW())\n            ");
            $stmt->execute([intval($firma_id), intval($isTuruId), $ucret, $aracliUcret, $baslangic, $bitis]);
        }

        syncIsTuruCurrentUcret($db, intval($firma_id), intval($isTuruId));

        echo json_encode(["status" => "success", "message" => "Ücret geçmişi kaydedildi."]);
    } catch (PDOException $ex) {
        echo json_encode(["status" => "error", "message" => $ex->getMessage()]);
    }
    exit;
}

// İş Türü Sil
if (isset($_POST["action"]) && $_POST["action"] == "is-turu-sil") {
    $id = Security::decrypt($_POST["id"]);
    try {

        /** Önce yapilan_isler tablosundan bu is turu kullanılıyormu kontrol et */
        $isTuruKullaniliyor = $Tanimlamalar->isTuruKullaniliyor($id);
        if ($isTuruKullaniliyor) {
            $status = "error";
            $message = "Bu is turu kullanılıyor. Silinemez.";
            echo json_encode(["status" => $status, "message" => $message]);
            exit;
        }



        $Tanimlamalar->softDelete($id);
        $status = "success";
        $message = "Kayıt silindi." . $id;
    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }
    echo json_encode(["status" => $status, "message" => $message, "deleted_id" => $id]);
}

// İş Türü Excel Yükle
if (isset($_POST["action"]) && $_POST["action"] == "is-turu-excel-yukle") {
    try {
        // Dosya kontrolü
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            throw new \Exception("Dosya yüklenirken bir hata oluştu.");
        }

        $file = $_FILES['excel_file'];
        $allowedExtensions = ['xlsx', 'xls'];
        $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($fileExtension, $allowedExtensions)) {
            throw new \Exception("Sadece Excel dosyaları (.xlsx, .xls) yüklenebilir.");
        }

        // PhpSpreadsheet ile dosyayı oku
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name']);
        $worksheet = $spreadsheet->getActiveSheet();
        $highestRow = $worksheet->getHighestRow();

        // Başlık satırını kontrol et
        $headers = [];
        foreach ($worksheet->getRowIterator(1, 1) as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $headers[] = trim($cell->getValue() ?? '');
            }
        }

        // Beklenen başlıklar
        $expectedHeaders = [
            'ID',
            'İş Türü',
            'İş Emri Sonucu',
            'İş Türü Ücreti',
            'Araçlı Personel İş Türü Ücreti',
            'Okuma Personeli İş Türü Ücreti',
            'Rapor Sekmesi',
            'Açıklama'
        ];
        $headerMap = [];

        foreach ($expectedHeaders as $expected) {
            $found = false;
            foreach ($headers as $index => $header) {
                if (mb_strtolower($header) === mb_strtolower($expected)) {
                    $headerMap[$expected] = $index;
                    $found = true;
                    break;
                }
            }
            if (!$found && $expected === 'İş Türü') {
                throw new \Exception("Excel dosyasında 'İş Türü' sütunu bulunamadı.");
            }
        }

        $updateCount = 0;
        $insertCount = 0;
        $errorRows = [];

        // Verileri işle (2. satırdan başla - 1. satır başlık)
        for ($rowIndex = 2; $rowIndex <= $highestRow; $rowIndex++) {
            $getCellValue = static function (string $header, $default = '') use ($worksheet, $headerMap, $rowIndex) {
                if (!array_key_exists($header, $headerMap)) {
                    return $default;
                }
                $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($headerMap[$header] + 1);
                return $worksheet->getCell($column . $rowIndex)->getCalculatedValue() ?? $default;
            };

            $excelId = intval($getCellValue('ID', 0));
            $turAdi = trim((string) $getCellValue('İş Türü'));
            $isEmriSonucu = trim((string) $getCellValue('İş Emri Sonucu'));
            $isTuruUcret = floatval(Helper::formattedMoneyToNumber($getCellValue('İş Türü Ücreti', 0)));
            $aracliUcret = floatval(Helper::formattedMoneyToNumber($getCellValue('Araçlı Personel İş Türü Ücreti', 0)));
            $okumaUcret = floatval(Helper::formattedMoneyToNumber($getCellValue('Okuma Personeli İş Türü Ücreti', 0)));
            $raporSekmesi = trim((string) $getCellValue('Rapor Sekmesi'));
            $sonucTipiVal = mb_strtolower(trim((string) $getCellValue('Sonuç Tipi', '')));
            $sonucTipi = in_array($sonucTipiVal, ['olumsuz', 'olumsuzluk', 'negative']) ? 'olumsuz' : ($sonucTipiVal === 'olumlu' ? 'olumlu' : '');
            $aciklama = trim((string) $getCellValue('Açıklama'));

            // Boş satırları atla
            if (empty($turAdi)) {
                continue;
            }

            try {
                // Öncelikle Excel'deki ID ile, eski şablonlarda ise ad/sonuç ile kaydı bul.
                $existingRecord = null;
                if ($excelId > 0) {
                    $existingRecord = $Tanimlamalar->findByColumns([
                        'id' => $excelId,
                        'firma_id' => $firma_id,
                        'grup' => 'is_turu'
                    ], 'silinme_tarihi IS NULL');

                    if (!$existingRecord) {
                        throw new \Exception("ID $excelId bu firmaya ait aktif bir iş türü değil.");
                    }
                } else {
                    $existingRecord = $Tanimlamalar->findByColumns([
                        'tur_adi' => $turAdi,
                        'is_emri_sonucu' => $isEmriSonucu,
                        'firma_id' => $firma_id
                    ], 'grup = "is_turu" AND silinme_tarihi IS NULL');
                }

                if ($existingRecord) {
                    // Eski dört kolonlu şablonlar geri yüklenirse dosyada olmayan alanları koru.
                    if (!array_key_exists('Araçlı Personel İş Türü Ücreti', $headerMap)) {
                        $aracliUcret = floatval($existingRecord->aracli_personel_is_turu_ucret ?? 0);
                    }
                    if (!array_key_exists('Okuma Personeli İş Türü Ücreti', $headerMap)) {
                        $okumaUcret = floatval($existingRecord->okuma_is_turu_ucret ?? 0);
                    }
                    if (!array_key_exists('Rapor Sekmesi', $headerMap)) {
                        $raporSekmesi = (string) ($existingRecord->rapor_sekmesi ?? '');
                    }

                    if (!array_key_exists('Sonuç Tipi', $headerMap) || empty($sonucTipi)) {
                        $sonucTipi = (string) ($existingRecord->sonuc_tipi ?? 'olumlu');
                    }

                    $data = [
                        "id" => $existingRecord->id,
                        "firma_id" => $firma_id,
                        "type" => 0,
                        "grup" => "is_turu",
                        "tur_adi" => $turAdi,
                        "is_emri_sonucu" => $isEmriSonucu,
                        "is_turu_ucret" => $isTuruUcret,
                        "aracli_personel_is_turu_ucret" => $aracliUcret,
                        "okuma_is_turu_ucret" => $okumaUcret,
                        "rapor_sekmesi" => $raporSekmesi,
                        "sonuc_tipi" => $sonucTipi ?: 'olumlu',
                        "aciklama" => $aciklama,
                    ];
                    $Tanimlamalar->saveWithAttr($data);

                    $ucretDegisti = abs(floatval($existingRecord->is_turu_ucret ?? 0) - $isTuruUcret) > 0.0001
                        || abs(floatval($existingRecord->aracli_personel_is_turu_ucret ?? 0) - $aracliUcret) > 0.0001
                        || abs(floatval($existingRecord->okuma_is_turu_ucret ?? 0) - $okumaUcret) > 0.0001;
                    if ($ucretDegisti) {
                        upsertIsTuruUcretGecmisi(
                            $Tanimlamalar->getDb(),
                            intval($firma_id),
                            intval($existingRecord->id),
                            $isTuruUcret,
                            $aracliUcret,
                            date('Y-m-d'),
                            $okumaUcret
                        );
                    }
                    $updateCount++;
                } else {
                    $data = [
                        "id" => 0,
                        "firma_id" => $firma_id,
                        "type" => 0,
                        "grup" => "is_turu",
                        "tur_adi" => $turAdi,
                        "is_emri_sonucu" => $isEmriSonucu,
                        "is_turu_ucret" => $isTuruUcret,
                        "aracli_personel_is_turu_ucret" => $aracliUcret,
                        "okuma_is_turu_ucret" => $okumaUcret,
                        "rapor_sekmesi" => $raporSekmesi,
                        "sonuc_tipi" => $sonucTipi ?: 'olumlu',
                        "aciklama" => $aciklama,
                        "kayit_yapan" => $_SESSION["id"] ?? 0,
                    ];
                    $newId = intval(Security::decrypt($Tanimlamalar->saveWithAttr($data)));
                    if ($newId > 0) {
                        upsertIsTuruUcretGecmisi(
                            $Tanimlamalar->getDb(),
                            intval($firma_id),
                            $newId,
                            $isTuruUcret,
                            $aracliUcret,
                            date('Y-m-d'),
                            $okumaUcret
                        );
                    }
                    $insertCount++;
                }
            } catch (\Exception $e) {
                $errorRows[] = [
                    'row' => $rowIndex,
                    'tur_adi' => $turAdi,
                    'error' => $e->getMessage()
                ];
            }
        }

        $message = "";
        if ($insertCount > 0) {
            $message .= "$insertCount yeni kayıt eklendi. ";
        }
        if ($updateCount > 0) {
            $message .= "$updateCount kayıt güncellendi. ";
        }
        if (count($errorRows) > 0) {
            $message .= count($errorRows) . " satırda hata oluştu.";
        }
        if (empty($message)) {
            $message = "İşlenecek veri bulunamadı.";
        }

        $status = ($insertCount > 0 || $updateCount > 0) ? "success" : "warning";

        echo json_encode([
            "status" => $status,
            "message" => trim($message),
            "insertCount" => $insertCount,
            "updateCount" => $updateCount,
            "errorRows" => $errorRows
        ]);

    } catch (\Exception $ex) {
        echo json_encode([
            "status" => "error",
            "message" => $ex->getMessage()
        ]);
    }
    exit;
}

// İzin Türü Listesi (DataTables Ajax)
if ($action === "izin-turu-liste") {
    try {
        echo json_encode($Tanimlamalar->izinTuruAjaxList($_POST, (int) $firma_id), JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log("izin-turu-liste: " . $e->getMessage());
        echo json_encode([
            "draw" => (int) ($_POST["draw"] ?? 0),
            "recordsTotal" => 0,
            "recordsFiltered" => 0,
            "data" => [],
            "error" => "İzin türü listesi alınamadı."
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// İzin Türü Özet KPI
if ($action === "izin-turu-ozet") {
    try {
        echo json_encode(["status" => "success", "summary" => $Tanimlamalar->izinTuruSummary((int) $firma_id)], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log("izin-turu-ozet: " . $e->getMessage());
        echo json_encode(["status" => "error", "message" => "Özet alınamadı."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// İzin Türü Kaydet
if ($action === "izin-turu-kaydet") {
    $id = (int) Security::decrypt($_POST["izin_turu_id"] ?? "");
    $plainId = 0;
    try {
        $turAdi = trim((string) ($_POST["izin_turu"] ?? ""));
        $kisaKod = trim((string) ($_POST["kisa_kod"] ?? ""));
        if ($turAdi === "" || $kisaKod === "") {
            echo json_encode(["status" => "error", "message" => "İzin türü ve kısa kod boş bırakılamaz."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($id > 0 && !$Tanimlamalar->findIzinTuru($id, (int) $firma_id)) {
            echo json_encode(["status" => "error", "message" => "İzin türü kaydı bulunamadı."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $data = [
            "id" => $id,
            "type" => 0,
            "grup" => "izin_turu",
            "tur_adi" => $turAdi,
            "kisa_kod" => $kisaKod,
            "aciklama" => trim((string) ($_POST["aciklama"] ?? "")),
            "ucretli_mi" => (int) ($_POST["ucretli_mi"] ?? 0),
            "normal_mesai_sayilir" => (int) ($_POST["normal_mesai_sayilir"] ?? 0),
            "resmi_tatil_calismasi" => (int) ($_POST["resmi_tatil_calismasi"] ?? 0),
            "hafta_tatili_calismasi" => (int) ($_POST["hafta_tatili_calismasi"] ?? 0),
            "personel_gorebilir" => (int) ($_POST["personel_gorebilir"] ?? 0),
            "renk" => (string) ($_POST["renk"] ?? ""),
            "ikon" => (string) ($_POST["ikon"] ?? ""),
            "yetkili_onayina_tabi" => (int) ($_POST["yetkili_onayina_tabi"] ?? 0)
        ];

        if ($id === 0) {
            $data["kayit_yapan"] = $_SESSION["id"] ?? 0;
            $data["firma_id"] = $firma_id;
            $plainId = $Tanimlamalar->saveWithAttr($data);
        } else {
            $Tanimlamalar->saveWithAttr($data);
            $plainId = $id;
        }

        $res = ["status" => "success", "message" => "İşlem başarılı bir şekilde gerçekleştirildi.", "id" => $plainId, "is_update" => ($id !== 0)];
    } catch (\Throwable $ex) {
        error_log("izin-turu-kaydet: " . $ex->getMessage());
        $res = ["status" => "error", "message" => "Kayıt sırasında bir hata oluştu."];
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// İzin Türü Getir
if ($action === "izin-turu-getir") {
    $id = (int) Security::decrypt($_POST["id"] ?? "");
    try {
        $data = $id > 0 ? $Tanimlamalar->findIzinTuru($id, (int) $firma_id) : null;
        if (!$data) {
            echo json_encode(["status" => "error", "message" => "İzin türü kaydı bulunamadı."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $data->encrypted_id = $_POST["id"];
        echo json_encode(["status" => "success", "data" => $data], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $ex) {
        error_log("izin-turu-getir: " . $ex->getMessage());
        echo json_encode(["status" => "error", "message" => "Kayıt getirilemedi."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// İzin Türü Sil
if ($action === "izin-turu-sil") {
    $id = (int) Security::decrypt($_POST["id"] ?? "");
    try {
        if ($id <= 0 || !$Tanimlamalar->findIzinTuru($id, (int) $firma_id)) {
            echo json_encode(["status" => "error", "message" => "İzin türü kaydı bulunamadı."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $Tanimlamalar->softDelete($id);
        echo json_encode(["status" => "success", "message" => "Kayıt silindi.", "deleted_id" => $id], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $ex) {
        error_log("izin-turu-sil: " . $ex->getMessage());
        echo json_encode(["status" => "error", "message" => "Silme işlemi başarısız."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Bölge Kurallarını Getir
if (isset($_POST["action"]) && $_POST["action"] == "bolge-kurallari-getir") {
    try {
        $kurallarJson = $Settings->getSettings('ekip_kodu_bolge_kurallari') ?? '{}';
        $kurallar = json_decode($kurallarJson, true) ?: [];

        echo json_encode([
            "status" => "success",
            "kurallar" => $kurallar
        ]);
    } catch (PDOException $ex) {
        error_log('bolge-kurallari-getir: ' . $ex->getMessage());
        echo json_encode([
            "status" => "error",
            "message" => "Kurallar yüklenemedi.",
            "kurallar" => []
        ]);
    }
    exit;
}

// Bölge Kurallarını Kaydet
if (isset($_POST["action"]) && $_POST["action"] == "bolge-kurallari-kaydet") {
    // Yetki kontrolü
    Gate::can('ekip_kodu_kurallari');

    try {
        $kurallar = $_POST["kurallar"] ?? '{}';

        // JSON formatını doğrula
        $kurallarArray = json_decode($kurallar, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Geçersiz JSON formatı");
        }

        // Kuralları kaydet
        $Settings->upsertSetting('ekip_kodu_bolge_kurallari', $kurallar);

        echo json_encode([
            "status" => "success",
            "message" => "Bölge kuralları başarıyla kaydedildi."
        ]);
    } catch (PDOException $ex) {
        echo json_encode([
            "status" => "error",
            "message" => "Veritabanı hatası: " . $ex->getMessage()
        ]);
    } catch (Exception $ex) {
        echo json_encode([
            "status" => "error",
            "message" => $ex->getMessage()
        ]);
    }
    exit;
}

// Unvan Ücret Listesi (DataTables Ajax)
if ($action === "unvan-ucret-liste") {
    try {
        echo json_encode($Tanimlamalar->unvanUcretAjaxList($_POST, (int) $firma_id), JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log("unvan-ucret-liste: " . $e->getMessage());
        echo json_encode(["draw" => (int) ($_POST["draw"] ?? 0), "recordsTotal" => 0, "recordsFiltered" => 0, "data" => [], "error" => "Unvan ücret listesi alınamadı."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Unvan Ücret Özet KPI
if ($action === "unvan-ucret-ozet") {
    try {
        echo json_encode(["status" => "success", "summary" => $Tanimlamalar->unvanUcretSummary((int) $firma_id)], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log("unvan-ucret-ozet: " . $e->getMessage());
        echo json_encode(["status" => "error", "message" => "Özet alınamadı."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Unvan Ücret Kaydet
if (isset($_POST["action"]) && $_POST["action"] == "unvan-ucret-kaydet") {
    $id = Security::decrypt($_POST["unvan_ucret_id"]);
    $son_kayit = null;
    $plainId = 0;
    try {
        $data = [
            "id" => $id,
            "type" => 0,
            "firma_id" => $firma_id,
            "grup" => "unvan_ucret",
            "unvan_departman" => $_POST["unvan_departman"] ?? "",
            "tur_adi" => $_POST["unvan_adi"] ?? "",
            "unvan_ucret" => Helper::formattedMoneyToNumber($_POST["unvan_ucret"] ?? "0"),
            "aciklama" => $_POST["aciklama"] ?? "",
        ];

        if ($id == 0) {
            $data["kayit_yapan"] = $_SESSION["id"] ?? 0;
            $plainId = $Tanimlamalar->saveWithAttr($data);
        } else {
            $Tanimlamalar->saveWithAttr($data);
            $plainId = $id;
        }

        $status = "success";
        $message = "İşlem başarılı bir şekilde gerçekleştirildi.";

    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }
    $res = [
        "status" => $status,
        "message" => $message,
        "son_kayit" => $son_kayit,
        "id" => $plainId,
        "is_update" => ($id != 0)
    ];

    echo json_encode($res);
    exit;
}

// Unvan Ücret Getir (tek kayıt)
if (isset($_POST["action"]) && $_POST["action"] == "unvan-ucret-getir") {
    $id = Security::decrypt($_POST["id"]);
    try {
        $data = $Tanimlamalar->find($id);
        $data->encrypted_id = $_POST["id"];
        $status = "success";
    } catch (PDOException $ex) {
        $status = "error";
        $data = null;
    }
    echo json_encode(["status" => $status, "data" => $data]);
    exit;
}

// Unvan Ücret Sil
if (isset($_POST["action"]) && $_POST["action"] == "unvan-ucret-sil") {
    $id = Security::decrypt($_POST["id"]);
    try {
        $Tanimlamalar->softDelete($id);
        $status = "success";
        $message = "Kayıt silindi.";
    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }
    echo json_encode(["status" => $status, "message" => $message, "deleted_id" => $id]);
    exit;
}

// Departmana göre unvan/ücretleri getir (personel modülü için AJAX)
if (isset($_POST["action"]) && $_POST["action"] == "unvan-ucretleri-getir") {
    $departman = $_POST["departman"] ?? "";
    try {
        $data = $Tanimlamalar->getUnvanUcretlerByDepartman($departman);
        $status = "success";
    } catch (PDOException $ex) {
        $status = "error";
        $data = [];
    }
    echo json_encode(["status" => $status, "data" => $data]);
    exit;
}

// Demirbaş Kategorisi Listesi (DataTables Ajax)
if ($action === "demirbas-kategorisi-liste") {
    try {
        echo json_encode($Tanimlamalar->demirbasKategoriAjaxList($_POST, (int) $firma_id), JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log("demirbas-kategorisi-liste: " . $e->getMessage());
        echo json_encode([
            "draw" => (int) ($_POST["draw"] ?? 0),
            "recordsTotal" => 0,
            "recordsFiltered" => 0,
            "data" => [],
            "error" => "Kategori listesi alınamadı."
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Demirbaş Kategorisi Özet KPI
if ($action === "demirbas-kategorisi-ozet") {
    try {
        echo json_encode(["status" => "success", "summary" => $Tanimlamalar->demirbasKategoriSummary((int) $firma_id)], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log("demirbas-kategorisi-ozet: " . $e->getMessage());
        echo json_encode(["status" => "error", "message" => "Özet alınamadı."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Demirbaş Kategorisi Kaydet
if ($action === "demirbas-kategorisi-kaydet") {
    $id = (int) Security::decrypt($_POST["kategori_id"] ?? "");
    try {
        $ad = trim((string) ($_POST["kategori_adi"] ?? ""));
        if ($ad === "") {
            echo json_encode(["status" => "error", "message" => "Kategori adı boş bırakılamaz."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($id > 0 && !$Tanimlamalar->findDemirbasKategorisi($id, (int) $firma_id)) {
            echo json_encode(["status" => "error", "message" => "Kategori kaydı bulunamadı."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $data = [
            "id" => $id,
            "type" => 0,
            "grup" => "demirbas_kategorisi",
            "tur_adi" => $ad,
            "aciklama" => trim((string) ($_POST["aciklama"] ?? ""))
        ];

        if ($id === 0) {
            $data["kayit_yapan"] = $_SESSION["id"] ?? 0;
            $data["firma_id"] = $firma_id;
            $plainId = $Tanimlamalar->saveWithAttr($data);
        } else {
            $Tanimlamalar->saveWithAttr($data);
            $plainId = $id;
        }

        $res = ["status" => "success", "message" => "İşlem başarılı bir şekilde gerçekleştirildi.", "id" => $plainId, "is_update" => ($id !== 0)];
    } catch (\Throwable $ex) {
        error_log("demirbas-kategorisi-kaydet: " . $ex->getMessage());
        $res = ["status" => "error", "message" => "Kayıt sırasında bir hata oluştu."];
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// Demirbaş Kategorisi Getir
if ($action === "demirbas-kategorisi-getir") {
    $id = (int) Security::decrypt($_POST["id"] ?? "");
    try {
        $data = $id > 0 ? $Tanimlamalar->findDemirbasKategorisi($id, (int) $firma_id) : null;
        if (!$data) {
            echo json_encode(["status" => "error", "message" => "Kategori kaydı bulunamadı."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $data->encrypted_id = $_POST["id"];
        echo json_encode(["status" => "success", "data" => $data], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $ex) {
        error_log("demirbas-kategorisi-getir: " . $ex->getMessage());
        echo json_encode(["status" => "error", "message" => "Kayıt getirilemedi."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Demirbaş Kategorisi Sil
if ($action === "demirbas-kategorisi-sil") {
    $id = (int) Security::decrypt($_POST["id"] ?? "");
    try {
        if ($id <= 0 || !$Tanimlamalar->findDemirbasKategorisi($id, (int) $firma_id)) {
            echo json_encode(["status" => "error", "message" => "Kategori kaydı bulunamadı."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($Tanimlamalar->isDemirbasKategorisiKullaniliyor($id)) {
            echo json_encode(["status" => "error", "message" => "Bu kategori demirbaşlar tarafından kullanılıyor. Önce ilgili demirbaşların kategorisini değiştirin veya silin."], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $Tanimlamalar->softDelete($id);
        echo json_encode(["status" => "success", "message" => "Kayıt silindi.", "deleted_id" => $id], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $ex) {
        error_log("demirbas-kategorisi-sil: " . $ex->getMessage());
        echo json_encode(["status" => "error", "message" => "Silme işlemi başarısız."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Defter Kodu Kaydet
if (isset($_POST["action"]) && $_POST["action"] == "defter-kodu-kaydet") {
    $id = Security::decrypt($_POST["id"]);
    $plainId = 0;
    $son_kayit = null;
    try {
        $data = [
            "id" => $id,
            "type" => 1,
            "grup" => "defter_kodu",
            "tur_adi" => $_POST["tur_adi"],
            "defter_bolge" => $_POST["defter_bolge"],
            "defter_mahalle" => $_POST["defter_mahalle"] ?? "",
            "defter_abone_sayisi" => $_POST["defter_abone_sayisi"] ?? null,
            "defter_api_abone_sayisi" => isset($_POST["defter_api_abone_sayisi"]) && $_POST["defter_api_abone_sayisi"] !== "" ? intval($_POST["defter_api_abone_sayisi"]) : null,
            "baslangic_tarihi" => !empty($_POST["baslangic_tarihi"]) ? date("Y-m-d", strtotime($_POST["baslangic_tarihi"])) : null,
            "bitis_tarihi" => !empty($_POST["bitis_tarihi"]) ? date("Y-m-d", strtotime($_POST["bitis_tarihi"])) : null,
            "aciklama" => $_POST["aciklama"] ?? ""
        ];

        if ($id == 0) {
            $data["kayit_yapan"] = $_SESSION["id"] ?? 0;
            $data["firma_id"] = $_SESSION["firma_id"];
            $plainId = $Tanimlamalar->saveWithAttr($data);
        } else {
            $Tanimlamalar->saveWithAttr($data);
            $plainId = $id;
        }

        $status = "success";
        $message = "İşlem başarılı bir şekilde gerçekleştirildi.";

        // Return HTML structure for Datatable row replacement integration
        $son_kayit = $Tanimlamalar->getDefterKoduTableRow($plainId);

    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }

    echo json_encode([
        "status" => $status,
        "message" => $message,
        "id" => $plainId,
        "son_kayit" => $son_kayit,
        "is_update" => ($id != 0)
    ]);
    exit;
}

// Defter Kodu Getir
if (isset($_POST["action"]) && $_POST["action"] == "defter-kodu-getir") {
    $id = Security::decrypt($_POST["id"]);
    try {
        $data = $Tanimlamalar->find($id);
        if ($data) {
            $data->encrypted_id = $_POST["id"];
            // Formate dates for output
            if ($data->baslangic_tarihi) {
                $data->baslangic_tarihi = date("d.m.Y", strtotime($data->baslangic_tarihi));
            }
            if ($data->bitis_tarihi) {
                $data->bitis_tarihi = date("d.m.Y", strtotime($data->bitis_tarihi));
            }
        }
        $status = "success";
    } catch (PDOException $ex) {
        $status = "error";
        $data = null;
    }
    echo json_encode(["status" => $status, "data" => $data]);
    exit;
}

// Defter Kodu Sil
if (isset($_POST["action"]) && $_POST["action"] == "defter-kodu-sil") {
    $id = Security::decrypt($_POST["id"]);
    try {
        $Tanimlamalar->softDelete($id);
        $status = "success";
        $message = "Kayıt silindi.";
    } catch (PDOException $ex) {
        $status = "error";
        $message = $ex->getMessage();
    }
    echo json_encode(["status" => $status, "message" => $message, "deleted_id" => $id]);
    exit;
}

// Defter Kodu Excel Yükle
if (isset($_POST["action"]) && $_POST["action"] == "defter-kodu-excel-yukle") {
    try {
        // Dosya kontrolü
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            throw new \Exception("Dosya yüklenirken bir hata oluştu.");
        }

        $file = $_FILES['excel_file'];
        $allowedExtensions = ['xlsx', 'xls'];
        $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!in_array($fileExtension, $allowedExtensions)) {
            throw new \Exception("Sadece Excel dosyaları (.xlsx, .xls) yüklenebilir.");
        }

        // PhpSpreadsheet ile dosyayı oku
        $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name']);
        $worksheet = $spreadsheet->getActiveSheet();
        $highestRow = $worksheet->getHighestRow();

        // Başlık satırını kontrol et
        $headers = [];
        foreach ($worksheet->getRowIterator(1, 1) as $row) {
            foreach ($row->getCellIterator() as $cell) {
                $headers[] = trim($cell->getValue() ?? '');
            }
        }

        // Beklenen başlıklar
        $expectedHeaders = ['DEFTER', 'BÖLGESİ', 'DEFTER MAHALLE', 'ABONE SAYISI', 'Başlangıç Tarihi', 'Bitiş Tarihi', 'AÇIKLAMA'];
        $headerMap = [];

        foreach ($expectedHeaders as $expected) {
            foreach ($headers as $index => $header) {
                if (mb_strtolower($header) === mb_strtolower($expected)) {
                    $headerMap[$expected] = $index;
                    break;
                }
            }
            if (!isset($headerMap[$expected]) && $expected === 'DEFTER') {
                throw new \Exception("Excel dosyasında 'DEFTER' sütunu bulunamadı.");
            }
        }

        $updateCount = 0;
        $insertCount = 0;
        $errorRows = [];

        for ($rowIndex = 2; $rowIndex <= $highestRow; $rowIndex++) {
            $colDefter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(($headerMap['DEFTER'] ?? 0) + 1);
            $colBolge = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(($headerMap['BÖLGESİ'] ?? 1) + 1);
            $colMahalle = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(($headerMap['DEFTER MAHALLE'] ?? 2) + 1);
            $colAbone = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(($headerMap['ABONE SAYISI'] ?? 3) + 1);
            $colBaslangic = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(($headerMap['Başlangıç Tarihi'] ?? 4) + 1);
            $colBitis = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(($headerMap['Bitiş Tarihi'] ?? 5) + 1);
            $colAciklama = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(($headerMap['AÇIKLAMA'] ?? 6) + 1);

            $defterKodu = trim($worksheet->getCell($colDefter . $rowIndex)->getValue() ?? '');
            if (empty($defterKodu))
                continue;

            $bolgesi = trim($worksheet->getCell($colBolge . $rowIndex)->getValue() ?? '');
            $mahalle = trim($worksheet->getCell($colMahalle . $rowIndex)->getValue() ?? '');
            $aboneSayisi = trim($worksheet->getCell($colAbone . $rowIndex)->getValue() ?? '');

            // Tarih okuma
            $baslangicObj = $worksheet->getCell($colBaslangic . $rowIndex);
            $baslangicVal = $baslangicObj->getValue();
            if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($baslangicObj)) {
                $baslangicTarihi = date('Y-m-d', \PhpOffice\PhpSpreadsheet\Shared\Date::excelToTimestamp($baslangicVal));
            } else {
                $baslangicTarihi = !empty($baslangicVal) ? date('Y-m-d', strtotime(str_replace('.', '-', $baslangicVal))) : null;
            }

            $bitisObj = $worksheet->getCell($colBitis . $rowIndex);
            $bitisVal = $bitisObj->getValue();
            if (\PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($bitisObj)) {
                $bitisTarihi = date('Y-m-d', \PhpOffice\PhpSpreadsheet\Shared\Date::excelToTimestamp($bitisVal));
            } else {
                $bitisTarihi = !empty($bitisVal) ? date('Y-m-d', strtotime(str_replace('.', '-', $bitisVal))) : null;
            }

            $aciklama = trim($worksheet->getCell($colAciklama . $rowIndex)->getValue() ?? '');

            try {
                $existingRecord = $Tanimlamalar->findByColumns([
                    'tur_adi' => $defterKodu,
                    'defter_mahalle' => $mahalle
                ], 'grup = "defter_kodu" AND silinme_tarihi IS NULL');

                if ($existingRecord) {
                    $data = [
                        "id" => $existingRecord->id,
                        "type" => 1,
                        "grup" => "defter_kodu",
                        "tur_adi" => $defterKodu,
                        "defter_bolge" => $bolgesi,
                        "defter_mahalle" => $mahalle,
                        "defter_abone_sayisi" => $aboneSayisi,
                        "baslangic_tarihi" => $baslangicTarihi,
                        "bitis_tarihi" => $bitisTarihi,
                        "aciklama" => $aciklama,
                    ];
                    $Tanimlamalar->saveWithAttr($data);
                    $updateCount++;
                } else {
                    $data = [
                        "id" => 0,
                        "type" => 1,
                        "grup" => "defter_kodu",
                        "tur_adi" => $defterKodu,
                        "defter_bolge" => $bolgesi,
                        "defter_mahalle" => $mahalle,
                        "defter_abone_sayisi" => $aboneSayisi,
                        "baslangic_tarihi" => $baslangicTarihi,
                        "bitis_tarihi" => $bitisTarihi,
                        "aciklama" => $aciklama,
                        "kayit_yapan" => $_SESSION["id"] ?? 0,
                        "firma_id" => $_SESSION["firma_id"] ?? 1
                    ];
                    $Tanimlamalar->saveWithAttr($data);
                    $insertCount++;
                }
            } catch (\Exception $e) {
                $errorRows[] = [
                    'row' => $rowIndex,
                    'tur_adi' => $defterKodu,
                    'error' => $e->getMessage()
                ];
            }
        }

        $message = "";
        if ($insertCount > 0)
            $message .= "$insertCount yeni kayıt eklendi. ";
        if ($updateCount > 0)
            $message .= "$updateCount kayıt güncellendi. ";
        if (count($errorRows) > 0)
            $message .= count($errorRows) . " satırda hata oluştu.";
        if (empty($message))
            $message = "İşlenecek veri bulunamadı.";

        $status = ($insertCount > 0 || $updateCount > 0) ? "success" : "warning";

        echo json_encode([
            "status" => $status,
            "message" => trim($message),
            "insertCount" => $insertCount,
            "updateCount" => $updateCount,
            "errorRows" => $errorRows
        ]);

    } catch (\Exception $ex) {
        echo json_encode([
            "status" => "error",
            "message" => $ex->getMessage()
        ]);
    }
    exit;
}

// Defter Kodu Özet KPI
if (isset($_POST["action"]) && $_POST["action"] == "defter-kodu-ozet") {
    try {
        echo json_encode(["status" => "success", "summary" => $Tanimlamalar->defterKoduSummary((int) $firma_id)], JSON_UNESCAPED_UNICODE);
    } catch (\Throwable $e) {
        error_log("defter-kodu-ozet: " . $e->getMessage());
        echo json_encode(["status" => "error", "message" => "Özet alınamadı."], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Defter Kodu Listesi (Server-Side)
if (isset($_POST["action"]) && $_POST["action"] == "defter-kodu-liste") {
    $result = $Tanimlamalar->getServerSideData('defter_kodu', $_POST);

    $data = [];
    foreach ($result['data'] as $row) {
        $enc_id = Security::encrypt($row->id);
        $nestedData = [];
        $nestedData['id'] = $row->id;
        $nestedData['tur_adi'] = $row->tur_adi;
        $nestedData['defter_bolge'] = $row->defter_bolge;
        $nestedData['defter_mahalle'] = $row->defter_mahalle;
        $nestedData['defter_abone_sayisi'] = $row->defter_abone_sayisi;
        $nestedData['defter_api_abone_sayisi'] = $row->defter_api_abone_sayisi ?? '-';
        $nestedData['baslangic_tarihi'] = $row->baslangic_tarihi ? date('d.m.Y', strtotime($row->baslangic_tarihi)) : '';
        $nestedData['bitis_tarihi'] = $row->bitis_tarihi ? date('d.m.Y', strtotime($row->bitis_tarihi)) : '';
        $nestedData['aciklama'] = $row->aciklama;
        $nestedData['islem'] = '<div class="d-flex align-items-center justify-content-center gap-1 action-btn-group">'
            . '<button type="button" class="btn btn-sm btn-subtle-warning table-action-btn duzenle" data-id="' . $enc_id . '" title="Düzenle"><i class="bx bx-pencil"></i></button>'
            . '<button type="button" class="btn btn-sm btn-subtle-danger table-action-btn sil" data-id="' . $enc_id . '" data-name="' . htmlspecialchars((string) $row->tur_adi, ENT_QUOTES, 'UTF-8') . '" title="Sil"><i class="bx bx-trash"></i></button>'
            . '</div>';
        $data[] = $nestedData;
    }

    $result['data'] = $data;
    echo json_encode($result);
    exit;
}

// Defter Kodu API'den Sorgula ve Güncelle
if (isset($_POST["action"]) && $_POST["action"] == "defter-kodu-api-sorgula") {
    $Menu = new MenuModel();
    $userId = intval($_SESSION["id"] ?? 0);
    if ($userId <= 0 || !$Menu->userCanAccessMenuLink($userId, 'tanimlamalar/defter-kodu')) {
        echo json_encode(["status" => "error", "message" => "Bu işlemi gerçekleştirmek için yetkiniz yok."]);
        exit;
    }

    try {
        $apiKey = 'sk_live_DSOSTjHN195B4NUpEaB9NdYtW7xQ8EVjZD2p2ssW';
        $allSettings = $Settings->getAllSettingsAsKeyValue();
        $apiKey = $allSettings['api_sayac_degisim_sifre'] ?? $allSettings['api_endeks_sifre'] ?? $apiKey;

        // Son 3 dönemi tarayarak güncel abone sayılarını alalım
        $baslangic = date('Ym', strtotime('-2 months'));
        $bitis = date('Ym');

        $apiUrl = 'https://yonetim.maraskaski.gov.tr/api/api_donem_istatistik_secure.php?action=getDonemStats';
        $postData = [
            'baslangic_donem' => $baslangic,
            'bitis_donem' => $bitis
        ];

        $ch = curl_init($apiUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . trim($apiKey)
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        $response = curl_exec($ch);
        $curlError = curl_error($ch);
        curl_close($ch);

        if (($curlError || empty($response)) && function_exists('shell_exec')) {
            // Native PHP curl failed/timed out. Fallback to system curl via shell_exec
            $escapedApiKey = escapeshellarg(trim($apiKey));
            $escapedPostData = escapeshellarg(json_encode($postData));
            $escapedApiUrl = escapeshellarg($apiUrl);
            $cmd = "curl -s -X POST -H 'Content-Type: application/json' -H 'Authorization: Bearer {$escapedApiKey}' -d {$escapedPostData} {$escapedApiUrl}";
            $response = shell_exec($cmd);
        }

        $decodedResponse = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decodedResponse)) {
            throw new \Exception('API geçersiz yanıt döndürdü.');
        }

        $items = $decodedResponse['data']['data'] ?? $decodedResponse['data'] ?? $decodedResponse;
        if (!is_array($items)) {
            throw new \Exception('API yanıtından istatistik verileri alınamadı.');
        }

        // Döneme göre artan sırala. En yeni dönem en son işleneceği için onun toplam abonesi güncel kalır.
        usort($items, function($a, $b) {
            return strcmp($a['DONEM'] ?? '', $b['DONEM'] ?? '');
        });

        // Veritabanındaki aktif defter kodlarını çekelim
        $db = $Tanimlamalar->getDb();
        $defterKodlari = $db->query("SELECT id, tur_adi, defter_bolge, defter_mahalle FROM tanimlamalar WHERE grup = 'defter_kodu' AND silinme_tarihi IS NULL AND firma_id = " . intval($firma_id))->fetchAll(PDO::FETCH_ASSOC);

        // Mahalle adı normalizasyon closure'ı
        $normalizeMahalle = function(string $name) {
            $name = trim($name);
            $search = ['ı', 'i', 'ğ', 'ü', 'ş', 'ö', 'ç'];
            $replace = ['I', 'İ', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'];
            $name = str_replace($search, $replace, $name);
            $name = mb_strtoupper($name, 'UTF-8');
            
            // Parantez içindeki ifadeleri kaldır
            $name = preg_replace('/\s*\(.*?\)/u', '', $name);
            
            // Yaygın mahalle eklerini kaldır
            $name = preg_replace('/\s+(MAHALLESİ|MAHALLESI|MAHALLE|MAH\.|MAH|MH\.|MH)$/u', '', $name);
            
            // Alfanumerik olmayan tüm karakterleri kaldır
            $name = preg_replace('/[^A-ZÇĞİÖŞÜ0-9]/u', '', $name);
            
            // Karakter benzeşmesi için İngilizce harflere çevir
            $searchAcc = ['Ç', 'Ğ', 'İ', 'I', 'Ö', 'Ş', 'Ü'];
            $replaceAcc = ['C', 'G', 'I', 'I', 'O', 'S', 'U'];
            $name = str_replace($searchAcc, $replaceAcc, $name);
            
            // Yaygın yazım farklılıklarını düzelt
            $name = str_replace(
                ['MAGRA', 'CANBAZ', 'EFSESTURAN', 'BOZHOYUK', 'KARADUT', 'SOGULCAK'],
                ['MAGARA', 'CAMBAZ', 'EFSUSTURAN', 'BOZHUYUK', 'KARATUT', 'SOGUCAK'],
                $name
            );
            
            return $name;
        };

        // API verilerini Bölge + Defter No + Mahalle bazlı eşleştirelim
        $apiExact = [];
        $apiGroup = [];
        foreach ($items as $item) {
            $defNo = trim($item['DEFTER_NO'] ?? '');
            $bolge = trim($item['BOLGE_ADI'] ?? '');
            $mahalle = trim($item['MAHALLE_ADI'] ?? '');
            if ($defNo !== '' && $bolge !== '') {
                $normMahalle = $normalizeMahalle($mahalle);
                $apiExact["{$bolge}_{$defNo}_{$normMahalle}"] = intval($item['TOPLAM_ABONE'] ?? 0);
                $apiGroup["{$bolge}_{$defNo}"][] = [
                    'norm' => $normMahalle,
                    'abone' => intval($item['TOPLAM_ABONE'] ?? 0)
                ];
            }
        }

        $updateCount = 0;
        $stmtUpdate = $db->prepare("UPDATE tanimlamalar SET defter_api_abone_sayisi = ? WHERE id = ?");

        foreach ($defterKodlari as $defter) {
            $defterNo = trim($defter['tur_adi']);
            $bolge = trim($defter['defter_bolge']);
            $mahalle = trim($defter['defter_mahalle'] ?? '');
            
            $normMahalle = $normalizeMahalle($mahalle);
            $exactKey = "{$bolge}_{$defterNo}_{$normMahalle}";
            $groupKey = "{$bolge}_{$defterNo}";
            
            $aboneSayisi = null;
            if ($mahalle !== '' && isset($apiExact[$exactKey])) {
                $aboneSayisi = $apiExact[$exactKey];
            } else {
                // Fuzzy/Önek eşleştirmesi dene
                if ($mahalle !== '' && isset($apiGroup[$groupKey])) {
                    foreach ($apiGroup[$groupKey] as $apiAlt) {
                        $apiNorm = $apiAlt['norm'];
                        if (strlen($normMahalle) >= 5 && strlen($apiNorm) >= 5) {
                            if (strpos($normMahalle, $apiNorm) === 0 || strpos($apiNorm, $normMahalle) === 0) {
                                $aboneSayisi = $apiAlt['abone'];
                                break;
                            }
                        }
                    }
                }
            }
            
            if ($aboneSayisi !== null) {
                $stmtUpdate->execute([$aboneSayisi, $defter['id']]);
                $updateCount++;
            }
        }

        // Log kaydet
        $SystemLog = new SystemLogModel();
        $SystemLog->logAction($userId, 'Defter API Sorgulama', "API üzerinden sorgulama yapıldı. Toplam {$updateCount} defter kodu güncellendi.", SystemLogModel::LEVEL_IMPORTANT);

        echo json_encode([
            "status" => "success",
            "message" => "API sorgulaması tamamlandı. {$updateCount} adet defter kodunun abone sayısı güncellendi.",
            "updated_count" => $updateCount
        ]);

    } catch (\Throwable $ex) {
        echo json_encode([
            "status" => "error",
            "message" => "API hatası: " . $ex->getMessage()
        ]);
    }
    exit;
}

