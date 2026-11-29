<?php

namespace App\Model;

use Exception;
use PDO;

/**
 * Aparat ana defteri. `aparat_hareket` gerçeğin kaynağıdır; `aparat_stok`
 * yalnızca hızlı okuma içindir ve her hareketle aynı transaction'da güncellenir.
 */
class AparatHareketModel extends Model
{
    protected $table = 'aparat_hareket';

    const HAVUZ_EKIP = 'ekip';
    const HAVUZ_DEPO = 'depo';
    const HAVUZ_SAHA = 'saha';
    const HAVUZ_HURDA = 'hurda';
    const HAVUZ_KAYIP = 'kayip';
    const HAVUZ_PERSONEL = 'personel';

    const HAVUZLAR = [
        self::HAVUZ_DEPO => 'Depo',
        self::HAVUZ_EKIP => 'Ekip',
        self::HAVUZ_PERSONEL => 'Personel',
        self::HAVUZ_SAHA => 'Sahada Takılı',
        self::HAVUZ_HURDA => 'Hurda',
        self::HAVUZ_KAYIP => 'Kayıp',
    ];

    const HAREKET_TIPLERI = [
        'kesme' => 'Kesme',
        'acma' => 'Açma',
        'transfer' => 'Transfer',
        'depo_giris' => 'Depo Girişi',
        'depo_cikis' => 'Depodan Ekibe Çıkış',
        'depo_iade' => 'Depoya İade',
        'hurda' => 'Hurda',
        'kayip' => 'Kayıp',
        'sayim_duzeltme' => 'Sayım Düzeltmesi',
        'acilis' => 'Açılış Stoğu',
    ];

    /**
     * Stoğun eksiye düşmesi engellenmez (saha kilitlenmesin), fakat düşen her
     * havuz bu listede raporlanır ve kayıt işaretlenir.
     */
    const NEGATIF_IZLENEN_HAVUZLAR = [self::HAVUZ_EKIP, self::HAVUZ_PERSONEL, self::HAVUZ_DEPO, self::HAVUZ_SAHA];

    public function __construct()
    {
        parent::__construct($this->table);
    }

    private function firmaId(): int
    {
        return (int) ($_SESSION['firma_id'] ?? 0);
    }

