<?php

namespace App\Service;

use DomainException;

class IkBasvuruFormu
{
    private const BILGISAYAR = ['Yok', 'Başlangıç', 'Orta', 'İleri'];
    private const DIL = ['Zayıf', 'Orta', 'İyi', 'Çok iyi'];
    private const EHLIYET = ['Yok', 'B', 'C', 'D', 'E', 'A2', 'B ve C', 'B ve E'];

    public static function ehliyetler(): array
    {
        return self::EHLIYET;
    }

    public static function katalog(): array
    {
        $kolon = static fn(string $anahtar, string $etiket, string $tip = 'metin', int $maks = 200, array $secenekler = []): array => [
            'anahtar' => $anahtar, 'etiket' => $etiket, 'tip' => $tip, 'maxlen' => $maks, 'secenekler' => $secenekler,
        ];

        return [
            'kisisel' => ['baslik' => 'Diğer Kişisel Bilgiler', 'varsayilan_zorunlu' => true, 'ogeler' => [
                'dogum_tarihi' => ['etiket' => 'Doğum tarihi', 'tip' => 'tarih', 'kolon' => true],
                'dogum_yeri' => ['etiket' => 'Doğum yeri', 'tip' => 'metin', 'maxlen' => 100],
                'askerlik' => ['etiket' => 'Askerlik durumu', 'tip' => 'secim', 'secenekler' => ['Yapıldı', 'Muaf', 'Tecilli', 'Yapılmadı', 'Uygulanmaz']],
                'ehliyet' => ['etiket' => 'Ehliyet', 'tip' => 'secim', 'secenekler' => self::EHLIYET, 'kolon' => true],
                'medeni_durum' => ['etiket' => 'Medeni durum', 'tip' => 'secim', 'secenekler' => ['Bekâr', 'Evli', 'Dul / Boşanmış']],
                'adli_sicil' => ['etiket' => 'Adli sicil kaydı', 'tip' => 'secim', 'secenekler' => ['Yok', 'Var']],
                'meslek' => ['etiket' => 'Meslek', 'tip' => 'metin', 'maxlen' => 100],
                'seyahat_engeli' => ['etiket' => 'Seyahat engeli', 'tip' => 'secim', 'secenekler' => ['Yok', 'Var']],
                'sigara' => ['etiket' => 'Sigara kullanımı', 'tip' => 'secim', 'secenekler' => ['Kullanmıyorum', 'Kullanıyorum']],
            ]],
            'iletisim' => ['baslik' => 'İletişim Bilgileri', 'ogeler' => [
                'adres' => ['etiket' => 'Adres', 'tip' => 'uzun', 'maxlen' => 500],
            ]],
            'egitim' => ['baslik' => 'Eğitim Bilgileri', 'ogeler' => [
                'egitim_gecmisi' => ['etiket' => 'Eğitim geçmişi', 'tip' => 'tablo', 'satir' => 4, 'kolonlar' => [
                    $kolon('tarih', 'Mezuniyet tarihi', 'metin', 20),
                    $kolon('okul', 'Bölüm - Okul adı - Şehir'),
                ]],
            ]],
            'is' => ['baslik' => 'İş Tecrübesi', 'ogeler' => [
                'is_tecrubesi' => ['etiket' => 'İş tecrübesi', 'tip' => 'tablo', 'satir' => 5, 'kolonlar' => [
                    $kolon('tarih', 'İşe giriş - çıkış tarihleri', 'metin', 40),
                    $kolon('gorev', 'Görevi - Şirket - Şehir'),
                ]],
            ]],
            'kurs' => ['baslik' => 'Kurs ve Sertifika Bilgileri', 'ogeler' => [
                'kurslar' => ['etiket' => 'Kurs ve sertifikalar', 'tip' => 'tablo', 'satir' => 4, 'kolonlar' => [
                    $kolon('tarih', 'Kurs tarihi', 'metin', 20),
                    $kolon('kurs', 'Kurs adı - Kurs veren kurum'),
                ]],
            ]],
            'bilgisayar' => ['baslik' => 'Bilgisayar Bilgisi', 'ogeler' => [
                'ms_word' => ['etiket' => 'MS Word', 'tip' => 'secim', 'secenekler' => self::BILGISAYAR],
                'ms_excel' => ['etiket' => 'MS Excel', 'tip' => 'secim', 'secenekler' => self::BILGISAYAR],
                'ms_powerpoint' => ['etiket' => 'MS PowerPoint', 'tip' => 'secim', 'secenekler' => self::BILGISAYAR],
            ]],
            'dil' => ['baslik' => 'Yabancı Dil Bilgisi', 'ogeler' => [
                'yabanci_dil' => ['etiket' => 'Yabancı dil', 'tip' => 'tablo', 'satir' => 3, 'kolonlar' => [
                    $kolon('dil', 'Dil', 'metin', 50),
                    $kolon('okuma', 'Okuma', 'secim', 20, self::DIL),
                    $kolon('konusma', 'Konuşma', 'secim', 20, self::DIL),
                    $kolon('anlama', 'Anlama', 'secim', 20, self::DIL),
                ]],
            ]],
            'hobi' => ['baslik' => 'Hobiler ve İlgi Alanları', 'ogeler' => [
                'hobiler' => ['etiket' => 'Hobiler ve ilgi alanları', 'tip' => 'uzun', 'maxlen' => 500],
            ]],
            'referans' => ['baslik' => 'Referanslar', 'ogeler' => [
                'referanslar' => ['etiket' => 'Referanslar', 'tip' => 'tablo', 'satir' => 3, 'kolonlar' => [
                    $kolon('ad_soyad', 'Adı soyadı', 'metin', 100),
                    $kolon('unvan', 'Ünvanı / Şirketi', 'metin', 150),
                    $kolon('telefon', 'Telefon numarası', 'metin', 20),
                ]],
            ]],
        ];
    }

