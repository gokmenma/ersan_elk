<?php

namespace App\Model;


use App\Model\Model;
use App\Helper\Helper;
class HakedisDonemModel extends Model
{
    protected $table = 'hakedis_donemleri';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    public function calculateTotals($hakedisId)
    {
        $db = $this->getDb();

        // 1. Hakediş ve Sözleşme verilerini çek
        $stmt = $db->prepare("
            SELECT d.*, s.kdv_orani as s_kdv
            FROM hakedis_donemleri d
            JOIN hakedis_sozlesmeler s ON d.sozlesme_id = s.id
            WHERE d.id = ?
        ");
        $stmt->execute([$hakedisId]);
        $hakedis = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$hakedis) return null;

        $sozlesmeId = $hakedis['sozlesme_id'];
        $hNo = $hakedis['hakedis_no'];
        $kdvRate = floatval($hakedis['kdv_orani'] ?: $hakedis['s_kdv'] ?: 20);

        // 2. Bir önceki hakedişi bul
        $stmtPrev = $db->prepare("SELECT id FROM hakedis_donemleri WHERE sozlesme_id = ? AND hakedis_no < ? AND silinme_tarihi IS NULL ORDER BY hakedis_no DESC LIMIT 1");
        $stmtPrev->execute([$sozlesmeId, $hNo]);
        $prevHakedisId = $stmtPrev->fetchColumn();

        // 3. Kalemleri ve Miktarları çek
        $stmtKalem = $db->prepare("SELECT id, teklif_edilen_birim_fiyat FROM hakedis_kalemleri WHERE sozlesme_id = ?");
        $stmtKalem->execute([$sozlesmeId]);
        $kalemler = $stmtKalem->fetchAll(\PDO::FETCH_ASSOC);

        $relevantDonemIds = array_filter([$hakedisId]);
        $miktarlarMap = [];
        if (!empty($relevantDonemIds)) {
            $placeholders = implode(',', array_fill(0, count($relevantDonemIds), '?'));
            $stmtMiktar = $db->prepare("SELECT * FROM hakedis_miktarlari WHERE hakedis_donem_id IN ($placeholders)");
            $stmtMiktar->execute(array_values($relevantDonemIds));
            while ($m = $stmtMiktar->fetch(\PDO::FETCH_ASSOC)) {
                $miktarlarMap[$m['hakedis_donem_id']][$m['kalem_id']] = $m;
            }
        }

        $oncekiToplamlar = $this->oncekiMiktarlar((int) $sozlesmeId, (int) $hNo);

        $totalCumulativeImalat = 0;
        $totalPeriodImalat = 0;
        foreach ($kalemler as $k) {
            $kalemId = $k['id'];
            $birimFiyat = floatval($k['teklif_edilen_birim_fiyat']);
            
            $curM = $miktarlarMap[$hakedisId][$kalemId] ?? null;
            $buAyMiktar = floatval($curM['miktar'] ?? 0);
            
            $oncekiMiktar = 0;
            if ($curM && isset($curM['onceki_miktar']) && $curM['onceki_miktar'] != 0) {
                // Eğer bu dönem için manuel bir önceki miktar girildiyse onu kullan
                $oncekiMiktar = floatval($curM['onceki_miktar']);
            } else {
                $oncekiMiktar = $oncekiToplamlar[$kalemId] ?? 0;
            }
            
            $totalCumulativeImalat += round(($oncekiMiktar + $buAyMiktar) * $birimFiyat, 2);
            $totalPeriodImalat += round($buAyMiktar * $birimFiyat, 2);
        }

        $fiyatFarki = $this->fiyatFarkiHesapla($totalPeriodImalat, $hakedis);

        $araToplam = round($totalCumulativeImalat + $fiyatFarki, 2);
        $kdvTutar = round(($araToplam * $kdvRate) / 100, 2);
        $genelToplam = round($araToplam + $kdvTutar, 2);

        return [
            'imalat_kumulatif' => round($totalCumulativeImalat, 2),
            'imalat_donem' => round($totalPeriodImalat, 2),
            'fiyat_farki' => round($fiyatFarki, 2),
            'kdv_dahil_toplam' => round($genelToplam, 2),
            'kdv_orani' => $kdvRate
        ];
    }

