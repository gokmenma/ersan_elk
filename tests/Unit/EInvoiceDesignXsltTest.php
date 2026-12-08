<?php

use App\Service\EInvoiceService;
use App\Service\InvoiceCalculationService;
use App\Service\InvoiceValidationService;
use App\Service\UblGeneratorService;
use PHPUnit\Framework\TestCase;

final class EInvoiceDesignXsltTest extends TestCase
{
    private function build(string $belgeTuru, ?string $xslt): array
    {
        $calc = (new InvoiceCalculationService())->calculate([['urun_hizmet_adi' => 'Hakediş', 'miktar' => '1', 'birim_fiyat' => '1000', 'iskonto_orani' => '0', 'kdv_orani' => '20', 'birim' => 'C62']]);
        $invoice = array_replace([
            'yon' => 'GIDEN', 'belge_turu' => $belgeTuru, 'fatura_profili' => $belgeTuru === 'EARSIV' ? 'EARSIVFATURA' : 'TICARIFATURA', 'fatura_tipi' => 'SATIS',
            'fatura_tarihi' => '2026-12-08', 'fatura_no' => 'ERA2026000000099', 'ettn' => '12345678-1234-4234-8234-123456789012',
            'alici_vkn_tckn' => '9876543210', 'alici_unvan' => 'Alıcı', 'alici_adres' => 'Adres', 'alici_il' => 'Hatay', 'alici_ilce' => 'Antakya', 'alici_ulke' => 'Türkiye',
            'alici_posta_kutusu' => 'urn:mail:pk', 'para_birimi' => 'TRY', 'doviz_kuru' => '1', 'islem_belirsiz' => null,
        ], $calc['header']);
        $seller = ['vkn_tckn' => '3360541355', 'unvan' => 'Satıcı', 'adres' => 'Adres', 'il' => 'Hatay', 'ilce' => 'İskenderun', 'ulke' => 'Türkiye'];
        $xml = (new UblGeneratorService())->generateInvoiceXml($invoice, $seller, $calc['lines'], $xslt);
        return [$xml, $invoice, $calc['lines']];
    }

    public function testDesignXsltIsEmbeddedAndInvoiceStaysValid(): void
    {
        foreach (['EARSIV', 'EFATURA'] as $tur) {
            $xslt = EInvoiceService::loadDesignXslt(1, $tur);
            self::assertNotNull($xslt, $tur . ' şablonu yüklenemedi.');
            [$xml, $invoice, $lines] = $this->build($tur, $xslt);
            (new InvoiceValidationService())->validateXml($xml, $invoice, $lines);
            self::assertStringContainsString('<cbc:DocumentType>XSLT</cbc:DocumentType>', $xml);
            self::assertStringContainsString('ERA2026000000099.xslt', $xml);
        }
    }

    public function testEmbeddedDesignRendersWithoutFillerRows(): void
    {
        foreach (['EARSIV', 'EFATURA'] as $tur) {
            [$xml] = $this->build($tur, EInvoiceService::loadDesignXslt(1, $tur));
            $html = EInvoiceService::renderUblXmlToHtml($xml);
            self::assertNotNull($html);
            preg_match_all('#<tr\s+class="lineTableTr"#', $html, $rows);
            self::assertSame(6, count($rows[0]), 'Başlık + en fazla 5 satır olmalı (eski şablon 21 satır üretiyordu).');
        }
    }

    public function testMissingDesignKeepsXmlWithoutXslt(): void
    {
        self::assertNull(EInvoiceService::loadDesignXslt(999999, 'EARSIV'));
        [$xml] = $this->build('EARSIV', null);
        self::assertStringNotContainsString('<cbc:DocumentType>XSLT</cbc:DocumentType>', $xml);
    }
}
