<?php

namespace App\Model;

use App\Model\Model;
use App\Helper\Security;
use App\Helper\Helper;
use InvalidArgumentException;
use PDO;

class HakedisSozlesmeModel extends Model
{
    protected $table = 'hakedis_sozlesmeler';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    public function updateCari(int $sozlesmeId, int $firmaId, int $cariId): bool
    {
        $stmt = $this->db->prepare("UPDATE hakedis_sozlesmeler SET cari_id = ? WHERE id = ? AND firma_id = ? AND silinme_tarihi IS NULL");
        return $stmt->execute([$cariId, $sozlesmeId, $firmaId]);
    }

    public function ekle(array $data): int
    {
        $data['olusturma_tarihi'] = date('Y-m-d H:i:s');

        $kolonStmt = $this->db->prepare("SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = ? AND column_name = 'sozlesme_donem_id'");
        $kolonStmt->execute([$this->table]);
        if ((int) $kolonStmt->fetchColumn() > 0) {
            $donem = (new SozlesmeDonemModel())->getActiveDonem((int) $data['firma_id']);
            if (!$donem) {
                throw new InvalidArgumentException('Sözleşme kaydedebilmek için önce bir sözleşme dönemi tanımlayın.');
            }
            $data['sozlesme_donem_id'] = (int) $donem->id;
        }

        $kolonlar = implode(', ', array_keys($data));
        $degerler = ':' . implode(', :', array_keys($data));
        $stmt = $this->db->prepare("INSERT INTO {$this->table} ($kolonlar) VALUES ($degerler)");
        $stmt->execute($data);

        return (int) $this->db->lastInsertId();
    }