    public function pnHesapla(array $hakedis): ?float
    {
        $pn = 0.0;
        if (floatval($hakedis['asgari_ucret_temel'] ?? 0) > 0 || floatval($hakedis['a1_katsayisi'] ?? 0) > 0) {
            $a1 = floatval(($hakedis['a1_katsayisi'] ?? 0) ?: 0.28);
            if (!empty($hakedis['asgari_farki_dahil_edilsin']) && floatval($hakedis['asgari_ucret_temel'] ?? 0) > 0) {
                $asgariGuncel = floatval($hakedis['asgari_ucret_guncel'] ?? 0);
                if ($asgariGuncel <= 0) {
                    return null;
                }
                $pn += $a1 * ($asgariGuncel / floatval($hakedis['asgari_ucret_temel']));
            } else {
                $pn += $a1;
            }
        }

        $bilesenler = [
            ['b1_katsayisi', 0.22, 'motorin_guncel', 'motorin_temel'],
            ['b2_katsayisi', 0.25, 'ufe_genel_guncel', 'ufe_genel_temel'],
            ['c_katsayisi', 0.25, 'makine_ekipman_guncel', 'makine_ekipman_temel'],
        ];
        foreach ($bilesenler as [$katsayiAlani, $varsayilan, $guncelAlani, $temelAlani]) {
            $temel = floatval($hakedis[$temelAlani] ?? 0);
            if ($temel <= 0) {
                continue;
            }
            $guncel = floatval($hakedis[$guncelAlani] ?? 0);
            if ($guncel <= 0) {
                return null;
            }
            $katsayi = floatval(($hakedis[$katsayiAlani] ?? 0) ?: $varsayilan);
            $pn += $katsayi * ($guncel / $temel);
        }

        return $pn;
    }

    public function fiyatFarkiHesapla(float $donemImalat, array $hakedis): float
    {
        $pn = $this->pnHesapla($hakedis);
        if ($pn === null || $pn <= 0) {
            return 0.0;
        }

        return round($donemImalat * 0.90 * ($pn - 1), 2);
    }

    public function oncekiMiktarlar(int $sozlesmeId, int $hakedisNo): array
    {
        $db = $this->getDb();
        $stmt = $db->prepare("
            SELECT m.kalem_id, SUM(m.miktar) as toplam_prev
            FROM hakedis_miktarlari m
            JOIN hakedis_donemleri d ON m.hakedis_donem_id = d.id
            WHERE d.sozlesme_id = ? AND d.hakedis_no < ? AND d.silinme_tarihi IS NULL
            GROUP BY m.kalem_id
        ");
        $stmt->execute([$sozlesmeId, $hakedisNo]);
        $sonuc = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $sonuc[$row['kalem_id']] = floatval($row['toplam_prev']);
        }

        $stmt = $db->prepare("
            SELECT m.kalem_id, m.onceki_miktar
            FROM hakedis_miktarlari m
            JOIN hakedis_donemleri d ON m.hakedis_donem_id = d.id
            WHERE d.sozlesme_id = ? AND d.hakedis_no = 1 AND d.silinme_tarihi IS NULL
        ");
        $stmt->execute([$sozlesmeId]);
        $baslangic = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $baslangic[$row['kalem_id']] = floatval($row['onceki_miktar']);
        }
        foreach ($baslangic as $kalemId => $miktar) {
            $sonuc[$kalemId] = ($sonuc[$kalemId] ?? 0) + $miktar;
        }

        return $sonuc;
    }