    public static function cozumle($json): array
    {
        $ham = json_decode((string) $json, true);
        $ham = is_array($ham) ? $ham : [];
        $harita = [];
        foreach (self::katalog() as $grup) {
            foreach (array_keys($grup['ogeler']) as $anahtar) {
                $aktif = isset($ham[$anahtar]) && is_array($ham[$anahtar]) && array_key_exists('a', $ham[$anahtar]) ? (bool) $ham[$anahtar]['a'] : true;
                $zorunlu = isset($ham[$anahtar]) && is_array($ham[$anahtar]) && array_key_exists('z', $ham[$anahtar]) ? (bool) $ham[$anahtar]['z'] : !empty($grup['varsayilan_zorunlu']);
                $harita[$anahtar] = ['aktif' => $aktif, 'zorunlu' => $aktif && $zorunlu];
            }
        }
        return $harita;
    }

    public static function temizle($girdi): string
    {
        $girdi = is_array($girdi) ? $girdi : json_decode((string) $girdi, true);
        $girdi = is_array($girdi) ? $girdi : [];
        $cikti = [];
        foreach (self::cozumle(json_encode($girdi)) as $anahtar => $durum) {
            $cikti[$anahtar] = ['a' => $durum['aktif'] ? 1 : 0, 'z' => $durum['zorunlu'] ? 1 : 0];
        }
        return json_encode($cikti);
    }

    public static function bolumler(array $cfg): array
    {
        $bolumler = [];
        foreach (self::katalog() as $grupAnahtar => $grup) {
            $ogeler = [];
            foreach ($grup['ogeler'] as $anahtar => $tanim) {
                if (empty($cfg[$anahtar]['aktif'])) {
                    continue;
                }
                $oge = [
                    'anahtar' => $anahtar,
                    'etiket' => $tanim['etiket'],
                    'tip' => $tanim['tip'],
                    'zorunlu' => !empty($cfg[$anahtar]['zorunlu']),
                    'ad' => !empty($tanim['kolon']) ? $anahtar : 'ek[' . $anahtar . ']',
                    'maxlen' => $tanim['maxlen'] ?? 150,
                    'secenekler' => $tanim['secenekler'] ?? [],
                ];
                if ($tanim['tip'] === 'tablo') {
                    $oge['satir'] = $tanim['satir'];
                    $oge['kolonlar'] = $tanim['kolonlar'];
                }
                $ogeler[] = $oge;
            }
            if ($ogeler) {
                $bolumler[] = ['anahtar' => $grupAnahtar, 'baslik' => $grup['baslik'], 'ogeler' => $ogeler];
            }
        }
        return $bolumler;
    }