    public function kopyaTaslagi(int $sozlesmeId, int $firmaId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = ? AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$sozlesmeId, $firmaId]);
        $sozlesme = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$sozlesme) {
            return null;
        }

        $uzatimStmt = $this->db->prepare("SELECT onceki_bitis_tarihi, uzatim_gun FROM hakedis_sure_uzatimlari
            WHERE sozlesme_id = ? ORDER BY uzatim_no, id");
        $uzatimStmt->execute([$sozlesmeId]);
        $uzatimlar = $uzatimStmt->fetchAll(PDO::FETCH_ASSOC);
        if ($uzatimlar) {
            $sozlesme['isin_bitecegi_tarih'] = $uzatimlar[0]['onceki_bitis_tarihi'];
            if ($sozlesme['isin_suresi'] !== null) {
                $sozlesme['isin_suresi'] = max(0, (int) $sozlesme['isin_suresi'] - (int) array_sum(array_column($uzatimlar, 'uzatim_gun')));
            }
        }

        unset($sozlesme['id'], $sozlesme['firma_id'], $sozlesme['sozlesme_donem_id'], $sozlesme['olusturma_tarihi'], $sozlesme['silinme_tarihi']);
        $sozlesme['durum'] = 'aktif';
        foreach (['yuzde_yirmi_fazla_is', 'son_sure_uzatimi', 'gecici_kabul_tarihi', 'gecici_kabul_itibar_tarihi', 'gecici_kabul_onanma_tarihi'] as $alan) {
            $sozlesme[$alan] = null;
        }

        $kalemStmt = $this->db->prepare("SELECT k.id, k.poz_no, k.kalem_adi, k.birim, k.teklif_edilen_birim_fiyat,
                   k.miktari - COALESCE((
                       SELECT SUM(rk.degisim_miktari)
                       FROM hakedis_is_revizyon_kalemleri rk
                       INNER JOIN hakedis_is_revizyonlari r ON r.id = rk.revizyon_id
                       WHERE rk.kalem_id = k.id AND r.sozlesme_id = k.sozlesme_id
                   ), 0) AS sozlesme_ilk_miktari
            FROM hakedis_kalemleri k
            WHERE k.sozlesme_id = ? AND k.silinme_tarihi IS NULL
            ORDER BY k.id");
        $kalemStmt->execute([$sozlesmeId]);

        return ['data' => $sozlesme, 'kalemler' => $kalemStmt->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function ajaxList(array $params, int $firma_id): array
    {
        $draw = $params['draw'] ?? 0;
        $start = $params['start'] ?? 0;
        $length = $params['length'] ?? 10;
        $search = $params['search']['value'] ?? '';
        $orders = $params['order'] ?? [];
        $columns = $params['columns'] ?? [];

        $where = "s.firma_id = :firma_id AND s.silinme_tarihi IS NULL";
        $bindParams = [':firma_id' => $firma_id];

        // Durum Filtresi (Quick status filter)
        $status_filter = $params['status_filter'] ?? 'all';
        if ($status_filter === 'aktif') {
            $where .= " AND s.durum = 'aktif'";
        } elseif ($status_filter === 'tamamlandi') {
            $where .= " AND s.durum = 'tamamlandi'";
        } elseif ($status_filter === 'pasif') {
            $where .= " AND s.durum = 'pasif'";
        }

        // Genel Arama
        if (!empty($search)) {
            $where .= " AND (s.idare_adi LIKE :search OR s.isin_adi LIKE :search OR s.isin_yuklenicisi LIKE :search OR s.ihale_kayit_no LIKE :search)";
            $bindParams[':search'] = "%$search%";
        }

        // Sütun Bazlı Canlı Arama (Datatables Header Filters)
        if (!empty($columns)) {
            $colMap = [
                0 => 's.id',
                1 => 's.idare_adi',
                2 => 's.isin_adi',
                3 => 's.sozlesme_tarihi',
                4 => 's.isin_bitecegi_tarih',
                5 => 's.sozlesme_bedeli',
                10 => 's.durum'
            ];

            foreach ($columns as $i => $column) {
                if (!empty($column['search']['value']) && isset($colMap[$i])) {
                    $field = $colMap[$i];
                    $val = $column['search']['value'];
                    $paramName = "col_" . $i;

                    if (strpos($val, ':') !== false) {
                        list($mode, $filterVal) = explode(':', $val, 2);
                        $vals = explode('|', $filterVal);
                        $filterVal = $vals[0];

                        // Sayısal alan kontrolü
                        if ($field === 's.sozlesme_bedeli' || $field === 's.id') {
                            if (!in_array($mode, ['null', 'not_null'])) {
                                $filterVal = Helper::formattedMoneyToNumber($filterVal);
                            }
                        }

                        switch ($mode) {
                            case 'multi':
                                if (!empty($vals)) {
                                    $multiConditions = [];
                                    foreach ($vals as $vIdx => $v) {
                                        $vParam = $paramName . "_m_" . $vIdx;
                                        $multiConditions[] = "$field LIKE :$vParam";
                                        $bindParams[$vParam] = "%$v%";
                                    }
                                    $where .= " AND (" . implode(" OR ", $multiConditions) . ")";
                                }
                                break;
                            case 'contains':
                                $where .= " AND $field LIKE :$paramName";
                                $bindParams[$paramName] = "%$filterVal%";
                                break;
                            case 'not_contains':
                                $where .= " AND $field NOT LIKE :$paramName";
                                $bindParams[$paramName] = "%$filterVal%";
                                break;
                            case 'equals':
                                $where .= " AND $field = :$paramName";
                                $bindParams[$paramName] = $filterVal;
                                break;
                            case 'not_equals':
                                $where .= " AND $field != :$paramName";
                                $bindParams[$paramName] = $filterVal;
                                break;
                            case 'starts_with':
                                $where .= " AND $field LIKE :$paramName";
                                $bindParams[$paramName] = "$filterVal%";
                                break;
                            case 'ends_with':
                                $where .= " AND $field LIKE :$paramName";
                                $bindParams[$paramName] = "%$filterVal";
                                break;
                            case 'greater_than':
                                $where .= " AND $field > :$paramName";
                                $bindParams[$paramName] = $filterVal;
                                break;
                            case 'less_than':
                                $where .= " AND $field < :$paramName";
                                $bindParams[$paramName] = $filterVal;
                                break;
                            case 'greater_equal':
                                $where .= " AND $field >= :$paramName";
                                $bindParams[$paramName] = $filterVal;
                                break;
                            case 'less_equal':
                                $where .= " AND $field <= :$paramName";
                                $bindParams[$paramName] = $filterVal;
                                break;
                            case 'before':
                            case 'date_before':
                                $where .= " AND DATE($field) <= :$paramName";
                                $bindParams[$paramName] = date('Y-m-d', strtotime($filterVal));
                                break;
                            case 'after':
                            case 'date_after':
                                $where .= " AND DATE($field) >= :$paramName";
                                $bindParams[$paramName] = date('Y-m-d', strtotime($filterVal));
                                break;
                            case 'between':
                            case 'date_range':
                                if (count($vals) === 2) {
                                    $v1 = $paramName . "_1";
                                    $v2 = $paramName . "_2";
                                    $where .= " AND DATE($field) BETWEEN :$v1 AND :$v2";
                                    $bindParams[$v1] = date('Y-m-d', strtotime($vals[0]));
                                    $bindParams[$v2] = date('Y-m-d', strtotime($vals[1]));
                                }
                                break;
                            case 'null':
                                $where .= " AND ($field IS NULL OR $field = '')";
                                break;
                            case 'not_null':
                                $where .= " AND ($field IS NOT NULL AND $field != '')";
                                break;
                        }
                    } else {
                        $where .= " AND $field LIKE :$paramName";
                        $bindParams[$paramName] = "%$val%";
                    }
                }
            }
        }

        // Toplam Kayıt Sayısı
        $stmtTotal = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE firma_id = :firma_id AND silinme_tarihi IS NULL");
        $stmtTotal->execute([':firma_id' => $firma_id]);
        $totalCount = (int) $stmtTotal->fetchColumn();

        // Filtrelenmiş Kayıt Sayısı
        $stmtFiltered = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} s WHERE $where");
        foreach ($bindParams as $k => $v) {
            $stmtFiltered->bindValue($k, $v);
        }
        $stmtFiltered->execute();
        $filteredCount = (int) $stmtFiltered->fetchColumn();

        // Sıralama
        $orderQuery = "ORDER BY s.id DESC";
        if (!empty($orders)) {
            $orderArr = [];
            $colSortMap = [
                0 => 's.id',
                1 => 's.idare_adi',
                2 => 's.isin_adi',
                3 => 's.sozlesme_tarihi',
                4 => 's.isin_bitecegi_tarih',
                5 => 's.sozlesme_bedeli',
                10 => 's.durum'
            ];
            foreach ($orders as $order) {
                $colIdx = (int) ($order['column'] ?? 0);
                $colDir = strtolower($order['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
                if (isset($colSortMap[$colIdx])) {
                    $orderArr[] = "{$colSortMap[$colIdx]} $colDir";
                }
            }
            if (!empty($orderArr)) {
                $orderQuery = "ORDER BY " . implode(", ", $orderArr);
            }
        }

        // Ana Sorgu
        $sql = "SELECT s.* FROM {$this->table} s WHERE $where $orderQuery LIMIT :start, :length";
        $stmt = $this->db->prepare($sql);
        foreach ($bindParams as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':start', (int) $start, PDO::PARAM_INT);
        $stmt->bindValue(':length', (int) $length, PDO::PARAM_INT);
        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $donemModel = new HakedisDonemModel();
        $ozetler = $donemModel->ozetToplu($firma_id, array_column($data, 'id'));
        foreach ($data as &$satir) {
            $satir = array_merge($satir, $ozetler[(int) $satir['id']] ?? $donemModel->bosOzet());
        }
        unset($satir);

        return [
            "draw" => intval($draw),
            "recordsTotal" => $totalCount,
            "recordsFiltered" => $filteredCount,
            "data" => $data,
            "summary" => $this->summary($firma_id)
        ];
    }

    public function summary(int $firma_id): object
    {
        $sql = "SELECT 
                COUNT(id) as toplam_sozlesme,
                SUM(CASE WHEN durum = 'aktif' THEN 1 ELSE 0 END) as aktif_sayisi,
                SUM(CASE WHEN durum = 'tamamlandi' THEN 1 ELSE 0 END) as tamamlanan_sayisi,
                SUM(CASE WHEN durum = 'pasif' THEN 1 ELSE 0 END) as pasif_sayisi,
                COALESCE(SUM(sozlesme_bedeli), 0) as toplam_bedel,
                COALESCE(SUM(CASE WHEN durum = 'aktif' THEN sozlesme_bedeli ELSE 0 END), 0) as aktif_bedel,
                COALESCE(SUM(CASE WHEN durum = 'tamamlandi' THEN sozlesme_bedeli ELSE 0 END), 0) as tamamlanan_bedel,
                COALESCE(SUM(CASE WHEN durum = 'pasif' THEN sozlesme_bedeli ELSE 0 END), 0) as pasif_bedel
                FROM {$this->table}
                WHERE firma_id = :firma_id AND silinme_tarihi IS NULL";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':firma_id' => $firma_id]);
        $summary = $stmt->fetch(PDO::FETCH_OBJ);

        if (!$summary) {
            $summary = (object) [
                'toplam_sozlesme' => 0,
                'aktif_sayisi' => 0,
                'tamamlanan_sayisi' => 0,
                'pasif_sayisi' => 0,
                'toplam_bedel' => 0,
                'aktif_bedel' => 0,
                'tamamlanan_bedel' => 0,
                'pasif_bedel' => 0
            ];
        }

        $donemOzet = (new HakedisDonemModel())->firmaToplami($firma_id);
        foreach ($donemOzet as $k => $v) {
            $summary->$k = $v;
        }

        return $summary;
    }

    public function operasyonHedefleri(int $firma_id, array $pozNolar): ?array
    {
        if ($pozNolar === []) {
            return null;
        }

        $stmt = $this->db->prepare("SELECT id, isin_adi, sozlesme_tarihi, yer_teslim_tarihi, isin_bitecegi_tarih
            FROM {$this->table}
            WHERE firma_id = :firma_id AND durum = 'aktif' AND silinme_tarihi IS NULL
            ORDER BY sozlesme_tarihi DESC, id DESC
            LIMIT 1");
        $stmt->execute([':firma_id' => $firma_id]);
        $sozlesme = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$sozlesme) {
            return null;
        }

        $sozlesmeId = (int) $sozlesme['id'];
        $pozYer = implode(',', array_fill(0, count($pozNolar), '?'));
        $stmtKalem = $this->db->prepare("SELECT k.poz_no, k.miktari AS hedef, COALESCE(SUM(m.miktar), 0) AS hakedis
            FROM hakedis_kalemleri k
            LEFT JOIN (
                SELECT hm.kalem_id, hm.miktar
                FROM hakedis_miktarlari hm
                INNER JOIN hakedis_donemleri d ON d.id = hm.hakedis_donem_id
                WHERE d.sozlesme_id = ? AND d.silinme_tarihi IS NULL AND d.durum <> 'taslak'
            ) m ON m.kalem_id = k.id
            WHERE k.sozlesme_id = ? AND k.silinme_tarihi IS NULL AND k.poz_no IN ($pozYer)
            GROUP BY k.id, k.poz_no, k.miktari");
        $stmtKalem->execute(array_merge([$sozlesmeId, $sozlesmeId], array_values($pozNolar)));

        $kalemler = [];
        foreach ($stmtKalem->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $kalemler[(string) $row['poz_no']] = [
                'hedef' => (float) $row['hedef'],
                'hakedis' => (float) $row['hakedis'],
            ];
        }

        $stmtSon = $this->db->prepare("SELECT MAX(is_yapilan_ayin_son_gunu)
            FROM hakedis_donemleri
            WHERE sozlesme_id = :sozlesme_id AND silinme_tarihi IS NULL AND durum <> 'taslak'");
        $stmtSon->execute([':sozlesme_id' => $sozlesmeId]);
        $sozlesme['son_hakedis_bitis'] = $stmtSon->fetchColumn() ?: null;
        $sozlesme['kalemler'] = $kalemler;

        return $sozlesme;
    }
}
