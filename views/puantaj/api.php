<?php
session_start();
require_once dirname(__DIR__, 2) . '/Autoloader.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use App\Helper\Helper;
use App\Model\PuantajModel;
use App\Model\PersonelModel;
use App\Model\EndeksOkumaModel;
use App\Model\TanimlamalarModel;
use App\Model\SystemLogModel;
use App\Model\DemirbasZimmetModel; // Yeni eklendi
use App\Service\EndeskOkumaService;
use App\Service\KesmeAcmaService;
use App\Service\SayacDegisimService;
use App\Model\SayacDegisimModel;
use App\Model\PermissionPolicyModel;
use App\Service\Gate;

// Set header to JSON
// header('Content-Type: application/json');

$Puantaj = new PuantajModel();
$Tanimlamalar = new TanimlamalarModel();
$Zimmet = new DemirbasZimmetModel(); // Yeni eklendi

$requestedAction = trim((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
if ($requestedAction === '') {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Puantaj API aksiyonu belirtilmedi.']);
    exit;
}

if (!function_exists('invalidateDashboardOperationalStatsCache')) {
    function invalidateDashboardOperationalStatsCache(int $firmaId): void
    {
        if ($firmaId <= 0) return;

        $cachePath = dirname(__DIR__, 2) . '/cache/dashboard/data_' . $firmaId . '_operational_stats.json';
        if (is_file($cachePath) && !@unlink($cachePath)) {
            error_log('Dashboard operasyon cache dosyasi silinemedi: ' . $cachePath);
        }
    }
}

if (!function_exists('puantajTurkishUpper')) {
    function puantajTurkishUpper(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $value = str_replace(
            ['i', 'ı', 'ğ', 'ü', 'ş', 'ö', 'ç'],
            ['İ', 'I', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'],
            $value
        );

        return mb_strtoupper($value, 'UTF-8');
    }
}

if (!function_exists('puantajIsSameTurkishText')) {
    function puantajIsSameTurkishText(?string $left, ?string $right): bool
    {
        $normLeft = str_replace('İ', 'I', puantajTurkishUpper($left));
        $normRight = str_replace('İ', 'I', puantajTurkishUpper($right));

        return $normLeft === $normRight;
    }
}

$permissionPolicy = new PermissionPolicyModel();
if ($permissionPolicy->isReady()) {
    Gate::authorizeApiPolicy('puantaj/api', $requestedAction);
} elseif (!Gate::allowsAny([
    'puantaj/veri-yukleme', 'puantaj/raporlar', 'defter_bazli_rapor',
    'sorgulama', 'kacak_islemleri', 'is_takip_ayarlar',
])) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status' => 'error', 'message' => 'Bu puantaj veya iş takip işlemi için yetkiniz bulunmamaktadır.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'puantaj-excel-kaydet') {

    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];

    try {
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("Dosya yüklenemedi veya dosya seçilmedi.");
        }

        $uploadDateRaw = $_POST['upload_date'] ?? date('Y-m-d');
        $uploadDate = \App\Helper\Date::convertExcelDate($uploadDateRaw, 'Y-m-d') ?: date('Y-m-d');
        $fileTmpPath = $_FILES['excel_file']['tmp_name'];

        // Load Excel
        $spreadsheet = IOFactory::load($fileTmpPath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray();

        // Find header row index
        $headerRowIndex = null;
        $colMap = []; // Map header names to column indices (0-based)

        foreach ($rows as $index => $row) {
            // Check for key columns to identify header row
            // Header columns based on user image: "Firma", "İş Emri Tipi", "Ekip", "İş Emri Sonucu"
            $rowStr = implode(' ', array_map('strval', $row));

            if (stripos($rowStr, 'Firma') !== false && stripos($rowStr, 'İş Emri Tipi') !== false && stripos($rowStr, 'Ekip') !== false) {
                $headerRowIndex = $index;

                // Map columns
                foreach ($row as $colIndex => $cellValue) {
                    $cellValue = trim($cellValue);
                    if ($cellValue === 'Firma')
                        $colMap['firma'] = $colIndex;
                    elseif ($cellValue === 'İş Emri Tipi')
                        $colMap['is_emri_tipi'] = $colIndex;
                    elseif ($cellValue === 'Ekip')
                        $colMap['ekip'] = $colIndex;
                    elseif ($cellValue === 'İş Emri Sonucu')
                        $colMap['is_emri_sonucu'] = $colIndex;
                    elseif (stripos($cellValue, 'Sonuçlanmış') !== false)
                        $colMap['sonuclanmis'] = $colIndex;
                    elseif (stripos($cellValue, 'Açık Olanlar') !== false)
                        $colMap['acik_olanlar'] = $colIndex;
                }
                break;
            }
        }

        if ($headerRowIndex === null) {
            throw new Exception("Excel formatı geçersiz. Başlık satırı (Firma, İş Emri Tipi, Ekip...) bulunamadı.");
        }

        // Validate required columns
        $requiredCols = ['firma', 'is_emri_tipi', 'ekip', 'is_emri_sonucu', 'sonuclanmis', 'acik_olanlar'];
        foreach ($requiredCols as $req) {
            if (!isset($colMap[$req])) {
                // If specific columns are missing, we might want to be flexible or fail
                // For now, let's try to proceed if at least Firma, Ekip and stats are there? 
                // Let's be strict for now based on user requirement
                // throw new Exception("Gerekli sütun bulunamadı: " . $req);
            }
        }

        $insertedCount = 0;
        $updatedCount = 0;
        $skippedCount = 0;
        $skippedRows = []; // Atlanan satırların detayları
        $workTypeCache = []; // Aynı yükleme sırasında yeni eklenen türleri takip etmek için cache
        $pendingMovements = []; // Otomatik demirbaş işlemleri için kuyruk
        $eksikZimmetListesi = []; // Zimmet kaydı bulunamayan personeller için liste

        // Process rows

        for ($i = $headerRowIndex + 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            $excelRowNum = $i + 1; // Excel satır numarası (1-indexed)

            // Extract data using map
            $firma = isset($colMap['firma']) ? trim($row[$colMap['firma']]) : '';
            $isEmriTipi = isset($colMap['is_emri_tipi']) ? trim($row[$colMap['is_emri_tipi']]) : '';
            $ekip = isset($colMap['ekip']) ? trim($row[$colMap['ekip']]) : '';
            $isEmriSonucu = isset($colMap['is_emri_sonucu']) ? trim($row[$colMap['is_emri_sonucu']]) : '';
            $sonuclanmis = isset($colMap['sonuclanmis']) ? (int) trim($row[$colMap['sonuclanmis']]) : 0;
            $acikOlanlar = isset($colMap['acik_olanlar']) ? (int) trim($row[$colMap['acik_olanlar']]) : 0;

            // Skip empty rows or summary rows (often total rows have empty fields)
            // If ekip is empty, it's definitely not a data row we want to process or warn about
            if (empty($ekip)) {
                continue;
            }

            /** sonuclanmış iş 0 veya daha küçükse atla */
            if ($sonuclanmis <= 0) {
                $skippedCount++;
                $skippedRows[] = [
                    'satir' => $excelRowNum,
                    'ekip' => $ekip,
                    'neden' => 'Bu iş sonuclanmadığı için atlandı.'
                ];
                continue;
            }



            // Skip rows that look like totals (e.g. starts with 'Toplam' or Firma is empty)
            if (empty($firma) || stripos($firma, 'Toplam') !== false || stripos($ekip, 'Toplam') !== false) {
                continue;
            }

            // Generate Unique ID
            // API sorgulaması ile aynı formatta islem_id oluşturuyoruz
            // Format: tarih|ekipKodu|isEmriTipi|isEmriSonucu (firma dahil değil, sıralama API ile aynı)
            $rawString = $uploadDate . '|' . $ekip . '|' . $isEmriTipi . '|' . $isEmriSonucu;
            $islemId = md5($rawString);

            // UPSERT mantığı için mevcut kayıtları temizlemek yerine islem_id_pId formatını kullanacağız.
            // Ancak bu toplu Excel yükleme olduğu için, aynı gün/ekip/tip için mükerrer basılmaması lazım.
            // O yüzden döngü başında islemId kontrolü yapıyoruz.

            // Insert
            // Personel mapping logic
            $personelId = 0;
            if (!empty($ekip)) {
                // Normalize ekip name for matching (replace potential messy characters)
                $normalizedEkip = str_replace(['İ', 'I', 'Ş', 'Ğ', 'Ü', 'Ö', 'Ç'], ['%', '%', '%', '%', '%', '%', '%'], $ekip);

                // 1. Find team definition ID in tanimlamalar
                // We use a more flexible matching to handle both "EKİP-XX" and "ER-SAN ELEKTRİK EKİP-XX"
                // Also ensuring we only find teams for the current company
                $teamNo = 0;
                if (preg_match('/(?:EK[İI]P-?\s?)(\d+)/ui', $ekip, $m)) {
                    $teamNo = $m[1];
                }

                $stmtDef = $Puantaj->db->prepare("
                    SELECT id FROM tanimlamalar 
                    WHERE (tur_adi = ? OR tur_adi LIKE ? OR tur_adi LIKE ?) 
                    AND grup = 'ekip_kodu' 
                    AND firma_id = ? 
                    AND silinme_tarihi IS NULL 
                    LIMIT 1
                ");
                $stmtDef->execute([
                    $ekip,
                    $normalizedEkip,
                    $teamNo > 0 ? "%EK[İI]P-$teamNo" : "---NONE---",
                    $_SESSION['firma_id']
                ]);
                $defId = $stmtDef->fetchColumn();

                if ($defId) {
                    // 2. Find person assigned to this team ID who was ACTIVE on the upload date
                    // - ekip_no matches the definition ID
                    // - aktif_mi = 1 (active)
                    // - ise_giris_tarihi <= uploadDate (started before or on the date)
                    // - isten_cikis_tarihi IS NULL OR isten_cikis_tarihi >= uploadDate (hasn't left yet or left after the date)
                    // 2. Find ALL personnel assigned to this team ID who were ACTIVE on the upload date
                    $activePersonnel = $Personel->getActivePersonnelByTeamAndDate($defId, $uploadDate);
                    
                    $personelIds = [];
                    if (!empty($activePersonnel)) {
                        foreach ($activePersonnel as $ap) {
                            $personelIds[] = $ap->id;
                        }
                    }
                    
                    $ekipId = $defId;
                }
            }

            // Artık personeli bulamasa da (personelId = 0) ekliyoruz. Rapor ekranında 'Personel Eşleşmedi' olarak göstereceğiz.
            if (empty($personelIds)) {
                $hatali_neden = ($defId == 0) ? "Sistemde bulunamadı (Eşleşmeyen Ekip eklendi)" : "O tarihte ataması yok (Eşleşmeyen Ekip eklendi)";
                $skippedRows[] = [
                    'satir' => $excelRowNum,
                    'ekip' => $ekip,
                    'neden' => $hatali_neden
                ];
                $personelIds = [0]; // Eşleşmeyen ekip için placeholder
            }

            // Bölüştürme mantığı
            $personelSayisi = count($personelIds);
            $bolunmusSonuclanmis = $sonuclanmis / $personelSayisi;
            $bolunmusAcikOlanlar = $acikOlanlar / $personelSayisi;
            
            $ekAciklama = "";
            if ($personelSayisi > 1) {
                $ekAciklama = " (İş $personelSayisi kişiye bölündü. Toplam: $sonuclanmis)";
            }

            /**İş Emri Tipi ve iş Emri Sonucuna göre Tanımlamlar tablosundan id'sini getir */
            /** Tanımlı is id'sini al,tanımlı değilse yeni kayıt ekle onun id'sini al */
            $cacheKey = mb_strtoupper($isEmriTipi . '|' . $isEmriSonucu);
            if (isset($workTypeCache[$cacheKey])) {
                $isEmriSonucuId = $workTypeCache[$cacheKey];
            } else {
                $isExistingTur = $Tanimlamalar->isEmriSonucu($isEmriTipi, $isEmriSonucu);
                if (!$isExistingTur) {
                    // Guess report tab based on keywords
                    $raporSekmesi = '0';
                    $keywords = [
                        'kesme' => ['KESME', 'AÇMA', 'SUYU KES', 'SUYU AÇ', 'SKA'],
                        'sokme_takma' => ['SÖKME', 'TAKMA', 'SAYAÇ DEGİSM', 'DEGISME'],
                        'muhurleme' => ['MÜHÜR'],
                        'okuma' => ['OKUMA'],
                    ];
                    
                    $searchStr = mb_strtoupper($isEmriTipi . ' ' . $isEmriSonucu, 'UTF-8');
                    foreach ($keywords as $tab => $kws) {
                        foreach ($kws as $kw) {
                            if (mb_stripos($searchStr, $kw, 0, 'UTF-8') !== false) {
                                $raporSekmesi = $tab;
                                break 2;
                            }
                        }
                    }

                    $data = [
                        'firma_id' => $_SESSION["firma_id"],
                        'grup' => 'is_turu',
                        'tur_adi' => $isEmriTipi,
                        'is_emri_sonucu' => $isEmriSonucu,
                        'rapor_sekmesi' => $raporSekmesi,
                        'aciklama' => "Puantaj yükleme sırasında otomatik oluşturuldu"
                    ];
                    $encryptedId = $Tanimlamalar->saveWithAttr($data);
                    $isEmriSonucuId = \App\Helper\Security::decrypt($encryptedId);
                    $workTypeCache[$cacheKey] = $isEmriSonucuId;
                } else {
                    $isEmriSonucuId = $isExistingTur->id;
                    $workTypeCache[$cacheKey] = $isEmriSonucuId;
                }
            }

            // Insert
            $firmaId = $_SESSION['firma_id'] ?? 0;

            foreach ($personelIds as $pId) {
                // Generate Unique ID per person
                $perPersonIslemId = $islemId . '_' . $pId;

                $puantajData = [
                    'islem_id' => $perPersonIslemId,
                    'personel_id' => $pId,
                    'ekip_kodu_id' => $ekipId,
                    'firma_id' => $firmaId,
                    'is_emri_sonucu_id' => $isEmriSonucuId,
                    'sonuclanmis' => $bolunmusSonuclanmis,
                    'acik_olanlar' => $bolunmusAcikOlanlar,
                    'tarih' => $uploadDate,
                    'aciklama' => "Excel yükleme" . $ekAciklama
                ];

                $result = $Puantaj->saveWithAttr($puantajData);

                if ($result) {
                    $insertedCount++;
                    // İşlemleri biriktir (iki aşamalı işleme için)
                    $pendingMovements[] = [
                        'personel_id' => $pId,
                        'is_emri_sonucu_id' => $isEmriSonucuId,
                        'tarih' => $uploadDate,
                        'islem_id' => $perPersonIslemId,
                        'miktar' => $bolunmusSonuclanmis
                    ];
                }
            }
        }

        // İKİ AŞAMALI DEMİRBAŞ İŞLEME (Senkronizasyon Sorununu Çözer)
        if (!empty($pendingMovements)) {
            // 1. Aşama: Önce tüm satırların ZİMMETLERİNİ işle
            foreach ($pendingMovements as $pm) {
                $Zimmet->checkAndProcessAutomaticZimmet($pm['personel_id'], $pm['is_emri_sonucu_id'], $pm['tarih'], $pm['islem_id'], $pm['miktar'], 'zimmet');
            }

            // 2. Aşama: Sonra tüm satırların İADELERİNİ işle
            foreach ($pendingMovements as $pm) {
                $zRes = $Zimmet->checkAndProcessAutomaticZimmet($pm['personel_id'], $pm['is_emri_sonucu_id'], $pm['tarih'], $pm['islem_id'], $pm['miktar'], 'iade');
                if (!empty($zRes['iade'])) {
                    foreach ($zRes['iade'] as $iRes) {
                        if (($iRes['status'] ?? '') === 'error' && ($iRes['type'] ?? '') === 'no_zimmet_found') {
                            $eksikZimmetListesi[] = $iRes['personel_adi'];
                        }
                    }
                }
            }

            // 3. Aşama: Zimmetten düşme işlemlerini yap (kırılma, çalınma vb.)
            foreach ($pendingMovements as $pm) {
                $zRes = $Zimmet->checkAndProcessAutomaticZimmet($pm['personel_id'], $pm['is_emri_sonucu_id'], $pm['tarih'], $pm['islem_id'], $pm['miktar'], 'dus');
                if (!empty($zRes['dus'])) {
                    foreach ($zRes['dus'] as $iRes) {
                        if (($iRes['status'] ?? '') === 'error' && ($iRes['type'] ?? '') === 'no_zimmet_found') {
                            $eksikZimmetListesi[] = $iRes['personel_adi'];
                        }
                    }
                }
            }
        }




        $response['status'] = 'success';
        $response['inserted_count'] = $insertedCount;
        $response['updated_count'] = $updatedCount;
        $response['skipped_count'] = $skippedCount;
        $response['skipped_rows'] = $skippedRows;

        $message = "İşlem tamamlandı. $insertedCount kayıt eklendi.";
        if ($updatedCount > 0) {
            $message .= " $updatedCount kayıt güncellendi.";
        }
        if ($skippedCount > 0) {
            $message .= " $skippedCount kayıt atlandı.";
        }
        if (!empty($eksikZimmetListesi)) {
            $uniqueEksik = array_unique($eksikZimmetListesi);
            $message .= "\n\nUYARI: Aşağıdaki personellerin zimmetinde aparat bulunmadığı için otomatik aparat iadeleri işlenemedi: " . implode(', ', $uniqueEksik);
        }
        $response['message'] = $message;
        $response['eksik_zimmetler'] = array_unique($eksikZimmetListesi);

        // Log Action
        $SystemLog = new SystemLogModel();
        $userId = $_SESSION['user_id'] ?? 0;
        $SystemLog->logAction($userId, 'Puantaj Yükleme', "Excel'den $insertedCount adet puantaj kaydı yüklendi, $updatedCount adet güncellendi.", SystemLogModel::LEVEL_IMPORTANT);

        try {
            (new \App\Service\AparatStokService())->otomatikOnlineSenkronize((int) ($_SESSION['firma_id'] ?? 0));
        } catch (\Throwable $aparatHata) {
            error_log('Aparat online senkronu: ' . $aparatHata->getMessage());
        }

    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    }

    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'endeks-excel-kaydet') {
    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];
    try {
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("Dosya yüklenemedi veya dosya seçilmedi.");
        }

        $uploadDateRaw = $_POST['upload_date'] ?? date('Y-m-d');
        $uploadDate = \App\Helper\Date::convertExcelDate($uploadDateRaw, 'Y-m-d') ?: date('Y-m-d');
        $fileTmpPath = $_FILES['excel_file']['tmp_name'];
        $fileName = $_FILES['excel_file']['name'];
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        $rows = [];
        if ($extension === 'pdf') {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($fileTmpPath);
            $text = $pdf->getText();

            // Debug log
            file_put_contents(dirname(__DIR__, 2) . '/pdf_debug.txt', $text);

            // Fix character encoding issues from PDF
            $text = str_replace(['Þ', 'Ð', 'Ý', 'ý'], ['Ş', 'Ğ', 'İ', 'i'], $text);
            $lines = explode("\n", $text);

            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line))
                    continue;

                // Pattern for messy PDF format:
                // [Tahakkuk][SıraNo] [User][Region] [Sarfiyat] [OrtSarfiyat] [Tahakkuk] [Perf][Abone] [OrtAbone][Gun]
                // Example: 39,778.771 ER-SAN ELEKTRİK EKİP-AFŞİN 2,290.00 2,290.00 39,778.77 121.18103 103.001
                $pattern = '/([\d.,]+)(\d+)\s+(ER-SAN\s+ELEKTR[İI]K\s+EK[İI]P-?\s?\d*)([A-ZÇĞİIÖŞÜ\s]+?)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+\.\d{2})(\d+)\s+([\d.,]+\.\d{2})(\d+)/ui';

                if (preg_match($pattern, $line, $matches)) {
                    $kullaniciAdi = trim($matches[3]);

                    // Extract team number from name
                    $teamNo = 0;
                    if (preg_match('/EK[İI]P-?\s?(\d+)/ui', $kullaniciAdi, $m)) {
                        $teamNo = $m[1];
                    }

                    // Skip if no team number found (User request: "numarası olmayanları atla")
                    if ($teamNo == 0)
                        continue;

                    $rows[] = [
                        'bolge' => trim($matches[4]),
                        'kullanici_adi' => $kullaniciAdi,
                        'team_no' => $teamNo,
                        'sarfiyat' => $matches[5],
                        'ort_sarfiyat' => $matches[6],
                        'tahakkuk' => $matches[7],
                        'ort_tahakkuk' => $matches[1],
                        'okunan_gun' => $matches[11],
                        'okunan_abone' => $matches[9],
                        'ort_okunan_abone' => $matches[10],
                        'performans' => $matches[8]
                    ];
                }
            }

            // If still no rows, try global matching with normalized spaces
            if (empty($rows)) {
                $cleanText = preg_replace('/\s+/', ' ', $text);
                $patternGlobal = '/([\d.,]+)(\d+)\s+(ER-SAN\s+ELEKTR[İI]K\s+EK[İI]P-?\s?\d*)([A-ZÇĞİIÖŞÜ\s]+?)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+)\s+([\d.,]+\.\d{2})(\d+)\s+([\d.,]+\.\d{2})(\d+)/ui';
                if (preg_match_all($patternGlobal, $cleanText, $allMatches, PREG_SET_ORDER)) {
                    foreach ($allMatches as $m) {
                        $kullaniciAdi = trim($m[3]);
                        $teamNo = 0;
                        if (preg_match('/EK[İI]P-?\s?(\d+)/ui', $kullaniciAdi, $tm)) {
                            $teamNo = $tm[1];
                        }

                        if ($teamNo == 0)
                            continue;

                        $rows[] = [
                            'bolge' => trim($m[4]),
                            'kullanici_adi' => $kullaniciAdi,
                            'team_no' => $teamNo,
                            'sarfiyat' => $m[5],
                            'ort_sarfiyat' => $m[6],
                            'tahakkuk' => $m[7],
                            'ort_tahakkuk' => $m[1],
                            'okunan_gun' => $m[11],
                            'okunan_abone' => $m[9],
                            'ort_okunan_abone' => $m[10],
                            'performans' => $m[8]
                        ];
                    }
                }
            }
        } else {
            $spreadsheet = IOFactory::load($fileTmpPath);
            $sheet = $spreadsheet->getActiveSheet();
            $excelRows = $sheet->toArray();

            $headerRowIndex = null;
            $colMap = [];

            foreach ($excelRows as $index => $row) {
                $rowStr = implode(' ', array_map('strval', $row));
                if (stripos($rowStr, 'Bölgesi') !== false && stripos($rowStr, 'Kullanıcı Adı') !== false && stripos($rowStr, 'Sarfiyat') !== false) {
                    $headerRowIndex = $index;
                    foreach ($row as $colIndex => $cellValue) {
                        $cellValue = trim($cellValue);
                        if (stripos($cellValue, 'Bölgesi') !== false)
                            $colMap['bolge'] = $colIndex;
                        elseif (stripos($cellValue, 'Kullanıcı Adı') !== false)
                            $colMap['kullanici_adi'] = $colIndex;
                        elseif (stripos($cellValue, 'Sarfiyat') !== false && stripos($cellValue, 'Ortalama') === false)
                            $colMap['sarfiyat'] = $colIndex;
                        elseif (stripos($cellValue, 'Ortalama Sarfiyat') !== false)
                            $colMap['ort_sarfiyat_gunluk'] = $colIndex;
                        elseif (stripos($cellValue, 'Tahakkuk') !== false && stripos($cellValue, 'Ortalama') === false)
                            $colMap['tahakkuk'] = $colIndex;
                        elseif (stripos($cellValue, 'Ortalama Tahakkuk') !== false)
                            $colMap['ort_tahakkuk_gunluk'] = $colIndex;
                        elseif (stripos($cellValue, 'Okunan Gün Sayısı') !== false)
                            $colMap['okunan_gun_sayisi'] = $colIndex;
                        elseif (stripos($cellValue, 'Okunan Abone Sayısı') !== false)
                            $colMap['okunan_abone_sayisi'] = $colIndex;
                        elseif (stripos($cellValue, 'Ortalama Okunan Abone') !== false)
                            $colMap['ort_okunan_abone_sayisi_gunluk'] = $colIndex;
                        elseif (stripos($cellValue, 'Okuma Performansı') !== false)
                            $colMap['okuma_performansi'] = $colIndex;
                    }
                    break;
                }
            }

            if ($headerRowIndex !== null) {
                for ($i = $headerRowIndex + 1; $i < count($excelRows); $i++) {
                    $row = $excelRows[$i];
                    $excelRowNum = $i + 1; // Excel satır numarası (1-indexed)
                    $bolge = isset($colMap['bolge']) ? trim($row[$colMap['bolge']]) : '';
                    $kullanici_adi = isset($colMap['kullanici_adi']) ? trim($row[$colMap['kullanici_adi']]) : '';

                    if (empty($bolge) && empty($kullanici_adi))
                        continue;
                    if (stripos($bolge, 'Toplam') !== false || stripos($kullanici_adi, 'Toplam') !== false)
                        continue;
                    if (!empty($bolge) && empty($kullanici_adi))
                        continue;

                    $teamNo = 0;
                    if (preg_match('/EK[İI]P-?\s?(\d+)/ui', $kullanici_adi, $m)) {
                        $teamNo = $m[1];
                    }

                    if ($teamNo == 0)
                        continue;

                    $rows[] = [
                        'bolge' => $bolge,
                        'kullanici_adi' => $kullanici_adi,
                        'team_no' => $teamNo,
                        'excel_row' => $excelRowNum,
                        'sarfiyat' => $row[$colMap['sarfiyat']] ?? 0,
                        'ort_sarfiyat' => $row[$colMap['ort_sarfiyat_gunluk']] ?? 0,
                        'tahakkuk' => $row[$colMap['tahakkuk']] ?? 0,
                        'ort_tahakkuk' => $row[$colMap['ort_tahakkuk_gunluk']] ?? 0,
                        'okunan_gun' => $row[$colMap['okunan_gun_sayisi']] ?? 0,
                        'okunan_abone' => $row[$colMap['okunan_abone_sayisi']] ?? 0,
                        'ort_okunan_abone' => $row[$colMap['ort_okunan_abone_sayisi_gunluk']] ?? 0,
                        'performans' => $row[$colMap['okuma_performansi']] ?? 0
                    ];
                }
            }
        }

        if (empty($rows)) {
            throw new Exception("Dosyadan veri okunamadı veya format geçersiz.");
        }

        $insertedCount = 0;
        $skippedCount = 0;
        $skippedRows = []; // Atlanan satırların detayları
        $EndeksOkuma = new \App\Model\EndeksOkumaModel();
        $firmaId = $_SESSION['firma_id'] ?? 0;

        foreach ($rows as $rowIndex => $data) {
            $bolge = $data['bolge'] ?? '';

            // Bölgesi boş veya null olan kayıtları atla
            if (empty(trim((string) $bolge))) {
                continue;
            }

            $kullanici_adi = $data['kullanici_adi'];
            $teamNo = $data['team_no'] ?? 0;
            $excelRowNum = $data['excel_row'] ?? ($rowIndex + 1);

            // Robust number parsing: remove thousands separator (comma) and keep decimal (dot)
            $sarfiyat = (float) str_replace(',', '', $data['sarfiyat']);
            $ort_sarfiyat = (float) str_replace(',', '', $data['ort_sarfiyat']);
            $tahakkuk = (float) str_replace(',', '', $data['tahakkuk']);
            $ort_tahakkuk = (float) str_replace(',', '', $data['ort_tahakkuk']);
            $okunan_gun = (int) $data['okunan_gun'];
            $okunan_abone = (int) $data['okunan_abone'];
            $ort_okunan_abone = (float) str_replace(',', '', $data['ort_okunan_abone']);
            $performans = (float) str_replace(',', '', $data['performans']);

            // Personel mapping logic
            $personelId = 0;
            if ($teamNo > 0) {
                // 1. Find team definition ID in tanimlamalar
                $stmtDef = $EndeksOkuma->db->prepare("
                    SELECT id FROM tanimlamalar 
                    WHERE (tur_adi LIKE ? OR tur_adi LIKE ?) 
                    AND grup = 'ekip_kodu' 
                    AND firma_id = ? 
                    AND silinme_tarihi IS NULL 
                    LIMIT 1
                ");
                $stmtDef->execute(["%EKİP-$teamNo", "%EKIP-$teamNo", $_SESSION['firma_id']]);
                $defId = $stmtDef->fetchColumn();

                if ($defId) {
                    // 2. Find ALL personnel assigned to this team ID who were ACTIVE on the upload date
                    $activePersonnel = $Personel->getActivePersonnelByTeamAndDate($defId, $uploadDate);
                    
                    if (!empty($activePersonnel)) {
                        foreach ($activePersonnel as $ap) {
                            $personelIds[] = $ap->id;
                        }
                    }
                }
            }

            // Artık personeli bulamasa da (personelId = 0) ekliyoruz. Rapor ekranında 'Personel Eşleşmedi' olarak göstereceğiz.
            if (empty($personelIds)) {
                $hatali_neden = ($defId == 0) ? "Sistemde bulunamadı (Eşleşmeyen Ekip eklendi)" : "O tarihte ataması yok (Eşleşmeyen Ekip eklendi)";
                $skippedRows[] = [
                    'satir' => $excelRowNum,
                    'ekip' => $kullanici_adi,
                    'neden' => "EKİP: $teamNo - $hatali_neden"
                ];
                $personelIds = [0];
            }

            // Bölüştürme mantığı
            $personelSayisi = count($personelIds);
            $bolunmusSarfiyat = $sarfiyat / $personelSayisi;
            $bolunmusOrtSarfiyat = $ort_sarfiyat / $personelSayisi;
            $bolunmusTahakkuk = $tahakkuk / $personelSayisi;
            $bolunmusOrtTahakkuk = $ort_tahakkuk / $personelSayisi;
            $bolunmusAbone = $okunan_abone / $personelSayisi;
            $bolunmusOrtAbone = $ort_okunan_abone / $personelSayisi;

            $ekAciklama = "";
            if ($personelSayisi > 1) {
                $ekAciklama = " (İş $personelSayisi kişiye bölündü. Toplam Abone: $okunan_abone)";
            }

            foreach ($personelIds as $pId) {
                $perPersonIslemId = md5($normDate . '|' . $bolge . '|' . $defter . '|' . $okuyucuNo . '|' . $sayacDurum . '|' . $pId);
                
                $stmt = $EndeksOkuma->db->prepare("INSERT INTO endeks_okuma (islem_id, personel_id, ekip_kodu_id, firma_id, bolge, kullanici_adi, sarfiyat, ort_sarfiyat_gunluk, tahakkuk, ort_tahakkuk_gunluk, okunan_gun_sayisi, okunan_abone_sayisi, ort_okunan_abone_sayisi_gunluk, okuma_performansi, tarih, aciklama) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $result = $stmt->execute([
                    $perPersonIslemId, 
                    $pId, 
                    $defId, 
                    $firmaId, 
                    $bolge . $ekAciklama, 
                    $kullanici_adi, 
                    $bolunmusSarfiyat, 
                    $bolunmusOrtSarfiyat, 
                    $bolunmusTahakkuk, 
                    $bolunmusOrtTahakkuk, 
                    $okunan_gun, 
                    $bolunmusAbone, 
                    $bolunmusOrtAbone, 
                    $performans, 
                    $uploadDate,
                    "Excel yükleme" . $ekAciklama
                ]);
                if ($result)
                    $insertedCount++;
            }
        }

        if ($insertedCount === 0 && $skippedCount > 0) {
            throw new Exception("Yüklenen dosyadaki hiçbir ekip personel tablosuyla eşleşmedi. Lütfen ekip numaralarını kontrol edin. ($skippedCount kayıt atlandı)");
        }

        $response['status'] = 'success';
        $response['inserted_count'] = $insertedCount;
        $response['skipped_count'] = $skippedCount;
        $response['skipped_rows'] = $skippedRows;

        $message = "$insertedCount kayıt başarıyla yüklendi.";
        if ($skippedCount > 0) {
            $message .= " $skippedCount kayıt atlandı.";
        }
        $response['message'] = $message;

        $SystemLog = new SystemLogModel();
        $userId = $_SESSION['user_id'] ?? 0;
        $SystemLog->logAction($userId, 'Endeks Okuma Yükleme', "$extension dosyasından $insertedCount adet endeks okuma kaydı yüklendi.", SystemLogModel::LEVEL_IMPORTANT);

    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    }
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'kacak-excel-kaydet') {
    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];
    try {
        if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("Dosya yüklenemedi veya dosya seçilmedi.");
        }

        $uploadDateRaw = $_POST['upload_date'] ?? date('Y-m-d');
        $uploadDate = \App\Helper\Date::convertExcelDate($uploadDateRaw, 'Y-m-d') ?: date('Y-m-d');
        $fileTmpPath = $_FILES['excel_file']['tmp_name'];
        
        $useOpenai = isset($_POST['use_openai']) && $_POST['use_openai'] === '1';
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $Puantaj = new PuantajModel();

        // Kaçak tutanak analizinin PWA, Kaçak İşlemleri ve Puantaj ekranlarında
        // aynı kurallarla çalışması için tek ortak servisi kullan.
        if ($useOpenai) {
            $dropdownPersonel = [];
            $personelListRaw = $_POST['kacak_personel_list'] ?? '';
            $decodedPersonelList = json_decode((string) $personelListRaw, true);
            if (is_array($decodedPersonelList)) {
                foreach ($decodedPersonelList as $dp) {
                    if (!empty($dp['id']) && !empty($dp['name'])) {
                        $dropdownPersonel[] = [
                            'id' => (int) $dp['id'],
                            'name' => trim((string) $dp['name']),
                        ];
                    }
                }
            }

            if (empty($dropdownPersonel)) {
                $Personel = new \App\Model\PersonelModel();
                foreach ($Personel->all(false, 'puantaj', $uploadDate) as $p) {
                    $dropdownPersonel[] = ['id' => (int) $p->id, 'name' => $p->adi_soyadi];
                }
            }

            $Analiz = new \App\Service\KacakTutanakAnalizService();
            $extractedData = $Analiz->analyze(
                $_FILES['excel_file'],
                $uploadDate,
                $Analiz->getPersonelAdaylari($dropdownPersonel)
            );

            $response['status'] = 'success';
            $response['is_ai_extracted'] = true;
            $response['extracted_data'] = $extractedData;
            $response['message'] = 'Dosya başarıyla analiz edildi. Lütfen aşağıdaki bilgileri kontrol edip kaydedin.';
            echo json_encode($response, JSON_UNESCAPED_UNICODE);
            exit;
        }

        // Eski ekran-içi analiz kodu geriye dönük referans olarak tutuluyor;
        // çalışma zamanı yukarıdaki ortak servisten çıkış yapar.
        if (false && $useOpenai) {
            // OpenAI ile analiz etme mantığı
            $openaiKey = $Settings->getSettings('openai_api_key');
            if (empty($openaiKey)) {
                throw new Exception("Lütfen Ayarlar sayfasından OpenAI API Anahtarınızı girin.");
            }

            $fileName = $_FILES['excel_file']['name'];
            $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

            $documentText = '';
            $base64Image = null;
            $mimeType = '';

            if (in_array($fileExtension, ['png', 'jpg', 'jpeg'])) {
                // Resim okuma (Vision API için base64'e çevir)
                $imageData = file_get_contents($fileTmpPath);
                $base64Image = base64_encode($imageData);
                $mimeType = 'image/' . ($fileExtension === 'jpg' ? 'jpeg' : $fileExtension);
            } elseif ($fileExtension === 'pdf') {
                // PDF okuma
                try {
                    $parser = new \Smalot\PdfParser\Parser();
                    $pdf = $parser->parseFile($fileTmpPath);
                    $documentText = $pdf->getText();
                } catch (Exception $pdfEx) {
                    throw new Exception("PDF dosyası okunamadı: " . $pdfEx->getMessage());
                }
                if (empty(trim($documentText))) {
                    throw new Exception("PDF dosyasından metin çıkartılamadı (belge taranmış görsel olabilir, lütfen resim formatında yükleyin).");
                }
            } else {
                // Excel dosyası okuma (Varsayılan)
                $spreadsheet = IOFactory::load($fileTmpPath);
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray();
                
                $textRows = [];
                foreach ($rows as $idx => $r) {
                    $filtered = array_filter(array_map('trim', $r));
                    if (!empty($filtered)) {
                        $textRows[] = "Satır " . ($idx + 1) . ": " . implode(" | ", $filtered);
                    }
                }
                if (empty($textRows)) {
                    throw new Exception("Yüklenen dosya içeriği boş.");
                }
                $documentText = implode("\n", $textRows);
            }

            // İşlem yapan manuel personelleri al
            $personelIdsArr = $_POST['kacak_api_personel_ids'] ?? [];
            if (!is_array($personelIdsArr)) {
                $personelIdsArr = !empty($personelIdsArr) ? explode(',', $personelIdsArr) : [];
            }
            
            $personelIdsStr = implode(',', $personelIdsArr);
            $ekipAdi = '';
            if (!empty($personelIdsArr)) {
                $Personel = new PersonelModel();
                $isimler = [];
                foreach ($personelIdsArr as $pId) {
                    $p = $Personel->find($pId);
                    if ($p) {
                        $isimler[] = $p->adi_soyadi;
                    }
                }
                if (!empty($isimler)) {
                    $ekipAdi = implode(', ', $isimler);
                }
            }

            // OpenAI'a gönderilecek personel listesi, ekrandaki "Personel Seçimi" dropdown'ında
            // gerçekten seçilebilir olan personellerle birebir aynı olmalı. Aksi halde AI'ın
            // döndürdüğü ID dropdown'da bulunmadığı için seçim ekranda hiç görünmez (eşleşmeme sorunu).
            $personelListRaw = $_POST['kacak_personel_list'] ?? '';
            $dropdownPersonelArr = [];
            if (!empty($personelListRaw)) {
                $decodedPersonelList = json_decode($personelListRaw, true);
                if (is_array($decodedPersonelList)) {
                    foreach ($decodedPersonelList as $dp) {
                        if (!empty($dp['id']) && !empty($dp['name'])) {
                            $dropdownPersonelArr[(int) $dp['id']] = trim($dp['name']);
                        }
                    }
                }
            }
            if (empty($dropdownPersonelArr)) {
                // Fallback: dropdown listesi gönderilmediyse tutanak tarihinde aktif olan personelleri çek
                $Personel = new PersonelModel();
                $tumPersoneller = $Personel->all(false, 'puantaj', $uploadDate);
                foreach ($tumPersoneller as $tp) {
                    $dropdownPersonelArr[(int) $tp->id] = trim($tp->adi_soyadi);
                }
            }

            // Daha az ve daha isabetli veri için adayları, bu firmada daha önce kaçak kontrol
            // tutanaklarında fiilen görev almış personelle (fiili "kaçak ekibi") sınırlandıralım.
            // Yeterli geçmiş yoksa (ör. ilk kullanım) dropdown'daki tam listeye geri dönülür.
            $kacakEkibiIds = [];
            $stmtGecmis = $Puantaj->db->prepare("SELECT DISTINCT personel_ids FROM kacak_kontrol WHERE firma_id = ? AND personel_ids IS NOT NULL AND personel_ids != '' AND silinme_tarihi IS NULL");
            $stmtGecmis->execute([$firmaId]);
            foreach ($stmtGecmis->fetchAll(PDO::FETCH_COLUMN) as $idsStr) {
                foreach (explode(',', $idsStr) as $pid) {
                    $pid = (int) trim($pid);
                    if ($pid > 0) {
                        $kacakEkibiIds[$pid] = true;
                    }
                }
            }

            $adayIds = array_keys($dropdownPersonelArr);
            if (count($kacakEkibiIds) >= 2) {
                $kesisim = array_values(array_intersect($adayIds, array_keys($kacakEkibiIds)));
                if (count($kesisim) >= 2) {
                    $adayIds = $kesisim;
                }
            }

            // İmza pozisyonu ipucu için rol bilgisini (Şef/Memur) de ekleyelim
            $unvanMap = [];
            if (!empty($adayIds)) {
                $placeholders = implode(',', array_fill(0, count($adayIds), '?'));
                $stmtUnvan = $Puantaj->db->prepare("SELECT id, gorev FROM personel WHERE id IN ($placeholders)");
                $stmtUnvan->execute($adayIds);
                foreach ($stmtUnvan->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $unvanMap[(int) $row['id']] = trim($row['gorev'] ?? '');
                }
            }

            $personelPromptArr = [];
            foreach ($adayIds as $pid) {
                if (!isset($dropdownPersonelArr[$pid])) {
                    continue;
                }
                $unvan = $unvanMap[$pid] ?? '';
                $personelPromptArr[] = [
                    'id' => $pid,
                    'name' => $dropdownPersonelArr[$pid],
                    'unvan' => $unvan,
                    'sef_mi' => (stripos($unvan, 'Şef') !== false)
                ];
            }
            $personelListJson = json_encode($personelPromptArr, JSON_UNESCAPED_UNICODE);

            // OpenAI API çağrısı
            $prompt = "Aşağıdaki " . ($base64Image ? "görseldeki" : "metindeki") . " KASKİ kaçak/abonesiz/usülsüz/pasif abone tutanak verilerinden tarih, ilçe, tür (Kaçak, Abonesiz, Usülsüz veya Pasif Abone), sayı, açıklama ve görevli personel verilerini ayıklamanı istiyorum.
Verileri bana kesinlikle aşağıdaki formatta geçerli bir JSON dizisi (Array) olarak dön. Ek açıklama, markdown veya kod blokları (```json gibi) ekleme. Doğrudan geçerli JSON string döneceksin.

Aşağıda sistemde kayıtlı olan ve bu ekranda seçilebilir olan personel listesi bulunmaktadır (SADECE buradaki ID'leri kullanmalısın, listede olmayan bir ID asla üretme). 'unvan' alanı kişinin görevini, 'sef_mi' alanı ekip şefi olup olmadığını gösterir:
{$personelListJson}

Kritik Kurallar ve Kontroller:
1. Tarih: Tutanaktaki fiili tespit/düzenleme tarihini çok dikkatli oku. Tutanak altındaki 'MEMNU İŞİ YAPAN' (veya imza atan görevliler) alanının hemen üstündeki/yanındaki el yazısı tarihi öncelikle oku (örn: 17.07.2026). Eski tarihleri veya doğum/abone tarihleri gibi yılları tarih olarak alma. Bulduğun tarihi YYYY-MM-DD formatına dönüştür. Eğer tutanakta hiçbir şekilde tespit tarihi okunmuyorsa varsayılan olarak şu tarihi kullan: {$uploadDate} ve bu durumda 'guven.tarih' değerine düşük bir yüzde (örn. 30) ver.
2. İlçe: 'İlçesi' yazan kutucuktaki el yazısını çok dikkatli oku. Örneğin 'Onikişubat', 'Dulkadiroğlu', 'Göksun', 'Elbistan', 'Pazarcık' vb. yazabilir. Görseldeki yazıyı tam okuyarak doğru eşleştir, yanlış ilçe eşleştirmekten kesinlikle kaçın (Örn: Görselde 'Onikişubat' yazıyorsa 'Dulkadiroğlu' yapma). El yazısı net değilse en yakın tahminini yaz ama 'guven.ilce' değerine düşük bir yüzde ver.
3. Personel Eşleştirme (Çok Sıkı Kontrol, ASLA Varsayım/Ezber Yapma):
   - Tutanakta (genellikle en altta imza/parafların yanında, 'KONTROL EDENLER' veya 'Tutanak Düzenleyen Memurlar' alanında el yazısıyla atılmış veya kaşelenmiş) görevli personellerin baş harflerini veya isimlerini tespit et.
   - Genellikle ekip şefleri ('sef_mi' true olanlar) imzayı sol altta, diğer personel ise ortada/sağda atar; bunu sadece bir ipucu olarak kullan, kesin kural sayma.
   - Bu imzaların/parafların baş harflerini veya isimlerini SADECE yukarıdaki personel listesindeki isimlerle karşılaştır. Listede olmayan birine benzetme yapma; önceki tutanaklarda gördüğün isimleri hatırlayıp otomatik eşleştirme yapma, sadece bu tutanaktaki el yazısına bak.
   - Baş harfler/parafların birden fazla personelle eşleşme ihtimali varsa veya el yazısı okunaksızsa, o kişiyi 'personel_ids' dizisine EKLEME ve 'guven.personel_ids' değerine düşük bir yüzde ver.
   - Sadece net ve tekil bir eşleşme olduğunda personeli 'personel_ids' dizisine ekle ve bu durumda 'guven.personel_ids' değerine yüksek bir yüzde (85-100) ver.
   - Tespit edilen en fazla 2 personelin ID'sini 'personel_ids' dizisine ekle. Eşleşmeyen ya da tutanakta ismi/parafı hiç geçmeyen kişileri kesinlikle dahil etme; emin değilsen boş dizi [] dön ve düşük bir yüzde ver.

Alanlar:
- tarih (YYYY-MM-DD formatında tutanaktan okunan tarih. Örn: 2026-07-17)
- ilçe (Tutanaktaki 'İlçesi' kutusundan okunan Kahramanmaraş ilçesi. Örn: 'Onikişubat')
- tur (Tutanakta Kaçak, kaçak tespiti, kaçak kullanma geçiyorsa 'Kaçak' yaz. Abonesiz, abonesiz kullanım geçiyorsa 'Abonesiz' yaz. Usülsüz kullanım geçiyorsa 'Usülsüz' yaz. Pasif abone geçiyorsa 'Pasif Abone' yaz.)
- tutanak_no (Tutanakta el yazısı ile veya basılı şekilde geçen 'SERİ / A Sıra No' kutucuklarındaki 'No' alanını, yani tutanak numarasını oku. Örn: 42697)
- abone_adi (Tutanakta el yazısı ile 'Adı Soyadı' kutucuğunda yazan kişiyi oku. Örn: Hüseyin Ertanrıdağ)
- sayac_no (Tutanakta el yazısı ile 'Sayaç Seri No.' kutusunda yazan seri numarasını oku. Örn: 2590726)
- endeks (Tutanakta el yazısı ile 'Sayaç Endeksi' kutusunda yazan değeri oku. Örn: 78)
- sayi (Tutanaktaki işlem/kayıt sayısı, tamsayı olarak. Eğer satırda sayı yoksa 1 kabul et.)
- aciklama (Tutanaktaki açıklama alanı veya durum detayı)
- personel_ids (Tutanaktan tespit edilen ve yukarıdaki listedeki ad soyad / baş harf eşleşmesinden bulunan görevli personellerin ID dizisi (örn: [12, 15] gibi sayısal ID'ler). Eşleşme yoksa boş dizi [] dön.)
- guven (Her alan için 0 ile 100 arasında bir GÜVEN YÜZDESİ, tam sayı olarak. El yazısı okunaksızsa, birden fazla olası okuma/eşleşme varsa veya varsayılan bir değer kullandıysan ilgili alana düşük bir yüzde (örn. 20-50), net ve emin olduğun alanlara yüksek bir yüzde (örn. 85-100) ver. Şu anahtarları içermeli: tarih, ilce, tur, tutanak_no, abone_adi, sayac_no, endeks, sayi, aciklama, personel_ids. Örn: {\"tarih\":95,\"ilce\":40,\"tur\":90,\"tutanak_no\":85,\"abone_adi\":35,\"sayac_no\":90,\"endeks\":90,\"sayi\":100,\"aciklama\":80,\"personel_ids\":45})

" . ($base64Image ? "Görsel analiz edilerek bu alanlar çıkartılmalıdır." : "Belge Metni:\n" . $documentText);

            $userMessageContent = [];
            if ($base64Image) {
                $userMessageContent = [
                    [
                        "type" => "text",
                        "text" => $prompt
                    ],
                    [
                        "type" => "image_url",
                        "image_url" => [
                            "url" => "data:" . $mimeType . ";base64," . $base64Image
                        ]
                    ]
                ];
            } else {
                $userMessageContent = $prompt;
            }

            $ch = curl_init("https://api.openai.com/v1/chat/completions");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Content-Type: application/json",
                "Authorization: Bearer " . $openaiKey
            ]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
                "model" => "gpt-4o",
                "messages" => [
                    ["role" => "system", "content" => "Sen Kaski tutanaklarından veri çıkartan profesyonel bir veri analisti asistanısın. Sadece saf JSON dizi formatında çıktı üretirsin."],
                    ["role" => "user", "content" => $userMessageContent]
                ],
                "temperature" => 0.1
            ]));

            $apiResult = curl_exec($ch);
            if (curl_errno($ch)) {
                throw new Exception("OpenAI API bağlantı hatası: " . curl_error($ch));
            }
            curl_close($ch);

            $apiJson = json_decode($apiResult, true);
            $content = $apiJson['choices'][0]['message']['content'] ?? '';
            
            // Eğer markdown blockları varsa temizle
            $content = trim($content);
            if (strpos($content, '```') === 0) {
                $content = preg_replace('/^```(?:json)?|```$/m', '', $content);
                $content = trim($content);
            }

            $extractedData = json_decode($content, true);
            if (!is_array($extractedData)) {
                error_log("OpenAI raw output: " . $content);
                throw new Exception("OpenAI veriyi ayıklayamadı veya geçersiz JSON döndürdü. Hata logu kaydedildi.");
            }

            $response['status'] = 'success';
            $response['is_ai_extracted'] = true;
            $response['extracted_data'] = $extractedData;
            $response['message'] = "Dosya başarıyla analiz edildi. Lütfen aşağıdaki bilgileri kontrol edip kaydedin.";
            echo json_encode($response);
            exit;
        } else {
            // Standart Excel yükleme mantığı
            $spreadsheet = IOFactory::load($fileTmpPath);
            $sheet = $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray();

            // Find header row
            $headerRowIndex = null;
            $colMap = [];
            foreach ($rows as $index => $row) {
                $rowStr = implode(' ', array_map('strval', $row));
                if (mb_stripos($rowStr, 'Ekip', 0, 'UTF-8') !== false || mb_stripos($rowStr, 'Personel', 0, 'UTF-8') !== false || mb_stripos($rowStr, 'Tutanak', 0, 'UTF-8') !== false || mb_stripos($rowStr, 'İlçe', 0, 'UTF-8') !== false || mb_stripos($rowStr, 'Ilce', 0, 'UTF-8') !== false) {
                    $headerRowIndex = $index;
                    foreach ($row as $colIndex => $cellValue) {
                        $cellValue = trim($cellValue);
                        if (mb_stripos($cellValue, 'Ekip', 0, 'UTF-8') !== false)
                            $colMap['ekip'] = $colIndex;
                        elseif (mb_stripos($cellValue, 'Sayı', 0, 'UTF-8') !== false || mb_stripos($cellValue, 'Sayi', 0, 'UTF-8') !== false)
                            $colMap['sayi'] = $colIndex;
                        elseif (mb_stripos($cellValue, 'Açıklama', 0, 'UTF-8') !== false || mb_stripos($cellValue, 'Aciklama', 0, 'UTF-8') !== false)
                            $colMap['aciklama'] = $colIndex;
                        elseif (mb_stripos($cellValue, 'İlçe', 0, 'UTF-8') !== false || mb_stripos($cellValue, 'Ilce', 0, 'UTF-8') !== false)
                            $colMap['ilce'] = $colIndex;
                        elseif (mb_stripos($cellValue, 'Tür', 0, 'UTF-8') !== false || mb_stripos($cellValue, 'Tur', 0, 'UTF-8') !== false)
                            $colMap['tur'] = $colIndex;
                        elseif (mb_stripos($cellValue, 'Tutanak No', 0, 'UTF-8') !== false || mb_stripos($cellValue, 'TutanakNo', 0, 'UTF-8') !== false)
                            $colMap['tutanak_no'] = $colIndex;
                        elseif (mb_stripos($cellValue, 'Abone', 0, 'UTF-8') !== false || mb_stripos($cellValue, 'Müşteri', 0, 'UTF-8') !== false)
                            $colMap['abone_adi'] = $colIndex;
                        elseif (mb_stripos($cellValue, 'Sayaç No', 0, 'UTF-8') !== false || mb_stripos($cellValue, 'SayacNo', 0, 'UTF-8') !== false || mb_stripos($cellValue, 'Seri No', 0, 'UTF-8') !== false)
                            $colMap['sayac_no'] = $colIndex;
                        elseif (mb_stripos($cellValue, 'Endeks', 0, 'UTF-8') !== false)
                            $colMap['endeks'] = $colIndex;
                    }
                    break;
                }
            }

            if ($headerRowIndex === null) {
                throw new Exception("Excel formatı geçersiz. Başlık satırı (Ekip, Sayı...) bulunamadı.");
            }

            $insertedCount = 0;
            $skippedCount = 0;
            $unmatchedRows = [];

            for ($i = $headerRowIndex + 1; $i < count($rows); $i++) {
                $row = $rows[$i];
                $excelRowNum = $i + 1;
                $ekipStr = isset($colMap['ekip']) ? trim($row[$colMap['ekip']]) : '';
                $sayi = isset($colMap['sayi']) ? (int) trim($row[$colMap['sayi']]) : 1;
                $aciklama = isset($colMap['aciklama']) ? trim($row[$colMap['aciklama']]) : '';
                $ilce = isset($colMap['ilce']) ? trim($row[$colMap['ilce']]) : '';
                $tur = isset($colMap['tur']) ? trim($row[$colMap['tur']]) : 'Kaçak';
                $tutanak_no = isset($colMap['tutanak_no']) ? trim($row[$colMap['tutanak_no']]) : '';
                $abone_adi = isset($colMap['abone_adi']) ? trim($row[$colMap['abone_adi']]) : '';
                $sayac_no = isset($colMap['sayac_no']) ? trim($row[$colMap['sayac_no']]) : '';
                $endeks = isset($colMap['endeks']) ? trim($row[$colMap['endeks']]) : '';

                if (empty($ekipStr))
                    continue;

                $personelIds = [];
                $unmatchedInRow = [];
                $isimler = array_map('trim', preg_split('/[,-]/', $ekipStr));

                foreach ($isimler as $isim) {
                    if (empty($isim))
                        continue;
                    $stmtPers = $Puantaj->db->prepare("SELECT id FROM personel WHERE adi_soyadi = ? AND silinme_tarihi IS NULL LIMIT 1");
                    $stmtPers->execute([$isim]);
                    $persId = $stmtPers->fetchColumn();
                    if ($persId) {
                        $personelIds[] = $persId;
                    } else {
                        $unmatchedInRow[] = $isim;
                    }
                }

                if (!empty($unmatchedInRow)) {
                    $unmatchedRows[] = [
                        'satir' => $excelRowNum,
                        'ekip' => $ekipStr,
                        'eslesmeyen' => $unmatchedInRow
                    ];
                    $skippedCount++;
                    continue;
                }

                $personelIdsStr = implode(',', $personelIds);
                $islemId = md5($uploadDate . '|' . $ekipStr . '|' . $ilce . '|' . $tur . '|' . $tutanak_no . '|' . $abone_adi . '|' . $sayac_no . '|' . $endeks . '|' . $sayi . '|' . $aciklama);

                $exists = $Puantaj->db->prepare("SELECT COUNT(*) FROM kacak_kontrol WHERE islem_id = ? AND silinme_tarihi IS NULL");
                $exists->execute([$islemId]);
                if ($exists->fetchColumn() > 0) {
                    $skippedCount++;
                    $unmatchedRows[] = [
                        'satir' => $excelRowNum,
                        'ekip' => $ekipStr,
                        'neden' => 'Bu kayıt daha önce yüklenmiş (duplicate)'
                    ];
                    continue;
                }

                $stmt = $Puantaj->db->prepare("INSERT INTO kacak_kontrol (firma_id, personel_ids, tarih, ekip_adi, ilce, tur, tutanak_no, abone_adi, sayac_no, endeks, sayi, aciklama, islem_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $result = $stmt->execute([$firmaId, $personelIdsStr, $uploadDate, $ekipStr, $ilce, $tur, $tutanak_no, $abone_adi, $sayac_no, $endeks, $sayi, $aciklama, $islemId]);
                if ($result)
                    $insertedCount++;
            }

            $response['status'] = 'success';
            $response['inserted_count'] = $insertedCount;
            $response['skipped_count'] = $skippedCount;

            $skippedRows = [];
            foreach ($unmatchedRows as $ur) {
                if (isset($ur['eslesmeyen'])) {
                    $skippedRows[] = [
                        'satir' => $ur['satir'],
                        'ekip' => $ur['ekip'],
                        'neden' => 'Personel eşleşmedi: ' . implode(', ', $ur['eslesmeyen'])
                    ];
                } else {
                    $skippedRows[] = $ur;
                }
            }
            $response['skipped_rows'] = $skippedRows;

            $message = "$insertedCount kayıt eklendi.";
            if ($skippedCount > 0) {
                $message .= " $skippedCount kayıt atlandı.";
            }
            $response['message'] = $message;

            $SystemLog = new SystemLogModel();
            $userId = $_SESSION['user_id'] ?? 0;
            $SystemLog->logAction($userId, 'Kaçak Kontrol Yükleme', "Excel'den $insertedCount adet kaçak kontrol kaydı yüklendi.", SystemLogModel::LEVEL_IMPORTANT);
        }

    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    }
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'kacak-sil') {
    $id = $_POST['id'] ?? 0;
    $Puantaj = new PuantajModel();
    $stmt = $Puantaj->db->prepare("UPDATE kacak_kontrol SET silinme_tarihi = NOW() WHERE id = ?");
    $result = $stmt->execute([$id]);
    echo json_encode(['status' => $result ? 'success' : 'error']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'kacak-hucre-sil') {
    $tarih = $_POST['tarih'] ?? '';
    $personelIds = $_POST['personel_ids'] ?? '';
    $ekipAdi = $_POST['ekip_adi'] ?? '';
    $firmaId = $_SESSION['firma_id'] ?? 0;

    if (empty($tarih) || (empty($personelIds) && empty($ekipAdi))) {
        echo json_encode(['status' => 'error', 'message' => 'Eksik parametre.']);
        exit;
    }

    $Puantaj = new PuantajModel();
    // Hem ekip_adi hem de personel_ids üzerinden silme yapalım (Daha güvenli eşleşme için)
    // Rapor hücresi ekip_adi üzerinden gruplandığı için ekip_adi eşleşmesi esastır.
    $stmt = $Puantaj->db->prepare("UPDATE kacak_kontrol SET silinme_tarihi = NOW() WHERE firma_id = ? AND tarih = ? AND (ekip_adi = ? OR personel_ids = ?) AND silinme_tarihi IS NULL");
    $result = $stmt->execute([$firmaId, $tarih, $ekipAdi, $personelIds]);

    echo json_encode(['status' => $result ? 'success' : 'error', 'message' => $result ? 'Başarıyla silindi.' : 'Silme hatası.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'endeks-sil') {
    $id = $_POST['id'] ?? 0;
    $EndeksOkuma = new EndeksOkumaModel();
    $stmt = $EndeksOkuma->db->prepare("UPDATE endeks_okuma SET silinme_tarihi = NOW() WHERE id = ?");
    $result = $stmt->execute([$id]);
    echo json_encode(['status' => $result ? 'success' : 'error']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'puantaj-sil') {
    $id = $_POST['id'] ?? 0;
    $Puantaj = new PuantajModel();
    $stmt = $Puantaj->db->prepare("UPDATE yapilan_isler SET silinme_tarihi = NOW() WHERE id = ?");
    $result = $stmt->execute([$id]);
    echo json_encode(['status' => $result ? 'success' : 'error']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'kacak-kaydet') {
    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];
    try {
        $id = $_POST['id'] ?? 0;
        $tarih = $_POST['tarih'] ?? date('Y-m-d');
        $personelIdsArr = $_POST['kacak_personel_ids'] ?? [];
        $sayi = $_POST['sayi'] ?? 0;
        $aciklama = $_POST['aciklama'] ?? '';
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $passedEkipAdi = $_POST['ekip_adi'] ?? '';

        $dbTarih = \App\Helper\Date::convertExcelDate($tarih, 'Y-m-d') ?: $tarih;

        // personel_ids'i virgülle ayrılmış string yap
        $personelIdsStr = is_array($personelIdsArr) ? implode(',', $personelIdsArr) : $personelIdsArr;

        $ekipAdi = '';
        if (!empty($personelIdsArr) && is_array($personelIdsArr)) {
            $Personel = new PersonelModel();
            $isimler = [];
            foreach ($personelIdsArr as $pId) {
                $p = $Personel->find($pId);
                if ($p) {
                    $isimler[] = $p->adi_soyadi;
                }
            }
            if (!empty($isimler)) {
                $ekipAdi = implode(', ', $isimler);
            }
        }
        if (empty($ekipAdi)) {
            $ekipAdi = $passedEkipAdi;
        }

        $ilceArr = $_POST['ilce'] ?? [];
        $turArr = $_POST['tur'] ?? [];
        $tutanakNoArr = $_POST['tutanak_no'] ?? [];
        $aboneAdiArr = $_POST['abone_adi'] ?? [];
        $sayacNoArr = $_POST['sayac_no'] ?? [];
        $endeksArr = $_POST['endeks'] ?? [];
        $sayiArr = $_POST['sayi'] ?? [];
        $aciklamaArr = $_POST['aciklama'] ?? [];

        if ($id > 0) {
            // Explicit update or found existing - single row mode
            $ilce = is_array($ilceArr) ? ($ilceArr[0] ?? null) : $ilceArr;
            $tur = is_array($turArr) ? ($turArr[0] ?? 'Kaçak') : $turArr;
            $tutanak_no = is_array($tutanakNoArr) ? ($tutanakNoArr[0] ?? null) : $tutanakNoArr;
            $abone_adi = is_array($aboneAdiArr) ? ($aboneAdiArr[0] ?? null) : $aboneAdiArr;
            $sayac_no = is_array($sayacNoArr) ? ($sayacNoArr[0] ?? null) : $sayacNoArr;
            $endeks = is_array($endeksArr) ? ($endeksArr[0] ?? null) : $endeksArr;
            $sayi = is_array($sayiArr) ? ($sayiArr[0] ?? 0) : $sayiArr;
            $aciklama = is_array($aciklamaArr) ? ($aciklamaArr[0] ?? '') : $aciklamaArr;

            $stmt = $Puantaj->db->prepare("UPDATE kacak_kontrol SET tarih = ?, personel_ids = ?, ekip_adi = ?, ilce = ?, tur = ?, tutanak_no = ?, abone_adi = ?, sayac_no = ?, endeks = ?, sayi = ?, aciklama = ? WHERE id = ?");
            $result = $stmt->execute([$dbTarih, $personelIdsStr, $ekipAdi, $ilce, $tur, $tutanak_no, $abone_adi, $sayac_no, $endeks, $sayi, $aciklama, $id]);
            
            $userId = $_SESSION['user_id'] ?? 0;
            $SystemLog = new SystemLogModel();
            $SystemLog->logAction($userId, 'Kaçak Kontrol Kaydı Güncellendi', "ID: $id, Tarih: $dbTarih, Ekip: $ekipAdi", SystemLogModel::LEVEL_INFO);
        } else {
            // Insert new records / Update cell - support multiple rows from repeater
            $result = true;
            $Puantaj->db->beginTransaction();
            try {
                // Hücre/Ekip güncellemesi: Eski aktif kayıtların çiftlenmesini (iki katına çıkmasını) önlemek için önce soft-delete yap
                if (!empty($dbTarih) && (!empty($ekipAdi) || !empty($personelIdsStr))) {
                    $stmtDel = $Puantaj->db->prepare("UPDATE kacak_kontrol SET silinme_tarihi = NOW() WHERE firma_id = ? AND tarih = ? AND ((ekip_adi = ? AND ekip_adi != '') OR (personel_ids = ? AND personel_ids != '')) AND silinme_tarihi IS NULL");
                    $stmtDel->execute([$firmaId, $dbTarih, $ekipAdi, $personelIdsStr]);
                }

                if (is_array($ilceArr) && count($ilceArr) > 0) {
                    for ($k = 0; $k < count($ilceArr); $k++) {
                        $ilce = $ilceArr[$k] ?? null;
                        $tur = $turArr[$k] ?? 'Kaçak';
                        $tutanak_no = $tutanakNoArr[$k] ?? null;
                        $abone_adi = $aboneAdiArr[$k] ?? null;
                        $sayac_no = $sayacNoArr[$k] ?? null;
                        $endeks = $endeksArr[$k] ?? null;
                        $sayi = (int) ($sayiArr[$k] ?? 0);
                        $aciklama = $aciklamaArr[$k] ?? '';

                        if (empty($ilce) || $sayi <= 0) {
                            continue; // Skip invalid rows
                        }

                        $islemId = md5($dbTarih . '|' . $personelIdsStr . '|' . $ilce . '|' . $tur . '|' . $tutanak_no . '|' . $abone_adi . '|' . $sayac_no . '|' . $endeks . '|' . $sayi . '|' . $aciklama . '|' . microtime() . '|' . $k);
                        $stmt = $Puantaj->db->prepare("INSERT INTO kacak_kontrol (firma_id, personel_ids, tarih, ekip_adi, ilce, tur, tutanak_no, abone_adi, sayac_no, endeks, sayi, aciklama, islem_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$firmaId, $personelIdsStr, $dbTarih, $ekipAdi, $ilce, $tur, $tutanak_no, $abone_adi, $sayac_no, $endeks, $sayi, $aciklama, $islemId]);
                    }
                }
                $Puantaj->db->commit();

                $userId = $_SESSION['user_id'] ?? 0;
                $SystemLog = new SystemLogModel();
                $SystemLog->logAction($userId, 'Kaçak Kontrol Hücre Kaydı Kaydedildi', "Tarih: $dbTarih, Ekip: $ekipAdi, Personel: $personelIdsStr", SystemLogModel::LEVEL_INFO);
            } catch (Exception $e) {
                $Puantaj->db->rollBack();
                throw $e;
            }
        }
        $response = ['status' => $result ? 'success' : 'error'];
    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    }
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get-kacak-cell-records') {
    $tarih = $_GET['tarih'] ?? '';
    $ekipAdi = $_GET['ekip_adi'] ?? '';
    $personelIds = $_GET['personel_ids'] ?? '';
    $firmaId = $_SESSION['firma_id'] ?? 0;

    $dbTarih = \App\Helper\Date::convertExcelDate($tarih, 'Y-m-d') ?: $tarih;

    $Puantaj = new PuantajModel();
    $stmt = $Puantaj->db->prepare("SELECT * FROM kacak_kontrol WHERE firma_id = ? AND tarih = ? AND (ekip_adi = ? OR personel_ids = ?) AND silinme_tarihi IS NULL");
    $stmt->execute([$firmaId, $dbTarih, $ekipAdi, $personelIds]);
    $records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode($records);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get-kacak-record') {
    $id = $_GET['id'] ?? 0;
    $stmt = $Puantaj->db->prepare("SELECT * FROM kacak_kontrol WHERE id = ?");
    $stmt->execute([$id]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($record) {
        $record['tarih_formatted'] = \App\Helper\Date::dmY($record['tarih']);
        // personel_ids'i array olarak döndür
        $record['personel_ids_array'] = !empty($record['personel_ids'])
            ? array_map('intval', explode(',', $record['personel_ids']))
            : [];
    }
    echo json_encode($record);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get-kacak-teams') {
    $teams = $Puantaj->getKacakTeams();
    echo json_encode($teams);
    exit;
}

// Server-side DataTable için Endeks Okuma verileri
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'endeks-datatable') {
    header('Content-Type: application/json');

    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';
    $ekipKodu = $_GET['ekip_kodu'] ?? '';
    $region = $_GET['region'] ?? '';
    $defter = $_GET['defter'] ?? '';
    $mahalle = $_GET['mahalle'] ?? '';

    $EndeksOkuma = new \App\Model\EndeksOkumaModel();
    $result = $EndeksOkuma->getDataTable($_GET, $startDate, $endDate, $ekipKodu, $region, $defter, $mahalle);

    // Veriyi DataTable formatına dönüştür
    $formattedData = [];
    foreach ($result['data'] as $record) {
        $formattedData[] = [
            'tarih' => \App\Helper\Date::dmY($record->tarih),
            'defter' => $record->defter ?? '-',
            'mahalle' => $record->defter_mahalle ?? '-',
            'bolge' => $record->bolge,
            'ekip_no' => $record->ekip_kodu_adi ?: ($record->ekip_kodu_id ?: '-'),
            'personel_adi' => $record->personel_adi ?: '<span class="text-muted">' . htmlspecialchars($record->kullanici_adi) . '</span>',
            'okunan_abone_sayisi' => $record->okunan_abone_sayisi,
            'sayac_durum' => $record->sayac_durum ?? '-',
            'abone_no' => $record->abone_no ?? '-',
            'is_emri_no' => $record->is_emri_no ?? '-',
            'sarfiyat' => number_format($record->sarfiyat, 2, ',', '.'),
            'ort_sarfiyat_gunluk' => number_format($record->ort_sarfiyat_gunluk, 2, ',', '.'),
            'tahakkuk' => number_format($record->tahakkuk, 2, ',', '.'),
            'ort_tahakkuk_gunluk' => number_format($record->ort_tahakkuk_gunluk, 2, ',', '.'),
            'okunan_gun_sayisi' => $record->okunan_gun_sayisi,
            'ort_okunan_abone_sayisi_gunluk' => number_format($record->ort_okunan_abone_sayisi_gunluk, 2, ',', '.'),
            'okuma_performansi' => '%' . number_format($record->okuma_performansi, 2, ',', '.'),
            'id' => $record->id
        ];
    }

    $riskyPersonnel = [];
    try {
        $riskyPersonnel = $EndeksOkuma->getRiskyPersonnel($startDate, $endDate, $region, $defter);
    } catch (\Exception $e) {
        // Hata durumunda boş dizi dön, ana tabloyu bozma
    }

    echo json_encode([
        'draw' => $result['draw'],
        'recordsTotal' => $result['recordsTotal'],
        'recordsFiltered' => $result['recordsFiltered'],
        'data' => $formattedData,
        'summary' => $result['summary'] ?? [],
        'risky_personnel' => $riskyPersonnel
    ]);
    exit;
}

// Server-side DataTable için Puantaj (Kesme/Açma) verileri
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'puantaj-datatable') {
    header('Content-Type: application/json');

    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';
    $ekipKodu = $_GET['ekip_kodu'] ?? '';
    $workType = $_GET['work_type'] ?? '';
    $workResult = $_GET['work_result'] ?? '';
    $sorguTuru = $_GET['sorgu_turu'] ?? '';
    $region = $_GET['region'] ?? '';
    $defter = $_GET['defter'] ?? '';

    $Puantaj = new PuantajModel();
    $result = $Puantaj->getDataTable($_GET, $startDate, $endDate, $ekipKodu, $workType, $workResult, $sorguTuru, $region, $defter);

    // Veriyi DataTable formatına dönüştür
    $formattedData = [];
    foreach ($result['data'] as $record) {
        $formattedData[] = [
            'tarih' => \App\Helper\Date::dmY($record->tarih),
            'ekip_kodu' => $record->ekip_kodu_adi ?? ($record->ekip_kodu ?? '-'),
            'personel_adi' => $record->personel_adi ?: '<span class="text-muted">' . htmlspecialchars($record->ekip_kodu ?? '') . '</span>',
            'is_emri_tipi' => $record->is_emri_tipi ?? '',
            'is_emri_sonucu' => $record->is_emri_sonucu ?? '',
            'abone_no' => $record->abone_no ?? '-',
            'is_emri_no' => $record->is_emri_no ?? '-',
            'sonuclanmis' => $record->sonuclanmis ?? 0,
            'acik_olanlar' => $record->acik_olanlar ?? 0,
            'id' => $record->id
        ];
    }

    echo json_encode([
        'draw' => $result['draw'],
        'recordsTotal' => $result['recordsTotal'],
        'recordsFiltered' => $result['recordsFiltered'],
        'data' => $formattedData,
        'summary' => $result['summary'] ?? []
    ]);
    exit;
}

// Server-side DataTable için Sayaç Değişim verileri
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'sayac-degisim-datatable') {
    header('Content-Type: application/json');

    try {
        $startDate = $_GET['start_date'] ?? '';
        $endDate = $_GET['end_date'] ?? '';
        $ekipKodu = $_GET['ekip_kodu'] ?? '';
        $region = $_GET['region'] ?? '';

        $SayacDegisim = new SayacDegisimModel();
        $result = $SayacDegisim->getDataTable($_GET, $startDate, $endDate, $ekipKodu, $region);

        // Veriyi DataTable formatına dönüştür
        $formattedData = [];
        foreach ($result['data'] as $record) {
            $zimmetBadgeClass = '';
            if (!empty($record->takilan_sayacno)) {
                if ($record->zimmet_dusuldu == 1) {
                    $zimmetBadgeClass = 'bg-success';
                } else {
                    $zimmetBadgeClass = 'bg-danger';
                }
            }

            $takilanSayacNoHtml = $record->takilan_sayacno ?? '-';
            if ($zimmetBadgeClass && $takilanSayacNoHtml != '-') {
                $takilanSayacNoHtml = '<span class="badge ' . $zimmetBadgeClass . '">' . htmlspecialchars($record->takilan_sayacno) . '</span>';
            }

            $formattedData[] = [
                'kayit_tarihi' => $record->kayit_tarihi ? date('d.m.Y H:i', strtotime($record->kayit_tarihi)) : '-',
                'ekip' => $record->ekip ?? '-',
                'personel_adi' => $record->personel_adi ?: '<span class="text-muted">' . htmlspecialchars($record->ekip ?? '') . '</span>',
                'bolge' => $record->bolge ?? '-',
                'isemri_sebep' => $record->isemri_sebep ?? '-',
                'isemri_sonucu' => $record->isemri_sonucu ?? '-',
                'abone_no' => $record->abone_no ?? '-',
                'takilan_sayacno' => $takilanSayacNoHtml,
                'id' => $record->id,
                'zimmet_dusuldu' => $record->zimmet_dusuldu ?? 0
            ];
        }

        echo json_encode([
            'draw' => $result['draw'],
            'recordsTotal' => $result['recordsTotal'],
            'recordsFiltered' => $result['recordsFiltered'],
            'data' => $formattedData,
            'summary' => $result['summary'] ?? []
        ]);
    } catch (Exception $e) {
        echo json_encode([
            'draw' => isset($_GET['draw']) ? intval($_GET['draw']) : 0,
            'recordsTotal' => 0,
            'recordsFiltered' => 0,
            'data' => [],
            'error' => $e->getMessage()
        ]);
    }
    exit;
}

// Server-side DataTable için Mühürleme verileri (yapilan_isler'den is_emri_tipi = MÜHÜRLEME olanlar)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'muhurleme-datatable') {
    header('Content-Type: application/json');

    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';
    $ekipKodu = $_GET['ekip_kodu'] ?? '';
    $region = $_GET['region'] ?? '';
    $defter = $_GET['defter'] ?? '';

    $Puantaj = new PuantajModel();

    // Mühürleme is_emri_tipi'lerini al
    $Tanimlamalar = new TanimlamalarModel();
    $muhurlemeTypes = $Tanimlamalar->getIsTurleriByRaporTuru('muhurleme');
    $muhurlemeTypeNames = [];
    if (is_iterable($muhurlemeTypes)) {
        foreach ($muhurlemeTypes as $mt) {
            $muhurlemeTypeNames[] = $mt->tur_adi;
        }
    }
    // Fallback: Eğer tanımlama yoksa MÜHÜRLEME kelimesini ara
    if (empty($muhurlemeTypeNames)) {
        $muhurlemeTypeNames = ['MÜHÜRLEME'];
    }
    // Tek bir iş tipi olarak birleştir (ilk bulunan)
    $workTypeFilter = !empty($muhurlemeTypeNames) ? $muhurlemeTypeNames[0] : 'MÜHÜRLEME';

    $result = $Puantaj->getDataTable($_GET, $startDate, $endDate, $ekipKodu, '', '', 'MUHURLEME', $region, $defter);

    // Veriyi DataTable formatına dönüştür
    $formattedData = [];
    foreach ($result['data'] as $record) {
        $formattedData[] = [
            'tarih' => \App\Helper\Date::dmY($record->tarih),
            'ekip_kodu' => $record->ekip_kodu_adi ?? ($record->ekip_kodu ?? '-'),
            'personel_adi' => $record->personel_adi ?: '<span class="text-muted">' . htmlspecialchars($record->ekip_kodu ?? '') . '</span>',
            'is_emri_tipi' => $record->is_emri_tipi ?? '',
            'is_emri_sonucu' => $record->is_emri_sonucu ?? '',
            'sonuclanmis' => $record->sonuclanmis ?? 0,
            'acik_olanlar' => $record->acik_olanlar ?? 0,
            'id' => $record->id
        ];
    }

    echo json_encode([
        'draw' => $result['draw'],
        'recordsTotal' => $result['recordsTotal'],
        'recordsFiltered' => $result['recordsFiltered'],
        'data' => $formattedData,
        'summary' => $result['summary'] ?? []
    ]);
    exit;
}

// Global unique value fetch for DataTable column filters
if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true) && isset($_REQUEST['action']) && $_REQUEST['action'] === 'get-unique-values') {
    header('Content-Type: application/json');
    $column = $_REQUEST['column'] ?? '';
    
    $Puantaj = new PuantajModel();
    $EndeksOkuma = new \App\Model\EndeksOkumaModel();
    $data = [];
    
    if ($column === 'is_emri_tipi' || $column === 'is_emri_sonucu') {
        $reportType = $_REQUEST['sorgu_turu'] ?? '';
        if ($reportType !== '') {
            // Filtre seçenekleri tabloyla aynı merkezi rapor-sekmesi kuralından gelir.
            // Böylece Sayaç/Mühürleme türleri Kesme/Açma filtresine karışmaz.
            $data = $Puantaj->getReportFilterValues(
                $column,
                $reportType,
                $_REQUEST['start_date'] ?? null,
                $_REQUEST['end_date'] ?? null,
                $_REQUEST['ekip_kodu'] ?? null,
                $_REQUEST['region'] ?? ''
            );
        } elseif ($column === 'is_emri_tipi') {
            $data = $Puantaj->getWorkTypes();
        } else {
            $data = $Puantaj->getWorkResults();
        }
    } elseif ($column === 'defter' || $column === 'bolge' || $column === 'sayac_durum' || $column === 'mahalle') {
        if ($column === 'defter') {
            $data = $EndeksOkuma->getDistinctDefters();
        } elseif ($column === 'bolge') {
            $data = $EndeksOkuma->getDistinctBolges();
        } elseif ($column === 'mahalle') {
            $data = $EndeksOkuma->getDistinctMahalles();
        } else {
            $data = $EndeksOkuma->getDistinctSayacDurums();
        }
    } elseif (($_REQUEST['source_action'] ?? '') === 'endeks-datatable' && in_array($column, ['ekip_no', 'personel_adi', 'abone_no', 'is_emri_no'], true)) {
        $data = $EndeksOkuma->getDistinctTableValues($column, $_REQUEST['start_date'] ?? '', $_REQUEST['end_date'] ?? '');
    } else {
        // Generic fallback for other columns if needed
    }
    
    echo json_encode(['status' => 'success', 'data' => $data]);
    exit;
}

