<?php

namespace App\Model;

use App\Model\Model;
use PDO;

class EndeksOkumaModel extends Model
{
    protected $table = 'endeks_okuma';

    public const NORMAL_DURUM_KALIPLARI = [
        'goturu sarfiyat',
        'kullanilmiyor',
        'normal devir',
        'sayac kirli',
        'sayac okunamiyor(kirli)',
        'sayac okunamiyor (kirli)',
        'sarfiyat yok',
        'sayacin cami kirik',
        'sayac bozuk',
        'sayac normal',
        'sayac patlak',
        'sayac ters',
        'sayac yok',
        'ters devir',
        'okuma kapali(ok)',
        'okuma kapali (ok)',
    ];

    public const KIYAS_DURUM_KALIPLARI = ['evde yok'];

    public function __construct($table = null)
    {
        if ($table) $this->table = $table;
        parent::__construct($this->table);
    }

    public function getSummaryDetailedByRange($startDate, $endDate, $personelId = '', $region = '', $defter = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $sql = "SELECT t.personel_id, t.ekip_kodu_id, def.tur_adi as ekip_kodu, t.tarih, SUM(t.okunan_abone_sayisi) as toplam 
                FROM $this->table t
                LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                WHERE t.firma_id = ? AND t.tarih BETWEEN ? AND ? AND t.silinme_tarihi IS NULL";
        $params = [$firmaId, $startDate, $endDate];

        if ($personelId) {
            $sql .= " AND t.personel_id = ?";
            $params[] = $personelId;
        }
        if ($region) {
            $sql .= " AND (t.bolge = ? OR def.ekip_bolge = ?)";
            $params[] = $region;
            $params[] = $region;
        }
        if ($defter) {
            $sql .= " AND t.defter = ?";
            $params[] = $defter;
        }

        $sql .= " GROUP BY t.personel_id, t.ekip_kodu_id, def.tur_adi, t.tarih";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_OBJ);