    public static function topla(array $post, array $cfg): array
    {
        $ek = is_array($post['ek'] ?? null) ? $post['ek'] : [];
        $sonuc = [];
        $temiz = static fn($d, int $maks): string => trim(mb_substr(str_replace("\r", '', is_scalar($d) ? (string) $d : ''), 0, $maks, 'UTF-8'));

        foreach (self::katalog() as $grup) {
            foreach ($grup['ogeler'] as $anahtar => $tanim) {
                if (empty($cfg[$anahtar]['aktif']) || !empty($tanim['kolon'])) {
                    continue;
                }
                $zorunlu = !empty($cfg[$anahtar]['zorunlu']);

                if ($tanim['tip'] === 'tablo') {
                    $satirlar = [];
                    $gelen = is_array($ek[$anahtar] ?? null) ? array_values($ek[$anahtar]) : [];
                    foreach (array_slice($gelen, 0, $tanim['satir']) as $satir) {
                        if (!is_array($satir)) {
                            continue;
                        }
                        $kayit = [];
                        $dolu = false;
                        foreach ($tanim['kolonlar'] as $kolon) {
                            $deger = $temiz($satir[$kolon['anahtar']] ?? '', $kolon['maxlen']);
                            if ($deger !== '' && $kolon['tip'] === 'secim' && !in_array($deger, $kolon['secenekler'], true)) {
                                throw new DomainException($tanim['etiket'] . ' için listeden seçim yapın.', 422);
                            }
                            $kayit[$kolon['anahtar']] = $deger;
                            $dolu = $dolu || $deger !== '';
                        }
                        if ($dolu) {
                            $satirlar[] = $kayit;
                        }
                    }
                    if ($zorunlu && !$satirlar) {
                        throw new DomainException('"' . $tanim['etiket'] . '" bölümünü doldurun.', 422);
                    }
                    if ($satirlar) {
                        $sonuc[$anahtar] = $satirlar;
                    }
                    continue;
                }

                $deger = $temiz($ek[$anahtar] ?? '', $tanim['maxlen'] ?? 150);
                if ($deger === '' && $zorunlu) {
                    throw new DomainException('"' . $tanim['etiket'] . '" alanı zorunludur.', 422);
                }
                if ($deger !== '' && $tanim['tip'] === 'secim' && !in_array($deger, $tanim['secenekler'], true)) {
                    throw new DomainException('"' . $tanim['etiket'] . '" için listeden seçim yapın.', 422);
                }
                if ($deger !== '') {
                    $sonuc[$anahtar] = $deger;
                }
            }
        }
        return $sonuc;
    }

    public static function gosterim($json): array
    {
        $veri = json_decode((string) $json, true);
        if (!is_array($veri) || !$veri) {
            return [];
        }
        $bolumler = [];
        foreach (self::katalog() as $grup) {
            $alanlar = [];
            $tablolar = [];
            foreach ($grup['ogeler'] as $anahtar => $tanim) {
                if (!isset($veri[$anahtar]) || !empty($tanim['kolon'])) {
                    continue;
                }
                if ($tanim['tip'] === 'tablo' && is_array($veri[$anahtar])) {
                    $satirlar = [];
                    foreach ($veri[$anahtar] as $satir) {
                        $satirlar[] = array_map(static fn($k) => (string) ($satir[$k['anahtar']] ?? ''), $tanim['kolonlar']);
                    }
                    $tablolar[] = ['etiket' => $tanim['etiket'], 'kolonlar' => array_column($tanim['kolonlar'], 'etiket'), 'satirlar' => $satirlar];
                } elseif (is_scalar($veri[$anahtar]) && (string) $veri[$anahtar] !== '') {
                    $alanlar[] = ['etiket' => $tanim['etiket'], 'deger' => (string) $veri[$anahtar]];
                }
            }
            if ($alanlar || $tablolar) {
                $bolumler[] = ['baslik' => $grup['baslik'], 'alanlar' => $alanlar, 'tablolar' => $tablolar];
            }
        }
        return $bolumler;
    }
}
