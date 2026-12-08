<?php
namespace App\Model;

use App\Model\Model;
use App\Helper\Security;
use App\Helper\Helper;
use PDO;

class EInvoiceModel extends Model
{
    protected $table = 'faturalar';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    /**
     * Yeni Fatura ve Kalemlerini Transaction İçinde Kaydeder
     */
    public function createInvoice(int $firmId, array $header, array $lines, int $userId): ?int
    {
        $this->db->beginTransaction();
        try {
            // ETTN (UUID v4) yoksa üret
            $ettn = !empty($header['ettn']) ? $header['ettn'] : Helper::generateUuid();

            // Fatura toplamları satır satır değil, aynı KDV oranındaki ham
            // matrahlar birleştirildikten sonra hesaplanır.
            $calculated = (new \App\Service\InvoiceCalculationService())->calculate($lines);
            $lines = $calculated['lines'];
            $satirToplami = $calculated['header']['satir_toplami'];
            $iskontoToplami = $calculated['header']['iskonto_toplami'];
            $kdvMatrahi = $calculated['header']['kdv_matrahi'];
            $hesaplananKdv = $calculated['header']['hesaplanan_kdv'];
            $tevkifatTutari = $calculated['header']['tevkifat_tutari'];
            $odenecekTutar = $calculated['header']['odenecek_tutar'];

            $stmt = $this->db->prepare("
                INSERT INTO faturalar (
                    firm_id, cari_id, yon, belge_turu, fatura_profili, fatura_tipi, ettn, fatura_no,
                    seri_no, fatura_tarihi, duzenleme_saati, vade_tarihi, alici_vkn_tckn, alici_unvan,
                    alici_vergi_dairesi, alici_adres, alici_il, alici_ilce, alici_ulke,
                    alici_eposta, alici_telefon, alici_posta_kutusu, para_birimi, doviz_kuru,
                    satir_toplami, iskonto_toplami, kdv_matrahi, hesaplanan_kdv, tevkifat_tutari,
                    odenecek_tutar, notlar, iade_fatura_no, iade_fatura_tarihi, siparis_no, siparis_tarihi, irsaliye_no, irsaliye_tarihi,
                    entegrator_durum_kodu, olusturan_user_id, is_active, created_at
                ) VALUES (
                    :firm_id, :cari_id, :yon, :belge_turu, :fatura_profili, :fatura_tipi, :ettn, :fatura_no,
                    :seri_no, :fatura_tarihi, :duzenleme_saati, :vade_tarihi, :alici_vkn_tckn, :alici_unvan,
                    :alici_vergi_dairesi, :alici_adres, :alici_il, :alici_ilce, :alici_ulke,
                    :alici_eposta, :alici_telefon, :alici_posta_kutusu, :para_birimi, :doviz_kuru,
                    :satir_toplami, :iskonto_toplami, :kdv_matrahi, :hesaplanan_kdv, :tevkifat_tutari,
                    :odenecek_tutar, :notlar, :iade_fatura_no, :iade_fatura_tarihi, :siparis_no, :siparis_tarihi, :irsaliye_no, :irsaliye_tarihi,
                    :entegrator_durum_kodu, :olusturan_user_id, 1, NOW()
                )
            ");

            $stmt->execute([
                'firm_id'               => $firmId,
                'cari_id'               => !empty($header['cari_id']) ? (int)$header['cari_id'] : null,
                'yon'                   => $header['yon'] ?? 'GIDEN',
                'belge_turu'            => $header['belge_turu'] ?? 'EFATURA',
                'fatura_profili'        => $header['fatura_profili'] ?? 'TICARIFATURA',
                'fatura_tipi'           => $header['fatura_tipi'] ?? 'SATIS',
                'ettn'                  => $ettn,
                'fatura_no'             => $header['fatura_no'] ?? null,
                'seri_no'               => !empty($header['seri_no']) ? strtoupper(trim((string)$header['seri_no'])) : null,
                'fatura_tarihi'         => $header['fatura_tarihi'] ?? date('Y-m-d'),
                'duzenleme_saati'       => $header['duzenleme_saati'] ?? date('H:i:s'),
                'vade_tarihi'           => !empty($header['vade_tarihi']) ? $header['vade_tarihi'] : null,
                'alici_vkn_tckn'        => $header['alici_vkn_tckn'] ?? '',
                'alici_unvan'           => $header['alici_unvan'] ?? '',
                'alici_vergi_dairesi'   => $header['alici_vergi_dairesi'] ?? null,
                'alici_adres'           => $header['alici_adres'] ?? null,
                'alici_il'              => $header['alici_il'] ?? null,
                'alici_ilce'            => $header['alici_ilce'] ?? null,
                'alici_ulke'            => $header['alici_ulke'] ?? 'Türkiye',
                'alici_eposta'          => $header['alici_eposta'] ?? null,
                'alici_telefon'         => $header['alici_telefon'] ?? null,
                'alici_posta_kutusu'    => $header['alici_posta_kutusu'] ?? null,
                'para_birimi'           => $header['para_birimi'] ?? 'TRY',
                'doviz_kuru'            => $header['doviz_kuru'] ?? 1.0000,
                'satir_toplami'         => $satirToplami,
                'iskonto_toplami'       => $iskontoToplami,
                'kdv_matrahi'           => $kdvMatrahi,
                'hesaplanan_kdv'        => $hesaplananKdv,
                'tevkifat_tutari'       => $tevkifatTutari,
                'odenecek_tutar'        => $odenecekTutar,
                'notlar'                => $header['notlar'] ?? null,
                'iade_fatura_no' => $header['iade_fatura_no'] ?? null,
                'iade_fatura_tarihi' => $header['iade_fatura_tarihi'] ?? null,
                'siparis_no'            => $header['siparis_no'] ?? null,
                'siparis_tarihi'        => !empty($header['siparis_tarihi']) ? $header['siparis_tarihi'] : null,
                'irsaliye_no'           => $header['irsaliye_no'] ?? null,
                'irsaliye_tarihi'       => !empty($header['irsaliye_tarihi']) ? $header['irsaliye_tarihi'] : null,
                'entegrator_durum_kodu' => $header['entegrator_durum_kodu'] ?? 'TASLAK',
                'olusturan_user_id'     => $userId
            ]);

            $faturaId = (int)$this->db->lastInsertId();

            // Satırları Ekle
            $lineStmt = $this->db->prepare("
                INSERT INTO fatura_satirlari (
                    fatura_id, sira_no, urun_hizmet_adi, urun_kodu, miktar, birim,
                    birim_fiyat, iskonto_orani, iskonto_tutari, kdv_orani, kdv_tutari,
                    tevkifat_kodu, tevkifat_orani, tevkifat_tutari, istisna_kodu, istisna_aciklama, satir_toplami
                ) VALUES (
                    :fatura_id, :sira_no, :urun_hizmet_adi, :urun_kodu, :miktar, :birim,
                    :birim_fiyat, :iskonto_orani, :iskonto_tutari, :kdv_orani, :kdv_tutari,
                    :tevkifat_kodu, :tevkifat_orani, :tevkifat_tutari, :istisna_kodu, :istisna_aciklama, :satir_toplami
                )
            ");

            $siraNo = 1;
            foreach ($lines as $line) {
                $miktar = (float)($line['miktar'] ?? 1);
                $birimFiyat = (float)($line['birim_fiyat'] ?? 0);
                $iskontoOrani = (float)($line['iskonto_orani'] ?? 0);
                $kdvOrani = (float)($line['kdv_orani'] ?? 20);
                $tevkifatOrani = (float)($line['tevkifat_orani'] ?? 0);

                $iskontoTutari = $line['iskonto_tutari'];
                $kdvTutari = $line['kdv_tutari'];
                $tevkifat = $line['tevkifat_tutari'];
                $satirNet = $line['satir_toplami'];

                $lineStmt->execute([
                    'fatura_id'       => $faturaId,
                    'sira_no'         => $siraNo++,
                    'urun_hizmet_adi' => $line['urun_hizmet_adi'] ?? '',
                    'urun_kodu'       => $line['urun_kodu'] ?? null,
                    'miktar'          => $miktar,
                    'birim'           => $line['birim'] ?? 'C62',
                    'birim_fiyat'     => $birimFiyat,
                    'iskonto_orani'   => $iskontoOrani,
                    'iskonto_tutari'  => $iskontoTutari,
                    'kdv_orani'       => $kdvOrani,
                    'kdv_tutari'      => $kdvTutari,
                    'tevkifat_kodu'   => $line['tevkifat_kodu'] ?? null,
                    'tevkifat_orani'  => $tevkifatOrani > 0 ? $tevkifatOrani : null,
                    'tevkifat_tutari' => $tevkifat,
                    'istisna_kodu'    => $line['istisna_kodu'] ?? null,
                    'istisna_aciklama' => $line['istisna_aciklama'] ?? null,
                    'satir_toplami'   => $satirNet
                ]);
            }

            $this->db->commit();

            return $faturaId;
        } catch (\Exception $e) {
            $this->db->rollBack();
            error_log("EInvoiceModel::createInvoice Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Taslak Faturayı Günceller
     */
    public function updateInvoice(int $invoiceId, int $firmId, array $header, array $lines, int $userId): bool
    {
        $this->db->beginTransaction();
        try {
            // Kontrol: Fatura taslak mı?
            $checkStmt = $this->db->prepare("SELECT entegrator_durum_kodu FROM faturalar WHERE id = :id AND firm_id = :firm_id AND deleted_at IS NULL AND yon = 'GIDEN' AND ubl_xml_path IS NULL AND (kaynak_xml IS NULL OR kaynak_xml = '') AND edm_referans_no IS NULL AND islem_belirsiz IS NULL LIMIT 1 FOR UPDATE");
            $checkStmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
            $currentStatus = $checkStmt->fetchColumn();

            if (!$currentStatus) {
                $this->db->rollBack();
                return false;
            }

            if ($currentStatus !== 'TASLAK') {
                $this->db->rollBack();
                throw new \Exception("Sadece taslak durumundaki faturalar düzenlenebilir.");
            }

            $calculated = (new \App\Service\InvoiceCalculationService())->calculate($lines);
            $lines = $calculated['lines'];
            $satirToplami = $calculated['header']['satir_toplami'];
            $iskontoToplami = $calculated['header']['iskonto_toplami'];
            $kdvMatrahi = $calculated['header']['kdv_matrahi'];
            $hesaplananKdv = $calculated['header']['hesaplanan_kdv'];
            $tevkifatTutari = $calculated['header']['tevkifat_tutari'];
            $odenecekTutar = $calculated['header']['odenecek_tutar'];

            $stmt = $this->db->prepare("
                UPDATE faturalar SET
                    cari_id = :cari_id,
                    belge_turu = :belge_turu,
                    fatura_profili = :fatura_profili,
                    fatura_tipi = :fatura_tipi,
                    seri_no = :seri_no,
                    fatura_tarihi = :fatura_tarihi,
                    duzenleme_saati = :duzenleme_saati,
                    vade_tarihi = :vade_tarihi,
                    alici_vkn_tckn = :alici_vkn_tckn,
                    alici_unvan = :alici_unvan,
                    alici_vergi_dairesi = :alici_vergi_dairesi,
                    alici_adres = :alici_adres,
                    alici_il = :alici_il,
                    alici_ilce = :alici_ilce,
                    alici_ulke = :alici_ulke,
                    alici_eposta = :alici_eposta,
                    alici_telefon = :alici_telefon,
                    alici_posta_kutusu = :alici_posta_kutusu,
                    para_birimi = :para_birimi,
                    doviz_kuru = :doviz_kuru,
                    satir_toplami = :satir_toplami,
                    iskonto_toplami = :iskonto_toplami,
                    kdv_matrahi = :kdv_matrahi,
                    hesaplanan_kdv = :hesaplanan_kdv,
                    tevkifat_tutari = :tevkifat_tutari,
                    odenecek_tutar = :odenecek_tutar,
                    notlar = :notlar, iade_fatura_no = :iade_fatura_no, iade_fatura_tarihi = :iade_fatura_tarihi,
                    siparis_no = :siparis_no,
                    siparis_tarihi = :siparis_tarihi,
                    irsaliye_no = :irsaliye_no,
                    irsaliye_tarihi = :irsaliye_tarihi,
                    updated_at = NOW()
                WHERE id = :id AND firm_id = :firm_id
            ");

            $stmt->execute([
                'id'                    => $invoiceId,
                'firm_id'               => $firmId,
                'cari_id'               => !empty($header['cari_id']) ? (int)$header['cari_id'] : null,
                'belge_turu'            => $header['belge_turu'] ?? 'EFATURA',
                'fatura_profili'        => $header['fatura_profili'] ?? 'TICARIFATURA',
                'fatura_tipi'           => $header['fatura_tipi'] ?? 'SATIS',
                'seri_no'               => !empty($header['seri_no']) ? strtoupper(trim((string)$header['seri_no'])) : null,
                'fatura_tarihi'         => $header['fatura_tarihi'] ?? date('Y-m-d'),
                'duzenleme_saati'       => $header['duzenleme_saati'] ?? date('H:i:s'),
                'vade_tarihi'           => !empty($header['vade_tarihi']) ? $header['vade_tarihi'] : null,
                'alici_vkn_tckn'        => $header['alici_vkn_tckn'] ?? '',
                'alici_unvan'           => $header['alici_unvan'] ?? '',
                'alici_vergi_dairesi'   => $header['alici_vergi_dairesi'] ?? null,
                'alici_adres'           => $header['alici_adres'] ?? null,
                'alici_il'              => $header['alici_il'] ?? null,
                'alici_ilce'            => $header['alici_ilce'] ?? null,
                'alici_ulke'            => $header['alici_ulke'] ?? 'Türkiye',
                'alici_eposta'          => $header['alici_eposta'] ?? null,
                'alici_telefon'         => $header['alici_telefon'] ?? null,
                'alici_posta_kutusu'    => $header['alici_posta_kutusu'] ?? null,
                'para_birimi'           => $header['para_birimi'] ?? 'TRY',
                'doviz_kuru'            => $header['doviz_kuru'] ?? 1.0000,
                'satir_toplami'         => $satirToplami,
                'iskonto_toplami'       => $iskontoToplami,
                'kdv_matrahi'           => $kdvMatrahi,
                'hesaplanan_kdv'        => $hesaplananKdv,
                'tevkifat_tutari'       => $tevkifatTutari,
                'odenecek_tutar'        => $odenecekTutar,
                'notlar'                => $header['notlar'] ?? null,
                'iade_fatura_no' => $header['iade_fatura_no'] ?? null,
                'iade_fatura_tarihi' => $header['iade_fatura_tarihi'] ?? null,
                'siparis_no'            => $header['siparis_no'] ?? null,
                'siparis_tarihi'        => !empty($header['siparis_tarihi']) ? $header['siparis_tarihi'] : null,
                'irsaliye_no'           => $header['irsaliye_no'] ?? null,
                'irsaliye_tarihi'       => !empty($header['irsaliye_tarihi']) ? $header['irsaliye_tarihi'] : null
            ]);

            // Eski Satırları Sil
            $delStmt = $this->db->prepare("UPDATE fatura_satirlari SET deleted_at = NOW(), is_active = 0 WHERE fatura_id = :fatura_id AND deleted_at IS NULL");
            $delStmt->execute(['fatura_id' => $invoiceId]);

            // Yeni Satırları Ekle
            $lineStmt = $this->db->prepare("
                INSERT INTO fatura_satirlari (
                    fatura_id, sira_no, urun_hizmet_adi, urun_kodu, miktar, birim,
                    birim_fiyat, iskonto_orani, iskonto_tutari, kdv_orani, kdv_tutari,
                    tevkifat_kodu, tevkifat_orani, tevkifat_tutari, istisna_kodu, istisna_aciklama, satir_toplami
                ) VALUES (
                    :fatura_id, :sira_no, :urun_hizmet_adi, :urun_kodu, :miktar, :birim,
                    :birim_fiyat, :iskonto_orani, :iskonto_tutari, :kdv_orani, :kdv_tutari,
                    :tevkifat_kodu, :tevkifat_orani, :tevkifat_tutari, :istisna_kodu, :istisna_aciklama, :satir_toplami
                )
            ");

            $siraNo = 1;
            foreach ($lines as $line) {
                $miktar = (float)($line['miktar'] ?? 1);
                $birimFiyat = (float)($line['birim_fiyat'] ?? 0);
                $iskontoOrani = (float)($line['iskonto_orani'] ?? 0);
                $kdvOrani = (float)($line['kdv_orani'] ?? 20);
                $tevkifatOrani = (float)($line['tevkifat_orani'] ?? 0);

                $iskontoTutari = $line['iskonto_tutari'];
                $kdvTutari = $line['kdv_tutari'];
                $tevkifat = $line['tevkifat_tutari'];
                $satirNet = $line['satir_toplami'];

                $lineStmt->execute([
                    'fatura_id'       => $invoiceId,
                    'sira_no'         => $siraNo++,
                    'urun_hizmet_adi' => $line['urun_hizmet_adi'] ?? '',
                    'urun_kodu'       => $line['urun_kodu'] ?? null,
                    'miktar'          => $miktar,
                    'birim'           => $line['birim'] ?? 'C62',
                    'birim_fiyat'     => $birimFiyat,
                    'iskonto_orani'   => $iskontoOrani,
                    'iskonto_tutari'  => $iskontoTutari,
                    'kdv_orani'       => $kdvOrani,
                    'kdv_tutari'      => $kdvTutari,
                    'tevkifat_kodu'   => $line['tevkifat_kodu'] ?? null,
                    'tevkifat_orani'  => $tevkifatOrani > 0 ? $tevkifatOrani : null,
                    'tevkifat_tutari' => $tevkifat,
                    'istisna_kodu'    => $line['istisna_kodu'] ?? null,
                    'istisna_aciklama' => $line['istisna_aciklama'] ?? null,
                    'satir_toplami'   => $satirNet
                ]);
            }

            $this->db->commit();
            return true;
        } catch (\Exception $e) {
            $this->db->rollBack();
            error_log("EInvoiceModel::updateInvoice Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fatura ve Satır Detaylarını Getirir
     */
    public function getInvoiceById(int $invoiceId, int $firmId): ?array
    {
        try {
            $stmt = $this->db->prepare("
                SELECT f.*, c.unvan AS CariAdi, c.telefon AS cari_telefon, c.eposta AS cari_email
                FROM faturalar f
                LEFT JOIN efatura_cariler c ON c.id = f.cari_id AND c.firm_id = f.firm_id
                WHERE f.id = :id AND f.firm_id = :firm_id AND f.deleted_at IS NULL
                LIMIT 1
            ");
            $stmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
            $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$invoice) {
                return null;
            }

            $linesStmt = $this->db->prepare("
                SELECT * FROM fatura_satirlari
                WHERE fatura_id = :fatura_id AND deleted_at IS NULL AND is_active = 1
                ORDER BY sira_no ASC
            ");
            $linesStmt->execute(['fatura_id' => $invoiceId]);
            $invoice['satirlar'] = $linesStmt->fetchAll(PDO::FETCH_ASSOC);

            return $invoice;
        } catch (\PDOException $e) {
            error_log("EInvoiceModel::getInvoiceById Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Gelen Faturadan İade Faturası Taslağı Oluşturmak İçin Fatura ve Kalem Bilgilerini Getirir
     */
    public function getIncomingInvoiceForReturn(int $invoiceId, int $firmId, bool $anyDirection = false): ?array
    {
        try {
            $directionSql = $anyDirection ? "yon IN ('GELEN', 'GIDEN')" : "yon = 'GELEN'";
            $stmt = $this->db->prepare("
                SELECT * FROM faturalar 
                WHERE id = :id AND firm_id = :firm_id AND $directionSql AND deleted_at IS NULL
                LIMIT 1
            ");
            $stmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
            $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$invoice) {
                return null;
            }

            // Satırları Çek
            $linesStmt = $this->db->prepare("
                SELECT * FROM fatura_satirlari
                WHERE fatura_id = :fatura_id AND deleted_at IS NULL AND is_active = 1
                ORDER BY sira_no ASC
            ");
            $linesStmt->execute(['fatura_id' => $invoiceId]);
            $rawLines = $linesStmt->fetchAll(PDO::FETCH_ASSOC);

            // Tedarikçi VKN/TCKN ile sistemde kayıtlı cari eşleştirmesi ara
            $matchedCariId = null;
            $vkn = trim((string)($invoice['alici_vkn_tckn'] ?? ''));
            if ($vkn !== '') {
                // Önce efatura_cariler tablosuna bak
                $cStmt = $this->db->prepare("
                    SELECT id, posta_kutusu FROM efatura_cariler 
                    WHERE firm_id = :firm_id AND vkn_tckn = :vkn AND is_active = 1 AND deleted_at IS NULL 
                    LIMIT 1
                ");
                $cStmt->execute(['firm_id' => $firmId, 'vkn' => $vkn]);
                $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);
                if ($cRow) {
                    $matchedCariId = $cRow['id'];
                    if (empty($invoice['alici_posta_kutusu']) && !empty($cRow['posta_kutusu'])) {
                        $invoice['alici_posta_kutusu'] = $cRow['posta_kutusu'];
                    }
                }
            }

            // XML üzerinden temiz satır ürün isimlerini çıkarma (varsa)
            $cleanItemNamesByLine = [];
            $xmlContent = $invoice['kaynak_xml'] ?? '';
            if (empty($xmlContent) && !empty($invoice['ubl_xml_path']) && file_exists($invoice['ubl_xml_path'])) {
                $xmlContent = file_get_contents($invoice['ubl_xml_path']);
            }
            if (!empty($xmlContent)) {
                try {
                    $dom = new \DOMDocument();
                    if (@$dom->loadXML($xmlContent, LIBXML_NONET)) {
                        $xp = new \DOMXPath($dom);
                        $xp->registerNamespace('i', 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2');
                        $xp->registerNamespace('cac', 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2');
                        $xp->registerNamespace('cbc', 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2');
                        $lineNodes = $xp->query('/i:Invoice/cac:InvoiceLine');
                        $idx = 0;
                        foreach ($lineNodes as $lNode) {
                            $idx++;
                            $rawName = trim((string)$xp->evaluate('string(cac:Item/cbc:Name)', $lNode));
                            $rawDesc = trim((string)$xp->evaluate('string(cac:Item/cbc:Description)', $lNode));
                            $cleanItemNamesByLine[$idx] = $rawName ?: ($rawDesc ?: '');
                        }
                    }
                } catch (\Throwable $e) {
                    error_log("getIncomingInvoiceForReturn XML parse item name error: " . $e->getMessage());
                }
            }

            $formattedLines = [];
            $lineIndex = 0;
            foreach ($rawLines as $l) {
                $lineIndex++;
                // 1. Temiz ürün adı belirleme
                if (!empty($cleanItemNamesByLine[$lineIndex])) {
                    $itemText = $cleanItemNamesByLine[$lineIndex];
                } else {
                    $itemText = $l['urun_hizmet_adi'] ?? ($l['mal_hizmet_adi'] ?? '');
                    // Eğer istisna_aciklama ürün adının sonuna yapıştırılmışsa temizle
                    if (!empty($l['istisna_aciklama'])) {
                        $suffix = ' - ' . $l['istisna_aciklama'];
                        if (str_ends_with($itemText, $suffix)) {
                            $itemText = substr($itemText, 0, -strlen($suffix));
                        }
                    }
                    // SERILOT= vb. not kalıntılarını temizle
                    $itemText = preg_replace('/\s*-\s*SERILOT=.*$/i', '', $itemText);
                }

                $hasTevkifat = !empty($l['tevkifat_kodu']) && trim((string)$l['tevkifat_kodu']) !== '';
                $hasIstisna = !empty($l['istisna_kodu']) && trim((string)$l['istisna_kodu']) !== '';

                $formattedLines[] = [
                    'urun_hizmet_adi'  => $itemText,
                    'aciklama'         => $itemText,
                    'mal_hizmet_adi'   => $itemText,
                    'urun_kodu'        => $l['urun_kodu'] ?? '',
                    'miktar'           => $l['miktar'] ?? '1.00',
                    'birim'            => $l['birim'] ?? 'C62',
                    'birim_fiyat'      => $l['birim_fiyat'] ?? '0.00',
                    'iskonto_orani'    => $l['iskonto_orani'] ?? '0.00',
                    'iskonto_tutari'   => $l['iskonto_tutari'] ?? '0.00',
                    'kdv_orani'        => $l['kdv_orani'] ?? '20',
                    'kdv_tutari'       => $l['kdv_tutari'] ?? '0.00',
                    'tevkifat_kodu'    => $hasTevkifat ? $l['tevkifat_kodu'] : '',
                    'tevkifat_orani'   => $hasTevkifat ? ($l['tevkifat_orani'] ?? '0') : '0',
                    'tevkifat_tutari'  => $hasTevkifat ? ($l['tevkifat_tutari'] ?? '0.00') : '0.00',
                    'istisna_kodu'     => $hasIstisna ? $l['istisna_kodu'] : '',
                    'istisna_aciklama' => $hasIstisna ? ($l['istisna_aciklama'] ?? '') : '',
                    'satir_toplami'    => $l['satir_toplami'] ?? '0.00'
                ];
            }

            $faturaNo = $invoice['fatura_no'] ?: '';
            $faturaTarihi = $invoice['fatura_tarihi'] ?: date('Y-m-d');

            return [
                'is_return_draft'     => true,
                'source_invoice_id'   => (int)$invoice['id'],
                'source_fatura_no'    => $faturaNo,
                'cari_id'             => $matchedCariId,
                'alici_unvan'         => $invoice['alici_unvan'] ?? '',
                'alici_vkn_tckn'      => $invoice['alici_vkn_tckn'] ?? '',
                'alici_vergi_dairesi' => $invoice['alici_vergi_dairesi'] ?? '',
                'alici_adres'         => $invoice['alici_adres'] ?? '',
                'alici_il'            => $invoice['alici_il'] ?? 'Kayseri',
                'alici_ilce'          => $invoice['alici_ilce'] ?? '',
                'alici_ulke'          => $invoice['alici_ulke'] ?? 'Türkiye',
                'alici_eposta'        => $invoice['alici_eposta'] ?? '',
                'alici_telefon'       => $invoice['alici_telefon'] ?? '',
                'alici_posta_kutusu'  => $invoice['alici_posta_kutusu'] ?? '',
                'fatura_tipi'         => 'IADE',
                'fatura_profili'      => 'TEMELFATURA',
                'belge_turu'          => (!empty($invoice['alici_posta_kutusu']) || ($invoice['belge_turu'] ?? '') === 'EFATURA') ? 'EFATURA' : 'EARSIV',
                'para_birimi'         => $invoice['para_birimi'] ?? 'TRY',
                'doviz_kuru'          => $invoice['doviz_kuru'] ?? '1.0000',
                'iade_fatura_no'      => $faturaNo,
                'iade_fatura_tarihi'  => $faturaTarihi,
                'notlar'              => $faturaNo ? ($faturaNo . " nolu gelen faturanın iadesidir.") : "Gelen faturanın iadesidir.",
                'satirlar'            => $formattedLines
            ];
        } catch (\PDOException $e) {
            error_log("EInvoiceModel::getIncomingInvoiceForReturn Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * ETTN (UUID) İle Faturayı Getirir
     */
    public function getInvoiceByEttn(string $ettn, int $firmId): ?array
    {
        try {
            $stmt = $this->db->prepare("SELECT id FROM faturalar WHERE ettn = :ettn AND firm_id = :firm_id AND deleted_at IS NULL LIMIT 1");
            $stmt->execute(['ettn' => $ettn, 'firm_id' => $firmId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $this->getInvoiceById((int)$row['id'], $firmId);
            }
            return null;
        } catch (\PDOException $e) {
            error_log("EInvoiceModel::getInvoiceByEttn Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Fatura Durumunu Günceller
     */
    public function updateInvoiceStatus(int $invoiceId, int $firmId, array $data): bool
    {
        try {
            $fields = [];
            $params = ['id' => $invoiceId, 'firm_id' => $firmId];

            $allowed = [
                'fatura_no', 'entegrator_durum_kodu', 'gib_durum_kodu', 'gib_durum_aciklamasi',
                'edm_referans_no', 'ticari_yanit', 'ubl_xml_path', 'pdf_path',
                'alici_unvan', 'alici_vkn_tckn', 'fatura_tarihi', 'odenecek_tutar',
                'satir_toplami', 'kdv_matrahi', 'hesaplanan_kdv', 'tevkifat_tutari',
                'fatura_profili', 'fatura_tipi', 'belge_turu', 'edm_durum', 'zarf_id',
                'alici_posta_kutusu', 'earsiv_rapor_durum', 'earsiv_rapor_aciklama', 'earsiv_iptal_rapor_durum', 'earsiv_iptal_rapor_aciklama', 'islem_belirsiz'
            ];

            foreach ($allowed as $field) {
                if (array_key_exists($field, $data)) {
                    $fields[] = "$field = :$field";
                    $params[$field] = $data[$field];
                }
            }

            if (empty($fields)) {
                return false;
            }

            $fieldsSql = implode(', ', $fields);
            $stmt = $this->db->prepare("UPDATE faturalar SET $fieldsSql, updated_at = NOW() WHERE id = :id AND firm_id = :firm_id AND deleted_at IS NULL");
            return $stmt->execute($params);
        } catch (\PDOException $e) {
            error_log("EInvoiceModel::updateInvoiceStatus Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Kolon Filtreleri İçin Tablodaki Tüm Benzersiz Değerleri Döndürür
     */
    public function getUniqueValues(string $column, int $firmId, string $yon = 'GIDEN', string $listType = 'giden'): array
    {
        $columnMap = [
            'belge_turu'            => 'f.belge_turu',
            'fatura_profili'        => 'f.fatura_profili',
            'senaryo'               => 'f.fatura_profili',
            'fatura_tipi'           => 'f.fatura_tipi',
            'durum'                 => ($listType === 'gelen') ? 'f.ticari_yanit' : 'f.entegrator_durum_kodu',
            'entegrator_durum_kodu' => 'f.entegrator_durum_kodu',
            'ticari_yanit'          => 'f.ticari_yanit',
            'alici_unvan'           => 'f.alici_unvan',
            'gonderici_unvan'       => 'f.alici_unvan',
            'para_birimi'           => 'f.para_birimi',
            'edm_durum'             => 'f.edm_durum'
        ];

        if ($column === 'kalemler_ozet' || $column === 'urun_hizmet_adi') {
            $where = "f.firm_id = :firm_id AND f.deleted_at IS NULL";
            $bind = ['firm_id' => $firmId];
            if ($listType === 'taslak') {
                $where .= " AND f.yon = 'GIDEN' AND f.entegrator_durum_kodu = 'TASLAK'";
            } elseif ($listType === 'gelen') {
                $where .= " AND f.yon = 'GELEN'";
            } else {
                $where .= " AND f.yon = 'GIDEN' AND f.entegrator_durum_kodu <> 'TASLAK'";
            }
            try {
                $stmt = $this->db->prepare("
                    SELECT DISTINCT TRIM(fs.urun_hizmet_adi) as val 
                    FROM fatura_satirlari fs 
                    JOIN faturalar f ON f.id = fs.fatura_id 
                    WHERE $where AND fs.deleted_at IS NULL AND fs.urun_hizmet_adi IS NOT NULL AND TRIM(fs.urun_hizmet_adi) <> '' 
                    ORDER BY val ASC
                ");
                $stmt->execute($bind);
                return array_values(array_filter($stmt->fetchAll(PDO::FETCH_COLUMN)));
            } catch (\PDOException $e) {
                error_log("EInvoiceModel::getUniqueValues Error: " . $e->getMessage());
                return [];
            }
        }

        $dbCol = $columnMap[$column] ?? null;
        if (!$dbCol) {
            $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
            if (in_array($safeCol, ['belge_turu', 'fatura_profili', 'fatura_tipi', 'entegrator_durum_kodu', 'alici_unvan', 'para_birimi', 'ticari_yanit', 'edm_durum'], true)) {
                $dbCol = "f.$safeCol";
            }
        }

        if (!$dbCol) {
            return [];
        }

        $where = "f.firm_id = :firm_id AND f.deleted_at IS NULL AND $dbCol IS NOT NULL AND $dbCol <> ''";
        $bind = ['firm_id' => $firmId];

        if ($listType === 'taslak') {
            $where .= " AND f.yon = 'GIDEN' AND f.entegrator_durum_kodu = 'TASLAK'";
        } elseif ($listType === 'gelen') {
            $where .= " AND f.yon = 'GELEN'";
        } else {
            $where .= " AND f.yon = 'GIDEN' AND f.entegrator_durum_kodu <> 'TASLAK'";
        }

        try {
            $stmt = $this->db->prepare("SELECT DISTINCT $dbCol as val FROM faturalar f WHERE $where ORDER BY val ASC");
            $stmt->execute($bind);
            $rawVals = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $formatted = [];
            foreach ($rawVals as $v) {
                if ($v === null || $v === '') continue;
                $formatted[] = (string)$v;
            }

            return $formatted;
        } catch (\PDOException $e) {
            error_log("EInvoiceModel::getUniqueValues Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * DataTables AJAX Sunucu Taraflı Liste Sorgusu
     */
    public function ajaxList(array $params, int $firmId, string $yon = 'GIDEN', string $listType = 'giden'): array
    {
        $draw = (int)($params['draw'] ?? 1);
        $start = max(0, (int)($params['start'] ?? 0));
        $length = (int)($params['length'] ?? 10);
        $search = $params['search']['value'] ?? '';

        $where = "f.firm_id = :firm_id AND f.deleted_at IS NULL";
        $bind = ['firm_id' => $firmId];

        if ($listType === 'taslak') {
            $where .= " AND f.yon = 'GIDEN' AND f.entegrator_durum_kodu = 'TASLAK'";
        } elseif ($listType === 'gelen') {
            $where .= " AND f.yon = 'GELEN'";
        } else {
            // Gönderilmiş ve süreçteki faturalar taslak listesine dahil edilmez.
            $where .= " AND f.yon = 'GIDEN' AND f.entegrator_durum_kodu <> 'TASLAK'";
        }

        if (!empty($params['durum_filtre']) && $params['durum_filtre'] !== 'all') {
            if ($listType === 'gelen' && in_array($params['durum_filtre'], ['KABUL', 'RED', 'BEKLIYOR'], true)) {
                $where .= " AND f.ticari_yanit = :durum_filtre";
                $bind['durum_filtre'] = $params['durum_filtre'];
            } elseif ($listType === 'giden' && in_array($params['durum_filtre'], ['ONAYLANDI', 'GIB_ONAYLI', 'GONDERILDI'], true)) {
                $where .= " AND f.entegrator_durum_kodu IN ('ONAYLANDI', 'GONDERILDI')";
            } elseif ($listType === 'giden' && in_array($params['durum_filtre'], ['BEKLIYOR', 'BEKLEYEN', 'KUYRUKTA', 'BEKLEYEN_ILETILEN'], true)) {
                $where .= " AND f.entegrator_durum_kodu IN ('KUYRUKTA', 'BEKLIYOR')";
            } elseif ($listType === 'giden' && $params['durum_filtre'] === 'IPTAL') {
                $where .= " AND f.entegrator_durum_kodu = 'IPTAL'";
            } else {
                $where .= " AND f.entegrator_durum_kodu = :durum_filtre";
                $bind['durum_filtre'] = $params['durum_filtre'];
            }
        }

        if (!empty($params['belge_turu_filtre']) && $params['belge_turu_filtre'] !== 'all') {
            $where .= " AND f.belge_turu = :belge_turu_filtre";
            $bind['belge_turu_filtre'] = $params['belge_turu_filtre'];
        }

        // Genel Tarih Aralığı Filtresi (Varsayılan: İçinde Bulunulan Ay)
        if (!empty($params['baslangic_tarihi'])) {
            $where .= " AND f.fatura_tarihi >= :range_start_date";
            $bind['range_start_date'] = date('Y-m-d', strtotime($params['baslangic_tarihi']));
        }
        if (!empty($params['bitis_tarihi'])) {
            $where .= " AND f.fatura_tarihi <= :range_end_date";
            $bind['range_end_date'] = date('Y-m-d', strtotime($params['bitis_tarihi']));
        }

        $fieldMapByData = [
            'fatura_no'             => 'f.fatura_no',
            'fatura_tarihi'         => 'f.fatura_tarihi',
            'alici_unvan'           => 'f.alici_unvan',
            'alici_vkn_tckn'        => 'f.alici_vkn_tckn',
            'belge_turu'            => 'f.belge_turu',
            'fatura_profili'        => 'f.fatura_profili',
            'kalemler_ozet'         => 'kalemler_ozet',
            'urun_hizmet_adi'       => 'kalemler_ozet',
            'odenecek_tutar'        => 'f.odenecek_tutar',
            'toplam_tahsilat'       => 't.toplam_tahsilat',
            'tahsil_edilen_tutar'   => 't.toplam_tahsilat',
            'entegrator_durum_kodu' => 'f.entegrator_durum_kodu',
            'durum'                 => ($listType === 'gelen') ? 'f.ticari_yanit' : 'f.entegrator_durum_kodu',
            'ticari_yanit'          => 'f.ticari_yanit'
        ];

        // Header column filters (datatable-filters.js gelişmiş filtre desteği)
        if (!empty($params['columns']) && is_array($params['columns'])) {
            foreach ($params['columns'] as $idx => $colData) {
                $rawVal = trim($colData['search']['value'] ?? '');
                if ($rawVal === '') {
                    continue;
                }

                $colName = trim($colData['data'] ?? '');
                $field = $fieldMapByData[$colName] ?? null;
                if (!$field) {
                    // Indeks bazlı fallback
                    if ($listType === 'gelen') {
                        $legacyIdxMap = [
                            2 => 'f.fatura_no', 3 => 'f.fatura_tarihi', 4 => 'f.alici_unvan',
                            5 => 'f.alici_vkn_tckn', 6 => 'f.belge_turu', 7 => 'f.fatura_profili',
                            8 => 'kalemler_ozet', 9 => 'f.odenecek_tutar', 10 => 'f.ticari_yanit'
                        ];
                    } else {
                        $legacyIdxMap = [
                            2 => 'f.fatura_no', 3 => 'f.fatura_tarihi', 4 => 'f.alici_unvan',
                            5 => 'f.alici_vkn_tckn', 6 => 'f.belge_turu', 7 => 'f.fatura_profili',
                            8 => 'kalemler_ozet', 9 => 'f.odenecek_tutar', 11 => 't.toplam_tahsilat',
                            12 => 'f.entegrator_durum_kodu'
                        ];
                    }
                    $field = $legacyIdxMap[$idx] ?? null;
                }

                if (!$field) {
                    continue;
                }

                $paramKey = 'col_f_' . $idx;

                if (strpos($rawVal, ':') !== false) {
                    list($mode, $filterVal) = explode(':', $rawVal, 2);
                    $vals = explode('|', $filterVal);
                    $primaryVal = trim($vals[0] ?? '');

                    if ($field === 'kalemler_ozet') {
                        // Kalemler / Ürün adı ve Fatura Açıklamaları bazlı filtre
                        if ($mode === 'multi') {
                            $mConds = [];
                            foreach ($vals as $vIdx => $v) {
                                $v = trim($v);
                                if ($v === '') continue;
                                $vParam = "{$paramKey}_m_{$vIdx}";
                                $mConds[] = "(
                                    f.notlar LIKE :$vParam 
                                    OR EXISTS (
                                        SELECT 1 FROM fatura_satirlari fs 
                                        WHERE fs.fatura_id = f.id 
                                          AND fs.deleted_at IS NULL 
                                          AND (fs.urun_hizmet_adi LIKE :$vParam OR fs.urun_kodu LIKE :$vParam OR fs.istisna_aciklama LIKE :$vParam)
                                    )
                                )";
                                $bind[$vParam] = "%$v%";
                            }
                            if (!empty($mConds)) {
                                $where .= " AND (" . implode(" OR ", $mConds) . ")";
                            }
                        } elseif ($mode === 'not_contains') {
                            $where .= " AND (
                                (f.notlar IS NULL OR f.notlar NOT LIKE :$paramKey)
                                AND NOT EXISTS (
                                    SELECT 1 FROM fatura_satirlari fs 
                                    WHERE fs.fatura_id = f.id 
                                      AND fs.deleted_at IS NULL 
                                      AND (fs.urun_hizmet_adi LIKE :$paramKey OR fs.urun_kodu LIKE :$paramKey OR fs.istisna_aciklama LIKE :$paramKey)
                                )
                            )";
                            $bind[$paramKey] = "%$primaryVal%";
                        } else {
                            $where .= " AND (
                                f.notlar LIKE :$paramKey 
                                OR EXISTS (
                                    SELECT 1 FROM fatura_satirlari fs 
                                    WHERE fs.fatura_id = f.id 
                                      AND fs.deleted_at IS NULL 
                                      AND (fs.urun_hizmet_adi LIKE :$paramKey OR fs.urun_kodu LIKE :$paramKey OR fs.istisna_aciklama LIKE :$paramKey)
                                )
                            )";
                            $bind[$paramKey] = "%$primaryVal%";
                        }
                        continue;
                    }

                    // Sayısal alanlar için temizlik
                    if ($field === 'f.odenecek_tutar') {
                        if (!in_array($mode, ['null', 'not_null'])) {
                            $primaryVal = \App\Helper\Helper::formattedMoneyToNumber($primaryVal);
                        }
                    }

                    switch ($mode) {
                        case 'multi':
                            if (!empty($vals)) {
                                $multiConditions = [];
                                foreach ($vals as $vIdx => $v) {
                                    $v = trim($v);
                                    if ($v === '') continue;
                                    $vParam = "{$paramKey}_m_{$vIdx}";
                                    $multiConditions[] = "$field LIKE :$vParam";
                                    $bind[$vParam] = "%$v%";
                                }
                                if (!empty($multiConditions)) {
                                    $where .= " AND (" . implode(" OR ", $multiConditions) . ")";
                                }
                            }
                            break;
                        case 'contains':
                            $where .= " AND $field LIKE :$paramKey";
                            $bind[$paramKey] = "%$primaryVal%";
                            break;
                        case 'not_contains':
                            $where .= " AND $field NOT LIKE :$paramKey";
                            $bind[$paramKey] = "%$primaryVal%";
                            break;
                        case 'equals':
                            if ($field === 'f.fatura_tarihi') {
                                $where .= " AND $field = :$paramKey";
                                $bind[$paramKey] = date('Y-m-d', strtotime($primaryVal));
                            } else {
                                $where .= " AND $field = :$paramKey";
                                $bind[$paramKey] = $primaryVal;
                            }
                            break;
                        case 'not_equals':
                            if ($field === 'f.fatura_tarihi') {
                                $where .= " AND $field != :$paramKey";
                                $bind[$paramKey] = date('Y-m-d', strtotime($primaryVal));
                            } else {
                                $where .= " AND $field != :$paramKey";
                                $bind[$paramKey] = $primaryVal;
                            }
                            break;
                        case 'starts_with':
                            $where .= " AND $field LIKE :$paramKey";
                            $bind[$paramKey] = "$primaryVal%";
                            break;
                        case 'ends_with':
                            $where .= " AND $field LIKE :$paramKey";
                            $bind[$paramKey] = "%$primaryVal";
                            break;
                        case 'greater_than':
                            $where .= " AND $field > :$paramKey";
                            $bind[$paramKey] = $primaryVal;
                            break;
                        case 'less_than':
                            $where .= " AND $field < :$paramKey";
                            $bind[$paramKey] = $primaryVal;
                            break;
                        case 'greater_equal':
                            $where .= " AND $field >= :$paramKey";
                            $bind[$paramKey] = $primaryVal;
                            break;
                        case 'less_equal':
                            $where .= " AND $field <= :$paramKey";
                            $bind[$paramKey] = $primaryVal;
                            break;
                        case 'before':
                            $where .= " AND $field <= :$paramKey";
                            $bind[$paramKey] = date('Y-m-d', strtotime($primaryVal));
                            break;
                        case 'after':
                            $where .= " AND $field >= :$paramKey";
                            $bind[$paramKey] = date('Y-m-d', strtotime($primaryVal));
                            break;
                        case 'between':
                            if (count($vals) >= 2) {
                                $p1 = "{$paramKey}_b1";
                                $p2 = "{$paramKey}_b2";
                                if ($field === 'f.fatura_tarihi') {
                                    $where .= " AND $field BETWEEN :$p1 AND :$p2";
                                    $bind[$p1] = date('Y-m-d', strtotime(trim($vals[0])));
                                    $bind[$p2] = date('Y-m-d', strtotime(trim($vals[1])));
                                } elseif ($field === 'f.odenecek_tutar') {
                                    $where .= " AND $field BETWEEN :$p1 AND :$p2";
                                    $bind[$p1] = \App\Helper\Helper::formattedMoneyToNumber(trim($vals[0]));
                                    $bind[$p2] = \App\Helper\Helper::formattedMoneyToNumber(trim($vals[1]));
                                } else {
                                    $where .= " AND $field BETWEEN :$p1 AND :$p2";
                                    $bind[$p1] = trim($vals[0]);
                                    $bind[$p2] = trim($vals[1]);
                                }
                            }
                            break;
                        case 'null':
                            $where .= " AND ($field IS NULL OR $field = '')";
                            break;
                        case 'not_null':
                            $where .= " AND ($field IS NOT NULL AND $field != '')";
                            break;
                        default:
                            $where .= " AND $field LIKE :$paramKey";
                            $bind[$paramKey] = "%$primaryVal%";
                            break;
                    }
                } else {
                    if ($field === 'kalemler_ozet') {
                        $where .= " AND (
                            f.notlar LIKE :$paramKey 
                            OR EXISTS (
                                SELECT 1 FROM fatura_satirlari fs 
                                WHERE fs.fatura_id = f.id 
                                  AND fs.deleted_at IS NULL 
                                  AND (fs.urun_hizmet_adi LIKE :$paramKey OR fs.urun_kodu LIKE :$paramKey OR fs.istisna_aciklama LIKE :$paramKey)
                            )
                        )";
                        $bind[$paramKey] = "%$rawVal%";
                    } elseif ($field === 'f.fatura_tarihi') {
                        $where .= " AND $field = :$paramKey";
                        $bind[$paramKey] = date('Y-m-d', strtotime($rawVal));
                    } elseif ($field === 'f.belge_turu' || $field === 'f.entegrator_durum_kodu' || $field === 'f.ticari_yanit') {
                        $where .= " AND $field = :$paramKey";
                        $bind[$paramKey] = $rawVal;
                    } else {
                        $where .= " AND $field LIKE :$paramKey";
                        $bind[$paramKey] = "%$rawVal%";
                    }
                }
            }
        }

        if (!empty($params['urun_ara'])) {
            $itemTerm = trim((string)$params['urun_ara']);
            $words = preg_split('/\s+/', $itemTerm, -1, PREG_SPLIT_NO_EMPTY);
            if (!empty($words)) {
                $wordConds = [];
                foreach ($words as $wIdx => $word) {
                    $variants = $this->getSearchVariants($word);
                    $varConds = [];
                    foreach ($variants as $vIdx => $var) {
                        $pWord = "p_w_{$wIdx}_{$vIdx}";
                        $pWordNote = "p_wn_{$wIdx}_{$vIdx}";
                        $varConds[] = "(
                            f.notlar LIKE :$pWordNote 
                            OR f.alici_unvan LIKE :$pWord 
                            OR f.alici_vkn_tckn LIKE :$pWord 
                            OR f.fatura_no LIKE :$pWord 
                            OR EXISTS (
                                SELECT 1 FROM fatura_satirlari fs 
                                WHERE fs.fatura_id = f.id 
                                  AND fs.deleted_at IS NULL 
                                  AND (
                                      fs.urun_hizmet_adi LIKE :$pWord 
                                      OR fs.urun_kodu LIKE :$pWord 
                                      OR fs.istisna_aciklama LIKE :$pWord
                                  )
                            )
                        )";
                        $bind[$pWord] = "%$var%";
                        $bind[$pWordNote] = "%$var%";
                    }
                    if (!empty($varConds)) {
                        $wordConds[] = "(" . implode(" OR ", $varConds) . ")";
                    }
                }
                if (!empty($wordConds)) {
                    $where .= " AND (" . implode(" AND ", $wordConds) . ")";
                }
            }
        }

        if (!empty($search)) {
            $searchWords = preg_split('/\s+/', trim((string)$search), -1, PREG_SPLIT_NO_EMPTY);
            if (!empty($searchWords)) {
                $searchConds = [];
                foreach ($searchWords as $sIdx => $sword) {
                    $variants = $this->getSearchVariants($sword);
                    $varConds = [];
                    foreach ($variants as $vIdx => $var) {
                        $sParam = "s_{$sIdx}_{$vIdx}";
                        $varConds[] = "(
                            f.fatura_no LIKE :$sParam 
                            OR f.alici_unvan LIKE :$sParam 
                            OR f.alici_vkn_tckn LIKE :$sParam 
                            OR f.ettn LIKE :$sParam
                            OR f.notlar LIKE :$sParam
                            OR f.siparis_no LIKE :$sParam
                            OR f.irsaliye_no LIKE :$sParam
                            OR f.alici_adres LIKE :$sParam
                            OR EXISTS (
                                SELECT 1 FROM fatura_satirlari fs 
                                WHERE fs.fatura_id = f.id 
                                  AND fs.deleted_at IS NULL 
                                  AND (
                                      fs.urun_hizmet_adi LIKE :$sParam 
                                      OR fs.urun_kodu LIKE :$sParam 
                                      OR fs.istisna_aciklama LIKE :$sParam
                                  )
                            )
                        )";
                        $bind[$sParam] = "%$var%";
                    }
                    if (!empty($varConds)) {
                        $searchConds[] = "(" . implode(" OR ", $varConds) . ")";
                    }
                }
                if (!empty($searchConds)) {
                    $where .= " AND (" . implode(" AND ", $searchConds) . ")";
                }
            }
        }

        // Toplam Kayıt Sayısı
        $totalWhere = "f.firm_id = :firm_id AND f.deleted_at IS NULL";
        if ($listType === 'taslak') {
            $totalWhere .= " AND f.yon = 'GIDEN' AND f.entegrator_durum_kodu = 'TASLAK'";
        } elseif ($listType === 'gelen') {
            $totalWhere .= " AND f.yon = 'GELEN'";
        } else {
            $totalWhere .= " AND f.yon = 'GIDEN' AND f.entegrator_durum_kodu <> 'TASLAK'";
        }
        $totalStmt = $this->db->prepare("SELECT COUNT(*) FROM faturalar f WHERE $totalWhere");
        $totalStmt->execute(['firm_id' => $firmId]);
        $recordsTotal = (int)$totalStmt->fetchColumn();

        // Filtrelenmiş Kayıt Sayısı
        // Kartlar, sayfalama öncesinde tablonun kullandığı koşulların birebir
        // aynısıyla hesaplanır. Böylece genel arama, kolon, tarih, ürün ve hızlı
        // durum filtreleri liste ile özet kartlarında daima aynı sonucu verir.
        if ($listType === 'taslak') {
            $summarySelect = "
                COUNT(*) AS toplam_adet,
                COALESCE(SUM(f.odenecek_tutar), 0) AS toplam_tutar,
                COUNT(CASE WHEN f.belge_turu = 'EFATURA' THEN 1 END) AS efatura_adet,
                COUNT(CASE WHEN f.belge_turu = 'EARSIV' THEN 1 END) AS earsiv_adet,
                COUNT(CASE WHEN f.fatura_tarihi BETWEEN :summary_month_start AND :summary_month_end THEN 1 END) AS bu_ay_adet,
                COALESCE(SUM(CASE WHEN f.fatura_tarihi BETWEEN :summary_month_start AND :summary_month_end THEN f.odenecek_tutar ELSE 0 END), 0) AS bu_ay_tutar";
        } elseif ($listType === 'gelen') {
            $summarySelect = "
                COUNT(*) AS toplam_adet,
                COALESCE(SUM(f.odenecek_tutar), 0) AS toplam_tutar,
                COUNT(CASE WHEN f.ticari_yanit = 'KABUL' THEN 1 END) AS kabul_adet,
                COUNT(CASE WHEN f.ticari_yanit = 'RED' THEN 1 END) AS red_adet,
                COUNT(CASE WHEN f.ticari_yanit = 'BEKLIYOR' THEN 1 END) AS bekleyen_adet,
                COUNT(CASE WHEN f.fatura_tarihi BETWEEN :summary_month_start AND :summary_month_end THEN 1 END) AS bu_ay_adet,
                COALESCE(SUM(CASE WHEN f.fatura_tarihi BETWEEN :summary_month_start AND :summary_month_end THEN f.odenecek_tutar ELSE 0 END), 0) AS bu_ay_tutar";
        } else {
            $summarySelect = "
                COUNT(*) AS toplam_adet,
                COALESCE(SUM(f.odenecek_tutar), 0) AS toplam_tutar,
                COUNT(CASE WHEN f.belge_turu = 'EFATURA' THEN 1 END) AS efatura_adet,
                COUNT(CASE WHEN f.belge_turu = 'EARSIV' THEN 1 END) AS earsiv_adet,
                COUNT(CASE WHEN f.entegrator_durum_kodu IN ('ONAYLANDI', 'GONDERILDI') THEN 1 END) AS onaylanan_adet,
                COALESCE(SUM(CASE WHEN f.entegrator_durum_kodu IN ('ONAYLANDI', 'GONDERILDI') THEN f.odenecek_tutar ELSE 0 END), 0) AS onaylanan_tutar,
                COUNT(CASE WHEN f.entegrator_durum_kodu IN ('KUYRUKTA','BEKLIYOR') THEN 1 END) AS bekleyen_adet,
                COALESCE(SUM(CASE WHEN f.entegrator_durum_kodu IN ('KUYRUKTA','BEKLIYOR') THEN f.odenecek_tutar ELSE 0 END), 0) AS bekleyen_tutar,
                COUNT(CASE WHEN f.entegrator_durum_kodu = 'IPTAL' THEN 1 END) AS iptal_adet,
                COALESCE(SUM(CASE WHEN f.entegrator_durum_kodu = 'IPTAL' THEN f.odenecek_tutar ELSE 0 END), 0) AS iptal_tutar,
                COUNT(CASE WHEN f.fatura_tarihi BETWEEN :summary_month_start AND :summary_month_end THEN 1 END) AS bu_ay_adet,
                COALESCE(SUM(CASE WHEN f.fatura_tarihi BETWEEN :summary_month_start AND :summary_month_end THEN f.odenecek_tutar ELSE 0 END), 0) AS bu_ay_tutar";
        }

        $filteredStmt = $this->db->prepare("SELECT {$summarySelect}
            FROM faturalar f
            LEFT JOIN (
                SELECT fatura_id, SUM(tutar) AS toplam_tahsilat, COUNT(*) AS tahsilat_adedi
                FROM fatura_tahsilatlari
                WHERE deleted_at IS NULL AND is_active = 1
                GROUP BY fatura_id
            ) t ON t.fatura_id = f.id
            WHERE $where");
        $filteredStmt->execute($bind + [
            'summary_month_start' => !empty($params['baslangic_tarihi']) ? date('Y-m-d', strtotime($params['baslangic_tarihi'])) : '1000-01-01',
            'summary_month_end' => !empty($params['bitis_tarihi']) ? date('Y-m-d', strtotime($params['bitis_tarihi'])) : '9999-12-31'
        ]);
        $summary = $filteredStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $recordsFiltered = (int)($summary['toplam_adet'] ?? 0);

        // Veri Listesi Sıralama
        $orderCol = 'f.fatura_tarihi';
        $orderDir = 'DESC';
        if (!empty($params['order'][0]['column'])) {
            $colIdx = (int)$params['order'][0]['column'];
            $colName = trim($params['columns'][$colIdx]['data'] ?? '');
            if (isset($fieldMapByData[$colName]) && $fieldMapByData[$colName] !== 'kalemler_ozet') {
                $orderCol = $fieldMapByData[$colName];
                $orderDir = strtoupper($params['order'][0]['dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';
            }
        }

        $limitClause = "";
        if ($length > 0) {
            $limitClause = "LIMIT $start, $length";
        }

        $isSqlite = false;
        try {
            $isSqlite = ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        } catch (\Throwable $e) {}

        $groupConcatSql = $isSqlite
            ? "GROUP_CONCAT(TRIM(fs_sub.urun_hizmet_adi), ', ')"
            : "GROUP_CONCAT(DISTINCT TRIM(fs_sub.urun_hizmet_adi) SEPARATOR ', ')";

        $sql = "
            SELECT
                f.id, f.ettn, f.fatura_no, f.fatura_tarihi, f.duzenleme_saati, f.alici_unvan, f.alici_vkn_tckn,
                f.belge_turu, f.fatura_profili, f.fatura_tipi, f.odenecek_tutar, f.para_birimi,
                f.entegrator_durum_kodu, f.gib_durum_kodu, f.gib_durum_aciklamasi, f.ticari_yanit,
                f.pdf_path, f.ubl_xml_path, f.earsiv_rapor_durum, f.earsiv_iptal_rapor_durum, f.islem_belirsiz,
                f.yon, f.kaynak,
                COALESCE(t.toplam_tahsilat, 0) AS toplam_tahsilat,
                COALESCE(t.tahsilat_adedi, 0) AS tahsilat_adedi,
                (
                    SELECT COUNT(*)
                    FROM cari_hareketleri ch
                    WHERE (ch.fatura_id = f.id OR (ch.belge_no = f.fatura_no AND ch.belge_no IS NOT NULL AND ch.belge_no != ''))
                      AND ch.silinme_tarihi IS NULL
                ) AS cariye_islendi,
                (
                    SELECT {$groupConcatSql}
                    FROM fatura_satirlari fs_sub
                    WHERE fs_sub.fatura_id = f.id
                      AND fs_sub.deleted_at IS NULL
                      AND fs_sub.urun_hizmet_adi IS NOT NULL
                      AND TRIM(fs_sub.urun_hizmet_adi) != ''
                ) AS kalemler_ozet,
                (
                    SELECT COUNT(*)
                    FROM fatura_satirlari fs_sub
                    WHERE fs_sub.fatura_id = f.id
                      AND fs_sub.deleted_at IS NULL
                ) AS kalem_sayisi
            FROM faturalar f
            LEFT JOIN (
                SELECT fatura_id, SUM(tutar) AS toplam_tahsilat, COUNT(*) AS tahsilat_adedi
                FROM fatura_tahsilatlari
                WHERE deleted_at IS NULL AND is_active = 1
                GROUP BY fatura_id
            ) t ON t.fatura_id = f.id
            WHERE $where
            ORDER BY $orderCol $orderDir, f.id DESC
            $limitClause
        ";

        $dataStmt = $this->db->prepare($sql);
        $dataStmt->execute($bind);
        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);

        $data = [];
        if (!empty($rows)) {
            $monthStart = date('Y-m-01');
            foreach ($rows as $row) {
                $encryptedId = Security::encrypt((string)$row['id']);
                $saatFormatted = !empty($row['duzenleme_saati']) ? date('H:i', strtotime($row['duzenleme_saati'])) : '';
                $odenecekTutar = (float)$row['odenecek_tutar'];
                $toplamTahsilat = (float)$row['toplam_tahsilat'];
                $kalanTutar = max(0, $odenecekTutar - $toplamTahsilat);
                $tahsilatDurumu = ($toplamTahsilat <= 0.0001) ? 'ODENMEDI' : (($toplamTahsilat >= $odenecekTutar - 0.0001) ? 'ODENDI' : 'KISMI_ODENDI');

                $data[] = [
                    'id'                    => $encryptedId,
                    'encrypted_id'          => $encryptedId,
                    'raw_id'                => (int)$row['id'],
                    'fatura_no'             => !empty($row['fatura_no']) ? $row['fatura_no'] : 'Taslak',
                    'ettn'                  => $row['ettn'],
                    'fatura_tarihi'         => date('d.m.Y', strtotime($row['fatura_tarihi'])),
                    'fatura_tarihi_raw'     => $row['fatura_tarihi'],
                    'is_after_month_start'  => (!empty($row['fatura_tarihi']) && $row['fatura_tarihi'] >= $monthStart) ? 1 : 0,
                    'cariye_islendi'        => ((int)($row['cariye_islendi'] ?? 0) > 0) ? 1 : 0,
                    'yon'                   => $row['yon'] ?? $yon,
                    'duzenleme_saati'       => $saatFormatted,
                    'alici_unvan'           => htmlspecialchars($row['alici_unvan'] ?? '', ENT_QUOTES, 'UTF-8'),
                    'alici_vkn_tckn'        => htmlspecialchars($row['alici_vkn_tckn'] ?? '', ENT_QUOTES, 'UTF-8'),
                    'belge_turu'            => $row['belge_turu'],
                    'fatura_profili'        => $row['fatura_profili'],
                    'fatura_tipi'           => $row['fatura_tipi'],
                    'kalemler_ozet'         => htmlspecialchars($row['kalemler_ozet'] ?? '', ENT_QUOTES, 'UTF-8'),
                    'kalem_sayisi'          => (int)($row['kalem_sayisi'] ?? 0),
                    'odenecek_tutar'        => number_format($odenecekTutar, 2, ',', '.') . ' ' . $row['para_birimi'],
                    'odenecek_tutar_raw'    => $odenecekTutar,
                    'tahsil_edilen_tutar'   => number_format($toplamTahsilat, 2, ',', '.') . ' ' . $row['para_birimi'],
                    'tahsil_edilen_tutar_raw' => $toplamTahsilat,
                    'kalan_tutar'           => number_format($kalanTutar, 2, ',', '.') . ' ' . $row['para_birimi'],
                    'kalan_tutar_raw'       => $kalanTutar,
                    'tahsilat_durumu'       => $tahsilatDurumu,
                    'tahsilat_adedi'        => (int)$row['tahsilat_adedi'],
                    'entegrator_durum_kodu' => $row['entegrator_durum_kodu'],
                    'gib_durum_kodu'        => $row['gib_durum_kodu'],
                    'gib_durum_aciklamasi'  => htmlspecialchars($row['gib_durum_aciklamasi'] ?? '', ENT_QUOTES, 'UTF-8'),
                    'ticari_yanit'          => $row['ticari_yanit'] ?? 'BEKLIYOR',
                    'earsiv_rapor_durum'    => $row['earsiv_rapor_durum'],
                    'earsiv_iptal_rapor_durum' => $row['earsiv_iptal_rapor_durum'],
                    'islem_belirsiz'        => $row['islem_belirsiz'],
                    'pdf_path'              => !empty($row['pdf_path']),
                    'ubl_xml_path'          => !empty($row['ubl_xml_path']),
                    'kaynak'                => ($row['kaynak'] ?? '') === 'MANUEL' ? 'MANUEL' : 'ENTEGRATOR'
                ];
            }
        }

        return [
            'draw'            => $draw,
            'recordsTotal'    => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data'            => $data,
            'summary'         => $summary
        ];
    }

    /**
     * Dashboard ve Özet Kartları İstatistikleri
     */
    public function getSummaryStats(int $firmId, string $yon = 'GIDEN', string $listType = 'giden', ?string $startDate = null, ?string $endDate = null): array
    {
        try {
            $currentMonthStart = date('Y-m-01');
            $currentMonthEnd = date('Y-m-t');

            $dateWhere = "";
            $params = [
                'firm_id'     => $firmId,
                'month_start' => $currentMonthStart,
                'month_end'   => $currentMonthEnd
            ];

            if (!empty($startDate) && !empty($endDate)) {
                $dateWhere = " AND fatura_tarihi BETWEEN :start_date AND :end_date";
                $params['start_date'] = $startDate;
                $params['end_date'] = $endDate;
            } elseif (!empty($startDate)) {
                $dateWhere = " AND fatura_tarihi >= :start_date";
                $params['start_date'] = $startDate;
            } elseif (!empty($endDate)) {
                $dateWhere = " AND fatura_tarihi <= :end_date";
                $params['end_date'] = $endDate;
            }

            if ($listType === 'taslak') {
                $stmt = $this->db->prepare("
                    SELECT
                        COUNT(*) as toplam_adet,
                        COALESCE(SUM(odenecek_tutar), 0) as toplam_tutar,
                        COUNT(CASE WHEN belge_turu = 'EFATURA' THEN 1 END) as efatura_adet,
                        COUNT(CASE WHEN belge_turu = 'EARSIV' THEN 1 END) as earsiv_adet,
                        COUNT(CASE WHEN fatura_tarihi BETWEEN :month_start AND :month_end THEN 1 END) as bu_ay_adet,
                        COALESCE(SUM(CASE WHEN fatura_tarihi BETWEEN :month_start AND :month_end THEN odenecek_tutar ELSE 0 END), 0) as bu_ay_tutar
                    FROM faturalar
                    WHERE firm_id = :firm_id
                      AND yon = 'GIDEN'
                      AND entegrator_durum_kodu = 'TASLAK'
                      AND deleted_at IS NULL
                      {$dateWhere}
                ");
                $stmt->execute($params);
                return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            } elseif ($listType === 'gelen') {
                $stmt = $this->db->prepare("
                    SELECT
                        COUNT(*) as toplam_adet,
                        COALESCE(SUM(odenecek_tutar), 0) as toplam_tutar,
                        COUNT(CASE WHEN ticari_yanit = 'KABUL' THEN 1 END) as kabul_adet,
                        COUNT(CASE WHEN ticari_yanit = 'RED' THEN 1 END) as red_adet,
                        COUNT(CASE WHEN ticari_yanit = 'BEKLIYOR' THEN 1 END) as bekleyen_adet,
                        COUNT(CASE WHEN fatura_tarihi BETWEEN :month_start AND :month_end THEN 1 END) as bu_ay_adet,
                        COALESCE(SUM(CASE WHEN fatura_tarihi BETWEEN :month_start AND :month_end THEN odenecek_tutar ELSE 0 END), 0) as bu_ay_tutar
                    FROM faturalar
                    WHERE firm_id = :firm_id
                      AND yon = 'GELEN'
                      AND deleted_at IS NULL
                      {$dateWhere}
                ");
                $stmt->execute($params);
                return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            } else {
                // Giden (Gönderilen & Onaylanan) Faturalar
                $stmt = $this->db->prepare("
                    SELECT
                        COUNT(*) as toplam_adet,
                        COALESCE(SUM(odenecek_tutar), 0) as toplam_tutar,
                        COUNT(CASE WHEN belge_turu = 'EFATURA' THEN 1 END) as efatura_adet,
                        COUNT(CASE WHEN belge_turu = 'EARSIV' THEN 1 END) as earsiv_adet,
                        COUNT(CASE WHEN entegrator_durum_kodu IN ('ONAYLANDI', 'GONDERILDI') THEN 1 END) as onaylanan_adet,
                        COALESCE(SUM(CASE WHEN entegrator_durum_kodu IN ('ONAYLANDI', 'GONDERILDI') THEN odenecek_tutar ELSE 0 END), 0) as onaylanan_tutar,
                        COUNT(CASE WHEN entegrator_durum_kodu IN ('KUYRUKTA', 'BEKLIYOR') THEN 1 END) as bekleyen_adet,
                        COALESCE(SUM(CASE WHEN entegrator_durum_kodu IN ('KUYRUKTA', 'BEKLIYOR') THEN odenecek_tutar ELSE 0 END), 0) as bekleyen_tutar,
                        COUNT(CASE WHEN entegrator_durum_kodu = 'HATALI' THEN 1 END) as hatali_adet,
                        COUNT(CASE WHEN entegrator_durum_kodu = 'IPTAL' THEN 1 END) as iptal_adet,
                        COALESCE(SUM(CASE WHEN entegrator_durum_kodu = 'IPTAL' THEN odenecek_tutar ELSE 0 END), 0) as iptal_tutar,
                        COUNT(CASE WHEN fatura_tarihi BETWEEN :month_start AND :month_end THEN 1 END) as bu_ay_adet,
                        COALESCE(SUM(CASE WHEN fatura_tarihi BETWEEN :month_start AND :month_end THEN odenecek_tutar ELSE 0 END), 0) as bu_ay_tutar
                    FROM faturalar
                    WHERE firm_id = :firm_id
                      AND yon = 'GIDEN'
                      AND entegrator_durum_kodu <> 'TASLAK'
                      AND deleted_at IS NULL
                      {$dateWhere}
                ");
                $stmt->execute($params);
                return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            }
        } catch (\PDOException $e) {
            error_log("EInvoiceModel::getSummaryStats Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * E-Fatura Kapsamlı Dashboard Verilerini Getirir
     */
    public function getDashboardData(int $firmId, ?string $startDate = null, ?string $endDate = null): array
    {
        try {
            $dateWhereF = "";
            $dateWhereTahsilat = "";
            $params = ['firm_id' => $firmId];
            $tahsilatParams = ['firm_id' => $firmId];

            if (!empty($startDate) && !empty($endDate)) {
                $dateWhereF = " AND f.fatura_tarihi BETWEEN :start_date AND :end_date";
                $dateWhereTahsilat = " AND islem_tarihi BETWEEN :start_date AND :end_date";
                $params['start_date'] = $startDate;
                $params['end_date'] = $endDate;
                $tahsilatParams['start_date'] = $startDate;
                $tahsilatParams['end_date'] = $endDate;
            } elseif (!empty($startDate)) {
                $dateWhereF = " AND f.fatura_tarihi >= :start_date";
                $dateWhereTahsilat = " AND islem_tarihi >= :start_date";
                $params['start_date'] = $startDate;
                $tahsilatParams['start_date'] = $startDate;
            } elseif (!empty($endDate)) {
                $dateWhereF = " AND f.fatura_tarihi <= :end_date";
                $dateWhereTahsilat = " AND islem_tarihi <= :end_date";
                $params['end_date'] = $endDate;
                $tahsilatParams['end_date'] = $endDate;
            }

            // 1. Gelen Faturalar Özeti (Alış / İndirilecek KDV)
            $gelenStmt = $this->db->prepare("
                SELECT 
                    COUNT(*) as toplam_adet,
                    COALESCE(SUM(f.kdv_matrahi), 0) as toplam_matrah,
                    COALESCE(SUM(f.hesaplanan_kdv), 0) as toplam_kdv,
                    COALESCE(SUM(f.tevkifat_tutari), 0) as toplam_tevkifat,
                    COALESCE(SUM(f.odenecek_tutar), 0) as toplam_tutar,
                    COUNT(CASE WHEN f.ticari_yanit = 'KABUL' THEN 1 END) as kabul_adet,
                    COUNT(CASE WHEN f.ticari_yanit = 'RED' THEN 1 END) as red_adet,
                    COUNT(CASE WHEN f.ticari_yanit = 'BEKLIYOR' THEN 1 END) as bekleyen_adet,
                    COUNT(CASE WHEN f.fatura_tarihi >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN 1 END) as bu_ay_adet,
                    COALESCE(SUM(CASE WHEN f.fatura_tarihi >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN f.kdv_matrahi ELSE 0 END), 0) as bu_ay_matrah,
                    COALESCE(SUM(CASE WHEN f.fatura_tarihi >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN f.hesaplanan_kdv ELSE 0 END), 0) as bu_ay_kdv,
                    COALESCE(SUM(CASE WHEN f.fatura_tarihi >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN f.odenecek_tutar ELSE 0 END), 0) as bu_ay_tutar
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.yon = 'GELEN'
                  AND f.deleted_at IS NULL
                  {$dateWhereF}
            ");
            $gelenStmt->execute($params);
            $gelenSummary = $gelenStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            // 2. Giden Faturalar Özeti (Satış / Hesaplanan KDV - Taslak Hariç)
            $gidenStmt = $this->db->prepare("
                SELECT 
                    COUNT(*) as toplam_adet,
                    COALESCE(SUM(f.kdv_matrahi), 0) as toplam_matrah,
                    COALESCE(SUM(f.hesaplanan_kdv), 0) as toplam_kdv,
                    COALESCE(SUM(f.tevkifat_tutari), 0) as toplam_tevkifat,
                    COALESCE(SUM(f.odenecek_tutar), 0) as toplam_tutar,
                    COUNT(CASE WHEN f.belge_turu = 'EFATURA' THEN 1 END) as efatura_adet,
                    COUNT(CASE WHEN f.belge_turu = 'EARSIV' THEN 1 END) as earsiv_adet,
                    COUNT(CASE WHEN f.entegrator_durum_kodu IN ('ONAYLANDI', 'GONDERILDI') THEN 1 END) as onaylanan_adet,
                    COALESCE(SUM(CASE WHEN f.entegrator_durum_kodu IN ('ONAYLANDI', 'GONDERILDI') THEN f.odenecek_tutar ELSE 0 END), 0) as onaylanan_tutar,
                    COUNT(CASE WHEN f.entegrator_durum_kodu IN ('KUYRUKTA', 'BEKLIYOR') THEN 1 END) as bekleyen_adet,
                    COALESCE(SUM(CASE WHEN f.entegrator_durum_kodu IN ('KUYRUKTA', 'BEKLIYOR') THEN f.odenecek_tutar ELSE 0 END), 0) as bekleyen_tutar,
                    COUNT(CASE WHEN f.entegrator_durum_kodu = 'IPTAL' THEN 1 END) as iptal_adet,
                    COALESCE(SUM(CASE WHEN f.entegrator_durum_kodu = 'IPTAL' THEN f.odenecek_tutar ELSE 0 END), 0) as iptal_tutar,
                    COUNT(CASE WHEN f.fatura_tarihi >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN 1 END) as bu_ay_adet,
                    COALESCE(SUM(CASE WHEN f.fatura_tarihi >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN f.kdv_matrahi ELSE 0 END), 0) as bu_ay_matrah,
                    COALESCE(SUM(CASE WHEN f.fatura_tarihi >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN f.hesaplanan_kdv ELSE 0 END), 0) as bu_ay_kdv,
                    COALESCE(SUM(CASE WHEN f.fatura_tarihi >= DATE_FORMAT(NOW(), '%Y-%m-01') THEN f.odenecek_tutar ELSE 0 END), 0) as bu_ay_tutar
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.yon = 'GIDEN'
                  AND f.entegrator_durum_kodu <> 'TASLAK'
                  AND f.deleted_at IS NULL
                  {$dateWhereF}
            ");
            $gidenStmt->execute($params);
            $gidenSummary = $gidenStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            // 3. Taslak Faturalar Özeti
            $taslakStmt = $this->db->prepare("
                SELECT 
                    COUNT(*) as toplam_adet,
                    COALESCE(SUM(f.kdv_matrahi), 0) as toplam_matrah,
                    COALESCE(SUM(f.hesaplanan_kdv), 0) as toplam_kdv,
                    COALESCE(SUM(f.odenecek_tutar), 0) as toplam_tutar
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.yon = 'GIDEN'
                  AND f.entegrator_durum_kodu = 'TASLAK'
                  AND f.deleted_at IS NULL
                  {$dateWhereF}
            ");
            $taslakStmt->execute($params);
            $taslakSummary = $taslakStmt->fetch(PDO::FETCH_ASSOC) ?: [];

            // 4. KDV Dengesi Hesaplamaları
            $gidenMatrah = (float)($gidenSummary['toplam_matrah'] ?? 0);
            $gelenMatrah = (float)($gelenSummary['toplam_matrah'] ?? 0);
            $gidenKdv = (float)($gidenSummary['toplam_kdv'] ?? 0); // Hesaplanan KDV
            $gelenKdv = (float)($gelenSummary['toplam_kdv'] ?? 0); // İndirilecek KDV
            $gidenTutar = (float)($gidenSummary['toplam_tutar'] ?? 0);
            $gelenTutar = (float)($gelenSummary['toplam_tutar'] ?? 0);

            $netKdv = $gidenKdv - $gelenKdv;
            $odenecekKdv = max(0, $netKdv);
            $devredenKdv = $netKdv < 0 ? abs($netKdv) : 0;
            $netMatrahFarki = $gidenMatrah - $gelenMatrah;

            // 5. Tahsilat Bilgisi
            $tahsilatStmt = $this->db->prepare("
                SELECT 
                    COALESCE(SUM(tutar), 0) as toplam_tahsilat,
                    COUNT(*) as tahsilat_adedi
                FROM fatura_tahsilatlari
                WHERE firm_id = :firm_id
                  AND deleted_at IS NULL
                  AND is_active = 1
                  {$dateWhereTahsilat}
            ");
            $tahsilatStmt->execute($tahsilatParams);
            $tahsilatSummary = $tahsilatStmt->fetch(PDO::FETCH_ASSOC) ?: ['toplam_tahsilat' => 0, 'tahsilat_adedi' => 0];

            $toplamTahsilat = (float)$tahsilatSummary['toplam_tahsilat'];
            $kalanTahsilat = max(0, $gidenTutar - $toplamTahsilat);
            $tahsilatOrani = $gidenTutar > 0 ? round(($toplamTahsilat / $gidenTutar) * 100, 1) : 0;

            // 6. Aylık Trend Dağılımı (Grafik için)
            $aylikStmt = $this->db->prepare("
                SELECT 
                    DATE_FORMAT(f.fatura_tarihi, '%Y-%m') as ay,
                    f.yon,
                    COUNT(*) as adet,
                    COALESCE(SUM(f.kdv_matrahi), 0) as matrah,
                    COALESCE(SUM(f.hesaplanan_kdv), 0) as kdv,
                    COALESCE(SUM(f.odenecek_tutar), 0) as tutar
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.deleted_at IS NULL
                  AND (f.yon = 'GELEN' OR (f.yon = 'GIDEN' AND f.entegrator_durum_kodu <> 'TASLAK'))
                  {$dateWhereF}
                GROUP BY DATE_FORMAT(f.fatura_tarihi, '%Y-%m'), f.yon
                ORDER BY ay ASC
            ");
            $aylikStmt->execute($params);
            $aylikRows = $aylikStmt->fetchAll(PDO::FETCH_ASSOC);

            // Aylık verileri düzenleyelim
            $monthlyMap = [];
            foreach ($aylikRows as $arow) {
                $m = $arow['ay'];
                if (!isset($monthlyMap[$m])) {
                    $monthlyMap[$m] = [
                        'ay' => $m,
                        'ay_adi' => date('M Y', strtotime($m . '-01')),
                        'giden_matrah' => 0, 'giden_kdv' => 0, 'giden_tutar' => 0, 'giden_adet' => 0,
                        'gelen_matrah' => 0, 'gelen_kdv' => 0, 'gelen_tutar' => 0, 'gelen_adet' => 0,
                        'net_kdv' => 0, 'odenecek_kdv' => 0, 'devreden_kdv' => 0
                    ];
                }
                if ($arow['yon'] === 'GIDEN') {
                    $monthlyMap[$m]['giden_matrah'] = (float)$arow['matrah'];
                    $monthlyMap[$m]['giden_kdv'] = (float)$arow['kdv'];
                    $monthlyMap[$m]['giden_tutar'] = (float)$arow['tutar'];
                    $monthlyMap[$m]['giden_adet'] = (int)$arow['adet'];
                } else {
                    $monthlyMap[$m]['gelen_matrah'] = (float)$arow['matrah'];
                    $monthlyMap[$m]['gelen_kdv'] = (float)$arow['kdv'];
                    $monthlyMap[$m]['gelen_tutar'] = (float)$arow['tutar'];
                    $monthlyMap[$m]['gelen_adet'] = (int)$arow['adet'];
                }
            }

            foreach ($monthlyMap as &$mItem) {
                $mNet = $mItem['giden_kdv'] - $mItem['gelen_kdv'];
                $mItem['net_kdv'] = $mNet;
                $mItem['odenecek_kdv'] = max(0, $mNet);
                $mItem['devreden_kdv'] = $mNet < 0 ? abs($mNet) : 0;
            }
            unset($mItem);
            ksort($monthlyMap);
            $monthlyTrend = array_values($monthlyMap);

            // 7. KDV Oranlarına Göre Dağılım
            $kdvOranStmt = $this->db->prepare("
                SELECT 
                    s.kdv_orani,
                    f.yon,
                    COALESCE(SUM(s.satir_toplami), 0) as matrah,
                    COALESCE(SUM(s.kdv_tutari), 0) as kdv_tutari,
                    COUNT(*) as satir_sayisi
                FROM fatura_satirlari s
                JOIN faturalar f ON f.id = s.fatura_id
                WHERE f.firm_id = :firm_id
                  AND f.deleted_at IS NULL
                  AND s.deleted_at IS NULL
                  AND (f.yon = 'GELEN' OR (f.yon = 'GIDEN' AND f.entegrator_durum_kodu <> 'TASLAK'))
                  {$dateWhereF}
                GROUP BY s.kdv_orani, f.yon
                ORDER BY s.kdv_orani DESC
            ");
            $kdvOranStmt->execute($params);
            $kdvOranRows = $kdvOranStmt->fetchAll(PDO::FETCH_ASSOC);

            // 7.1 KDV Oranlarına Dahil Olan Fatura Kalemleri (Akordiyon Listesi İçin)
            $kdvFaturalarStmt = $this->db->prepare("
                SELECT 
                    f.id as fatura_id,
                    f.fatura_no,
                    f.fatura_tarihi,
                    f.alici_unvan,
                    f.alici_vkn_tckn,
                    f.yon,
                    f.belge_turu,
                    s.kdv_orani,
                    COALESCE(SUM(s.satir_toplami), 0) as matrah,
                    COALESCE(SUM(s.kdv_tutari), 0) as kdv_tutari,
                    f.odenecek_tutar,
                    f.para_birimi
                FROM fatura_satirlari s
                JOIN faturalar f ON f.id = s.fatura_id
                WHERE f.firm_id = :firm_id
                  AND f.deleted_at IS NULL
                  AND s.deleted_at IS NULL
                  AND (f.yon = 'GELEN' OR (f.yon = 'GIDEN' AND f.entegrator_durum_kodu <> 'TASLAK'))
                  {$dateWhereF}
                GROUP BY s.kdv_orani, f.yon, f.id, f.fatura_no, f.fatura_tarihi, f.alici_unvan, f.alici_vkn_tckn, f.belge_turu, f.odenecek_tutar, f.para_birimi
                ORDER BY s.kdv_orani DESC, f.fatura_tarihi DESC, f.id DESC
            ");
            $kdvFaturalarStmt->execute($params);
            $kdvFaturalar = $kdvFaturalarStmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($kdvFaturalar as &$kf) {
                $kf['encrypted_id'] = Security::encrypt((string)$kf['fatura_id']);
                $kf['fatura_tarihi_fmt'] = date('d.m.Y', strtotime($kf['fatura_tarihi']));
                $kf['detail_url'] = ($kf['yon'] === 'GIDEN')
                    ? 'index.php?p=efatura/giden-detay&id=' . urlencode($kf['encrypted_id'])
                    : 'index.php?p=efatura/gelen-detay&id=' . urlencode($kf['encrypted_id']);
            }
            unset($kf);

            // 8. Fatura Tiplerine Göre Dağılım
            $faturaTipStmt = $this->db->prepare("
                SELECT 
                    f.fatura_tipi,
                    f.yon,
                    COUNT(*) as adet,
                    COALESCE(SUM(f.odenecek_tutar), 0) as tutar
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.deleted_at IS NULL
                  AND (f.yon = 'GELEN' OR (f.yon = 'GIDEN' AND f.entegrator_durum_kodu <> 'TASLAK'))
                  {$dateWhereF}
                GROUP BY f.fatura_tipi, f.yon
                ORDER BY tutar DESC
            ");
            $faturaTipStmt->execute($params);
            $faturaTipRows = $faturaTipStmt->fetchAll(PDO::FETCH_ASSOC);

            // 9. En Çok Satış Yapılan İlk 5 Müşteri (Giden)
            $topGidenStmt = $this->db->prepare("
                SELECT 
                    f.alici_unvan,
                    f.alici_vkn_tckn,
                    COUNT(*) as adet,
                    COALESCE(SUM(f.kdv_matrahi), 0) as matrah,
                    COALESCE(SUM(f.hesaplanan_kdv), 0) as kdv,
                    COALESCE(SUM(f.odenecek_tutar), 0) as toplam
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.yon = 'GIDEN'
                  AND f.entegrator_durum_kodu <> 'TASLAK'
                  AND f.deleted_at IS NULL
                  {$dateWhereF}
                GROUP BY f.alici_unvan, f.alici_vkn_tckn
                ORDER BY toplam DESC
                LIMIT 5
            ");
            $topGidenStmt->execute($params);
            $topGidenCariler = $topGidenStmt->fetchAll(PDO::FETCH_ASSOC);

            // 10. En Çok Alış Yapılan İlk 5 Tedarikçi (Gelen)
            $topGelenStmt = $this->db->prepare("
                SELECT 
                    f.alici_unvan,
                    f.alici_vkn_tckn,
                    COUNT(*) as adet,
                    COALESCE(SUM(f.kdv_matrahi), 0) as matrah,
                    COALESCE(SUM(f.hesaplanan_kdv), 0) as kdv,
                    COALESCE(SUM(f.odenecek_tutar), 0) as toplam
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.yon = 'GELEN'
                  AND f.deleted_at IS NULL
                  {$dateWhereF}
                GROUP BY f.alici_unvan, f.alici_vkn_tckn
                ORDER BY toplam DESC
                LIMIT 5
            ");
            $topGelenStmt->execute($params);
            $topGelenCariler = $topGelenStmt->fetchAll(PDO::FETCH_ASSOC);

            // 11. Son 5 Giden Fatura
            $recentGidenStmt = $this->db->prepare("
                SELECT 
                    f.id, f.fatura_no, f.fatura_tarihi, f.alici_unvan, f.belge_turu, 
                    f.odenecek_tutar, f.para_birimi, f.entegrator_durum_kodu, f.gib_durum_kodu,
                    (
                        SELECT COUNT(*)
                        FROM cari_hareketleri ch
                        WHERE (ch.fatura_id = f.id OR (ch.belge_no = f.fatura_no AND ch.belge_no IS NOT NULL AND ch.belge_no != ''))
                          AND ch.silinme_tarihi IS NULL
                    ) AS cariye_islendi
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.yon = 'GIDEN'
                  AND f.deleted_at IS NULL
                ORDER BY f.fatura_tarihi DESC, f.id DESC
                LIMIT 5
            ");
            $recentGidenStmt->execute(['firm_id' => $firmId]);
            $recentGiden = $recentGidenStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($recentGiden as &$rg) {
                $rg['encrypted_id'] = Security::encrypt((string)$rg['id']);
                $rg['fatura_tarihi_fmt'] = date('d.m.Y', strtotime($rg['fatura_tarihi']));
                $rg['odenecek_tutar_fmt'] = number_format((float)$rg['odenecek_tutar'], 2, ',', '.') . ' ' . $rg['para_birimi'];
                $rg['cariye_islendi'] = ((int)($rg['cariye_islendi'] ?? 0) > 0) ? 1 : 0;
            }
            unset($rg);

            // 12. Son 5 Gelen Fatura
            $recentGelenStmt = $this->db->prepare("
                SELECT 
                    f.id, f.fatura_no, f.fatura_tarihi, f.alici_unvan, f.belge_turu, 
                    f.odenecek_tutar, f.para_birimi, f.ticari_yanit, f.gib_durum_kodu,
                    (
                        SELECT COUNT(*)
                        FROM cari_hareketleri ch
                        WHERE (ch.fatura_id = f.id OR (ch.belge_no = f.fatura_no AND ch.belge_no IS NOT NULL AND ch.belge_no != ''))
                          AND ch.silinme_tarihi IS NULL
                    ) AS cariye_islendi
                FROM faturalar f
                WHERE f.firm_id = :firm_id
                  AND f.yon = 'GELEN'
                  AND f.deleted_at IS NULL
                ORDER BY f.fatura_tarihi DESC, f.id DESC
                LIMIT 5
            ");
            $recentGelenStmt->execute(['firm_id' => $firmId]);
            $recentGelen = $recentGelenStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($recentGelen as &$rgl) {
                $rgl['encrypted_id'] = Security::encrypt((string)$rgl['id']);
                $rgl['fatura_tarihi_fmt'] = date('d.m.Y', strtotime($rgl['fatura_tarihi']));
                $rgl['odenecek_tutar_fmt'] = number_format((float)$rgl['odenecek_tutar'], 2, ',', '.') . ' ' . $rgl['para_birimi'];
                $rgl['cariye_islendi'] = ((int)($rgl['cariye_islendi'] ?? 0) > 0) ? 1 : 0;
            }
            unset($rgl);

            return [
                'gelen' => [
                    'toplam_adet'     => (int)($gelenSummary['toplam_adet'] ?? 0),
                    'toplam_matrah'   => (float)($gelenSummary['toplam_matrah'] ?? 0),
                    'toplam_kdv'      => (float)($gelenSummary['toplam_kdv'] ?? 0),
                    'toplam_tevkifat' => (float)($gelenSummary['toplam_tevkifat'] ?? 0),
                    'toplam_tutar'    => (float)($gelenSummary['toplam_tutar'] ?? 0),
                    'kabul_adet'      => (int)($gelenSummary['kabul_adet'] ?? 0),
                    'red_adet'        => (int)($gelenSummary['red_adet'] ?? 0),
                    'bekleyen_adet'   => (int)($gelenSummary['bekleyen_adet'] ?? 0),
                    'bu_ay_adet'      => (int)($gelenSummary['bu_ay_adet'] ?? 0),
                    'bu_ay_matrah'    => (float)($gelenSummary['bu_ay_matrah'] ?? 0),
                    'bu_ay_kdv'       => (float)($gelenSummary['bu_ay_kdv'] ?? 0),
                    'bu_ay_tutar'     => (float)($gelenSummary['bu_ay_tutar'] ?? 0),
                ],
                'giden' => [
                    'toplam_adet'     => (int)($gidenSummary['toplam_adet'] ?? 0),
                    'toplam_matrah'   => (float)($gidenSummary['toplam_matrah'] ?? 0),
                    'toplam_kdv'      => (float)($gidenSummary['toplam_kdv'] ?? 0),
                    'toplam_tevkifat' => (float)($gidenSummary['toplam_tevkifat'] ?? 0),
                    'toplam_tutar'    => (float)($gidenSummary['toplam_tutar'] ?? 0),
                    'efatura_adet'    => (int)($gidenSummary['efatura_adet'] ?? 0),
                    'earsiv_adet'     => (int)($gidenSummary['earsiv_adet'] ?? 0),
                    'onaylanan_adet'  => (int)($gidenSummary['onaylanan_adet'] ?? 0),
                    'onaylanan_tutar' => (float)($gidenSummary['onaylanan_tutar'] ?? 0),
                    'bekleyen_adet'   => (int)($gidenSummary['bekleyen_adet'] ?? 0),
                    'bekleyen_tutar'  => (float)($gidenSummary['bekleyen_tutar'] ?? 0),
                    'iptal_adet'      => (int)($gidenSummary['iptal_adet'] ?? 0),
                    'iptal_tutar'     => (float)($gidenSummary['iptal_tutar'] ?? 0),
                    'bu_ay_adet'      => (int)($gidenSummary['bu_ay_adet'] ?? 0),
                    'bu_ay_matrah'    => (float)($gidenSummary['bu_ay_matrah'] ?? 0),
                    'bu_ay_kdv'       => (float)($gidenSummary['bu_ay_kdv'] ?? 0),
                    'bu_ay_tutar'     => (float)($gidenSummary['bu_ay_tutar'] ?? 0),
                ],
                'taslak' => [
                    'toplam_adet'     => (int)($taslakSummary['toplam_adet'] ?? 0),
                    'toplam_matrah'   => (float)($taslakSummary['toplam_matrah'] ?? 0),
                    'toplam_kdv'      => (float)($taslakSummary['toplam_kdv'] ?? 0),
                    'toplam_tutar'    => (float)($taslakSummary['toplam_tutar'] ?? 0),
                ],
                'kdv' => [
                    'hesaplanan_kdv'  => $gidenKdv,
                    'indirilecek_kdv' => $gelenKdv,
                    'net_kdv'         => $netKdv,
                    'odenecek_kdv'    => $odenecekKdv,
                    'devreden_kdv'    => $devredenKdv,
                    'net_matrah_farki'=> $netMatrahFarki,
                ],
                'tahsilat' => [
                    'toplam_tahsilat' => $toplamTahsilat,
                    'tahsilat_adedi'  => (int)$tahsilatSummary['tahsilat_adedi'],
                    'kalan_tahsilat'  => $kalanTahsilat,
                    'tahsilat_orani'  => $tahsilatOrani,
                ],
                'monthly_trend'       => $monthlyTrend,
                'kdv_oranlari'        => $kdvOranRows,
                'kdv_faturalari'      => $kdvFaturalar,
                'fatura_tipleri'      => $faturaTipRows,
                'top_giden_cariler'   => $topGidenCariler,
                'top_gelen_cariler'   => $topGelenCariler,
                'recent_giden'        => $recentGiden,
                'recent_gelen'        => $recentGelen,
            ];
        } catch (\PDOException $e) {
            error_log("EInvoiceModel::getDashboardData Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Taslak Durumundaki Faturayı Siler (Soft Delete)
     */
    public function deleteDraftInvoice(int $invoiceId, int $firmId): bool
    {
        try {
            // Kontrol: Sadece TASLAK durumundaki fatura silinebilir
            $checkStmt = $this->db->prepare("SELECT entegrator_durum_kodu FROM faturalar WHERE id = :id AND firm_id = :firm_id AND deleted_at IS NULL LIMIT 1");
            $checkStmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
            $status = $checkStmt->fetchColumn();

            if (!$status) {
                return false;
            }

            if ($status !== 'TASLAK') {
                throw new \Exception("Yalnızca taslak durumundaki faturalar silinebilir. GİB'e iletilen faturalar iptal edilmelidir.");
            }

            $stmt = $this->db->prepare("
                UPDATE faturalar SET
                    deleted_at = NOW(),
                    is_active = 0,
                    updated_at = NOW()
                WHERE id = :id AND firm_id = :firm_id AND entegrator_durum_kodu = 'TASLAK' AND yon = 'GIDEN' AND ubl_xml_path IS NULL AND (kaynak_xml IS NULL OR kaynak_xml = '') AND edm_referans_no IS NULL AND islem_belirsiz IS NULL
            ");
            $stmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
            return $stmt->rowCount() === 1;
        } catch (\Exception $e) {
            error_log("EInvoiceModel::deleteDraftInvoice Error: " . $e->getMessage());
            return false;
        }
    }
    public function acquireInvoiceLock(int $invoiceId, int $firmId): bool
    {
        $stmt = $this->db->prepare('SELECT GET_LOCK(:lock_name, 0)');
        $stmt->execute(['lock_name' => 'efatura:' . $firmId . ':' . $invoiceId]);
        return (int)$stmt->fetchColumn() === 1;
    }

    public function releaseInvoiceLock(int $invoiceId, int $firmId): void
    {
        $stmt = $this->db->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $stmt->execute(['lock_name' => 'efatura:' . $firmId . ':' . $invoiceId]);
    }

    public function reserveSend(int $invoiceId, int $firmId): bool
    {
        $stmt = $this->db->prepare("UPDATE faturalar SET entegrator_durum_kodu = 'GONDERILIYOR', islem_belirsiz = NULL, updated_at = NOW() WHERE id = :id AND firm_id = :firm_id AND yon = 'GIDEN' AND deleted_at IS NULL AND entegrator_durum_kodu IN ('TASLAK','HATALI') AND islem_belirsiz IS NULL");
        $stmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
        return $stmt->rowCount() === 1;
    }

    public function recordEvent(int $invoiceId, int $firmId, string $action, string $result, string $description, ?string $occurredAt = null): void
    {
        $stmt = $this->db->prepare('INSERT INTO efatura_islem_gecmisi (firm_id, fatura_id, islem, sonuc, aciklama, user_id, olay_tarihi) SELECT :firm, id, :action, :result, :description, :user, :occurred FROM faturalar WHERE id = :id AND firm_id = :owner AND deleted_at IS NULL');
        $stmt->execute(['firm' => $firmId, 'id' => $invoiceId, 'owner' => $firmId, 'action' => $action, 'result' => $result, 'description' => $description, 'user' => $_SESSION['user_id'] ?? $_SESSION['id'] ?? null, 'occurred' => $occurredAt ?? date('Y-m-d H:i:s')]);
    }

    public function history(int $invoiceId, int $firmId): array
    {
        $stmt = $this->db->prepare('SELECT h.islem, h.sonuc, h.aciklama, h.olay_tarihi FROM efatura_islem_gecmisi h JOIN faturalar f ON f.id = h.fatura_id AND f.firm_id = h.firm_id WHERE h.fatura_id = :id AND h.firm_id = :firm AND f.deleted_at IS NULL ORDER BY h.olay_tarihi DESC, h.id DESC');
        $stmt->execute(['id' => $invoiceId, 'firm' => $firmId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function recordRemoteResponse(int $invoiceId, int $firmId, string $response, string $date): void
    {
        $stmt = $this->db->prepare("INSERT INTO efatura_islem_gecmisi (firm_id, fatura_id, islem, sonuc, aciklama, olay_tarihi) SELECT :firm, :invoice, 'TICARI_YANIT_EDM', :response, 'EDM yanıt tarihi', :date WHERE NOT EXISTS (SELECT 1 FROM efatura_islem_gecmisi WHERE firm_id = :owner AND fatura_id = :id AND islem = 'TICARI_YANIT_EDM' AND sonuc = :result AND olay_tarihi = :occurred)");
        $stmt->execute(['firm' => $firmId, 'invoice' => $invoiceId, 'response' => $response, 'date' => $date, 'owner' => $firmId, 'id' => $invoiceId, 'result' => $response, 'occurred' => $date]);
    }

    public function recordSync(int $firmId, string $direction, string $start, string $end, array $result): void
    {
        $stmt = $this->db->prepare('INSERT INTO efatura_senkronizasyon (firm_id, yon, baslangic, bitis, tamamlandi, sonuc, created_at) VALUES (:firm, :direction, :start, :end, :complete, :result, NOW())');
        $stmt->execute(['firm' => $firmId, 'direction' => $direction, 'start' => $start, 'end' => $end, 'complete' => (int)$result['complete'], 'result' => json_encode($result, JSON_UNESCAPED_UNICODE)]);
    }

    public function taslakAlicisiniTamamla(int $invoiceId, int $firmId): void
    {
        $stmt = $this->db->prepare("SELECT cari_id, alici_vkn_tckn, alici_adres, alici_il, alici_ilce, alici_vergi_dairesi FROM faturalar WHERE id = :id AND firm_id = :firm_id AND yon = 'GIDEN' AND entegrator_durum_kodu IN ('TASLAK','HATALI') AND deleted_at IS NULL");
        $stmt->execute(['id' => $invoiceId, 'firm_id' => $firmId]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) return;

        $alanlar = ['alici_adres' => 'adres', 'alici_il' => 'il', 'alici_ilce' => 'ilce', 'alici_vergi_dairesi' => 'vergi_dairesi'];
        $eksikler = array_filter(array_keys($alanlar), static fn($alan) => trim((string)$invoice[$alan]) === '');
        $vkn = trim((string)$invoice['alici_vkn_tckn']);
        if (!$eksikler || $vkn === '') return;

        $stmt = $this->db->prepare("SELECT id, adres, il, ilce, vergi_dairesi FROM efatura_cariler WHERE firm_id = :firm_id AND vkn_tckn = :vkn AND is_active = 1 AND deleted_at IS NULL ORDER BY CASE WHEN id = :cari_id THEN 0 ELSE 1 END, id LIMIT 1");
        $stmt->execute(['firm_id' => $firmId, 'vkn' => $vkn, 'cari_id' => (int)$invoice['cari_id']]);
        $cari = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cari) return;

        $veri = [];
        foreach ($eksikler as $alan) {
            $deger = trim((string)$cari[$alanlar[$alan]]);
            if ($deger !== '') $veri[$alan] = $deger;
        }
        if (!$veri) return;

        $sets = implode(', ', array_map(static fn($alan) => "$alan = :$alan", array_keys($veri)));
        $stmt = $this->db->prepare("UPDATE faturalar SET $sets, updated_at = NOW() WHERE id = :id AND firm_id = :firm_id");
        $stmt->execute($veri + ['id' => $invoiceId, 'firm_id' => $firmId]);
        error_log(sprintf('[efatura] taslak alıcı bilgisi cariden tamamlandı fatura=%d cari=%d alanlar=%s', $invoiceId, $cari['id'], implode(',', array_keys($veri))));
    }

    public function invoiceCustomers(int $firmId): array
    {
        try {
            $stmt = $this->db->prepare('
                SELECT 
                    id, 
                    cari_kodu,
                    unvan AS CariAdi, 
                    kisa_ad,
                    unvan AS firma,
                    telefon AS Telefon, 
                    eposta AS Email, 
                    web_sitesi, 
                    vkn_tckn, 
                    vergi_dairesi, 
                    alici_turu, 
                    belge_turu, 
                    posta_kutusu, 
                    ulke, 
                    il, 
                    ilce, 
                    posta_kodu, 
                    adres AS Adres, 
                    notlar, 
                    ticaret_sicil_no, 
                    mersis_no,
                    "efatura_cari" AS kaynak
                FROM efatura_cariler 
                WHERE firm_id = :firm_id AND is_active = 1 AND deleted_at IS NULL 
                ORDER BY unvan ASC
            ');
            $stmt->execute(['firm_id' => $firmId]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('EFatura cariler fetch error: ' . $e->getMessage());
            return [];
        }
    }

    /** Trusted XML import: preserve source amounts instead of draft recalculation. */
    public function importInvoice(int $firmId, array $header, array $lines, int $userId): int
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT id, deleted_at, yon, kaynak, entegrator_durum_kodu, ubl_xml_path, kaynak_xml, islem_belirsiz, alici_unvan, alici_vkn_tckn FROM faturalar WHERE ettn = :uuid AND firm_id = :firm FOR UPDATE');
            $stmt->execute(['uuid' => $header['ettn'], 'firm' => $firmId]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($existing && ($existing['deleted_at'] || $existing['yon'] !== $header['yon'] || $existing['entegrator_durum_kodu'] === 'GONDERILIYOR' || !empty($existing['islem_belirsiz']))) throw new \RuntimeException('Fatura silinmiş, işlemde veya yönü uyuşmuyor.');
            $hasCompleteParty = $existing
                && trim((string)($existing['alici_unvan'] ?? '')) !== ''
                && trim((string)($existing['alici_vkn_tckn'] ?? '')) !== '';
            if ($hasCompleteParty && !empty($header['ubl_xml_path']) && !empty($existing['ubl_xml_path']) && $existing['ubl_xml_path'] === $header['ubl_xml_path']) { $this->db->commit(); return (int)$existing['id']; }
            if ($hasCompleteParty && !empty($header['kaynak_xml']) && !empty($existing['kaynak_xml']) && $existing['kaynak_xml'] === $header['kaynak_xml']) { $this->db->commit(); return (int)$existing['id']; }
            $allowed = ['yon','belge_turu','fatura_profili','fatura_tipi','ettn','fatura_no','fatura_tarihi','duzenleme_saati','vade_tarihi','alici_vkn_tckn','alici_unvan','alici_vergi_dairesi','alici_adres','alici_il','alici_ilce','alici_ulke','alici_eposta','alici_telefon','para_birimi','doviz_kuru','satir_toplami','iskonto_toplami','kdv_matrahi','hesaplanan_kdv','tevkifat_tutari','odenecek_tutar','notlar','iade_fatura_no','iade_fatura_tarihi','ubl_xml_path','kaynak_xml','entegrator_durum_kodu','edm_durum'];
            $data = array_intersect_key($header, array_flip($allowed));
            if ($existing) {
                // Imported content may refresh; confirmed local response/cancellation is preserved.
                if (($existing['kaynak'] ?? '') === 'MANUEL') {
                    $data['kaynak'] = 'ENTEGRATOR';
                    $data['stopaj_orani'] = null;
                    $data['stopaj_tutari'] = 0;
                } else {
                    unset($data['entegrator_durum_kodu']);
                }
                $sets = implode(', ', array_map(static fn($key) => "$key = :$key", array_keys($data)));
                $stmt = $this->db->prepare("UPDATE faturalar SET $sets, updated_at = NOW() WHERE id = :id AND firm_id = :firm");
                $id = (int)$existing['id'];
                $stmt->execute($data + ['id' => $id, 'firm' => $firmId]);
                $stmt = $this->db->prepare('UPDATE fatura_satirlari SET deleted_at = NOW(), is_active = 0 WHERE fatura_id = :id AND deleted_at IS NULL');
                $stmt->execute(['id' => $id]);
            } else {
                $data += ['firm_id' => $firmId, 'olusturan_user_id' => $userId];
                $columns = implode(',', array_keys($data)); $values = ':' . implode(',:', array_keys($data));
                $stmt = $this->db->prepare("INSERT INTO faturalar ($columns) VALUES ($values)");
                $stmt->execute($data); $id = (int)$this->db->lastInsertId();
            }
            $allowedLines = ['urun_hizmet_adi','urun_kodu','miktar','birim','birim_fiyat','iskonto_orani','iskonto_tutari','kdv_orani','kdv_tutari','tevkifat_kodu','tevkifat_orani','tevkifat_tutari','istisna_kodu','istisna_aciklama','satir_toplami'];
            foreach ($lines as $index => $line) {
                $data = array_intersect_key($line, array_flip($allowedLines)) + ['fatura_id' => $id, 'sira_no' => $index + 1];
                $columns = implode(',', array_keys($data)); $values = ':' . implode(',:', array_keys($data));
                $stmt = $this->db->prepare("INSERT INTO fatura_satirlari ($columns) VALUES ($values)");
                $stmt->execute($data);
            }
            $this->db->commit();

            // Otomatik içe aktarım / cron sırasında cari senkronizasyonu:
            // Sistemde bu faturanın carisi zaten varsa (VKN/TCKN veya ünvan eşleşmesiyle) cari hareketlerine işlenir.
            // Ancak cari kart sistemde henüz yoksa otomatik yeni cari kart OLUŞTURULMAZ ($autoCreateCari = false).
            try {
                (new \App\Model\CariHareketleriModel())->syncFaturaHareketi($id, $userId, false);
            } catch (\Throwable $th) {
                error_log("EInvoiceModel::importInvoice syncFaturaHareketi warning: " . $th->getMessage());
            }

            return $id;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function findIncomingDuplicate(int $firmId, string $ettn, string $vkn, string $faturaNo, string $tarih, float $odenecek, ?int $haricId = null): ?array
    {
        $kosullar = [];
        $params = ['firm' => $firmId, 'haric' => (int)($haricId ?? 0)];
        if ($ettn !== '') {
            $kosullar[] = 'ettn = :ettn';
            $params['ettn'] = $ettn;
        }
        if ($vkn !== '' && $faturaNo !== '') {
            $kosullar[] = '(alici_vkn_tckn = :vkn_no AND fatura_no = :fatura_no)';
            $params['vkn_no'] = $vkn;
            $params['fatura_no'] = $faturaNo;
        }
        if ($vkn !== '' && $tarih !== '' && $odenecek > 0) {
            $kosullar[] = '(alici_vkn_tckn = :vkn_tutar AND fatura_tarihi = :tarih AND ABS(odenecek_tutar - :tutar) < 0.01)';
            $params['vkn_tutar'] = $vkn;
            $params['tarih'] = $tarih;
            $params['tutar'] = $odenecek;
        }
        if ($kosullar === []) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT id, fatura_no, fatura_tarihi, alici_unvan, odenecek_tutar, kaynak
             FROM faturalar
             WHERE firm_id = :firm AND yon = 'GELEN' AND deleted_at IS NULL AND id <> :haric
               AND (" . implode(' OR ', $kosullar) . ")
             ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function saveManualIncoming(int $firmId, array $header, array $lines, array $totals, int $userId, ?int $invoiceId = null): int
    {
        $this->db->beginTransaction();
        try {
            $mevcut = null;
            if ($invoiceId !== null) {
                $stmt = $this->db->prepare("SELECT id, ettn, kaynak FROM faturalar WHERE id = :id AND firm_id = :firm AND yon = 'GELEN' AND deleted_at IS NULL FOR UPDATE");
                $stmt->execute(['id' => $invoiceId, 'firm' => $firmId]);
                $mevcut = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$mevcut || ($mevcut['kaynak'] ?? '') !== 'MANUEL') {
                    throw new \RuntimeException('Yalnızca manuel eklenen belgeler düzenlenebilir.');
                }
            }

            $ettn = $header['ettn'] !== '' ? $header['ettn'] : ($mevcut['ettn'] ?? Helper::generateUuid());
            $stmt = $this->db->prepare('SELECT id, kaynak, deleted_at FROM faturalar WHERE firm_id = :firm AND ettn = :ettn AND id <> :id FOR UPDATE');
            $stmt->execute(['firm' => $firmId, 'ettn' => $ettn, 'id' => (int)($mevcut['id'] ?? 0)]);
            $cakisanlar = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cakisanlar as $cakisan) {
                if ($cakisan['deleted_at'] === null || ($cakisan['kaynak'] ?? '') !== 'MANUEL') {
                    throw new \RuntimeException('Bu ETTN ile kayıtlı başka bir fatura bulunuyor.');
                }
            }
            foreach ($cakisanlar as $cakisan) {
                $stmt = $this->db->prepare("UPDATE faturalar SET ettn = :yeni WHERE id = :id AND firm_id = :firm AND kaynak = 'MANUEL' AND deleted_at IS NOT NULL");
                $stmt->execute(['yeni' => Helper::generateUuid(), 'id' => (int)$cakisan['id'], 'firm' => $firmId]);
            }

            $data = [
                'belge_turu' => $header['belge_turu'],
                'fatura_profili' => $header['fatura_profili'],
                'fatura_tipi' => 'SATIS',
                'ettn' => $ettn,
                'fatura_no' => $header['fatura_no'] !== '' ? $header['fatura_no'] : null,
                'fatura_tarihi' => $header['fatura_tarihi'],
                'alici_vkn_tckn' => $header['alici_vkn_tckn'],
                'alici_unvan' => $header['alici_unvan'],
                'alici_vergi_dairesi' => $header['alici_vergi_dairesi'] !== '' ? $header['alici_vergi_dairesi'] : null,
                'alici_adres' => $header['alici_adres'] !== '' ? $header['alici_adres'] : null,
                'alici_il' => $header['alici_il'] !== '' ? $header['alici_il'] : null,
                'alici_ilce' => $header['alici_ilce'] !== '' ? $header['alici_ilce'] : null,
                'para_birimi' => 'TRY',
                'doviz_kuru' => 1,
                'satir_toplami' => $totals['satir_toplami'],
                'iskonto_toplami' => $totals['iskonto_toplami'],
                'kdv_matrahi' => $totals['kdv_matrahi'],
                'hesaplanan_kdv' => $totals['hesaplanan_kdv'],
                'tevkifat_tutari' => 0,
                'stopaj_orani' => $totals['stopaj_orani'],
                'stopaj_tutari' => $totals['stopaj_tutari'],
                'odenecek_tutar' => $totals['odenecek_tutar'],
                'notlar' => $header['notlar'] !== '' ? $header['notlar'] : null,
                'siparis_no' => $header['siparis_no'] !== '' ? $header['siparis_no'] : null,
            ];

            if ($mevcut) {
                $id = (int)$mevcut['id'];
                $sets = implode(', ', array_map(static fn($key) => "$key = :$key", array_keys($data)));
                $stmt = $this->db->prepare("UPDATE faturalar SET $sets, updated_at = NOW() WHERE id = :id AND firm_id = :firm");
                $stmt->execute($data + ['id' => $id, 'firm' => $firmId]);
                $stmt = $this->db->prepare('UPDATE fatura_satirlari SET deleted_at = NOW(), is_active = 0 WHERE fatura_id = :id AND deleted_at IS NULL');
                $stmt->execute(['id' => $id]);
            } else {
                $data += [
                    'firm_id' => $firmId,
                    'yon' => 'GELEN',
                    'kaynak' => 'MANUEL',
                    'duzenleme_saati' => date('H:i:s'),
                    'alici_ulke' => 'Türkiye',
                    'entegrator_durum_kodu' => 'MANUEL',
                    'ticari_yanit' => 'KABUL',
                    'olusturan_user_id' => $userId,
                    'is_active' => 1,
                    'created_at' => date('Y-m-d H:i:s'),
                ];
                $columns = implode(',', array_keys($data));
                $values = ':' . implode(',:', array_keys($data));
                $stmt = $this->db->prepare("INSERT INTO faturalar ($columns) VALUES ($values)");
                $stmt->execute($data);
                $id = (int)$this->db->lastInsertId();
            }

            $allowedLines = ['urun_hizmet_adi', 'miktar', 'birim', 'birim_fiyat', 'iskonto_orani', 'iskonto_tutari', 'kdv_orani', 'kdv_tutari', 'tevkifat_orani', 'tevkifat_tutari', 'satir_toplami'];
            foreach (array_values($lines) as $index => $line) {
                $row = array_intersect_key($line, array_flip($allowedLines)) + ['fatura_id' => $id, 'sira_no' => $index + 1];
                $columns = implode(',', array_keys($row));
                $values = ':' . implode(',:', array_keys($row));
                $stmt = $this->db->prepare("INSERT INTO fatura_satirlari ($columns) VALUES ($values)");
                $stmt->execute($row);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }

        $this->recordEvent($id, $firmId, $mevcut ? 'MANUEL_GUNCELLEME' : 'MANUEL_EKLEME', 'BASARILI', ($mevcut ? 'Manuel belge güncellendi' : 'Manuel belge eklendi') . ' (' . $header['belge_turu'] . ')');
        try {
            (new \App\Model\CariHareketleriModel())->syncFaturaHareketi($id, $userId, false);
        } catch (\Throwable $th) {
            error_log('EInvoiceModel::saveManualIncoming syncFaturaHareketi warning: ' . $th->getMessage());
        }
        return $id;
    }

    public function hasActiveCariMovement(int $invoiceId): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM cari_hareketleri WHERE fatura_id = :id AND silinme_tarihi IS NULL');
        $stmt->execute(['id' => $invoiceId]);
        return (int)$stmt->fetchColumn() > 0;
    }

    public function getManualIncoming(int $invoiceId, int $firmId): ?array
    {
        $invoice = $this->getInvoiceById($invoiceId, $firmId);
        if (!$invoice || ($invoice['kaynak'] ?? '') !== 'MANUEL' || ($invoice['yon'] ?? '') !== 'GELEN') {
            return null;
        }
        return $invoice;
    }

    public function softDeleteManualIncoming(int $invoiceId, int $firmId, int $userId): void
    {
        if (!$this->getManualIncoming($invoiceId, $firmId)) {
            throw new \RuntimeException('Yalnızca manuel eklenen belgeler silinebilir.');
        }
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM fatura_tahsilatlari WHERE fatura_id = :id AND firm_id = :firm AND deleted_at IS NULL AND is_active = 1');
        $stmt->execute(['id' => $invoiceId, 'firm' => $firmId]);
        if ((int)$stmt->fetchColumn() > 0) {
            throw new \RuntimeException('Bu belgeye bağlı ödeme kaydı var. Önce ödeme kayıtlarını siliniz.');
        }

        $this->recordEvent($invoiceId, $firmId, 'MANUEL_SILME', 'BASARILI', 'Manuel belge silindi');
        $stmt = $this->db->prepare("UPDATE faturalar SET deleted_at = NOW(), is_active = 0 WHERE id = :id AND firm_id = :firm AND kaynak = 'MANUEL' AND deleted_at IS NULL");
        $stmt->execute(['id' => $invoiceId, 'firm' => $firmId]);
        $stmt = $this->db->prepare('UPDATE fatura_satirlari SET deleted_at = NOW(), is_active = 0 WHERE fatura_id = :id AND deleted_at IS NULL');
        $stmt->execute(['id' => $invoiceId]);

        try {
            (new \App\Model\CariHareketleriModel())->syncFaturaHareketi($invoiceId, $userId, false);
        } catch (\Throwable $th) {
            error_log('EInvoiceModel::softDeleteManualIncoming syncFaturaHareketi warning: ' . $th->getMessage());
        }
    }

    /**
     * Kayıtlı faturaların UBL XML dosyalarını okuyarak satır açıklamalarını ve stok kodlarını günceller.
     */
    public function syncAllLineDescriptionsFromXml(int $firmId): array
    {
        $where = "deleted_at IS NULL AND ubl_xml_path IS NOT NULL AND ubl_xml_path != ''";
        $bind = [];
        if ($firmId > 0) {
            $where .= " AND firm_id = :firm_id";
            $bind['firm_id'] = $firmId;
        }

        $stmt = $this->db->prepare("
            SELECT id, fatura_no, ubl_xml_path 
            FROM faturalar 
            WHERE $where
            ORDER BY id ASC
        ");
        $stmt->execute($bind);
        $invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $updatedLines = 0;
        $updatedInvoices = 0;

        foreach ($invoices as $inv) {
            $path = $inv['ubl_xml_path'];
            if (!file_exists($path)) {
                continue;
            }

            $content = file_get_contents($path);
            if (strpos($content, '<Invoice') === false && strpos($content, ':Invoice') === false) {
                try {
                    $decrypted = Security::decryptFile($content);
                    if ($decrypted) {
                        $content = $decrypted;
                    }
                } catch (\Throwable $e) {}
            }

            $dom = new \DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $loaded = @$dom->loadXML($content);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);

            if (!$loaded) {
                continue;
            }

            $xp = new \DOMXPath($dom);
            $lineIdx = 0;
            $invUpdated = false;

            // KDV oranlarını fatura başlığından tespit et
            $headerKdvSubtotals = [];
            foreach ($xp->query("//*[local-name()='TaxTotal']/*[local-name()='TaxSubtotal']") as $tNode) {
                $parent = $tNode->parentNode;
                $grandParent = $parent ? $parent->parentNode : null;
                if ($grandParent && in_array($grandParent->localName, ['Invoice', 'CreditNote'], true)) {
                    $taxCode = trim($xp->evaluate("string(.//*[local-name()='TaxTypeCode'])", $tNode));
                    $taxName = trim($xp->evaluate("string(.//*[local-name()='TaxScheme']/*[local-name()='Name'])", $tNode));
                    $percent = (float)$xp->evaluate("string(.//*[local-name()='Percent'])", $tNode);
                    $taxable = (float)$xp->evaluate("string(.//*[local-name()='TaxableAmount'])", $tNode);
                    $taxAmt = (float)$xp->evaluate("string(.//*[local-name()='TaxAmount'])", $tNode);

                    if ($taxCode === '0015' || strcasecmp($taxName, 'KDV') === 0 || ($taxCode === '' && $taxName === '')) {
                        $headerKdvSubtotals[] = [
                            'percent' => $percent,
                            'taxable' => $taxable,
                            'tax_amount' => $taxAmt
                        ];
                    }
                }
            }

            foreach ($xp->query("//*[local-name()='InvoiceLine']") as $line) {
                $lineIdx++;
                $notes = [];
                foreach ($xp->query("./*[local-name()='Note']", $line) as $nNode) {
                    $nt = trim($nNode->textContent);
                    if ($nt !== '') $notes[] = $nt;
                }
                $lineNote = implode(' ', $notes);
                $desc = trim($xp->evaluate("string(.//*[local-name()='Item']/*[local-name()='Description'])", $line));
                $name = trim($xp->evaluate("string(.//*[local-name()='Item']/*[local-name()='Name'])", $line));
                $code = trim($xp->evaluate("string(.//*[local-name()='Item']/*[local-name()='SellersItemIdentification']/*[local-name()='ID'])", $line));
                if (empty($code)) {
                    $code = trim($xp->evaluate("string(.//*[local-name()='Item']/*[local-name()='BuyersItemIdentification']/*[local-name()='ID'])", $line));
                }
                if (empty($code)) {
                    $code = trim($xp->evaluate("string(.//*[local-name()='Item']/*[local-name()='StandardItemIdentification']/*[local-name()='ID'])", $line));
                }

                if (empty($code) && !empty($name) && (!empty($desc) || !empty($lineNote))) {
                    $code = $name;
                }

                $baseName = $desc ?: $name;
                if (!empty($code) && $baseName === $code && !empty($desc)) {
                    $baseName = $desc;
                }

                if (!empty($lineNote)) {
                    if (!empty($baseName) && stripos($lineNote, $baseName) === false && stripos($baseName, $lineNote) === false) {
                        $finalName = $baseName . ' - ' . $lineNote;
                    } else {
                        $finalName = $lineNote ?: $baseName;
                    }
                } else {
                    $finalName = $baseName;
                }

                // KDV Oranı & Tutarı
                $base = (float)$xp->evaluate("string(.//*[local-name()='LineExtensionAmount'])", $line);
                $vat = (float)$xp->evaluate("string(.//*[local-name()='TaxTotal']/*[local-name()='TaxAmount'])", $line);

                $linePercentStr = trim($xp->evaluate("string(.//*[local-name()='TaxTotal']/*[local-name()='TaxSubtotal'][.//*[local-name()='TaxTypeCode']='0015']/*[local-name()='Percent'])", $line));
                if ($linePercentStr === '') {
                    $linePercentStr = trim($xp->evaluate("string(.//*[local-name()='TaxTotal']/*[local-name()='TaxSubtotal']/*[local-name()='Percent'])", $line));
                }
                if ($linePercentStr === '') {
                    $linePercentStr = trim($xp->evaluate("string(.//*[local-name()='Item']/*[local-name()='ClassifiedTaxCategory']/*[local-name()='Percent'])", $line));
                }
                if ($linePercentStr === '' && !empty($lineNote)) {
                    if (preg_match('/(?:!#KDV:|KDV\s*[:%]?\s*|%\s*)(\d+(?:\.\d+)?)/i', $lineNote, $m)) {
                        $linePercentStr = $m[1];
                    }
                }
                if ($linePercentStr === '' && count($headerKdvSubtotals) === 1) {
                    $linePercentStr = (string)$headerKdvSubtotals[0]['percent'];
                }

                $kdvOrani = $linePercentStr !== '' ? (float)$linePercentStr : 0.00;
                if ($vat == 0 && $kdvOrani > 0 && $base != 0) {
                    $vat = round($base * $kdvOrani / 100, 2);
                }

                $upd = $this->db->prepare("
                    UPDATE fatura_satirlari 
                    SET urun_hizmet_adi = :uname, 
                        urun_kodu = CASE WHEN :ucode != '' THEN :ucode ELSE urun_kodu END,
                        kdv_orani = :kdv_orani,
                        kdv_tutari = :kdv_tutari,
                        istisna_aciklama = CASE 
                            WHEN :unote != '' AND (istisna_aciklama IS NULL OR istisna_aciklama = '') THEN :unote 
                            WHEN :unote != '' AND istisna_aciklama NOT LIKE CONCAT('%', :unote, '%') THEN CONCAT(istisna_aciklama, ' | ', :unote)
                            ELSE istisna_aciklama 
                        END
                    WHERE fatura_id = :fid 
                      AND sira_no = :sno
                ");
                $upd->execute([
                    'uname'      => mb_substr($finalName ?: $name, 0, 255),
                    'ucode'      => mb_substr($code, 0, 50),
                    'kdv_orani'  => $kdvOrani,
                    'kdv_tutari' => $vat,
                    'unote'      => $lineNote,
                    'fid'        => (int)$inv['id'],
                    'sno'        => $lineIdx
                ]);

                if ($upd->rowCount() > 0) {
                    $updatedLines++;
                    $invUpdated = true;
                }
            }

            if ($invUpdated) {
                $updatedInvoices++;
            }
        }

        return [
            'total_invoices'   => count($invoices),
            'updated_invoices' => $updatedInvoices,
            'updated_lines'    => $updatedLines
        ];
    }

    /**
     * Türkçe karakter ve arama varyasyonlarını üretir.
     */
    public function getSearchVariants(string $term): array
    {
        $term = trim($term);
        if ($term === '') return [];
        $variants = [$term];

        $trMapFrom = ['ı', 'i', 'İ', 'I', 'ğ', 'g', 'Ğ', 'G', 'ü', 'u', 'Ü', 'U', 'ş', 's', 'Ş', 'S', 'ö', 'o', 'Ö', 'O', 'ç', 'c', 'Ç', 'C'];
        $trMapTo   = ['i', 'ı', 'i', 'i', 'g', 'ğ', 'g', 'g', 'u', 'ü', 'u', 'u', 's', 'ş', 's', 's', 'o', 'ö', 'o', 'o', 'c', 'ç', 'c', 'c'];
        $vCross = str_replace($trMapFrom, $trMapTo, $term);
        if ($vCross !== $term) $variants[] = $vCross;

        $vAscii = str_replace(['ı', 'ğ', 'ü', 'ş', 'ö', 'ç', 'İ', 'Ğ', 'Ü', 'Ş', 'Ö', 'Ç'],
                              ['i', 'g', 'u', 's', 'o', 'c', 'I', 'G', 'U', 'S', 'O', 'C'], $term);
        if ($vAscii !== $term) $variants[] = $vAscii;

        $vUpper = mb_strtoupper($term, 'UTF-8');
        if ($vUpper !== $term) $variants[] = $vUpper;

        $vLower = mb_strtolower($term, 'UTF-8');
        if ($vLower !== $term) $variants[] = $vLower;

        return array_values(array_unique(array_filter($variants)));
    }
}
