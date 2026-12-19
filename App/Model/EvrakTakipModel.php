<?php

namespace App\Model;

use App\Model\Model;
use PDO;

class EvrakTakipModel extends Model
{
    protected $table = 'evrak_takip';

    public function __construct()
    {
        parent::__construct($this->table);
        $this->checkSchema();
    }

    private function checkSchema()
    {
        try {
            $cols = $this->db->query("SHOW COLUMNS FROM {$this->table}")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('tutar', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN tutar decimal(10,2) DEFAULT NULL AFTER ilgili_personel_id");
            }
            if (!in_array('plaka', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN plaka varchar(50) DEFAULT NULL AFTER tutar");
            }
            if (!in_array('ceza_tutari', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN ceza_tutari decimal(10,2) DEFAULT NULL AFTER tutar");
            }
            if (!in_array('ceza_hedef_tipi', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN ceza_hedef_tipi varchar(20) NOT NULL DEFAULT 'arac' AFTER ceza_tutari");
            }
            if (!in_array('ceza_personel_id', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN ceza_personel_id int DEFAULT NULL AFTER ceza_hedef_tipi");
            }
            if (!in_array('imza_kimin_adina_json', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN imza_kimin_adina_json text DEFAULT NULL AFTER imza_kullanici_ids");
            }
            if (!in_array('ust_yazi_gerekli_degil', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN ust_yazi_gerekli_degil tinyint(1) NOT NULL DEFAULT 0 AFTER aciklama");
            }
            if (!in_array('son_tarih', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN son_tarih date DEFAULT NULL AFTER tarih");
            }
            if (!in_array('cevap_metni', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN cevap_metni TEXT NULL AFTER cevap_tarihi");
            }
            $this->db->exec("CREATE TABLE IF NOT EXISTS evrak_takip_cevap_ekleri (
                id INT NOT NULL AUTO_INCREMENT, firma_id INT NOT NULL, evrak_id INT NOT NULL,
                dosya_adi VARCHAR(255) NOT NULL, dosya_yolu VARCHAR(555) NOT NULL, mime_tipi VARCHAR(120) NULL,
                dosya_boyutu INT NOT NULL DEFAULT 0, yukleyen_kullanici_id INT NULL,
                olusturma_tarihi DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, silinme_tarihi DATETIME NULL,
                PRIMARY KEY (id), KEY idx_cevap_ek_evrak (evrak_id, firma_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            if (!in_array('gelen_tur', $cols)) {
                $this->db->exec("ALTER TABLE {$this->table} ADD COLUMN gelen_tur ENUM('islem','bilgi') NOT NULL DEFAULT 'islem' AFTER evrak_tipi");
            }
        } catch (\Exception $e) {
            // Silent catch to prevent errors on strict environments
        }
    }

    /**
     * Firma bazlı tüm evrakları getirir
     */
    public function all()
    {
        $sql = $this->db->prepare("
            SELECT et.*, 
                   p1.adi_soyadi as personel_adi,
                   p2.adi_soyadi as ilgili_personel_adi
            FROM {$this->table} et
            LEFT JOIN personel p1 ON et.personel_id = p1.id
            LEFT JOIN personel p2 ON et.ilgili_personel_id = p2.id
            WHERE et.firma_id = :firma_id 
            AND et.silinme_tarihi IS NULL
            ORDER BY et.tarih DESC, et.id DESC
        ");
        $sql->execute(['firma_id' => $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    private static function approvalStatusFromLabel(string $label): string
    {
        $label = mb_strtoupper(trim($label), 'UTF-8');
        if (str_contains($label, 'ONAYLI')) return 'onaylandi';
        if (str_contains($label, 'ONAYDA') || str_contains($label, 'İMZANIZDA')) return 'onay_bekliyor';
        if (str_contains($label, 'TASLAK')) return 'taslak';
        return $label;
    }

    /**
     * DataTables sunucu taraflı evrak listesi.
     * Arama, kolon filtreleri, sıralama ve sayfalama veritabanında uygulanır.
     */
    public function ajaxList(array $params, int $firmaId, int $userId): array
    {
        $draw = max(0, (int) ($params['draw'] ?? 0));
        $start = max(0, (int) ($params['start'] ?? 0));
        $length = min(100, max(10, (int) ($params['length'] ?? 10)));
        $bindings = ['firma_id' => $firmaId];
        $where = ['et.firma_id = :firma_id', 'et.silinme_tarihi IS NULL'];
        $sevk = new EvrakSevkModel();
        $visibilityBindings = [];
        $visibilitySql = $sevk->visibilitySql('et', $visibilityBindings);
        $where[] = $visibilitySql;
        $bindings += $visibilityBindings;

        $globalSearch = trim((string) ($params['search']['value'] ?? ''));
        if ($globalSearch !== '') {
            $where[] = '(et.evrak_no LIKE :global_search OR et.karsi_evrak_no LIKE :global_search OR et.konu LIKE :global_search OR et.kurum_adi LIKE :global_search OR p1.adi_soyadi LIKE :global_search OR p2.adi_soyadi LIKE :global_search OR u.adi_soyadi LIKE :global_search OR u.user_name LIKE :global_search)';
            $bindings['global_search'] = '%' . $globalSearch . '%';
        }

        $contentSearch = trim((string) ($params['icerik_ara'] ?? ''));
        if ($contentSearch !== '') {
            $where[] = '(et.aciklama LIKE :content_search OR et.ilgiler LIKE :content_search OR et.ekler LIKE :content_search OR et.muhatap_alt_birim LIKE :content_search OR et.kep_mesaj_metni LIKE :content_search OR et.karsi_evrak_aciklama LIKE :content_search OR EXISTS (SELECT 1 FROM evrak_takip_ekleri eic WHERE eic.evrak_id = et.id AND eic.firma_id = et.firma_id AND eic.silinme_tarihi IS NULL AND eic.dosya_adi LIKE :content_search))';
            $bindings['content_search'] = '%' . addcslashes($contentSearch, '\\%_') . '%';
        }

        $kepStatusOrder = "(SELECT kd.delil_tur_id FROM kep_mesajlar km INNER JOIN kep_deliller kd ON kd.kep_mesaj_id = km.id WHERE km.evrak_id = et.id AND km.firm_id = et.firma_id AND km.deleted_at IS NULL AND km.yon = 'giden' ORDER BY kd.olay_zamani DESC, kd.id DESC LIMIT 1)";
        $columnMap = [1 => 'et.evrak_tipi', 2 => $kepStatusOrder, 3 => 'et.tarih', 4 => 'et.konu', 5 => 'et.kurum_adi', 6 => "COALESCE(NULLIF(u.adi_soyadi, ''), u.user_name)", 7 => 'p1.adi_soyadi', 8 => 'p2.adi_soyadi', 9 => 'et.cevap_verildi_mi', 10 => 'et.onay_durumu'];
        foreach ((array) ($params['columns'] ?? []) as $index => $column) {
            $rawValue = trim((string) ($column['search']['value'] ?? ''));
            if ($rawValue === '' || !isset($columnMap[$index])) continue;
            $mode = 'contains';
            $value = $rawValue;
            if (preg_match('/^([a-z_]+):(.*)$/s', $rawValue, $matches)) {
                $mode = $matches[1];
                $value = trim($matches[2]);
            }
            $key = 'column_' . $index;
            if ($mode === 'multi' && in_array((int) $index, [1, 2, 9, 10], true)) {
                $values = array_values(array_filter(explode('|', $value), static fn(string $item): bool => $item !== ''));
                if ($values === []) continue;
                if ((int) $index === 2) {
                    $kepCodes = ['KABUL EDİLDİ' => [10], "KEPHS'E AKTARILDI" => [20], 'İLETİLDİ' => [30], 'TESLİM EDİLDİ' => [40], 'TESLİM EDİLEMEDİ' => [41, 50], 'OKUNDU' => [60], 'İNDİRİLDİ' => [70]];
                    $kepClauses = [];
                    $kepIds = [];
                    $kepIdKeys = [];
                    foreach ($values as $label) {
                        if (isset($kepCodes[$label])) {
                            array_push($kepIds, ...$kepCodes[$label]);
                        } elseif ($label === 'DELİL ALINDI') {
                            $kepClauses[] = '(' . $kepStatusOrder . ' IS NOT NULL AND ' . $kepStatusOrder . ' NOT IN (10, 20, 30, 40, 41, 50, 60, 70))';
                        }
                    }
                    foreach (array_values(array_unique($kepIds)) as $idIndex => $kepId) {
                        $kepKey = $key . '_k' . $idIndex;
                        $bindings[$kepKey] = $kepId;
                        $kepIdKeys[] = ':' . $kepKey;
                    }
                    if (!empty($kepIdKeys)) $kepClauses[] = $kepStatusOrder . ' IN (' . implode(',', $kepIdKeys) . ')';
                    $where[] = $kepClauses ? '(' . implode(' OR ', $kepClauses) . ')' : '1 = 0';
                } elseif ((int) $index === 9) {
                    $replyClauses = [];
                    if (in_array('EVET', $values, true)) $replyClauses[] = 'et.cevap_verildi_mi = 1';
                    if (in_array('BEKLEMEDE', $values, true)) $replyClauses[] = "(et.evrak_tipi = 'gelen' AND et.gelen_tur = 'islem' AND (et.cevap_verildi_mi = 0 OR et.cevap_verildi_mi IS NULL))";
                    if (in_array('BİLGİ', $values, true) || in_array('BILGI', $values, true)) $replyClauses[] = "(et.evrak_tipi = 'gelen' AND et.gelen_tur = 'bilgi')";
                    if ($replyClauses) $where[] = '(' . implode(' OR ', $replyClauses) . ')';
                } else {
                    if ((int) $index === 1) $values = array_values(array_unique(array_map(static fn(string $item): string => str_starts_with(mb_strtoupper($item, 'UTF-8'), 'G') && str_contains(mb_strtoupper($item, 'UTF-8'), 'DEN') ? (mb_strtoupper($item, 'UTF-8') === 'GELEN' ? 'gelen' : 'giden') : mb_strtolower($item, 'UTF-8'), $values)));
                    if ((int) $index === 10) $values = array_values(array_unique(array_map(static fn(string $item): string => self::approvalStatusFromLabel($item), $values)));
                    $placeholders = [];
                    foreach ($values as $valueIndex => $selectedValue) {
                        $bindingKey = $key . '_' . $valueIndex;
                        $placeholders[] = ':' . $bindingKey;
                        $bindings[$bindingKey] = $selectedValue;
                    }
                    $where[] = $columnMap[$index] . ' IN (' . implode(',', $placeholders) . ')';
                }
            } elseif ((int) $index === 3) {
                $dateValues = explode('|', $value);
                $normalizeDate = static function (string $date): string {
                    $parts = preg_split('/[.\/\-]/', trim($date));
                    return count($parts) === 3 && strlen((string) $parts[0]) <= 2
                        ? sprintf('%04d-%02d-%02d', (int) $parts[2], (int) $parts[1], (int) $parts[0])
                        : trim($date);
                };
                if ($mode === 'null' || $mode === 'not_null') {
                    $where[] = $mode === 'null' ? 'et.tarih IS NULL' : 'et.tarih IS NOT NULL';
                } elseif ($mode === 'between' && count($dateValues) === 2) {
                    $where[] = 'et.tarih BETWEEN :' . $key . '_from AND :' . $key . '_to';
                    $bindings[$key . '_from'] = $normalizeDate($dateValues[0]);
                    $bindings[$key . '_to'] = $normalizeDate($dateValues[1]);
                } else {
                    $operator = $mode === 'before' ? '<' : ($mode === 'after' ? '>' : '=');
                    $where[] = 'et.tarih ' . $operator . ' :' . $key;
                    $bindings[$key] = $normalizeDate($value);
                }
            } elseif (in_array((int) $index, [1, 9, 10], true) && !in_array($mode, ['null', 'not_null'], true)) {
                $folded = strtolower(strtr($value, ['İ' => 'i', 'I' => 'i', 'ı' => 'i', 'Ş' => 's', 'ş' => 's', 'Ğ' => 'g', 'ğ' => 'g', 'Ü' => 'u', 'ü' => 'u', 'Ö' => 'o', 'ö' => 'o', 'Ç' => 'c', 'ç' => 'c']));
                $labels = match ((int) $index) {
                    1 => ['gelen' => 'gelen', 'giden' => 'giden'],
                    9 => ['evet' => 1, 'beklemede' => 0, 'bilgi' => 2],
                    default => ['onayli' => 'onaylandi', 'onayda' => 'onay_bekliyor', 'imzanizda' => 'onay_bekliyor', 'taslak' => 'taslak'],
                };
                $matched = [];
                foreach ($labels as $label => $target) {
                    if ($folded !== '' && str_contains($label, $folded)) {
                        $matched[] = $target;
                    }
                }
                $matched = array_values(array_unique($matched));
                if ($matched === []) {
                    $clause = '1 = 0';
                } elseif ((int) $index === 9) {
                    $parts = [];
                    if (in_array(1, $matched, true)) $parts[] = 'et.cevap_verildi_mi = 1';
                    if (in_array(0, $matched, true)) $parts[] = "(et.evrak_tipi = 'gelen' AND et.gelen_tur = 'islem' AND (et.cevap_verildi_mi = 0 OR et.cevap_verildi_mi IS NULL))";
                    if (in_array(2, $matched, true)) $parts[] = "(et.evrak_tipi = 'gelen' AND et.gelen_tur = 'bilgi')";
                    $clause = '(' . implode(' OR ', $parts) . ')';
                } else {
                    $holders = [];
                    foreach ($matched as $matchIndex => $target) {
                        $holders[] = ':' . $key . '_s' . $matchIndex;
                        $bindings[$key . '_s' . $matchIndex] = $target;
                    }
                    $clause = $columnMap[$index] . ' IN (' . implode(',', $holders) . ')';
                }
                $where[] = in_array($mode, ['not_contains', 'not_equals'], true) ? 'NOT (' . $clause . ')' : $clause;
            } else {
                if ($mode === 'null' || $mode === 'not_null') {
                    $where[] = $mode === 'null'
                        ? '(' . $columnMap[$index] . " IS NULL OR " . $columnMap[$index] . " = '')"
                        : '(' . $columnMap[$index] . " IS NOT NULL AND " . $columnMap[$index] . " <> '')";
                } else {
                    $operator = in_array($mode, ['not_contains', 'not_equals'], true) ? 'NOT LIKE' : 'LIKE';
                    $where[] = $columnMap[$index] . ' ' . $operator . ' :' . $key;
                    $bindings[$key] = match ($mode) {
                        'equals', 'not_equals' => $value,
                        'starts_with' => $value . '%',
                        'ends_with' => '%' . $value,
                        default => '%' . $value . '%',
                    };
                }
            }
        }

        $quickFilter = (string) ($params['quick_filter'] ?? 'all');
        if (in_array($quickFilter, ['gelen', 'giden'], true)) {
            $where[] = 'et.evrak_tipi = :quick_type';
            $bindings['quick_type'] = $quickFilter;
        } elseif ($quickFilter === 'cevap_bekleyen') {
            $where[] = "et.evrak_tipi = 'gelen' AND et.gelen_tur = 'islem' AND (et.cevap_verildi_mi = 0 OR et.cevap_verildi_mi IS NULL)";
        }
        if ((string) ($params['approval_filter'] ?? '') === 'tutanak') {
            $where[] = "EXISTS (SELECT 1 FROM personel_tutanaklari pt WHERE pt.evrak_takip_id = et.id AND pt.is_active = 1 AND pt.deleted_at IS NULL)";
        }
        $approvalFilter = ['bekleyen' => 'onay_bekliyor', 'onayli' => 'onaylandi', 'taslak' => 'taslak'][(string) ($params['approval_filter'] ?? '')] ?? null;
        if ($approvalFilter !== null) {
            $where[] = "et.evrak_tipi = 'giden' AND et.onay_durumu = :approval_filter";
            $bindings['approval_filter'] = $approvalFilter;
        }
        if (!empty($params['signature_only'])) {
            $where[] = "EXISTS (SELECT 1 FROM evrak_takip_onaylari mine WHERE mine.evrak_id = et.id AND mine.firma_id = et.firma_id AND mine.kullanici_id = :current_user AND mine.durum = 'bekliyor' AND mine.sira = (SELECT MIN(next_o.sira) FROM evrak_takip_onaylari next_o WHERE next_o.evrak_id = et.id AND next_o.firma_id = et.firma_id AND next_o.durum = 'bekliyor'))";
            $bindings['current_user'] = $userId;
        }

        $from = " FROM {$this->table} et
            LEFT JOIN personel p1 ON p1.id = et.personel_id AND p1.firma_id = et.firma_id
            LEFT JOIN personel p2 ON p2.id = et.ilgili_personel_id AND p2.firma_id = et.firma_id
            LEFT JOIN users u ON u.id = et.olusturan_kullanici_id AND u.silinme_tarihi IS NULL";
        $whereSql = ' WHERE ' . implode(' AND ', $where);
        $totalStmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} et WHERE et.firma_id = :firma_id AND et.silinme_tarihi IS NULL AND " . $visibilitySql);
        $totalStmt->execute(['firma_id' => $firmaId] + $visibilityBindings);
        $total = (int) $totalStmt->fetchColumn();
        $filteredStmt = $this->db->prepare('SELECT COUNT(*)' . $from . $whereSql);
        $filteredStmt->execute($bindings);
        $filtered = (int) $filteredStmt->fetchColumn();

        $orderColumn = (int) ($params['order'][0]['column'] ?? 3);
        $orderDirection = strtolower((string) ($params['order'][0]['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $orderMap = [1 => 'et.evrak_tipi', 2 => $kepStatusOrder, 3 => 'et.tarih', 4 => 'et.konu', 5 => 'et.kurum_adi', 6 => "COALESCE(NULLIF(u.adi_soyadi, ''), u.user_name)", 7 => 'p1.adi_soyadi', 8 => 'p2.adi_soyadi', 9 => 'et.cevap_verildi_mi', 10 => 'et.onay_durumu'];
        $orderBy = $orderMap[$orderColumn] ?? 'et.tarih';
        $sql = "SELECT et.*, p1.adi_soyadi AS personel_adi, p2.adi_soyadi AS ilgili_personel_adi,
                    COALESCE(NULLIF(u.adi_soyadi, ''), NULLIF(u.user_name, '')) AS islem_yapan_adi" . $from . $whereSql
            . " ORDER BY {$orderBy} {$orderDirection}, et.olusturma_tarihi {$orderDirection}, et.id {$orderDirection} LIMIT :start, :length";
        $stmt = $this->db->prepare($sql);
        foreach ($bindings as $key => $value) $stmt->bindValue(':' . $key, $value);
        $stmt->bindValue(':start', $start, PDO::PARAM_INT);
        $stmt->bindValue(':length', $length, PDO::PARAM_INT);
        $stmt->execute();
        return ['draw' => $draw, 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'rows' => $stmt->fetchAll(PDO::FETCH_OBJ), 'start' => $start];
    }

    public function getByPersonelAtama(int $personelId, int $firmaId): array
    {
        $bindings = ['firma_id' => $firmaId, 'personel_id' => $personelId, 'personel_id2' => $personelId, 'personel_id3' => $personelId];
        $visibilityBindings = [];
        $visibilitySql = (new EvrakSevkModel())->visibilitySql('et', $visibilityBindings);
        $bindings += $visibilityBindings;
        $stmt = $this->db->prepare("SELECT et.id, et.evrak_no, et.evrak_tipi, et.tarih, et.konu, et.kurum_adi,
                et.personel_id, et.ilgili_personel_id, et.onay_durumu
            FROM {$this->table} et
            WHERE et.firma_id = :firma_id AND et.silinme_tarihi IS NULL
              AND (et.personel_id = :personel_id OR et.ilgili_personel_id = :personel_id2)
              AND NOT EXISTS (SELECT 1 FROM personel_tutanaklari pt
                  WHERE pt.evrak_takip_id = et.id AND pt.personel_id = :personel_id3
                    AND pt.is_active = 1 AND pt.deleted_at IS NULL)
              AND {$visibilitySql}
            ORDER BY et.tarih DESC, et.id DESC LIMIT 200");
        $stmt->execute($bindings);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function countPendingSignatureForUser(int $userId): int
    {
        $sql = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} et
            WHERE et.firma_id = :firma_id AND et.silinme_tarihi IS NULL AND et.onay_durumu = 'onay_bekliyor'
              AND EXISTS (SELECT 1 FROM evrak_takip_onaylari mine
                WHERE mine.evrak_id = et.id AND mine.firma_id = et.firma_id AND mine.kullanici_id = :user_id
                  AND mine.durum = 'bekliyor' AND mine.sira = (SELECT MIN(next_o.sira) FROM evrak_takip_onaylari next_o
                    WHERE next_o.evrak_id = et.id AND next_o.firma_id = et.firma_id AND next_o.durum = 'bekliyor'))");
        $sql->execute(['firma_id' => (int) $_SESSION['firma_id'], 'user_id' => $userId]);
        return (int) $sql->fetchColumn();
    }

    public function pendingSignatureItemsForUser(int $userId, int $limit = 5): array
    {
        $sql = $this->db->prepare("SELECT et.id, et.konu, et.kurum_adi, et.tarih FROM {$this->table} et
            WHERE et.firma_id = :firma_id AND et.silinme_tarihi IS NULL AND et.onay_durumu = 'onay_bekliyor'
              AND EXISTS (SELECT 1 FROM evrak_takip_onaylari mine
                WHERE mine.evrak_id = et.id AND mine.firma_id = et.firma_id AND mine.kullanici_id = :user_id
                  AND mine.durum = 'bekliyor' AND mine.sira = (SELECT MIN(next_o.sira) FROM evrak_takip_onaylari next_o
                    WHERE next_o.evrak_id = et.id AND next_o.firma_id = et.firma_id AND next_o.durum = 'bekliyor'))
            ORDER BY et.tarih DESC, et.id DESC
            LIMIT :lim");
        $sql->bindValue(':firma_id', (int) $_SESSION['firma_id'], PDO::PARAM_INT);
        $sql->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $sql->bindValue(':lim', max(1, min(20, $limit)), PDO::PARAM_INT);
        $sql->execute();
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Tek evrak detayı
     */
    public function getById($id)
    {
        $sql = $this->db->prepare("
            SELECT et.*, 
                   p1.adi_soyadi as personel_adi,
                   p2.adi_soyadi as ilgili_personel_adi
            FROM {$this->table} et
            LEFT JOIN personel p1 ON et.personel_id = p1.id
            LEFT JOIN personel p2 ON et.ilgili_personel_id = p2.id
            WHERE et.id = :id 
            AND et.firma_id = :firma_id
            AND et.silinme_tarihi IS NULL
        ");
        $sql->execute([
            'id' => $id,
            'firma_id' => $_SESSION['firma_id']
        ]);
        $evrak = $sql->fetch(PDO::FETCH_OBJ);
        if ($evrak && !(new EvrakSevkModel())->canView($evrak)) {
            return false;
        }
        return $evrak;
    }

    public function getPersonelName(int $personelId): string
    {
        if ($personelId <= 0) {
            return '';
        }

        $sql = $this->db->prepare("
            SELECT adi_soyadi
            FROM personel
            WHERE id = :id
              AND firma_id = :firma_id
              AND silinme_tarihi IS NULL
            LIMIT 1
        ");
        $sql->execute([
            'id' => $personelId,
            'firma_id' => $_SESSION['firma_id'],
        ]);

        return (string) ($sql->fetchColumn() ?: '');
    }

    public function getActiveVehicles(): array
    {
        $sql = $this->db->prepare("
            SELECT id, plaka, marka, model
            FROM araclar
            WHERE firma_id = :firma_id
              AND silinme_tarihi IS NULL
            ORDER BY plaka ASC
        ");
        $sql->execute(['firma_id' => $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    public function findVehicleAssignment(string $plaka, string $tarih): object|false
    {
        $sql = $this->db->prepare("
            SELECT az.personel_id, p.adi_soyadi
            FROM arac_zimmetleri az
            INNER JOIN araclar a ON az.arac_id = a.id
            INNER JOIN personel p ON az.personel_id = p.id
            WHERE REPLACE(a.plaka, ' ', '') = REPLACE(:plaka, ' ', '')
              AND az.firma_id = :firma_id
              AND a.firma_id = :firma_id
              AND p.firma_id = :firma_id
              AND az.silinme_tarihi IS NULL
              AND a.silinme_tarihi IS NULL
              AND p.silinme_tarihi IS NULL
              AND az.zimmet_tarihi <= :tarih
              AND (az.iade_tarihi IS NULL OR az.iade_tarihi = '0000-00-00' OR az.iade_tarihi >= :tarih)
              AND az.durum != 'iptal'
            ORDER BY az.id DESC
            LIMIT 1
        ");
        $sql->execute([
            'plaka' => $plaka,
            'tarih' => $tarih,
            'firma_id' => $_SESSION['firma_id'],
        ]);
        return $sql->fetch(PDO::FETCH_OBJ);
    }

    public function getSigningUsers(): array
    {
        $sql = $this->db->prepare("
            SELECT id, adi_soyadi, COALESCE(NULLIF(unvani, ''), gorevi, '') AS imza_unvani, telefon, email_adresi
            FROM users
            WHERE silinme_tarihi IS NULL
              AND durum = 'Aktif'
              AND evrak_imza_yetkisi = 1
              AND owner_id = :owner_id
              AND (firma_ids IS NULL OR firma_ids = '' OR FIND_IN_SET(:firma_id, REPLACE(firma_ids, ' ', '')) > 0)
            ORDER BY adi_soyadi ASC
        ");
        $sql->execute([
            'owner_id' => (int) ($_SESSION['owner_id'] ?? 0),
            'firma_id' => (string) $_SESSION['firma_id'],
        ]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    public function getSigningUsersByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        $ids = array_slice($ids, 0, 3);
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = $this->db->prepare("
            SELECT id, adi_soyadi, COALESCE(NULLIF(unvani, ''), gorevi, '') AS imza_unvani, telefon, email_adresi
            FROM users
            WHERE id IN ({$placeholders})
              AND silinme_tarihi IS NULL
              AND durum = 'Aktif'
              AND evrak_imza_yetkisi = 1
              AND owner_id = ?
              AND (firma_ids IS NULL OR firma_ids = '' OR FIND_IN_SET(?, REPLACE(firma_ids, ' ', '')) > 0)
        ");
        $sql->execute(array_merge($ids, [
            (int) ($_SESSION['owner_id'] ?? 0),
            (string) $_SESSION['firma_id'],
        ]));
        $rows = $sql->fetchAll(PDO::FETCH_OBJ);
        $byId = [];
        foreach ($rows as $row) {
            $byId[(int) $row->id] = $row;
        }

        $ordered = [];
        foreach ($ids as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }
        return $ordered;
    }

    public const DEFAULT_SIGNERS_SETTING_KEY = 'giden_evrak_varsayilan_imzalar';

    /**
     * Kullanıcının (yoksa firmanın) giden evrak varsayılan imza yetkililerini döndürür.
     * Yalnızca hâlâ aktif ve imza yetkisi bulunan kullanıcılar listelenir.
     *
     * @return array<int, array{user_id: int, kimin_adina: string}>
     */
    public function getDefaultSigners(int $userId, int $firmaId): array
    {
        if ($userId <= 0 || $firmaId <= 0) {
            return [];
        }

        $settingsModel = new SettingsModel();
        $raw = $settingsModel->getSettingByUser(self::DEFAULT_SIGNERS_SETTING_KEY, $userId, $firmaId);
        if ($raw === null) {
            $raw = $settingsModel->getSettings(self::DEFAULT_SIGNERS_SETTING_KEY, $firmaId);
        }
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || $decoded === []) {
            return [];
        }

        $candidates = [];
        $seen = [];
        foreach ($decoded as $item) {
            if (!is_array($item)) {
                continue;
            }
            $uid = (int) ($item['user_id'] ?? 0);
            if ($uid <= 0 || isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $kiminAdina = trim((string) ($item['kimin_adina'] ?? ''));
            if (mb_strlen($kiminAdina, 'UTF-8') > 120) {
                $kiminAdina = mb_substr($kiminAdina, 0, 120, 'UTF-8');
            }
            $candidates[] = [
                'user_id' => $uid,
                'kimin_adina' => $kiminAdina,
            ];
            if (count($candidates) >= 3) {
                break;
            }
        }

        if ($candidates === []) {
            return [];
        }

        $validUsers = $this->getSigningUsersByIds(array_column($candidates, 'user_id'));
        $validMap = [];
        foreach ($validUsers as $u) {
            $validMap[(int) $u->id] = true;
        }

        $result = [];
        foreach ($candidates as $cand) {
            if (isset($validMap[$cand['user_id']])) {
                $result[] = $cand;
            }
        }

        return $result;
    }

    /**
     * Kullanıcının firma bazlı giden evrak varsayılan imza yetkililerini kaydeder veya temizler.
     *
     * @param array<int, array{user_id: int, kimin_adina?: string}> $signers
     * @return array{saved: array<int, array{user_id: int, kimin_adina: string}>, names: array<int, string>}
     */
    public function saveDefaultSigners(int $userId, int $firmaId, array $signers): array
    {
        if ($userId <= 0 || $firmaId <= 0) {
            throw new \RuntimeException('Geçersiz kullanıcı veya firma oturumu.');
        }

        $candidates = [];
        $seen = [];
        foreach ($signers as $item) {
            if (!is_array($item)) {
                continue;
            }
            $uid = (int) ($item['user_id'] ?? 0);
            if ($uid <= 0 || isset($seen[$uid])) {
                continue;
            }
            $seen[$uid] = true;
            $kiminAdina = trim((string) ($item['kimin_adina'] ?? ''));
            if (mb_strlen($kiminAdina, 'UTF-8') > 120) {
                $kiminAdina = mb_substr($kiminAdina, 0, 120, 'UTF-8');
            }
            $candidates[] = [
                'user_id' => $uid,
                'kimin_adina' => $kiminAdina,
            ];
            if (count($candidates) >= 3) {
                break;
            }
        }

        $clean = [];
        $names = [];
        if ($candidates !== []) {
            $validUsers = $this->getSigningUsersByIds(array_column($candidates, 'user_id'));
            $validMap = [];
            foreach ($validUsers as $u) {
                $validMap[(int) $u->id] = (string) $u->adi_soyadi;
            }
            foreach ($candidates as $cand) {
                if (isset($validMap[$cand['user_id']])) {
                    $clean[] = $cand;
                    $names[] = $validMap[$cand['user_id']];
                }
            }
            if ($clean === []) {
                throw new \RuntimeException('Seçilen imza yetkilileri geçerli veya aktif değil.');
            }
        }

        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new \RuntimeException('Varsayılan imza verisi hazırlanamadı.');
        }

        $settingsModel = new SettingsModel();
        if (!$settingsModel->upsertMultipleSettings([self::DEFAULT_SIGNERS_SETTING_KEY => $json], $firmaId, $userId)) {
            throw new \RuntimeException('Varsayılan imza yetkilileri kaydedilemedi.');
        }

        return [
            'saved' => $clean,
            'names' => $names,
        ];
    }

    public function resetApprovalWorkflow(int $evrakId, array $signerIds): void
    {
        $evrak = $this->getById($evrakId);
        if (!$evrak || ($evrak->onay_durumu ?? 'taslak') !== 'taslak') {
            throw new \RuntimeException('Onay süreci başlamış evrak değiştirilemez.');
        }
        $this->db->beginTransaction();
        try {
            $delete = $this->db->prepare('DELETE FROM evrak_takip_onaylari WHERE evrak_id = :evrak_id AND firma_id = :firma_id');
            $delete->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $insert = $this->db->prepare("INSERT INTO evrak_takip_onaylari (evrak_id, firma_id, kullanici_id, sira, durum) VALUES (:evrak_id, :firma_id, :kullanici_id, :sira, 'bekliyor')");
            $sira = 1;
            foreach (array_unique(array_map('intval', $signerIds)) as $signerId) {
                if ($signerId > 0) {
                    $insert->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id'], 'kullanici_id' => $signerId, 'sira' => $sira++]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function getApprovalState(int $evrakId): array
    {
        $sql = $this->db->prepare("SELECT o.kullanici_id, o.sira, o.durum, o.onay_tarihi, u.adi_soyadi
            FROM evrak_takip_onaylari o
            INNER JOIN users u ON u.id = o.kullanici_id
            WHERE o.evrak_id = :evrak_id AND o.firma_id = :firma_id
            ORDER BY o.sira ASC, o.id ASC");
        $sql->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getNextPendingSigner(int $evrakId): ?object
    {
        $sql = $this->db->prepare("SELECT o.kullanici_id, o.sira, u.adi_soyadi, u.email_adresi,
                COALESCE(NULLIF(u.unvani, ''), u.gorevi, '') AS imza_unvani
            FROM evrak_takip_onaylari o
            INNER JOIN users u ON u.id = o.kullanici_id
            WHERE o.evrak_id = :evrak_id AND o.firma_id = :firma_id AND o.durum = 'bekliyor'
            ORDER BY o.sira ASC, o.id ASC
            LIMIT 1");
        $sql->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
        return $sql->fetch(PDO::FETCH_OBJ) ?: null;
    }

    public function approveWithWorkflow(int $evrakId, int $userId, string $ipAddress): array
    {
        throw new \RuntimeException('Sanal onay devre dışıdır. Evrak akıllı kart ile PAdES olarak imzalanmalıdır.');
    }

    public function approveWithPades(int $evrakId, int $userId, string $ipAddress, string $pdfPath, string $pdfSha256, array $certificate, string $signatureMethod = 'akilli_kart'): array
    {
        $signatureMethod = $signatureMethod === 'mobil_imza' ? 'mobil_imza' : 'akilli_kart';
        $allowedApprovalTypes = $signatureMethod === 'mobil_imza' ? ['eimza', 'mobil_imza'] : ['eimza'];
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL FOR UPDATE");
            $lock->execute(['id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $evrak = $lock->fetch(PDO::FETCH_OBJ);
            if (!$evrak) {
                throw new \RuntimeException('Evrak bulunamadı.');
            }
            if (($evrak->onay_durumu ?? 'taslak') === 'onaylandi') {
                throw new \RuntimeException('Evrak daha önce onaylanmış.');
            }
            if (($evrak->onay_durumu ?? 'taslak') !== 'onay_bekliyor') {
                throw new \RuntimeException('Evrak henüz elektronik imza onayına sunulmamış.');
            }
            if (!in_array($evrak->onay_turu ?? 'eimza', $allowedApprovalTypes, true)) {
                throw new \RuntimeException(($evrak->onay_turu ?? '') === 'mobil_imza'
                    ? 'Bu evrak mobil imza onay akışındadır; Mobil İmza ile imzalayınız.'
                    : 'Bu evrak ıslak imza onay akışındadır; PAdES imzası uygulanamaz.');
            }
            $sirada = $this->getNextPendingSigner($evrakId);
            if (!$sirada) {
                throw new \RuntimeException('Bu evrak için bekleyen imza bulunmuyor.');
            }
            if ((int) $sirada->kullanici_id !== $userId) {
                throw new \RuntimeException('İmza sırası sizde değil. Sırada ' . $sirada->adi_soyadi . ' bulunuyor.');
            }
            $approve = $this->db->prepare("UPDATE evrak_takip_onaylari SET durum = 'onaylandi', onay_tarihi = NOW(), ip_adresi = :ip,
                imza_turu = 'PAdES-BES', imza_yontemi = :imza_yontemi, sertifika_ozne = :subject, sertifika_veren = :issuer,
                sertifika_seri_no = :serial, sertifika_parmak_izi = :fingerprint,
                sertifika_gecerlilik_baslangic = :valid_from, sertifika_gecerlilik_bitis = :valid_to,
                imzali_pdf_sha256 = :pdf_sha256, imza_dogrulama_durumu = 'dogrulandi'
                WHERE evrak_id = :evrak_id AND firma_id = :firma_id AND kullanici_id = :kullanici_id AND durum = 'bekliyor'");
            $approve->execute([
                'ip' => mb_substr($ipAddress, 0, 45), 'imza_yontemi' => $signatureMethod,
                'subject' => $certificate['subject'], 'issuer' => $certificate['issuer'],
                'serial' => $certificate['serial'], 'fingerprint' => $certificate['fingerprint'],
                'valid_from' => $certificate['valid_from'], 'valid_to' => $certificate['valid_to'], 'pdf_sha256' => $pdfSha256,
                'evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id'], 'kullanici_id' => $userId,
            ]);
            if ($approve->rowCount() !== 1) {
                throw new \RuntimeException('Bu evrak için bekleyen imza yetkiniz bulunmuyor.');
            }
            $count = $this->db->prepare("SELECT COUNT(*) toplam, SUM(durum = 'onaylandi') onaylanan FROM evrak_takip_onaylari WHERE evrak_id = :evrak_id AND firma_id = :firma_id");
            $count->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $state = $count->fetch(PDO::FETCH_ASSOC);
            $completed = (int) $state['toplam'] > 0 && (int) $state['toplam'] === (int) $state['onaylanan'];
            $update = $this->db->prepare("UPDATE {$this->table} SET onay_durumu = :durum,
                e_imza_onay_tarihi = IF(:tamamlandi, NOW(), NULL), e_imza_belge_ozeti = :ozet,
                pades_pdf_yolu = :pdf_yolu, pades_pdf_sha256 = :pdf_sha256
                WHERE id = :id AND firma_id = :firma_id");
            $update->execute([
                'durum' => $completed ? 'onaylandi' : 'onay_bekliyor',
                'tamamlandi' => $completed ? 1 : 0,
                'ozet' => self::belgeOzeti($evrak),
                'pdf_yolu' => $pdfPath,
                'pdf_sha256' => $pdfSha256,
                'id' => $evrakId,
                'firma_id' => $_SESSION['firma_id'],
            ]);
            $this->recordApprovalHistory($evrakId, 'onay_imzalandi', $userId, null, ($signatureMethod === 'mobil_imza' ? 'Mobil imza' : 'Akıllı kart') . ' ile imzalandı (' . (int) $state['onaylanan'] . '/' . (int) $state['toplam'] . ')', $ipAddress);
            if ($completed) {
                $this->recordApprovalHistory($evrakId, 'onay_tamamlandi', $userId, null, 'Tüm imzalar tamamlandı, evrak onaylandı', $ipAddress);
            }
            $this->db->commit();
            try {
                (new EvrakDogrulamaModel())->setPdfSha256((int) $_SESSION['firma_id'], $evrakId, $pdfSha256);
            } catch (\Throwable $e) {
                error_log('Evrak doğrulama hash güncellenemedi: ' . $e->getMessage());
            }
            return ['completed' => $completed, 'approved' => (int) $state['onaylanan'], 'total' => (int) $state['toplam']];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function saveFrozenPdf(int $evrakId, string $path, string $sha256): bool
    {
        $stmt = $this->db->prepare("UPDATE {$this->table} SET donmus_pdf_yolu = :yol, donmus_pdf_sha256 = :sha, donmus_pdf_tarihi = NOW()
            WHERE id = :id AND firma_id = :firma_id AND donmus_pdf_yolu IS NULL AND pades_pdf_yolu IS NULL
              AND onay_durumu IN ('onay_bekliyor', 'onaylandi')");
        $stmt->execute(['yol' => $path, 'sha' => $sha256, 'id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
        return $stmt->rowCount() === 1;
    }

    public function ensureApprovalRowsForDrafts(): void
    {
        $sql = $this->db->prepare("SELECT et.id, et.imza_kullanici_ids
            FROM {$this->table} et
            LEFT JOIN evrak_takip_onaylari o ON o.evrak_id = et.id AND o.firma_id = et.firma_id
            WHERE et.firma_id = :firma_id
              AND et.evrak_tipi = 'giden'
              AND et.onay_durumu = 'taslak'
              AND et.silinme_tarihi IS NULL
              AND et.imza_kullanici_ids IS NOT NULL
              AND et.imza_kullanici_ids NOT IN ('', '[]')
              AND o.id IS NULL");
        $sql->execute(['firma_id' => $_SESSION['firma_id']]);
        $rows = $sql->fetchAll(PDO::FETCH_OBJ);
        if ($rows === []) {
            return;
        }
        $insert = $this->db->prepare("INSERT IGNORE INTO evrak_takip_onaylari (evrak_id, firma_id, kullanici_id, sira, durum) VALUES (:evrak_id, :firma_id, :kullanici_id, :sira, 'bekliyor')");
        foreach ($rows as $row) {
            $signerIds = json_decode((string) $row->imza_kullanici_ids, true) ?: [];
            $sira = 1;
            foreach ($this->getSigningUsersByIds($signerIds) as $signer) {
                $insert->execute([
                    'evrak_id' => (int) $row->id,
                    'firma_id' => $_SESSION['firma_id'],
                    'kullanici_id' => (int) $signer->id,
                    'sira' => $sira++,
                ]);
            }
        }
    }

    public function getApprovalSummaryMap(int $userId, array $evrakIds = []): array
    {
        $evrakIds = array_values(array_unique(array_filter(array_map('intval', $evrakIds))));
        $idFilter = $evrakIds ? ' AND o.evrak_id IN (' . implode(',', array_fill(0, count($evrakIds), '?')) . ')' : '';
        $sql = $this->db->prepare("SELECT o.evrak_id,
                COUNT(*) AS toplam,
                SUM(o.durum = 'onaylandi') AS onaylanan,
                MIN(CASE WHEN o.durum = 'bekliyor' THEN o.sira END) AS siradaki_sira,
                MIN(CASE WHEN o.durum = 'bekliyor' AND o.kullanici_id = ? THEN o.sira END) AS benim_sira
            FROM evrak_takip_onaylari o
            WHERE o.firma_id = ?{$idFilter}
            GROUP BY o.evrak_id");
        $sql->execute(array_merge([$userId, (int) $_SESSION['firma_id']], $evrakIds));
        $map = [];
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $benimSira = $row['benim_sira'] !== null ? (int) $row['benim_sira'] : null;
            $siradakiSira = $row['siradaki_sira'] !== null ? (int) $row['siradaki_sira'] : null;
            $map[(int) $row['evrak_id']] = [
                'toplam' => (int) $row['toplam'],
                'onaylanan' => (int) $row['onaylanan'],
                'bekleyen_imzam' => $benimSira !== null,
                'sira_bende' => $benimSira !== null && $benimSira === $siradakiSira,
            ];
        }

        $siradakiler = $this->db->prepare("SELECT o.evrak_id, o.sira, u.adi_soyadi
            FROM evrak_takip_onaylari o
            INNER JOIN users u ON u.id = o.kullanici_id
            WHERE o.firma_id = ? AND o.durum = 'bekliyor'{$idFilter}
            ORDER BY o.evrak_id ASC, o.sira ASC, o.id ASC");
        $siradakiler->execute(array_merge([(int) $_SESSION['firma_id']], $evrakIds));
        foreach ($siradakiler->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $evrakId = (int) $row['evrak_id'];
            if (isset($map[$evrakId]) && !isset($map[$evrakId]['siradaki_kisi'])) {
                $map[$evrakId]['siradaki_kisi'] = (string) $row['adi_soyadi'];
            }
        }
        return $map;
    }

    public function getApprovalStepsMap(array $evrakIds): array
    {
        $evrakIds = array_values(array_unique(array_filter(array_map('intval', $evrakIds))));
        if ($evrakIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($evrakIds), '?'));
        $sql = $this->db->prepare("SELECT o.evrak_id, o.kullanici_id, o.sira, o.durum, o.onay_tarihi, u.adi_soyadi
            FROM evrak_takip_onaylari o
            INNER JOIN users u ON u.id = o.kullanici_id
            WHERE o.firma_id = ? AND o.evrak_id IN ({$placeholders})
            ORDER BY o.evrak_id ASC, o.sira ASC, o.id ASC");
        $sql->execute(array_merge([(int) $_SESSION['firma_id']], $evrakIds));
        $map = [];
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['evrak_id']][] = $row;
        }
        return $map;
    }

    public function submitForApproval(int $evrakId, int $userId = 0, string $ipAddress = '', string $approvalType = 'eimza'): array
    {
        $approvalType = in_array($approvalType, ['eimza', 'islak_imza', 'mobil_imza'], true) ? $approvalType : 'eimza';
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL FOR UPDATE");
            $lock->execute(['id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $evrak = $lock->fetch(PDO::FETCH_OBJ);
            if (!$evrak) {
                throw new \RuntimeException('Evrak bulunamadı.');
            }
            if (($evrak->onay_durumu ?? 'taslak') !== 'taslak') {
                throw new \RuntimeException('Bu evrak zaten onaya sunulmuş.');
            }
            if ($approvalType === 'islak_imza' && ($evrak->gonderim_kanali ?? 'normal') === 'kep') {
                throw new \RuntimeException('Islak imza onayı KEP gönderim türünde kullanılamaz.');
            }
            $signers = $this->getSigningUsersByIds(json_decode((string) ($evrak->imza_kullanici_ids ?? '[]'), true) ?: []);
            if ($signers === []) {
                throw new \RuntimeException('Onaya sunmak için evrakta en az bir imza atacak kişi tanımlı olmalıdır.');
            }
            $delete = $this->db->prepare('DELETE FROM evrak_takip_onaylari WHERE evrak_id = :evrak_id AND firma_id = :firma_id');
            $delete->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $insert = $this->db->prepare("INSERT INTO evrak_takip_onaylari (evrak_id, firma_id, kullanici_id, sira, durum) VALUES (:evrak_id, :firma_id, :kullanici_id, :sira, 'bekliyor')");
            $sira = 1;
            foreach ($signers as $signer) {
                $insert->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id'], 'kullanici_id' => (int) $signer->id, 'sira' => $sira++]);
            }
            $update = $this->db->prepare("UPDATE {$this->table} SET onay_durumu = 'onay_bekliyor', onay_turu = :onay_turu, e_imza_onay_tarihi = NULL, e_imza_belge_ozeti = NULL, e_imza_iade_gerekcesi = NULL, e_imza_iade_kullanici_id = NULL, e_imza_iade_tarihi = NULL WHERE id = :id AND firma_id = :firma_id");
            $update->execute(['onay_turu' => $approvalType, 'id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $turEtiket = ['eimza' => 'E-imza', 'islak_imza' => 'Islak imza', 'mobil_imza' => 'Mobil imza'][$approvalType];
            $this->recordApprovalHistory($evrakId, 'onay_sunuldu', $userId, (int) $signers[0]->id, $turEtiket . ' onayına sunuldu. İmza sırası: ' . implode(' → ', array_map(fn($signer) => (string) $signer->adi_soyadi, $signers)), $ipAddress);

            $this->db->commit();
            return [
                'total' => count($signers),
                'signers' => array_map(fn($signer) => (string) $signer->adi_soyadi, $signers),
                'otomatik_imza' => false,
                'completed' => false,
                'approval_type' => $approvalType,
            ];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function approveWithWetSignature(int $evrakId, int $userId, string $ipAddress): array
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL FOR UPDATE");
            $lock->execute(['id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $evrak = $lock->fetch(PDO::FETCH_OBJ);
            if (!$evrak || ($evrak->onay_durumu ?? 'taslak') !== 'onay_bekliyor' || ($evrak->onay_turu ?? 'eimza') !== 'islak_imza') {
                throw new \RuntimeException('Evrak ıslak imza onayında değil.');
            }
            $sirada = $this->getNextPendingSigner($evrakId);
            if (!$sirada || (int) $sirada->kullanici_id !== $userId) {
                throw new \RuntimeException('Islak imza onay sırası sizde değil.');
            }
            $approve = $this->db->prepare("UPDATE evrak_takip_onaylari SET durum = 'onaylandi', onay_tarihi = NOW(), ip_adresi = :ip, imza_turu = 'ISLAK-IMZA', imza_dogrulama_durumu = 'fiziksel_teyit' WHERE evrak_id = :evrak_id AND firma_id = :firma_id AND kullanici_id = :kullanici_id AND durum = 'bekliyor'");
            $approve->execute(['ip' => mb_substr($ipAddress, 0, 45), 'evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id'], 'kullanici_id' => $userId]);
            if ($approve->rowCount() !== 1) throw new \RuntimeException('Bekleyen ıslak imza onayınız bulunmuyor.');
            $count = $this->db->prepare("SELECT COUNT(*) toplam, SUM(durum = 'onaylandi') onaylanan FROM evrak_takip_onaylari WHERE evrak_id = :evrak_id AND firma_id = :firma_id");
            $count->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $state = $count->fetch(PDO::FETCH_ASSOC);
            $completed = (int) $state['toplam'] > 0 && (int) $state['toplam'] === (int) $state['onaylanan'];
            $update = $this->db->prepare("UPDATE {$this->table} SET onay_durumu = :durum, e_imza_onay_tarihi = IF(:tamamlandi, NOW(), NULL), e_imza_belge_ozeti = :ozet WHERE id = :id AND firma_id = :firma_id");
            $update->execute(['durum' => $completed ? 'onaylandi' : 'onay_bekliyor', 'tamamlandi' => $completed ? 1 : 0, 'ozet' => self::belgeOzeti($evrak), 'id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $this->recordApprovalHistory($evrakId, 'onay_imzalandi', $userId, null, 'Islak imza teyit edildi (' . (int) $state['onaylanan'] . '/' . (int) $state['toplam'] . ')', $ipAddress);
            if ($completed) {
                $this->recordApprovalHistory($evrakId, 'onay_tamamlandi', $userId, null, 'Tüm imzalar tamamlandı, evrak onaylandı', $ipAddress);
            }
            $this->db->commit();
            return ['completed' => $completed, 'approved' => (int) $state['onaylanan'], 'total' => (int) $state['toplam']];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function rejectApproval(int $evrakId, int $userId, string $gerekce): array
    {
        $gerekce = trim($gerekce);
        if (mb_strlen($gerekce, 'UTF-8') < 5) {
            throw new \RuntimeException('İade gerekçesini en az 5 karakter olacak şekilde yazınız.');
        }
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL FOR UPDATE");
            $lock->execute(['id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $evrak = $lock->fetch(PDO::FETCH_OBJ);
            if (!$evrak) {
                throw new \RuntimeException('Evrak bulunamadı.');
            }
            if (($evrak->onay_durumu ?? 'taslak') !== 'onay_bekliyor') {
                throw new \RuntimeException('Yalnızca imza sürecinde olan evrak iade edilebilir.');
            }
            $sirada = $this->getNextPendingSigner($evrakId);
            if (!$sirada || (int) $sirada->kullanici_id !== $userId) {
                throw new \RuntimeException('Bu evrakı iade etme yetkiniz bulunmuyor.');
            }
            $reset = $this->db->prepare("UPDATE evrak_takip_onaylari SET durum = 'bekliyor', onay_tarihi = NULL, ip_adresi = NULL,
                imza_turu = NULL, imza_yontemi = NULL, sertifika_ozne = NULL, sertifika_veren = NULL, sertifika_seri_no = NULL,
                sertifika_parmak_izi = NULL, sertifika_gecerlilik_baslangic = NULL, sertifika_gecerlilik_bitis = NULL,
                imzali_pdf_sha256 = NULL, imza_dogrulama_durumu = NULL
                WHERE evrak_id = :evrak_id AND firma_id = :firma_id");
            $reset->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $update = $this->db->prepare("UPDATE {$this->table}
                SET onay_durumu = 'taslak', e_imza_onay_tarihi = NULL, e_imza_belge_ozeti = NULL,
                    pades_pdf_yolu = NULL, pades_pdf_sha256 = NULL,
                    e_imza_iade_gerekcesi = :gerekce, e_imza_iade_kullanici_id = :kullanici_id, e_imza_iade_tarihi = NOW()
                WHERE id = :id AND firma_id = :firma_id");
            $update->execute([
                'gerekce' => mb_substr($gerekce, 0, 2000, 'UTF-8'),
                'kullanici_id' => $userId,
                'id' => $evrakId,
                'firma_id' => $_SESSION['firma_id'],
            ]);
            $this->recordApprovalHistory($evrakId, 'onay_iade', $userId, !empty($evrak->olusturan_kullanici_id) ? (int) $evrak->olusturan_kullanici_id : null, 'Düzeltilmek üzere iade edildi. Gerekçe: ' . $gerekce, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            $this->db->commit();
            return ['gerekce' => mb_substr($gerekce, 0, 2000, 'UTF-8')];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function getApprovalDetailMap(array $evrakIds = []): array
    {
        $evrakIds = array_values(array_unique(array_filter(array_map('intval', $evrakIds))));
        $idFilter = $evrakIds ? ' AND o.evrak_id IN (' . implode(',', array_fill(0, count($evrakIds), '?')) . ')' : '';
        $sql = $this->db->prepare("SELECT o.evrak_id, o.kullanici_id, o.sira, o.durum, o.olusturma_tarihi, o.onay_tarihi,
                o.imza_turu, o.sertifika_ozne, o.sertifika_veren, o.sertifika_seri_no,
                o.sertifika_parmak_izi, o.imza_dogrulama_durumu, u.adi_soyadi,
                COALESCE(NULLIF(u.unvani, ''), u.gorevi, '') AS imza_unvani
            FROM evrak_takip_onaylari o
            INNER JOIN users u ON u.id = o.kullanici_id
            WHERE o.firma_id = ?{$idFilter}
            ORDER BY o.evrak_id ASC, o.sira ASC, o.id ASC");
        $sql->execute(array_merge([(int) $_SESSION['firma_id']], $evrakIds));
        $map = [];
        foreach ($sql->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['evrak_id']][] = $row;
        }
        return $map;
    }

    private static function belgeOzeti(object $evrak): string
    {
        return hash('sha256', implode('|', [
            $evrak->tarih ?? '',
            $evrak->evrak_no ?? '',
            $evrak->konu ?? '',
            $evrak->kurum_adi ?? '',
            $evrak->aciklama ?? '',
            $evrak->imza_kullanici_ids ?? '',
        ]));
    }

    public function canRevokeApproval(object $evrak, int $userId): bool
    {
        if (($evrak->onay_durumu ?? 'taslak') !== 'onay_bekliyor') {
            return false;
        }
        return $userId > 0 && (int) ($evrak->olusturan_kullanici_id ?? 0) === $userId;
    }

    public function revokeApproval(int $evrakId, int $userId): void
    {
        $this->db->beginTransaction();
        try {
            $lock = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL FOR UPDATE");
            $lock->execute(['id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $evrak = $lock->fetch(PDO::FETCH_OBJ);
            if (!$evrak) {
                throw new \RuntimeException('Evrak bulunamadı.');
            }
            if (($evrak->onay_durumu ?? 'taslak') === 'taslak') {
                throw new \RuntimeException('Bu evrakta geri alınacak bir imza süreci bulunmuyor.');
            }
            if (($evrak->onay_durumu ?? 'taslak') === 'onaylandi') {
                throw new \RuntimeException('İmza süreci tamamlanmış evrak geri alınamaz.');
            }
            if (!$this->canRevokeApproval($evrak, $userId)) {
                throw new \RuntimeException('Evrakı yalnızca onu oluşturan kullanıcı geri alabilir.');
            }
            $reset = $this->db->prepare("UPDATE evrak_takip_onaylari SET durum = 'bekliyor', onay_tarihi = NULL, ip_adresi = NULL,
                imza_turu = NULL, imza_yontemi = NULL, sertifika_ozne = NULL, sertifika_veren = NULL, sertifika_seri_no = NULL,
                sertifika_parmak_izi = NULL, sertifika_gecerlilik_baslangic = NULL, sertifika_gecerlilik_bitis = NULL,
                imzali_pdf_sha256 = NULL, imza_dogrulama_durumu = NULL
                WHERE evrak_id = :evrak_id AND firma_id = :firma_id");
            $reset->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $update = $this->db->prepare("UPDATE {$this->table} SET onay_durumu = 'taslak', e_imza_onay_tarihi = NULL,
                e_imza_belge_ozeti = NULL, pades_pdf_yolu = NULL, pades_pdf_sha256 = NULL
                WHERE id = :id AND firma_id = :firma_id");
            $update->execute(['id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
            $this->recordApprovalHistory($evrakId, 'onay_geri_alindi', $userId, null, 'İmza süreci geri alındı, evrak taslağa döndürüldü', (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public const ONAY_ISLEMLERI = ['onay_sunuldu', 'onay_imzalandi', 'onay_tamamlandi', 'onay_iade', 'onay_geri_alindi'];

    private function recordApprovalHistory(int $evrakId, string $islem, int $userId, ?int $targetUserId, ?string $description, string $ipAddress = ''): void
    {
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO evrak_tarihce (firma_id, evrak_id, islem, user_id, hedef_user_id, aciklama, ip_adresi, user_agent, created_at)
                 VALUES (:firma_id, :evrak_id, :islem, :user_id, :hedef, :aciklama, :ip, :ua, NOW())"
            );
            $stmt->execute([
                'firma_id' => (int) $_SESSION['firma_id'],
                'evrak_id' => $evrakId,
                'islem' => $islem,
                'user_id' => max(0, $userId),
                'hedef' => $targetUserId,
                'aciklama' => $description !== null && $description !== '' ? mb_substr($description, 0, 500, 'UTF-8') : null,
                'ip' => mb_substr($ipAddress, 0, 45) ?: null,
                'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255) ?: null,
            ]);
        } catch (\PDOException $e) {
            error_log('EvrakTakipModel::recordApprovalHistory Error: ' . $e->getMessage());
        }
    }

    public function getApprovalHistory(int $evrakId, int $limit = 500): array
    {
        $in = implode(',', array_fill(0, count(self::ONAY_ISLEMLERI), '?'));
        $stmt = $this->db->prepare(
            "SELECT h.id, h.islem, h.aciklama, h.ip_adresi, h.created_at,
                    COALESCE(NULLIF(u.adi_soyadi, ''), u.user_name) AS islem_yapan,
                    COALESCE(NULLIF(t.adi_soyadi, ''), t.user_name) AS hedef
             FROM evrak_tarihce h
             LEFT JOIN users u ON u.id = h.user_id
             LEFT JOIN users t ON t.id = h.hedef_user_id
             WHERE h.firma_id = ? AND h.evrak_id = ? AND h.islem IN ({$in})
             ORDER BY h.created_at DESC, h.id DESC
             LIMIT " . max(1, min(1000, $limit))
        );
        $stmt->execute(array_merge([(int) $_SESSION['firma_id'], $evrakId], self::ONAY_ISLEMLERI));
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public const KARSI_NO_ISLEMI = 'karsi_no_guncellendi';

    public function saveKarsiEvrakNo(int $evrakId, int $firmaId, string $no, ?string $aciklama, int $userId, ?string $tarih = null): array
    {
        $tarih = $tarih !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarih) ? $tarih : null;
        $no = trim(mb_substr($no, 0, 100, 'UTF-8'));
        $aciklama = $aciklama !== null ? trim(mb_substr($aciklama, 0, 500, 'UTF-8')) : null;
        if ($aciklama === '') {
            $aciklama = null;
        }
        if ($no === '') {
            throw new \Exception('Karşı kurum evrak numarasını giriniz.');
        }

        $this->db->beginTransaction();
        try {
            $select = $this->db->prepare(
                "SELECT id, evrak_tipi, karsi_evrak_no, karsi_evrak_tarihi, karsi_evrak_aciklama
                 FROM {$this->table}
                 WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL
                 FOR UPDATE"
            );
            $select->execute(['id' => $evrakId, 'firma_id' => $firmaId]);
            $evrak = $select->fetch(PDO::FETCH_OBJ);
            if (!$evrak) {
                throw new \Exception('Evrak bulunamadı.');
            }
            if (($evrak->evrak_tipi ?? '') !== 'giden') {
                throw new \Exception('Karşı kurum evrak numarası yalnızca giden evraka girilebilir.');
            }
            $eskiNo = (string) ($evrak->karsi_evrak_no ?? '');
            $eskiAciklama = (string) ($evrak->karsi_evrak_aciklama ?? '');
            $eskiTarih = (string) ($evrak->karsi_evrak_tarihi ?? '');
            if ($eskiNo === $no && $eskiAciklama === (string) $aciklama && $eskiTarih === (string) $tarih) {
                $this->db->rollBack();
                return ['degisti' => false, 'karsi_evrak_no' => $no, 'karsi_evrak_tarihi' => $tarih, 'karsi_evrak_aciklama' => $aciklama];
            }

            $update = $this->db->prepare(
                "UPDATE {$this->table}
                 SET karsi_evrak_no = :no, karsi_evrak_tarihi = :tarih, karsi_evrak_aciklama = :aciklama,
                     karsi_evrak_guncelleyen_id = :user_id, karsi_evrak_guncelleme_tarihi = NOW()
                 WHERE id = :id AND firma_id = :firma_id"
            );
            $update->execute(['no' => $no, 'tarih' => $tarih, 'aciklama' => $aciklama, 'user_id' => $userId > 0 ? $userId : null, 'id' => $evrakId, 'firma_id' => $firmaId]);

            if ($eskiNo === '') {
                $mesaj = 'Karşı kurum evrak no girildi: ' . $no;
            } elseif ($eskiNo !== $no) {
                $mesaj = 'Karşı kurum evrak no değiştirildi: ' . $eskiNo . ' → ' . $no;
            } else {
                $mesaj = 'Karşı kurum evrak bilgisi güncellendi (no: ' . $no . ')';
            }
            if ($eskiTarih !== (string) $tarih) {
                $mesaj .= ' | Tarih: ' . ($eskiTarih !== '' ? date('d.m.Y', strtotime($eskiTarih)) : '-') . ' → ' . ($tarih !== null ? date('d.m.Y', strtotime($tarih)) : '-');
            }
            if ($eskiAciklama !== (string) $aciklama) {
                $mesaj .= ' | Açıklama: ' . ($aciklama ?? '-');
            }
            $this->recordApprovalHistory($evrakId, self::KARSI_NO_ISLEMI, $userId, null, $mesaj, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return ['degisti' => true, 'karsi_evrak_no' => $no, 'karsi_evrak_tarihi' => $tarih, 'karsi_evrak_aciklama' => $aciklama];
    }

    public function getKarsiEvrakNoGecmisi(int $evrakId, int $firmaId, int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            "SELECT h.aciklama, h.created_at,
                    COALESCE(NULLIF(u.adi_soyadi, ''), u.user_name) AS islem_yapan
             FROM evrak_tarihce h
             LEFT JOIN users u ON u.id = h.user_id
             WHERE h.firma_id = :firma_id AND h.evrak_id = :evrak_id AND h.islem = :islem
             ORDER BY h.created_at DESC, h.id DESC
             LIMIT " . max(1, min(500, $limit))
        );
        $stmt->execute(['firma_id' => $firmaId, 'evrak_id' => $evrakId, 'islem' => self::KARSI_NO_ISLEMI]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getAttachments(int $evrakId): array
    {
        $sql = $this->db->prepare("
            SELECT ee.id, ee.dosya_adi, ee.dosya_yolu, ee.mime_tipi, ee.dosya_boyutu,
                   ee.sira, ee.olusturma_tarihi, ee.yukleyen_kullanici_id,
                   COALESCE(u.adi_soyadi, u.user_name, 'Bilinmeyen Kullanıcı') AS yukleyen_kullanici
            FROM evrak_takip_ekleri ee
            LEFT JOIN users u ON u.id = ee.yukleyen_kullanici_id
            WHERE ee.evrak_id = :evrak_id
              AND ee.firma_id = :firma_id
              AND ee.silinme_tarihi IS NULL
            ORDER BY ee.sira ASC, ee.id ASC
        ");
        $sql->execute(['evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    public string $aiKaynakHatasi = '';

    public function getAiKaynakDosya(int $evrakId): ?array
    {
        $this->aiKaynakHatasi = 'Gelen evrakın okunabilir bir dosyası bulunamadı. Dosyayı elle yükleyin.';
        $diskteYok = 0;
        $evrak = $evrakId > 0 ? $this->getById($evrakId) : false;
        if (!$evrak || ($evrak->evrak_tipi ?? '') !== 'gelen') {
            return null;
        }
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $adaylar = [];
        foreach ($this->getAttachments($evrakId) as $ek) {
            $adaylar[] = ['yol' => (string) $ek->dosya_yolu, 'ad' => (string) $ek->dosya_adi];
        }
        if (!empty($evrak->dosya_yolu)) {
            $adaylar[] = ['yol' => (string) $evrak->dosya_yolu, 'ad' => basename((string) $evrak->dosya_yolu)];
        }
        $kok = realpath(dirname(__DIR__, 2) . '/uploads');
        $sevk = new EvrakSevkModel();
        $izinli = ['application/pdf', 'image/jpeg', 'image/png'];
        foreach ($adaylar as $aday) {
            $yol = ltrim(str_replace('\\', '/', $aday['yol']), '/');
            if ($yol === '' || !str_starts_with($yol, 'uploads/') || !$kok) {
                continue;
            }
            $gercek = realpath(dirname(__DIR__, 2) . '/' . $yol);
            if (!$gercek || !is_file($gercek)) {
                $diskteYok++;
                continue;
            }
            if (!str_starts_with($gercek, $kok . DIRECTORY_SEPARATOR)
                || !$this->fileBelongsToFirm($yol, $firmaId) || !$sevk->canViewFilePath($yol, $firmaId)) {
                continue;
            }
            $ham = (string) file_get_contents($gercek);
            try {
                $icerik = \App\Helper\Security::decryptFile($ham);
            } catch (\Throwable $e) {
                $icerik = $ham;
            }
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($icerik);
            if (!in_array($mime, $izinli, true)) {
                $gomulu = $this->imzaliPaketPdfCikar($icerik);
                if ($gomulu !== null) {
                    $icerik = $gomulu;
                    $mime = 'application/pdf';
                }
            }
            if (in_array($mime, $izinli, true)) {
                return ['icerik' => $icerik, 'mime' => $mime, 'ad' => $aday['ad']];
            }
        }
        if ($diskteYok > 0 && $diskteYok === count($adaylar)) {
            $this->aiKaynakHatasi = 'Evrakın dosyası sunucuda (uploads klasöründe) bulunamadı. Dosyayı elle yükleyin.';
        }
        return null;
    }

    public function getBirlesikEkParcalari(int $evrakId): array
    {
        $evrak = $evrakId > 0 ? $this->getById($evrakId) : false;
        if (!$evrak) {
            return [];
        }
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $adaylar = [];
        if (!empty($evrak->dosya_yolu)) {
            $adaylar[] = ['yol' => (string) $evrak->dosya_yolu, 'ad' => basename((string) $evrak->dosya_yolu)];
        }
        foreach ($this->getAttachments($evrakId) as $ek) {
            $adaylar[] = ['yol' => (string) $ek->dosya_yolu, 'ad' => (string) $ek->dosya_adi];
        }
        $kok = realpath(dirname(__DIR__, 2) . '/uploads');
        $sevk = new EvrakSevkModel();
        $gorulen = [];
        $parcalar = [];
        foreach ($adaylar as $aday) {
            $yol = ltrim(str_replace('\\', '/', $aday['yol']), '/');
            if ($yol === '' || isset($gorulen[$yol]) || !str_starts_with($yol, 'uploads/') || !$kok) {
                continue;
            }
            $gorulen[$yol] = true;
            $gercek = realpath(dirname(__DIR__, 2) . '/' . $yol);
            if (!$gercek || !is_file($gercek) || !str_starts_with($gercek, $kok . DIRECTORY_SEPARATOR)
                || !$this->fileBelongsToFirm($yol, $firmaId) || !$sevk->canViewFilePath($yol, $firmaId)) {
                continue;
            }
            $ham = (string) file_get_contents($gercek);
            try {
                $icerik = \App\Helper\Security::decryptFile($ham);
            } catch (\Throwable $e) {
                $icerik = $ham;
            }
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($icerik);
            if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/gif'], true)) {
                $gomulu = $this->imzaliPaketPdfCikar($icerik);
                if ($gomulu === null) {
                    continue;
                }
                $icerik = $gomulu;
                $mime = 'application/pdf';
            }
            $parcalar[] = ['icerik' => $icerik, 'mime' => $mime, 'ad' => $aday['ad']];
        }
        return $parcalar;
    }

    public function imzaliPaketPdfCikar(string $icerik): ?string
    {
        if ($icerik === '' || $icerik[0] !== "\x30") {
            return null;
        }
        $baslangic = strpos($icerik, '%PDF-');
        $bitis = strrpos($icerik, '%%EOF');
        if ($baslangic === false || $bitis === false || $bitis <= $baslangic) {
            return null;
        }
        $pdf = substr($icerik, $baslangic, $bitis + 5 - $baslangic);
        return (new \finfo(FILEINFO_MIME_TYPE))->buffer($pdf) === 'application/pdf' ? $pdf : null;
    }

    public static function fileUrl(string $path, string $name = ''): string
    {
        return 'views/evrak-takip/pdf.php?type=dosya&f=' . rawurlencode(\App\Helper\Security::encrypt(ltrim($path, '/')))
            . '&n=' . rawurlencode($name !== '' ? $name : basename($path));
    }

    public function fileBelongsToFirm(string $path, int $firmaId): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM evrak_takip et
             LEFT JOIN evrak_takip_ekleri ee ON ee.evrak_id = et.id AND ee.firma_id = et.firma_id AND ee.silinme_tarihi IS NULL
             WHERE et.firma_id = :firma_id AND et.silinme_tarihi IS NULL
               AND (et.dosya_yolu = :p1 OR ee.dosya_yolu = :p2 OR et.ceza_dekont_yolu = :p3) LIMIT 1"
        );
        $stmt->execute(['firma_id' => $firmaId, 'p1' => $path, 'p2' => $path, 'p3' => $path]);
        return (bool) $stmt->fetchColumn();
    }

    public function getAttachmentById(int $attachmentId): object|false
    {
        $sql = $this->db->prepare("SELECT ee.id, ee.dosya_adi, ee.dosya_yolu, ee.mime_tipi, ee.dosya_boyutu
            FROM evrak_takip_ekleri ee
            INNER JOIN {$this->table} et ON et.id = ee.evrak_id AND et.firma_id = ee.firma_id
            WHERE ee.id = :id AND ee.firma_id = :firma_id AND ee.silinme_tarihi IS NULL
              AND et.silinme_tarihi IS NULL LIMIT 1");
        $sql->execute(['id' => $attachmentId, 'firma_id' => (int) ($_SESSION['firma_id'] ?? 0)]);
        $attachment = $sql->fetch(PDO::FETCH_OBJ);
        if ($attachment && !(new EvrakSevkModel())->canViewFilePath((string) $attachment->dosya_yolu, (int) ($_SESSION['firma_id'] ?? 0))) {
            return false;
        }
        return $attachment;
    }

    /**
     * Liste ekranında N+1 sorgu oluşturmadan aktif evrak eklerini getirir.
     *
     * @return array<int, array<int, object>> Evrak ID'sine göre gruplanmış ekler
     */
    public function getAttachmentMap(array $evrakIds = []): array
    {
        $evrakIds = array_values(array_unique(array_filter(array_map('intval', $evrakIds))));
        $idPlaceholders = [];
        foreach ($evrakIds as $position => $evrakId) {
            $idPlaceholders[] = ':evrak_id_' . $position;
        }
        $idFilter = $idPlaceholders ? ' AND ee.evrak_id IN (' . implode(',', $idPlaceholders) . ')' : '';
        $visibilityBindings = [];
        $visibilitySql = (new EvrakSevkModel())->visibilitySql('et', $visibilityBindings);
        $sql = $this->db->prepare("
            SELECT ee.evrak_id, ee.id, ee.dosya_adi, ee.dosya_yolu,
                   ee.mime_tipi, ee.dosya_boyutu, ee.sira
            FROM evrak_takip_ekleri ee
            INNER JOIN {$this->table} et
                    ON et.id = ee.evrak_id
                   AND et.firma_id = ee.firma_id
                   AND et.silinme_tarihi IS NULL
            WHERE ee.firma_id = :firma_id
              AND ee.silinme_tarihi IS NULL
              {$idFilter}
              AND {$visibilitySql}
            ORDER BY ee.evrak_id ASC, ee.sira ASC, ee.id ASC
        ");
        $sql->bindValue(':firma_id', (int) $_SESSION['firma_id'], PDO::PARAM_INT);
        foreach ($evrakIds as $position => $evrakId) {
            $sql->bindValue(':evrak_id_' . $position, $evrakId, PDO::PARAM_INT);
        }
        foreach ($visibilityBindings as $name => $value) {
            $sql->bindValue(':' . $name, $value);
        }
        $sql->execute();

        $attachmentMap = [];
        foreach ($sql->fetchAll(PDO::FETCH_OBJ) as $attachment) {
            $attachmentMap[(int) $attachment->evrak_id][] = $attachment;
        }

        return $attachmentMap;
    }

    public function saveAttachment(int $evrakId, array $attachment): int
    {
        if (!$this->getById($evrakId)) {
            throw new \RuntimeException('Evrak bulunamadı.');
        }
        $sql = $this->db->prepare("
            INSERT INTO evrak_takip_ekleri
                (evrak_id, firma_id, dosya_adi, dosya_yolu, mime_tipi, dosya_boyutu, sira, yukleyen_kullanici_id)
            VALUES
                (:evrak_id, :firma_id, :dosya_adi, :dosya_yolu, :mime_tipi, :dosya_boyutu, :sira, :yukleyen_kullanici_id)
        ");
        $sql->execute([
            'evrak_id' => $evrakId,
            'firma_id' => $_SESSION['firma_id'],
            'dosya_adi' => $attachment['dosya_adi'],
            'dosya_yolu' => $attachment['dosya_yolu'],
            'mime_tipi' => $attachment['mime_tipi'] ?? null,
            'dosya_boyutu' => (int) ($attachment['dosya_boyutu'] ?? 0),
            'sira' => (int) ($attachment['sira'] ?? 0),
            'yukleyen_kullanici_id' => (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0) ?: null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function saveAttachmentForFirm(int $firmaId, int $evrakId, array $attachment, int $userId = 0): int
    {
        $sql = $this->db->prepare("
            INSERT INTO evrak_takip_ekleri
                (evrak_id, firma_id, dosya_adi, dosya_yolu, mime_tipi, dosya_boyutu, sira, yukleyen_kullanici_id)
            SELECT et.id, et.firma_id, :dosya_adi, :dosya_yolu, :mime_tipi, :dosya_boyutu, :sira, :yukleyen_kullanici_id
            FROM {$this->table} et
            WHERE et.id = :evrak_id AND et.firma_id = :firma_id AND et.silinme_tarihi IS NULL
        ");
        $sql->execute([
            'evrak_id' => $evrakId,
            'firma_id' => $firmaId,
            'dosya_adi' => (string) $attachment['dosya_adi'],
            'dosya_yolu' => (string) $attachment['dosya_yolu'],
            'mime_tipi' => $attachment['mime_tipi'] ?? null,
            'dosya_boyutu' => (int) ($attachment['dosya_boyutu'] ?? 0),
            'sira' => (int) ($attachment['sira'] ?? 0),
            'yukleyen_kullanici_id' => $userId > 0 ? $userId : null,
        ]);
        return $sql->rowCount() > 0 ? (int) $this->db->lastInsertId() : 0;
    }

    public function countAttachmentsForFirm(int $firmaId, int $evrakId): int
    {
        $sql = $this->db->prepare("
            SELECT COUNT(*) FROM evrak_takip_ekleri
            WHERE evrak_id = :evrak_id AND firma_id = :firma_id AND silinme_tarihi IS NULL
        ");
        $sql->execute(['evrak_id' => $evrakId, 'firma_id' => $firmaId]);
        return (int) $sql->fetchColumn();
    }

    public function createFromUets(int $firmaId, array $data): int
    {
        return $this->withEvrakNoLock($firmaId, fn(string $evrakNo) => $this->insertFromUets($firmaId, $data, $evrakNo));
    }

    private function insertFromUets(int $firmaId, array $data, string $evrakNo): int
    {
        $sql = $this->db->prepare("
            INSERT INTO evrak_takip
                (firma_id, evrak_tipi, kaynak_tipi, uets_mesaj_id, tarih, evrak_no, konu, kurum_adi,
                 aciklama, dosya_yolu, onay_durumu, olusturma_tarihi)
            VALUES
                (:firma_id, 'gelen', 'uets', :uets_mesaj_id, :tarih, :evrak_no, :konu, :kurum_adi,
                 :aciklama, :dosya_yolu, 'onaylandi', NOW())
        ");
        $sql->execute([
            'firma_id' => $firmaId,
            'uets_mesaj_id' => (string) $data['uets_mesaj_id'],
            'tarih' => (string) $data['tarih'],
            'evrak_no' => $evrakNo,
            'konu' => (string) $data['konu'],
            'kurum_adi' => (string) $data['kurum_adi'],
            'aciklama' => (string) $data['aciklama'],
            'dosya_yolu' => $data['dosya_yolu'] ?: null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function createFromKepGelen(int $firmaId, array $data): int
    {
        return $this->withEvrakNoLock($firmaId, fn(string $evrakNo) => $this->insertFromKepGelen($firmaId, $data, $evrakNo));
    }

    private function insertFromKepGelen(int $firmaId, array $data, string $evrakNo): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO evrak_takip
                (firma_id, evrak_tipi, gonderim_kanali, kaynak_tipi, kep_mesaj_id, tarih, evrak_no, konu, kurum_adi,
                 aciklama, dosya_yolu, ust_yazi_gerekli_degil, kep_mesaj_metni, onay_durumu, olusturma_tarihi)
            VALUES
                (:firma_id, 'gelen', 'kep', 'kep', :kep_mesaj_id, :tarih, :evrak_no, :konu, :kurum_adi,
                 :aciklama, :dosya_yolu, 1, :kep_mesaj_metni, 'onaylandi', NOW())
        ");
        $stmt->execute([
            'firma_id' => $firmaId,
            'kep_mesaj_id' => (string) $data['kep_id'],
            'tarih' => (string) $data['tarih'],
            'evrak_no' => $evrakNo,
            'konu' => mb_substr((string) $data['konu'], 0, 250),
            'kurum_adi' => mb_substr((string) $data['kurum_adi'], 0, 255),
            'aciklama' => (string) $data['aciklama'],
            'dosya_yolu' => $data['dosya_yolu'] ?: null,
            'kep_mesaj_metni' => (string) ($data['mesaj_metni'] ?? ''),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function createStandaloneKep(int $firmaId, int $userId, array $data): int
    {
        return $this->withEvrakNoLock($firmaId, fn(string $evrakNo) => $this->insertStandaloneKep($firmaId, $userId, $data, $evrakNo));
    }

    private function insertStandaloneKep(int $firmaId, int $userId, array $data, string $evrakNo): int
    {

        $stmt = $this->db->prepare("
            INSERT INTO evrak_takip
                (firma_id, evrak_tipi, gonderim_kanali, kaynak_tipi, kep_mesaj_id, tarih, evrak_no, konu, kurum_adi,
                 aciklama, ust_yazi_gerekli_degil, alici_kep, kep_alicilar, kep_paket_turu, kep_ileti_tipi,
                 kep_ileti_detayi, kep_mesaj_metni, onay_durumu, e_imza_onay_tarihi, olusturan_kullanici_id, olusturma_tarihi)
            VALUES
                (:firma_id, 'giden', 'kep', 'kep', :kep_mesaj_id, CURDATE(), :evrak_no, :konu, :kurum_adi,
                 :aciklama, 1, :alici_kep, :kep_alicilar, 'Standart', :kep_ileti_tipi,
                 :kep_ileti_detayi, :kep_mesaj_metni, 'onaylandi', NOW(), :olusturan_kullanici_id, NOW())
        ");
        $stmt->execute([
            'firma_id' => $firmaId,
            'kep_mesaj_id' => (string) $data['kep_id'],
            'evrak_no' => mb_substr($evrakNo, 0, 100),
            'konu' => (string) $data['konu'],
            'kurum_adi' => mb_substr((string) $data['alici_kep'], 0, 255),
            'aciklama' => (string) $data['icerik'],
            'alici_kep' => mb_substr((string) $data['alici_kep'], 0, 255),
            'kep_alicilar' => (string) $data['alici_kep'],
            'kep_ileti_tipi' => (string) ($data['ileti_tipi'] ?? 'standart'),
            'kep_ileti_detayi' => mb_substr((string) ($data['ileti_detayi'] ?? ''), 0, 500),
            'kep_mesaj_metni' => (string) $data['icerik'],
            'olusturan_kullanici_id' => $userId ?: null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function findPossibleUetsDuplicate(int $firmaId, string $uetsMessageId, string $tarih, string $konu, string $kurumAdi): ?object
    {
        $sql = $this->db->prepare("
            SELECT id, evrak_no, tarih, konu, kurum_adi, kaynak_tipi, uets_mesaj_id
            FROM evrak_takip
            WHERE firma_id = :firma_id
              AND evrak_tipi = 'gelen'
              AND silinme_tarihi IS NULL
              AND (
                    uets_mesaj_id = :uets_mesaj_id
                    OR (
                        tarih = :tarih
                        AND LOWER(TRIM(konu)) = LOWER(TRIM(:konu))
                        AND LOWER(TRIM(kurum_adi)) = LOWER(TRIM(:kurum_adi))
                    )
              )
            ORDER BY (uets_mesaj_id = :uets_message_order) DESC, id DESC
            LIMIT 1
        ");
        $sql->execute([
            'firma_id' => $firmaId,
            'uets_mesaj_id' => $uetsMessageId,
            'tarih' => $tarih,
            'konu' => $konu,
            'kurum_adi' => $kurumAdi,
            'uets_message_order' => $uetsMessageId,
        ]);

        $row = $sql->fetch(PDO::FETCH_OBJ);
        return $row ?: null;
    }

    public function syncAttachmentState(int $evrakId, array $orderedIds, array $removedIds): void
    {
        if (!$this->getById($evrakId)) {
            throw new \RuntimeException('Evrak bulunamadı.');
        }
        $removedIds = array_values(array_unique(array_filter(array_map('intval', $removedIds), fn($id) => $id > 0)));
        if ($removedIds !== []) {
            $placeholders = implode(',', array_fill(0, count($removedIds), '?'));
            $sql = $this->db->prepare("UPDATE evrak_takip_ekleri SET silinme_tarihi = NOW() WHERE id IN ({$placeholders}) AND evrak_id = ? AND firma_id = ?");
            $sql->execute(array_merge($removedIds, [$evrakId, (int) $_SESSION['firma_id']]));
        }

        $position = 1;
        $seen = [];
        foreach ($orderedIds as $attachmentId) {
            $attachmentId = (int) $attachmentId;
            if ($attachmentId <= 0 || isset($seen[$attachmentId])) {
                $position++;
                continue;
            }
            $seen[$attachmentId] = true;
            $sql = $this->db->prepare("UPDATE evrak_takip_ekleri SET sira = :sira WHERE id = :id AND evrak_id = :evrak_id AND firma_id = :firma_id AND silinme_tarihi IS NULL");
            $sql->execute(['sira' => $position++, 'id' => $attachmentId, 'evrak_id' => $evrakId, 'firma_id' => $_SESSION['firma_id']]);
        }
    }

    /**
     * Evrak istatistikleri
     */
    public function getStats()
    {
        $visibilityBindings = [];
        $visibilitySql = (new EvrakSevkModel())->visibilitySql('et', $visibilityBindings);
        $sql = $this->db->prepare("
            SELECT 
                COUNT(*) as toplam_evrak,
                SUM(CASE WHEN evrak_tipi = 'gelen' THEN 1 ELSE 0 END) as gelen_evrak,
                SUM(CASE WHEN evrak_tipi = 'giden' THEN 1 ELSE 0 END) as giden_evrak,
                SUM(CASE WHEN evrak_tipi = 'gelen' AND gelen_tur = 'islem' AND (cevap_verildi_mi = 0 OR cevap_verildi_mi IS NULL) THEN 1 ELSE 0 END) as cevap_bekleyen
            FROM {$this->table} et
            WHERE et.firma_id = :firma_id
            AND et.silinme_tarihi IS NULL
            AND {$visibilitySql}
        ");
        $sql->execute(['firma_id' => $_SESSION['firma_id']] + $visibilityBindings);
        return $sql->fetch(PDO::FETCH_OBJ);
    }

    /**
     * En yüksek evrak numarasını getirir
     */
    public function getMaxEvrakNo($tip = null, ?int $firmaId = null)
    {
        $sql = $this->db->prepare("
            SELECT MAX(
                CASE
                    WHEN evrak_no REGEXP '^[0-9]{1,8}$' THEN CAST(evrak_no AS UNSIGNED)
                    ELSE 0
                END
            ) as max_no
            FROM {$this->table} 
            WHERE firma_id = :firma_id 
        ");
        $sql->execute([
            'firma_id' => $firmaId ?? (int) $_SESSION['firma_id']
        ]);
        $row = $sql->fetch(PDO::FETCH_OBJ);
        return ((int) ($row->max_no ?? 0)) + 1;
    }

    private function withEvrakNoLock(int $firmaId, callable $callback)
    {
        $lockName = 'evrak_no_' . $firmaId;
        $lock = $this->db->prepare('SELECT GET_LOCK(:name, 10)');
        $lock->execute(['name' => $lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new \Exception('Evrak numarası üretilemedi, lütfen tekrar deneyiniz.');
        }
        try {
            return $callback((string) $this->getMaxEvrakNo(null, $firmaId));
        } finally {
            $release = $this->db->prepare('SELECT RELEASE_LOCK(:name)');
            $release->execute(['name' => $lockName]);
        }
    }

    public function evrakNoAta(int $evrakId, int $firmaId): string
    {
        return $this->withEvrakNoLock($firmaId, function (string $evrakNo) use ($evrakId, $firmaId) {
            $stmt = $this->db->prepare("UPDATE {$this->table} SET evrak_no = :no
                WHERE id = :id AND firma_id = :firma_id AND (evrak_no IS NULL OR evrak_no = '')");
            $stmt->execute(['no' => $evrakNo, 'id' => $evrakId, 'firma_id' => $firmaId]);
            $oku = $this->db->prepare("SELECT evrak_no FROM {$this->table} WHERE id = :id AND firma_id = :firma_id");
            $oku->execute(['id' => $evrakId, 'firma_id' => $firmaId]);
            return (string) $oku->fetchColumn();
        });
    }

    public function createWithSequentialNo(array $data)
    {
        return $this->withEvrakNoLock((int) $_SESSION['firma_id'], function (string $evrakNo) use ($data) {
            $data['evrak_no'] = $evrakNo;
            return $this->saveWithAttr($data);
        });
    }

    /**
     * Benzersiz evrak konularını getirir
     */
    public function getDistinctKonular()
    {
        $sql = $this->db->prepare("
            SELECT DISTINCT konu 
            FROM {$this->table} 
            WHERE firma_id = :firma_id 
            AND silinme_tarihi IS NULL
            AND konu IS NOT NULL
            AND konu != ''
            ORDER BY konu ASC
        ");
        $sql->execute(['firma_id' => $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * İlişkilendirme için tüm gelen evrakları getirir
     */
    public function getGelenEvraklar()
    {
        $visibilityBindings = [];
        $visibilitySql = (new EvrakSevkModel())->visibilitySql('et', $visibilityBindings);
        $sql = $this->db->prepare("
            SELECT et.id, et.evrak_no, et.konu, et.kurum_adi, et.tarih 
            FROM {$this->table} et
            WHERE et.firma_id = :firma_id 
            AND et.evrak_tipi = 'gelen'
            AND et.silinme_tarihi IS NULL
            AND {$visibilitySql}
            ORDER BY et.tarih DESC
        ");
        $sql->execute(['firma_id' => $_SESSION['firma_id']] + $visibilityBindings);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    public function updatePersonelAtama(int $evrakId, ?int $personelId, ?int $ilgiliPersonelId): bool
    {
        $sql = $this->db->prepare("
            UPDATE {$this->table}
            SET personel_id = :personel_id,
                ilgili_personel_id = :ilgili_personel_id
            WHERE id = :id
            AND firma_id = :firma_id
            AND evrak_tipi = 'gelen'
            AND silinme_tarihi IS NULL
        ");
        return $sql->execute([
            'personel_id' => $personelId,
            'ilgili_personel_id' => $ilgiliPersonelId,
            'id' => $evrakId,
            'firma_id' => (int) ($_SESSION['firma_id'] ?? 0),
        ]);
    }

    public function getCevapYazilari(int $gelenId): array
    {
        $sql = $this->db->prepare("
            SELECT et.id, et.evrak_no, et.konu, et.kurum_adi, et.tarih, et.aciklama, et.onay_durumu
            FROM {$this->table} et
            WHERE et.ilgili_evrak_id = :gelen_id
              AND et.evrak_tipi = 'giden'
              AND et.firma_id = :firma_id
              AND et.silinme_tarihi IS NULL
            ORDER BY et.tarih DESC, et.id DESC
        ");
        $sql->execute(['gelen_id' => $gelenId, 'firma_id' => $_SESSION['firma_id']]);
        return $sql->fetchAll(\PDO::FETCH_OBJ);
    }

    public function getGidenCevapSecenekleri(): array
    {
        $visibilityBindings = [];
        $visibilitySql = (new EvrakSevkModel())->visibilitySql('et', $visibilityBindings);
        $sql = $this->db->prepare("
            SELECT et.id, et.evrak_no, et.konu, et.kurum_adi, et.tarih
            FROM {$this->table} et
            WHERE et.firma_id = :firma_id
              AND et.evrak_tipi = 'giden'
              AND et.ilgili_evrak_id IS NULL
              AND et.silinme_tarihi IS NULL
              AND {$visibilitySql}
            ORDER BY et.tarih DESC, et.id DESC
            LIMIT 300
        ");
        $sql->execute(['firma_id' => $_SESSION['firma_id']] + $visibilityBindings);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    public function syncCevapGiden(int $gelenId, array $gidenIds): void
    {
        $firmaId = (int) $_SESSION['firma_id'];
        $gidenIds = array_values(array_unique(array_filter(array_map('intval', $gidenIds))));
        $params = [$gelenId, $firmaId];
        $notIn = '';
        if ($gidenIds !== []) {
            $notIn = ' AND id NOT IN (' . implode(',', array_fill(0, count($gidenIds), '?')) . ')';
            $params = [...$params, ...$gidenIds];
        }
        $this->db->prepare("UPDATE {$this->table} SET ilgili_evrak_id = NULL WHERE ilgili_evrak_id = ? AND evrak_tipi = 'giden' AND firma_id = ?{$notIn}")->execute($params);
        if ($gidenIds !== []) {
            $in = implode(',', array_fill(0, count($gidenIds), '?'));
            $this->db->prepare("UPDATE {$this->table} SET ilgili_evrak_id = ? WHERE id IN ({$in}) AND evrak_tipi = 'giden' AND firma_id = ? AND silinme_tarihi IS NULL AND (ilgili_evrak_id IS NULL OR ilgili_evrak_id = ?)")
                ->execute([$gelenId, ...$gidenIds, $firmaId, $gelenId]);
        }
    }

    public function getCevapDosyalari(int $gelenId): array
    {
        $sql = $this->db->prepare("
            SELECT id, dosya_adi, dosya_yolu, mime_tipi, dosya_boyutu, olusturma_tarihi
            FROM evrak_takip_cevap_ekleri
            WHERE evrak_id = :evrak_id AND firma_id = :firma_id AND silinme_tarihi IS NULL
            ORDER BY id ASC
        ");
        $sql->execute(['evrak_id' => $gelenId, 'firma_id' => $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    public function saveCevapDosyasi(int $gelenId, array $file): int
    {
        $sql = $this->db->prepare("
            INSERT INTO evrak_takip_cevap_ekleri (firma_id, evrak_id, dosya_adi, dosya_yolu, mime_tipi, dosya_boyutu, yukleyen_kullanici_id)
            VALUES (:firma_id, :evrak_id, :dosya_adi, :dosya_yolu, :mime_tipi, :dosya_boyutu, :user_id)
        ");
        $sql->execute([
            'firma_id' => $_SESSION['firma_id'],
            'evrak_id' => $gelenId,
            'dosya_adi' => $file['dosya_adi'],
            'dosya_yolu' => $file['dosya_yolu'],
            'mime_tipi' => $file['mime_tipi'] ?? null,
            'dosya_boyutu' => (int) ($file['dosya_boyutu'] ?? 0),
            'user_id' => (int) ($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0) ?: null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function deleteCevapDosyalari(int $gelenId, array $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $this->db->prepare("UPDATE evrak_takip_cevap_ekleri SET silinme_tarihi = NOW() WHERE id IN ({$in}) AND evrak_id = ? AND firma_id = ? AND silinme_tarihi IS NULL")
            ->execute([...$ids, $gelenId, (int) $_SESSION['firma_id']]);
    }

    public function getCevapYazilariMap(array $gelenIds): array
    {
        $gelenIds = array_values(array_unique(array_filter(array_map('intval', $gelenIds))));
        if ($gelenIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($gelenIds), '?'));
        $sql = $this->db->prepare("
            SELECT et.id, et.ilgili_evrak_id, et.evrak_no, et.konu
            FROM {$this->table} et
            WHERE et.ilgili_evrak_id IN ({$placeholders})
              AND et.evrak_tipi = 'giden'
              AND et.firma_id = ?
              AND et.silinme_tarihi IS NULL
            ORDER BY et.tarih DESC, et.id DESC
        ");
        $sql->execute([...$gelenIds, (int) $_SESSION['firma_id']]);
        $map = [];
        foreach ($sql->fetchAll(\PDO::FETCH_OBJ) as $row) {
            $map[(int) $row->ilgili_evrak_id][] = $row;
        }
        return $map;
    }

    /**
     * Evrakı cevaplandı olarak işaretler
     */
    public function markAsReplied($id, $tarih)
    {
        $sql = $this->db->prepare("
            UPDATE {$this->table} 
            SET cevap_verildi_mi = 1, 
                cevap_tarihi = :cevap_tarihi 
            WHERE id = :id 
            AND firma_id = :firma_id
        ");
        return $sql->execute([
            'cevap_tarihi' => $tarih,
            'id' => $id,
            'firma_id' => $_SESSION['firma_id']
        ]);
    }

    /**
     * Takvim ve dashboard alarmları için son tarihi olan gelen evrakları getirir
     */
    public function getTakvimEvraklar(int $firmaId, ?string $baslangic = null, ?string $bitis = null): array
    {
        $visibilityBindings = [];
        $visibilitySql = (new EvrakSevkModel())->visibilitySql('et', $visibilityBindings);
        $sql = "SELECT et.id, et.evrak_no, et.konu, et.kurum_adi, et.tarih, et.son_tarih, et.cevap_verildi_mi,
                       p.adi_soyadi as personel_adi
                FROM {$this->table} et
                LEFT JOIN personel p ON et.personel_id = p.id
                WHERE et.firma_id = :firma_id 
                  AND et.silinme_tarihi IS NULL 
                  AND et.evrak_tipi = 'gelen'
                  AND et.son_tarih IS NOT NULL
                  AND et.gelen_tur = 'islem'
                  AND COALESCE(et.cevap_verildi_mi, 0) = 0
                  AND {$visibilitySql}";
        
        $params = [':firma_id' => $firmaId];
        foreach ($visibilityBindings as $name => $value) {
            $params[':' . $name] = $value;
        }
        
        if ($baslangic && $bitis) {
            $sql .= " AND et.son_tarih BETWEEN :baslangic AND :bitis";
            $params[':baslangic'] = $baslangic;
            $params[':bitis'] = $bitis;
        } elseif ($baslangic) {
            $sql .= " AND et.son_tarih >= :baslangic";
            $params[':baslangic'] = $baslangic;
        }
        
        $sql .= " ORDER BY et.son_tarih ASC, et.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }
}
