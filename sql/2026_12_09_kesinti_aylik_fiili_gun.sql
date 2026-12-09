-- Kesinti parametrelerine "Aylık (Fiili Çalışılan Gün) Kesinti" hesaplama tipi eklenir.
-- Personel kesintisinde girilen tutar günlük birim tutardır; bordroda kesintinin geçerlilik
-- aralığı ile dönemin kesişimindeki fiili çalışma günüyle çarpılır.

ALTER TABLE bordro_parametreleri MODIFY COLUMN hesaplama_tipi enum(
    'brut', 'net', 'kismi_muaf', 'oran_bazli', 'netten', 'brutten', 'sgk_matrahindan',
    'oran_bazli_vergi', 'oran_bazli_sgk', 'oran_bazli_net', 'gunluk_brut', 'gunluk_net',
    'gunluk_kismi_muaf', 'aylik_gun_brut', 'aylik_gun_net', 'gunluk_kesinti', 'aylik_gun_kesinti',
    'aylik_fiili_gun_net', 'elden_tutardan', 'aylik_fiili_gun_kesinti'
) NOT NULL DEFAULT 'net';

ALTER TABLE personel_kesintileri MODIFY COLUMN hesaplama_tipi enum(
    'sabit', 'oran_net', 'oran_brut', 'asgari_oran_net', 'aylik_gun_kesinti',
    'elden_tutardan', 'aylik_fiili_gun_kesinti'
) DEFAULT 'sabit';
