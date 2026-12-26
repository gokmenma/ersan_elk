<?php

namespace App\Model;

use InvalidArgumentException;
use PDO;

class HakedisOtomatikMiktarModel extends Model
{
    protected $table = 'hakedis_kalem_kaynaklari';

    public const KAYNAKLAR = [
        'endeks_okuma' => 'Endeks okuma (sayaç durumu)',
        'yapilan_isler' => 'Kesme, açma ve mühürleme (iş emri sonucu)',
        'sayac_degisim' => 'Sayaç sökme takma (iş emri sonucu)',
        'kacak_kontrol' => 'Kaçak kontrol (tespit türü)',
    ];

    public const SECIM_MODLARI = [
        'secilenler' => 'Yalnızca seçilenler',
        'secilenler_haric' => 'Seçilenler hariç tümü',
    ];

    public function __construct()
    {
        parent::__construct($this->table);
    }

    public function hakedisBilgisi(int $hakedisId, int $firmaId): ?array
    {
        $stmt = $this->db->prepare("SELECT d.id, d.sozlesme_id, d.hakedis_no, d.durum, d.hakedis_tarihi_ay,
                   d.hakedis_tarihi_yil, d.is_yapilan_ayin_son_gunu, s.firma_id
            FROM hakedis_donemleri d
            INNER JOIN hakedis_sozlesmeler s ON s.id = d.sozlesme_id
            WHERE d.id = ? AND s.firma_id = ? AND d.silinme_tarihi IS NULL AND s.silinme_tarihi IS NULL");
        $stmt->execute([$hakedisId, $firmaId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function donemAraligi(array $hakedis): array
    {
        $baslangic = sprintf('%04d-%02d-01', (int) $hakedis['hakedis_tarihi_yil'], (int) $hakedis['hakedis_tarihi_ay']);
        $bitis = date('Y-m-t', strtotime($baslangic));
        $sonGun = substr((string) ($hakedis['is_yapilan_ayin_son_gunu'] ?? ''), 0, 10);
        if ($sonGun >= $baslangic && $sonGun <= $bitis) {
            $bitis = $sonGun;
        }

        return [$baslangic, $bitis];
    }

    public function sozlesmeKaynaklari(int $sozlesmeId): array
    {
        $stmt = $this->db->prepare("SELECT x.id, x.kalem_id, x.kaynak, x.secim_modu, x.degerler, x.oran, k.poz_no
            FROM hakedis_kalem_kaynaklari x
            INNER JOIN hakedis_kalemleri k ON k.id = x.kalem_id
            WHERE k.sozlesme_id = ? AND k.silinme_tarihi IS NULL AND x.silinme_tarihi IS NULL
            ORDER BY x.kalem_id, x.id");
        $stmt->execute([$sozlesmeId]);

        $sonuc = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $satir) {
            $satir['degerler'] = json_decode($satir['degerler'], true) ?: [];
            $satir['oran'] = (float) $satir['oran'];
            $sonuc[(int) $satir['kalem_id']][] = $satir;
        }

        return $sonuc;
    }

    public function kaynaklariKopyala(int $kaynakSozlesmeId, int $kaynakKalemId, int $yeniKalemId, int $firmaId): int
    {
        $stmt = $this->db->prepare("INSERT INTO hakedis_kalem_kaynaklari (kalem_id, kaynak, secim_modu, degerler, oran)
            SELECT ?, x.kaynak, x.secim_modu, x.degerler, x.oran
            FROM hakedis_kalem_kaynaklari x
            INNER JOIN hakedis_kalemleri k ON k.id = x.kalem_id
            INNER JOIN hakedis_sozlesmeler s ON s.id = k.sozlesme_id
            WHERE x.kalem_id = ? AND s.id = ? AND s.firma_id = ?
              AND x.silinme_tarihi IS NULL AND k.silinme_tarihi IS NULL AND s.silinme_tarihi IS NULL
            ORDER BY x.id");
        $stmt->execute([$yeniKalemId, $kaynakKalemId, $kaynakSozlesmeId, $firmaId]);

        return $stmt->rowCount();
    }

    public function sistemMiktarlari(array $hakedis): array
    {
        $kaynaklar = $this->sozlesmeKaynaklari((int) $hakedis['sozlesme_id']);
        [$baslangic, $bitis] = $this->donemAraligi($hakedis);
        $toplamlar = [];
        $sonuc = [];

        foreach ($kaynaklar as $kalemId => $satirlar) {
            $miktar = 0.0;
            foreach ($satirlar as $satir) {
                $kaynak = $satir['kaynak'];
                $toplamlar[$kaynak] = $toplamlar[$kaynak]
                    ?? $this->kaynakToplamlari($kaynak, (int) $hakedis['firma_id'], $baslangic, $bitis);
                foreach ($toplamlar[$kaynak] as $toplam) {
                    if ($this->eslesir($satir, $toplam['deger'])) {
                        $miktar += $toplam['adet'] * $satir['oran'] / 100;
                    }
                }
            }
            $sonuc[$kalemId] = round($miktar);
        }

        return $sonuc;
    }

    public function doldur(int $hakedisId, int $firmaId, ?int $sistemeDonKalemId = null): array
    {
        $hakedis = $this->hakedisBilgisi($hakedisId, $firmaId);
        if (!$hakedis) {
            throw new InvalidArgumentException('Hakediş bulunamadı.');
        }
        if ($hakedis['durum'] !== 'taslak') {
            throw new InvalidArgumentException('Miktarlar yalnızca taslak hakedişte güncellenebilir.');
        }

        $sistem = $this->sistemMiktarlari($hakedis);
        if ($sistemeDonKalemId !== null && !isset($sistem[$sistemeDonKalemId])) {
            throw new InvalidArgumentException('Bu kalem için veri kaynağı tanımlanmamış.');
        }

        $oncekiler = (new HakedisDonemModel())->oncekiMiktarlar((int) $hakedis['sozlesme_id'], (int) $hakedis['hakedis_no']);

        $stmt = $this->db->prepare("SELECT id, miktari FROM hakedis_kalemleri WHERE sozlesme_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$hakedis['sozlesme_id']]);
        $sozlesmeMiktarlari = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

        $mevcutStmt = $this->db->prepare("SELECT id, kalem_id, onceki_miktar, elle_duzenlendi
            FROM hakedis_miktarlari WHERE hakedis_donem_id = ? AND bolge_adi = 'Genel'");
        $guncelle = $this->db->prepare("UPDATE hakedis_miktarlari SET miktar = ?, otomatik_miktar = ?, elle_duzenlendi = 0 WHERE id = ?");
        $yalnizSistem = $this->db->prepare("UPDATE hakedis_miktarlari SET otomatik_miktar = ? WHERE id = ?");
        $ekle = $this->db->prepare("INSERT INTO hakedis_miktarlari
            (hakedis_donem_id, kalem_id, bolge_adi, miktar, onceki_miktar, otomatik_miktar, elle_duzenlendi)
            VALUES (?, ?, 'Genel', ?, 0, ?, 0)");

        $ozet = ['dolan' => 0, 'korunan' => 0, 'sinirlanan' => 0];

        $this->db->beginTransaction();
        try {
            $mevcutStmt->execute([$hakedisId]);
            $mevcutlar = [];
            foreach ($mevcutStmt->fetchAll(PDO::FETCH_ASSOC) as $satir) {
                $mevcutlar[(int) $satir['kalem_id']] = $satir;
            }

            foreach ($sozlesmeMiktarlari as $kalemId => $sozlesmeMiktari) {
                $kalemId = (int) $kalemId;
                if ($sistemeDonKalemId !== null && $kalemId !== $sistemeDonKalemId) {
                    continue;
                }
                $mevcut = $mevcutlar[$kalemId] ?? null;
                if (!isset($sistem[$kalemId])) {
                    if ($mevcut) {
                        $yalnizSistem->execute([null, $mevcut['id']]);
                    }
                    continue;
                }

                $sistemMiktari = $sistem[$kalemId];
                if ($mevcut && (int) $mevcut['elle_duzenlendi'] === 1 && $sistemeDonKalemId === null) {
                    $yalnizSistem->execute([$sistemMiktari, $mevcut['id']]);
                    $ozet['korunan']++;
                    continue;
                }

                $onceki = $mevcut && (float) $mevcut['onceki_miktar'] != 0
                    ? (float) $mevcut['onceki_miktar']
                    : ($oncekiler[$kalemId] ?? 0);
                $miktar = $sistemMiktari;
                if ((float) $sozlesmeMiktari > 0) {
                    $kalan = max(0, (float) $sozlesmeMiktari - $onceki);
                    if ($miktar > $kalan) {
                        $miktar = $kalan;
                        $ozet['sinirlanan']++;
                    }
                }

                if ($mevcut) {
                    $guncelle->execute([$miktar, $sistemMiktari, $mevcut['id']]);
                } else {
                    $ekle->execute([$hakedisId, $kalemId, $miktar, $sistemMiktari]);
                }
                $ozet['dolan']++;
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $ozet;
    }

    public function elleKaydet(int $hakedisId, int $firmaId, int $kalemId, ?float $miktar, ?float $oncekiMiktar, string $bolge): void
    {
        $hakedis = $this->hakedisBilgisi($hakedisId, $firmaId);
        if (!$hakedis || !$this->kalemSozlesmede($kalemId, (int) $hakedis['sozlesme_id'])) {
            throw new InvalidArgumentException('Hakediş veya kalem bulunamadı.');
        }
        if ($hakedis['durum'] !== 'taslak') {
            throw new InvalidArgumentException('Miktarlar yalnızca taslak hakedişte değiştirilebilir.');
        }
        if ($oncekiMiktar !== null && (int) $hakedis['hakedis_no'] > 1) {
            throw new InvalidArgumentException('Önceki miktarlar önceki hakedişlerden hesaplanır ve değiştirilemez.');
        }

        $stmt = $this->db->prepare("SELECT id, miktar, onceki_miktar, elle_duzenlendi FROM hakedis_miktarlari
            WHERE hakedis_donem_id = ? AND kalem_id = ? AND bolge_adi = ?");
        $stmt->execute([$hakedisId, $kalemId, $bolge]);
        $satir = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($satir) {
            $this->db->prepare("UPDATE hakedis_miktarlari SET miktar = ?, onceki_miktar = ?, elle_duzenlendi = ? WHERE id = ?")
                ->execute([
                    $miktar ?? $satir['miktar'],
                    $oncekiMiktar ?? $satir['onceki_miktar'],
                    $miktar !== null ? 1 : (int) $satir['elle_duzenlendi'],
                    $satir['id'],
                ]);
            return;
        }

        $this->db->prepare("INSERT INTO hakedis_miktarlari
            (hakedis_donem_id, kalem_id, bolge_adi, miktar, onceki_miktar, elle_duzenlendi) VALUES (?, ?, ?, ?, ?, ?)")
            ->execute([$hakedisId, $kalemId, $bolge, $miktar ?? 0, $oncekiMiktar ?? 0, $miktar !== null ? 1 : 0]);
    }

    public function kalemBilgisi(int $kalemId, int $firmaId): ?array
    {
        $stmt = $this->db->prepare("SELECT k.id, k.sozlesme_id, k.poz_no, k.kalem_adi
            FROM hakedis_kalemleri k
            INNER JOIN hakedis_sozlesmeler s ON s.id = k.sozlesme_id
            WHERE k.id = ? AND s.firma_id = ? AND k.silinme_tarihi IS NULL AND s.silinme_tarihi IS NULL");
        $stmt->execute([$kalemId, $firmaId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function kaydet(int $kalemId, int $firmaId, array $satirlar): array
    {
        $kalem = $this->kalemBilgisi($kalemId, $firmaId);
        if (!$kalem) {
            throw new InvalidArgumentException('Kalem bulunamadı.');
        }

        $temiz = [];
        foreach ($satirlar as $satir) {
            $kaynak = (string) ($satir['kaynak'] ?? '');
            $mod = (string) ($satir['secim_modu'] ?? '');
            $oran = round((float) ($satir['oran'] ?? 0), 2);
            $degerler = array_values(array_unique(array_filter(
                array_map(static fn($d) => trim((string) $d), (array) ($satir['degerler'] ?? [])),
                static fn($d) => $d !== ''
            )));

            if (!isset(self::KAYNAKLAR[$kaynak], self::SECIM_MODLARI[$mod])) {
                throw new InvalidArgumentException('Veri kaynağı veya seçim şekli geçersiz.');
            }
            if ($oran <= 0 || $oran > 100) {
                throw new InvalidArgumentException('Oran 0 ile 100 arasında olmalıdır.');
            }
            if ($mod === 'secilenler' && !$degerler) {
                throw new InvalidArgumentException('"Yalnızca seçilenler" için en az bir değer seçilmelidir.');
            }
            $temiz[] = [$kaynak, $mod, json_encode($degerler, JSON_UNESCAPED_UNICODE), $oran];
        }

        $this->db->beginTransaction();
        try {
            $this->db->prepare("UPDATE hakedis_kalem_kaynaklari SET silinme_tarihi = NOW() WHERE kalem_id = ? AND silinme_tarihi IS NULL")
                ->execute([$kalemId]);
            $ekle = $this->db->prepare("INSERT INTO hakedis_kalem_kaynaklari (kalem_id, kaynak, secim_modu, degerler, oran) VALUES (?, ?, ?, ?, ?)");
            foreach ($temiz as $satir) {
                $ekle->execute(array_merge([$kalemId], $satir));
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return $this->cakismalar((int) $kalem['sozlesme_id'], $firmaId);
    }

    public function cakismalar(int $sozlesmeId, int $firmaId): array
    {
        $kaynaklar = $this->sozlesmeKaynaklari($sozlesmeId);
        $degerler = $this->degerListeleri($firmaId);
        $uyarilar = [];

        foreach ($degerler as $kaynak => $liste) {
            foreach ($liste as $deger) {
                $toplamOran = 0;
                $pozlar = [];
                foreach ($kaynaklar as $satirlar) {
                    foreach ($satirlar as $satir) {
                        if ($satir['kaynak'] === $kaynak && $this->eslesir($satir, $deger)) {
                            $toplamOran += $satir['oran'];
                            $pozlar[] = $satir['poz_no'];
                        }
                    }
                }
                if ($toplamOran > 100) {
                    $uyarilar[] = $deger . ' (' . implode(', ', $pozlar) . ')';
                }
            }
        }

        return $uyarilar;
    }

    public function degerListeleri(int $firmaId): array
    {
        $baslangic = date('Y-m-d', strtotime('-24 months'));
        $bitis = date('Y-m-d', strtotime('+1 year'));
        $listeler = [];

        foreach (array_keys(self::KAYNAKLAR) as $kaynak) {
            $degerler = [];
            foreach ($this->kaynakToplamlari($kaynak, $firmaId, $baslangic, $bitis) as $satir) {
                $degerler[$this->normalize($satir['deger'])] = trim($satir['deger']);
            }
            $listeler[$kaynak] = $degerler;
        }

        $stmt = $this->db->prepare("SELECT DISTINCT is_emri_sonucu, rapor_sekmesi FROM tanimlamalar
            WHERE grup = 'is_turu' AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$firmaId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $tanim) {
            $deger = trim((string) $tanim['is_emri_sonucu']);
            if ($deger === '' || $deger === '0') {
                continue;
            }
            $kaynak = $tanim['rapor_sekmesi'] === 'sokme_takma' ? 'sayac_degisim' : 'yapilan_isler';
            $listeler[$kaynak] += [$this->normalize($deger) => $deger];
        }

        foreach ($listeler as $kaynak => $degerler) {
            $degerler = array_values(array_filter($degerler, static fn($d) => $d !== ''));
            sort($degerler, SORT_LOCALE_STRING);
            $listeler[$kaynak] = $degerler;
        }

        return $listeler;
    }

    private function kaynakToplamlari(string $kaynak, int $firmaId, string $baslangic, string $bitis): array
    {
        $sorgular = [
            'endeks_okuma' => "SELECT TRIM(sayac_durum) AS deger, SUM(okunan_abone_sayisi) AS adet FROM endeks_okuma
                WHERE firma_id = ? AND silinme_tarihi IS NULL AND tarih >= ? AND tarih < DATE_ADD(?, INTERVAL 1 DAY)
                GROUP BY TRIM(sayac_durum)",
            'yapilan_isler' => "SELECT TRIM(is_emri_sonucu) AS deger, SUM(sonuclanmis) AS adet FROM yapilan_isler
                WHERE firma_id = ? AND silinme_tarihi IS NULL AND tarih >= ? AND tarih < DATE_ADD(?, INTERVAL 1 DAY)
                GROUP BY TRIM(is_emri_sonucu)",
            'sayac_degisim' => "SELECT TRIM(isemri_sonucu) AS deger, SUM(is_sayisi) AS adet FROM sayac_degisim
                WHERE firma_id = ? AND silinme_tarihi IS NULL AND tarih >= ? AND tarih < DATE_ADD(?, INTERVAL 1 DAY)
                GROUP BY TRIM(isemri_sonucu)",
            'kacak_kontrol' => "SELECT TRIM(tur) AS deger, SUM(sayi) AS adet FROM kacak_kontrol
                WHERE firma_id = ? AND " . KacakKontrolModel::hakedisKosulu() . " AND tarih >= ? AND tarih < DATE_ADD(?, INTERVAL 1 DAY)
                GROUP BY TRIM(tur)",
        ];

        $stmt = $this->db->prepare($sorgular[$kaynak]);
        $stmt->execute([$firmaId, $baslangic, $bitis]);

        return array_map(static fn($s) => ['deger' => (string) $s['deger'], 'adet' => (float) $s['adet']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    private function eslesir(array $satir, string $deger): bool
    {
        $secili = in_array($this->normalize($deger), array_map([$this, 'normalize'], $satir['degerler']), true);

        return $satir['secim_modu'] === 'secilenler' ? $secili : !$secili;
    }

    private function normalize(string $deger): string
    {
        $deger = preg_replace('/\s+/u', ' ', trim($deger));

        return mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $deger), 'UTF-8');
    }

    private function kalemSozlesmede(int $kalemId, int $sozlesmeId): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM hakedis_kalemleri WHERE id = ? AND sozlesme_id = ?");
        $stmt->execute([$kalemId, $sozlesmeId]);

        return (bool) $stmt->fetchColumn();
    }
}