    /**
     * Bir olayın tüm havuz etkilerini tek transaction'da defterle ve bakiyeye işler.
     *
     * @param array $satirlar [['sahip_tipi','sahip_id','aparat_tip_id','adet'(işaretli)], ...]
     * @param array $ortak    hareket_tipi, ekip_id, personel_id, referans_tipi,
     *                        referans_id, aciklama, kaydeden_id, tarih
     * @return array ['hareket_ids' => int[], 'negatif' => bool, 'negatif_detay' => array]
     */
    public function uygula(array $satirlar, array $ortak): array
    {
        if (empty($satirlar)) {
            throw new Exception('İşlenecek hareket satırı bulunmuyor.');
        }

        $firmaId = (int) ($ortak['firma_id'] ?? $this->firmaId());
        if ($firmaId <= 0) {
            throw new Exception('Firma bilgisi bulunamadı.');
        }

        $kendiTransaction = !$this->db->inTransaction();
        if ($kendiTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $hareketStmt = $this->db->prepare("INSERT INTO {$this->table}
                (firma_id, aparat_tip_id, hareket_tipi, sahip_tipi, sahip_id, adet, birim_ceza, ceza_tutari,
                 ekip_id, personel_id, referans_tipi, referans_id, aciklama, tarih, kaydeden_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

            $stokStmt = $this->db->prepare("INSERT INTO aparat_stok
                (firma_id, sahip_tipi, sahip_id, aparat_tip_id, adet)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE adet = adet + VALUES(adet)");

            $bakiyeStmt = $this->db->prepare("SELECT adet FROM aparat_stok
                WHERE firma_id = ? AND sahip_tipi = ? AND sahip_id = ? AND aparat_tip_id = ?");

            $hareketIds = [];
            $negatifDetay = [];
            $sahipCozucu = empty($ortak['sahip_sabit']) ? new AparatStokModel() : null;
            $sahipTarihi = (string) ($ortak['tarih'] ?? date('Y-m-d'));

            foreach ($satirlar as $satir) {
                $sahipTipi = (string) $satir['sahip_tipi'];
                $sahipId = (int) ($satir['sahip_id'] ?? 0);

                if ($sahipCozucu && $sahipTipi === self::HAVUZ_EKIP && $sahipId > 0) {
                    $cozum = $sahipCozucu->stokSahibiCoz($firmaId, $sahipId, $sahipTarihi);
                    $sahipTipi = $cozum['sahip_tipi'];
                    $sahipId = (int) $cozum['sahip_id'];
                }
                $tipId = (int) $satir['aparat_tip_id'];
                $adet = (int) $satir['adet'];

                if (!isset(self::HAVUZLAR[$sahipTipi])) {
                    throw new Exception('Geçersiz stok havuzu: ' . $sahipTipi);
                }
                if ($tipId <= 0) {
                    throw new Exception('Geçersiz aparat tipi.');
                }
                if ($adet === 0) {
                    continue;
                }

                $hareketStmt->execute([
                    $firmaId,
                    $tipId,
                    $ortak['hareket_tipi'],
                    $sahipTipi,
                    $sahipId,
                    $adet,
                    $ortak['birim_ceza'] ?? null,
                    $ortak['ceza_tutari'] ?? null,
                    $ortak['ekip_id'] ?? null,
                    $ortak['personel_id'] ?? null,
                    $ortak['referans_tipi'] ?? null,
                    $ortak['referans_id'] ?? null,
                    $ortak['aciklama'] ?? null,
                    $ortak['tarih'] ?? date('Y-m-d H:i:s'),
                    $ortak['kaydeden_id'] ?? null,
                ]);
                $hareketIds[] = (int) $this->db->lastInsertId();

                $stokStmt->execute([$firmaId, $sahipTipi, $sahipId, $tipId, $adet]);

                $bakiyeStmt->execute([$firmaId, $sahipTipi, $sahipId, $tipId]);
                $yeniBakiye = (int) $bakiyeStmt->fetchColumn();

                if ($yeniBakiye < 0 && in_array($sahipTipi, self::NEGATIF_IZLENEN_HAVUZLAR, true)) {
                    $negatifDetay[] = [
                        'sahip_tipi' => $sahipTipi,
                        'sahip_id' => $sahipId,
                        'aparat_tip_id' => $tipId,
                        'bakiye' => $yeniBakiye,
                    ];
                }
            }

            if ($kendiTransaction) {
                $this->db->commit();
            }

            return [
                'hareket_ids' => $hareketIds,
                'negatif' => !empty($negatifDetay),
                'negatif_detay' => $negatifDetay,
            ];
        } catch (Exception $e) {
            if ($kendiTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Aynı olaya ait hareket satırlarını tek grup kimliği altında toplar.
     * Grup kimliği, gruptaki ilk hareketin id'sidir.
     */
    public function grupKimligiAta(array $hareketIds): int
    {
        $hareketIds = array_values(array_filter(array_map('intval', $hareketIds)));
        if (empty($hareketIds)) {
            return 0;
        }

        $grupId = min($hareketIds);
        $placeholders = implode(',', array_fill(0, count($hareketIds), '?'));

        $stmt = $this->db->prepare("UPDATE {$this->table} SET referans_id = ?
            WHERE id IN ($placeholders) AND firma_id = ?");
        $stmt->execute(array_merge([$grupId], $hareketIds, [$this->firmaId()]));

        return $grupId;
    }

    /**
     * Bir hareket satırının ait olduğu grubun tüm satırlarını getirir.
     */
    public function grubuGetir(int $hareketId): array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = ? AND firma_id = ?");
        $stmt->execute([$hareketId, $this->firmaId()]);
        $hareket = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$hareket) {
            return [];
        }

        // Grup kimliği atanmamış eski kayıtlar tek satır olarak ele alınır
        if (empty($hareket['referans_id'])) {
            return [$hareket];
        }

        $stmt = $this->db->prepare("SELECT * FROM {$this->table}
            WHERE firma_id = ? AND referans_tipi = ? AND referans_id = ?
            ORDER BY id ASC");
        $stmt->execute([$this->firmaId(), $hareket['referans_tipi'], (int) $hareket['referans_id']]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function referansHareketleri(string $referansTipi, int $referansId): array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table}
            WHERE firma_id = ? AND referans_tipi = ? AND referans_id = ? AND iptal_mi = 0
              AND (aciklama IS NULL OR aciklama NOT LIKE 'İptal: %')
            ORDER BY id ASC");
        $stmt->execute([$this->firmaId(), $referansTipi, $referansId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Verilen hareket satırlarını ters kayıtla geri alır; orijinal satırlar silinmez,
     * iptal işareti alır ve ters hareketin id'siyle ilişkilendirilir.
     */
    public function hareketleriTersle(array $hareketler, array $ortak): array
    {
        if (empty($hareketler)) {
            throw new Exception('Geri alınacak hareket bulunamadı.');
        }

        $satirlar = [];
        foreach ($hareketler as $h) {
            $satirlar[] = [
                'sahip_tipi' => $h['sahip_tipi'],
                'sahip_id' => (int) $h['sahip_id'],
                'aparat_tip_id' => (int) $h['aparat_tip_id'],
                'adet' => -1 * (int) $h['adet'],
            ];
        }

        $sonuc = $this->uygula($satirlar, array_merge([
            'hareket_tipi' => $hareketler[0]['hareket_tipi'],
            'ekip_id' => $hareketler[0]['ekip_id'],
            'referans_tipi' => $hareketler[0]['referans_tipi'],
            'referans_id' => null,
        ], $ortak));

        $tersGrupId = $this->grupKimligiAta($sonuc['hareket_ids']);

        $ids = array_map(static fn($h) => (int) $h['id'], $hareketler);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $isaretle = $this->db->prepare("UPDATE {$this->table}
            SET iptal_mi = 1, ters_hareket_id = ?
            WHERE id IN ($placeholders) AND firma_id = ? AND iptal_mi = 0");
        $isaretle->execute(array_merge([$tersGrupId], $ids, [$this->firmaId()]));

        return $sonuc;
    }

    /**
     * İptal edilen kaydın hareketlerini ters işaretle yeniden yazar; iz silinmez.
     */
    public function tersle(string $referansTipi, int $referansId, array $ortak): array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table}
            WHERE firma_id = ? AND referans_tipi = ? AND referans_id = ? AND iptal_mi = 0");
        $stmt->execute([$this->firmaId(), $referansTipi, $referansId]);
        $hareketler = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($hareketler)) {
            return ['hareket_ids' => [], 'negatif' => false, 'negatif_detay' => []];
        }

        $kendiTransaction = !$this->db->inTransaction();
        if ($kendiTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $satirlar = [];
            foreach ($hareketler as $h) {
                $satirlar[] = [
                    'sahip_tipi' => $h['sahip_tipi'],
                    'sahip_id' => (int) $h['sahip_id'],
                    'aparat_tip_id' => (int) $h['aparat_tip_id'],
                    'adet' => -1 * (int) $h['adet'],
                ];
            }

            $sonuc = $this->uygula($satirlar, array_merge([
                'hareket_tipi' => $hareketler[0]['hareket_tipi'],
                'ekip_id' => $hareketler[0]['ekip_id'],
                'referans_tipi' => $referansTipi,
                'referans_id' => $referansId,
            ], $ortak));

            $isaretle = $this->db->prepare("UPDATE {$this->table} SET iptal_mi = 1
                WHERE firma_id = ? AND referans_tipi = ? AND referans_id = ? AND iptal_mi = 0");
            $isaretle->execute([$this->firmaId(), $referansTipi, $referansId]);

            if ($kendiTransaction) {
                $this->db->commit();
            }

            return $sonuc;
        } catch (Exception $e) {
            if ($kendiTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function listele(array $filtre = [], int $limit = 500, int $offset = 0): array
    {
        [$kosul, $parametreler] = $this->filtreKosulu($filtre);

        $sql = "SELECT h.*, t.ad AS aparat_adi, t.kod AS aparat_kod,
                       ek.tur_adi AS ekip_adi, p.adi_soyadi AS personel_adi,
                       u.adi_soyadi AS kullanici_adi
                FROM {$this->table} h
                LEFT JOIN aparat_tipleri t ON t.id = h.aparat_tip_id
                LEFT JOIN tanimlamalar ek ON ek.id = h.ekip_id
                LEFT JOIN personel p ON p.id = h.personel_id
                LEFT JOIN users u ON u.id = h.kaydeden_id
                WHERE {$kosul}
                ORDER BY h.id DESC
                LIMIT {$limit} OFFSET {$offset}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($parametreler);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function olaylar(array $filtre = [], int $limit = 2000): array
    {
        $satirlar = $this->listele($filtre, $limit);
        if (empty($satirlar)) {
            return [];
        }

        $mevcut = [];
        $asil = [];
        foreach ($satirlar as $s) {
            $mevcut[(int) $s['id']] = $s;
            $asil[(int) $s['id']] = true;
        }
        $komsu = [];
        foreach (array_keys($mevcut) as $id) {
            foreach ([$id - 1, $id + 1] as $k) {
                if ($k > 0 && !isset($mevcut[$k])) {
                    $komsu[$k] = true;
                }
            }
        }
        if ($komsu) {
            $ids = array_keys($komsu);
            $yer = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->db->prepare("SELECT h.*, t.ad AS aparat_adi, t.kod AS aparat_kod,
                       ek.tur_adi AS ekip_adi, p.adi_soyadi AS personel_adi, u.adi_soyadi AS kullanici_adi
                FROM {$this->table} h
                LEFT JOIN aparat_tipleri t ON t.id = h.aparat_tip_id
                LEFT JOIN tanimlamalar ek ON ek.id = h.ekip_id
                LEFT JOIN personel p ON p.id = h.personel_id
                LEFT JOIN users u ON u.id = h.kaydeden_id
                WHERE h.firma_id = ? AND h.id IN ($yer)");
            $stmt->execute(array_merge([$this->firmaId()], $ids));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $s) {
                $mevcut[(int) $s['id']] = $s;
            }
        }
        ksort($mevcut);

        $anahtar = static function (array $s): string {
            return implode('|', [$s['hareket_tipi'], $s['referans_tipi'], $s['referans_id'], $s['tarih'],
                $s['kaydeden_id'], $s['ekip_id'], $s['personel_id'], $s['aparat_tip_id'], $s['iptal_mi'], $s['aciklama']]);
        };

        $olaylar = [];
        $onceki = null;
        foreach ($mevcut as $id => $s) {
            $adet = (int) $s['adet'];
            $taraf = ['tip' => $s['sahip_tipi'], 'id' => (int) $s['sahip_id']];
            $son = $onceki !== null ? count($olaylar) - 1 : -1;

            if ($son >= 0 && $onceki['id'] === $id - 1 && $onceki['anahtar'] === $anahtar($s)
                && (($adet > 0 && $olaylar[$son]['hedef'] === null) || ($adet < 0 && $olaylar[$son]['kaynak'] === null))) {
                $olaylar[$son][$adet > 0 ? 'hedef' : 'kaynak'] = $taraf;
                $olaylar[$son]['adet'] = max($olaylar[$son]['adet'], abs($adet));
                $olaylar[$son]['asil'] = $olaylar[$son]['asil'] || isset($asil[$id]);
            } else {
                $olaylar[] = array_merge($s, [
                    'id' => $id,
                    'adet' => abs($adet),
                    'kaynak' => $adet < 0 ? $taraf : null,
                    'hedef' => $adet > 0 ? $taraf : null,
                    'asil' => isset($asil[$id]),
                ]);
            }
            $onceki = ['id' => $id, 'anahtar' => $anahtar($s)];
        }

        return array_values(array_reverse(array_filter($olaylar, static fn($o) => $o['asil'])));
    }

    public function sonDepoHareketleri(int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $stmt = $this->db->prepare("SELECT h.*, t.ad AS aparat_adi, t.kod AS aparat_kod,
                   ek.tur_adi AS ekip_adi, u.adi_soyadi AS kullanici_adi,
                   CASE WHEN h.referans_tipi = 'bozuk_iade' THEN 'depo_iade_hurda' ELSE h.hareket_tipi END AS gorunen_tip
            FROM {$this->table} h
            LEFT JOIN aparat_tipleri t ON t.id = h.aparat_tip_id
            LEFT JOIN tanimlamalar ek ON ek.id = h.ekip_id
            LEFT JOIN users u ON u.id = h.kaydeden_id
            WHERE h.firma_id = ? AND h.iptal_mi = 0
              AND (
                    (h.sahip_tipi = 'depo' AND h.hareket_tipi IN ('depo_giris', 'depo_cikis', 'depo_iade'))
                 OR (h.sahip_tipi = 'hurda' AND h.referans_tipi = 'bozuk_iade')
              )
            ORDER BY h.id DESC
            LIMIT {$limit}");
        $stmt->execute([$this->firmaId()]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function sayisi(array $filtre = []): int
    {
        [$kosul, $parametreler] = $this->filtreKosulu($filtre);
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} h WHERE {$kosul}");
        $stmt->execute($parametreler);
        return (int) $stmt->fetchColumn();
    }

    private function filtreKosulu(array $filtre): array
    {
        $kosul = 'h.firma_id = ?';
        $parametreler = [$this->firmaId()];

        if (!empty($filtre['baslangic'])) {
            $kosul .= ' AND h.tarih >= ?';
            $parametreler[] = $filtre['baslangic'] . ' 00:00:00';
        }
        if (!empty($filtre['bitis'])) {
            $kosul .= ' AND h.tarih <= ?';
            $parametreler[] = $filtre['bitis'] . ' 23:59:59';
        }
        $uyelikKosulu = "EXISTS (SELECT 1 FROM personel_ekip_gecmisi pg
                WHERE pg.firma_id = h.firma_id AND pg.personel_id = ? AND pg.ekip_kodu_id = %s
                  AND pg.baslangic_tarihi <= DATE(h.tarih)
                  AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= DATE(h.tarih)))";

        if (!empty($filtre['ekip_id']) && (int) $filtre['ekip_id'] < 0) {
            $pid = -(int) $filtre['ekip_id'];
            $kosul .= " AND ((h.sahip_tipi = 'personel' AND h.sahip_id = ?) OR h.personel_id = ? OR "
                . sprintf($uyelikKosulu, 'h.ekip_id') . ')';
            array_push($parametreler, $pid, $pid, $pid);
        } elseif (!empty($filtre['ekip_id'])) {
            $kosul .= ' AND h.ekip_id = ?';
            $parametreler[] = (int) $filtre['ekip_id'];
        }
        if (!empty($filtre['aparat_tip_id'])) {
            $kosul .= ' AND h.aparat_tip_id = ?';
            $parametreler[] = (int) $filtre['aparat_tip_id'];
        }
        if (!empty($filtre['hareket_tipi'])) {
            $kosul .= ' AND h.hareket_tipi = ?';
            $parametreler[] = $filtre['hareket_tipi'];
        }
        if (($filtre['sahip_tipi'] ?? '') === self::HAVUZ_PERSONEL && !empty($filtre['sahip_id'])) {
            $pid = (int) $filtre['sahip_id'];
            $kosul .= " AND ((h.sahip_tipi = 'personel' AND h.sahip_id = ?) OR (h.sahip_tipi = 'ekip' AND "
                . sprintf($uyelikKosulu, 'h.sahip_id') . '))';
            array_push($parametreler, $pid, $pid);
            unset($filtre['sahip_tipi'], $filtre['sahip_id']);
        }
        if (!empty($filtre['sahip_tipi'])) {
            $kosul .= ' AND h.sahip_tipi = ?';
            $parametreler[] = $filtre['sahip_tipi'];
        }
        if (!empty($filtre['sahip_id'])) {
            $kosul .= ' AND h.sahip_id = ?';
            $parametreler[] = (int) $filtre['sahip_id'];
        }
        if (!empty($filtre['personel_id'])) {
            $kosul .= ' AND h.personel_id = ?';
            $parametreler[] = (int) $filtre['personel_id'];
        }
        if (!empty($filtre['referans_tipi'])) {
            $kosul .= ' AND h.referans_tipi = ?';
            $parametreler[] = $filtre['referans_tipi'];
        }
        if (!empty($filtre['referans_id'])) {
            $kosul .= ' AND h.referans_id = ?';
            $parametreler[] = (int) $filtre['referans_id'];
        }
        if (isset($filtre['iptal_haric']) && $filtre['iptal_haric']) {
            $kosul .= ' AND h.iptal_mi = 0';
        }

        return [$kosul, $parametreler];
    }

    /**
     * Defterden yeniden hesaplanan bakiye ile `aparat_stok` tablosunu karşılaştırır.
     */
    public function tutarlilikKontrolu(): array
    {
        $sql = "SELECT k.sahip_tipi, k.sahip_id, k.aparat_tip_id,
                       k.defter_adet, COALESCE(s.adet, 0) AS stok_adet
                FROM (
                    SELECT sahip_tipi, sahip_id, aparat_tip_id, SUM(adet) AS defter_adet
                    FROM {$this->table}
                    WHERE firma_id = ?
                    GROUP BY sahip_tipi, sahip_id, aparat_tip_id
                ) k
                LEFT JOIN aparat_stok s
                       ON s.firma_id = ? AND s.sahip_tipi = k.sahip_tipi
                      AND s.sahip_id = k.sahip_id AND s.aparat_tip_id = k.aparat_tip_id
                WHERE k.defter_adet <> COALESCE(s.adet, 0)";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$this->firmaId(), $this->firmaId()]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Bakiyeyi defterden yeniden kurar (tutarsızlık tespit edilirse kullanılır).
     */
    public function bakiyeleriYenidenKur(): int
    {
        $firmaId = $this->firmaId();

        $kendiTransaction = !$this->db->inTransaction();
        if ($kendiTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $sil = $this->db->prepare("DELETE FROM aparat_stok WHERE firma_id = ?");
            $sil->execute([$firmaId]);

            $kur = $this->db->prepare("INSERT INTO aparat_stok
                (firma_id, sahip_tipi, sahip_id, aparat_tip_id, adet)
                SELECT firma_id, sahip_tipi, sahip_id, aparat_tip_id, SUM(adet)
                FROM {$this->table}
                WHERE firma_id = ?
                GROUP BY firma_id, sahip_tipi, sahip_id, aparat_tip_id");
            $kur->execute([$firmaId]);
            $sayi = $kur->rowCount();

            if ($kendiTransaction) {
                $this->db->commit();
            }
            return $sayi;
        } catch (Exception $e) {
            if ($kendiTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function sonKayipCezaTutari(): float
    {
        $stmt = $this->db->prepare("SELECT birim_ceza FROM {$this->table}
            WHERE firma_id = ? AND hareket_tipi = 'kayip' AND iptal_mi = 0
              AND birim_ceza IS NOT NULL AND birim_ceza > 0
            ORDER BY id DESC LIMIT 1");
        $stmt->execute([$this->firmaId()]);
        $deger = $stmt->fetchColumn();
        return $deger !== false ? (float) $deger : 0.0;
    }
}
