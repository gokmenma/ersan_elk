<?php
/**
 * Genel Bordro Excel Export
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__, 2) . '/Autoloader.php';

use App\Model\BordroPersonelModel;
use App\Model\BordroDonemModel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

$donemId = $_GET['donem_id'] ?? null;
$ids = $_GET['ids'] ?? null;
$idArray = [];
if ($ids) {
    $idArray = explode(',', $ids);
    $idArray = array_filter(array_map('intval', $idArray));
}

if (!$donemId) {
    die('Dönem ID belirtilmelidir.');
}

try {
    $BordroPersonel = new BordroPersonelModel();
    $BordroDonem = new BordroDonemModel();
    $BordroParametre = new App\Model\BordroParametreModel();

    // Dönem bilgisini al
    $donem = $BordroDonem->getDonemById($donemId);
    if (!$donem) {
        die('Dönem bulunamadı.');
    }

    // Dönemdeki personelleri getir
    $personeller = $BordroPersonel->getPersonellerByDonem($donemId, $idArray);

    if (empty($personeller)) {
        die('Bu dönemde kriterlere uygun personel bulunmamaktadır.');
    }

    // Asgari ücreti çek
    $asgariUcretNet = $BordroParametre->getGenelAyar('asgari_ucret_net', $donem->baslangic_tarihi) ?? 17002.12;

    // Dönem tarihlerini ve gün sayısını hesapla
    $donemBasTs = strtotime($donem->baslangic_tarihi);
    $donemBitTs = strtotime($donem->bitis_tarihi);
    $aydakiGunSayisi = date('t', $donemBasTs);

    // Yeni Excel dosyası oluştur
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Bordro Listesi');

    // Başlıklar (UI Table Format)
    $basliklar = [
        'A' => 'Birim',
        'B' => 'Personel',
        'C' => 'TC No',
        'D' => 'Maaş Tipi',
        'E' => 'Gün',
        'F' => 'Fiili Gün',
        'G' => 'Maaş',
        'H' => 'Toplam Alacağı',
        'I' => 'Hesaplanan Asgari Ücret',
        'J' => 'Kesinti Tutarı',
        'K' => 'Net Alacağı',
        'L' => 'İcra Kesintisi',
        'M' => 'Yemek Ücreti',
        'N' => 'Eş yardımı',
        'O' => 'Resmi Alacağı',
        'P' => 'Banka',
        'Q' => 'Sodexo',
        'R' => 'Elden'
    ];

    // Başlık stili
    $baslikStyle = [
        'font' => [
            'bold' => true,
            'color' => ['rgb' => 'FFFFFF']
        ],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => '4B5563']
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => '000000']
            ]
        ]
    ];

    // Başlıkları yaz
    foreach ($basliklar as $kolon => $baslik) {
        $sheet->setCellValue($kolon . '1', $baslik);
        $sheet->getColumnDimension($kolon)->setAutoSize(true);
    }

    // Başlık satırına stil uygula (A1:Q1)
    $sheet->getStyle('A1:R1')->applyFromArray($baslikStyle);

    // Veri stili
    $dataStyle = [
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => 'DDDDDD']
            ]
        ]
    ];

    // Personel verilerini ekle
    $satir = 2;
    foreach ($personeller as $personel) {
        // --- UI HESAPLAMA MANTIĞI (list.php ile senkronize) ---
        $rawEkOdeme = floatval($personel->guncel_toplam_ek_odeme);

        // Maaş tutarı ve durumunu belirle (görev geçmişi öncelikli)
        if (!empty($personel->gorev_gecmisi_var)) {
            $pMaasDurumu = $personel->gg_maas_durumu ?? '';
            $fallbackMaasTutari = floatval($personel->gg_maas_tutari ?? 0);
        } else {
            $pMaasDurumu = $personel->maas_durumu ?? '';
            $fallbackMaasTutari = floatval($personel->maas_tutari ?? 0);
        }

        // Eğer daha önce hesaplama yapılmışsa ve ağırlıklı nominal maaş varsa onu kullan
        if ($personel->hd_nominal_maas !== null && floatval($personel->hd_nominal_maas) > 0) {
            $pMaasTutari = floatval($personel->hd_nominal_maas);
        } else {
            $pMaasTutari = $fallbackMaasTutari;
        }

        $pToplamKesinti = floatval($personel->kesinti_tutar ?? 0);
        $pIsNet = $pMaasDurumu == 'Net';
        $pIsPrimUsulu = (stripos($pMaasDurumu, 'Prim') !== false);

        // İcra ve Kesinti
        $pIcra = floatval($personel->hd_icra_kesintisi ?? 0);
        $pKesintiHaricIcra = $pToplamKesinti - $pIcra;

        // Çalışma günü hesaplama (list.php logic)
        $pGunlukBase = 30;
        $pUcretsizIzinGunu = 0;
        $pUcretliIzinGunu = 0;
        $pIseGirisDI = false;
        $pIstenCikisDI = false;

        if ($personel->hd_ucretsiz_izin_gunu !== null) {
            $pUcretsizIzinGunu = intval($personel->hd_ucretsiz_izin_gunu);
        } elseif ($personel->hd_ucretsiz_izin_dusumu !== null && $personel->hd_nominal_maas !== null && floatval($personel->hd_nominal_maas) > 0) {
            $pUcretsizIzinGunu = round(floatval($personel->hd_ucretsiz_izin_dusumu) / (floatval($personel->hd_nominal_maas) / 30));
        }
        if ($personel->hd_ucretli_izin_gunu !== null) {
            $pUcretliIzinGunu = intval($personel->hd_ucretli_izin_gunu);
        }

        if (!empty($personel->ise_giris_tarihi)) {
            $iseGirisTs = strtotime($personel->ise_giris_tarihi);
            if ($iseGirisTs > $donemBasTs) {
                $pIseGirisDI = true;
            }
        }
        if (!empty($personel->isten_cikis_tarihi)) {
            $istenCikisTs = strtotime($personel->isten_cikis_tarihi);
            if ($istenCikisTs >= $donemBasTs && $istenCikisTs < $donemBitTs) {
                $pIstenCikisDI = true;
            }
        }

        if ($pIseGirisDI && $pIstenCikisDI) {
            $pGunlukBase = date('j', $istenCikisTs) - date('j', $iseGirisTs) + 1;
        } elseif ($pIseGirisDI) {
            $pGunlukBase = $aydakiGunSayisi - date('j', $iseGirisTs) + 1;
        } elseif ($pIstenCikisDI) {
            $pGunlukBase = date('j', $istenCikisTs);
        } elseif ($pUcretsizIzinGunu > 0 || $pUcretliIzinGunu > 0) {
            $pGunlukBase = $aydakiGunSayisi;
        } else {
            $pGunlukBase = 30;
        }
        if ($pGunlukBase < 0)
            $pGunlukBase = 0;

        // Görev geçmişi kapsamına göre gün limitlemesi
        if (!empty($personel->gorev_gecmisi_var) && isset($personel->gg_toplam_gun)) {
            $pGunlukBase = min($pGunlukBase, intval($personel->gg_toplam_gun));
        }

        $pCalismaGunu = $pGunlukBase - $pUcretsizIzinGunu - $pUcretliIzinGunu;
        if ($pCalismaGunu < 0) {
            $pCalismaGunu = 0;
        }

        // Toplam Alacağı
        if ($pIsPrimUsulu) {
            $pToplamAlacagi = floatval($personel->brut_maas ?? 0) + $rawEkOdeme;
        } elseif ($pIsNet || $pMaasDurumu == 'Brüt') {
            $pToplamAlacagi = (($pMaasTutari / 30) * $pCalismaGunu) + $rawEkOdeme;
        } else {
            $pToplamAlacagi = $pMaasTutari + $rawEkOdeme;
        }

        // Net alacağı
        $pNetAlacagi = $pToplamAlacagi - $pKesintiHaricIcra;

        // Dağıtım kalemleri
        $sodexoP = floatval($personel->sodexo_odemesi ?? 0);
        if ($pCalismaGunu >= 30) {
            $bankaBaz = $asgariUcretNet;
        } else {
            $bankaBaz = ($asgariUcretNet / 30) * $pCalismaGunu;
        }
        $bankaMax = max(0, $pNetAlacagi - $sodexoP);
        $bankaBaz = min($bankaBaz, $bankaMax);
        $bankaP = max(0, $bankaBaz - $pIcra);

        if (stripos((string)($personel->sgk_yapilan_firma ?? ""), "KUR") !== false) {
            $bankaP = 0;
        }

        $pNetMaasGercek = max(0, $pNetAlacagi - $pIcra);
        $digerP = floatval($personel->diger_odeme ?? 0);
        $eldenP = max(0, $pNetMaasGercek - $bankaP - $sodexoP - $digerP);
        // Birim Kodu
        $deptName = $personel->departman ?? '-';
        $deptUp = mb_convert_case($deptName, MB_CASE_UPPER, "UTF-8");
        $birimCode = '';
        if (strpos($deptUp, 'OKUMA') !== false)
            $birimCode = 'EO';
        elseif (strpos($deptUp, 'KESME') !== false)
            $birimCode = 'KA';
        elseif (strpos($deptUp, 'SAYAÇ') !== false || strpos($deptUp, 'DEGİŞ') !== false)
            $birimCode = 'ST';
        elseif (strpos($deptUp, 'KAÇAK') !== false)
            $birimCode = 'KÇ';
        else {
            $words = explode(' ', $deptUp);
            if (count($words) >= 2) {
                $birimCode = mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1);
            } else {
                $birimCode = mb_substr($deptUp, 0, 2);
            }
        }

        $ortak = $BordroPersonel->hesaplaOrtakGosterimDegerleri($personel, $donem, floatval($asgariUcretNet));

        if (empty($ortak['hesaplanmis'])) {
            $sheet->setCellValue('A' . $satir, $birimCode);
            $sheet->setCellValue('B' . $satir, $personel->adi_soyadi);
            $sheet->setCellValueExplicit('C' . $satir, $personel->tc_kimlik_no ?? '', DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $satir, 'Hesaplanmadı');
            $satir++;
            continue;
        }

        $pFiiliGun = $ortak['includedAllowanceFiiliGun'] ?? 0;
        if ($pFiiliGun <= 0) {
            $personelIdToUse = $personel->personel_id ?? $personel->id;
            if (method_exists($BordroPersonel, 'getPuantajXGunSayisi')) {
                $pFiiliGun = $BordroPersonel->getPuantajXGunSayisi($personelIdToUse, $donem->baslangic_tarihi, $donem->bitis_tarihi);
                if ($pFiiliGun <= 0) $pFiiliGun = 26;
            }
        }

        $pAsgariYatacak = ($ortak['calismaGunu'] >= 30) ? $asgariUcretNet : (($asgariUcretNet / 30) * $ortak['calismaGunu']);

        // Excel Satırı Doldur
        $sheet->setCellValue('A' . $satir, $birimCode);
        $sheet->setCellValue('B' . $satir, $personel->adi_soyadi);
        $sheet->setCellValueExplicit('C' . $satir, $personel->tc_kimlik_no ?? '', DataType::TYPE_STRING);
        $sheet->setCellValue('D' . $satir, $ortak['maasDurumu'] ?: '-');
        $sheet->setCellValue('E' . $satir, $ortak['calismaGunu']);
        $sheet->setCellValue('F' . $satir, $pFiiliGun);
        $sheet->setCellValue('G' . $satir, $ortak['maasTutari']);
        $sheet->setCellValue('H' . $satir, $ortak['toplamAlacagi']);
        $sheet->setCellValue('I' . $satir, $pAsgariYatacak);
        $sheet->setCellValue('J' . $satir, $ortak['kesintiHaricIcra']);
        $sheet->setCellValue('K' . $satir, $ortak['netAlacagi']);
        $sheet->setCellValue('L' . $satir, $ortak['icraKesintisi']);
        $sheet->setCellValue('M' . $satir, $ortak['mealAllowanceDeduction']);
        $sheet->setCellValue('N' . $satir, $ortak['spouseAllowanceDeduction']);
        $sheet->setCellValue('O' . $satir, $ortak['resmiAlacagi'] ?? 0);
        $sheet->setCellValue('P' . $satir, $ortak['bankaOdemesi']);
        $sheet->setCellValue('Q' . $satir, $ortak['sodexoOdemesi']);
        $sheet->setCellValue('R' . $satir, $ortak['eldenOdeme']);

        // Sayı formatları (G:Q)
        $sheet->getStyle('G' . $satir . ':R' . $satir)->getNumberFormat()->setFormatCode('#,##0.00');

        $satir++;
    }

    // Tüm tabloya stil uygula
    $sheet->getStyle('A1:R' . ($satir - 1))->applyFromArray($dataStyle);

    // Dosya adı
    if (\App\Helper\BordroGorunum::eldenGizli()) {
        $sheet->removeColumn('R');
    }

    $donemAdiSlug = preg_replace('/[^a-zA-Z0-9]/', '_', $donem->donem_adi);
    $dosyaAdi = 'bordro_listesi_' . $donemAdiSlug . '_' . date('Y-m-d') . '.xlsx';

    // HTTP başlıkları
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $dosyaAdi . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;

} catch (Exception $e) {
    die('Hata: ' . $e->getMessage());
}
