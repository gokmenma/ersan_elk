<?php

namespace App\Service;

use App\Helper\Security;
use App\Model\EFaturaCariModel;
use App\Model\HakedisDonemModel;

class HakedisFaturaService
{
    private HakedisDonemModel $donemModel;

    public function __construct()
    {
        $this->donemModel = new HakedisDonemModel();
    }

    public function sozlesmeAlicisi(int $hakedisId, int $firmaId): array
    {
        $hakedis = $this->donemModel->getFaturaBilgisi($hakedisId, $firmaId);
        if (!$hakedis) {
            return ['success' => false, 'message' => 'Hakediş bulunamadı.'];
        }

        $cariId = (int) ($hakedis['sozlesme_cari_id'] ?? 0);
        if ($cariId <= 0) {
            return ['success' => false, 'message' => 'Sözleşmede fatura alıcısı (idare carisi) tanımlı değil. Önce sözleşmeyi düzenleyip fatura alıcısını seçin.'];
        }

        $cari = (new EFaturaCariModel())->getFaturaAlici($cariId, $firmaId);
        if (!$cari) {
            return ['success' => false, 'message' => 'Sözleşmedeki e-Fatura carisi bulunamadı veya pasif. Sözleşmenin fatura alıcısını kontrol edin.'];
        }

        $vkn = preg_replace('/[^0-9]/', '', (string) $cari['vkn_tckn']);
        if (!in_array(strlen($vkn), [10, 11], true)) {
            return ['success' => false, 'message' => 'Sözleşmedeki fatura alıcısının VKN/TCKN bilgisi eksik veya hatalı. Önce e-Fatura cari kartını düzeltin.'];
        }
        $cari['vkn_tckn'] = $vkn;

        return ['success' => true, 'cari' => $cari];
    }

    public function taslakOlustur(int $hakedisId, int $firmaId, array $faturaCari, int $userId): array
    {
        $sonuc = [
            'invoice_created' => false,
            'invoice_updated' => false,
            'invoice_id' => null,
            'invoice_message' => null,
        ];

        try {
            $hakedis = $this->donemModel->getFaturaBilgisi($hakedisId, $firmaId);
            if (!$hakedis) {
                $sonuc['invoice_message'] = 'Hakediş bulunamadı.';
                return $sonuc;
            }

            $totals = $this->donemModel->calculateTotals($hakedisId);
            $imalatDonem = floatval($totals['imalat_donem'] ?? 0);
            $fiyatFarki = floatval($totals['fiyat_farki'] ?? 0);
            $donemToplami = round($imalatDonem + $fiyatFarki, 2);

            if ($donemToplami <= 0 && !empty($totals['imalat_kumulatif'])) {
                $donemToplami = round(floatval($totals['imalat_kumulatif']) - floatval($hakedis['onceki_hakedis_tutari'] ?? 0) + $fiyatFarki, 2);
            }
            if ($donemToplami < 0) {
                $donemToplami = 0;
            }

            $cariId = (int) $faturaCari['id'];
            $adresParcalari = array_filter([
                trim((string) $faturaCari['adres']),
                trim((string) $faturaCari['ilce']) !== '' || trim((string) $faturaCari['il']) !== ''
                    ? trim($faturaCari['ilce'] . '/' . $faturaCari['il'], '/') : ''
            ], static fn($v) => $v !== '');
            $aliciAdres = implode(' ', $adresParcalari);

            $hakedisNo = (int) $hakedis['hakedis_no'];
            $notlar = "İşin Adı: " . ($hakedis['isin_adi'] ?? '') . "\n" . $hakedisNo . " nolu hakediş bedeli";
            if (!empty($hakedis['tutanak_tasdik_tarihi'])) {
                $notlar .= "\nTutanak Tasdik Tarihi: " . date('d.m.Y', strtotime($hakedis['tutanak_tasdik_tarihi']));
            }

            $invoiceHeader = [
                'cari_id'               => $cariId,
                'yon'                   => 'GIDEN',
                'belge_turu'            => 'EARSIV',
                'fatura_profili'        => 'EARSIVFATURA',
                'fatura_tipi'           => 'SATIS',
                'fatura_tarihi'         => date('Y-m-d'),
                'duzenleme_saati'       => date('H:i:s'),
                'alici_vkn_tckn'        => $faturaCari['vkn_tckn'],
                'alici_unvan'           => trim((string) $faturaCari['unvan']),
                'alici_vergi_dairesi'   => trim((string) ($faturaCari['vergi_dairesi'] ?? '')),
                'alici_adres'           => $aliciAdres !== '' ? $aliciAdres : 'Türkiye',
                'alici_il'              => trim((string) ($faturaCari['il'] ?? '')),
                'alici_ilce'            => trim((string) ($faturaCari['ilce'] ?? '')),
                'alici_ulke'            => 'Türkiye',
                'para_birimi'           => 'TRY',
                'doviz_kuru'            => 1.0000,
                'notlar'                => $notlar,
                'entegrator_durum_kodu' => 'TASLAK'
            ];

            $invoiceLines = [
                [
                    'urun_hizmet_adi' => "{$hakedisNo} nolu hakediş bedeli",
                    'miktar'          => 1.0000,
                    'birim'           => 'C62',
                    'birim_fiyat'     => $donemToplami,
                    'iskonto_orani'   => 0.00,
                    'kdv_orani'       => 20.00,
                    'tevkifat_orani'  => 0.00
                ]
            ];

            $eInvoiceService = new EInvoiceService();

            if (!empty($hakedis['fatura_id']) && $hakedis['fatura_durum_kodu'] === 'TASLAK') {
                $mevcutId = (int) $hakedis['fatura_id'];
                $guncelleme = $eInvoiceService->updateDraft($mevcutId, $firmaId, $invoiceHeader, $invoiceLines, $userId);
                if (!empty($guncelleme['success'])) {
                    $sonuc['invoice_updated'] = true;
                    $sonuc['invoice_id'] = Security::encrypt((string) $mevcutId);
                    $sonuc['invoice_message'] = 'Mevcut fatura taslağı güncel tutarlarla güncellendi.';
                } else {
                    $sonuc['invoice_message'] = $guncelleme['message'] ?? 'Fatura taslağı güncellenemedi.';
                }
            } else {
                $taslak = $eInvoiceService->createDraft($firmaId, $invoiceHeader, $invoiceLines, $userId);
                if (!empty($taslak['success']) && !empty($taslak['invoice_id'])) {
                    $yeniId = (int) $taslak['invoice_id'];
                    $this->donemModel->faturaBagla($hakedisId, $yeniId);
                    $sonuc['invoice_created'] = true;
                    $sonuc['invoice_id'] = Security::encrypt((string) $yeniId);
                    $sonuc['invoice_message'] = 'Fatura taslağı başarıyla oluşturuldu.';
                } else {
                    $sonuc['invoice_message'] = $taslak['message'] ?? 'Fatura taslağı oluşturulamadı.';
                }
            }
        } catch (\InvalidArgumentException $e) {
            $sonuc['invoice_message'] = $e->getMessage();
        } catch (\Throwable $e) {
            error_log('HakedisFaturaService taslak hatası: ' . $e->getMessage());
            $sonuc['invoice_message'] = 'Fatura taslağı oluşturulurken bir hata oluştu.';
        }

        return $sonuc;
    }
}
