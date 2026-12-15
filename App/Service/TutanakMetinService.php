<?php

namespace App\Service;

use App\Model\FirmaModel;
use App\Model\PersonelTutanakModel;

class TutanakMetinService
{
    private static function h($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    private static function tarih($v): string
    {
        return $v ? date('d.m.Y', strtotime((string) $v)) : '…. / ….. / ……';
    }

    private static function saat($v): string
    {
        return $v ? substr((string) $v, 0, 5) : '………';
    }

    private static function bos($v): string
    {
        return trim((string) $v) !== '' ? self::h($v) : '………………………………';
    }

    public static function firmaBilgi(): array
    {
        $firma = (new FirmaModel())->getFirma((int) ($_SESSION['firma_id'] ?? 0));
        $firma = is_array($firma) ? $firma : (array) $firma;
        $unvan = (string) ($firma['firma_unvan'] ?? $firma['firma_adi'] ?? $_SESSION['firma_adi'] ?? '');
        return ['unvan' => $unvan, 'adres' => (string) ($firma['adres'] ?? '')];
    }

    private static function kv(array $satirlar): string
    {
        $html = '<table style="border-collapse:collapse;margin:4px 0 8px;">';
        foreach ($satirlar as $etiket => $deger) {
            $html .= '<tr><td style="padding:2px 10px 2px 0;white-space:nowrap;width:150px;">' . self::h($etiket) . '</td><td style="padding:2px 0;">: ' . $deger . '</td></tr>';
        }
        return $html . '</table>';
    }

    private static function kimlik(string $ad, string $tc, string $gorev, bool $imza): string
    {
        $satir = ['Adı ve Soyadı' => self::bos($ad), 'T.C. Kimlik No' => self::bos($tc), 'Görevi / Pozisyonu' => self::bos($gorev)];
        if ($imza) {
            $satir['İmza'] = '';
        }
        return self::kv($satir);
    }

    private static function imzaSatiri(array $kutular): string
    {
        $html = '<table style="width:100%;border-collapse:collapse;margin-top:8px;"><tr>';
        foreach ($kutular as $kutu) {
            $html .= '<td style="vertical-align:top;padding-right:16px;height:110px;">' . $kutu . '</td>';
        }
        return $html . '</tr></table>';
    }

    private static function yetkili(string $baslik, ?string $ad, ?string $unvan): string
    {
        return '<strong>' . self::h($baslik) . '</strong>' . self::kv(['Adı Soyadı' => self::bos($ad), 'Unvanı' => self::bos($unvan), 'İmza' => '']);
    }

    private static function tanik(string $baslik, ?string $ad, ?string $tc, ?string $gorev): string
    {
        return '<strong>' . self::h($baslik) . '</strong>' . self::kv(['Adı Soyadı' => self::bos($ad), 'T.C. Kimlik No' => self::bos($tc), 'Görevi' => self::bos($gorev), 'İmza' => '']);
    }

    private static function baslik(string $metin): string
    {
        return '<h3 style="text-align:center;text-transform:uppercase;margin:6px 0 12px;">' . self::h($metin) . '</h3>';
    }

    private static function alt(string $metin): string
    {
        return '<p style="margin:12px 0 4px;"><strong>' . self::h(mb_strtoupper($metin, 'UTF-8')) . '</strong></p>';
    }

    public static function govde(object $t, ?object $personel, array $firma, ?object $ust = null): string
    {
        $ad = (string) ($personel->adi_soyadi ?? $t->personel_adi ?? '');
        $tc = (string) ($personel->tc_kimlik_no ?? '');
        $gorev = (string) ($personel->gorev ?? '');
        $unvan = $firma['unvan'] ?? '';
        $olay = nl2br(self::bos($t->olay_aciklamasi));
        $p = static fn(string $m): string => '<p style="text-align:justify;margin:0 0 10px;">' . $m . '</p>';
        $h = fn($v) => self::h($v);
        $t_ = fn($v) => self::h(self::tarih($v));
        $s_ = fn($v) => self::h(self::saat($v));

        switch ($t->tutanak_turu) {
            case 'olay_tespit':
                $o = self::baslik('İşyeri Olay / Durum Tespit Tutanağı');
                $o .= self::kv([
                    'Düzenlendiği Yer' => $h($t->duzenleme_yeri ?: $unvan),
                    'Düzenleme Tarihi ve Saati' => $t_($t->duzenleme_tarihi) . ' – Saat: ' . $s_($t->duzenleme_saati),
                ]);
                $o .= self::alt('Hakkında tutanak düzenlenen çalışanın:') . self::kimlik($ad, $tc, $gorev, true);
                $o .= self::alt('Olayın ve tespitin konusu');
                $o .= $p('Yukarıda kimlik bilgileri yer alan personelin, ' . $h($unvan) . ' işyerinde, ' . $t_($t->olay_tarihi) . ' tarihinde, saat: ' . $s_($t->olay_saati) . ' sularında; ' . $olay . ' şeklinde gerçekleşen fiili bizzat işlediği/sergilediği tespit edilmiştir.');
                if (trim((string) $t->zarar_etki) !== '') {
                    $o .= $p('Meydana gelen bu durum neticesinde ' . nl2br($h($t->zarar_etki)) . '.');
                }
                $o .= $p('İşbu tutanak, hadisenin vuku bulduğu anda ve yerinde, aşağıda imzası bulunan tutanak düzenleyicileri ve olaya şahit olan tanıklar huzurunda tanzim edilerek müştereken imza altına alınmıştır. ' . $t_($t->duzenleme_tarihi));
                $o .= self::alt('Tutanağı düzenleyenler:');
                $o .= self::imzaSatiri([self::yetkili('Birim Amiri / Yetkili', $t->duzenleyen_ad, $t->duzenleyen_unvan), self::yetkili('Departman Sorumlusu', $t->sorumlu_ad, $t->sorumlu_unvan)]);
                $o .= self::alt('Olay tanıkları:');
                $o .= self::imzaSatiri([self::tanik('Tanık 1', $t->tanik1_ad, $t->tanik1_tc, $t->tanik1_gorev), self::tanik('Tanık 2', $t->tanik2_ad, $t->tanik2_tc, $t->tanik2_gorev)]);
                if (!empty($t->imza_imtina)) {
                    $o .= $p('<strong>ŞERH:</strong> Yukarıda kimlik bilgileri bulunan personele işbu tutanak okunmuş, ancak çalışan tutanağı imzalamaktan imtina etmiştir.');
                    $o .= $p('Tarih / Saat: ' . $t_($t->duzenleme_tarihi) . ' – Saat: ' . $s_($t->duzenleme_saati));
                    $o .= self::imzaSatiri(['İmza 1 (Yetkili):', 'İmza 2 (Tanık):']);
                }
                return $o;

            case 'savunma_istemi':
                $o = self::baslik('Yazılı Savunmaya Davet ve İhtar Yazısı');
                $o .= self::kv([
                    'İŞVEREN' => $h($unvan), 'ADRES' => self::bos($firma['adres'] ?? ''), 'MUHATAP ÇALIŞAN' => $h($ad),
                    'T.C. KİMLİK NO' => self::bos($tc), 'GÖREVİ' => self::bos($gorev), 'TEBLİĞ TARİHİ' => $t_($t->teblig_tarihi), 'KONU' => 'Savunma İstemi',
                ]);
                $o .= $p('İşyerimizde sürdürmekte olduğunuz göreviniz kapsamında; ' . $t_($t->olay_tarihi) . ' tarihinde, saat ' . $s_($t->olay_saati) . ' sularında ' . $olay . ' şeklinde gerçekleşen fiiliniz' . ($ust ? ' (' . $t_($ust->duzenleme_tarihi) . ' tarihli tutanak)' : '') . ' tespit edilmiştir.');
                $o .= $p('Söz konusu fiil ve davranışınız, aramızdaki iş sözleşmesi hükümleri, işyeri iç yönetmeliği/disiplin talimatları ve 4857 sayılı İş Kanunu\'nun ilgili maddeleri kapsamında iş akdi ve işyeri düzeni ihlali niteliğindedir.');
                $o .= $p('Bu kapsamda, bahse konu eyleminize ve olay hakkındaki iddialara ilişkin olarak, 4857 sayılı İş Kanunu\'nun 19. maddesi gereğince yazılı savunmanızı hazırlayarak, işbu yazının tarafınıza tebliğ edildiği tarihten itibaren ' . (int) $t->savunma_suresi_gun . ' iş günü içinde (' . $t_($t->savunma_son_tarihi) . ' tarihi mesai bitimine kadar) ilgili Departmana / Şirket Yetkilisine teslim etmeniz gerekmektedir.');
                $o .= $p('Belirtilen yasal ve makul süre içerisinde yazılı savunmanızı sunmamanız veya savunma vermekten kaçınmanız halinde, savunma hakkınızdan feragat etmiş sayılacağınız, dosyanızdaki mevcut bilgi, tutanak ve deliller doğrultusunda hakkınızda gerekli disiplin, idari ve hukuki işlemlerin tesis edileceği ihtaren ve tebligatla bildirilir.');
                $o .= '<p style="text-align:right;margin:10px 0;"><strong>İŞVEREN / İŞVEREN VEKİLİ</strong><br>' . $h($unvan) . '<br>Kaşe / İmza<br>' . $h($t->duzenleyen_ad) . '<br>' . $h($t->duzenleyen_unvan) . '</p>';
                $o .= self::alt('Tebliğ ve tebellüğ şerhi');
                $o .= $p('İşbu "Yazılı Savunmaya Davet ve İhtar Yazısı"nı elden, eksiksiz ve tebliğ tarihi itibarıyla teslim aldım.');
                $o .= self::kv(['TEBELLÜĞ EDEN (ÇALIŞAN)' => '', 'Adı Soyadı' => $h($ad), 'İmza' => '', 'Tarih' => $t_($t->teblig_tarihi), 'Saat' => $s_($t->teblig_saati)]);
                return $o;

            case 'tebellug_imtina':
                $o = self::baslik('Tebellüğden İmtina Tutanağı');
                $o .= self::alt('Hakkında tutanak düzenlenen çalışanın:') . self::kimlik($ad, $tc, $gorev, false);
                $o .= $p('Yukarıda kimlik bilgileri yer alan personele, hakkındaki iddiaları içeren savunma talep yazısı ' . $t_($t->teblig_tarihi) . ' tarihinde, saat ' . $s_($t->teblig_saati) . '\'de bizzat okunarak elden tebliğ edilmek istenmiş; ancak çalışan evrakı teslim almaktan ve tebellüğ şerhini imzalamaktan imtina etmiştir. İşbu imtina hali tanıklar huzurunda tutanak altına alınmıştır.');
                if ($ust) {
                    $o .= $p('İlgili evrak: ' . $h($ust->konu) . ' (' . $t_($ust->duzenleme_tarihi) . ')');
                }
                $o .= self::imzaSatiri([self::yetkili('Tebliğ Eden Yetkili', $t->duzenleyen_ad, $t->duzenleyen_unvan)]);
                $o .= self::imzaSatiri([self::tanik('Tanık 1', $t->tanik1_ad, $t->tanik1_tc, $t->tanik1_gorev), self::tanik('Tanık 2', $t->tanik2_ad, $t->tanik2_tc, $t->tanik2_gorev)]);
                return $o;

            default:
                $o = self::baslik('Savunma Vermekten İmtina Tutanağı');
                $o .= self::kv(['Düzenleme Tarihi' => $t_($t->duzenleme_tarihi), 'Düzenleme Saati' => $s_($t->duzenleme_saati)]);
                $o .= self::alt('Hakkında tutanak düzenlenen çalışanın:') . self::kimlik($ad, $tc, $gorev, false);
                $o .= self::alt('Tespit ve imtina beyanı');
                $o .= $p('Şirketimiz personeli olan ' . $h($ad) . '\'a, ' . $t_($ust->duzenleme_tarihi ?? $t->olay_tarihi) . ' tarihli Olay Tespit Tutanağı\'na konu eylemleri nedeniyle savunmasını hazırlayıp sunması amacıyla düzenlenen Savunmaya Davet Yazısı ' . $t_($t->teblig_tarihi) . ' tarihinde tebliğ edilmiş / imtina tutanağı ile bildirimi yapılmış ve kendisine savunmasını sunması için ' . (int) $t->savunma_suresi_gun . ' iş günü yasal ve makul süre tanınmıştır.');
                $o .= $p('Tanınan yasal sürenin ' . $t_($t->savunma_son_tarihi) . ' tarihi mesai bitimi itibarıyla sona ermiş olmasına rağmen; ilgili personelin süresi içerisinde herhangi bir yazılı savunma vermediği, savunma sunmaktan imtina ettiği ve savunma hakkını kullanmadığı işbu tutanak ile müştereken imza altına alınarak tespit edilmiştir.');
                if (trim((string) $t->olay_aciklamasi) !== '') {
                    $o .= $p(nl2br($h($t->olay_aciklamasi)));
                }
                $o .= self::imzaSatiri([self::yetkili('Yetkili / Birim Amiri', $t->duzenleyen_ad, $t->duzenleyen_unvan), self::yetkili('Departman Sorumlusu', $t->sorumlu_ad, $t->sorumlu_unvan), self::tanik('Tanık', $t->tanik1_ad, $t->tanik1_tc, $t->tanik1_gorev)]);
                return $o;
        }
    }
}