    public function getFaturaBilgisi(int $hakedisId, int $firmaId): ?array
    {
        $stmt = $this->getDb()->prepare("
            SELECT d.id, d.sozlesme_id, d.durum, d.hakedis_no, d.tutanak_tasdik_tarihi, d.onceki_hakedis_tutari,
                   d.fatura_id, f.entegrator_durum_kodu AS fatura_durum_kodu, f.fatura_no AS fatura_fatura_no,
                   s.cari_id AS sozlesme_cari_id, s.isin_adi
            FROM hakedis_donemleri d
            JOIN hakedis_sozlesmeler s ON d.sozlesme_id = s.id
            LEFT JOIN faturalar f ON d.fatura_id = f.id AND f.deleted_at IS NULL
            WHERE d.id = ? AND s.firma_id = ? AND d.silinme_tarihi IS NULL AND s.silinme_tarihi IS NULL
        ");
        $stmt->execute([$hakedisId, $firmaId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function faturaBagla(int $hakedisId, int $faturaId): bool
    {
        $stmt = $this->getDb()->prepare("UPDATE hakedis_donemleri SET fatura_id = ? WHERE id = ?");
        return $stmt->execute([$faturaId, $hakedisId]);
    }

    public function tamamla(int $hakedisId, int $firmaId): array
    {
        $db = $this->getDb();

        $hakedis = $this->getFaturaBilgisi($hakedisId, $firmaId);

        if (!$hakedis) {
            return ['success' => false, 'status' => 404, 'message' => 'Hakediş bulunamadı.'];
        }

        if (($hakedis['durum'] ?? '') !== 'taslak') {
            return ['success' => false, 'status' => 422, 'message' => "Yalnızca 'Taslak' durumundaki hakedişler tamamlandı yapılabilir."];
        }

        if (!empty($hakedis['fatura_id']) && !empty($hakedis['fatura_durum_kodu']) && $hakedis['fatura_durum_kodu'] !== 'TASLAK') {
            return ['success' => false, 'status' => 422, 'message' => "Bu hakedişe ait resmi fatura GİB / EDM sistemine iletilmiştir (Durum: {$hakedis['fatura_durum_kodu']}). Hakediş durumu değiştirilemez."];
        }

        $db->beginTransaction();
        try {
            $upd = $db->prepare("UPDATE hakedis_donemleri SET durum = 'tamamlandi' WHERE id = ? AND durum = 'taslak'");
            $upd->execute([$hakedisId]);

            if ($upd->rowCount() !== 1) {
                $db->rollBack();
                return ['success' => false, 'status' => 409, 'message' => 'Hakediş durumu başka bir işlemle değiştirilmiş. Lütfen yenileyin.'];
            }

            $totals = $this->calculateTotals($hakedisId);
            if ($totals) {
                $tutarStmt = $db->prepare("UPDATE hakedis_donemleri SET hakedi_tutari = ? WHERE id = ?");
                $tutarStmt->execute([$totals['imalat_kumulatif'] ?? 0, $hakedisId]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return ['success' => true, 'status' => 200, 'hakedis_no' => (int) $hakedis['hakedis_no']];
    }

    public function sonrakiHakedisNo(int $sozlesmeId): int
    {
        $db = $this->getDb();
        $stmt = $db->prepare("
            SELECT COALESCE(MAX(hakedis_no), 0)
            FROM hakedis_donemleri
            WHERE sozlesme_id = :sozlesme_id AND durum = 'tamamlandi' AND silinme_tarihi IS NULL
        ");
        $stmt->execute([':sozlesme_id' => $sozlesmeId]);
        $no = (int) $stmt->fetchColumn() + 1;

        $stmt = $db->prepare("
            SELECT DISTINCT hakedis_no
            FROM hakedis_donemleri
            WHERE sozlesme_id = :sozlesme_id AND silinme_tarihi IS NULL AND hakedis_no >= :no
        ");
        $stmt->execute([':sozlesme_id' => $sozlesmeId, ':no' => $no]);
        $kullanilan = array_flip(array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));

        while (isset($kullanilan[$no])) {
            $no++;
        }

        return $no;
    }

    public function hakedisNoKullanimda(int $sozlesmeId, int $hakedisNo, int $haricId = 0): bool
    {
        $stmt = $this->getDb()->prepare("
            SELECT 1 FROM hakedis_donemleri
            WHERE sozlesme_id = :sozlesme_id AND hakedis_no = :no AND silinme_tarihi IS NULL AND id <> :haric_id
            LIMIT 1
        ");
        $stmt->execute([':sozlesme_id' => $sozlesmeId, ':no' => $hakedisNo, ':haric_id' => $haricId]);

        return (bool) $stmt->fetchColumn();
    }

    public function ozet(int $sozlesmeId): array
    {
        $db = $this->getDb();
        $stmt = $db->prepare("SELECT firma_id FROM hakedis_sozlesmeler WHERE id = :id");
        $stmt->execute([':id' => $sozlesmeId]);
        $firmaId = (int) $stmt->fetchColumn();

        return $this->ozetToplu($firmaId, [$sozlesmeId])[$sozlesmeId] ?? $this->bosOzet();
    }

    public function bosOzet(): array
    {
        return [
            'tamamlanan_imalat' => 0.0, 'tamamlanan_ff' => 0.0, 'tamamlanan_adet' => 0,
            'taslak_imalat' => 0.0, 'taslak_ff' => 0.0, 'taslak_adet' => 0,
            'is_artis_tutari' => 0.0, 'is_artis_adet' => 0,
        ];
    }

    public function ozetToplu(int $firmaId, ?array $sozlesmeIds = null): array
    {
        $db = $this->getDb();
        $sonuc = [];

        $filtre = '';
        $params = [':firma_id' => $firmaId];
        if ($sozlesmeIds !== null) {
            if (!$sozlesmeIds) {
                return [];
            }
            $ph = [];
            foreach (array_values($sozlesmeIds) as $i => $id) {
                $ph[] = ":sid{$i}";
                $params[":sid{$i}"] = (int) $id;
            }
            $filtre = ' AND s.id IN (' . implode(',', $ph) . ')';
        }

        $stmt = $db->prepare("SELECT hd.*,
            (SELECT SUM(m.miktar * k.teklif_edilen_birim_fiyat)
             FROM hakedis_miktarlari m
             JOIN hakedis_kalemleri k ON m.kalem_id = k.id
             WHERE m.hakedis_donem_id = hd.id) as imalat_donem
            FROM hakedis_donemleri hd
            JOIN hakedis_sozlesmeler s ON s.id = hd.sozlesme_id
            WHERE s.firma_id = :firma_id AND s.silinme_tarihi IS NULL AND hd.silinme_tarihi IS NULL{$filtre}");
        $stmt->execute($params);

        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $sid = (int) $row['sozlesme_id'];
            $sonuc[$sid] = $sonuc[$sid] ?? $this->bosOzet();
            $imalat = floatval($row['imalat_donem'] ?? 0);
            $ff = $this->fiyatFarkiHesapla($imalat, $row);

            if ($row['durum'] === 'tamamlandi') {
                $sonuc[$sid]['tamamlanan_imalat'] += $imalat;
                $sonuc[$sid]['tamamlanan_ff'] += $ff;
                $sonuc[$sid]['tamamlanan_adet']++;
            } elseif ($row['durum'] === 'taslak') {
                $sonuc[$sid]['taslak_imalat'] += $imalat;
                $sonuc[$sid]['taslak_ff'] += $ff;
                $sonuc[$sid]['taslak_adet']++;
            }
        }

        try {
            $stmt = $db->prepare("SELECT r.sozlesme_id, COALESCE(SUM(d.degisim_miktari * d.birim_fiyat), 0) AS tutar, COUNT(DISTINCT r.id) AS adet
                FROM hakedis_is_revizyonlari r
                JOIN hakedis_sozlesmeler s ON s.id = r.sozlesme_id
                LEFT JOIN hakedis_is_revizyon_kalemleri d ON d.revizyon_id = r.id
                WHERE s.firma_id = :firma_id AND s.silinme_tarihi IS NULL{$filtre}
                GROUP BY r.sozlesme_id");
            $stmt->execute($params);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $artis) {
                $sid = (int) $artis['sozlesme_id'];
                $sonuc[$sid] = $sonuc[$sid] ?? $this->bosOzet();
                $sonuc[$sid]['is_artis_tutari'] = floatval($artis['tutar']);
                $sonuc[$sid]['is_artis_adet'] = intval($artis['adet']);
            }
        } catch (\Throwable $e) {
            error_log('HakedisDonemModel::ozetToplu is artis: ' . $e->getMessage());
        }

        return $sonuc;
    }

    public function firmaToplami(int $firmaId): array
    {
        $toplam = $this->bosOzet();
        foreach ($this->ozetToplu($firmaId) as $ozet) {
            foreach ($toplam as $k => $v) {
                $toplam[$k] += $ozet[$k];
            }
        }

        return $toplam;
    }
}