// Sayaç Değişim kaydı silme
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'sayac-degisim-sil') {
    $id = $_POST['id'] ?? 0;
    $SayacDegisim = new SayacDegisimModel();
    $stmt = $SayacDegisim->db->prepare("UPDATE sayac_degisim SET silinme_tarihi = NOW() WHERE id = ?");
    $result = $stmt->execute([$id]);
    echo json_encode(['status' => $result ? 'success' : 'error']);
    exit;
}

// Online Sayaç Değişim Sorgulama
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'online-sayac-degisim-sorgula') {
    ob_start();
    header('Content-Type: application/json; charset=utf-8');

    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];

    try {
        ini_set('memory_limit', '512M');
        $baslangicTarihiRaw = $_POST['baslangic_tarihi'] ?? date('Y-m-d');
        $bitisTarihiRaw = $_POST['bitis_tarihi'] ?? date('Y-m-d');

        $baslangicTarihi = \App\Helper\Date::convertExcelDate($baslangicTarihiRaw, 'Y-m-d') ?: date('Y-m-d');
        $bitisTarihi = \App\Helper\Date::convertExcelDate($bitisTarihiRaw, 'Y-m-d') ?: date('Y-m-d');

        // API dd/mm/yyyy format
        $baslangicTarihiAPI = \App\Helper\Date::convertExcelDate($baslangicTarihiRaw, 'd/m/Y') ?: date('d/m/Y');
        $bitisTarihiAPI = \App\Helper\Date::convertExcelDate($bitisTarihiRaw, 'd/m/Y') ?: date('d/m/Y');

        $firmaId = $_SESSION['firma_id'] ?? 0;
        $Settings = new \App\Model\SettingsModel();

        // ========== CONCURRENCY LOCK ==========
        $lockKey = 'lock_online_sayac_degisim_' . $firmaId;
        $activeLock = $Settings->getSettings($lockKey);
        $currentUserId = $_SESSION['user_id'] ?? 0;

        if (!empty($activeLock)) {
            $lockParts = explode('|', $activeLock);
            $lockTime = strtotime($lockParts[0]);
            $lockUserId = $lockParts[1] ?? 0;

            if ((time() - $lockTime) < 600) {
                if ($lockUserId == $currentUserId) {
                    throw new Exception("Şu anda devam eden bir sayaç değişim sorgulama işleminiz bulunuyor. Lütfen bekleyin.");
                } else {
                    throw new Exception("Şu anda başka bir kullanıcı tarafından sorgulama yapılıyor. Lütfen bekleyin.");
                }
            }
        }

        $Settings->upsertSetting($lockKey, date('Y-m-d H:i:s') . '|' . $currentUserId);
        // =======================================

        $SayacDegisimSvc = new SayacDegisimService();
        $SayacDegisimModel = new SayacDegisimModel();
        $apiData = [];

        // Ekip ve personel lookup
        $stmtAllEkip = $SayacDegisimModel->db->prepare("SELECT id, tur_adi, grup, birden_fazla_personel_kullanabilir FROM tanimlamalar WHERE grup = 'ekip_kodu' AND silinme_tarihi IS NULL");
        $stmtAllEkip->execute();
        $ekipKodlariByNo = [];
        $ekipKodlariByName = [];
        while ($ek = $stmtAllEkip->fetch(PDO::FETCH_ASSOC)) {
            $name = trim($ek['tur_adi']);
            $ekipKodlariByName[mb_strtolower($name, 'UTF-8')] = $ek['id'];
            $groupName = trim((string) ($ek['grup'] ?? ''));
            if ($groupName !== '') {
                $ekipKodlariByName[mb_strtolower($groupName, 'UTF-8')] = $ek['id'];
            }
            $teamNo = \App\Helper\EkipHelper::extractTeamNo(trim($groupName . ' ' . $name));
            if ($teamNo > 0) {
                $ekipKodlariByNo[$teamNo] = [
                    'id'    => $ek['id'],
                    'multi' => (int)($ek['birden_fazla_personel_kullanabilir'] ?? 0)
                ];
            }
        }

        $stmtAllPersonel = $SayacDegisimModel->db->prepare("SELECT id, adi_soyadi, ekip_no FROM personel WHERE silinme_tarihi IS NULL");
        $stmtAllPersonel->execute();
        $personelByName = [];
        $personelByEkip = [];
        while ($p = $stmtAllPersonel->fetch(PDO::FETCH_ASSOC)) {
            $name = trim($p['adi_soyadi']);
            $personelByName[mb_strtolower($name, 'UTF-8')] = $p;
            if (($p['ekip_no'] ?? 0) > 0) {
                $personelByEkip[$p['ekip_no']] = $p['id'];
            }
        }

        $stmtAllHist = $SayacDegisimModel->db->prepare("SELECT ekip_kodu_id, personel_id, baslangic_tarihi, bitis_tarihi FROM personel_ekip_gecmisi WHERE firma_id = ?");
        $stmtAllHist->execute([$firmaId]);
        $ekipGecmisi = [];
        while ($h = $stmtAllHist->fetch(PDO::FETCH_ASSOC)) {
            $ekipGecmisi[$h['ekip_kodu_id']][] = $h;
        }

        // SAYAÇ DEĞİŞİM İÇE AKTARMA KURALI:
        // API, Borçtan Kesme/Ödeme Yaptırıldı gibi farklı rapor sekmelerine ait
        // kayıtlar da döndürebilir. Yalnızca tanımlamalarda açıkça sokme_takma
        // sekmesine bağlı ve başka bir sekmeyle çakışmayan sonuçlar kaydedilir.
        // Bu kontrolü kaldırmayın; yanlış puantaj ve zimmet hareketini önler.
        $normalizeResultName = static function ($value) {
            $value = preg_replace('/[[:punct:]]+/u', '', trim((string) $value));
            $value = preg_replace('/\s+/u', ' ', $value);
            return mb_strtolower($value, 'UTF-8');
        };
        $stmtResultTabs = $SayacDegisimModel->db->prepare(
            "SELECT is_emri_sonucu, rapor_sekmesi
             FROM tanimlamalar
             WHERE firma_id = ?
             AND grup = 'is_turu'
             AND is_emri_sonucu IS NOT NULL
             AND is_emri_sonucu != ''
             AND silinme_tarihi IS NULL"
        );
        $stmtResultTabs->execute([$firmaId]);
        $resultTabs = [];
        while ($definition = $stmtResultTabs->fetch(PDO::FETCH_ASSOC)) {
            $resultKey = $normalizeResultName($definition['is_emri_sonucu']);
            $tab = mb_strtolower(trim((string) ($definition['rapor_sekmesi'] ?? '')), 'UTF-8');
            if ($tab !== '' && $tab !== '0') {
                $resultTabs[$resultKey][$tab] = true;
            }
        }
        $allowedMeterResults = [];
        foreach ($resultTabs as $resultKey => $tabs) {
            if (isset($tabs['sokme_takma']) && count($tabs) === 1) {
                $allowedMeterResults[$resultKey] = true;
            }
        }

        // API'den veri çek
        set_time_limit(300);
        $apiResponse = $SayacDegisimSvc->getData($baslangicTarihiAPI, $bitisTarihiAPI, 5000, 0);

        if (!($apiResponse['success'] ?? false)) {
            throw new Exception("API yanıtı başarısız: " . json_encode($apiResponse));
        }

        $apiData = $apiResponse['data']['data'] ?? [];

        // Mevcut kayıtları sil (tarih aralığına göre)
        $SayacDegisimModel->db->beginTransaction();

        $deleteStmt = $SayacDegisimModel->db->prepare("UPDATE sayac_degisim SET silinme_tarihi = NOW() WHERE firma_id = ? AND tarih BETWEEN ? AND ? AND silinme_tarihi IS NULL");
        $deleteStmt->execute([$firmaId, $baslangicTarihi, $bitisTarihi]);
        $silinenKayit = $deleteStmt->rowCount();

        $yeniKayit = 0;
        $atlanAnKayitlar = [];
        $mevcutHatalar = [];

        $insertBatch = [];
        $sharedTeamGroups = [];

        $appendInsertBatchRow = function (array $record, int $personelId, float $isSayisi, bool $applyZimmet) use (&$insertBatch, &$yeniKayit, $SayacDegisimModel, $firmaId) {
            $zimmetDusuldu = 0;
            $perPersonIslemId = $record['islem_id'] . '_' . $personelId;

            if ($applyZimmet && $personelId > 0 && $record['takilan_sayacno'] !== '') {
                $stmtCheck = $SayacDegisimModel->db->prepare("SELECT id FROM demirbas_hareketler WHERE islem_id = ? AND hareket_tipi IN ('sarf', 'iade') AND silinme_tarihi IS NULL LIMIT 1");
                $stmtCheck->execute([$perPersonIslemId]);

                if ($stmtCheck->fetchColumn()) {
                    $zimmetDusuldu = 1;
                } else {
                    $stmtZimmet = $SayacDegisimModel->db->prepare("
                        SELECT dz.id, d.kategori_id, d.demirbas_adi
                        FROM demirbas_zimmet dz
                        JOIN demirbas d ON d.id = dz.demirbas_id
                        WHERE dz.personel_id = ? 
                        AND d.seri_no = ? 
                        AND dz.silinme_tarihi IS NULL 
                        AND (dz.durum = 'teslim' OR dz.teslim_miktar > (SELECT COALESCE(SUM(miktar), 0) FROM demirbas_hareketler WHERE zimmet_id = dz.id AND hareket_tipi IN ('iade', 'sarf', 'kayip') AND silinme_tarihi IS NULL))
                        LIMIT 1
                    ");
                    $stmtZimmet->execute([$personelId, $record['takilan_sayacno']]);
                    $zimmetRow = $stmtZimmet->fetch(PDO::FETCH_ASSOC);
                    if ($zimmetRow && $zimmetRow['id']) {
                        try {
                            $zimmetId = $zimmetRow['id'];
                            $kategoriId = $zimmetRow['kategori_id'];
                            $ZimmetModel = new \App\Model\DemirbasZimmetModel();
                            $ZimmetModel->tuketimYap($zimmetId, ($record['kayit_tarihi'] ?: $record['tarih']), 1, "Sayaç değişimi otomatik tüketimi.\nİş Emri No: {$record['isemri_no']}\nAbone No: {$record['abone_no']}", $perPersonIslemId, $record['isemri_sonucu'], 'otomatik');

                            $yeniHurdaAdi = "Sökülen Hurda / Abone: " . $record['abone_no'];
                            $sqlHurdaInsert = $SayacDegisimModel->db->prepare("
                                INSERT INTO demirbas 
                                (firma_id, kategori_id, demirbas_adi, seri_no, miktar, kalan_miktar, durum, kayit_yapan, aciklama)
                                VALUES (?, ?, ?, ?, ?, ?, 'hurda', ?, ?)
                            ");
                            $sqlHurdaInsert->execute([$firmaId, $kategoriId, $yeniHurdaAdi, '-', 1, 1, $_SESSION['user_id'] ?? null, "Sayaç değişimi sonrası sökülen hurda (İş Emri: {$record['isemri_no']})"]);
                            $yeniHurdaId = $SayacDegisimModel->db->lastInsertId();

                            $ZimmetModel->zimmetVer([
                                'demirbas_id' => $yeniHurdaId,
                                'personel_id' => $personelId,
                                'teslim_tarihi' => ($record['kayit_tarihi'] ?: $record['tarih']),
                                'teslim_miktar' => 1,
                                'aciklama' => "Otomatik Hurda Sayaç Zimmeti.\nİş Emri No: {$record['isemri_no']}",
                                'islem_id' => $perPersonIslemId . "_hurda",
                                'is_emri_sonucu' => $record['isemri_sonucu'],
                                'kaynak' => 'otomatik'
                            ]);
                            $zimmetDusuldu = 1;
                        } catch (Exception $e) {
                            $zimmetDusuldu = 0;
                        }
                    }
                }
            }

            $insertBatch[] = [
                $perPersonIslemId,
                $firmaId,
                $personelId,
                $record['def_id'],
                $record['isemri_no'],
                $record['abone_no'],
                $record['isemri_sebep'],
                $record['ekip'],
                $record['memur'],
                $record['sonuclandiran_kullanici'],
                $record['bolge'],
                $record['isemri_sonucu'],
                $record['sonuc_aciklama'],
                $record['takilan_sayacno'],
                $record['kayit_tarihi'],
                $record['tarih'],
                $zimmetDusuldu,
                $isSayisi
            ];
            $yeniKayit++;
        };

        foreach ($apiData as $veri) {
            $isemriSebep = trim($veri['ISEMRI_SEBEP'] ?? '');
            $ekipStr = trim($veri['EKIP'] ?? '');
            $memur = trim($veri['MEMUR'] ?? '');
            $sonuclandiranKullanici = trim($veri['SONUCLANDIRAN_KULLANICI'] ?? '');
            $bolge = trim($veri['BOLGE'] ?? '');
            $kayitTarihiRaw = trim($veri['SONUC_TARIHI'] ?? '');
            $isemriNo = trim($veri['ISEMRI_NO'] ?? '');
            $aboneNo = trim($veri['ABONE_NO'] ?? '');
            $isemriSonucu = trim($veri['ISEMRI_SONUCU'] ?? '');
            $sonucAciklama = $veri['SONUC_ACIKLAMA'] ?? null;
            $takilanSayacNo = trim($veri['TAKILAN_SAYACNO'] ?? '');

            // Sonuç başka bir rapor sekmesine (ör. kesme) aitse sayaç değişim
            // tablosuna ve sayaç zimmet akışına kesinlikle dahil etme.
            if (!isset($allowedMeterResults[$normalizeResultName($isemriSonucu)])) {
                continue;
            }

            // Kayıt tarihini parse et
            $kayitTarihi = null;
            $tarih = null;
            if (!empty($kayitTarihiRaw)) {
                $dt = DateTime::createFromFormat('d/m/Y H:i:s', $kayitTarihiRaw);
                if ($dt) {
                    $kayitTarihi = $dt->format('Y-m-d H:i:s');
                    $tarih = $dt->format('Y-m-d');
                }
            }
            if (!$tarih) {
                $tarih = $baslangicTarihi;
            }

            // Unique ID
            $islemId = md5($isemriNo . '|' . $aboneNo . '|' . $takilanSayacNo . '|' . $ekipStr);

            // Ekip ve Personel bul (TÜM aktif personeller)
            $personelMatches = [];
            $defId = 0;
            $isMultiUser = 0;
            $ekipKoduStrClean = trim($ekipStr);
            $ekipKoduStrLower = mb_strtolower($ekipKoduStrClean, 'UTF-8');

            if (isset($personelByName[$ekipKoduStrLower])) {
                $pMatch = $personelByName[$ekipKoduStrLower];
                $defId = $pMatch['ekip_no'];
                $personelMatches[] = $pMatch['id'];
            } else {
                $teamNo = \App\Helper\EkipHelper::extractTeamNo($ekipKoduStrClean);
                if ($teamNo > 0) {
                    $defId = $ekipKodlariByNo[$teamNo]['id'] ?? 0;
                    $isMultiUser = $ekipKodlariByNo[$teamNo]['multi'] ?? 0;
                }
                if (!$defId && isset($ekipKodlariByName[$ekipKoduStrLower])) {
                    $defId = $ekipKodlariByName[$ekipKoduStrLower];
                }
                if ($defId > 0) {
                    if (isset($ekipGecmisi[$defId])) {
                        foreach ($ekipGecmisi[$defId] as $hist) {
                            if ($hist['baslangic_tarihi'] <= $tarih && ($hist['bitis_tarihi'] === null || $hist['bitis_tarihi'] >= $tarih)) {
                                $personelMatches[] = $hist['personel_id'];
                                if (!$isMultiUser) break;
                            }
                        }
                    }
                    if (empty($personelMatches) && isset($personelByEkip[$defId])) {
                        $personelMatches = $personelByEkip[$defId];
                    }
                }
            }

            $personelMatches = array_values(array_unique(array_map('intval', (array) $personelMatches)));
            sort($personelMatches);

            // Eşleşmeyen ekipler
            if (($defId === 0 || empty($personelMatches)) && !empty($ekipKoduStrClean)) {
                $uniqKey = "EKIP|" . $ekipKoduStrClean;
                if (!isset($mevcutHatalar[$uniqKey])) {
                    $atlanAnKayitlar[] = [
                        'ekip_kodu' => $ekipKoduStrClean,
                        'tarih' => $tarih
                    ];
                    $mevcutHatalar[$uniqKey] = true;
                }
                continue;
            }

            $record = [
                'islem_id' => $islemId,
                'def_id' => $defId,
                'isemri_no' => $isemriNo,
                'abone_no' => $aboneNo,
                'isemri_sebep' => $isemriSebep,
                'ekip' => $ekipStr,
                'memur' => $memur,
                'sonuclandiran_kullanici' => $sonuclandiranKullanici,
                'bolge' => $bolge,
                'isemri_sonucu' => $isemriSonucu,
                'sonuc_aciklama' => $sonucAciklama,
                'takilan_sayacno' => $takilanSayacNo,
                'kayit_tarihi' => $kayitTarihi,
                'tarih' => $tarih
            ];

            if ($isMultiUser && count($personelMatches) > 1) {
                $sharedKey = $defId . '|' . $tarih . '|' . implode(',', $personelMatches);
                if (!isset($sharedTeamGroups[$sharedKey])) {
                    $sharedTeamGroups[$sharedKey] = [
                        'personel_ids' => $personelMatches,
                        'records' => []
                    ];
                }
                $sharedTeamGroups[$sharedKey]['records'][] = $record;
                continue;
            }

            foreach ($personelMatches as $pId) {
                $appendInsertBatchRow($record, $pId, 1.0, true);
            }
        }

        foreach ($sharedTeamGroups as $sharedGroup) {
            $personelIds = $sharedGroup['personel_ids'];
            $personelSayisi = count($personelIds);

            if ($personelSayisi === 0) {
                continue;
            }

            $paylastirilmisIsSayisi = 1 / $personelSayisi;
            $roundRobinIndex = 0;

            foreach ($sharedGroup['records'] as $record) {
                $zimmetPersonelId = $personelIds[$roundRobinIndex % $personelSayisi];
                $roundRobinIndex++;

                foreach ($personelIds as $pId) {
                    $appendInsertBatchRow($record, $pId, $paylastirilmisIsSayisi, $pId === $zimmetPersonelId);
                }
            }
        }

        // Toplu kayıt
        if (!empty($insertBatch)) {
            $chunks = array_chunk($insertBatch, 500);
            foreach ($chunks as $chunk) {
                // Placeholder sayısını 18 yapıyoruz (is_sayisi eklendi)
                $placeholders = implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'));
                $sql = "INSERT INTO sayac_degisim (islem_id, firma_id, personel_id, ekip_kodu_id, isemri_no, abone_no, isemri_sebep, ekip, memur, sonuclandiran_kullanici, bolge, isemri_sonucu, sonuc_aciklama, takilan_sayacno, kayit_tarihi, tarih, zimmet_dusuldu, is_sayisi) 
                        VALUES $placeholders
                        ON DUPLICATE KEY UPDATE 
                            silinme_tarihi = NULL,
                            personel_id = VALUES(personel_id),
                            ekip_kodu_id = VALUES(ekip_kodu_id),
                            isemri_sebep = VALUES(isemri_sebep),
                            ekip = VALUES(ekip),
                            memur = VALUES(memur),
                            sonuclandiran_kullanici = VALUES(sonuclandiran_kullanici),
                            bolge = VALUES(bolge),
                            isemri_sonucu = VALUES(isemri_sonucu),
                            sonuc_aciklama = VALUES(sonuc_aciklama),
                            kayit_tarihi = VALUES(kayit_tarihi),
                            tarih = VALUES(tarih),
                            zimmet_dusuldu = VALUES(zimmet_dusuldu),
                            is_sayisi = VALUES(is_sayisi)";
                $stmt = $SayacDegisimModel->db->prepare($sql);
                $flatParams = [];
                foreach ($chunk as $row) {
                    $flatParams = array_merge($flatParams, $row);
                }
                $stmt->execute($flatParams);
            }
        }

        $SayacDegisimModel->db->commit();

        // Log
        $SystemLog = new SystemLogModel();
        $userId = $_SESSION['user_id'] ?? 0;
        $SystemLog->logAction($userId, 'Online Sayaç Değişim Sorgulama', "API Sorgu, Tarih: $baslangicTarihiAPI - $bitisTarihiAPI. $yeniKayit yeni kayıt, $silinenKayit eski kayıt silindi.", SystemLogModel::LEVEL_IMPORTANT);

        $response['status'] = 'success';
        $response['yeni_kayit'] = $yeniKayit;
        $response['silinen_kayit'] = $silinenKayit;
        $response['toplam_api_kayit'] = count($apiData);
        $response['atlanan_kayit'] = 0;
        $response['atlanAn_kayitlar'] = $atlanAnKayitlar;
        $response['message'] = "$yeniKayit kayıt başarıyla güncellendi.";
        invalidateDashboardOperationalStatsCache((int) $firmaId);

        unset($apiData);
        unset($insertBatch);

    } catch (Exception $e) {
        if (isset($SayacDegisimModel) && $SayacDegisimModel->db->inTransaction()) {
            $SayacDegisimModel->db->rollBack();
        }
        $response['message'] = $e->getMessage();
    } finally {
        if (isset($Settings) && isset($lockKey)) {
            $Settings->upsertSetting($lockKey, '');
        }
    }

    ob_end_clean();
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get-tab-content') {
    $tab = $_GET['tab'] ?? 'okuma';
    $startDate = $_GET['start_date'] ?? '';
    $endDate = $_GET['end_date'] ?? '';
    $ekipKodu = $_GET['ekip_kodu'] ?? '';
    $workType = $_GET['work_type'] ?? '';
    $workResult = $_GET['work_result'] ?? '';
    $region = $_GET['region'] ?? '';
    $defter = $_GET['defter'] ?? '';

    ob_start();
    // Convert dates for SQL
    $dbStartDate = \App\Helper\Date::convertExcelDate($startDate, 'Y-m-d') ?: $startDate;
    $dbEndDate = \App\Helper\Date::convertExcelDate($endDate, 'Y-m-d') ?: $endDate;

    $Puantaj = new PuantajModel();

    if ($tab === 'okuma') {
        $EndeksOkuma = new \App\Model\EndeksOkumaModel();
        $endeksRecords = $EndeksOkuma->getFiltered($dbStartDate, $dbEndDate, $ekipKodu, $region, $defter);
        foreach ($endeksRecords as $record): ?>
            <tr>
                <td><?= $record->bolge ?></td>
                <td><?= $record->personel_adi ?: '<span class="text-muted">' . $record->kullanici_adi . '</span>' ?></td>
                <td><?= number_format($record->sarfiyat, 2, ',', '.') ?></td>
                <td><?= number_format($record->ort_sarfiyat_gunluk, 2, ',', '.') ?></td>
                <td><?= number_format($record->tahakkuk, 2, ',', '.') ?></td>
                <td><?= number_format($record->ort_tahakkuk_gunluk, 2, ',', '.') ?></td>
                <td><?= $record->okunan_gun_sayisi ?></td>
                <td><?= $record->okunan_abone_sayisi ?></td>
                <td><?= number_format($record->ort_okunan_abone_sayisi_gunluk, 2, ',', '.') ?></td>
                <td>%<?= number_format($record->okuma_performansi, 2, ',', '.') ?></td>
                <td><?= \App\Helper\Date::dmY($record->tarih) ?></td>
                <td>
                    <button class="btn btn-sm btn-soft-danger delete-endeks" data-id="<?= $record->id ?>"><i
                            class="bx bx-trash"></i></button>
                </td>
            </tr>
        <?php endforeach;
    } elseif ($tab === 'kacak_kontrol') {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        // personel_ids artık virgülle ayrılmış ID'ler içerdiği için doğrudan ekip_adi gösteriliyor
        $sql = "SELECT k.* FROM kacak_kontrol k 
                LEFT JOIN tanimlamalar ek ON k.ekip_adi = ek.tur_adi AND ek.grup = 'ekip_kodu' AND ek.firma_id = k.firma_id
                WHERE k.tarih >= ? AND k.tarih < DATE_ADD(?, INTERVAL 1 DAY) AND k.silinme_tarihi IS NULL AND k.firma_id = ?";
        $params = [$dbStartDate, $dbEndDate, $firmaId];

        if (!empty($region)) {
            $sql .= " AND (k.ilce = ? OR ek.ekip_bolge = ?)";
            $params[] = $region;
            $params[] = $region;
        }

        // Personel filtresi - personel_ids içinde aranan ID veya ekip_adi var mı kontrol et
        if (!empty($ekipKodu)) {
            $sql .= " AND (FIND_IN_SET(?, k.personel_ids) OR k.ekip_adi = ?)";
            $params[] = $ekipKodu;
            $params[] = $ekipKodu;
        }

        $sql .= " ORDER BY k.tarih DESC, k.id DESC";
        $stmt = $Puantaj->db->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_OBJ);
        foreach ($records as $record): ?>
            <tr>
                <td data-order="<?= htmlspecialchars($record->tarih, ENT_QUOTES, 'UTF-8') ?>"><?= \App\Helper\Date::dmY($record->tarih) ?></td>
                <td><?= $record->ekip_adi ?: '<span class="text-muted">-</span>' ?></td>
                <td><?= htmlspecialchars($record->ilce ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                    <?php
                        $turVal = $record->tur ?? 'Kaçak';
                        $badgeCls = match($turVal) {
                            'Abonesiz' => 'bg-warning text-dark',
                            'Usülsüz' => 'bg-info',
                            'Pasif Abone' => 'bg-purple text-white',
                            default => 'bg-danger',
                        };
                        $styleAttr = $turVal === 'Pasif Abone' ? ' style="background-color:#6f42c1 !important;"' : '';
                    ?>
                    <span class="badge <?= $badgeCls ?>"<?= $styleAttr ?>><?= htmlspecialchars($turVal, ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td><?= htmlspecialchars($record->tutanak_no ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($record->abone_adi ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($record->sayac_no ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($record->endeks ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= $record->sayi ?></td>
                <td><?= htmlspecialchars($record->aciklama ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                <td>
                    <button class="btn btn-sm btn-soft-primary edit-kacak" data-id="<?= $record->id ?>"><i
                            class="bx bx-edit"></i></button>
                    <button class="btn btn-sm btn-soft-danger delete-kacak" data-id="<?= $record->id ?>"><i
                            class="bx bx-trash"></i></button>
                </td>
            </tr>
        <?php endforeach;
    } else {
        $records = $Puantaj->getFiltered($dbStartDate, $dbEndDate, $ekipKodu, $workType, $workResult, null, null, null, false, $region, $defter);
        foreach ($records as $record): ?>
            <tr>
                <td><?= $record->firma ?></td>
                <td><?= $record->is_emri_tipi ?></td>
                <td><?= $record->personel_adi ?: '<span class="text-muted">' . $record->ekip_kodu . '</span>' ?></td>
                <td><?= $record->is_emri_sonucu ?></td>
                <td><?= $record->sonuclanmis ?></td>
                <td><?= $record->acik_olanlar ?></td>
                <td><?= \App\Helper\Date::dmY($record->tarih) ?></td>
                <td>
                    <button class="btn btn-sm btn-soft-danger delete-puantaj" data-id="<?= $record->id ?>"><i
                            class="bx bx-trash"></i></button>
                </td>
            </tr>
        <?php endforeach;
    }
    $html = ob_get_clean();
    echo $html;
    exit;
}

// Manuel Düşüm Kaydet
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save-manuel-dusum') {
    $personelId = $_POST['personel_id'] ?? 0;
    $ekipKoduId = $_POST['ekip_kodu_id'] ?? 0;
    $dusumValue = (int) ($_POST['dusum_value'] ?? 0);
    $year = $_POST['year'] ?? date('Y');
    $month = $_POST['month'] ?? date('m');
    $tab = $_POST['tab'] ?? '';
    $firmaId = $_SESSION['firma_id'] ?? 0;

    if (!$ekipKoduId) {
        echo json_encode(['status' => 'error', 'message' => 'Ekip bulunamadı.']);
        exit;
    }

    $monthPadded = str_pad($month, 2, '0', STR_PAD_LEFT);
    $tarih = "$year-$monthPadded-01";
    $Puantaj = new \App\Model\PuantajModel();

    if ($tab === 'kacakkontrol') {
        $ekipAdi = $ekipKoduId;
        $islemId = md5("$tarih|$ekipAdi|MANUELDUSUM");

        if ($dusumValue <= 0) {
            $stmt = $Puantaj->db->prepare("UPDATE kacak_kontrol SET silinme_tarihi = NOW() WHERE islem_id = ?");
            $stmt->execute([$islemId]);
        } else {
            $sonuclanmis = -$dusumValue;
            $stmtCheck = $Puantaj->db->prepare("SELECT id FROM kacak_kontrol WHERE islem_id = ?");
            $stmtCheck->execute([$islemId]);
            $existing = $stmtCheck->fetchColumn();

            if ($existing) {
                $stmtUpdate = $Puantaj->db->prepare("UPDATE kacak_kontrol SET sayi = ?, silinme_tarihi = NULL WHERE id = ?");
                $stmtUpdate->execute([$sonuclanmis, $existing]);
            } else {
                $stmtInsert = $Puantaj->db->prepare("INSERT INTO kacak_kontrol (firma_id, personel_ids, ekip_adi, tarih, sayi, aciklama, islem_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmtInsert->execute([$firmaId, '0', $ekipAdi, $tarih, $sonuclanmis, 'Manuel Düşüm', $islemId]);
            }
        }
    } else {
        $Tanimlamalar = new \App\Model\TanimlamalarModel();

        $isEmriTipi = 'Manuel Düşüm';
        $isEmriSonucu = 'Manuel Düşüm';
        $existingTur = $Tanimlamalar->isEmriSonucu($isEmriTipi, $isEmriSonucu);
        $isEmriSonucuId = $existingTur ? $existingTur->id : 0;

        if (!$isEmriSonucuId) {
            $encryptedId = $Tanimlamalar->saveWithAttr([
                'firma_id' => $firmaId,
                'grup' => 'is_turu',
                'tur_adi' => $isEmriTipi,
                'is_emri_sonucu' => $isEmriSonucu,
                'aciklama' => "Kullanıcı tanımlı manuel düşüm"
            ]);
            $isEmriSonucuId = \App\Helper\Security::decrypt($encryptedId);
        }

        $islemId = md5("$tarih|$ekipKoduId|$personelId|MANUELDUSUM");

        if ($dusumValue <= 0) {
            $stmt = $Puantaj->db->prepare("UPDATE yapilan_isler SET silinme_tarihi = NOW() WHERE islem_id = ?");
            $stmt->execute([$islemId]);
        } else {
            $sonuclanmis = -$dusumValue;

            $stmtCheck = $Puantaj->db->prepare("SELECT id FROM yapilan_isler WHERE islem_id = ?");
            $stmtCheck->execute([$islemId]);
            $existing = $stmtCheck->fetchColumn();

            if ($existing) {
                $stmtUpdate = $Puantaj->db->prepare("UPDATE yapilan_isler SET sonuclanmis = ?, silinme_tarihi = NULL WHERE id = ?");
                $stmtUpdate->execute([$sonuclanmis, $existing]);
            } else {
                $stmtEkip = $Puantaj->db->prepare("SELECT tur_adi FROM tanimlamalar WHERE id = ?");
                $stmtEkip->execute([$ekipKoduId]);
                $ekipAdi = $stmtEkip->fetchColumn() ?: 'BİLİNMEYEN EKİP';

                $stmtInsert = $Puantaj->db->prepare("INSERT INTO yapilan_isler (islem_id, personel_id, ekip_kodu_id, firma_id, is_emri_sonucu_id, is_emri_tipi, ekip_kodu, is_emri_sonucu, sonuclanmis, acik_olanlar, tarih) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtInsert->execute([$islemId, $personelId, $ekipKoduId, $firmaId, $isEmriSonucuId, $isEmriTipi, $ekipAdi, $isEmriSonucu, $sonuclanmis, 0, $tarih]);
            }
        }
    }

    echo json_encode(['status' => 'success']);
    exit;
}

// Rapor Tablosunu Getir
if (isset($_GET["action"]) && in_array($_GET["action"], ['get-report-table', 'get-kacak-report-table'], true)) {
    require_once 'rapor-getir.php';
    exit;
}

// Mobil Kart Tablosunu Getir
if (isset($_GET["action"]) && $_GET["action"] == "get-mobile-report-cards") {
    require_once 'rapor-getir-mobil.php';
    exit;
}

// Mobil Personel Detaylarini Getir
if (isset($_GET["action"]) && $_GET["action"] == "get-mobile-personel-details") {
    require_once 'rapor-mobil-detay.php';
    exit;
}

// Mobil Personel Is Takibi Getir (Hepsi Bir Arada)
if (isset($_GET["action"]) && $_GET["action"] == "get-mobile-personel-is-takip") {
    require_once 'rapor-personel-is-takip.php';
    exit;
}

// Mobil Personel Is Takibi Ozet (Sekme Kontrolu Icin)
if (isset($_GET["action"]) && $_GET["action"] == "get-mobile-personel-is-takip-summary") {
    require_once 'rapor-personel-is-takip-summary.php';
    exit;
}

// Karşılaştırma Raporu Getir
if (isset($_GET["action"]) && $_GET["action"] == "get-comparison-report") {
    require_once 'karsilastirma-getir.php';
    exit;
}

// Online Puantaj (Kesme/Açma İşlemleri) Sorgulama
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'online-puantaj-sorgula') {
    ob_start();
    header('Content-Type: application/json; charset=utf-8');

    // Yalnızca firma_kodu 17 olanlar sorgulayabilir.
    if (($_SESSION["firma_kodu"] ?? 17) != 17) {
        echo json_encode(['status' => 'error', 'message' => 'API sorgulaması şu an sadece Firma Kodu 17 için desteklenmektedir. Diğer firmaların verileri şu an çekilemez.']);
        exit;
    }

    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];

    try {
        ini_set('memory_limit', '512M');
        $ilkFirma = $_POST['ilk_firma'] ?? ((new \App\Model\FirmaModel())->guncelFirmaKodu((int) ($_SESSION['firma_id'] ?? 0)));
        $sonFirma = $_POST['son_firma'] ?? ((new \App\Model\FirmaModel())->guncelFirmaKodu((int) ($_SESSION['firma_id'] ?? 0)));
        if (trim((string) $ilkFirma) === '' || trim((string) $sonFirma) === '') {
            echo json_encode(['status' => 'error', 'message' => 'Firma kodu boş. Lütfen İlk Firma ve Son Firma alanlarını doldurun veya firma kartına firma kodu girin.']);
            exit;
        }
        $baslangicTarihiRaw = $_POST['baslangic_tarihi'] ?? date('Y-m-d');
        $bitisTarihiRaw = $_POST['bitis_tarihi'] ?? date('Y-m-d');

        $baslangicTarihi = \App\Helper\Date::convertExcelDate($baslangicTarihiRaw, 'Y-m-d') ?: date('Y-m-d');
        $bitisTarihi = \App\Helper\Date::convertExcelDate($bitisTarihiRaw, 'Y-m-d') ?: date('Y-m-d');

        $firmaId = $_SESSION['firma_id'] ?? 0;
        $Settings = new \App\Model\SettingsModel();

        // ========== CONCURRENCY LOCK (ÇAKIŞMA ÖNLEME) ==========
        $lockKey = 'lock_online_puantaj_sorgula_' . $firmaId;
        $activeLock = $Settings->getSettings($lockKey);
        $currentUserId = $_SESSION['user_id'] ?? 0;

        if (!empty($activeLock)) {
            $lockParts = explode('|', $activeLock);
            $lockTime = strtotime($lockParts[0]);
            $lockUserId = $lockParts[1] ?? 0;

            // Eğer kilit 10 dakikadan eskiyse devam et
            if ((time() - $lockTime) < 600) {
                if ($lockUserId == $currentUserId) {
                    throw new Exception("Şu anda devam eden bir kesme/açma sorgulama işleminiz bulunuyor. Lütfen işlemin bitmesini bekleyin.");
                } else {
                    throw new Exception("Şu anda başka bir kullanıcı tarafından kesme/açma sorgulama işlemi yapılıyor. Lütfen işlemin bitmesini bekleyin.");
                }
            }
        }

        // Kilidi koy (Zaman ve Kullanıcı ID)
        $Settings->upsertSetting($lockKey, date('Y-m-d H:i:s') . '|' . $currentUserId);
        // ========================================================
        $activeTab = $_POST['active_tab'] ?? '';
        $resultsFilter = $_POST['results_filter'] ?? '';

        // Dinamik filtreleme: Eğer active_tab gelmişse ve results_filter boşsa, 
        // tanimlamalar tablosundan o tab'a ait ücretli iş türlerini çekelim.
        if (empty($resultsFilter) && !empty($activeTab)) {
            if (!isset($Tanimlamalar)) {
                $Tanimlamalar = new \App\Model\TanimlamalarModel();
            }
            // sokme_takma için bazen 'sokme' de kullanılıyor olabilir ama getIsTurleriByRaporTuru zaten handle ediyor
            $workTypes = $Tanimlamalar->getIsTurleriByRaporTuru($activeTab);

            // Eğer sokme_takma için sonuç dönmezse 'sokme' olarak da dene
            if (empty($workTypes) && $activeTab === 'sokme_takma') {
                $workTypes = $Tanimlamalar->getIsTurleriByRaporTuru('sokme');
            }

            if (!empty($workTypes) && is_iterable($workTypes)) {
                $filterNames = [];
                foreach ($workTypes as $wt) {
                    $filterNames[] = $wt->is_emri_sonucu;
                }
                $resultsFilter = implode(',', $filterNames);
            }
        }

        // Sayaçları ve dizileri başlat (Hata almamak için)
        $yeniKayit = 0;
        $guncellenenKayit = 0;
        $bosSonucSayisi = 0;
        $atlanAnKayitlar = [];
        $atlanAnListesi = [];
        $mevcutHatalar = []; // Eşleşmeyen ekipleri unique yapmak için
        $bosSonucSayisi = 0;
        $mevcutKayitlar = [];
        $eksikZimmetListesi = [];

        $KesmeAcmaSvc = new KesmeAcmaService();
        $apiData = [];

        $begin = new DateTime($baslangicTarihi);
        $end = new DateTime($bitisTarihi);
        $end->modify('+1 day');

        $interval = new DateInterval('P1D');
        $daterange = new DatePeriod($begin, $interval, $end);

        set_time_limit(600);

        foreach ($daterange as $date) {
            $currentDateAPI = $date->format('d/m/Y');
            $offset = 0;
            $limit = 500;
            $hasMore = true;

            while ($hasMore) {
                $apiResponse = $KesmeAcmaSvc->getData($currentDateAPI, $currentDateAPI, $ilkFirma, $sonFirma, $limit, $offset);
                if (!($apiResponse['success'] ?? false))
                    break;

                $batchData = $apiResponse['data']['data'] ?? [];
                if (empty($batchData)) {
                    $hasMore = false;
                } else {
                    foreach ($batchData as $item) {
                        $item['TARIH'] = $date->format('Y-m-d');
                        $apiData[] = $item;
                    }
                    if (count($batchData) < $limit) {
                        $hasMore = false;
                    } else {
                        $offset += $limit;
                    }
                }
                if ($offset >= 5000)
                    break;
            }
        }

        $Tanimlamalar = new \App\Model\TanimlamalarModel();
        $Puantaj = new \App\Model\PuantajModel();
        // $Zimmet dosyanın başında global olarak tanımlanmış (line 22)

        // 1. Ekip ve Personel lookup verilerini yükle
        $stmtAllEkip = $Puantaj->db->prepare("SELECT id, tur_adi, grup FROM tanimlamalar WHERE grup = 'ekip_kodu' AND silinme_tarihi IS NULL");
        $stmtAllEkip->execute();
        $ekipKodlariByNo = [];
        $ekipKodlariByName = [];
        while ($ek = $stmtAllEkip->fetch(PDO::FETCH_ASSOC)) {
            $name = trim($ek['tur_adi']);
            $ekipKodlariByName[mb_strtolower($name, 'UTF-8')] = $ek['id'];
            $groupName = trim((string) ($ek['grup'] ?? ''));
            if ($groupName !== '') {
                $ekipKodlariByName[mb_strtolower($groupName, 'UTF-8')] = $ek['id'];
            }
            $teamNo = \App\Helper\EkipHelper::extractTeamNo(trim($groupName . ' ' . $name));
            if ($teamNo > 0) {
                $ekipKodlariByNo[$teamNo] = $ek['id'];
            }
        }

        $stmtAllPersonel = $Puantaj->db->prepare("SELECT id, adi_soyadi, ekip_no FROM personel WHERE silinme_tarihi IS NULL");
        $stmtAllPersonel->execute();
        $personelByName = [];
        $personelByEkip = [];
        while ($p = $stmtAllPersonel->fetch(PDO::FETCH_ASSOC)) {
            $name = trim($p['adi_soyadi']);
            $personelByName[mb_strtolower($name, 'UTF-8')] = $p;
            if (($p['ekip_no'] ?? 0) > 0) {
                $personelByEkip[$p['ekip_no']] = $p['id'];
            }
        }

        $stmtAllHist = $Puantaj->db->prepare("SELECT ekip_kodu_id, personel_id, baslangic_tarihi, bitis_tarihi FROM personel_ekip_gecmisi WHERE firma_id = ?");
        $stmtAllHist->execute([$firmaId]);
        $ekipGecmisi = [];
        while ($h = $stmtAllHist->fetch(PDO::FETCH_ASSOC)) {
            $ekipGecmisi[$h['ekip_kodu_id']][] = $h;
        }

        // 2. Mevcut kayıtları temizle (İleride transaction içerisinde yapılacak, SQL'i hazırlıyoruz)
        $filterArray = !empty($resultsFilter) ? array_map('trim', explode(',', $resultsFilter)) : [];
        // API sonuçları çoğunlukla tamamen büyük harfle (örn. "MÜHÜR TAKILDI"),
        // tanımlamalar ise başlık biçiminde (örn. "Mühür Takıldı") gelebiliyor.
        // PHP in_array karşılaştırması büyük/küçük harfe duyarlı olduğundan aynı
        // sonuç yanlışlıkla filtre dışı kalmasın.
        $normalizedFilterNames = [];
        foreach ($filterArray as $filterName) {
            $normalizedFilterNames[mb_strtoupper(trim($filterName), 'UTF-8')] = true;
        }
        $deleteSql = "UPDATE yapilan_isler SET silinme_tarihi = NOW() WHERE firma_id = ? AND tarih BETWEEN ? AND ? AND silinme_tarihi IS NULL";
        $deleteParams = [$firmaId, $baslangicTarihi, $bitisTarihi];

        if (!empty($activeTab)) {
            // Aynı sekme yeniden sorgulandığında önce o sekmenin mevcut kayıtlarını
            // kimlik üzerinden pasife al. Sonuç adıyla silmek, API ve tanımlamadaki
            // büyük/küçük harf farklarında (MÜHÜR TAKILDI / Mühür Takıldı) çalışmaz
            // ve her sorguda toplamın üst üste eklenmesine neden olur.
            $deleteSql .= " AND is_emri_sonucu_id IN (
                SELECT id FROM tanimlamalar
                WHERE firma_id = ? AND rapor_sekmesi = ? AND silinme_tarihi IS NULL
            )";
            $deleteParams[] = $firmaId;
            $deleteParams[] = $activeTab;
        } elseif (!empty($filterArray)) {
            $placeholders = implode(',', array_fill(0, count($filterArray), '?'));
            $deleteSql .= " AND TRIM(is_emri_sonucu) IN ($placeholders)";
            $deleteParams = array_merge($deleteParams, $filterArray);
        }

        // 3. API verilerini işle
        $insertBatch = [];

        $idx = 0;
        foreach ($apiData as $veri) {
            $idx++;
            $isEmriTipi = trim($veri['ISEMRITIPI'] ?? '');
            $ekipKoduStr = trim($veri['EKIP'] ?? '');
            $isEmriSonucu = trim($veri['SONUC'] ?? '');
            $sonuclanmis = $veri['SONUCLANMIS'] ?? 0;
            $acikOlanlar = $veri['ACIK'] ?? 0;
            $tarihRaw = $veri['TARIH'];


            // 1. İş Emri Sonucu / Ücretli iş kontrolü (USER: Sadece ücretli iş türlerini ver)
            $normalizedResultName = mb_strtoupper($isEmriSonucu, 'UTF-8');
            if (!empty($normalizedFilterNames) && !isset($normalizedFilterNames[$normalizedResultName])) {
                $uniqKey = "FILTER|" . $isEmriSonucu;
                if (!isset($mevcutHatalar[$uniqKey])) {
                    $atlanAnListesi[] = "Filtreye Takıldı: $isEmriSonucu (Ekip: $ekipKoduStr)";
                    $mevcutHatalar[$uniqKey] = true;
                }
                continue;
            }

            // 2. İş emri tipi boşsa atla (USER: iş emri türü boş gelenleri eşleşmedi verme)
            if (empty(trim($isEmriTipi)))
                continue;

            // 3. Sonuçlanmamışsa atla
            if ((int) $sonuclanmis === 0) {
                $bosSonucSayisi++;
                continue;
            }

            $normDate = \App\Helper\Date::convertExcelDate($tarihRaw, 'Y-m-d') ?: $tarihRaw;
            // Benzersizlik için döngü sayacını ekliyoruz (Aynı ekip aynı gün aynı işi birden fazla satır yapabilirse çakışmasın)
            // Trim uygulayalım ki boşluk farklarından islem_id değişmesin
            $islemId = md5($normDate . '|' . trim($ekipKoduStr) . '|' . trim($isEmriTipi) . '|' . trim($isEmriSonucu));

            // Ekip ve Personel Bul
            $personelId = 0;
            $defId = 0;
            $ekipNo = 0;
            $ekipKoduStrClean = trim($ekipKoduStr);
            $ekipKoduStrLower = mb_strtolower($ekipKoduStrClean, 'UTF-8');

            // 1. Önce personel ismiyle eşleştir (API'den direkt personel adı geliyorsa)
            if (isset($personelByName[$ekipKoduStrLower])) {
                $personelId = $personelByName[$ekipKoduStrLower]['id'];
                $defId = $personelByName[$ekipKoduStrLower]['ekip_no'];
            } else {
                // 2. Ekip numarasıyla eşleştir (EKİP-XX formatı)
                $ekipNo = \App\Helper\EkipHelper::extractTeamNo($ekipKoduStrClean);
                if ($ekipNo > 0) {
                    $defId = $ekipKodlariByNo[$ekipNo] ?? 0;
                }

                // 3. Eğer hala bulamadıysa, direkt ekip adıyla eşleştir
                if (!$defId && isset($ekipKodlariByName[$ekipKoduStrLower])) {
                    $defId = $ekipKodlariByName[$ekipKoduStrLower];
                }

                if ($defId > 0) {
                    // Geçmişten personel bul
                    if (isset($ekipGecmisi[$defId])) {
                        foreach ($ekipGecmisi[$defId] as $hist) {
                            if ($hist['baslangic_tarihi'] <= $normDate && ($hist['bitis_tarihi'] === null || $hist['bitis_tarihi'] >= $normDate)) {
                                $personelId = $hist['personel_id'];
                                break;
                            }
                        }
                    }
                    // Geçmişte yoksa güncel personeli al
                    if (!$personelId) {
                        $personelId = $personelByEkip[$defId] ?? 0;
                    }
                }
            }

            // Eşleşmeyen ekip toplama (Hata listesi)
            // Not: defId 0 ise ekip sistemde yok demektir.
            if ($defId === 0 && !empty($ekipKoduStrClean)) {
                $uniqKey = "EKIP|" . $ekipKoduStrClean;
                if (!isset($mevcutHatalar[$uniqKey])) {
                    $atlanAnKayitlar[] = [
                        'ekip_kodu' => "Sistemde Ekip Yok (Eklendi): " . $ekipKoduStrClean,
                        'tarih' => date('d.m.Y', strtotime($normDate))
                    ];
                    $mevcutHatalar[$uniqKey] = true;
                }
                // continue YAPMIYORUZ! (artık eşleşmeyeni de yüklüyoruz)
            } elseif ($personelId === 0 && !empty($ekipKoduStrClean)) {
                $uniqKey = "PERS|" . $ekipKoduStrClean . "|" . $normDate;
                if (!isset($mevcutHatalar[$uniqKey])) {
                    $atlanAnKayitlar[] = [
                        'ekip_kodu' => "Ataması Yok (Eklendi): " . $ekipKoduStrClean,
                        'tarih' => date('d.m.Y', strtotime($normDate))
                    ];
                    $mevcutHatalar[$uniqKey] = true;
                }
            }

            // İş Türü ID Bul/Oluştur
            $existingTur = $Tanimlamalar->isEmriSonucu(trim($isEmriTipi), trim($isEmriSonucu));
            $isEmriSonucuId = $existingTur ? $existingTur->id : 0;
            if (!$isEmriSonucuId && (!empty($isEmriTipi) || !empty($isEmriSonucu))) {
                $encryptedId = $Tanimlamalar->saveWithAttr([
                    'firma_id' => $firmaId,
                    'grup' => 'is_turu',
                    'tur_adi' => $isEmriTipi,
                    'is_emri_sonucu' => $isEmriSonucu,
                    'aciklama' => "Online sorgulama"
                ]);
                $isEmriSonucuId = \App\Helper\Security::decrypt($encryptedId);
            }

            $aboneNo = !empty($veri['ABONE_NO']) ? trim($veri['ABONE_NO']) : (!empty($veri['ABONENO']) ? trim($veri['ABONENO']) : (!empty($veri['abone_no']) ? trim($veri['abone_no']) : null));
            $isemriNo = !empty($veri['ISEMRI_NO']) ? trim($veri['ISEMRI_NO']) : (!empty($veri['ISEMRINO']) ? trim($veri['ISEMRINO']) : (!empty($veri['is_emri_no']) ? trim($veri['is_emri_no']) : null));

            $insertBatch[] = [$islemId, $personelId, $defId, $firmaId, $isEmriSonucuId, $isEmriTipi, $ekipKoduStr, $isEmriSonucu, $aboneNo, $isemriNo, $sonuclanmis, $acikOlanlar, $normDate];
            $yeniKayit++;

            // Demirbaş işlemi (zimmet, iade ve düşme - 3 aşamalı)
            if ($personelId > 0 && $isEmriSonucuId > 0) {
                $zRes1 = $Zimmet->checkAndProcessAutomaticZimmet($personelId, $isEmriSonucuId, $normDate, $islemId, $sonuclanmis, 'zimmet');
                $zRes2 = $Zimmet->checkAndProcessAutomaticZimmet($personelId, $isEmriSonucuId, $normDate, $islemId, $sonuclanmis, 'iade');
                $zRes3 = $Zimmet->checkAndProcessAutomaticZimmet($personelId, $isEmriSonucuId, $normDate, $islemId, $sonuclanmis, 'dus');

                $allRes = [$zRes1, $zRes2, $zRes3];
                foreach ($allRes as $rArray) {
                    if (is_array($rArray)) {
                        foreach (['zimmet', 'iade', 'dus'] as $rKey) {
                            if (!empty($rArray[$rKey]) && is_array($rArray[$rKey])) {
                                foreach ($rArray[$rKey] as $iRes) {
                                    if (($iRes['status'] ?? '') === 'error' && ($iRes['type'] ?? '') === 'no_zimmet_found') {
                                        $eksikZimmetListesi[] = $iRes['personel_adi'];
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        // 4. Toplu Kayıt (Yeni olanlar) ve Temizleme işlemi
        $Puantaj->db->beginTransaction();

        $deleteStmt = $Puantaj->db->prepare($deleteSql);
        $deleteStmt->execute($deleteParams);
        $silinenKayit = $deleteStmt->rowCount();

        if (!empty($insertBatch)) {
            $chunks = array_chunk($insertBatch, 500);
            foreach ($chunks as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?,?,?,?,?)'));
                $sql = "INSERT INTO yapilan_isler (islem_id, personel_id, ekip_kodu_id, firma_id, is_emri_sonucu_id, is_emri_tipi, ekip_kodu, is_emri_sonucu, abone_no, is_emri_no, sonuclanmis, acik_olanlar, tarih) VALUES $placeholders";
                $stmt = $Puantaj->db->prepare($sql);
                $flatParams = [];
                foreach ($chunk as $row) {
                    $flatParams = array_merge($flatParams, $row);
                }
                $stmt->execute($flatParams);
            }
        }
        $Puantaj->db->commit();

        // Response güncellemesi
        $response['silinen_kayit'] = $silinenKayit;
        $response['guncellenen_kayit'] = $guncellenenKayit;
        $response['mevcut_kayitlar'] = [];

        // Log kaydet
        $SystemLog = new SystemLogModel();
        $userId = $_SESSION['user_id'] ?? 0;
        $SystemLog->logAction($userId, 'Online Kesme/Açma Sorgulama', "API Sorgu, Tarih: $baslangicTarihiAPI - $bitisTarihiAPI. $yeniKayit yeni, $guncellenenKayit güncellenen kayıt.", SystemLogModel::LEVEL_IMPORTANT);

        $response['status'] = 'success';
        $response['yeni_kayit'] = $yeniKayit;
        $response['guncellenen_kayit'] = $guncellenenKayit;
        $response['atlan_kayit_bos'] = $bosSonucSayisi;
        $response['mevcut_kayitlar'] = $mevcutKayitlar;
        $response['atlanAn_kayitlar'] = $atlanAnKayitlar;
        $response['toplam_api_kayit'] = count($apiData);
        $response['atlanAn_listesi'] = $atlanAnListesi;
        $response['eksik_zimmetler'] = array_unique($eksikZimmetListesi);
        // Hata ayıklama verisini kaldırıyoruz (Yüzlerce MB JSON oluşmasını engellemek için)
        // $response['api_raw_data'] = $apiData; 
        $response['message'] = "$yeniKayit kayıt başarıyla güncellendi.";
        if ($yeniKayit == 0 && $silinenKayit == 0)
            $response['message'] = "Veriler zaten güncel.";
        invalidateDashboardOperationalStatsCache((int) $firmaId);

        try {
            (new \App\Service\AparatStokService())->otomatikOnlineSenkronize((int) ($_SESSION['firma_id'] ?? 0));
        } catch (\Throwable $aparatHata) {
            error_log('Aparat online senkronu: ' . $aparatHata->getMessage());
        }

        // Belleği boşalt
        unset($apiData);
        unset($insertBatch);

    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    } finally {
        // ========== KİLİDİ KALDIR ==========
        if (isset($Settings) && isset($lockKey)) {
            $Settings->upsertSetting($lockKey, '');
        }
        // ===================================
    }

    ob_end_clean();
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

// Online İcmal (Endeks Okuma) Sorgulama
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'online-icmal-sorgula') {
    ob_start();
    header('Content-Type: application/json; charset=utf-8');

    // Yalnızca firma_kodu 17 olanlar sorgulayabilir.
    if (($_SESSION["firma_kodu"] ?? 17) != 17) {
        echo json_encode(['status' => 'error', 'message' => 'API sorgulaması şu an sadece Firma Kodu 17 için desteklenmektedir. Diğer firmaların verileri şu an çekilemez.']);
        exit;
    }

    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];

    try {
        ini_set('memory_limit', '512M');
        $yeniKayit = 0;
        $guncellenenKayit = 0;
        $silinenKayit = 0;
        $atlanAnKayitlar = [];
        $mevcutKayitlar = [];
        $bosSonucSayisi = 0;
        $apiData = [];

        $ilkFirma = $_POST['ilk_firma'] ?? ((new \App\Model\FirmaModel())->guncelFirmaKodu((int) ($_SESSION['firma_id'] ?? 0)));
        $sonFirma = $_POST['son_firma'] ?? ((new \App\Model\FirmaModel())->guncelFirmaKodu((int) ($_SESSION['firma_id'] ?? 0)));
        if (trim((string) $ilkFirma) === '' || trim((string) $sonFirma) === '') {
            echo json_encode(['status' => 'error', 'message' => 'Firma kodu boş. Lütfen İlk Firma ve Son Firma alanlarını doldurun veya firma kartına firma kodu girin.']);
            exit;
        }
        $baslangicTarihiRaw = $_POST['baslangic_tarihi'] ?? date('Y-m-d');
        $bitisTarihiRaw = $_POST['bitis_tarihi'] ?? date('Y-m-d');

        // API dd/mm/yyyy bekliyor
        $baslangicTarihiAPI = \App\Helper\Date::convertExcelDate($baslangicTarihiRaw, 'd/m/Y') ?: date('d/m/Y');
        $bitisTarihiAPI = \App\Helper\Date::convertExcelDate($bitisTarihiRaw, 'd/m/Y') ?: date('d/m/Y');

        // Veritabanı için Y-m-d
        $baslangicTarihiDB = \App\Helper\Date::convertExcelDate($baslangicTarihiRaw, 'Y-m-d') ?: date('Y-m-d');
        $bitisTarihiDB = \App\Helper\Date::convertExcelDate($bitisTarihiRaw, 'Y-m-d') ?: date('Y-m-d');

        $firmaId = $_SESSION['firma_id'] ?? 0;
        $EndeksOkuma = new EndeksOkumaModel();
        $apiService = new EndeskOkumaService();
        $Settings = new \App\Model\SettingsModel();

        // ========== CONCURRENCY LOCK (ÇAKIŞMA ÖNLEME) ==========
        $lockKey = 'lock_online_icmal_sorgula_' . $firmaId;
        $activeLock = $Settings->getSettings($lockKey);
        $currentUserId = $_SESSION['user_id'] ?? 0;

        if (!empty($activeLock)) {
            $lockParts = explode('|', $activeLock);
            $lockTime = strtotime($lockParts[0]);
            $lockUserId = $lockParts[1] ?? 0;

            // Eğer kilit 10 dakikadan eskiyse devam et
            if ((time() - $lockTime) < 600) {
                if ($lockUserId == $currentUserId) {
                    throw new Exception("Şu anda devam eden bir sorgulama işleminiz bulunuyor. Lütfen işlemin bitmesini bekleyin.");
                } else {
                    throw new Exception("Şu anda başka bir kullanıcı tarafından sorgulama işlemi yapılıyor. Lütfen işlemin bitmesini bekleyin.");
                }
            }
        }

        // Kilidi koy (Zaman ve Kullanıcı ID)
        $Settings->upsertSetting($lockKey, date('Y-m-d H:i:s') . '|' . $currentUserId);
        // ===================================

        $apiData = [];
        $begin = new DateTime($baslangicTarihiDB);
        $end = new DateTime($bitisTarihiDB);
        $end->modify('+1 day');

        $interval = new DateInterval('P1D');
        $daterange = new DatePeriod($begin, $interval, $end);

        set_time_limit(600);

        foreach ($daterange as $date) {
            $currentDateAPI = $date->format('d/m/Y');
            $offset = 0;
            $limit = 500;
            $hasMore = true;

            while ($hasMore) {
                $apiResponse = $apiService->getData($currentDateAPI, $currentDateAPI, $ilkFirma, $sonFirma, $limit, $offset);
                if (!($apiResponse['success'] ?? false))
                    break;

                $batchData = $apiResponse['data']['data'] ?? [];
                if (empty($batchData)) {
                    $hasMore = false;
                } else {
                    foreach ($batchData as $item) {
                        // Eğer OKUMATARIHI boşsa günün tarihini enjekte et
                        if (!isset($item['OKUMATARIHI']) || empty($item['OKUMATARIHI'])) {
                            $item['OKUMATARIHI'] = $date->format('Y-m-d');
                        }
                        $apiData[] = $item;
                    }
                    if (count($batchData) < $limit) {
                        $hasMore = false;
                    } else {
                        $offset += $limit;
                    }
                }
                if ($offset >= 5000)
                    break;
            }
        }

        // ========== SİL VE YENİDEN YÜKLE YAKLAŞIMI ==========
        // 1. Personel ve ekip verilerini toplu yükle (lookup tabloları)
        $stmtAllPersonel = $EndeksOkuma->db->prepare("SELECT id, adi_soyadi, ekip_no FROM personel WHERE silinme_tarihi IS NULL");
        $stmtAllPersonel->execute();
        $personelByName = [];
        $personelByEkip = [];
        while ($p = $stmtAllPersonel->fetch(PDO::FETCH_ASSOC)) {
            $personelByName[$p['adi_soyadi']] = $p;
            if ($p['ekip_no'] > 0) {
                $personelByEkip[$p['ekip_no']] = $p['id'];
            }
        }

        $stmtAllEkip = $EndeksOkuma->db->prepare("SELECT id, tur_adi, grup FROM tanimlamalar WHERE grup = 'ekip_kodu' AND silinme_tarihi IS NULL");
        $stmtAllEkip->execute();
        $ekipKodlari = [];
        while ($ek = $stmtAllEkip->fetch(PDO::FETCH_ASSOC)) {
            $teamNo = \App\Helper\EkipHelper::extractTeamNo(trim(((string) ($ek['grup'] ?? '')) . ' ' . ((string) ($ek['tur_adi'] ?? ''))));
            if ($teamNo > 0) {
                $ekipKodlari[$teamNo] = $ek['id'];
            }
        }

        $stmtAllHist = $EndeksOkuma->db->prepare("SELECT ekip_kodu_id, personel_id, baslangic_tarihi, bitis_tarihi FROM personel_ekip_gecmisi");
        $stmtAllHist->execute();
        $ekipGecmisi = [];
        $personelGecmisi = [];
        while ($h = $stmtAllHist->fetch(PDO::FETCH_ASSOC)) {
            $ekipGecmisi[$h['ekip_kodu_id']][] = $h;
            $personelGecmisi[$h['personel_id']][] = $h;
        }

        // 2. Sorgulanan tarih aralığındaki mevcut kayıtları soft-delete et (SQL'i hazırlıyoruz, transaction içinde işlenecek)
        $deleteSql = "UPDATE endeks_okuma SET silinme_tarihi = NOW() WHERE firma_id = ? AND tarih BETWEEN ? AND ? AND silinme_tarihi IS NULL";
        $deleteParams = [$firmaId, $baslangicTarihiDB, $bitisTarihiDB];

        // 3. API verilerini işle ve insert listesi oluştur
        $insertBatch = [];

        foreach ($apiData as $veri) {
            // Bölgesi boş veya null olan kayıtları atla
            if (!isset($veri['BOLGE']) || empty(trim((string) $veri['BOLGE']))) {
                continue;
            }

            $okuyucuAdi = trim($veri['OKUYUCUADI'] ?? '');
            $bolge = trim($veri['BOLGE'] ?? '');
            $defter = trim($veri['DEFTER'] ?? '');

            // BELDELER mapping: Certain books are always BELDELER in our system
            $beldelerDefterList = ['939', '944', '946', '950', '951', '952', '986', '1011', '1039', '1060', '1201', '1202', '1203', '1204', '1205', '1250', '1251', '1252', '1253', '1254', '1255', '1256', '1258'];
            if (in_array(ltrim($defter, '0'), $beldelerDefterList)) {
                $bolge = 'BELDELER';
            }

            $okuyucuNo = trim($veri['OKUYUCUNO'] ?? '');
            $sayacDurum = trim($veri['SAYACDURUM'] ?? '');

            $normDate = \App\Helper\Date::convertExcelDate($veri['OKUMATARIHI'], 'Y-m-d') ?: $veri['OKUMATARIHI'];
            $rawIdString = $normDate . '|' . $bolge . '|' . $defter . '|' . $okuyucuNo . '|' . $sayacDurum;
            $islemId = md5($rawIdString);

            // Personel eşleştirme
            $personelId = 0;
            $ekipKoduId = 0;

            if (isset($personelByName[$okuyucuAdi])) {
                $personelId = $personelByName[$okuyucuAdi]['id'];
                
                // Ekip geçmişinden o tarihteki ekibini bulmaya çalış
                $foundTeamFromHist = false;
                if (isset($personelGecmisi[$personelId])) {
                    foreach ($personelGecmisi[$personelId] as $hist) {
                        if ($hist['baslangic_tarihi'] <= $normDate && ($hist['bitis_tarihi'] === null || $hist['bitis_tarihi'] >= $normDate)) {
                            $ekipKoduId = $hist['ekip_kodu_id'];
                            $foundTeamFromHist = true;
                            break;
                        }
                    }
                }
                
                if (!$foundTeamFromHist) {
                    $ekipKoduId = $personelByName[$okuyucuAdi]['ekip_no'];
                }
            } else {
                $ekipNo = \App\Helper\EkipHelper::extractTeamNo($veri['OKUYUCUADI'] ?? '');
                if ($ekipNo > 0) {
                    $ekipKoduId = $ekipKodlari[$ekipNo] ?? 0;

                    if ($ekipKoduId) {
                        // Ekip geçmişinden personeli bul
                        if (isset($ekipGecmisi[$ekipKoduId])) {
                            foreach ($ekipGecmisi[$ekipKoduId] as $hist) {
                                if ($hist['baslangic_tarihi'] <= $normDate && ($hist['bitis_tarihi'] === null || $hist['bitis_tarihi'] >= $normDate)) {
                                    $personelId = $hist['personel_id'];
                                    break;
                                }
                            }
                        }
                        // Bulunamazsa mevcut personelden bak
                        if (!$personelId) {
                            $personelId = $personelByEkip[$ekipKoduId] ?? 0;
                        }
                    }
                }
            }

            if ($ekipKoduId === 0) {
                // Ekip tamamen bulunamazsa ekrana atlanan olarak gönderiyoruz
                $uniqKey = "EKIP|" . $okuyucuAdi;
                if (!isset($mevcutHatalar[$uniqKey])) {
                    $atlanAnKayitlar[] = [
                        'kullanici_adi' => "Sistemde Ekip Yok (Eklendi): " . $okuyucuAdi,
                        'okuyucu_no' => $okuyucuNo ?: '-',
                        'bolge' => $bolge
                    ];
                    $mevcutHatalar[$uniqKey] = true;
                }
            } elseif ($personelId === 0) {
                // Ekip var ama personel atanmamışsa
                $uniqKey = "PERS|" . $okuyucuAdi;
                if (!isset($mevcutHatalar[$uniqKey])) {
                    $atlanAnKayitlar[] = [
                        'kullanici_adi' => "Ataması Yok (Eklendi): " . $okuyucuAdi,
                        'okuyucu_no' => $okuyucuNo ?: '-',
                        'bolge' => $bolge
                    ];
                    $mevcutHatalar[$uniqKey] = true;
                }
            }

            $aboneNo = !empty($veri['ABONE_NO']) ? trim($veri['ABONE_NO']) : (!empty($veri['ABONENO']) ? trim($veri['ABONENO']) : (!empty($veri['abone_no']) ? trim($veri['abone_no']) : null));
            $isemriNo = !empty($veri['ISEMRI_NO']) ? trim($veri['ISEMRI_NO']) : (!empty($veri['ISEMRINO']) ? trim($veri['ISEMRINO']) : (!empty($veri['is_emri_no']) ? trim($veri['is_emri_no']) : null));

            $insertBatch[] = [
                $islemId,
                $personelId,
                $ekipKoduId,
                $firmaId,
                $bolge,
                $okuyucuAdi,
                0,
                0,
                0,
                0,
                1,
                $veri['ABONE_SAYISI'],
                $veri['ABONE_SAYISI'],
                100,
                $normDate,
                $defter,
                $sayacDurum,
                $aboneNo,
                $isemriNo
            ];
            $yeniKayit++;
        }

        // 4. Toplu INSERT (chunk halinde, her 50 kayıtta bir) ve Temizleme işlemi
        $EndeksOkuma->db->beginTransaction();

        $deleteStmt = $EndeksOkuma->db->prepare($deleteSql);
        $deleteStmt->execute($deleteParams);
        $silinenKayit = $deleteStmt->rowCount();

        if (!empty($insertBatch)) {
            $insertChunks = array_chunk($insertBatch, 500);
            foreach ($insertChunks as $chunk) {
                $valuesPart = implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'));
                $sql = "INSERT INTO endeks_okuma (islem_id, personel_id, ekip_kodu_id, firma_id, bolge, kullanici_adi, sarfiyat, ort_sarfiyat_gunluk, tahakkuk, ort_tahakkuk_gunluk, okunan_gun_sayisi, okunan_abone_sayisi, ort_okunan_abone_sayisi_gunluk, okuma_performansi, tarih, defter, sayac_durum, abone_no, is_emri_no) VALUES $valuesPart";
                $params = [];
                foreach ($chunk as $row) {
                    $params = array_merge($params, $row);
                }
                $stmt = $EndeksOkuma->db->prepare($sql);
                $stmt->execute($params);
            }
        }
        $EndeksOkuma->db->commit();

        // Log kaydet
        $SystemLog = new SystemLogModel();
        $userId = $_SESSION['user_id'] ?? 0;
        $SystemLog->logAction($userId, 'Online Endeks Okuma Sorgulama', "API Sorgu, Tarih: $baslangicTarihiAPI - $bitisTarihiAPI. $silinenKayit eski kayıt silindi, $yeniKayit yeni kayıt eklendi.", SystemLogModel::LEVEL_IMPORTANT);

        $response['status'] = 'success';
        $response['yeni_kayit'] = $yeniKayit;
        $response['silinen_kayit'] = $silinenKayit;
        $response['atlanAn_kayitlar'] = $atlanAnKayitlar;
        $response['toplam_api_kayit'] = count($apiData);
        $response['message'] = "$yeniKayit kayıt başarıyla güncellendi.";
        if ($yeniKayit == 0 && $silinenKayit == 0)
            $response['message'] = "Veriler zaten güncel.";
        invalidateDashboardOperationalStatsCache((int) $firmaId);

        try {
            (new \App\Service\AparatStokService())->otomatikOnlineSenkronize((int) ($_SESSION['firma_id'] ?? 0));
        } catch (\Throwable $aparatHata) {
            error_log('Aparat online senkronu: ' . $aparatHata->getMessage());
        }

        // Belleği boşalt
        unset($apiData);
        unset($insertBatch);

    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    } finally {
        // ========== KİLİDİ KALDIR ==========
        if (isset($Settings) && isset($lockKey)) {
            $Settings->upsertSetting($lockKey, '');
        }
        // ===================================
    }

    ob_end_clean();
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

// ======= RAPOR AYARLARINI KAYDET =======
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save-report-settings') {
    header('Content-Type: application/json; charset=utf-8');
    $response = ['status' => 'error', 'message' => 'Yetkisiz işlem'];

    try {
        if (!\App\Service\Gate::allows('defter_bazli_rapor_alt_limit')) {
            throw new Exception("Bu işlemi yapmaya yetkiniz yok.");
        }

        $firmaId = $_SESSION['firma_id'] ?? 0;
        $SettingsModel = new \App\Model\SettingsModel();
        
        $settingsData = [];
        if (isset($_POST['defter_bazli_rapor_alt_limit'])) {
            $settingsData['defter_bazli_rapor_alt_limit'] = $_POST['defter_bazli_rapor_alt_limit'];
        }

        if (empty($settingsData)) {
            throw new Exception("Kaydedilecek veri bulunamadı.");
        }

        $success = $SettingsModel->upsertMultipleSettings($settingsData, $firmaId);

        if ($success) {
            $response = ['status' => 'success', 'message' => 'Ayarlar başarıyla kaydedildi.'];
            
            $SystemLog = new \App\Model\SystemLogModel();
            $userId = $_SESSION['user_id'] ?? 0;
            $SystemLog->logAction($userId, 'Rapor Ayarları', "Defter bazlı rapor alt limiti güncellendi: " . ($settingsData['defter_bazli_rapor_alt_limit'] ?? 0), \App\Model\SystemLogModel::LEVEL_INFO);
        } else {
            throw new Exception("Ayarlar kaydedilirken bir hata oluştu.");
        }
    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

// ======= DEFTER BAZLI RAPOR (Abone Dönem Karşılaştırma) =======
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'defter-bazli-rapor') {
    header('Content-Type: application/json; charset=utf-8');
    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];

    try {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        // Dönemleri belirle
        $donemler = [];

        // 1. Başlangıç - Bitiş Aralığını Ekle
        $baslangicDonem = $_GET['baslangic_donem'] ?? '';
        $bitisDonem = $_GET['bitis_donem'] ?? '';

        if (!empty($baslangicDonem) && !empty($bitisDonem)) {
            $currentDonem = $baslangicDonem;
            while ($currentDonem <= $bitisDonem) {
                $donemler[] = $currentDonem;
                $year = (int) substr($currentDonem, 0, 4);
                $month = (int) substr($currentDonem, 4, 2);
                $month++;
                if ($month > 12) {
                    $month = 1;
                    $year++;
                }
                $currentDonem = $year . str_pad($month, 2, '0', STR_PAD_LEFT);
                if (count($donemler) > 48)
                    break; // Güvenlik sınırı
            }
        }

        // 2. Özel Seçilen Dönemleri Ekle
        if (isset($_GET['donemler']) && is_array($_GET['donemler'])) {
            foreach ($_GET['donemler'] as $d) {
                if (!empty($d))
                    $donemler[] = $d;
            }
        }

        // 3. Tekilleştir ve Sırala
        $donemler = array_unique($donemler);
        sort($donemler);

        if (empty($donemler)) {
            $donemler = [date('Ym')];
        }

        $ilceTipi = $_GET['ilce_tipi'] ?? '';
        $bolge = $_GET['bolge'] ?? '';
        $defterFilter = $_GET['defter'] ?? '';

        $EndeksOkuma = new \App\Model\EndeksOkumaModel();

        // Bölge ve Defter bazında group by yaparak verileri çek
        $minDonem = min($donemler);
        $maxDonem = max($donemler);
        $startDateSql = substr((string)$minDonem, 0, 4) . '-' . substr((string)$minDonem, 4, 2) . '-01';
        $endDateSql = date('Y-m-t', strtotime(substr((string)$maxDonem, 0, 4) . '-' . substr((string)$maxDonem, 4, 2) . '-01'));
        $placeholders = implode(',', array_fill(0, count($donemler), '?'));

        $groupSql = "SELECT e.bolge, e.defter, DATE_FORMAT(e.tarih, '%Y%m') as donem,
                            SUM(CASE WHEN e.sayac_durum NOT IN ('EVDE YOK', 'ABONE BULUNAMIYOR', 'DEPREMDE YIKILMIŞ') THEN e.okunan_abone_sayisi ELSE 0 END) as toplam_okunan,
                            SUM(e.okunan_abone_sayisi) as kayit_sayisi,
                            MAX(e.tarih) as son_okuma
                     FROM endeks_okuma e
                     WHERE e.firma_id = ?
                       AND e.silinme_tarihi IS NULL
                       AND e.tarih BETWEEN ? AND ?
                       AND DATE_FORMAT(e.tarih, '%Y%m') IN ($placeholders)";

        $queryParams = [$firmaId, $startDateSql, $endDateSql];
        $queryParams = array_merge($queryParams, $donemler);

        if (!empty($bolge)) {
            $bolgeUpper = puantajTurkishUpper($bolge);
            $groupSql .= " AND e.bolge IN (?, ?)";
            $queryParams[] = $bolge;
            $queryParams[] = $bolgeUpper;
        }

        if (!empty($defterFilter)) {
            $defterUpper = puantajTurkishUpper($defterFilter);
            $groupSql .= " AND e.defter IN (?, ?)";
            $queryParams[] = $defterFilter;
            $queryParams[] = $defterUpper;
        }

        $groupSql .= " GROUP BY e.bolge, e.defter, DATE_FORMAT(e.tarih, '%Y%m')
                        ORDER BY e.bolge, e.defter, donem";

        $stmt = $EndeksOkuma->db->prepare($groupSql);
        $stmt->execute($queryParams);
        $rawData = $stmt->fetchAll(PDO::FETCH_OBJ);

        // 2. tanimlamalar tablosundan defter_kodu bilgilerini al
        // bitis_tarihi NULL (aktif) VEYA seçilen dönem aralığında aktif olan defterleri getir
        $defterTanimStmt = $EndeksOkuma->db->prepare(
            "SELECT tur_adi, defter_bolge, defter_mahalle, defter_abone_sayisi, 
                    baslangic_tarihi, bitis_tarihi
             FROM tanimlamalar
             WHERE firma_id = ? AND grup = 'defter_kodu' AND silinme_tarihi IS NULL
               AND (bitis_tarihi IS NULL OR bitis_tarihi >= ?)
             ORDER BY baslangic_tarihi DESC"
        );
        $defterTanimStmt->execute([$firmaId, $startDateSql]);
        $defterTanimRaw = $defterTanimStmt->fetchAll(PDO::FETCH_OBJ);

        $defterTanimListMap = [];
        foreach ($defterTanimRaw as $dt) {
            $code = trim($dt->tur_adi);
            $region = trim($dt->defter_bolge ?: '');
            $key = puantajTurkishUpper($region . '|' . $code);
            
            if (!isset($defterTanimListMap[$key])) {
                $defterTanimListMap[$key] = [];
            }
            $defterTanimListMap[$key][] = [
                'mahalle' => $dt->defter_mahalle ?: '',
                'abone_sayisi' => (int) ($dt->defter_abone_sayisi ?: 0),
                'baslangic' => $dt->baslangic_tarihi ?: '1900-01-01',
                'bitis' => $dt->bitis_tarihi ?: '2099-12-31'
            ];
        }

        // Verileri organize et: key = bolge|defter
        $organized = [];
        $allBolgeSet = [];

        // 1. Önce tanımlı olan tüm defterleri ekle (Okuma olmasa bile görünsünler)
        foreach ($defterTanimListMap as $key => $tanimList) {
            $parts = explode('|', $key);
            $tBolge = $parts[0];
            $tDefter = $parts[1];

            // Filtreleri uygula
            if (!empty($bolge) && !puantajIsSameTurkishText($tBolge, $bolge)) continue;
            if (!empty($defterFilter) && !puantajIsSameTurkishText($tDefter, $defterFilter)) continue;

            $latest = $tanimList[0]; // En güncel tanım
            $organized[$key] = [
                'bolge' => $tBolge,
                'defter' => $tDefter,
                'mahalle' => $latest['mahalle'],
                'abone_sayisi' => $latest['abone_sayisi'],
                'donemler' => []
            ];
            $allBolgeSet[$tBolge] = true;
        }

        // Rapor alt limit ayarını al
        $SettingsModel = new \App\Model\SettingsModel();
        $altLimit = $SettingsModel->getAllSettingsAsKeyValue($firmaId)['defter_bazli_rapor_alt_limit'] ?? 0;

        // 2. Şimdi okuma verilerini işle
        foreach ($rawData as $row) {
            $bolgeName = trim($row->bolge);
            $defter = trim($row->defter ?: '-');
            $key = puantajTurkishUpper($bolgeName . '|' . $defter);
            
            // Eğer bu defter tanımlarda yoksa, sanal bir tanım ekle ki listeye girsin
            if (!isset($organized[$key])) {
                $organized[$key] = [
                    'bolge' => $bolgeName ?: 'TANIMSIZ',
                    'defter' => $defter,
                    'mahalle' => 'TANIMSIZ',
                    'abone_sayisi' => 0,
                    'donemler' => []
                ];
                $allBolgeSet[$organized[$key]['bolge']] = true;
            }

            // Bu dönem için aktif olan tanımı bul (Son okuma tarihine göre)
            $activeTanim = null;
            if (isset($defterTanimListMap[$key])) {
                foreach ($defterTanimListMap[$key] as $t) {
                    if ($row->son_okuma >= $t['baslangic'] && $row->son_okuma <= $t['bitis']) {
                        $activeTanim = $t;
                        break;
                    }
                }
                if (!$activeTanim) $activeTanim = $defterTanimListMap[$key][0];
            }

            $currentAbone = $activeTanim ? $activeTanim['abone_sayisi'] : 0;

            // ALT LİMİT KONTROLÜ
            if ($altLimit) {
                if (str_contains($altLimit, '%')) {
                    $percent = (float)str_replace('%', '', $altLimit);
                    $calculatedLimit = ($currentAbone * $percent) / 100;
                    if ((int)$row->toplam_okunan < $calculatedLimit) continue;
                } else {
                    if ((int)$row->toplam_okunan < (int)$altLimit) continue;
                }
            }

            if ($activeTanim && (empty($organized[$key]['mahalle']) || $organized[$key]['abone_sayisi'] == 0)) {
                $organized[$key]['mahalle'] = $activeTanim['mahalle'];
                $organized[$key]['abone_sayisi'] = $activeTanim['abone_sayisi'];
            }

            if (!isset($organized[$key]['donemler'][$row->donem])) {
                $organized[$key]['donemler'][$row->donem] = ['abone' => 0, 'okunan' => 0, 'gidilen' => 0];
            }
            $organized[$key]['donemler'][$row->donem]['abone'] = $currentAbone; // Abone is persistent metadata
            $organized[$key]['donemler'][$row->donem]['okunan'] += (int) $row->toplam_okunan;
            $organized[$key]['donemler'][$row->donem]['gidilen'] += (int) $row->kayit_sayisi;
            $allBolgeSet[$row->bolge] = true;
        }

        // İlçe tipi ataması (hash bazlı)
        $ilceTipleri = ['Uzak İlçeler', 'Merkez', 'Yakın İlçeler'];
        
        // Sonuç verisini oluştur
        $resultData = [];
        $toplamDefter = 0;
        $toplamAbone = 0;
        $okunanDefter = 0;
        $okunanAbone = 0;
        $gidilenAbone = 0;
        $sonDonem = !empty($donemler) ? end($donemler) : '';

        foreach ($organized as $key => $item) {
            $bolgeName = $item['bolge'];
            $hash = crc32($bolgeName);
            $assignedIlceTipi = $ilceTipleri[abs($hash) % count($ilceTipleri)];

            // İlçe tipi filtresi
            if (!empty($ilceTipi) && $assignedIlceTipi !== $ilceTipi) {
                continue;
            }

            $rowData = [
                'ilce_tipi' => $assignedIlceTipi,
                'bolge' => $bolgeName,
                'defter' => $item['defter'],
                'mahalle' => $item['mahalle'],
                'abone_sayisi' => $item['abone_sayisi'],
                'donemler' => []
            ];

            foreach ($donemler as $donem) {
                $donemInfo = $item['donemler'][$donem] ?? null;
                if ($donemInfo) {
                    $rowData['donemler'][$donem] = $donemInfo;
                } else {
                    $rowData['donemler'][$donem] = [
                        'abone' => 0,
                        'okunan' => 0,
                        'gidilen' => 0
                    ];
                }
            }

            $resultData[] = $rowData;
            $toplamDefter++;

            // Son dönem istatistikleri (Filtrelenmiş veri üzerinden)
            if ($sonDonem && isset($rowData['donemler'][$sonDonem])) {
                $sd = $rowData['donemler'][$sonDonem];
                $toplamAbone += (int)$item['abone_sayisi'];
                if ((int)$sd['okunan'] > 0) {
                    $okunanDefter++;
                }
                $okunanAbone += (int)$sd['okunan'];
                $gidilenAbone += (int)$sd['gidilen'];
            }
        }

        // Sıralama: Bölge > İlçe Tipi > Mahalle > Defter
        usort($resultData, function ($a, $b) {
            $cmp = strcmp((string) ($a['bolge'] ?? ''), (string) ($b['bolge'] ?? ''));
            if ($cmp !== 0) return $cmp;
            $cmp = strcmp((string) ($a['ilce_tipi'] ?? ''), (string) ($b['ilce_tipi'] ?? ''));
            if ($cmp !== 0) return $cmp;
            $cmp = strcmp((string) ($a['mahalle'] ?? ''), (string) ($b['mahalle'] ?? ''));
            if ($cmp !== 0) return $cmp;
            return strcmp((string) ($a['defter'] ?? ''), (string) ($b['defter'] ?? ''));
        });

        // Seed'i sıfırla
        srand();

        // Formatlı son dönem
        $sonDonemFormatted = $sonDonem
            ? substr((string)$sonDonem, 0, 4) . '/' . substr((string)$sonDonem, 4, 2)
            : '-';

        $response = [
            'status' => 'success',
            'data' => $resultData,
            'donemler' => $donemler,
            'summary' => [
                'toplam_bolge' => count($allBolgeSet),
                'toplam_defter' => count($resultData),
                'toplam_abone' => $toplamAbone,
                'okunan_defter' => $okunanDefter,
                'kalan_defter' => max(0, $toplamDefter - $okunanDefter),
                'okunan_abone' => $okunanAbone,
                'gidilen_abone' => $gidilenAbone,
                'kalan_abone' => max(0, $toplamAbone - $gidilenAbone),
                'son_donem' => $sonDonemFormatted,
                'donem_sayisi' => count($donemler)
            ]
        ];

    } catch (\Exception $e) {
        $response['message'] = $e->getMessage();
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

// ======= DEFTER ÖZET RAPORU (Aylık Defter İstatistikleri) =======
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'defter-ozet-rapor') {
    header('Content-Type: application/json; charset=utf-8');
    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];

    try {
        $firmaId = $_SESSION['firma_id'] ?? 0;

        // Dönemleri belirle (aynı mantık)
        $donemler = [];
        $baslangicDonem = $_GET['baslangic_donem'] ?? '';
        $bitisDonem = $_GET['bitis_donem'] ?? '';

        if (!empty($baslangicDonem) && !empty($bitisDonem)) {
            $currentDonem = $baslangicDonem;
            while ($currentDonem <= $bitisDonem) {
                $donemler[] = $currentDonem;
                $year = (int) substr($currentDonem, 0, 4);
                $month = (int) substr($currentDonem, 4, 2);
                $month++;
                if ($month > 12) { $month = 1; $year++; }
                $currentDonem = $year . str_pad($month, 2, '0', STR_PAD_LEFT);
                if (count($donemler) > 48) break;
            }
        }

        if (isset($_GET['donemler']) && is_array($_GET['donemler'])) {
            foreach ($_GET['donemler'] as $d) {
                if (!empty($d)) $donemler[] = $d;
            }
        }

        $donemler = array_unique($donemler);
        sort($donemler);

        if (empty($donemler)) {
            $donemler = [date('Ym')];
        }

        $bolgeFilter = $_GET['bolge'] ?? '';
        $defterFilter = $_GET['defter'] ?? '';
        $ilceTipiFilter = $_GET['ilce_tipi'] ?? '';

        $ilceTipleri = ['Uzak İlçeler', 'Merkez', 'Yakın İlçeler'];
        $EndeksOkuma = new \App\Model\EndeksOkumaModel();

        // Prepare date variables
        $minDonem = min($donemler);
        $maxDonem = max($donemler);
        $startDateSql = substr((string)$minDonem, 0, 4) . '-' . substr((string)$minDonem, 4, 2) . '-01';
        $endDateSql = date('Y-m-t', strtotime(substr((string)$maxDonem, 0, 4) . '-' . substr((string)$maxDonem, 4, 2) . '-01'));
        $placeholders = implode(',', array_fill(0, count($donemler), '?'));

        // 1. tanimlamalar tablosundan tüm defterleri çek (toplam defter kaynağı)
        // bitis_tarihi NULL (aktif) VEYA seçilen dönem aralığında aktif olan defterleri getir
        $defterTanimStmt = $EndeksOkuma->db->prepare(
            "SELECT tur_adi, defter_bolge, defter_mahalle, defter_abone_sayisi,
                    baslangic_tarihi, bitis_tarihi
             FROM tanimlamalar
             WHERE firma_id = ? AND grup = 'defter_kodu' AND silinme_tarihi IS NULL
               AND (bitis_tarihi IS NULL OR bitis_tarihi >= ?)
             ORDER BY baslangic_tarihi DESC"
        );
        $defterTanimStmt->execute([$firmaId, $startDateSql]);
        $defterTanimRaw = $defterTanimStmt->fetchAll(PDO::FETCH_OBJ);

        // Defter tanımlarını key-based map'e dönüştür
        $defterTanimMap = []; // key: bolge|defter => latest tanım
        foreach ($defterTanimRaw as $dt) {
            $code = trim($dt->tur_adi);
            $region = trim($dt->defter_bolge ?: 'TANIMSIZ');
            if (empty($region)) $region = 'TANIMSIZ';
            $key = puantajTurkishUpper($region . '|' . $code);

            if (!isset($defterTanimMap[$key])) {
                $defterTanimMap[$key] = [
                    'bolge' => $region,
                    'defter' => $code,
                    'mahalle' => $dt->defter_mahalle ?: '',
                    'abone_sayisi' => (int) ($dt->defter_abone_sayisi ?: 0),
                    'baslangic' => $dt->baslangic_tarihi ?: '1900-01-01',
                    'bitis' => $dt->bitis_tarihi ?: '2099-12-31'
                ];
            }
        }

        // Filtreleri uygula
        $allDefters = [];
        foreach ($defterTanimMap as $key => $info) {
            if (!empty($bolgeFilter) && !puantajIsSameTurkishText($info['bolge'], $bolgeFilter)) continue;
            if (!empty($defterFilter) && !puantajIsSameTurkishText($info['defter'], $defterFilter)) continue;
            $allDefters[$key] = $info;
        }

        $sql = "SELECT bolge, defter, DATE_FORMAT(tarih, '%Y%m') as donem,
                        SUM(CASE WHEN sayac_durum NOT IN ('EVDE YOK', 'ABONE BULUNAMIYOR', 'DEPREMDE YIKILMIŞ') THEN okunan_abone_sayisi ELSE 0 END) as toplam_okunan,
                        SUM(okunan_abone_sayisi) as toplam_gidilen
                 FROM endeks_okuma
                 WHERE firma_id = ?
                   AND silinme_tarihi IS NULL
                   AND tarih BETWEEN ? AND ?
                   AND DATE_FORMAT(tarih, '%Y%m') IN ($placeholders)";

        $queryParams = [$firmaId, $startDateSql, $endDateSql];
        $queryParams = array_merge($queryParams, $donemler);

        if (!empty($bolgeFilter)) {
            $bolgeFilterUpper = puantajTurkishUpper($bolgeFilter);
            $sql .= " AND bolge IN (?, ?)";
            $queryParams[] = $bolgeFilter;
            $queryParams[] = $bolgeFilterUpper;
        }
        if (!empty($defterFilter)) {
            $defterFilterUpper = puantajTurkishUpper($defterFilter);
            $sql .= " AND defter IN (?, ?)";
            $queryParams[] = $defterFilter;
            $queryParams[] = $defterFilterUpper;
        }

        $sql .= " GROUP BY bolge, defter, DATE_FORMAT(tarih, '%Y%m')";

        $stmt = $EndeksOkuma->db->prepare($sql);
        $stmt->execute($queryParams);
        $rawData = $stmt->fetchAll(PDO::FETCH_OBJ);

        // Rapor alt limit ayarını al
        $SettingsModel = new \App\Model\SettingsModel();
        $altLimit = $SettingsModel->getAllSettingsAsKeyValue($firmaId)['defter_bazli_rapor_alt_limit'] ?? 0;

        // Okunan defter setini oluştur ve eksik defterleri allDefters'a ekle
        $okunanMap = [];
        foreach ($rawData as $row) {
            $donem = $row->donem;
            $bolgeName = trim($row->bolge ?: 'TANIMSIZ');
            $defterCode = trim($row->defter ?: '-');
            $key = puantajTurkishUpper($bolgeName . '|' . $defterCode);

            // ALT LİMİT KONTROLÜ
            if ($altLimit) {
                $currentAbone = isset($allDefters[$key]) ? $allDefters[$key]['abone_sayisi'] : 0;
                if (str_contains($altLimit, '%')) {
                    $percent = (float)str_replace('%', '', $altLimit);
                    $calculatedLimit = ($currentAbone * $percent) / 100;
                    if ((int)$row->toplam_okunan < $calculatedLimit) continue;
                } else {
                    if ((int)$row->toplam_okunan < (int)$altLimit) continue;
                }
            }
            
            if (!isset($okunanMap[$donem])) $okunanMap[$donem] = [];
            if (!isset($okunanMap[$donem][$key])) {
                $okunanMap[$donem][$key] = ['okunan' => 0, 'gidilen' => 0];
            }
            $okunanMap[$donem][$key]['okunan'] += (int) $row->toplam_okunan;
            $okunanMap[$donem][$key]['gidilen'] += (int) $row->toplam_gidilen;

            // Eğer bu defter tanımlarda yoksa, allDefters listesine ekle ki istatistiklere girsin
            if (!isset($allDefters[$key])) {
                continue;
            }
        }

        // 3. Sonuçları hesapla
        $genel = [];
        $bolgeData = [];
        $okunmayanDetay = [];
        $okunanDetay = [];
        $toplamDetay = [];

        foreach ($donemler as $donem) {
            if (!isset($genel[$donem])) {
                $genel[$donem] = ['toplam_defter' => 0, 'okunan_defter' => 0, 'okunmayan_defter' => 0, 'sub_toplam' => 0, 'sub_okunan' => 0, 'sub_gidilen' => 0];
            }

            // Bu dönem için okunanları takip etmek üzere bir kopya alalım
            $currentDonemOkunanMap = $okunanMap[$donem] ?? [];
            
            $bolgeTotals = [];    // [bolge => [toplam, okunan, okunmayan, sub_toplam, sub_okunan, sub_gidilen]]
            $bOkunmayanList = []; // [bolge => [defter listesi]]
            $bOkunanList = [];    // [bolge => [defter listesi]]
            $bToplamList = [];    // [bolge => [defter listesi]]

            foreach ($allDefters as $key => $info) {
                // Bu dönemde defter geçerli mi? (Tarih bazlı)
                $dStart = substr($donem, 0, 4) . '-' . substr($donem, 4, 2) . '-01';
                $dEnd = date('Y-m-t', strtotime($dStart));
                if ($info['baslangic'] > $dEnd || $info['bitis'] < $dStart) continue;

                $bolgeName = $info['bolge'] ?: 'TANIMSIZ';

                // İlçe tipi filtresi (Tutarlılık için hash bazlı atama)
                $hash = crc32($bolgeName);
                $assignedIlceTipi = $ilceTipleri[abs($hash) % count($ilceTipleri)];
                if (!empty($ilceTipiFilter) && $assignedIlceTipi !== $ilceTipiFilter) {
                    continue;
                }
                if (!isset($bolgeTotals[$bolgeName])) {
                    $bolgeTotals[$bolgeName] = [
                        'toplam_defter' => 0, 'okunan_defter' => 0, 'okunmayan_defter' => 0,
                        'sub_toplam' => 0, 'sub_okunan' => 0, 'sub_gidilen' => 0
                    ];
                }

                $bolgeTotals[$bolgeName]['toplam_defter']++;
                $genel[$donem]['toplam_defter']++;

                $itemAbone = $info['abone_sayisi'];
                $infoOkunan = $okunanMap[$donem][$key]['okunan'] ?? 0;
                $infoGidilen = $okunanMap[$donem][$key]['gidilen'] ?? 0;
                $isOkunan = $infoOkunan > 0;

                if ($isOkunan) {
                    $genel[$donem]['okunan_defter']++;
                    $bolgeTotals[$bolgeName]['okunan_defter']++;
                } else {
                    $genel[$donem]['okunmayan_defter']++;
                    $bolgeTotals[$bolgeName]['okunmayan_defter']++;
                }

                // Toplam abone (potansiyel) ve okunanları ekle
                $genel[$donem]['sub_toplam'] += $itemAbone;
                $genel[$donem]['sub_okunan'] += $infoOkunan;
                $genel[$donem]['sub_gidilen'] += $infoGidilen;

                $bolgeTotals[$bolgeName]['sub_toplam'] += $itemAbone;
                $bolgeTotals[$bolgeName]['sub_okunan'] += $infoOkunan;
                $bolgeTotals[$bolgeName]['sub_gidilen'] += $infoGidilen;

                // Bölgeye özel listeleri oluştur
                $item = [
                    'bolge' => $bolgeName,
                    'defter' => $info['defter'],
                    'mahalle' => $info['mahalle'],
                    'okunan' => $infoOkunan,
                    'okunmayan' => max(0, $itemAbone - $infoOkunan),
                    'gidilen' => $infoGidilen,
                    'abone_sayisi' => $itemAbone
                ];

                $bToplamList[$bolgeName][] = $item;

                if ($infoOkunan > 0) {
                    if (!isset($bOkunanList[$bolgeName])) $bOkunanList[$bolgeName] = [];
                    $bOkunanList[$bolgeName][] = $item;
                }
                
                if ($itemAbone > $infoOkunan) {
                    if (!isset($bOkunmayanList[$bolgeName])) $bOkunmayanList[$bolgeName] = [];
                    $bOkunmayanList[$bolgeName][] = $item;
                }

                // Bu key eşleşti, okunanMap'ten işaretleyelim
                unset($currentDonemOkunanMap[$key]);
            }

            // ======= KRİTİK: allDefters'ta OLMAYAN (TANIMSIZLAR) ama okunanMap'te KALANLARI EKLE =======
            foreach ($currentDonemOkunanMap as $remKey => $remStats) {
                $remParts = explode('|', $remKey);
                $remBolge = $remParts[0] ?: 'TANIMSIZ';

                // İlçe tipi filtresi (Tutarlılık için hash bazlı atama)
                $hash = crc32($remBolge);
                $assignedIlceTipi = $ilceTipleri[abs($hash) % count($ilceTipleri)];
                if (!empty($ilceTipiFilter) && $assignedIlceTipi !== $ilceTipiFilter) {
                    continue;
                }

                $genel[$donem]['sub_okunan'] += $remStats['okunan'];
                $genel[$donem]['sub_gidilen'] += $remStats['gidilen'];
                
                $remItem = [
                    'bolge' => $remBolge,
                    'defter' => $remParts[1] ?? '-',
                    'mahalle' => 'TANIMSIZ',
                    'okunan' => $remStats['okunan'],
                    'okunmayan' => 0,
                    'gidilen' => $remStats['gidilen'],
                    'abone_sayisi' => 0
                ];

                if (!isset($bolgeTotals[$remBolge])) {
                    $bolgeTotals[$remBolge] = ['toplam_defter' => 0, 'okunan_defter' => 0, 'okunmayan_defter' => 0, 'sub_toplam' => 0, 'sub_okunan' => 0, 'sub_gidilen' => 0];
                }

                // EKSİK OLAN SAYAÇLARI BURADA ARTTIRALIM
                $genel[$donem]['toplam_defter']++;
                $bolgeTotals[$remBolge]['toplam_defter']++;
                if ($remStats['okunan'] > 0) {
                    $genel[$donem]['okunan_defter']++;
                    $bolgeTotals[$remBolge]['okunan_defter']++;
                } else {
                    $genel[$donem]['okunmayan_defter']++;
                    $bolgeTotals[$remBolge]['okunmayan_defter']++;
                }

                $bolgeTotals[$remBolge]['sub_okunan'] += $remStats['okunan'];
                $bolgeTotals[$remBolge]['sub_gidilen'] += $remStats['gidilen'];
                
                if (!isset($bToplamList[$remBolge])) $bToplamList[$remBolge] = [];
                $bToplamList[$remBolge][] = $remItem;
                
                if ($remStats['okunan'] > 0) {
                    if (!isset($bOkunanList[$remBolge])) $bOkunanList[$remBolge] = [];
                    $bOkunanList[$remBolge][] = $remItem;
                }
            }

            // Kalan abone hesapla
            $genel[$donem]['sub_kalan'] = max(0, $genel[$donem]['sub_toplam'] - $genel[$donem]['sub_okunan']);

            // Oran hesapla
            $genel[$donem]['oran'] = $genel[$donem]['toplam_defter'] > 0 ? round(($genel[$donem]['okunan_defter'] / $genel[$donem]['toplam_defter']) * 100, 1) : 0;
            $genel[$donem]['sub_oran'] = $genel[$donem]['sub_toplam'] > 0 ? round(($genel[$donem]['sub_okunan'] / $genel[$donem]['sub_toplam']) * 100, 1) : 0;

            // Bölge verileri
            foreach ($bolgeTotals as $bName => &$bStat) {
                $bStat['sub_kalan'] = max(0, $bStat['sub_toplam'] - $bStat['sub_okunan']);
                $bStat['oran'] = $bStat['toplam_defter'] > 0 ? round(($bStat['okunan_defter'] / $bStat['toplam_defter']) * 100, 1) : 0;
                $bStat['sub_oran'] = $bStat['sub_toplam'] > 0 ? round(($bStat['sub_okunan'] / $bStat['sub_toplam']) * 100, 1) : 0;
                $bolgeData[$bName][$donem] = $bStat;
            }

            $okunmayanDetay[$donem] = $bOkunmayanList;
            $okunanDetay[$donem] = $bOkunanList;
            $toplamDetay[$donem] = $bToplamList;
        }

        // Bölgeleri sırala
        ksort($bolgeData);

        // Nihai toplamı detat listesinden çekelim ki hata payı kalmasın
        $lastDonem = !empty($donemler) ? end($donemler) : null;
        $finalToplamDefter = 0;
        if ($lastDonem && isset($toplamDetay[$lastDonem])) {
            foreach ($toplamDetay[$lastDonem] as $bName => $list) {
                $finalToplamDefter += count($list);
            }
        }

        $response = [
            'status' => 'success',
            'donemler' => $donemler,
            'genel' => $genel,
            'bolge' => $bolgeData,
            'okunmayan_detay' => $okunmayanDetay,
            'okunan_detay' => $okunanDetay,
            'toplam_detay' => $toplamDetay,
            'summary' => [
                'toplam_bolge' => count($bolgeData),
                'toplam_defter' => $finalToplamDefter,
                'donem_sayisi' => count($donemler)
            ]
        ];

    } catch (\Exception $e) {
        $response['message'] = $e->getMessage();
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

// ======= OKUMA GÜN SAYILARI RAPORU =======
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'okuma-gun-sayilari') {
    header('Content-Type: application/json; charset=utf-8');
    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];

    try {
        $firmaId = $_SESSION['firma_id'] ?? 0;

        // Dönemleri belirle (defter-bazli-rapor ile aynı mantık)
        $donemler = [];
        $baslangicDonem = $_GET['baslangic_donem'] ?? '';
        $bitisDonem = $_GET['bitis_donem'] ?? '';

        if (!empty($baslangicDonem) && !empty($bitisDonem)) {
            $currentDonem = $baslangicDonem;
            while ($currentDonem <= $bitisDonem) {
                $donemler[] = $currentDonem;
                $year = (int) substr($currentDonem, 0, 4);
                $month = (int) substr($currentDonem, 4, 2);
                $month++;
                if ($month > 12) {
                    $month = 1;
                    $year++;
                }
                $currentDonem = $year . str_pad($month, 2, '0', STR_PAD_LEFT);
                if (count($donemler) > 48)
                    break;
            }
        }

        if (isset($_GET['donemler']) && is_array($_GET['donemler'])) {
            foreach ($_GET['donemler'] as $d) {
                if (!empty($d))
                    $donemler[] = $d;
            }
        }

        $donemler = array_unique($donemler);
        sort($donemler);

        if (empty($donemler)) {
            $donemler = [date('Ym')];
        }

        $bolge = $_GET['bolge'] ?? '';
        $defterFilter = $_GET['defter'] ?? '';

        $EndeksOkuma = new \App\Model\EndeksOkumaModel();
        $TanimlamalarModel = new \App\Model\TanimlamalarModel();

        // 1. endeks_okuma'dan bolge + defter + dönem bazlı okuma tarihlerini çek
        $minDonem = min($donemler);
        $maxDonem = max($donemler);
        $startDateSql = substr((string)$minDonem, 0, 4) . '-' . substr((string)$minDonem, 4, 2) . '-01';
        $endDateSql = date('Y-m-t', strtotime(substr((string)$maxDonem, 0, 4) . '-' . substr((string)$maxDonem, 4, 2) . '-01'));
        $placeholders = implode(',', array_fill(0, count($donemler), '?'));

        $sql = "SELECT bolge, defter, DATE_FORMAT(tarih, '%Y%m') as donem,
                       MAX(tarih) as okuma_tarihi,
                       SUM(okunan_abone_sayisi) as toplam_okunan
                FROM endeks_okuma
                WHERE firma_id = ?
                  AND silinme_tarihi IS NULL
                  AND defter IS NOT NULL AND defter != ''
                  AND tarih BETWEEN ? AND ?
                  AND DATE_FORMAT(tarih, '%Y%m') IN ($placeholders)";

        $queryParams = [$firmaId, $startDateSql, $endDateSql];
        $queryParams = array_merge($queryParams, $donemler);

        if (!empty($bolge)) {
            $bolgeUpper = puantajTurkishUpper($bolge);
            $sql .= " AND bolge IN (?, ?)";
            $queryParams[] = $bolge;
            $queryParams[] = $bolgeUpper;
        }

        if (!empty($defterFilter)) {
            $defterUpper = puantajTurkishUpper($defterFilter);
            $sql .= " AND defter IN (?, ?)";
            $queryParams[] = $defterFilter;
            $queryParams[] = $defterUpper;
        }

        $sql .= " GROUP BY bolge, defter, DATE_FORMAT(tarih, '%Y%m')
                   ORDER BY bolge, defter, donem";

        $stmt = $EndeksOkuma->db->prepare($sql);
        $stmt->execute($queryParams);
        $rawData = $stmt->fetchAll(PDO::FETCH_OBJ);

        // 2. tanimlamalar tablosundan defter_kodu bilgilerini al
        // bitis_tarihi NULL (aktif) VEYA seçilen dönem aralığında aktif olan defterleri getir
        $defterTanimStmt = $EndeksOkuma->db->prepare(
            "SELECT tur_adi, defter_bolge, defter_mahalle, defter_abone_sayisi, 
                    baslangic_tarihi, bitis_tarihi
             FROM tanimlamalar
             WHERE firma_id = ? AND grup = 'defter_kodu' AND silinme_tarihi IS NULL
               AND (bitis_tarihi IS NULL OR bitis_tarihi >= ?)
             ORDER BY baslangic_tarihi DESC"
        );
        $defterTanimStmt->execute([$firmaId, $startDateSql]);
        $defterTanimRaw = $defterTanimStmt->fetchAll(PDO::FETCH_OBJ);

        // Defter kodu → [tanım listesi] map'i oluştur
        $defterTanimListMap = [];
        foreach ($defterTanimRaw as $dt) {
            $code = trim($dt->tur_adi);
            $region = trim($dt->defter_bolge ?: '');
            $key = puantajTurkishUpper($region . '|' . $code);
            
            if (!isset($defterTanimListMap[$key])) {
                $defterTanimListMap[$key] = [];
            }
            $defterTanimListMap[$key][] = [
                'ilce' => $region,
                'mahalle' => $dt->defter_mahalle ?: '',
                'abone_sayisi' => (int) ($dt->defter_abone_sayisi ?: 0),
                'baslangic' => $dt->baslangic_tarihi ?: '1900-01-01',
                'bitis' => $dt->bitis_tarihi ?: '2099-12-31'
            ];
        }

        // 3. Verileri bolge + defter bazlı organize et
        $organized = []; // key: bolge|defter

        // 1. Önce tanımlı olan tüm defterleri ekle (Okuma olmasa bile görünsünler)
        foreach ($defterTanimListMap as $key => $tanimList) {
            $parts = explode('|', $key);
            $tBolge = $parts[0];
            $tDefter = $parts[1];

            // Filtreleri uygula (Bölge ve Defter) - Türkçe büyük/küçük harf duyarsız
            if (!empty($bolge) && !puantajIsSameTurkishText($tBolge, $bolge))
                continue;
            if (!empty($defterFilter) && !puantajIsSameTurkishText($tDefter, $defterFilter))
                continue;

            $latest = $tanimList[0]; // En güncel tanım
            $organized[$key] = [
                'bolge' => $tBolge,
                'defter' => $tDefter,
                'ilce' => $tBolge,
                'mahalle' => $latest['mahalle'],
                'abone_sayisi' => $latest['abone_sayisi'],
                'donemler' => []
            ];
        }

        // Rapor alt limit ayarını al
        $SettingsModel = new \App\Model\SettingsModel();
        $altLimit = $SettingsModel->getAllSettingsAsKeyValue($firmaId)['defter_bazli_rapor_alt_limit'] ?? 0;

        // 2. Şimdi okuma tarihlerini işle
        foreach ($rawData as $row) {
            $bolgeName = trim($row->bolge ?: 'TANIMSIZ');
            $defter = trim($row->defter ?: '-');

            $key = puantajTurkishUpper($bolgeName . '|' . $defter);

            if (!isset($organized[$key])) {
                continue;
            }
            
            // Bu okuma tarihi için aktif olan tanımı bul
            $activeTanim = null;
            if (isset($defterTanimListMap[$key])) {
                foreach ($defterTanimListMap[$key] as $t) {
                    if ($row->okuma_tarihi >= $t['baslangic'] && $row->okuma_tarihi <= $t['bitis']) {
                        $activeTanim = $t;
                        break;
                    }
                }
                if (!$activeTanim) $activeTanim = $defterTanimListMap[$key][0];
            }

            $currentAbone = $activeTanim ? $activeTanim['abone_sayisi'] : 0;

            // ALT LİMİT KONTROLÜ
            if ($altLimit) {
                if (str_contains($altLimit, '%')) {
                    $percent = (float)str_replace('%', '', $altLimit);
                    $calculatedLimit = ($currentAbone * $percent) / 100;
                    if ((int)$row->toplam_okunan < $calculatedLimit) continue;
                } else {
                    if ((int)$row->toplam_okunan < (int)$altLimit) continue;
                }
            }

            if ($activeTanim && (empty($organized[$key]['mahalle']) || $organized[$key]['abone_sayisi'] == 0)) {
                $organized[$key]['mahalle'] = $activeTanim['mahalle'];
                $organized[$key]['abone_sayisi'] = $activeTanim['abone_sayisi'];
            }

            $organized[$key]['donemler'][$row->donem] = [
                'okuma_tarihi_raw' => $row->okuma_tarihi,
                'okuma_tarihi' => date('d.m.Y', strtotime($row->okuma_tarihi))
            ];
        }

        // İlçe tipi ataması (hash bazlı, Tab 1 ile aynı mantık)
        $ilceTipleri = ['Uzak İlçeler', 'Merkez', 'Yakın İlçeler'];

        // 4. FARK hesapla (ardışık dönemler arasındaki gün farkı)
        $resultData = [];
        foreach ($organized as $key => $item) {
            $bolgeName = $item['bolge'];
            $hash = crc32($bolgeName);
            $assignedIlceTipi = $ilceTipleri[abs($hash) % count($ilceTipleri)];

            $rowData = [
                'ilce_tipi' => $assignedIlceTipi,
                'bolge' => $bolgeName,
                'defter' => $item['defter'],
                'mahalle' => $item['mahalle'],
                'abone_sayisi' => $item['abone_sayisi'],
                'donemler' => []
            ];

            $projectStartDate = new DateTime('2025-10-31');
            $prevDate = clone $projectStartDate;
            
            foreach ($donemler as $donem) {
                $donemInfo = $item['donemler'][$donem] ?? null;
                if ($donemInfo && !empty($donemInfo['okuma_tarihi_raw'])) {
                    $currentDate = new DateTime($donemInfo['okuma_tarihi_raw']);
                    $interval = $prevDate->diff($currentDate);
                    $fark = (int) $interval->days;

                    $rowData['donemler'][$donem] = [
                        'okuma_tarihi' => $donemInfo['okuma_tarihi'],
                        'okuma_tarihi_raw' => $donemInfo['okuma_tarihi_raw'],
                        'fark' => $fark
                    ];
                    $prevDate = $currentDate;
                } else {
                    // Okuma yoksa, projenin başlangıcından veya son okumadan bu dönemin sonuna kadar olan farkı hesapla
                    $year = substr($donem, 0, 4);
                    $month = substr($donem, 4, 2);
                    $periodEndDate = new DateTime("$year-$month-01");
                    $periodEndDate->modify('last day of this month');
                    
                    // Eğer dönem gelecekteyse veya henüz bitmemişse bugünü baz alalım
                    $now = new DateTime();
                    $referenceDate = ($periodEndDate > $now) ? $now : $periodEndDate;
                    
                    $fark = null;
                    if ($referenceDate > $prevDate) {
                        $interval = $prevDate->diff($referenceDate);
                        $fark = (int) $interval->days;
                    }

                    $rowData['donemler'][$donem] = [
                        'okuma_tarihi' => '',
                        'okuma_tarihi_raw' => '',
                        'fark' => $fark
                    ];
                    // prevDate değişmez, boş dönem fark hesabını bir sonraki okumaya kadar taşır
                }
            }

            $resultData[] = $rowData;
        }

        // 5. Bölge > İlçe Tipi > Defter sıralaması
        usort($resultData, function ($a, $b) {
            $cmp = strcmp((string) ($a['bolge'] ?? ''), (string) ($b['bolge'] ?? ''));
            if ($cmp !== 0) return $cmp;
            $cmp = strcmp((string) ($a['ilce_tipi'] ?? ''), (string) ($b['ilce_tipi'] ?? ''));
            if ($cmp !== 0) return $cmp;
            $cmp = strcmp((string) ($a['mahalle'] ?? ''), (string) ($b['mahalle'] ?? ''));
            if ($cmp !== 0) return $cmp;
            return strcmp((string) ($a['defter'] ?? ''), (string) ($b['defter'] ?? ''));
        });

        // Bölge listesini çıkar
        $bolgeSet = [];
        foreach ($resultData as $row) {
            if (!empty($row['bolge'])) {
                $bolgeSet[$row['bolge']] = true;
            }
        }

        $response = [
            'status' => 'success',
            'data' => $resultData,
            'donemler' => $donemler,
            'summary' => [
                'toplam_defter' => count($resultData),
                'toplam_bolge' => count($bolgeSet),
                'donem_sayisi' => count($donemler)
            ]
        ];

    } catch (\Exception $e) {
        $response['message'] = $e->getMessage();
    }

    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'report-settings-kaydet') {
    $response = ['status' => 'error', 'message' => 'Bilinmeyen hata'];
    try {
        $Settings = new \App\Model\SettingsModel();
        $settingsToUpdate = [
            'ekip_aralik_okuma' => $_POST['ekip_aralik_okuma'] ?? '',
            'ekip_aralik_kesme' => $_POST['ekip_aralik_kesme'] ?? '',
            'ekip_aralik_kesme_merkez' => $_POST['ekip_aralik_kesme_merkez'] ?? '',
            'ekip_aralik_kesme_ilce' => $_POST['ekip_aralik_kesme_ilce'] ?? '',
            'ekip_aralik_sayac_degisimi' => $_POST['ekip_aralik_sayac_degisimi'] ?? '',
            'ekip_aralik_kacak_kontrol' => $_POST['ekip_aralik_kacak_kontrol'] ?? '',
            'ekip_aralik_muhurleme' => $_POST['ekip_aralik_muhurleme'] ?? '',
            'dusulecek_is_turu' => $_POST['dusulecek_is_turu'] ?? 'Ödeme Yaptırıldı'
        ];

        $result = $Settings->upsertMultipleSettings($settingsToUpdate, $_SESSION['firma_id'] ?? null);
        $response = ['status' => $result ? 'success' : 'error', 'message' => $result ? 'Ayarlar başarıyla kaydedildi.' : 'Ayarlar kaydedilirken hata oluştu.'];
    } catch (Exception $e) {
        $response['message'] = $e->getMessage();
    }
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

// ===================================================================================================
// ONLINE QUERY ACTIONS (SEPARATED BY TYPE)
// ===================================================================================================

function handleOnlineSorgu($sorguTuru) {
    ob_start();
    header('Content-Type: application/json; charset=utf-8');

    if (($_SESSION["firma_kodu"] ?? 17) != 17) {
        echo json_encode(['status' => 'error', 'message' => 'API sorgulaması şu an sadece Firma Kodu 17 için desteklenmektedir.']);
        exit;
    }

    try {
        ini_set('memory_limit', '512M');
        $ilkFirma = $_POST['ilk_firma'] ?? ((new \App\Model\FirmaModel())->guncelFirmaKodu((int) ($_SESSION['firma_id'] ?? 0)));
        $sonFirma = $_POST['son_firma'] ?? ((new \App\Model\FirmaModel())->guncelFirmaKodu((int) ($_SESSION['firma_id'] ?? 0)));
        if (trim((string) $ilkFirma) === '' || trim((string) $sonFirma) === '') {
            echo json_encode(['status' => 'error', 'message' => 'Firma kodu boş. Lütfen İlk Firma ve Son Firma alanlarını doldurun veya firma kartına firma kodu girin.']);
            exit;
        }
        $baslangicTarihiRaw = $_POST['baslangic_tarihi'] ?? date('Y-m-d');
        $bitisTarihiRaw = $_POST['bitis_tarihi'] ?? date('Y-m-d');

        $baslangicTarihi = \App\Helper\Date::convertExcelDate($baslangicTarihiRaw, 'Y-m-d') ?: date('Y-m-d');
        $bitisTarihi = \App\Helper\Date::convertExcelDate($bitisTarihiRaw, 'Y-m-d') ?: date('Y-m-d');

        $firmaId = $_SESSION['firma_id'] ?? 0;
        $Settings = new \App\Model\SettingsModel();

        // CONCURRENCY LOCK
        $lockKey = 'lock_online_sorgu_' . $sorguTuru . '_' . $firmaId;
        $activeLock = $Settings->getSettings($lockKey);
        $currentUserId = $_SESSION['user_id'] ?? 0;

        if (!empty($activeLock)) {
            $lockParts = explode('|', $activeLock);
            $lockTime = strtotime($lockParts[0]);
            if ((time() - $lockTime) < 600) {
                throw new Exception("Şu anda devam eden bir sorgulama işlemi bulunuyor.");
            }
        }
        $Settings->upsertSetting($lockKey, date('Y-m-d H:i:s') . '|' . $currentUserId);

        $yeniKayit = 0;
        $apiData = [];
        $begin = new DateTime($baslangicTarihi);
        $end = new DateTime($bitisTarihi);
        $end->modify('+1 day');
        $daterange = new DatePeriod($begin, new DateInterval('P1D'), $end);

        set_time_limit(1800);
        ini_set('max_execution_time', 1800);

        $service = null;
        if ($sorguTuru === 'KESME_ACMA') $service = new KesmeAcmaService();
        elseif ($sorguTuru === 'ENDEKS_OKUMA') $service = new EndeskOkumaService();
        elseif ($sorguTuru === 'SAYAC_DEGISIM') $service = new SayacDegisimService();

        if (!$service) throw new Exception("Geçersiz servis.");

        foreach ($daterange as $date) {
            $currentDateAPI = $date->format('d/m/Y');
            $offset = 0; $limit = 500; $hasMore = true;
            while ($hasMore) {
                if ($sorguTuru === 'SAYAC_DEGISIM') $apiResponse = $service->getData($currentDateAPI, $currentDateAPI, $limit, $offset);
                else $apiResponse = $service->getData($currentDateAPI, $currentDateAPI, $ilkFirma, $sonFirma, $limit, $offset);
                
                if (!($apiResponse['success'] ?? false)) break;

                $batchData = $apiResponse['data']['data'] ?? [];
                if (empty($batchData)) { $hasMore = false; }
                else {
                    foreach ($batchData as $item) {
                        $item['TARIH_NORM'] = $date->format('Y-m-d');
                        $apiData[] = $item;
                    }
                    if (count($batchData) < $limit) $hasMore = false;
                    else $offset += $limit;
                }
                if ($offset >= 5000) break;
            }
        }

        $Tanimlamalar = new \App\Model\TanimlamalarModel();
        $Puantaj = new \App\Model\PuantajModel(); 

        // Cache Mapping Data
        $stmtAllEkip = $Puantaj->db->prepare("SELECT id, tur_adi FROM tanimlamalar WHERE grup = 'ekip_kodu' AND silinme_tarihi IS NULL");
        $stmtAllEkip->execute();
        $ekipKodlariByNo = [];
        while ($ek = $stmtAllEkip->fetch(PDO::FETCH_ASSOC)) {
            $teamNo = \App\Helper\EkipHelper::extractTeamNo(trim($ek['tur_adi']));
            if ($teamNo > 0) $ekipKodlariByNo[$teamNo] = $ek['id'];
        }

        $stmtAllPersonel = $Puantaj->db->prepare("SELECT id, ekip_no FROM personel WHERE silinme_tarihi IS NULL");
        $stmtAllPersonel->execute();
        $personelByEkip = [];
        while ($p = $stmtAllPersonel->fetch(PDO::FETCH_ASSOC)) {
            if (($p['ekip_no'] ?? 0) > 0) $personelByEkip[$p['ekip_no']] = $p['id'];
        }

        $stmtAllHist = $Puantaj->db->prepare("SELECT ekip_kodu_id, personel_id, baslangic_tarihi, bitis_tarihi FROM personel_ekip_gecmisi WHERE firma_id = ?");
        $stmtAllHist->execute([$firmaId]);
        $ekipGecmisi = [];
        while ($h = $stmtAllHist->fetch(PDO::FETCH_ASSOC)) { $ekipGecmisi[$h['ekip_kodu_id']][] = $h; }

        $insertBatch = [];
        $targetTable = 'yapilan_isler_sorgu';
        if ($sorguTuru === 'ENDEKS_OKUMA') $targetTable = 'endeks_okuma_sorgu';
        elseif ($sorguTuru === 'SAYAC_DEGISIM') $targetTable = 'sayac_degisim_sorgu';

        foreach ($apiData as $veri) {
            $normDate = $veri['TARIH_NORM'];
            $ekipKoduStr = ($sorguTuru === 'ENDEKS_OKUMA') ? trim($veri['OKUYUCUADI'] ?? '') : trim($veri['EKIP'] ?? '');

            $defId = 0;
            $ekipNo = \App\Helper\EkipHelper::extractTeamNo($ekipKoduStr);
            if ($ekipNo > 0) $defId = $ekipKodlariByNo[$ekipNo] ?? 0;

            $personelId = 0;
            if ($defId > 0) {
                if (isset($ekipGecmisi[$defId])) {
                    foreach ($ekipGecmisi[$defId] as $hist) {
                        if ($hist['baslangic_tarihi'] <= $normDate && ($hist['bitis_tarihi'] === null || $hist['bitis_tarihi'] >= $normDate)) {
                            $personelId = $hist['personel_id'];
                            break;
                        }
                    }
                }
                if (!$personelId) $personelId = $personelByEkip[$defId] ?? 0;
            }

            if ($sorguTuru === 'KESME_ACMA') {
                $isEmriTipi = trim($veri['ISEMRITIPI'] ?? '');
                $isEmriSonucu = trim($veri['SONUC'] ?? '');
                if (empty($isEmriTipi)) continue;

                $itemBolge = trim($veri['BOLGE'] ?? '');
                $itemDefter = trim($veri['DEFTER'] ?? '');
                $beldelerDefterList = ['939', '944', '946', '950', '951', '952', '986', '1011', '1039', '1060', '1201', '1202', '1203', '1204', '1205', '1250', '1251', '1252', '1253', '1254', '1255', '1256', '1258'];
                if (in_array(ltrim($itemDefter, '0'), $beldelerDefterList)) {
                    $itemBolge = 'BELDELER';
                }

                $existingTur = $Tanimlamalar->isEmriSonucu($isEmriTipi, $isEmriSonucu);
                $isEmriSonucuId = $existingTur ? $existingTur->id : 0;
                if (!$isEmriSonucuId && (!empty($isEmriTipi) || !empty($isEmriSonucu))) {
                    $encryptedId = $Tanimlamalar->saveWithAttr(['firma_id'=>$firmaId, 'grup'=>'is_turu', 'tur_adi'=>$isEmriTipi, 'is_emri_sonucu'=>$isEmriSonucu, 'aciklama'=>"Online sorgu"]);
                    $isEmriSonucuId = \App\Helper\Security::decrypt($encryptedId);
                }
                $islemId = md5($normDate .'|'. $ekipKoduStr .'|'. $isEmriTipi .'|'. $isEmriSonucu .'|'. ($veri['ISEMRI_NO'] ?? ''));
                $insertBatch[] = [$islemId, $personelId, $defId, $firmaId, $isEmriSonucuId, $isEmriTipi, $ekipKoduStr, $isEmriSonucu, $veri['SONUCLANMIS'] ?? 0, $veri['ACIK'] ?? 0, $normDate];
            } elseif ($sorguTuru === 'ENDEKS_OKUMA') {
                $itemBolge = trim($veri['BOLGE'] ?? '');
                $itemDefter = trim($veri['DEFTER'] ?? '');
                $okuyucuNo = trim($veri['OKUYUCUNO'] ?? '');
                $sayacDurum = trim($veri['SAYACDURUM'] ?? '');
                
                // BELDELER mapping: Certain books in ONİKİŞUBAT are actually BELDELER
                $beldelerDefterList = ['939', '944', '946', '950', '951', '952', '986', '1011', '1039', '1060', '1201', '1202', '1203', '1204', '1205', '1250', '1251', '1252', '1253', '1254', '1255', '1256', '1258'];
                if (in_array(ltrim($itemDefter, '0'), $beldelerDefterList)) {
                    $itemBolge = 'BELDELER';
                }

                $islemId = md5($normDate .'|'. $itemBolge .'|'. $itemDefter .'|'. $okuyucuNo .'|'. $sayacDurum);
                $okunan = (int)($veri['ABONE_SAYISI'] ?? 0);
                if ($okunan === 0) continue;
                $insertBatch[] = [$islemId, $firmaId, $personelId, $defId, $normDate, $itemBolge, $itemDefter, $okunan, $sayacDurum, $veri['OKUYUCUADI'] ?? '', date('Y-m-d H:i:s')];
            } elseif ($sorguTuru === 'SAYAC_DEGISIM') {
                $itemBolge = trim($veri['BOLGE'] ?? '');
                $itemDefter = trim($veri['DEFTER'] ?? '');
                
                // BELDELER mapping
                $beldelerDefterList = ['939', '944', '946', '950', '951', '952', '986', '1011', '1039', '1060', '1201', '1202', '1203', '1204', '1205', '1250', '1251', '1252', '1253', '1254', '1255', '1256', '1258'];
                if (in_array(ltrim($itemDefter, '0'), $beldelerDefterList)) {
                    $itemBolge = 'BELDELER';
                }

                $islemId = md5($normDate .'|'. $ekipKoduStr .'|'. ($veri['ISEMRI_NO'] ?? ''));
                $insertBatch[] = [$islemId, $firmaId, $personelId, 1, $defId, $veri['ISEMRI_NO'] ?? '', $veri['ABONE_NO'] ?? '', $veri['ISEMRI_SEBEP'] ?? '', $ekipKoduStr, $veri['MEMUR'] ?? '', '', $itemBolge, $veri['ISEMRI_SONUCU'] ?? '', '', $veri['TAKILAN_SAYACNO'] ?? '', 0, date('Y-m-d H:i:s'), $normDate];
            }
            $yeniKayit++;
        }

        $Puantaj->db->beginTransaction();
        $Puantaj->db->prepare("DELETE FROM $targetTable WHERE firma_id = ? AND tarih BETWEEN ? AND ?")->execute([$firmaId, $baslangicTarihi, $bitisTarihi]);

        if (!empty($insertBatch)) {
            $chunks = array_chunk($insertBatch, 500);
            foreach ($chunks as $chunk) {
                if ($sorguTuru === 'KESME_ACMA') {
                    $cols = "islem_id, personel_id, ekip_kodu_id, firma_id, is_emri_sonucu_id, is_emri_tipi, ekip_kodu, is_emri_sonucu, sonuclanmis, acik_olanlar, tarih";
                    $placeholders = implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?,?,?)'));
                } elseif ($sorguTuru === 'ENDEKS_OKUMA') {
                    $cols = "islem_id, firma_id, personel_id, ekip_kodu_id, tarih, bolge, defter, okunan_abone_sayisi, sayac_durum, kullanici_adi, kayit_tarihi";
                    $placeholders = implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?,?,?)'));
                } elseif ($sorguTuru === 'SAYAC_DEGISIM') {
                    $cols = "islem_id, firma_id, personel_id, is_sayisi, ekip_kodu_id, isemri_no, abone_no, isemri_sebep, ekip, memur, sonuclandiran_kullanici, bolge, isemri_sonucu, sonuc_aciklama, takilan_sayacno, zimmet_dusuldu, kayit_tarihi, tarih";
                    $placeholders = implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'));
                }
                $sql = "INSERT INTO $targetTable ($cols) VALUES $placeholders";
                $Puantaj->db->prepare($sql)->execute(array_merge(...$chunk));
            }
        }
        $Puantaj->db->commit();
        $response = ['status' => 'success', 'message' => "$yeniKayit kayıt başarıyla güncellendi."];
    } catch (Exception $e) { 
        $response = ['status' => 'error', 'message' => $e->getMessage()]; 
    }
    finally { if (isset($Settings) && isset($lockKey)) $Settings->upsertSetting($lockKey, ''); }
    
    ob_end_clean();
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'online-sorgu-kesme-acma') handleOnlineSorgu('KESME_ACMA');
    if ($_POST['action'] === 'online-endeks-sorgula') handleOnlineSorgu('ENDEKS_OKUMA');
    if ($_POST['action'] === 'online-sayac-sorgula') handleOnlineSorgu('SAYAC_DEGISIM');
}

// ---------------------------------------------------------------------------------------------------
// DATATABLES FOR SORGULAMA TABS
// ---------------------------------------------------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get-puantaj-sorgu-datatable') {
    $Puantaj = new PuantajModel('yapilan_isler_sorgu');
    $startDate = $_GET['start_date'] ?? date('Y-m-d');
    $endDate = $_GET['end_date'] ?? date('Y-m-d');
    $ekipKodu = $_GET['ekip_kodu'] ?? '';
    $workType = $_GET['work_type'] ?? '';
    $workResult = $_GET['work_result'] ?? '';
    $sorguTuru = $_GET['sorgu_turu'] ?? '';
    $region = $_GET['region'] ?? '';
    $defter = $_GET['defter'] ?? '';
    $response = $Puantaj->getDataTable($_GET, $startDate, $endDate, $ekipKodu, $workType, $workResult, $sorguTuru, $region, $defter);
    $response['data'] = array_map(function($row) {
        return [
            'id' => $row->id,
            'checkbox' => '<div class="form-check"><input class="form-check-input row-check" type="checkbox" value="'.$row->id.'"></div>',
            'tarih' => \App\Helper\Date::dmY($row->tarih),
            'ekip_kodu' => $row->ekip_kodu_adi ?: ($row->ekip_kodu ?: '-'),
            'personel_adi' => $row->personel_adi ?: 'Eşleşmedi',
            'is_emri_tipi' => $row->is_emri_tipi,
            'is_emri_sonucu' => $row->is_emri_sonucu,
            'ucret_durumu' => ($row->ucret > 0) ? '<span class="badge bg-success">Ücretli</span>' : '<span class="badge bg-danger">Ücretsiz</span>',
            'sonuclanmis' => $row->sonuclanmis,
            'acik_olanlar' => $row->acik_olanlar
        ];
    }, $response['data']);
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get-endeks-sorgu-datatable') {
    $Model = new \App\Model\EndeksOkumaModel('endeks_okuma_sorgu');
    $startDate = $_GET['start_date'] ?? date('Y-m-d');
    $endDate = $_GET['end_date'] ?? date('Y-m-d');
    $personelId = $_GET['ekip_kodu'] ?? ''; 
    $region = $_GET['region'] ?? '';
    $defter = $_GET['defter'] ?? '';
    $response = $Model->getDataTable($_GET, $startDate, $endDate, $personelId, $region, $defter);
    $response['data'] = array_map(function($row) {
        return [
            'id' => $row->id,
            'checkbox' => '<div class="form-check"><input class="form-check-input row-check" type="checkbox" value="'.$row->id.'"></div>',
            'tarih' => \App\Helper\Date::dmY($row->tarih),
            'defter' => $row->defter,
            'bolge' => $row->bolge,
            'ekip_kodu_adi' => $row->ekip_kodu_adi,
            'personel_adi' => $row->personel_adi ?: 'Eşleşmedi',
            'okunan_abone_sayisi' => $row->okunan_abone_sayisi,
            'sayac_durum' => $row->sayac_durum
        ];
    }, $response['data']);
    echo json_encode($response);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get-sayac-sorgu-datatable') {
    $Model = new \App\Model\SayacDegisimModel('sayac_degisim_sorgu');
    $startDate = $_GET['start_date'] ?? date('Y-m-d');
    $endDate = $_GET['end_date'] ?? date('Y-m-d');
    $ekipKodu = $_GET['ekip_kodu'] ?? ''; 
    $region = $_GET['region'] ?? '';
    $response = $Model->getDataTable($_GET, $startDate, $endDate, $ekipKodu, $region);
    $response['data'] = array_map(function($row) {
        return [
            'id' => $row->id,
            'checkbox' => '<div class="form-check"><input class="form-check-input row-check" type="checkbox" value="'.$row->id.'"></div>',
            'kayit_tarihi' => \App\Helper\Date::dmYHis($row->kayit_tarihi, 'd.m.Y H:i'),
            'ekip_kodu_adi' => $row->ekip_kodu_adi,
            'personel_adi' => $row->personel_adi ?: 'Eşleşmedi',
            'bolge' => $row->bolge,
            'isemri_sebep' => $row->isemri_sebep,
            'isemri_sonucu' => $row->isemri_sonucu,
            'abone_no' => $row->abone_no,
            'takilan_sayacno' => $row->takilan_sayacno
        ];
    }, $response['data']);
    echo json_encode($response);
    exit;
}

// Generic Management Actions for Sorgu Tabs
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'sorgu-sil-generic') {
    $id = $_POST['id'] ?? 0;
    $type = $_POST['type'] ?? 'puantaj';
    $table = ($type === 'endeks') ? 'endeks_okuma_sorgu' : (($type === 'sayac') ? 'sayac_degisim_sorgu' : 'yapilan_isler_sorgu');
    $db = (new \App\Core\Db())->getConnection();
    $stmt = $db->prepare("UPDATE $table SET silinme_tarihi = NOW() WHERE id = ?");
    $result = $stmt->execute([$id]);
    echo json_encode(['status' => $result ? 'success' : 'error']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'sorgu-sil-toplu-generic') {
    $ids = $_POST['ids'] ?? [];
    $type = $_POST['type'] ?? 'puantaj';
    $table = ($type === 'endeks') ? 'endeks_okuma_sorgu' : (($type === 'sayac') ? 'sayac_degisim_sorgu' : 'yapilan_isler_sorgu');
    if (empty($ids)) { echo json_encode(['status' => 'error', 'message' => 'Seçim yapmadınız.']); exit; }
    $db = (new \App\Core\Db())->getConnection();
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("UPDATE $table SET silinme_tarihi = NOW() WHERE id IN ($placeholders)");
    $result = $stmt->execute($ids);
    echo json_encode(['status' => $result ? 'success' : 'error']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'export-excel-sorgu-generic') {
    $category = $_GET['category'] ?? 'KESME_ACMA';
    $startDate = $_GET['start_date'] ?? date('Y-m-d');
    $endDate = $_GET['end_date'] ?? date('Y-m-d');
    $ekipKodu = $_GET['ekip_kodu'] ?? '';

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $filename = 'Sorgu_' . $category . '_' . date('Ymd_His') . '.xlsx';

    if ($category === 'KESME_ACMA') {
        $Model = new PuantajModel('yapilan_isler_sorgu');
        $region = $_GET['region'] ?? '';
        $defter = $_GET['defter'] ?? '';
        $res = $Model->getDataTable($_GET, $startDate, $endDate, $ekipKodu, '', '', '', $region, $defter);
        $records = $res['data'] ?? [];
        $headers = ['Tarih', 'Ekip Kodu', 'Personel', 'İş Emri Tipi', 'İş Emri Sonucu', 'Sonuçlanmış', 'Açık Olanlar'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
        foreach($headers as $idx => $h) $sheet->setCellValue($cols[$idx].'1', $h);
        $rowIdx = 2;
        foreach ($records as $row) {
            $sheet->setCellValue('A'.$rowIdx, \App\Helper\Date::dmY($row->tarih));
            $sheet->setCellValue('B'.$rowIdx, $row->ekip_kodu_adi ?: $row->ekip_kodu);
            $sheet->setCellValue('C'.$rowIdx, $row->personel_adi);
            $sheet->setCellValue('D'.$rowIdx, $row->is_emri_tipi);
            $sheet->setCellValue('E'.$rowIdx, $row->is_emri_sonucu);
            $sheet->setCellValue('F'.$rowIdx, $row->sonuclanmis);
            $sheet->setCellValue('G'.$rowIdx, $row->acik_olanlar);
            $rowIdx++;
        }
    } elseif ($category === 'ENDEKS_OKUMA') {
        $Model = new \App\Model\EndeksOkumaModel('endeks_okuma_sorgu');
        $region = $_GET['region'] ?? '';
        $defter = $_GET['defter'] ?? '';
        $res = $Model->getDataTable($_GET, $startDate, $endDate, $ekipKodu, $region, $defter);
        $records = $res['data'] ?? [];
        $headers = ['Tarih', 'Defter', 'Bölge', 'Ekip No', 'Personel', 'Okunan Abone', 'Sayaç Durum'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
        foreach($headers as $idx => $h) $sheet->setCellValue($cols[$idx].'1', $h);
        $rowIdx = 2;
        foreach ($records as $row) {
            $sheet->setCellValue('A'.$rowIdx, \App\Helper\Date::dmY($row->tarih));
            $sheet->setCellValue('B'.$rowIdx, $row->defter);
            $sheet->setCellValue('C'.$rowIdx, $row->bolge);
            $sheet->setCellValue('D'.$rowIdx, $row->ekip_kodu_adi);
            $sheet->setCellValue('E'.$rowIdx, $row->personel_adi);
            $sheet->setCellValue('F'.$rowIdx, $row->okunan_abone_sayisi);
            $sheet->setCellValue('G'.$rowIdx, $row->sayac_durum);
            $rowIdx++;
        }
    } elseif ($category === 'SAYAC_DEGISIM') {
        $Model = new \App\Model\SayacDegisimModel('sayac_degisim_sorgu');
        $region = $_GET['region'] ?? '';
        $res = $Model->getDataTable($_GET, $startDate, $endDate, $ekipKodu, $region);
        $records = $res['data'] ?? [];
        $headers = ['Tarih', 'Ekip No', 'Personel', 'Bölge', 'Sebep', 'Sonuç', 'Abone No', 'Takılan Sayaç No'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        foreach($headers as $idx => $h) $sheet->setCellValue($cols[$idx].'1', $h);
        $rowIdx = 2;
        foreach ($records as $row) {
            $sheet->setCellValue('A'.$rowIdx, \App\Helper\Date::dmYHis($row->kayit_tarihi, 'd.m.Y H:i'));
            $sheet->setCellValue('B'.$rowIdx, $row->ekip_kodu_adi);
            $sheet->setCellValue('C'.$rowIdx, $row->personel_adi);
            $sheet->setCellValue('D'.$rowIdx, $row->bolge);
            $sheet->setCellValue('E'.$rowIdx, $row->isemri_sebep);
            $sheet->setCellValue('F'.$rowIdx, $row->isemri_sonucu);
            $sheet->setCellValue('G'.$rowIdx, $row->abone_no);
            $sheet->setCellValue('H'.$rowIdx, $row->takilan_sayacno);
            $rowIdx++;
        }
    }

    $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
    foreach (range('A', $sheet->getHighestColumn()) as $colId) $sheet->getColumnDimension($colId)->setAutoSize(true);

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'export-okuma-comparison-excel') {
    $periodsInput = $_GET['comparison_periods'] ?? $_GET['periods'] ?? [];
    if (is_string($periodsInput)) {
        $periodsReq = array_filter(explode(',', $periodsInput));
    } else if (is_array($periodsInput)) {
        $periodsReq = $periodsInput;
    } else {
        $periodsReq = [];
    }
    $periodsReq = array_values(array_unique(array_filter(array_map('trim', $periodsReq))));
    sort($periodsReq);

    $personelId = $_GET['personel_id'] ?? '';
    $region = trim($_GET['region'] ?? '');
    $defter = trim($_GET['defter'] ?? '');
    $firmaId = $_SESSION['firma_id'] ?? 0;

    if (empty($periodsReq)) {
        $periodsReq = [date('Y-m')];
    }

    $PersonelModel = new \App\Model\PersonelModel();
    $personelName = 'Tüm Personeller';
    if ($personelId) {
        $pObj = $PersonelModel->find($personelId);
        if ($pObj && isset($pObj->adi_soyadi)) {
            $personelName = $pObj->adi_soyadi;
        }
    }

    // Prepare period labels
    $periodLabels = [];
    foreach ($periodsReq as $p) {
        $parts = explode('-', $p);
        if (count($parts) === 2) {
            $periodLabels[$p] = \App\Helper\Date::monthName($parts[1]) . ' ' . $parts[0];
        } else {
            $periodLabels[$p] = $p;
        }
    }

    $Model = new \App\Model\EndeksOkumaModel();
    $placeholders = implode(',', array_fill(0, count($periodsReq), '?'));

    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

    // Helper closure to build a sheet
    $buildSheet = function($sheet, $title, $sheetName, $types, $matrix) use ($periodsReq, $periodLabels, $personelName, $defter) {
        // Sanitize sheet name for Excel (max 31 chars, no illegal chars: \ / ? * : [ ])
        $cleanSheetName = preg_replace('/[\\\\\\/:\*\?\[\]]/', '_', $sheetName);
        $cleanSheetName = mb_substr($cleanSheetName, 0, 31, 'UTF-8');
        $sheet->setTitle($cleanSheetName);

        // Header Title
        $sheet->setCellValue('A1', 'BÖLGE BAZLI ENDEKS OKUMA İSTATİSTİKLERİ');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF1E293B'));

        // Subtitle info
        $infoText = 'Kapsam: ' . $title . ' | Dönem(ler): ' . implode(', ', $periodLabels) . ' | Personel: ' . $personelName;
        if ($defter) {
            $infoText .= ' | Defter: ' . $defter;
        }
        $infoText .= ' | Rapor Tarihi: ' . date('d.m.Y H:i');
        $sheet->setCellValue('A2', $infoText);
        $sheet->getStyle('A2')->getFont()->setSize(9.5)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color('FF64748B'));

        // Table column headers
        $colIndex = 1;
        $sheet->setCellValue([$colIndex++, 4], 'Sayaç Durumu / İş Türü');
        foreach ($periodsReq as $p) {
            $sheet->setCellValue([$colIndex++, 4], $periodLabels[$p] ?? $p);
        }
        $totalColIndex = $colIndex;
        $sheet->setCellValue([$colIndex++, 4], 'Genel Toplam');

        $highestColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($totalColIndex);

        // Style header row 4
        $sheet->getStyle("A4:{$highestColLetter}4")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10.5],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                'wrapText' => true
            ],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => '2563EB']
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '1D4ED8']
                ]
            ]
        ]);
        $sheet->getRowDimension(4)->setRowHeight(26);

        // Populate data rows
        $rowIdx = 5;
        $colTotals = array_fill_keys($periodsReq, 0);
        $grandTotalSum = 0;

        foreach ($types as $type) {
            $cIdx = 1;
            $sheet->setCellValue([$cIdx++, $rowIdx], $type);
            $rowSum = 0;

            foreach ($periodsReq as $p) {
                $val = (int)($matrix[$type][$p] ?? 0);
                $sheet->setCellValue([$cIdx++, $rowIdx], $val);
                $rowSum += $val;
                $colTotals[$p] += $val;
            }

            $sheet->setCellValue([$cIdx++, $rowIdx], $rowSum);
            $grandTotalSum += $rowSum;

            // Row styling
            $isEven = ($rowIdx % 2 === 0);
            $rowBg = $isEven ? 'F8FAFC' : 'FFFFFF';
            $sheet->getStyle("A{$rowIdx}:{$highestColLetter}{$rowIdx}")->applyFromArray([
                'font' => ['size' => 10],
                'alignment' => ['vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $rowBg]
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => 'E2E8F0']
                    ]
                ]
            ]);

            // Format numbers for period columns and total column
            $sheet->getStyle("B{$rowIdx}:{$highestColLetter}{$rowIdx}")->applyFromArray([
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT],
                'numberFormat' => ['formatCode' => '#,##0']
            ]);
            // Col A alignment & font
            $sheet->getStyle("A{$rowIdx}")->applyFromArray([
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT],
                'font' => ['bold' => false, 'color' => ['rgb' => '1E293B']]
            ]);
            // Row total column highlight
            $sheet->getStyle("{$highestColLetter}{$rowIdx}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => ($isEven ? 'EDF2F7' : 'F1F5F9')]
                ]
            ]);

            $sheet->getRowDimension($rowIdx)->setRowHeight(20);
            $rowIdx++;
        }

        // Summary / Total row
        $cIdx = 1;
        $sheet->setCellValue([$cIdx++, $rowIdx], 'GENEL TOPLAM');
        foreach ($periodsReq as $p) {
            $sheet->setCellValue([$cIdx++, $rowIdx], $colTotals[$p]);
        }
        $sheet->setCellValue([$cIdx++, $rowIdx], $grandTotalSum);

        $sheet->getStyle("A{$rowIdx}:{$highestColLetter}{$rowIdx}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10.5, 'color' => ['rgb' => '0F172A']],
            'alignment' => [
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT
            ],
            'fill' => [
                'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E2E8F0']
            ],
            'borders' => [
                'top' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']],
                'bottom' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_DOUBLE, 'color' => ['rgb' => '475569']],
                'left' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                'right' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
            ]
        ]);
        $sheet->getStyle("A{$rowIdx}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle("B{$rowIdx}:{$highestColLetter}{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getRowDimension($rowIdx)->setRowHeight(23);

        // Column widths - NARROW / COMPACT formatting
        $sheet->getColumnDimension('A')->setWidth(34);
        for ($col = 2; $col <= $totalColIndex; $col++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
            $sheet->getColumnDimension($colLetter)->setWidth(15.5);
        }

        // Freeze panes at row 5
        $sheet->freezePane('A5');
    };

    if ($region !== '') {
        // Specific region selected
        $sql = "SELECT DATE_FORMAT(tarih, '%Y-%m') as period, 
                       COALESCE(sayac_durum, 'Belirtilmemiş') as status, 
                       IFNULL(SUM(okunan_abone_sayisi), 0) as adet
                FROM endeks_okuma
                WHERE firma_id = ? AND silinme_tarihi IS NULL 
                AND DATE_FORMAT(tarih, '%Y-%m') IN ($placeholders)
                AND bolge = ?";
        $params = array_merge([$firmaId], $periodsReq, [$region]);
        if ($personelId) {
            $sql .= " AND personel_id = ?";
            $params[] = $personelId;
        }
        if ($defter) {
            $sql .= " AND defter = ?";
            $params[] = $defter;
        }
        $sql .= " GROUP BY period, status ORDER BY status ASC";

        $stmt = $Model->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $types = [];
        $matrix = [];
        foreach ($rows as $row) {
            if (!in_array($row->status, $types)) $types[] = $row->status;
            $matrix[$row->status][$row->period] = (int)$row->adet;
        }
        sort($types);

        $sheet = $spreadsheet->getActiveSheet();
        $buildSheet($sheet, "Bölge: {$region}", $region, $types, $matrix);

        $filename = 'Okuma_Istatistikleri_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $region) . '_' . date('Ymd_His') . '.xlsx';
    } else {
        // All regions ("Tüm Bölgeler")
        $sql = "SELECT COALESCE(bolge, 'Diğer') as bolge, 
                       DATE_FORMAT(tarih, '%Y-%m') as period, 
                       COALESCE(sayac_durum, 'Belirtilmemiş') as status, 
                       IFNULL(SUM(okunan_abone_sayisi), 0) as adet
                FROM endeks_okuma
                WHERE firma_id = ? AND silinme_tarihi IS NULL 
                AND DATE_FORMAT(tarih, '%Y-%m') IN ($placeholders)";
        $params = array_merge([$firmaId], $periodsReq);
        if ($personelId) {
            $sql .= " AND personel_id = ?";
            $params[] = $personelId;
        }
        if ($defter) {
            $sql .= " AND defter = ?";
            $params[] = $defter;
        }
        $sql .= " GROUP BY bolge, period, status ORDER BY bolge ASC, status ASC";

        $stmt = $Model->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $allTypes = [];
        $grandMatrix = [];
        $regionTypes = [];
        $regionMatrix = [];
        $regions = [];

        foreach ($rows as $row) {
            $b = trim($row->bolge) ?: 'Diğer';
            $s = $row->status;
            $p = $row->period;
            $cnt = (int)$row->adet;

            if (!in_array($b, $regions)) $regions[] = $b;
            if (!in_array($s, $allTypes)) $allTypes[] = $s;

            if (!isset($regionTypes[$b])) $regionTypes[$b] = [];
            if (!in_array($s, $regionTypes[$b])) $regionTypes[$b][] = $s;

            $grandMatrix[$s][$p] = ($grandMatrix[$s][$p] ?? 0) + $cnt;
            $regionMatrix[$b][$s][$p] = ($regionMatrix[$b][$s][$p] ?? 0) + $cnt;
        }
        sort($allTypes);
        sort($regions);

        // Sheet 1: Genel Toplam
        $sheet = $spreadsheet->getActiveSheet();
        $buildSheet($sheet, "Tüm Bölgeler (Genel Toplam)", "Genel Toplam", $allTypes, $grandMatrix);

        // Sheet 2..N: Each region
        foreach ($regions as $rName) {
            $rTypes = $regionTypes[$rName] ?? [];
            sort($rTypes);
            $rMat = $regionMatrix[$rName] ?? [];
            $newSheet = $spreadsheet->createSheet();
            $buildSheet($newSheet, "Bölge: {$rName}", $rName, $rTypes, $rMat);
        }

        // Set active sheet to the first one (Genel Toplam)
        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'Okuma_Istatistikleri_Genel_Ve_Bolgeler_' . date('Ymd_His') . '.xlsx';
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="' . $filename . '"');
    header('Cache-Control: max-age=0');
    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'get-okuma-comparison') {
    $periodsInput = $_GET['comparison_periods'] ?? $_GET['periods'] ?? [];
    if (is_string($periodsInput)) {
        $periodsReq = array_filter(explode(',', $periodsInput));
    } else if (is_array($periodsInput)) {
        $periodsReq = $periodsInput;
    } else {
        $periodsReq = [];
    }
    // Deep clean and ensure unique month strings
    $periodsReq = array_values(array_unique(array_filter(array_map('trim', $periodsReq))));
    
    $personelId = $_GET['personel_id'] ?? '';
    $region = $_GET['region'] ?? '';
    $defter = $_GET['defter'] ?? '';
    $firmaId = $_SESSION['firma_id'] ?? 0;

    if (empty($periodsReq)) {
        header('Content-Type: application/json');
        echo json_encode(['periods' => [], 'types' => [], 'matrix' => []]);
        exit;
    }

    $Model = new \App\Model\EndeksOkumaModel();
    $placeholders = implode(',', array_fill(0, count($periodsReq), '?'));
    
    $sql = "SELECT DATE_FORMAT(tarih, '%Y-%m') as period, 
                   COALESCE(sayac_durum, 'Belirtilmemiş') as status, 
                   IFNULL(SUM(okunan_abone_sayisi), 0) as adet
            FROM endeks_okuma
            WHERE firma_id = ? AND silinme_tarihi IS NULL 
            AND DATE_FORMAT(tarih, '%Y-%m') IN ($placeholders)";
    
    $params = array_merge([$firmaId], $periodsReq);
    if ($personelId) {
        $sql .= " AND personel_id = ?";
        $params[] = $personelId;
    }
    if ($region) {
        $sql .= " AND bolge = ?";
        $params[] = $region;
    }
    if ($defter) {
        $sql .= " AND defter = ?";
        $params[] = $defter;
    }
    
    $sql .= " GROUP BY period, status ORDER BY period ASC";
    
    $stmt = $Model->db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_OBJ);
    
    $types = [];
    $matrix = [];
    
    foreach ($rows as $row) {
        $type = $row->status;
        if (!in_array($type, $types)) $types[] = $type;
        $matrix[$type][$row->period] = (int)$row->adet;
    }

    // Always return all requested periods in order
    $periods = $periodsReq;
    sort($periods);
    
    header('Content-Type: application/json');
    echo json_encode(['periods' => $periods, 'types' => $types, 'matrix' => $matrix]);
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'get-puantaj-comparison') {
    $periodsInput = $_GET['comparison_periods'] ?? $_GET['periods'] ?? [];
    if (is_string($periodsInput)) {
        $periodsReq = array_filter(explode(',', $periodsInput));
    } else if (is_array($periodsInput)) {
        $periodsReq = $periodsInput;
    } else {
        $periodsReq = [];
    }
    $periodsReq = array_values(array_unique(array_filter(array_map('trim', $periodsReq))));
    
    $personelId = $_GET['personel_id'] ?? '';
    $workType = $_GET['work_type'] ?? '';
    $workResult = $_GET['work_result'] ?? '';
    $sorguTuru = strtoupper($_GET['sorgu_turu'] ?? '');
    $firmaId = $_SESSION['firma_id'] ?? 0;

    if (empty($periodsReq)) {
        header('Content-Type: application/json');
        echo json_encode(['periods' => [], 'types' => [], 'matrix' => []]);
        exit;
    }

    $Model = new \App\Model\PuantajModel();
    $placeholders = implode(',', array_fill(0, count($periodsReq), '?'));

    $sql = "SELECT DATE_FORMAT(t.tarih, '%Y-%m') as period, 
                   TRIM(COALESCE(tn.is_emri_sonucu, t.is_emri_sonucu)) as sonuc, 
                   SUM(t.sonuclanmis) as adet
            FROM yapilan_isler t
            LEFT JOIN tanimlamalar tn ON t.is_emri_sonucu_id = tn.id
            WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL
            AND DATE_FORMAT(t.tarih, '%Y-%m') IN ($placeholders)";
    
    $params = array_merge([$firmaId], $periodsReq);
    if ($personelId) {
        $sql .= " AND t.personel_id = ?";
        $params[] = $personelId;
    }
    if ($workType) {
        $sql .= " AND (TRIM(tn.tur_adi) = ? OR TRIM(t.is_emri_tipi) = ?)";
        $params[] = trim($workType);
        $params[] = trim($workType);
    }
    if ($workResult === 'sonuclanan') {
        $sql .= " AND (t.sonuclanmis > 0)";
    } elseif ($workResult === 'acik') {
        $sql .= " AND (t.acik_olanlar > 0)";
    } elseif ($workResult) {
        $sql .= " AND (TRIM(tn.is_emri_sonucu) = ? OR TRIM(t.is_emri_sonucu) = ?)";
        $params[] = trim($workResult);
        $params[] = trim($workResult);
    }

    if ($sorguTuru === 'KESME_ACMA') {
        $sql .= " AND t.is_emri_tipi NOT IN ('Endeks Okuma', 'Sayaç Değişimi')";
    } elseif ($sorguTuru === 'ENDEKS_OKUMA') {
        $sql .= " AND t.is_emri_tipi = 'Endeks Okuma'";
    } elseif ($sorguTuru === 'SAYAC_DEGISIM') {
        $sql .= " AND t.is_emri_tipi = 'Sayaç Değişimi'";
    }
    
    $sql .= " GROUP BY period, sonuc ORDER BY period ASC";
    
    $stmt = $Model->db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_OBJ);
    
    $types = [];
    $matrix = [];
    
    foreach ($rows as $row) {
        $type = $row->sonuc ?: 'Belirtilmemiş';
        if (!in_array($type, $types)) $types[] = $type;
        if (!isset($matrix[$type])) $matrix[$type] = [];
        $matrix[$type][$row->period] = ($matrix[$type][$row->period] ?? 0) + (int)$row->adet;
    }

    $periods = $periodsReq;
    sort($periods);
    
    header('Content-Type: application/json');
    echo json_encode(['periods' => $periods, 'types' => $types, 'matrix' => $matrix]);
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'get-sayac-comparison') {
    $periodsInput = $_GET['comparison_periods'] ?? $_GET['periods'] ?? [];
    if (is_string($periodsInput)) {
        $periodsReq = array_filter(explode(',', $periodsInput));
    } else if (is_array($periodsInput)) {
        $periodsReq = $periodsInput;
    } else {
        header('Content-Type: application/json');
        echo json_encode(['periods' => [], 'types' => [], 'matrix' => []]);
        exit;
    }
    $periodsReq = array_values(array_unique(array_filter(array_map('trim', $periodsReq))));
    
    $personelId = $_GET['personel_id'] ?? '';
    $firmaId = $_SESSION['firma_id'] ?? 0;

    if (empty($periodsReq)) {
        header('Content-Type: application/json');
        echo json_encode(['periods' => [], 'types' => [], 'matrix' => []]);
        exit;
    }

    $Model = new \App\Model\SayacDegisimModel();
    $placeholders = implode(',', array_fill(0, count($periodsReq), '?'));

    $sql = "SELECT DATE_FORMAT(t.tarih, '%Y-%m') as period, 
                   COALESCE(t.isemri_sonucu, 'Belirtilmemiş') as sonuc, 
                   SUM(CASE WHEN pay.personel_sayisi > 0 THEN 1.0 / pay.personel_sayisi ELSE 0 END) as adet
            FROM sayac_degisim t
            JOIN (
                SELECT 
                    tarih,
                    SUBSTRING_INDEX(islem_id, '_', 1) as ortak_islem_id,
                    COUNT(*) as personel_sayisi
                FROM sayac_degisim
                WHERE firma_id = ? AND silinme_tarihi IS NULL
                GROUP BY tarih, SUBSTRING_INDEX(islem_id, '_', 1)
            ) pay ON pay.tarih = t.tarih AND pay.ortak_islem_id = SUBSTRING_INDEX(t.islem_id, '_', 1)
            WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL
            AND DATE_FORMAT(t.tarih, '%Y-%m') IN ($placeholders)";
    
    $params = array_merge([$firmaId, $firmaId], $periodsReq);
    if ($personelId) {
        $sql .= " AND t.personel_id = ?";
        $params[] = $personelId;
    }
    
    $sql .= " GROUP BY period, sonuc ORDER BY period ASC";
    
    $stmt = $Model->db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_OBJ);
    
    $types = [];
    $matrix = [];
    
    foreach ($rows as $row) {
        $type = $row->sonuc;
        if (!in_array($type, $types)) $types[] = $type;
        if (!isset($matrix[$type])) $matrix[$type] = [];
        $matrix[$type][$row->period] = ($matrix[$type][$row->period] ?? 0) + (float)$row->adet;
    }

    $periods = $periodsReq;
    sort($periods);
    
    header('Content-Type: application/json');
    echo json_encode(['periods' => $periods, 'types' => $types, 'matrix' => $matrix]);
    exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'get-personel-by-region') {
    $region = $_GET['region'] ?? '';
    $firmaId = $_SESSION['firma_id'] ?? 0;
    $dateParam = $_GET['date'] ?? '';
    $date = \App\Helper\Date::dttoeng(!empty($dateParam) ? $dateParam : date('Y-m-d'));

    $Model = new \App\Model\PersonelModel();
    $sql = "SELECT DISTINCT p.id, p.adi_soyadi 
            FROM personel p
            WHERE p.firma_id = ? AND p.silinme_tarihi IS NULL";
    
    $params = [$firmaId];

    if (!empty($region)) {
        $sql .= " AND (
                    EXISTS (
                        SELECT 1 FROM personel_ekip_gecmisi peg 
                        JOIN tanimlamalar t ON peg.ekip_kodu_id = t.id 
                        WHERE peg.personel_id = p.id 
                        AND t.grup = 'ekip_kodu' 
                        AND t.silinme_tarihi IS NULL
                        AND TRIM(t.ekip_bolge) = ? 
                        AND peg.baslangic_tarihi <= ? 
                        AND (peg.bitis_tarihi IS NULL OR peg.bitis_tarihi >= ?)
                    )
                    OR 
                    EXISTS (
                        SELECT 1 FROM tanimlamalar t2 
                        WHERE p.ekip_no = t2.id 
                        AND t2.grup = 'ekip_kodu' 
                        AND t2.silinme_tarihi IS NULL
                        AND TRIM(t2.ekip_bolge) = ?
                    )
                    OR
                    TRIM(p.ekip_bolge) = ?
                  )";
        
        $trimmedRegion = trim($region);
        $params[] = $trimmedRegion;
        $params[] = $date;
        $params[] = $date;
        $params[] = $trimmedRegion;
        $params[] = $trimmedRegion;
    }

    $sql .= " ORDER BY p.adi_soyadi ASC";

    $stmt = $Model->db->prepare($sql);
    $stmt->execute($params);
    $results = $stmt->fetchAll(PDO::FETCH_OBJ);

    header('Content-Type: application/json');
    echo json_encode($results);
    exit;
}