        $summary = [];
        foreach ($results as $row) {
            $key = $row->ekip_kodu_id . '|' . $row->ekip_kodu;
            // Endeks okuma has only one "work result" name logically for the report
            $summary[$row->personel_id][$key][$row->tarih]['Endeks Okuma'] = (float) $row->toplam;
        }
        return $summary;
    }

    public function getSummaryByRange($startDate, $endDate, $personelId = '', $region = '', $defter = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $sql = "SELECT t.personel_id, t.ekip_kodu_id, def.tur_adi as ekip_kodu, t.tarih, SUM(t.okunan_abone_sayisi) as toplam 
                FROM $this->table t
                LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                WHERE t.firma_id = ? AND t.tarih BETWEEN ? AND ? AND t.silinme_tarihi IS NULL";
        $params = [$firmaId, $startDate, $endDate];

        if ($personelId) {
            $sql .= " AND t.personel_id = ?";
            $params[] = $personelId;
        }
        if ($region) {
            $sql .= " AND (t.bolge = ? OR def.ekip_bolge = ?)";
            $params[] = $region;
            $params[] = $region;
        }
        if ($defter) {
            $sql .= " AND t.defter = ?";
            $params[] = $defter;
        }

        $sql .= " GROUP BY t.personel_id, t.ekip_kodu_id, def.tur_adi, t.tarih";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $results = $stmt->fetchAll(PDO::FETCH_OBJ);

        $summary = [];
        foreach ($results as $row) {
            $key = $row->ekip_kodu_id . '|' . $row->ekip_kodu;
            $summary[$row->personel_id][$key][$row->tarih] = (float) $row->toplam;
        }
        return $summary;
    }

    public function getFiltered($startDate, $endDate, $personelId = '', $region = '', $defter = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $sql = "SELECT t.*, p.adi_soyadi as personel_adi, def.ekip_bolge,
                       tm.defter_mahalle as defter_adi
                FROM $this->table t 
                LEFT JOIN personel p ON t.personel_id = p.id 
                LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                LEFT JOIN (
                    SELECT tur_adi, defter_bolge, firma_id, MAX(defter_mahalle) as defter_mahalle
                    FROM tanimlamalar
                    WHERE grup = 'defter_kodu' AND silinme_tarihi IS NULL
                    GROUP BY tur_adi, defter_bolge, firma_id
                ) tm ON t.defter = tm.tur_adi 
                    AND t.bolge = tm.defter_bolge 
                    AND tm.firma_id = t.firma_id
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL";
        $params = [$firmaId];

        if ($startDate) {
            $sql .= " AND t.tarih >= ?";
            $params[] = \App\Helper\Date::convertExcelDate($startDate, 'Y-m-d') ?: $startDate;
        }
        if ($endDate) {
            $sql .= " AND t.tarih <= ?";
            $params[] = \App\Helper\Date::convertExcelDate($endDate, 'Y-m-d') ?: $endDate;
        }
        if ($personelId) {
            $sql .= " AND t.personel_id = ?";
            $params[] = $personelId;
        }
        if ($region) {
            $sql .= " AND (t.bolge = ? OR def.ekip_bolge = ?)";
            $params[] = $region;
            $params[] = $region;
        }
        if ($defter) {
            $sql .= " AND t.defter = ?";
            $params[] = $defter;
        }

        $sql .= " ORDER BY t.tarih DESC, t.id ASC";

        // DEBUG
        // file_put_contents(dirname(__DIR__, 2) . '/debug_sql.txt', "SQL: $sql\nParams: " . print_r($params, true) . "\n----------------\n", FILE_APPEND);

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Server-side DataTable için veri çekme
     */
    public function getDataTable($request, $startDate, $endDate, $personelId = '', $region = '', $defter = '', $mahalle = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;

        // 1. Create date range filtered subset table for fast DataTables
        $this->db->exec("DROP TEMPORARY TABLE IF EXISTS temp_endeks_range");

        // Index CREATE ile birlikte tanımlanır; ayrı ALTER TABLE geçici tabloyu
        // yeniden oluşturduğu için her istekte gereksiz maliyet çıkarıyordu.
        $rangeSql = "CREATE TEMPORARY TABLE temp_endeks_range (INDEX idx_range_tarih (tarih)) AS
            SELECT t.* FROM {$this->table} t
            WHERE t.firma_id = :firma_id AND t.silinme_tarihi IS NULL";
            
        $rangeParams = ['firma_id' => $firmaId];
        if ($startDate) {
            $rangeSql .= " AND t.tarih >= :start_date";
            $rangeParams['start_date'] = \App\Helper\Date::convertExcelDate($startDate, 'Y-m-d') ?: $startDate;
        }
        if ($endDate) {
            $rangeSql .= " AND t.tarih <= :end_date";
            $rangeParams['end_date'] = \App\Helper\Date::convertExcelDate($endDate, 'Y-m-d') ?: $endDate;
        }
        
        $rangeStmt = $this->db->prepare($rangeSql);
        foreach ($rangeParams as $k => $v) {
            $rangeStmt->bindValue(":$k", $v);
        }
        $rangeStmt->execute();

        // 2. Create temporary table for optimized joining of defter_mahalle
        $this->db->exec("DROP TEMPORARY TABLE IF EXISTS temp_defter_mahalle");
        $this->db->exec("CREATE TEMPORARY TABLE temp_defter_mahalle (INDEX idx_tm (tur_adi, defter_bolge, firma_id)) AS
            SELECT tur_adi, defter_bolge, firma_id, MAX(TRIM(defter_mahalle)) as defter_mahalle
            FROM tanimlamalar
            WHERE grup = 'defter_kodu' AND silinme_tarihi IS NULL
            GROUP BY tur_adi, defter_bolge, firma_id");

        // Temel sorgu
        $baseWhere = "1=1";
        $params = [];

        if ($personelId) {
            $baseWhere .= " AND t.personel_id = :personel_id";
            $params['personel_id'] = $personelId;
        }
        if ($region) {
            $baseWhere .= " AND (t.bolge = :region OR def.ekip_bolge = :region)";
            $params['region'] = $region;
        }
        if ($defter) {
            $baseWhere .= " AND t.defter = :defter";
            $params['defter'] = $defter;
        }
        if ($mahalle) {
            $baseWhere .= " AND tm.defter_mahalle = :mahalle";
            $params['mahalle'] = $mahalle;
        }

        // Toplam kayıt sayısı (filtresiz)
        $totalQuery = $this->db->prepare("SELECT COUNT(*) FROM temp_endeks_range t 
            LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id 
            LEFT JOIN temp_defter_mahalle tm ON t.defter = tm.tur_adi 
                AND t.bolge = tm.defter_bolge 
                AND tm.firma_id = t.firma_id
            WHERE $baseWhere");
        foreach ($params as $key => $val) {
            $totalQuery->bindValue(":$key", $val);
        }
        $totalQuery->execute();
        $recordsTotal = $totalQuery->fetchColumn();

        // Arama filtresi
        $searchWhere = "";
        if (!empty($request['search']['value'])) {
            $searchValue = "%" . $request['search']['value'] . "%";
            $searchWhere = " AND (
                t.bolge LIKE :search OR
                t.kullanici_adi LIKE :search OR
                p.adi_soyadi LIKE :search OR
                t.defter LIKE :search OR
                tm.defter_mahalle LIKE :search OR
                t.sayac_durum LIKE :search OR
                t.abone_no LIKE :search OR
                t.is_emri_no LIKE :search OR
                DATE_FORMAT(t.tarih, '%d.%m.%Y') LIKE :search
            )";
            $params['search'] = $searchValue;
        }

        // Sütun bazlı arama (Yeni tablo yapısına göre güncellendi)
        $colSearchMap = [
            0 => 'DATE_FORMAT(t.tarih, "%d.%m.%Y")',
            1 => 't.defter',
            2 => 'tm.defter_mahalle',
            3 => 't.bolge',
            4 => 'def.tur_adi', // Ekip No
            5 => 'p.adi_soyadi',
            6 => 't.okunan_abone_sayisi',
            7 => 't.sayac_durum',
            8 => 't.abone_no',
            9 => 't.is_emri_no'
        ];

        if (isset($request['columns']) && is_array($request['columns'])) {
            foreach ($request['columns'] as $colIdx => $col) {
                if (!empty($col['search']['value']) && isset($colSearchMap[$colIdx])) {
                    $field = $colSearchMap[$colIdx];
                    $searchValue = $col['search']['value'];
                    $paramName = "col_search_" . $colIdx;

                    if (strpos($searchValue, ':') !== false) {
                        list($mode, $val) = explode(':', $searchValue, 2);
                        $vals = explode('|', $val);
                        $val = $vals[0];
                        $val2 = isset($vals[1]) ? $vals[1] : null;

                        if ($val !== '' || $val2 !== null || in_array($mode, ['null', 'not_null', 'multi'])) {
                            // Tarih sütunu dönüşümü
                            if ($colIdx == 0) {
                                if ($val && strpos($val, '.') !== false) $val = \App\Helper\Date::Ymd($val, 'Y-m-d');
                                if ($val2 && strpos($val2, '.') !== false) $val2 = \App\Helper\Date::Ymd($val2, 'Y-m-d');
                                // Eğer formatlıysa, orijinal alanı kullan (örn t.tarih)
                                if (strpos($field, 'DATE_FORMAT') !== false) {
                                    if (preg_match('/DATE_FORMAT\(([^,]+),/', $field, $m)) {
                                        $field = trim($m[1]);
                                    }
                                }
                            }

                            $dateCompareField = ($colIdx == 0) ? "DATE($field)" : $field;

                            switch ($mode) {
                                case 'multi':
                                    if (!empty($vals)) {
                                        $orConditions = [];
                                        foreach ($vals as $vIdx => $v) {
                                            $vParam = $paramName . "_" . $vIdx;
                                            if ($v === '(Boş)') {
                                                $orConditions[] = "($field IS NULL OR $field = '')";
                                            } else {
                                                if ($colIdx == 0 && strpos($v, '.') !== false) {
                                                    $v = \App\Helper\Date::Ymd($v, 'Y-m-d');
                                                    $orConditions[] = "$dateCompareField = :$vParam";
                                                    $params[$vParam] = $v;
                                                } else {
                                                    $orConditions[] = "$field LIKE :$vParam";
                                                    $params[$vParam] = "%$v%";
                                                }
                                            }
                                        }
                                        if (!empty($orConditions)) {
                                            $searchWhere .= " AND (" . implode(" OR ", $orConditions) . ")";
                                        }
                                    }
                                    break;
                                case 'contains':
                                    $searchWhere .= " AND $field LIKE :$paramName";
                                    $params[$paramName] = "%$val%";
                                    break;
                                case 'not_contains':
                                    $searchWhere .= " AND $field NOT LIKE :$paramName";
                                    $params[$paramName] = "%$val%";
                                    break;
                                case 'starts_with':
                                    $searchWhere .= " AND $field LIKE :$paramName";
                                    $params[$paramName] = "$val%";
                                    break;
                                case 'ends_with':
                                    $searchWhere .= " AND $field LIKE :$paramName";
                                    $params[$paramName] = "%$val";
                                    break;
                                case 'equals':
                                    $searchWhere .= " AND $dateCompareField = :$paramName";
                                    $params[$paramName] = $val;
                                    break;
                                case 'not_equals':
                                    $searchWhere .= " AND $dateCompareField != :$paramName";
                                    $params[$paramName] = $val;
                                    break;
                                case 'gt': case 'greater_than':
                                    $searchWhere .= " AND $field > :$paramName";
                                    $params[$paramName] = $val;
                                    break;
                                case 'lt': case 'less_than':
                                    $searchWhere .= " AND $field < :$paramName";
                                    $params[$paramName] = $val;
                                    break;
                                case 'gte': case 'greater_equal':
                                    $searchWhere .= " AND $field >= :$paramName";
                                    $params[$paramName] = $val;
                                    break;
                                case 'lte': case 'less_equal':
                                    $searchWhere .= " AND $field <= :$paramName";
                                    $params[$paramName] = $val;
                                    break;
                                case 'before':
                                    $searchWhere .= " AND $dateCompareField < :$paramName";
                                    $params[$paramName] = $val;
                                    break;
                                case 'after':
                                    $searchWhere .= " AND $dateCompareField > :$paramName";
                                    $params[$paramName] = $val;
                                    break;
                                case 'between':
                                    if ($val && $val2) {
                                        $p1 = $paramName . "_1";
                                        $p2 = $paramName . "_2";
                                        $searchWhere .= " AND $dateCompareField BETWEEN :$p1 AND :$p2";
                                        $params[$p1] = $val;
                                        $params[$p2] = $val2;
                                    }
                                    break;
                                case 'null':
                                    $searchWhere .= " AND ($field IS NULL OR $field = '')";
                                    break;
                                case 'not_null':
                                    $searchWhere .= " AND $field IS NOT NULL AND $field != ''";
                                    break;
                            }
                        }
                    } else {
                        // Normal arama fallback
                        $searchVal = "%" . $searchValue . "%";
                        $searchWhere .= " AND $field LIKE :$paramName";
                        $params[$paramName] = $searchVal;
                    }
                }
            }
        }

        // Filtrelenmiş kayıt sayısı
        $filteredQuery = $this->db->prepare("SELECT COUNT(*) FROM temp_endeks_range t 
            LEFT JOIN personel p ON t.personel_id = p.id 
            LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id 
            LEFT JOIN temp_defter_mahalle tm ON t.defter = tm.tur_adi 
                AND t.bolge = tm.defter_bolge 
                AND tm.firma_id = t.firma_id
            WHERE $baseWhere $searchWhere");
        foreach ($params as $key => $val) {
            $filteredQuery->bindValue(":$key", $val);
        }
        $filteredQuery->execute();
        $recordsFiltered = $filteredQuery->fetchColumn();

        // Sıralama (Yeni tablo yapısına göre güncellendi)
        $orderColumn = 't.tarih';
        $orderDir = 'DESC';
        $colMap = [
            0 => 't.tarih',
            1 => 't.defter',
            2 => 'tm.defter_mahalle',
            3 => 't.bolge',
            4 => 'def.tur_adi',
            5 => 'p.adi_soyadi',
            6 => 't.okunan_abone_sayisi',
            7 => 't.sayac_durum',
            8 => 't.abone_no',
            9 => 't.is_emri_no'
        ];
        if (isset($request['order'][0])) {
            $orderColIdx = $request['order'][0]['column'];
            $orderDir = strtoupper($request['order'][0]['dir']) === 'ASC' ? 'ASC' : 'DESC';
            if (isset($colMap[$orderColIdx])) {
                $orderColumn = $colMap[$orderColIdx];
            }
        }

        // Veri çekme (Ekip adı için tanimlamalar joinlendi)
        $sql = "SELECT t.*, p.adi_soyadi as personel_adi, def.tur_adi as ekip_kodu_adi, tm.defter_mahalle
                FROM temp_endeks_range t 
                LEFT JOIN personel p ON t.personel_id = p.id 
                LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                LEFT JOIN temp_defter_mahalle tm ON t.defter = tm.tur_adi 
                    AND t.bolge = tm.defter_bolge 
                    AND tm.firma_id = t.firma_id
                WHERE $baseWhere $searchWhere
                ORDER BY $orderColumn $orderDir";

        if (isset($request['length']) && (int)$request['length'] !== -1) {
            $sql .= " LIMIT :start, :length";
        }

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue(":$key", $val);
        }

        if (isset($request['length']) && (int)$request['length'] !== -1) {
            $stmt->bindValue(':start', (int) ($request['start'] ?? 0), PDO::PARAM_INT);
            $stmt->bindValue(':length', (int) ($request['length'] ?? 10), PDO::PARAM_INT);
        }
        $stmt->execute();
        $data = $stmt->fetchAll(PDO::FETCH_OBJ);

        return [
            "draw" => isset($request['draw']) ? intval($request['draw']) : 0,
            "recordsTotal" => intval($recordsTotal),
            "recordsFiltered" => intval($recordsFiltered),
            "data" => $data,
            "summary" => $this->getSayacDurumSummary($baseWhere, $searchWhere, $params)
        ];
    }

    /**
     * Sayaç durumlarına göre özet toplamları getirir (Aktif filtrelere uygun)
     */
    public function getSayacDurumSummary($baseWhere, $searchWhere, $params)
    {
        $table = 'temp_endeks_range';
        $sql = "SELECT UPPER(TRIM(t.sayac_durum)) as sayac_durum, 
                       COUNT(*) as adet, 
                       SUM(t.okunan_abone_sayisi) as toplam_abone
                FROM {$table} t
                LEFT JOIN personel p ON t.personel_id = p.id
                LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                LEFT JOIN temp_defter_mahalle tm ON t.defter = tm.tur_adi 
                    AND t.bolge = tm.defter_bolge 
                    AND tm.firma_id = t.firma_id
                WHERE $baseWhere $searchWhere
                GROUP BY UPPER(TRIM(t.sayac_durum))
                ORDER BY adet DESC";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            if ($key === 'start' || $key === 'length') continue;
            $stmt->bindValue(":$key", $val);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getDailyStats()
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $bugun = date('Y-m-d');

        $sql = "SELECT SUM(okunan_abone_sayisi) as toplam 
                FROM $this->table 
                WHERE firma_id = ? 
                AND tarih = ? 
                AND silinme_tarihi IS NULL";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$firmaId, $bugun]);
        $result = $stmt->fetch(PDO::FETCH_OBJ);
        return $result->toplam ?? 0;
    }

    public function getMonthlyStats(?string $baslangic = null, ?string $bitis = null)
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $buAy = $baslangic ?? date('Y-m-01');
        $sonGun = $bitis ?? date('Y-m-t');

        $sql = "SELECT SUM(okunan_abone_sayisi) as toplam 
                FROM $this->table 
                WHERE firma_id = ? 
                AND tarih >= ? AND tarih <= ?
                AND silinme_tarihi IS NULL";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$firmaId, $buAy, $sonGun]);
        $result = $stmt->fetch(PDO::FETCH_OBJ);
        return $result->toplam ?? 0;
    }

    public static function okumaTuru(?string $durum): string
    {
        $norm = strtr((string) $durum, [
            'İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u',
            'Ş' => 's', 'ş' => 's', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c',
        ]);
        $norm = trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($norm, 'UTF-8')));

        foreach (['normal' => self::NORMAL_DURUM_KALIPLARI, 'kiyas' => self::KIYAS_DURUM_KALIPLARI] as $tur => $kaliplar) {
            foreach ($kaliplar as $kalip) {
                if (str_contains($norm, $kalip)) {
                    return $tur;
                }
            }
        }

        return 'diger';
    }

    private function durumlariTureGoreGetir(int $firmaId, string $baslangic, string $bitis): array
    {
        $stmt = $this->db->prepare("SELECT DISTINCT sayac_durum FROM {$this->table}
                WHERE firma_id = ? AND tarih BETWEEN ? AND ? AND silinme_tarihi IS NULL AND sayac_durum IS NOT NULL");
        $stmt->execute([$firmaId, $baslangic, $bitis]);

        $gruplar = ['normal' => [], 'kiyas' => [], 'diger' => []];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $durum) {
            $gruplar[self::okumaTuru($durum)][] = $durum;
        }

        return $gruplar;
    }

    private function durumToplamSql(string $alan, string $miktar, array $durumlar): string
    {
        if ($durumlar === []) {
            return '0';
        }

        return "COALESCE(SUM(CASE WHEN {$alan} IN (" . implode(',', array_fill(0, count($durumlar), '?')) . ") THEN {$miktar} ELSE 0 END), 0)";
    }

    public function getOkumaTurStats(?string $baslangic = null, ?string $bitis = null): array
    {
        $stmt = $this->db->prepare("SELECT sayac_durum, COALESCE(SUM(okunan_abone_sayisi), 0) AS toplam
                FROM {$this->table}
                WHERE firma_id = ?
                AND tarih >= ? AND tarih <= ?
                AND silinme_tarihi IS NULL
                GROUP BY sayac_durum");
        $stmt->execute([$_SESSION['firma_id'] ?? 0, $baslangic ?? date('Y-m-01'), $bitis ?? date('Y-m-t')]);

        $sonuc = ['toplam' => 0, 'normal' => 0, 'kiyas' => 0, 'diger' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $row) {
            $adet = (int) $row->toplam;
            $sonuc['toplam'] += $adet;
            $sonuc[self::okumaTuru($row->sayac_durum)] += $adet;
        }

        return $sonuc;
    }

    /**
     * Dashboard kartı için aylık karşılaştırma (ayın günü bazlı)
     * Bugün ayın kaçıysa, önceki 2 ayda da o güne kadar olan veriyi karşılaştırır
     * @return array ['bolge' => [...], 'personel' => [...], 'periods' => [...], 'gun' => int]
     */
    public function getMonthlyComparisonByDay(): array
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        [$periods, $dayOfMonth] = $this->buildDayAlignedPeriods();

        $result = [
            'bolge' => [],
            'personel' => [],
            'periods' => $periods,
            'gun' => $dayOfMonth
        ];

        foreach ($periods as $idx => $period) {
            $durumlar = $this->durumlariTureGoreGetir((int) $firmaId, $period['start'], $period['end']);
            $normalSql = $this->durumToplamSql('t.sayac_durum', 't.okunan_abone_sayisi', $durumlar['normal']);
            $kiyasSql = $this->durumToplamSql('t.sayac_durum', 't.okunan_abone_sayisi', $durumlar['kiyas']);
            $sql = "SELECT t.personel_id, t.ekip_kodu_id, 
                        p.adi_soyadi as personel_adi,
                        def.tur_adi as ekip_adi,
                        def.ekip_bolge as bolge,
                        SUM(t.okunan_abone_sayisi) as toplam,
                        {$normalSql} as normal,
                        {$kiyasSql} as kiyas,
                        COUNT(DISTINCT t.tarih) as gun_sayisi
                    FROM {$this->table} t
                    LEFT JOIN personel p ON t.personel_id = p.id
                    LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                    WHERE t.firma_id = ? AND t.tarih BETWEEN ? AND ? AND t.silinme_tarihi IS NULL
                    GROUP BY t.personel_id, t.ekip_kodu_id, p.adi_soyadi, def.tur_adi, def.ekip_bolge";

            $stmt = $this->db->prepare($sql);
            $stmt->execute([...$durumlar['normal'], ...$durumlar['kiyas'], $firmaId, $period['start'], $period['end']]);
            $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

            $periodLabel = $period['label'];

            foreach ($rows as $row) {
                $diger = (int) $row->toplam - (int) $row->normal - (int) $row->kiyas;
                // Bölge bazlı
                $bolge = $row->bolge ?: 'TANIMSIZ';
                if (!isset($result['bolge'][$bolge])) {
                    $result['bolge'][$bolge] = ['periods' => [], 'personeller' => []];
                }
                if (!isset($result['bolge'][$bolge]['periods'][$periodLabel])) {
                    $result['bolge'][$bolge]['periods'][$periodLabel] = ['toplam' => 0, 'kiyas' => 0, 'diger' => 0, 'personel_sayisi' => 0, 'gun_sayisi' => 0];
                }
                $result['bolge'][$bolge]['periods'][$periodLabel]['toplam'] += (int) $row->toplam;
                $result['bolge'][$bolge]['periods'][$periodLabel]['kiyas'] += (int) $row->kiyas;
                $result['bolge'][$bolge]['periods'][$periodLabel]['diger'] += $diger;
                $result['bolge'][$bolge]['periods'][$periodLabel]['personel_sayisi']++;
                $result['bolge'][$bolge]['periods'][$periodLabel]['gun_sayisi'] = max(
                    $result['bolge'][$bolge]['periods'][$periodLabel]['gun_sayisi'],
                    (int) $row->gun_sayisi
                );

                // Personel bazlı (bölge altında)
                $pKey = $row->personel_id . '_' . $row->ekip_kodu_id;
                if (!isset($result['bolge'][$bolge]['personeller'][$pKey])) {
                    $result['bolge'][$bolge]['personeller'][$pKey] = [
                        'personel_adi' => $row->personel_adi ?: '-',
                        'ekip_adi' => $row->ekip_adi ?: '-',
                        'periods' => []
                    ];
                }
                $result['bolge'][$bolge]['personeller'][$pKey]['periods'][$periodLabel] = [
                    'toplam' => (int) $row->toplam,
                    'kiyas' => (int) $row->kiyas,
                    'diger' => $diger,
                    'gun_sayisi' => (int) $row->gun_sayisi
                ];

                // Personel düz liste
                if (!isset($result['personel'][$pKey])) {
                    $result['personel'][$pKey] = [
                        'personel_adi' => $row->personel_adi ?: '-',
                        'ekip_adi' => $row->ekip_adi ?: '-',
                        'bolge' => $bolge,
                        'periods' => []
                    ];
                }
                $result['personel'][$pKey]['periods'][$periodLabel] = [
                    'toplam' => (int) $row->toplam,
                    'kiyas' => (int) $row->kiyas,
                    'diger' => $diger,
                    'gun_sayisi' => (int) $row->gun_sayisi
                ];
            }
        }

        $currentPeriod = $periods[count($periods) - 1];

        $statusSql = "SELECT COALESCE(NULLIF(UPPER(TRIM(sayac_durum)), ''), 'BELİRTİLMEMİŞ') AS durum,
                             COUNT(*) AS kayit_sayisi,
                             COALESCE(SUM(okunan_abone_sayisi), 0) AS toplam
                      FROM {$this->table}
                      WHERE firma_id = ? AND tarih BETWEEN ? AND ? AND silinme_tarihi IS NULL
                      GROUP BY COALESCE(NULLIF(UPPER(TRIM(sayac_durum)), ''), 'BELİRTİLMEMİŞ')
                      ORDER BY toplam DESC";
        $statusStmt = $this->db->prepare($statusSql);
        $statusStmt->execute([$firmaId, $currentPeriod['start'], $currentPeriod['end']]);
        $result['status_distribution'] = array_map(static function ($row) {
            return [
                'durum' => (string) $row->durum,
                'tur' => self::okumaTuru($row->durum),
                'kayit_sayisi' => (int) $row->kayit_sayisi,
                'toplam' => (int) $row->toplam
            ];
        }, $statusStmt->fetchAll(PDO::FETCH_OBJ));

        $regionSql = "SELECT COALESCE(NULLIF(TRIM(def.ekip_bolge), ''), 'TANIMSIZ') AS bolge,
                             COUNT(*) AS kayit_sayisi,
                             COALESCE(SUM(t.okunan_abone_sayisi), 0) AS toplam
                      FROM {$this->table} t
                      LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                      WHERE t.firma_id = ? AND t.tarih BETWEEN ? AND ? AND t.silinme_tarihi IS NULL
                      GROUP BY COALESCE(NULLIF(TRIM(def.ekip_bolge), ''), 'TANIMSIZ')
                      ORDER BY toplam DESC";
        $regionStmt = $this->db->prepare($regionSql);
        $regionStmt->execute([$firmaId, $currentPeriod['start'], $currentPeriod['end']]);
        $result['region_distribution'] = array_map(static function ($row) {
            return [
                'bolge' => (string) $row->bolge,
                'kayit_sayisi' => (int) $row->kayit_sayisi,
                'toplam' => (int) $row->toplam
            ];
        }, $regionStmt->fetchAll(PDO::FETCH_OBJ));

        return $result;
    }

    private function buildDayAlignedPeriods(): array
    {
        $today = new \DateTime();
        $dayOfMonth = (int) $today->format('j'); // Ayın kaçı (1-31)

        $periods = [];
        $monthNamesTr = [
            1 => 'Ocak',
            2 => 'Şubat',
            3 => 'Mart',
            4 => 'Nisan',
            5 => 'Mayıs',
            6 => 'Haziran',
            7 => 'Temmuz',
            8 => 'Ağustos',
            9 => 'Eylül',
            10 => 'Ekim',
            11 => 'Kasım',
            12 => 'Aralık'
        ];

        // Son 3 ay (2 önceki ay + bu ay)
        for ($i = 2; $i >= 0; $i--) {
            $d = new \DateTime('first day of this month');
            if ($i > 0) {
                $d->modify("-{$i} months");
            }
            $year = $d->format('Y');
            $month = (int) $d->format('n');
            $monthPadded = $d->format('m');

            $start = "{$year}-{$monthPadded}-01";
            // O ayın gün sınırı: ayın gün sayısından fazla olamaz
            $daysInMonth = (int) $d->format('t');
            $maxDay = min($dayOfMonth, $daysInMonth);
            $end = "{$year}-{$monthPadded}-" . str_pad($maxDay, 2, '0', STR_PAD_LEFT);

            $periods[] = [
                'start' => $start,
                'end' => $end,
                'label' => $monthNamesTr[$month] . ' ' . $year,
                'short_label' => $monthNamesTr[$month],
                'is_current' => ($i === 0)
            ];
        }

        return [$periods, $dayOfMonth];
    }

    public function getScopedMonthlyComparisonByDay(int $firmaId, int $personelId, ?string $bolge = null): array
    {
        [$periods, $dayOfMonth] = $this->buildDayAlignedPeriods();

        $result = [
            'periods' => $periods,
            'gun' => $dayOfMonth,
            'personeller' => [],
        ];

        $scopeSql = $bolge !== null ? 'TRIM(def.ekip_bolge) = ?' : 't.personel_id = ?';
        $scopeParam = $bolge !== null ? $bolge : $personelId;

        $sql = "SELECT t.personel_id, t.ekip_kodu_id,
                    p.adi_soyadi AS personel_adi,
                    def.tur_adi AS ekip_adi,
                    SUM(t.okunan_abone_sayisi) AS toplam,
                    COUNT(DISTINCT t.tarih) AS gun_sayisi
                FROM {$this->table} t
                LEFT JOIN personel p ON t.personel_id = p.id
                LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                WHERE t.firma_id = ? AND t.tarih BETWEEN ? AND ? AND t.silinme_tarihi IS NULL
                  AND {$scopeSql}
                GROUP BY t.personel_id, t.ekip_kodu_id, p.adi_soyadi, def.tur_adi";
        $stmt = $this->db->prepare($sql);

        foreach ($periods as $period) {
            $stmt->execute([$firmaId, $period['start'], $period['end'], $scopeParam]);
            foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $row) {
                $pKey = $row->personel_id . '_' . $row->ekip_kodu_id;
                if (!isset($result['personeller'][$pKey])) {
                    $result['personeller'][$pKey] = [
                        'personel_adi' => $row->personel_adi ?: '-',
                        'ekip_adi' => $row->ekip_adi ?: '-',
                        'kendisi' => (int) $row->personel_id === $personelId,
                        'periods' => [],
                    ];
                }
                $result['personeller'][$pKey]['periods'][$period['label']] = [
                    'toplam' => (int) $row->toplam,
                    'gun_sayisi' => (int) $row->gun_sayisi,
                ];
            }
        }

        $result['personeller'] = array_values($result['personeller']);
        return $result;
    }

    /**
     * Karşılaştırma raporu için çoklu dönem verileri
     * @param array $periods [['start' => 'Y-m-d', 'end' => 'Y-m-d', 'label' => 'Ocak 2026'], ...]
     * @return array ['personel' => [...], 'bolge' => [...], 'firma' => [...]]
     */
    public function getComparisonByPeriods(array $periods, $region = ''): array
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $result = ['personel' => [], 'bolge' => [], 'firma' => []];

        foreach ($periods as $idx => $period) {
            $sql = "SELECT t.personel_id, t.ekip_kodu_id, 
                        p.adi_soyadi as personel_adi,
                        def.tur_adi as ekip_adi,
                        def.ekip_bolge as bolge,
                        SUM(t.okunan_abone_sayisi) as toplam,
                        COUNT(DISTINCT t.tarih) as gun_sayisi
                    FROM {$this->table} t
                    LEFT JOIN personel p ON t.personel_id = p.id
                    LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                    WHERE t.firma_id = ? AND t.tarih BETWEEN ? AND ? AND t.silinme_tarihi IS NULL";
            $params = [$firmaId, $period['start'], $period['end']];

            if ($region) {
                $sql .= " AND (t.bolge = ? OR def.ekip_bolge = ?)";
                $params[] = $region;
                $params[] = $region;
            }

            $sql .= " GROUP BY t.personel_id, t.ekip_kodu_id, p.adi_soyadi, def.tur_adi, def.ekip_bolge";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

            $periodLabel = $period['label'];
            $periodTotal = 0;
            $periodGun = 0;
            $periodPersonelSayisi = 0;

            foreach ($rows as $row) {
                $pKey = $row->personel_id . '_' . $row->ekip_kodu_id;

                // Personel bazlı
                if (!isset($result['personel'][$pKey])) {
                    $result['personel'][$pKey] = [
                        'personel_adi' => $row->personel_adi ?: '-',
                        'ekip_adi' => $row->ekip_adi ?: '-',
                        'bolge' => $row->bolge ?: '-',
                        'periods' => []
                    ];
                }
                $result['personel'][$pKey]['periods'][$periodLabel] = [
                    'toplam' => (int) $row->toplam,
                    'gun_sayisi' => (int) $row->gun_sayisi
                ];

                // Bölge bazlı
                $bolge = $row->bolge ?: 'TANIMSIZ';
                if (!isset($result['bolge'][$bolge])) {
                    $result['bolge'][$bolge] = ['periods' => []];
                }
                if (!isset($result['bolge'][$bolge]['periods'][$periodLabel])) {
                    $result['bolge'][$bolge]['periods'][$periodLabel] = ['toplam' => 0, 'personel_sayisi' => 0];
                }
                $result['bolge'][$bolge]['periods'][$periodLabel]['toplam'] += (int) $row->toplam;
                $result['bolge'][$bolge]['periods'][$periodLabel]['personel_sayisi']++;

                $periodTotal += (int) $row->toplam;
                $periodPersonelSayisi++;
            }

            // Firma toplam
            $result['firma'][$periodLabel] = [
                'toplam' => $periodTotal,
                'personel_sayisi' => $periodPersonelSayisi
            ];
        }

        return $result;
    }

    public function getDistinctTableValues($column, $startDate = '', $endDate = '')
    {
        $map = [
            'ekip_no' => ['def.tur_adi', 'LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id'],
            'personel_adi' => ['p.adi_soyadi', 'LEFT JOIN personel p ON t.personel_id = p.id'],
            'abone_no' => ['t.abone_no', ''],
            'is_emri_no' => ['t.is_emri_no', ''],
        ];
        if (!isset($map[$column])) {
            return [];
        }
        [$field, $join] = $map[$column];
        $params = [$_SESSION['firma_id'] ?? 0];
        $where = "t.firma_id = ? AND t.silinme_tarihi IS NULL AND $field IS NOT NULL AND TRIM($field) != ''";
        if ($startDate) {
            $where .= " AND t.tarih >= ?";
            $params[] = \App\Helper\Date::convertExcelDate($startDate, 'Y-m-d') ?: $startDate;
        }
        if ($endDate) {
            $where .= " AND t.tarih <= ?";
            $params[] = \App\Helper\Date::convertExcelDate($endDate, 'Y-m-d') ?: $endDate;
        }
        $sql = "SELECT DISTINCT TRIM($field) AS val FROM $this->table t $join WHERE $where ORDER BY val ASC LIMIT 5000";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getDistinctDefters()
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $sql = "SELECT DISTINCT TRIM(t.defter) as defter 
                FROM $this->table t 
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL 
                AND t.defter IS NOT NULL AND t.defter != '' 
                ORDER BY t.defter ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$firmaId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getDistinctBolges()
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $sql = "SELECT DISTINCT TRIM(t.bolge) as bolge 
                FROM $this->table t 
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL 
                AND t.bolge IS NOT NULL AND t.bolge != '' 
                ORDER BY t.bolge ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$firmaId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getDistinctSayacDurums()
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $sql = "SELECT DISTINCT TRIM(t.sayac_durum) as sayac_durum 
                FROM $this->table t 
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL 
                AND t.sayac_durum IS NOT NULL AND t.sayac_durum != '' 
                ORDER BY t.sayac_durum ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$firmaId]);
        // Bazen küçük harf/büyük harf karışıklığı olabiliyor, normalize edebiliriz ama 
        // kullanıcı veriyi olduğu gibi görmek isteyebilir. Yine de TRIM önemli.
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getDistinctMahalles()
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $sql = "SELECT DISTINCT TRIM(tm.defter_mahalle) as mahalle 
                FROM $this->table t 
                JOIN tanimlamalar tm ON t.defter = tm.tur_adi 
                    AND t.bolge = tm.defter_bolge 
                    AND tm.firma_id = t.firma_id
                WHERE t.firma_id = ? AND t.silinme_tarihi IS NULL 
                AND tm.grup = 'defter_kodu' AND tm.silinme_tarihi IS NULL
                AND tm.defter_mahalle IS NOT NULL AND tm.defter_mahalle != '' 
                ORDER BY mahalle ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$firmaId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getDenetimEkipGun($startDate, $endDate, $bolge = '', $ekipKoduId = '', $arama = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;

        $where = "t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ?";
        $params = [$firmaId, $startDate, $endDate];

        if ($bolge !== '') {
            $where .= " AND t.bolge = ?";
            $params[] = $bolge;
        }
        if ($ekipKoduId !== '') {
            $where .= " AND t.ekip_kodu_id = ?";
            $params[] = $ekipKoduId;
        }
        if ($arama !== '') {
            $where .= " AND (t.kullanici_adi LIKE ? OR def.tur_adi LIKE ? OR p.adi_soyadi LIKE ?)";
            $like = '%' . $arama . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql = "SELECT
                    t.ekip_kodu_id,
                    t.tarih,
                    MAX(def.tur_adi) as ekip_adi,
                    MAX(def.ekip_bolge) as tanimli_bolge,
                    MAX(t.kullanici_adi) as kullanici_adi,
                    GROUP_CONCAT(DISTINCT t.bolge ORDER BY t.bolge SEPARATOR ', ') as okunan_bolgeler,
                    GROUP_CONCAT(DISTINCT p.adi_soyadi ORDER BY p.adi_soyadi SEPARATOR ', ') as personeller,
                    COUNT(DISTINCT t.personel_id) as personel_sayisi,
                    COUNT(DISTINCT t.defter) as defter_sayisi,
                    COUNT(*) as kayit_sayisi,
                    SUM(t.okunan_abone_sayisi) as toplam_abone,
                    SUM(CASE WHEN t.sayac_durum IN ('SAYAÇ NORMAL','SARFIYAT YOK','GOTURU SARFIYAT','TERS DEVİR','NORMAL  DEVİR','NORMAL DEVİR','SAYAÇ TERS') THEN t.okunan_abone_sayisi ELSE 0 END) as okunan_abone,
                    SUM(CASE WHEN t.sayac_durum = 'EVDE YOK' THEN t.okunan_abone_sayisi ELSE 0 END) as evde_yok_abone,
                    SUM(CASE WHEN t.sayac_durum IN ('KULLANILMIYOR','OKUMA KAPALI(OK)','İPTAL(IP)','HESAP KESİM(HK)','ABONE BULUNAMIYOR') THEN t.okunan_abone_sayisi ELSE 0 END) as idari_abone,
                    SUM(CASE WHEN t.sayac_durum IN ('SAYAÇ BOZUK','SAYAÇ PATLAK','SAYAÇ OKUNAMIYOR(KİRLİ)','SAYAÇ YOK','SAYACIN CAMI KIRIK','DEPREMDE YIKILMIŞ') THEN t.okunan_abone_sayisi ELSE 0 END) as arizali_abone
                FROM {$this->table} t
                LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                LEFT JOIN personel p ON t.personel_id = p.id
                WHERE $where
                GROUP BY t.ekip_kodu_id, t.tarih
                ORDER BY t.tarih ASC, ekip_adi ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getDenetimSayacDurumKirilim($startDate, $endDate, $bolge = '', $ekipKoduId = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;

        $where = "t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ?";
        $params = [$firmaId, $startDate, $endDate];

        if ($bolge !== '') {
            $where .= " AND t.bolge = ?";
            $params[] = $bolge;
        }
        if ($ekipKoduId !== '') {
            $where .= " AND t.ekip_kodu_id = ?";
            $params[] = $ekipKoduId;
        }

        $sql = "SELECT t.ekip_kodu_id, t.tarih, TRIM(t.sayac_durum) as sayac_durum,
                       SUM(t.okunan_abone_sayisi) as adet
                FROM {$this->table} t
                WHERE $where
                GROUP BY t.ekip_kodu_id, t.tarih, TRIM(t.sayac_durum)
                ORDER BY adet DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getDenetimEkipDefterleri($startDate, $endDate, $bolge = '', $ekipKoduId = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;

        $where = "t.firma_id = ? AND t.silinme_tarihi IS NULL AND t.tarih BETWEEN ? AND ?";
        $params = [$firmaId, $startDate, $endDate];

        if ($bolge !== '') {
            $where .= " AND t.bolge = ?";
            $params[] = $bolge;
        }
        if ($ekipKoduId !== '') {
            $where .= " AND t.ekip_kodu_id = ?";
            $params[] = $ekipKoduId;
        }

        $sql = "SELECT t.ekip_kodu_id, t.tarih, t.bolge, TRIM(t.defter) as defter,
                       SUM(t.okunan_abone_sayisi) as adet
                FROM {$this->table} t
                WHERE $where AND t.defter IS NOT NULL AND t.defter != ''
                GROUP BY t.ekip_kodu_id, t.tarih, t.bolge, TRIM(t.defter)
                ORDER BY adet DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getDenetimTanimliEkipler()
    {
        $sql = "SELECT def.id, def.tur_adi, def.ekip_bolge,
                       GROUP_CONCAT(DISTINCT p.adi_soyadi ORDER BY p.adi_soyadi SEPARATOR ', ') as personeller
                FROM tanimlamalar def
                LEFT JOIN personel p ON p.ekip_no = def.id AND p.silinme_tarihi IS NULL
                WHERE def.grup = 'ekip_kodu' AND def.silinme_tarihi IS NULL
                GROUP BY def.id, def.tur_adi, def.ekip_bolge
                ORDER BY def.tur_adi ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Riski personelleri getirir
     * @param string $calcType 'total' (Toplam Abone) veya 'normal' (Sayaç Normal)
     * @param float $threshold Risk eşiği (0.6 = %60)
     */
    public function getRiskyPersonnel($startDate, $endDate, $region = '', $defter = '', $calcType = 'total', $threshold = 0.6)
    {
        $firmaId = $_SESSION['firma_id'] ?? 0;
        $params = ['firma_id' => $firmaId];

        $where = "t.firma_id = :firma_id AND t.silinme_tarihi IS NULL";

        if ($startDate) {
            $where .= " AND t.tarih >= :start_date";
            $params['start_date'] = \App\Helper\Date::convertExcelDate($startDate, 'Y-m-d') ?: $startDate;
        }
        if ($endDate) {
            $where .= " AND t.tarih <= :end_date";
            $params['end_date'] = \App\Helper\Date::convertExcelDate($endDate, 'Y-m-d') ?: $endDate;
        }
        if ($region) {
            $where .= " AND (t.bolge = :region OR def.ekip_bolge = :region)";
            $params['region'] = $region;
        }
        if ($defter) {
            $where .= " AND t.defter = :defter";
            $params['defter'] = $defter;
        }

        $denominator = ($calcType === 'normal') ? 'normal_sayisi' : 'toplam_abone_sayisi';

        $sql = "SELECT * FROM (
                    SELECT 
                        t.personel_id,
                        t.ekip_kodu_id,
                        p.adi_soyadi as personel_adi,
                        p.resim_yolu as personel_resim,
                        def.tur_adi as ekip_adi,
                        def.ekip_bolge as bolge,
                        SUM(t.okunan_abone_sayisi) as toplam_abone_sayisi,
                        SUM(CASE WHEN t.sayac_durum LIKE '%NORMAL%' THEN t.okunan_abone_sayisi ELSE 0 END) as normal_sayisi,
                        SUM(CASE WHEN (t.sayac_durum LIKE '%EVDE YOK%' OR t.sayac_durum LIKE '%KULLANILMIYOR%') THEN t.okunan_abone_sayisi ELSE 0 END) as evde_yok_sayisi
                    FROM {$this->table} t
                    LEFT JOIN personel p ON t.personel_id = p.id
                    LEFT JOIN tanimlamalar def ON t.ekip_kodu_id = def.id
                    WHERE $where
                    GROUP BY t.personel_id, t.ekip_kodu_id, p.adi_soyadi, p.resim_yolu, def.tur_adi, def.ekip_bolge
                ) as sub
                WHERE $denominator > 0 AND (evde_yok_sayisi / $denominator) >= :threshold
                ORDER BY (evde_yok_sayisi / $denominator) DESC";

        $params['threshold'] = $threshold;

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue(":$key", $val);
        }
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Silinmiş (silinme_tarihi dolu olan) kayıt sayısını döner.
     *
     * @param int|null $firmaId
     * @return int
     */
    public function countDeletedRecords(?int $firmaId = null): int
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE silinme_tarihi IS NOT NULL";
        $params = [];
        if ($firmaId !== null && $firmaId > 0) {
            $sql .= " AND firma_id = ?";
            $params[] = $firmaId;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Silinmiş (silinme_tarihi dolu olan) kayıtları veritabanından kalıcı olarak (batch halinde) temizler.
     *
     * @param int $batchSize
     * @param int|null $firmaId
     * @return int Toplam silinen kayıt sayısı
     */
    public function purgeDeletedRecords(int $batchSize = 50000, ?int $firmaId = null): int
    {
        $totalDeleted = 0;
        $batchSize = max(1000, min(100000, $batchSize));

        $sql = "DELETE FROM {$this->table} WHERE silinme_tarihi IS NOT NULL";
        if ($firmaId !== null && $firmaId > 0) {
            $sql .= " AND firma_id = :firma_id";
        }
        $sql .= " LIMIT :limit";

        while (true) {
            $stmt = $this->db->prepare($sql);
            if ($firmaId !== null && $firmaId > 0) {
                $stmt->bindValue(':firma_id', $firmaId, PDO::PARAM_INT);
            }
            $stmt->bindValue(':limit', $batchSize, PDO::PARAM_INT);
            $stmt->execute();

            $deletedInBatch = $stmt->rowCount();
            $totalDeleted += $deletedInBatch;

            if ($deletedInBatch < $batchSize) {
                break;
            }
        }

        return $totalDeleted;
    }

    /**
     * Milyonlarca satırlık büyük tablolarda silinmiş kayıtları anında (Copy-Swap-Drop yöntemiyle) temizler.
     * Aktif kayıtları yeni bir geçici tabloya aktarır, tabloları atomik olarak takas eder ve eskiyi kaldırır.
     *
     * @return array ['deleted_count' => int, 'active_count' => int]
     */
    public function fastPurgeDeletedRecords(): array
    {
        $deletedBefore = $this->countDeletedRecords();
        if ($deletedBefore === 0) {
            $activeCount = (int) $this->db->query("SELECT COUNT(*) FROM {$this->table}")->fetchColumn();
            return ['deleted_count' => 0, 'active_count' => $activeCount];
        }

        $tempTable = "{$this->table}_purge_temp";
        $oldTable = "{$this->table}_purge_old";

        // 1. Varsa eski artık tabloları temizle
        $this->db->exec("DROP TABLE IF EXISTS `{$tempTable}`, `{$oldTable}`");

        // 2. Yeni tabloyu mevcut yapıyla aynı şekilde oluştur
        $this->db->exec("CREATE TABLE `{$tempTable}` LIKE `{$this->table}`");

        // 3. Yalnızca aktif (silinmemiş) kayıtları yeni tabloya aktar
        $this->db->exec("INSERT INTO `{$tempTable}` SELECT * FROM `{$this->table}` WHERE `silinme_tarihi` IS NULL");

        // 4. Atomik olarak tabloların isimlerini değiştir (sıfır kesinti)
        $this->db->exec("RENAME TABLE `{$this->table}` TO `{$oldTable}`, `{$tempTable}` TO `{$this->table}`");

        // 5. Eski silinmiş kayıtların olduğu tabloyu kaldır
        $this->db->exec("DROP TABLE IF EXISTS `{$oldTable}`");

        $activeAfter = (int) $this->db->query("SELECT COUNT(*) FROM {$this->table}")->fetchColumn();

        return [
            'deleted_count' => $deletedBefore,
            'active_count' => $activeAfter
        ];
    }
}
