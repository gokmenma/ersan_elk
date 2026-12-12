<?php
namespace App\Model;

use App\Helper\Helper;
use App\Model\Model;
use App\Helper\Security;
use PDO;

class DemirbasModel extends Model
{
    protected $table = 'demirbas';

    private const OTOMATIK_IADE_ACIKLAMA = 'Geçmiş İade Kaydı (Otomatik Kurtarıldı)';

    private const SAYAC_TARIH_SQL = "COALESCE(STR_TO_DATE(NULLIF(NULLIF(d.edinme_tarihi, ''), '0'), '%d.%m.%Y'), STR_TO_DATE(NULLIF(NULLIF(d.edinme_tarihi, ''), '0'), '%Y-%m-%d'), DATE(d.kayit_tarihi))";

    public function __construct()
    {
        parent::__construct($this->table);
    }

    /**
     * Tüm demirbaşları kategori bilgisiyle beraber getirir
     */
    public function getAllWithCategory()
    {
        $sql = $this->db->prepare("
            SELECT 
                d.*,
                k.tur_adi as kategori_adi,
                COALESCE(d.miktar, 1) as miktar,
                CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645) 
                     THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0))
                     ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0))
                END as kalan_miktar,
                (SELECT id FROM demirbas_servis_kayitlari WHERE demirbas_id = d.id AND iade_tarihi IS NULL AND silinme_tarihi IS NULL LIMIT 1) as active_servis_id
            FROM {$this->table} d
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE d.firma_id = ? AND d.silinme_tarihi IS NULL
            ORDER BY d.kayit_tarihi DESC
        ");
        $sql->execute([$_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    public function getEnvanterOzetSatirlari(array $haricKategoriIds = [])
    {
        $haricSql = '';
        $params = [$_SESSION['firma_id']];
        if (!empty($haricKategoriIds)) {
            $haricSql = ' AND (d.kategori_id IS NULL OR d.kategori_id NOT IN (' . implode(',', array_fill(0, count($haricKategoriIds), '?')) . '))';
            $params = array_merge($params, array_values($haricKategoriIds));
        }

        $sql = $this->db->prepare("
            SELECT
                d.durum,
                k.tur_adi as kategori_adi,
                COALESCE(d.miktar, 1) as miktar,
                (COALESCE(d.miktar, 1)
                    - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0)
                    + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0)
                ) as kalan_miktar
            FROM {$this->table} d
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE d.firma_id = ? AND d.silinme_tarihi IS NULL{$haricSql}
            ORDER BY d.kayit_tarihi DESC
        ");
        $sql->execute($params);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Stokta kalan demirbaşları getirir
     */
    public function getInStock()
    {
        $sql = $this->db->prepare("
            SELECT 
                d.*,
                k.tur_adi as kategori_adi,
                CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645) 
                     THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0))
                     ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0))
                END as kalan_miktar
            FROM {$this->table} d
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE (
                CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645) 
                     THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0))
                     ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0))
                END
            ) > 0 AND d.firma_id = ?
            ORDER BY k.tur_adi, d.demirbas_adi
        ");
        $sql->execute([$_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Stokta kalan demirbaşları arama terimine göre sınırlı sayıda (Select2 AJAX için) hızlıca getirir.
     */
    public function searchInStock(string $term = '', int $limit = 30): array
    {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        if ($firmaId <= 0) {
            return [];
        }
        $limit = max(1, min(100, $limit));
        $params = [$firmaId];
        $searchSql = '';
        $term = trim($term);
        if ($term !== '') {
            $like = '%' . $term . '%';
            $searchSql = " AND (d.demirbas_no LIKE ? OR d.demirbas_adi LIKE ? OR d.marka LIKE ? OR d.model LIKE ? OR k.tur_adi LIKE ?)";
            array_push($params, $like, $like, $like, $like, $like);
        }

        $sql = $this->db->prepare("
            SELECT 
                d.id, d.demirbas_no, d.demirbas_adi, d.marka, d.model, d.miktar,
                k.tur_adi AS kategori_adi,
                CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645) 
                     THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0))
                     ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0))
                END AS kalan_miktar
            FROM {$this->table} d
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE d.firma_id = ? {$searchSql}
            HAVING kalan_miktar > 0
            ORDER BY k.tur_adi, d.demirbas_adi
            LIMIT {$limit}
        ");
        $sql->execute($params);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Kategoriye göre demirbaşları getirir
     */
    public function getByCategory($kategori_id)
    {
        $sql = $this->db->prepare("
            SELECT d.*, k.tur_adi as kategori_adi
            FROM {$this->table} d
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE d.kategori_id = ? AND d.firma_id = ?
            ORDER BY d.demirbas_adi
        ");
        $sql->execute([$kategori_id, $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Demirbaş stok özeti
     */
    public function getStockSummary()
    {
        $sql = $this->db->prepare("
            SELECT 
                COUNT(*) as toplam_cesit,
                COALESCE(SUM(d.miktar), 0) as toplam_adet,
                SUM(
                    CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645) 
                         THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0))
                         ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0))
                    END
                ) as stokta_kalan,
                (COALESCE(SUM(d.miktar), 0) - SUM(
                    CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645) 
                         THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0))
                         ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0))
                    END
                )) as zimmetli_adet
            FROM {$this->table} d
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE d.firma_id = ?
        ");
        $sql->execute([$_SESSION['firma_id']]);
        return $sql->fetch(PDO::FETCH_OBJ);
    }

    /**
     * Select2 için demirbaş listesi
     */
    public function getForSelect($search = '', $type = 'demirbas')
    {
        $searchTerm = '%' . $search . '%';
        // search terms count: 4 (demirbas_no, demirbas_adi, marka, seri_no)
        $params = [$_SESSION['firma_id'], $_SESSION['firma_id'], $searchTerm, $searchTerm, $searchTerm, $searchTerm];

        $whereType = "";

        // Kategori filtresi
        $sayacCondition = "(LOWER(k.tur_adi) LIKE '%sayaç%' OR LOWER(k.tur_adi) LIKE '%sayac%')";
        $aparatCondition = "(LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645)";

        if ($type === 'all') {
            $whereType = "";
        } elseif ($type === 'sayac') {
            $whereType = " AND " . $sayacCondition;
        } elseif ($type === 'aparat') {
            $whereType = " AND " . $aparatCondition;
        } else {
            // Demirbaş: Sayaç ve Aparat hariç
            $whereType = " AND NOT " . $sayacCondition . " AND NOT " . $aparatCondition;
        }

        $markaModelSql = "CASE WHEN d.marka IS NOT NULL AND d.marka != '' AND d.model IS NOT NULL AND d.model != '' THEN CONCAT(' [', d.marka, ' ', d.model, ']') WHEN d.marka IS NOT NULL AND d.marka != '' THEN CONCAT(' [', d.marka, ']') WHEN d.model IS NOT NULL AND d.model != '' THEN CONCAT(' [', d.model, ']') ELSE '' END";
        $noSql = "CASE WHEN d.demirbas_no IS NOT NULL AND d.demirbas_no != '' THEN CONCAT(d.demirbas_no, ' - ') ELSE '' END";
        $kalanMiktarSql = "(COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(z2.teslim_miktar - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.zimmet_id = z2.id AND h2.hareket_tipi IN ('iade', 'sarf', 'kayip') AND h2.silinme_tarihi IS NULL), 0)) FROM demirbas_zimmet z2 WHERE z2.demirbas_id = d.id AND z2.durum = 'teslim' AND z2.silinme_tarihi IS NULL), 0))";
        $stokUygunlukSql = "(CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645) THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0)) ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0)) END)";
        if ($type === 'sayac') {
            $stokUygunlukSql = $this->sayacDepoKalanSql();
        }
        $mukerrerSeriSql = "(LOWER(TRIM(COALESCE(d.seri_no, ''))) NOT IN ('', '0', '-', '--', 'yok', 'yoktur', 'belirsiz', 'n/a', 'na') AND dup.adet IS NOT NULL)";
        $mukerrerJoinSql = "LEFT JOIN (
                SELECT LOWER(TRIM(d_dup.seri_no)) AS seri_anahtar, COUNT(*) AS adet
                FROM {$this->table} d_dup
                WHERE d_dup.firma_id = ? AND d_dup.silinme_tarihi IS NULL
                GROUP BY LOWER(TRIM(d_dup.seri_no))
                HAVING COUNT(*) > 1
            ) dup ON dup.seri_anahtar = LOWER(TRIM(d.seri_no))";

        // Sayaç ise seri numarasını da ekle
        $textSelect = "CONCAT($noSql, d.demirbas_adi, $markaModelSql, ' (', COALESCE(k.tur_adi, 'Kategorisiz'), ')')";
        if ($type === 'sayac') {
            $textSelect = "CONCAT($noSql, d.demirbas_adi, $markaModelSql, ' (', COALESCE(k.tur_adi, 'Kategorisiz'), ') - SN: ', COALESCE(d.seri_no, '-'))";
        } else {
            // Diğer demirbaşlarda da varsa seri numarasını göster (Tablet, Simkart vb.)
            $textSelect = "CONCAT($noSql, d.demirbas_adi, $markaModelSql, ' (', COALESCE(k.tur_adi, 'Kategorisiz'), ')', CASE WHEN d.seri_no IS NOT NULL AND d.seri_no != '' THEN CONCAT(' - SN: ', d.seri_no) ELSE '' END)";
        }

        $stockFilter = "";
        if ($type !== 'all') {
            // Stokta kalanı olmayan mükerrer seri kartlarını da teşhis amacıyla göster.
            $stockFilter = " AND ($stokUygunlukSql > 0 OR $mukerrerSeriSql)";
        }

        $lokasyonFilter = "";
        if ($type === 'sayac') {
            $lokasyonFilter = " AND (d.lokasyon = 'bizim_depo' OR d.lokasyon IS NULL OR d.lokasyon = '')";
        }

        $sql = $this->db->prepare("
            SELECT 
                d.id,
                $textSelect as text,
                $kalanMiktarSql as kalan_miktar,
                $stokUygunlukSql as secilebilir_miktar,
                d.seri_no,
                CASE WHEN $mukerrerSeriSql THEN 1 ELSE 0 END AS mukerrer_seri
            FROM {$this->table} d
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            $mukerrerJoinSql
            WHERE d.firma_id = ? AND d.silinme_tarihi IS NULL
                AND (d.demirbas_no LIKE ? OR d.demirbas_adi LIKE ? OR d.marka LIKE ? OR d.seri_no LIKE ?)
                AND d.durum NOT IN ('pasif', 'hurda')
                $whereType
                $stockFilter
                $lokasyonFilter
            ORDER BY d.demirbas_adi
            LIMIT 50
        ");

        $sql->execute($params);
        $results = $sql->fetchAll(PDO::FETCH_OBJ);

        if ($type !== 'all') {
            foreach ($results as $result) {
                if ((int) ($result->mukerrer_seri ?? 0) !== 1) {
                    continue;
                }

                $result->text .= ' — ⚠ Mükerrer seri numarası';
                if ((int) ($result->secilebilir_miktar ?? 0) <= 0) {
                    $result->text .= ' (aktif zimmette)';
                    $result->disabled = true;
                }
            }
        }

        return $results;
    }

    /**
     * Toplu zimmet kontrolü için seri numaralarına ait tüm demirbaş kartlarını getirir.
     */
    public function getSayacSeriDurumlari(array $seriler): array
    {
        $temiz = [];
        foreach ($seriler as $seri) {
            $seri = trim((string) $seri);
            if ($seri === '') {
                continue;
            }
            $temiz[mb_strtolower($seri, 'UTF-8')] = $seri;
        }
        if (empty($temiz)) {
            return [];
        }
        $temiz = array_slice($temiz, 0, 1000, true);

        $placeholders = implode(',', array_fill(0, count($temiz), '?'));
        $sql = $this->db->prepare("
            SELECT d.id, d.seri_no, d.demirbas_adi, d.durum, d.lokasyon,
                " . $this->sayacDepoKalanSql() . " AS kalan_miktar,
                (SELECT CONCAT(COALESCE(p.adi_soyadi, ''), '|', COALESCE(s.tarih, ''))
                    FROM demirbas_hareketler s
                    LEFT JOIN personel p ON p.id = s.personel_id
                    WHERE s.demirbas_id = d.id AND s.hareket_tipi = 'sarf' AND s.silinme_tarihi IS NULL
                    ORDER BY s.id DESC LIMIT 1) AS son_takilma,
                (SELECT CONCAT(COALESCE(p.adi_soyadi, ''), '|', COALESCE(z.teslim_tarihi, ''))
                    FROM demirbas_zimmet z
                    LEFT JOIN personel p ON p.id = z.personel_id
                    WHERE z.demirbas_id = d.id AND z.durum = 'teslim' AND z.silinme_tarihi IS NULL
                    ORDER BY z.id DESC LIMIT 1) AS aktif_zimmet
            FROM {$this->table} d
            INNER JOIN tanimlamalar k ON k.id = d.kategori_id AND k.grup = 'demirbas_kategorisi'
            WHERE d.firma_id = ?
              AND d.silinme_tarihi IS NULL
              AND (LOWER(k.tur_adi) LIKE '%sayaç%' OR LOWER(k.tur_adi) LIKE '%sayac%')
              AND d.seri_no IN ($placeholders)
            ORDER BY d.id DESC
        ");
        $sql->execute(array_merge([(int) ($_SESSION['firma_id'] ?? 0)], array_values($temiz)));

        $kartlar = [];
        foreach ($sql->fetchAll(PDO::FETCH_OBJ) as $kart) {
            $kartlar[mb_strtolower(trim((string) $kart->seri_no), 'UTF-8')][] = $kart;
        }

        $sonuc = [];
        foreach ($temiz as $anahtar => $seri) {
            $adaylar = $kartlar[$anahtar] ?? [];
            if (empty($adaylar)) {
                $sonuc[$seri] = ['durum' => 'yok', 'mesaj' => 'Bu seride sayaç stoklarda bulunmamaktadır.'];
                continue;
            }

            $uygun = null;
            foreach ($adaylar as $kart) {
                if ($this->sayacKartiDurumu($kart)['durum'] === 'uygun') {
                    $uygun = $kart;
                    break;
                }
            }

            $kart = $uygun ?? $adaylar[0];
            $sonuc[$seri] = $this->sayacKartiDurumu($kart) + ['id' => (int) $kart->id];
        }

        return $sonuc;
    }

    private function sayacKartiDurumu(object $kart): array
    {
        $durum = mb_strtolower(trim((string) ($kart->durum ?? '')), 'UTF-8');
        $adi = mb_strtolower((string) ($kart->demirbas_adi ?? ''), 'UTF-8');

        if ($durum === 'kaskiye teslim edildi' || ($kart->lokasyon ?? '') === 'kaski') {
            return ['durum' => 'kaski', 'mesaj' => "KASKİ'ye teslim edilmiş, depoda değil."];
        }
        if (str_contains($durum, 'hurda') || str_contains($adi, 'hurda')) {
            return ['durum' => 'hurda', 'mesaj' => 'Hurda sayaç olarak kayıtlı.'];
        }
        if (!empty($kart->aktif_zimmet)) {
            [$personel, $tarih] = array_pad(explode('|', (string) $kart->aktif_zimmet, 2), 2, '');
            $tarihMetni = $tarih !== '' && strtotime($tarih) ? ' (' . date('d.m.Y', strtotime($tarih)) . ')' : '';
            return ['durum' => 'personelde', 'mesaj' => 'Personelde: ' . ($personel !== '' ? $personel : 'bilinmeyen personel') . $tarihMetni];
        }
        if ($durum === 'arizali') {
            return ['durum' => 'arizali', 'mesaj' => 'Arızalı olarak kayıtlı.'];
        }
        if ($durum === 'pasif') {
            return ['durum' => 'pasif', 'mesaj' => 'Pasif kayıt.'];
        }
        if ((int) ($kart->kalan_miktar ?? 0) <= 0) {
            if (!empty($kart->son_takilma)) {
                [$personel, $tarih] = array_pad(explode('|', (string) $kart->son_takilma, 2), 2, '');
                $tarihMetni = $tarih !== '' && strtotime($tarih) ? ' ' . date('d.m.Y', strtotime($tarih)) : '';
                return ['durum' => 'takili', 'mesaj' => 'Müşteriye takılmış' . ($personel !== '' ? ' (' . $personel . $tarihMetni . ')' : ($tarihMetni !== '' ? ' (' . trim($tarihMetni) . ')' : '')) . ', depoda değil.'];
            }
            return ['durum' => 'stok_yok', 'mesaj' => 'Kayıtlı ancak depoda kalanı yok.'];
        }
        return ['durum' => 'uygun', 'mesaj' => 'Depoda, zimmetlenebilir.'];
    }

    public function getZimmetCardsBySerials(array $serials): array
    {
        $serials = array_values(array_unique(array_filter(array_map('strval', $serials), static fn($serial) => trim($serial) !== '')));
        if (empty($serials)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($serials), '?'));
        $sql = $this->db->prepare("
            SELECT id, seri_no,
                (COALESCE(miktar, 1)
                    - COALESCE((SELECT SUM(miktar) FROM demirbas_hareketler WHERE demirbas_id = demirbas.id AND hareket_tipi = 'zimmet' AND silinme_tarihi IS NULL), 0)
                    + COALESCE((SELECT SUM(miktar) FROM demirbas_hareketler WHERE demirbas_id = demirbas.id AND hareket_tipi = 'iade' AND silinme_tarihi IS NULL), 0)
                ) AS kalan_miktar,
                durum
            FROM demirbas
            WHERE firma_id = ?
              AND silinme_tarihi IS NULL
              AND seri_no IN ($placeholders)
            ORDER BY seri_no, id
        ");
        $sql->execute(array_merge([(int) $_SESSION['firma_id']], $serials));

        return $sql->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Ekleme yapıldıktan sonra eklenen kaydın bilgileri tabloya eklemek için
     */
    public function getTableRow($id)
    {
        $sql = $this->db->prepare("
            SELECT d.*, k.tur_adi as kategori_adi,
            CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645) 
                 THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0))
                 ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0))
            END as dynamic_kalan
            FROM {$this->table} d
            LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
            WHERE d.id = ?
        ");
        $sql->execute([$id]);
        $data = $sql->fetch(PDO::FETCH_OBJ);

        if (!$data) {
            return '';
        }

        $enc_id = Security::encrypt($data->id);
        $miktar = $data->miktar ?? 1;
        $kalan = $data->dynamic_kalan ?? 1;
        $minStok = $data->minimun_stok_uyari_miktari ?? 0;

        // Stok durumu badge
        if ($kalan == 0) {
            $stokBadge = '<span class="badge bg-danger">Stok Yok</span>';
        } elseif ($minStok > 0 && $kalan <= $minStok) {
            $stokBadge = '<span class="badge bg-soft-danger text-danger border border-danger">Stok Azaldı (' . $kalan . '/' . $miktar . ')</span>';
        } elseif ($kalan < $miktar) {
            $stokBadge = '<span class="badge bg-warning">' . $kalan . '/' . $miktar . '</span>';
        } else {
            $stokBadge = '<span class="badge bg-success">' . $kalan . '/' . $miktar . '</span>';
        }

        // Durum badge
        $durumText = $data->durum ?? 'aktif';
        if (strtolower($durumText) === 'aktif' && $kalan <= 0) {
            $durumText = 'personelde';
        }
        $durumMap = [
            'aktif' => '<span class="badge bg-soft-success text-success">Aktif</span>',
            'pasif' => '<span class="badge bg-soft-secondary text-secondary">Pasif</span>',
            'arizali' => '<span class="badge bg-soft-warning text-warning">Arızalı</span>',
            'hurda' => '<span class="badge bg-soft-danger text-danger">Hurda</span>',
            'personelde' => '<span class="badge bg-soft-warning text-warning">Personelde</span>',
            'kaskiye teslim edildi' => '<span class="badge bg-soft-info text-info">KASKİ\'ye İade Edildi</span>',
        ];
        $durumBadge = $durumMap[strtolower($durumText)] ?? '<span class="badge bg-soft-secondary text-secondary">' . $durumText . '</span>';

        return '<tr data-id="' . $enc_id . '">
            <td class="text-center">
                <div class="custom-checkbox-container d-inline-block">
                    <input type="checkbox" class="custom-checkbox-input sayac-select" value="' . $enc_id . '" id="chk_' . $data->id . '">
                    <label class="custom-checkbox-label" for="chk_' . $data->id . '"></label>
                </div>
            </td>
            <td class="text-center">' . $data->id . '</td>
            <td class="text-center">' . ($data->demirbas_no ?? '-') . '</td>
            <td><span class="badge bg-soft-primary text-primary">' . ($data->kategori_adi ?? 'Kategorisiz') . '</span></td>
            <td>
                <div class="demirbas-info-box">
                    ' . (!empty($data->resim_yolu) && file_exists(dirname(__DIR__, 2) . '/' . $data->resim_yolu) 
                        ? '<img src="' . htmlspecialchars($data->resim_yolu) . '" class="demirbas-img-thumb" alt="">' 
                        : '<div class="d-flex align-items-center justify-content-center bg-light text-secondary rounded border" style="width: 38px; height: 38px; min-width: 38px; box-shadow: 0 2px 4px rgba(0,0,0,0.05);"><i class="bx bx-package fs-4"></i></div>') . '
                    <div class="demirbas-details ms-2">
                        <a href="#" data-id="' . $enc_id . '" class="text-dark duzenle fw-medium">
                            ' . htmlspecialchars($data->demirbas_adi) . '</a>
                    </div>
                </div>
            </td>
            <td>
                <div>' . ($data->marka ?? '-') . ' ' . ($data->model ?? '') . '</div>
                <small class="text-muted">' . ($data->seri_no ? 'SN: ' . $data->seri_no : '') . '</small>
            </td>
            <td class="text-center">' . $stokBadge . '</td>
            <td class="text-center">' . $durumBadge . '</td>
            <td class="text-end">' . Helper::formattedMoney($data->edinme_tutari ?? 0) . ' ₺' . '</td>
            <td>' . ($data->edinme_tarihi ? date('d.m.Y', strtotime($data->edinme_tarihi)) : '-') . '</td>
            <td class="text-center text-nowrap">
                <div class="dropdown d-inline-block">
                    <button class="btn btn-soft-secondary btn-sm dropdown" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bx bx-dots-horizontal-rounded"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0">
                        ' . ($kalan > 0 ? '<li><a class="dropdown-item py-2 zimmet-ver text-warning" href="javascript:void(0);" data-id="' . $enc_id . '" data-raw-id="' . $data->id . '" data-name="' . htmlspecialchars($data->demirbas_adi) . '" data-kalan="' . $kalan . '"><i class="bx bx-transfer me-2"></i> Zimmet Ver</a></li>' : '') . '
                        <li><a class="dropdown-item py-2 duzenle text-primary" href="javascript:void(0);" data-id="' . $enc_id . '"><i class="bx bx-edit me-2"></i> Düzenle</a></li>
                        <li><a class="dropdown-item py-2 demirbas-sil text-danger" href="javascript:void(0);" data-id="' . $enc_id . '" data-name="' . htmlspecialchars($data->demirbas_adi) . '"><i class="bx bx-trash me-2"></i> Sil</a></li>
                    </ul>
                </div>
            </td>
        </tr>';
    }

    public function filter($term = null, $colSearches = [])
    {
        $sql = "SELECT d.*, k.tur_adi as kategori_adi
                FROM {$this->table} d
                LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'
                WHERE d.firma_id = :firma_id";

        $params = ['firma_id' => $_SESSION['firma_id']];

        if (!empty($term)) {
            $term = "%$term%";
            $sql .= " AND (d.demirbas_no LIKE :term OR d.demirbas_adi LIKE :term OR d.marka LIKE :term OR d.model LIKE :term OR k.tur_adi LIKE :term)";
            $params['term'] = $term;
        }

        if (!empty($colSearches)) {
            $colMap = [1 => 'd.demirbas_no', 2 => 'k.tur_adi', 3 => 'd.demirbas_adi', 4 => 'd.marka', 6 => 'd.durum', 7 => 'd.edinme_tutari', 8 => 'd.edinme_tarihi'];
            foreach ($colSearches as $idx => $val) {
                if (isset($colMap[$idx]) && $val !== '') {
                    $field = $colMap[$idx];
                    $paramName = "col_" . $idx;
                    if ($idx == 8) {
                        $sql .= " AND DATE_FORMAT($field, '%d.%m.%Y') LIKE :$paramName";
                    } else {
                        $sql .= " AND $field LIKE :$paramName";
                    }
                    $params[$paramName] = "%$val%";
                }
            }
        }

        $sql .= " ORDER BY d.kayit_tarihi DESC";
        $query = $this->db->prepare($sql);
        $query->execute($params);
        return $query->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * DataTables server-side listesi için verileri getirir
     */
    public function getDatatableList($request, $tab = 'demirbas')
    {
        $start = $request['start'] ?? 0;
        $length = $request['length'] ?? 10;
        $orderCol = $request['order'][0]['column'] ?? null;
        $orderDir = $request['order'][0]['dir'] ?? 'DESC';

        $parca = $this->buildDatatableQuery($request, $tab);
        $fromSql = $parca['from'];
        $whereSql = $parca['where'];
        $searchWhere = $parca['search'];
        $params = $parca['params'];

        $selectCols = "SELECT
                        d.*,
                        k.tur_adi as kategori_adi,
                        1 as miktar_val,
                        " . $parca['kalan_sql'] . " as kalan_miktar,
                        (SELECT id FROM demirbas_servis_kayitlari WHERE demirbas_id = d.id AND iade_tarihi IS NULL AND silinme_tarihi IS NULL LIMIT 1) as active_servis_id";

        if ($searchWhere === '') {
            $totalRecords = $this->fetchDatatableCount("SELECT COUNT(d.id)" . $fromSql . $whereSql, $params);
            $recordsFiltered = $totalRecords;
        } else {
            $sayimSql = "SELECT COUNT(d.id) AS toplam, COALESCE(SUM(CASE WHEN 1=1" . $searchWhere . " THEN 1 ELSE 0 END), 0) AS filtreli" . $fromSql . $whereSql;
            $sayim = $this->db->prepare($sayimSql);
            $this->bindDatatableParams($sayim, $sayimSql, $params);
            $sayim->execute();
            $sayimSonuc = $sayim->fetch(PDO::FETCH_OBJ);
            $totalRecords = (int) ($sayimSonuc->toplam ?? 0);
            $recordsFiltered = (int) ($sayimSonuc->filtreli ?? 0);
        }

        $colMapOrder = $parca['order_map'];
        if ($orderCol !== null && isset($colMapOrder[$orderCol])) {
            $orderSql = " ORDER BY " . $colMapOrder[$orderCol] . " " . ($orderDir === 'asc' ? 'ASC' : 'DESC');
        } else {
            $orderSql = " ORDER BY d.kayit_tarihi DESC";
        }

        $finalSql = $selectCols . $fromSql . $whereSql . $searchWhere . $orderSql . " LIMIT :start, :length";
        $stmt = $this->db->prepare($finalSql);
        $this->bindDatatableParams($stmt, $finalSql, $params);
        $stmt->bindValue('start', (int) $start, PDO::PARAM_INT);
        $stmt->bindValue('length', (int) $length, PDO::PARAM_INT);
        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_OBJ);

        return [
            "recordsTotal" => intval($totalRecords),
            "recordsFiltered" => intval($recordsFiltered),
            "data" => $data
        ];
    }

    public function sayacDepoYeniAdet(): int
    {
        $parca = $this->buildDatatableQuery(['lokasyon' => 'bizim_depo', 'status_filter' => 'yeni'], 'sayac');
        return $this->fetchDatatableCount("SELECT COUNT(d.id)" . $parca['from'] . $parca['where'] . $parca['search'], $parca['params']);
    }

    public function getDatatableIds($request, $tab = 'demirbas'): array
    {
        $parca = $this->buildDatatableQuery($request, $tab);
        $sql = "SELECT d.id" . $parca['from'] . $parca['where'] . $parca['search'];
        $stmt = $this->db->prepare($sql);
        $this->bindDatatableParams($stmt, $sql, $parca['params']);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function sayacDepoKalanSql(string $alias = 'd'): string
    {
        $otomatik = self::OTOMATIK_IADE_ACIKLAMA;
        return "(COALESCE({$alias}.miktar, 1)
                - COALESCE((SELECT SUM(sk_z.miktar) FROM demirbas_hareketler sk_z WHERE sk_z.demirbas_id = {$alias}.id AND sk_z.hareket_tipi = 'zimmet' AND sk_z.silinme_tarihi IS NULL), 0)
                + COALESCE((SELECT SUM(sk_i.miktar) FROM demirbas_hareketler sk_i
                    WHERE sk_i.demirbas_id = {$alias}.id AND sk_i.hareket_tipi = 'iade' AND sk_i.silinme_tarihi IS NULL
                      AND NOT (
                          COALESCE(sk_i.aciklama, '') LIKE '{$otomatik}%'
                          AND EXISTS (SELECT 1 FROM demirbas_hareketler sk_s WHERE sk_s.demirbas_id = {$alias}.id AND sk_s.hareket_tipi = 'sarf' AND sk_s.silinme_tarihi IS NULL)
                      )), 0))";
    }

    private function sayacDepoKalanJoinSql(): string
    {
        $otomatik = self::OTOMATIK_IADE_ACIKLAMA;
        return " LEFT JOIN (
                    SELECT h.demirbas_id,
                        SUM(CASE WHEN h.hareket_tipi = 'zimmet' THEN h.miktar ELSE 0 END) AS zimmet_toplam,
                        SUM(CASE WHEN h.hareket_tipi = 'iade' THEN h.miktar ELSE 0 END) AS iade_toplam,
                        SUM(CASE WHEN h.hareket_tipi = 'iade' AND COALESCE(h.aciklama, '') LIKE '{$otomatik}%' THEN h.miktar ELSE 0 END) AS otomatik_iade_toplam,
                        MAX(CASE WHEN h.hareket_tipi = 'sarf' THEN 1 ELSE 0 END) AS sarf_var
                    FROM demirbas_hareketler h
                    WHERE h.silinme_tarihi IS NULL
                    GROUP BY h.demirbas_id
                ) sk ON sk.demirbas_id = d.id";
    }

    private function sayacDepoKalanJoinIfadesi(): string
    {
        return "(COALESCE(d.miktar, 1) - COALESCE(sk.zimmet_toplam, 0) + COALESCE(sk.iade_toplam, 0) - CASE WHEN COALESCE(sk.sarf_var, 0) = 1 THEN COALESCE(sk.otomatik_iade_toplam, 0) ELSE 0 END)";
    }

    private function kalanMiktarSql(): string
    {
        return "CASE WHEN (LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645)
                             THEN (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0))
                             ELSE (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND h2.silinme_tarihi IS NULL), 0))
                        END";
    }

    private function fetchDatatableCount(string $sql, array $params): int
    {
        $stmt = $this->db->prepare($sql);
        $this->bindDatatableParams($stmt, $sql, $params);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    private function bindDatatableParams($stmt, string $sql, array $params): void
    {
        foreach ($params as $key => $val) {
            if (preg_match('/:' . preg_quote($key, '/') . '(?![A-Za-z0-9_])/', $sql)) {
                $stmt->bindValue($key, $val);
            }
        }
    }

    private function buildDatatableQuery($request, $tab): array
    {
        $search = $request['search']['value'] ?? null;
        $isSayacDepo = ($tab === 'sayac' && ($request['lokasyon'] ?? '') === 'bizim_depo');

        $fromSql = " FROM {$this->table} d
                    LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'";
        if ($isSayacDepo) {
            $fromSql .= $this->sayacDepoKalanJoinSql();
        }

        $whereSql = " WHERE d.firma_id = :firma_id";

        $params = ['firma_id' => $_SESSION['firma_id']];

        $sayacCondition = "(LOWER(k.tur_adi) LIKE '%sayaç%' OR LOWER(k.tur_adi) LIKE '%sayac%')";
        $aparatCondition = "(LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645)";

        if ($tab === 'sayac') {
            $whereSql .= " AND " . $sayacCondition;
            if (!empty($request['lokasyon'])) {
                if ($request['lokasyon'] === 'bizim_depo') {
                    $whereSql .= " AND d.silinme_tarihi IS NULL
                        AND NOT EXISTS (SELECT 1 FROM demirbas_zimmet z2 WHERE z2.demirbas_id = d.id AND z2.durum = 'teslim' AND z2.silinme_tarihi IS NULL)
                        AND NOT EXISTS (SELECT 1 FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.silinme_tarihi IS NULL AND h2.aciklama LIKE '%kask%' AND (h2.aciklama LIKE '%KASKİ%' OR h2.aciklama LIKE '%KASKI%' OR h2.aciklama LIKE '%kaskiye%' OR h2.aciklama LIKE '%Kaskiye%'))
                        AND (d.lokasyon = :lokasyon OR d.lokasyon IS NULL OR d.lokasyon = '')
                        AND (
                            (
                                LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE '%hurda%'
                                AND LOWER(TRIM(COALESCE(d.demirbas_adi, ''))) NOT LIKE '%hurda%'
                                AND " . $this->sayacDepoKalanJoinIfadesi() . " > 0
                            )
                            OR
                            (
                                (LOWER(TRIM(COALESCE(d.durum, ''))) LIKE '%hurda%' OR LOWER(TRIM(COALESCE(d.demirbas_adi, ''))) LIKE '%hurda%')
                                AND EXISTS (
                                    SELECT 1
                                    FROM demirbas_hareketler h3
                                    WHERE h3.demirbas_id = d.id
                                      AND h3.silinme_tarihi IS NULL
                                      AND h3.hareket_tipi = 'iade'
                                      AND h3.personel_id IS NOT NULL
                                )
                            )
                        )";
                } else {
                    $whereSql .= " AND d.lokasyon = :lokasyon";
                }
                $params['lokasyon'] = $request['lokasyon'];
            }
        } elseif ($tab === 'aparat') {
            $whereSql .= " AND " . $aparatCondition;
        } else {
            $whereSql .= " AND NOT " . $sayacCondition . " AND NOT " . $aparatCondition;
        }

        $searchWhere = "";

        if (!empty($search)) {
            $searchWhere .= " AND (d.demirbas_no LIKE :search
                            OR d.demirbas_adi LIKE :search
                            OR k.tur_adi LIKE :search
                            OR d.marka LIKE :search
                            OR d.model LIKE :search
                            OR d.seri_no LIKE :search)";
            $params['search'] = "%$search%";
        }

        $dateColIdx = null;
        if ($tab === 'demirbas') {
            $colSearchMap = [
                2 => 'd.demirbas_no',
                3 => 'k.tur_adi',
                4 => 'd.demirbas_adi',
                5 => 'CONCAT_WS(" ", d.marka, d.model, d.seri_no)',
                7 => 'd.durum',
                8 => 'd.edinme_tutari',
                9 => 'DATE_FORMAT(d.edinme_tarihi, "%d.%m.%Y")'
            ];
            $colMapOrder = [
                0 => 'd.id',
                1 => 'd.id',
                2 => 'd.demirbas_no',
                3 => 'k.tur_adi',
                4 => 'd.demirbas_adi',
                5 => 'd.marka',
                7 => 'd.durum',
                8 => 'd.edinme_tutari',
                9 => 'd.edinme_tarihi'
            ];
            $dateColIdx = 9;
        } elseif ($isSayacDepo) {
            $colSearchMap = [
                1 => 'd.demirbas_adi',
                2 => 'CONCAT_WS(" ", d.marka, d.model)',
                3 => '(CASE WHEN d.seri_no IS NOT NULL AND d.seri_no != "" THEN d.seri_no ELSE d.demirbas_adi END)',
                5 => 'd.durum',
                6 => 'd.aciklama',
                7 => self::SAYAC_TARIH_SQL
            ];
            $colMapOrder = [
                0 => 'd.id',
                1 => 'd.demirbas_adi',
                2 => 'd.marka',
                3 => 'd.seri_no',
                4 => 'kalan_miktar',
                5 => 'd.durum',
                6 => 'd.aciklama',
                7 => self::SAYAC_TARIH_SQL
            ];
            $dateColIdx = 7;
        } elseif ($tab === 'sayac') {
            $colSearchMap = [
                1 => 'd.demirbas_adi',
                2 => 'CONCAT_WS(" ", d.marka, d.model)',
                3 => '(CASE WHEN d.seri_no IS NOT NULL AND d.seri_no != "" THEN d.seri_no ELSE d.demirbas_adi END)',
                5 => 'd.durum',
                6 => 'd.edinme_tarihi'
            ];
            $colMapOrder = [
                0 => 'd.id',
                1 => 'd.demirbas_adi',
                2 => 'd.marka',
                3 => 'd.seri_no',
                4 => 'kalan_miktar',
                5 => 'd.durum',
                6 => 'd.edinme_tarihi'
            ];
            $dateColIdx = 6;
        } else {
            $colSearchMap = [
                1 => 'd.demirbas_adi',
                2 => 'CONCAT_WS(" ", d.marka, d.model)',
                3 => 'd.seri_no',
                5 => 'd.durum',
                6 => 'd.edinme_tarihi'
            ];
            $colMapOrder = [
                0 => 'd.id',
                1 => 'd.demirbas_adi',
                2 => 'd.marka',
                3 => 'd.seri_no',
                4 => 'kalan_miktar',
                5 => 'd.durum',
                6 => 'd.edinme_tarihi'
            ];
            $dateColIdx = 6;
        }

        if (isset($request['columns']) && is_array($request['columns'])) {
            foreach ($request['columns'] as $colIdx => $col) {
                if (!empty($col['search']['value']) && isset($colSearchMap[$colIdx])) {
                    $field = $colSearchMap[$colIdx];
                    $searchValue = $col['search']['value'];
                    $paramKey = "col_search_" . $colIdx;

                    if (strpos($searchValue, ':') !== false) {
                        list($mode, $val) = explode(':', $searchValue, 2);

                        $vals = explode('|', $val);
                        $val = $vals[0];
                        $val2 = isset($vals[1]) ? $vals[1] : null;

                        if ($val !== '' || $val2 !== null || in_array($mode, ['null', 'not_null', 'multi'])) {

                            if ($colIdx == $dateColIdx) {
                                $field = $isSayacDepo ? self::SAYAC_TARIH_SQL : 'd.edinme_tarihi';
                            }

                            $isDateColumn = (strpos(strtolower($field), 'tarih') !== false);

                            if (strpos(strtolower($field), 'durum') !== false) {
                                $revMap = [
                                    'yeni' => 'aktif',
                                    'boşta' => 'aktif',
                                    'zimmetli' => 'teslim',
                                    'iade edildi' => 'iade'
                                ];
                                $val = $revMap[strtolower($val)] ?? $val;
                                if ($val2) $val2 = $revMap[strtolower($val2)] ?? $val2;
                                if (!empty($vals)) {
                                    foreach ($vals as $vKey => $vVal) {
                                        $vals[$vKey] = $revMap[strtolower($vVal)] ?? $vVal;
                                    }
                                }
                            }

                            if ($isDateColumn) {
                                if ($val) $val = \App\Helper\Date::dttoeng($val);
                                if ($val2) $val2 = \App\Helper\Date::dttoeng($val2);
                            }

                            switch ($mode) {
                                case 'multi':
                                    if (!empty($vals)) {
                                        $orConditions = [];
                                        foreach ($vals as $vIdx => $v) {
                                            $vParam = $paramKey . "_" . $vIdx;

                                            if ($v === '(Boş)') {
                                                $orConditions[] = "($field IS NULL OR $field = '' OR $field = '0000-00-00')";
                                            } else {
                                                if ($isDateColumn && strpos($v, '.') !== false) {
                                                    $v = \App\Helper\Date::dttoeng($v);
                                                    $orConditions[] = "DATE($field) = :$vParam";
                                                    $params[$vParam] = $v;
                                                } else {
                                                    $orConditions[] = "$field LIKE :$vParam";
                                                    $params[$vParam] = "%$v%";
                                                }
                                            }
                                        }
                                        $searchWhere .= " AND (" . implode(" OR ", $orConditions) . ")";
                                    }
                                    break;
                                case 'contains':
                                    $searchWhere .= " AND $field LIKE :$paramKey";
                                    $params[$paramKey] = "%$val%";
                                    break;
                                case 'not_contains':
                                    $searchWhere .= " AND $field NOT LIKE :$paramKey";
                                    $params[$paramKey] = "%$val%";
                                    break;
                                case 'starts_with':
                                    $searchWhere .= " AND $field LIKE :$paramKey";
                                    $params[$paramKey] = "$val%";
                                    break;
                                case 'ends_with':
                                    $searchWhere .= " AND $field LIKE :$paramKey";
                                    $params[$paramKey] = "%$val";
                                    break;
                                case 'equals':
                                    if ($isDateColumn) {
                                        $searchWhere .= " AND DATE($field) = :$paramKey";
                                    } else {
                                        $searchWhere .= " AND $field = :$paramKey";
                                    }
                                    $params[$paramKey] = $val;
                                    break;
                                case 'not_equals':
                                    $searchWhere .= " AND $field != :$paramKey";
                                    $params[$paramKey] = $val;
                                    break;
                                case 'before':
                                    $searchWhere .= " AND $field < :$paramKey";
                                    $params[$paramKey] = $val;
                                    break;
                                case 'after':
                                    $searchWhere .= " AND $field > :$paramKey";
                                    $params[$paramKey] = $val;
                                    break;
                                case 'between':
                                    if ($val && $val2) {
                                        $p1 = $paramKey . "_1";
                                        $p2 = $paramKey . "_2";
                                        $searchWhere .= " AND DATE($field) BETWEEN :$p1 AND :$p2";
                                        $params[$p1] = $val;
                                        $params[$p2] = $val2;
                                    }
                                    break;
                                case 'null':
                                    $searchWhere .= " AND ($field IS NULL OR $field = '' OR $field = '0000-00-00')";
                                    break;
                                case 'not_null':
                                    $searchWhere .= " AND $field IS NOT NULL AND $field != '' AND $field != '0000-00-00'";
                                    break;
                            }
                        }
                    } else {
                        $searchWhere .= " AND $field LIKE :$paramKey";
                        $params[$paramKey] = "%$searchValue%";
                    }
                }
            }
        }

        $kalanSql = $isSayacDepo ? $this->sayacDepoKalanJoinIfadesi() : $this->kalanMiktarSql();
        $statusFilter = $request['status_filter'] ?? null;
        if (!empty($statusFilter)) {
            if ($statusFilter === 'bosta' || $statusFilter === 'yeni') {
                $searchWhere .= " AND (
                    $kalanSql
                ) > 0
                    AND LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE '%hurda%'
                    AND LOWER(TRIM(COALESCE(d.demirbas_adi, ''))) NOT LIKE '%hurda%'
                    AND LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE 'kaskiye%'";
            } elseif ($statusFilter === 'zimmetli') {
                $searchWhere .= " AND (
                    $kalanSql
                ) < COALESCE(d.miktar, 1)
                    AND LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE '%hurda%'
                    AND LOWER(TRIM(COALESCE(d.demirbas_adi, ''))) NOT LIKE '%hurda%'
                    AND LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE 'kaskiye%'";
            } elseif ($statusFilter === 'hurda') {
                $searchWhere .= " AND (LOWER(TRIM(COALESCE(d.durum, ''))) LIKE '%hurda%' OR LOWER(TRIM(COALESCE(d.demirbas_adi, ''))) LIKE '%hurda%')";
            } elseif ($statusFilter === 'kaskiye') {
                $searchWhere .= " AND (LOWER(TRIM(COALESCE(d.durum, ''))) LIKE 'kaskiye%' OR d.lokasyon = 'kaski')";
            }
        }

        $inventoryKatAdi = $request['inventory_kat_adi'] ?? null;
        $inventoryType = $request['inventory_type'] ?? null;

        if (!empty($inventoryKatAdi) && !empty($inventoryType)) {
            $searchWhere .= " AND k.tur_adi = :inv_kat";
            $params['inv_kat'] = $inventoryKatAdi;

            if ($inventoryType === 'bosta') {
                $searchWhere .= " AND (
                    $kalanSql
                ) > 0";
            } elseif ($inventoryType === 'zimmetli') {
                $searchWhere .= " AND (
                    $kalanSql
                ) < COALESCE(d.miktar, 1) AND d.durum NOT IN ('arizali', 'hurda')";
            } elseif ($inventoryType === 'arizali') {
                $searchWhere .= " AND LOWER(d.durum) = 'arizali'";
            } elseif ($inventoryType === 'hurda') {
                $searchWhere .= " AND LOWER(d.durum) LIKE '%hurda%'";
            }
        }

        return [
            'from' => $fromSql,
            'where' => $whereSql,
            'search' => $searchWhere,
            'params' => $params,
            'order_map' => $colMapOrder,
            'kalan_sql' => $kalanSql,
        ];
    }

    /**
     * Seri numarası çakışma kontrolü
     */
    public function checkSeriNo($seri_no, $exclude_id = null)
    {
        if (empty($seri_no)) return false;

        $sql = "SELECT id FROM {$this->table} WHERE seri_no = ? AND silinme_tarihi IS NULL";
        $params = [$seri_no];

        if ($exclude_id) {
            $sql .= " AND id != ?";
            $params[] = $exclude_id;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }
    /**
     * Filtrelenmiş tüm kayıtların ID'lerini getirir
     */
    public function getFilteredIds($request, $tab = 'demirbas')
    {
        $search = $request['search_val'] ?? null;
        
        $fromSql = " FROM {$this->table} d
                    LEFT JOIN tanimlamalar k ON d.kategori_id = k.id AND k.grup = 'demirbas_kategorisi'";

        $whereSql = " WHERE d.firma_id = :firma_id";
        $params = ['firma_id' => $_SESSION['firma_id']];

        // Tab filtremesi
        $sayacCondition = "(LOWER(k.tur_adi) LIKE '%sayaç%' OR LOWER(k.tur_adi) LIKE '%sayac%')";
        $aparatCondition = "(LOWER(k.tur_adi) LIKE '%aparat%' OR k.id = 645)";

        if ($tab === 'sayac' || $tab === 'sayac_bizim_depo') {
            $whereSql .= " AND " . $sayacCondition;
            if ($tab === 'sayac_bizim_depo') {
                $whereSql .= " AND d.lokasyon = 'bizim_depo' AND LOWER(d.durum) != 'personelde'";
            }
        } elseif ($tab === 'aparat') {
            $whereSql .= " AND " . $aparatCondition;
        } else {
            $baseWhere = " AND d.silinme_tarihi IS NULL";
            if ($tab === 'demirbas') {
                $whereSql .= " AND NOT " . $sayacCondition . " AND NOT " . $aparatCondition;
            }
        }

        $searchWhere = "";

        // Global Arama
        if (!empty($search)) {
            $searchWhere .= " AND (d.demirbas_no LIKE :search 
                            OR d.demirbas_adi LIKE :search 
                            OR k.tur_adi LIKE :search
                            OR d.marka LIKE :search
                            OR d.model LIKE :search
                            OR d.seri_no LIKE :search)";
            $params['search'] = "%$search%";
        }

        // Sütun Bazlı Arama
        if ($tab === 'demirbas') {
            $colSearchMap = [
                2 => 'd.demirbas_no',
                3 => 'k.tur_adi',
                4 => 'd.demirbas_adi',
                5 => 'CONCAT_WS(" ", d.marka, d.model, d.seri_no)',
                7 => 'd.durum',
                8 => 'd.edinme_tutari',
                9 => 'DATE_FORMAT(d.edinme_tarihi, "%d.%m.%Y")'
            ];
        } else {
            $colSearchMap = [
                1 => 'd.demirbas_adi',
                2 => 'CONCAT_WS(" ", d.marka, d.model)',
                3 => 'd.seri_no',
                5 => 'd.durum',
                6 => 'd.edinme_tarihi'
            ];
        }

        $column_searches = $request['column_searches'] ?? [];
        if (!empty($column_searches)) {
            foreach ($column_searches as $colIdx => $searchValue) {
                if (!empty($searchValue) && isset($colSearchMap[$colIdx])) {
                    $field = $colSearchMap[$colIdx];
                    $paramKey = "col_search_" . $colIdx;

                    if (strpos($searchValue, ':') !== false) {
                        list($mode, $val) = explode(':', $searchValue, 2);
                        $vals = explode('|', $val);
                        $val = $vals[0];
                        $val2 = isset($vals[1]) ? $vals[1] : null;

                        if ($val !== '' || $val2 !== null || in_array($mode, ['multi', 'null', 'not_null'])) {
                            
                            if (($tab === 'demirbas' && $colIdx == 9) || ($tab === 'sayac' && $colIdx == 8) || ($tab === 'aparat' && $colIdx == 8)) {
                                $field = 'd.edinme_tarihi';
                            }
                            $isDateColumn = ($field === 'd.edinme_tarihi');

                            if ($isDateColumn) {
                                if ($val && strpos($val, '.') !== false) $val = \App\Helper\Date::Ymd($val, 'Y-m-d');
                                if ($val2 && strpos($val2, '.') !== false) $val2 = \App\Helper\Date::Ymd($val2, 'Y-m-d');
                            }

                            switch ($mode) {
                                case 'multi':
                                    if (!empty($vals)) {
                                        $orConditions = [];
                                        foreach ($vals as $vIdx => $v) {
                                            $vParam = $paramKey . "_" . $vIdx;
                                            if ($v === '(Boş)') {
                                                $orConditions[] = "($field IS NULL OR $field = '' OR $field = '0000-00-00')";
                                            } else {
                                                if ($isDateColumn && strpos($v, '.') !== false) {
                                                    $v = \App\Helper\Date::Ymd($v, 'Y-m-d');
                                                    $orConditions[] = "$field = :$vParam";
                                                    $params[$vParam] = $v;
                                                } else {
                                                    $orConditions[] = "$field LIKE :$vParam";
                                                    $params[$vParam] = "%$v%";
                                                }
                                            }
                                        }
                                        $searchWhere .= " AND (" . implode(" OR ", $orConditions) . ")";
                                    }
                                    break;
                                case 'contains': $searchWhere .= " AND $field LIKE :$paramKey"; $params[$paramKey] = "%$val%"; break;
                                case 'not_contains': $searchWhere .= " AND $field NOT LIKE :$paramKey"; $params[$paramKey] = "%$val%"; break;
                                case 'starts_with': $searchWhere .= " AND $field LIKE :$paramKey"; $params[$paramKey] = "$val%"; break;
                                case 'ends_with': $searchWhere .= " AND $field LIKE :$paramKey"; $params[$paramKey] = "%$val"; break;
                                case 'equals': $searchWhere .= " AND $field = :$paramKey"; $params[$paramKey] = $val; break;
                                case 'not_equals': $searchWhere .= " AND $field != :$paramKey"; $params[$paramKey] = $val; break;
                                case 'before': $searchWhere .= " AND $field < :$paramKey"; $params[$paramKey] = $val; break;
                                case 'after': $searchWhere .= " AND $field > :$paramKey"; $params[$paramKey] = $val; break;
                                case 'between':
                                    if ($val && $val2) {
                                        $p1 = $paramKey . "_1"; $p2 = $paramKey . "_2";
                                        $searchWhere .= " AND $field BETWEEN :$p1 AND :$p2";
                                        $params[$p1] = $val; $params[$p2] = $val2;
                                    }
                                    break;
                                case 'null': $searchWhere .= " AND ($field IS NULL OR $field = '' OR $field = '0000-00-00')"; break;
                                case 'not_null': $searchWhere .= " AND $field IS NOT NULL AND $field != '' AND $field != '0000-00-00'"; break;
                            }
                        }
                    } else {
                        $searchWhere .= " AND $field LIKE :$paramKey";
                        $params[$paramKey] = "%$searchValue%";
                    }
                }
            }
        }

        // Durum Filtresi
        $statusFilter = $request['status_filter'] ?? null;
        if (!empty($statusFilter)) {
            if ($statusFilter === 'bosta' || $statusFilter === 'yeni') {
                $searchWhere .= " AND (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0)) > 0 
                    AND LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE '%hurda%' 
                    AND LOWER(TRIM(COALESCE(d.demirbas_adi, ''))) NOT LIKE '%hurda%'
                    AND LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE 'kaskiye%'";
            } elseif ($statusFilter === 'zimmetli') {
                $searchWhere .= " AND (COALESCE(d.miktar, 1) - COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'zimmet' AND h2.silinme_tarihi IS NULL), 0) + COALESCE((SELECT SUM(h2.miktar) FROM demirbas_hareketler h2 WHERE h2.demirbas_id = d.id AND h2.hareket_tipi = 'iade' AND (h2.aciklama LIKE '[DEPO_IADE]%' OR h2.aciklama LIKE '[IADE]%' OR h2.aciklama IS NULL OR h2.aciklama = '') AND h2.silinme_tarihi IS NULL), 0)) < COALESCE(d.miktar, 1) 
                    AND LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE '%hurda%' 
                    AND LOWER(TRIM(COALESCE(d.demirbas_adi, ''))) NOT LIKE '%hurda%'
                    AND LOWER(TRIM(COALESCE(d.durum, ''))) NOT LIKE 'kaskiye%'";
            } elseif ($statusFilter === 'hurda') {
                $searchWhere .= " AND (LOWER(TRIM(COALESCE(d.durum, ''))) LIKE '%hurda%' OR LOWER(TRIM(COALESCE(d.demirbas_adi, ''))) LIKE '%hurda%')";
            } elseif ($statusFilter === 'kaskiye') {
                $searchWhere .= " AND (LOWER(TRIM(COALESCE(d.durum, ''))) LIKE 'kaskiye%' OR d.lokasyon = 'kaski')";
            }
        }

        $finalSql = "SELECT d.id" . $fromSql . $whereSql . $searchWhere;
        $stmt = $this->db->prepare($finalSql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
