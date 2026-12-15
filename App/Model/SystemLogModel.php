<?php

namespace App\Model;

use App\Model\Model;
use PDO;

/**
 * SystemLogModel Class
 * Handles system logging operations
 */
class SystemLogModel extends Model
{
    protected $table = 'system_logs';

    // Log Seviyeleri
    const LEVEL_INFO = 0; // Rutin bilgilendirici (nöbet tipi değişimi, vb.)
    const LEVEL_IMPORTANT = 1; // Önemli (giriş/çıkış, silme, excel yükleme, personel ekleme)
    const LEVEL_WARNING = 1; // Uyarı / önemli işlem aliası
    const LEVEL_CRITICAL = 2; // Kritik (toplu silme, güvenlik olayları)
    const LEVEL_PAGE_VIEW = 3; // Sayfa görüntüleme logları
    const CRON_ACTION_PREFIX = 'Cron - ';
    const ACTION_DEDUPE_SECONDS = 15;
    const PAGE_VIEW_DEDUPE_SECONDS = 300;

    /**
     * Personel PWA, users hesabı yerine personel oturumuyla çalışır ve
     * user_id=0 kaydeder. Açıklamadaki aktör adını mevcut ve yeni loglarda
     * Kullanıcı alanına taşıyan ortak SQL ifadesi.
     */
    private function systemLogActorNameSql(string $logAlias = 'l', string $userAlias = 'u'): string
    {
        return "CASE
                    WHEN {$logAlias}.user_id = 0
                         AND {$logAlias}.description LIKE '[Personel PWA] %'
                    THEN NULLIF(TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(
                        SUBSTRING({$logAlias}.description, CHAR_LENGTH('[Personel PWA] ') + 1),
                        ' tarafından ', 1), ' (ID:', 1), ' #', 1)), '')
                    ELSE NULL
                END";
    }

    private function systemLogPageNameSql(string $logAlias = 'l'): string
    {
        return "CASE
                    WHEN {$logAlias}.description LIKE '[Personel PWA] % tarafından % sayfası görüntülendi.%'
                    THEN TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX({$logAlias}.description, ' tarafından ', -1), ' sayfası görüntülendi.', 1))
                    WHEN LOCATE('] ', {$logAlias}.description) > 0
                         AND {$logAlias}.description LIKE '% sayfası görüntülendi.%'
                    THEN TRIM(SUBSTRING_INDEX(SUBSTRING({$logAlias}.description, LOCATE('] ', {$logAlias}.description) + 2), ' sayfası görüntülendi.', 1))
                    ELSE COALESCE(NULLIF({$logAlias}.description, ''), 'Bilinmeyen Sayfa')
                END";
    }

    private function systemLogPlatformSql(string $logAlias = 'l'): string
    {
        return "CASE
                    WHEN {$logAlias}.description LIKE '[Personel PWA]%' THEN 'Personel PWA'
                    WHEN {$logAlias}.description LIKE '[Mobil SPA]%' THEN 'Mobil SPA'
                    WHEN {$logAlias}.description LIKE '[Mobile]%' THEN 'Mobil Panel'
                    WHEN {$logAlias}.description LIKE '[KASKİ Portal]%' THEN 'KASKİ Portal'
                    WHEN {$logAlias}.description LIKE '[Desktop]%' THEN 'Masaüstü'
                    ELSE 'Diğer'
                END";
    }

    public function __construct()
    {
        parent::__construct($this->table);
    }

    public function logPageView($userId, $pageName, $platform = 'Desktop')
    {
        $description = "[$platform] $pageName sayfası görüntülendi.";
        return $this->writeLog(
            (int) $userId,
            (int) ($_SESSION['firma_id'] ?? 0),
            'Sayfa Görüntüleme',
            $description,
            self::LEVEL_PAGE_VIEW,
            self::PAGE_VIEW_DEDUPE_SECONDS
        );
    }

    public function logAction($userId, $actionType, $description, $level = self::LEVEL_INFO)
    {
        return $this->writeLog(
            (int) $userId,
            (int) ($_SESSION['firma_id'] ?? 0),
            (string) $actionType,
            $this->withClientSource((string) $description),
            (int) $level,
            (int) $level === self::LEVEL_INFO ? self::ACTION_DEDUPE_SECONDS : 0
        );
    }

    public function logActionForFirm(int $firmId, int $userId, string $actionType, string $description, int $level = self::LEVEL_INFO)
    {
        return $this->writeLog(
            max(0, $userId),
            max(0, $firmId),
            $actionType,
            $this->withClientSource($description),
            $level,
            $level === self::LEVEL_INFO ? self::ACTION_DEDUPE_SECONDS : 0
        );
    }

    private function writeLog(int $userId, int $firmId, string $actionType, string $description, int $level, int $dedupeSeconds, array $extra = [])
    {
        try {
            if ($dedupeSeconds > 0 && $this->isRecentDuplicate($userId, $firmId, $actionType, $description, $dedupeSeconds)) {
                return true;
            }

            $data = [
                'user_id' => $userId,
                'firma_id' => $firmId,
                'action_type' => $actionType,
                'description' => $description,
                'level' => $level,
            ];

            if ($this->detailColumnsAvailable()) {
                $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
                $agent = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
                $data['ip_address'] = $ip !== '' ? mb_substr($ip, 0, 45) : null;
                $data['user_agent'] = $agent !== '' ? mb_substr($agent, 0, 255) : null;
                foreach (['table_name', 'record_id', 'changes'] as $key) {
                    if (isset($extra[$key])) {
                        $data[$key] = $extra[$key];
                    }
                }
            }

            return $this->saveWithAttr($data);
        } catch (\Throwable $e) {
            error_log('Sistem log yazma hatası: ' . $e->getMessage());
            return false;
        }
    }

    public function detailColumnsAvailable(): bool
    {
        static $available = null;
        if ($available === null) {
            try {
                $stmt = $this->db->query("SHOW COLUMNS FROM {$this->table} LIKE 'changes'");
                $available = (bool) $stmt->fetch();
            } catch (\Throwable $e) {
                $available = false;
            }
        }
        return $available;
    }

    public function logRecordChange(string $operation, string $table, int $recordId, string $label, ?array $old, ?array $new, array $ignore = []): bool
    {
        $ignoreFields = array_merge(['updated_at', 'created_at', 'guncelleme_tarihi'], $ignore);
        $changes = [];

        if ($operation === 'update') {
            foreach ((array) $new as $field => $value) {
                if (in_array($field, $ignoreFields, true) || $field === 'id') {
                    continue;
                }
                $before = $this->auditValue($field, $old[$field] ?? null);
                $after = $this->auditValue($field, $value);
                if ($before === $after) {
                    continue;
                }
                $changes[] = ['field' => $field, 'old' => $before, 'new' => $after];
            }
            if (!$changes) {
                return false;
            }
        } else {
            $source = $operation === 'insert' ? (array) $new : (array) $old;
            foreach ($source as $field => $value) {
                if (in_array($field, $ignoreFields, true) || $field === 'id') {
                    continue;
                }
                $shown = $this->auditValue($field, $value);
                if ($shown === '') {
                    continue;
                }
                $changes[] = $operation === 'insert'
                    ? ['field' => $field, 'old' => '', 'new' => $shown]
                    : ['field' => $field, 'old' => $shown, 'new' => ''];
            }
        }

        $summary = [];
        if ($operation === 'update') {
            foreach (array_slice($changes, 0, 6) as $change) {
                $summary[] = $change['field'] . ': ' . ($change['old'] === '' ? 'Boş' : $change['old']) . ' → ' . ($change['new'] === '' ? 'Boş' : $change['new']);
            }
            if (count($changes) > 6) {
                $summary[] = '+' . (count($changes) - 6) . ' alan';
            }
        }

        $verb = ['insert' => 'oluşturuldu', 'update' => 'güncellendi', 'delete' => 'silindi'][$operation] ?? $operation;
        $description = sprintf('%s %s (ID: %d)', $label, $verb, $recordId);
        if ($summary) {
            $description .= ' - ' . mb_substr(implode(', ', $summary), 0, 700);
        }

        $userId = (int) ($_SESSION['user']->id ?? $_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
        $result = $this->writeLog(
            $userId,
            (int) ($_SESSION['firma_id'] ?? 0),
            'Kayıt ' . ucfirst($verb),
            $this->withClientSource($description),
            self::LEVEL_IMPORTANT,
            0,
            [
                'table_name' => $table,
                'record_id' => $recordId,
                'changes' => json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
            ]
        );
        return $result !== false;
    }

    private function auditValue(string $field, $value): string
    {
        if ($value === null) {
            return '';
        }
        if (preg_match('/(sifre|password|parola|token|secret|api_key|auth_key|private_key)/i', $field)) {
            return '********';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        $text = trim((string) $value);
        if (is_numeric($text) && str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }
        return mb_substr($text, 0, 500);
    }

    private function isRecentDuplicate(int $userId, int $firmId, string $actionType, string $description, int $seconds): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM {$this->table}
            WHERE archived_at IS NULL
              AND created_at >= (NOW() - INTERVAL ? SECOND)
              AND user_id = ? AND firma_id = ? AND action_type = ? AND description = ?
            LIMIT 1");
        $stmt->execute([$seconds, $userId, $firmId, $actionType, $description]);
        return (bool) $stmt->fetchColumn();
    }

    public function logPersonelTalep(int $personelId, string $actionType, string $description, int $kayitId = 0): void
    {
        try {
            $stmt = $this->db->prepare("SELECT firma_id, adi_soyadi FROM personel WHERE id = ? LIMIT 1");
            $stmt->execute([$personelId]);
            $personel = $stmt->fetch(\PDO::FETCH_OBJ);
            if (!$personel) {
                return;
            }

            $mesaj = sprintf(
                '%s (Personel ID: %d)%s - %s',
                (string) $personel->adi_soyadi,
                $personelId,
                $kayitId > 0 ? ' [Kayıt ID: ' . $kayitId . ']' : '',
                $description
            );
            $this->logActionForFirm((int) $personel->firma_id, 0, $actionType, $mesaj, self::LEVEL_IMPORTANT);
        } catch (\Throwable $e) {
            error_log('Personel talep log hatası: ' . $e->getMessage());
        }
    }

    /**
     * Mobil SPA, aynı API ve oturum altyapısını masaüstüyle paylaştığı için
     * istemci kaynağını log açıklamasında merkezi ve tutarlı biçimde işaretler.
     */
    private function withClientSource(string $description): string
    {
        $source = strtolower(trim((string) ($_SERVER['HTTP_X_CLIENT_SOURCE'] ?? '')));
        if ($source !== 'mobile-spa') {
            return $description;
        }

        if (str_starts_with($description, '[Mobil SPA]')) {
            return $description;
        }

        if (str_starts_with($description, 'Mobil SPA -')) {
            $description = ltrim(substr($description, strlen('Mobil SPA -')));
        }

        return '[Mobil SPA] ' . $description;
    }

    /**
     * Belirli bir IP'den, verilen action_type için son X dakikada kaydedilmiş
     * başarısız kimlik doğrulama denemesi sayısını döndürür (basit rate-limit kontrolü).
     * Başarısız girişler description alanına "AUTH_FAIL | IP: x.x.x.x | ..." formatında yazılmalıdır.
     */
    public function countRecentFailedApiAttempts(string $ip, string $actionType, int $minutes = 15): int
    {
        $sql = "SELECT COUNT(*) as total FROM {$this->table}
                WHERE action_type = ? AND description LIKE 'AUTH_FAIL%' AND description LIKE ?
                AND created_at >= (NOW() - INTERVAL ? MINUTE)";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$actionType, '%IP: ' . $ip . '%', $minutes]);
        return (int) $stmt->fetch(PDO::FETCH_OBJ)->total;
    }

    /**
     * Get recent logs with user details
     * @param int $limit Limit
     * @param int|null $minLevel Minimum log seviyesi (null = tüm loglar)
     */
    public function getRecentLogs($limit = 10, $minLevel = self::LEVEL_IMPORTANT)
    {
        $levelCondition = '';
        if ($minLevel !== null) {
            $levelCondition = 'AND COALESCE(l.level, 0) >= ' . intval($minLevel);
        }

        $sql = "SELECT l.*, u.adi_soyadi 
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE l.firma_id = :firma_id {$levelCondition}
                ORDER BY l.created_at DESC 
                LIMIT :limit";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':firma_id', $_SESSION["firma_id"] ?? 0, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getRecentByActionType(string $actionType, int $firmaId, int $limit = 8): array
    {
        $stmt = $this->db->prepare("SELECT l.description, l.created_at, u.adi_soyadi
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE l.firma_id = :firma_id AND l.action_type = :action_type
                ORDER BY l.created_at DESC, l.id DESC
                LIMIT :limit");
        $stmt->bindValue(':firma_id', $firmaId, PDO::PARAM_INT);
        $stmt->bindValue(':action_type', $actionType, PDO::PARAM_STR);
        $stmt->bindValue(':limit', max(1, min(50, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function findKepGonderenKullanici(int $firmaId, string $kepId): ?string
    {
        if ($kepId === '') {
            return null;
        }
        $stmt = $this->db->prepare("SELECT COALESCE(NULLIF(u.adi_soyadi, ''), u.user_name)
                FROM {$this->table} l
                INNER JOIN users u ON u.id = l.user_id
                WHERE l.firma_id = :firma_id AND l.action_type = 'KEP Gönderimi' AND l.description LIKE :aranan ESCAPE '!'
                ORDER BY l.id DESC
                LIMIT 1");
        $stmt->execute([
            'firma_id' => $firmaId,
            'aranan' => '%PTT KepId: ' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $kepId) . '%',
        ]);
        $ad = $stmt->fetchColumn();
        return $ad !== false && $ad !== null && $ad !== '' ? (string) $ad : null;
    }


    /**
     * Get all logs with filtering
     */
    public function getAllLogs($filters = [])
    {
        $conditions = ['l.firma_id = ?'];
        $params = [$_SESSION['firma_id']];

        if (!empty($filters['action_type'])) {
            $conditions[] = 'l.action_type = ?';
            $params[] = $filters['action_type'];
        }

        if (!empty($filters['user_id'])) {
            $conditions[] = 'l.user_id = ?';
            $params[] = $filters['user_id'];
        }

        if (!empty($filters['date_start'])) {
            $conditions[] = 'DATE(l.created_at) >= ?';
            $params[] = $filters['date_start'];
        }

        if (!empty($filters['date_end'])) {
            $conditions[] = 'DATE(l.created_at) <= ?';
            $params[] = $filters['date_end'];
        }

        if (isset($filters['level']) && $filters['level'] !== '') {
            $conditions[] = 'l.level = ?';
            $params[] = intval($filters['level']);
        }

        if (isset($filters['min_level']) && $filters['min_level'] !== '') {
            $conditions[] = 'l.level >= ?';
            $params[] = intval($filters['min_level']);
        }

        if (isset($filters['max_level']) && $filters['max_level'] !== '') {
            $conditions[] = 'l.level <= ?';
            $params[] = intval($filters['max_level']);
        }

        if (!empty($filters['search'])) {
            $conditions[] = '(l.description LIKE ? OR l.action_type LIKE ? OR u.adi_soyadi LIKE ?)';
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        if (!empty($filters['column_user'])) {
            $conditions[] = 'u.adi_soyadi LIKE ?';
            $params[] = '%' . $filters['column_user'] . '%';
        }
        if (!empty($filters['column_action'])) {
            $conditions[] = 'l.action_type LIKE ?';
            $params[] = '%' . $filters['column_action'] . '%';
        }
        if (!empty($filters['column_description'])) {
            $conditions[] = 'l.description LIKE ?';
            $params[] = '%' . $filters['column_description'] . '%';
        }
        if (!empty($filters['column_date'])) {
            $conditions[] = 'DATE(l.created_at) = ?';
            $params[] = $filters['column_date'];
        }

        $where = implode(' AND ', $conditions);

        $sql = "SELECT l.*, u.adi_soyadi 
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE {$where}
                ORDER BY l.created_at DESC";

        if (isset($filters['limit']) && isset($filters['offset'])) {
            $sql .= " LIMIT " . intval($filters['limit']) . " OFFSET " . intval($filters['offset']);
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Get count of filtered logs
     */
    public function getLogsCount($filters = [])
    {
        $conditions = ['l.firma_id = ?'];
        $params = [$_SESSION['firma_id']];

        if (!empty($filters['action_type'])) {
            $conditions[] = 'l.action_type = ?';
            $params[] = $filters['action_type'];
        }

        if (!empty($filters['user_id'])) {
            $conditions[] = 'l.user_id = ?';
            $params[] = $filters['user_id'];
        }

        if (isset($filters['level']) && $filters['level'] !== '') {
            $conditions[] = 'l.level = ?';
            $params[] = intval($filters['level']);
        }

        if (isset($filters['min_level']) && $filters['min_level'] !== '') {
            $conditions[] = 'l.level >= ?';
            $params[] = intval($filters['min_level']);
        }

        if (isset($filters['max_level']) && $filters['max_level'] !== '') {
            $conditions[] = 'l.level <= ?';
            $params[] = intval($filters['max_level']);
        }

        if (!empty($filters['search'])) {
            $conditions[] = '(l.description LIKE ? OR l.action_type LIKE ? OR u.adi_soyadi LIKE ?)';
            $searchTerm = '%' . $filters['search'] . '%';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        if (!empty($filters['column_user'])) {
            $conditions[] = 'u.adi_soyadi LIKE ?';
            $params[] = '%' . $filters['column_user'] . '%';
        }
        if (!empty($filters['column_action'])) {
            $conditions[] = 'l.action_type LIKE ?';
            $params[] = '%' . $filters['column_action'] . '%';
        }
        if (!empty($filters['column_description'])) {
            $conditions[] = 'l.description LIKE ?';
            $params[] = '%' . $filters['column_description'] . '%';
        }
        if (!empty($filters['column_date'])) {
            $conditions[] = 'DATE(l.created_at) = ?';
            $params[] = $filters['column_date'];
        }

        $where = implode(' AND ', $conditions);

        $sql = "SELECT COUNT(*) as total 
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE {$where}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_OBJ)->total;
    }

    /**
     * Get distinct action types for filter dropdown
     */
    public function getDistinctActionTypes()
    {
        $sql = "SELECT DISTINCT action_type 
                FROM {$this->table} 
                WHERE firma_id = ? 
                ORDER BY action_type ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(1, $_SESSION['firma_id'], PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Get distinct users who have logs
     */
    public function getDistinctLogUsers()
    {
        $sql = "SELECT DISTINCT l.user_id, u.adi_soyadi 
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE l.firma_id = ? AND u.adi_soyadi IS NOT NULL
                ORDER BY u.adi_soyadi ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(1, $_SESSION['firma_id'], PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Aktivite denetim ekranında kullanılan firma bazlı KPI ve trend verileri.
     */
    public function getActivityDashboardData(bool $forceRefresh = false): array
    {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $cacheDir = dirname(__DIR__, 2) . '/cache/activity_dashboard';
        $cacheFile = $cacheDir . "/data_{$firmaId}_activity_dashboard.json";

        if (!$forceRefresh && file_exists($cacheFile) && (time() - filemtime($cacheFile)) < 300) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached)) {
                return $cached;
            }
        }

        $summarySql = "SELECT
                SUM(CASE WHEN created_at >= CURDATE() AND COALESCE(level, 0) <> :page_level_1 THEN 1 ELSE 0 END) AS today_operations,
                SUM(CASE WHEN created_at >= CURDATE() AND action_type = 'Başarılı Giriş' THEN 1 ELSE 0 END) AS today_logins,
                SUM(CASE WHEN created_at >= CURDATE() AND COALESCE(level, 0) = :critical_level THEN 1 ELSE 0 END) AS today_critical,
                SUM(CASE WHEN created_at >= CURDATE() AND COALESCE(level, 0) = :page_level_2 THEN 1 ELSE 0 END) AS today_views,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND COALESCE(level, 0) = :page_level_3 THEN 1 ELSE 0 END) AS month_views,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND COALESCE(level, 0) = :page_level_4 AND description LIKE '[Personel PWA]%' THEN 1 ELSE 0 END) AS month_pwa_views
            FROM {$this->table}
            WHERE firma_id = :firma_id
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        $summaryStmt = $this->db->prepare($summarySql);
        $summaryStmt->execute([
            ':page_level_1' => self::LEVEL_PAGE_VIEW,
            ':page_level_2' => self::LEVEL_PAGE_VIEW,
            ':page_level_3' => self::LEVEL_PAGE_VIEW,
            ':page_level_4' => self::LEVEL_PAGE_VIEW,
            ':critical_level' => self::LEVEL_CRITICAL,
            ':firma_id' => $firmaId,
        ]);
        $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalStmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE firma_id = :firma_id");
        $totalStmt->execute([':firma_id' => $firmaId]);
        $summary['total'] = (int) $totalStmt->fetchColumn();

        $trendSql = "SELECT DATE(created_at) AS log_date,
                SUM(CASE WHEN COALESCE(level, 0) <> :page_level_1 THEN 1 ELSE 0 END) AS operation_count,
                SUM(CASE WHEN COALESCE(level, 0) = :page_level_2 THEN 1 ELSE 0 END) AS page_count,
                SUM(CASE WHEN action_type = 'Başarılı Giriş' THEN 1 ELSE 0 END) AS login_count
            FROM {$this->table}
            WHERE firma_id = :firma_id
              AND created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
            GROUP BY DATE(created_at)
            ORDER BY log_date";
        $trendStmt = $this->db->prepare($trendSql);
        $trendStmt->execute([
            ':page_level_1' => self::LEVEL_PAGE_VIEW,
            ':page_level_2' => self::LEVEL_PAGE_VIEW,
            ':firma_id' => $firmaId,
        ]);
        $trendMap = [];
        foreach ($trendStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $trendMap[$row['log_date']] = $row;
        }

        $trend = ['labels' => [], 'operations' => [], 'views' => [], 'logins' => []];
        for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
            $date = date('Y-m-d', strtotime('-' . $daysAgo . ' days'));
            $row = $trendMap[$date] ?? [];
            $trend['labels'][] = date('d.m', strtotime($date));
            $trend['operations'][] = (int) ($row['operation_count'] ?? 0);
            $trend['views'][] = (int) ($row['page_count'] ?? 0);
            $trend['logins'][] = (int) ($row['login_count'] ?? 0);
        }

        $actorNameSql = $this->systemLogActorNameSql('l', 'u');
        $pageNameSql = $this->systemLogPageNameSql('l');
        $platformSql = $this->systemLogPlatformSql('l');

        // Tek sorguda son 7 günün sayfa görüntüleme aktivitelerini çekip PHP tarafında grupluyoruz
        $pageStmt = $this->db->prepare("SELECT
                COALESCE(NULLIF(u.adi_soyadi, ''), {$actorNameSql}, 'Sistem') AS actor_name,
                {$pageNameSql} AS page_name,
                {$platformSql} AS platform_name,
                l.created_at
            FROM {$this->table} l
            LEFT JOIN users u ON u.id = l.user_id
            WHERE l.firma_id = :firma_id
              AND l.level = :page_level
              AND l.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $pageStmt->execute([':firma_id' => $firmaId, ':page_level' => self::LEVEL_PAGE_VIEW]);
        $activities = $pageStmt->fetchAll(PDO::FETCH_ASSOC);

        $visitors = [];
        $pages = [];
        $platforms = [];
        $visitorPageVisits = [];

        foreach ($activities as $row) {
            $actor = (string) $row['actor_name'];
            $page = (string) $row['page_name'];
            $plat = (string) $row['platform_name'];
            $date = $row['created_at'];

            if (!isset($visitors[$actor])) {
                $visitors[$actor] = ['actor_name' => $actor, 'visit_count' => 0, 'pages_set' => [], 'last_visit' => $date];
            }
            $visitors[$actor]['visit_count']++;
            $visitors[$actor]['pages_set'][$page] = true;
            if ($date > $visitors[$actor]['last_visit']) {
                $visitors[$actor]['last_visit'] = $date;
            }

            $visitorPageVisits[$actor][$page] = ($visitorPageVisits[$actor][$page] ?? 0) + 1;

            if (!isset($pages[$page])) {
                $pages[$page] = ['page_name' => $page, 'visit_count' => 0, 'actors_set' => [], 'last_visit' => $date];
            }
            $pages[$page]['visit_count']++;
            $pages[$page]['actors_set'][$actor] = true;
            if ($date > $pages[$page]['last_visit']) {
                $pages[$page]['last_visit'] = $date;
            }

            $platforms[$plat] = ($platforms[$plat] ?? 0) + 1;
        }

        uasort($visitors, function ($a, $b) {
            if ($a['visit_count'] === $b['visit_count']) {
                return strcmp($b['last_visit'], $a['last_visit']);
            }
            return $b['visit_count'] <=> $a['visit_count'];
        });

        $topVisitors = [];
        $i = 0;
        foreach ($visitors as $actor => $v) {
            if ($i++ >= 8) break;
            $pList = $visitorPageVisits[$actor] ?? [];
            arsort($pList);
            $formattedPages = [];
            $pCount = 0;
            foreach ($pList as $pName => $cnt) {
                if ($pCount++ >= 5) break;
                $formattedPages[] = ['name' => $pName, 'visits' => (int) $cnt];
            }
            $topVisitors[] = [
                'actor_name' => $v['actor_name'],
                'visit_count' => (int) $v['visit_count'],
                'page_count' => (int) count($v['pages_set']),
                'last_visit' => $v['last_visit'],
                'pages' => $formattedPages
            ];
        }

        uasort($pages, function ($a, $b) {
            if ($a['visit_count'] === $b['visit_count']) {
                return strcmp($b['last_visit'], $a['last_visit']);
            }
            return $b['visit_count'] <=> $a['visit_count'];
        });

        $topPages = [];
        $i = 0;
        foreach ($pages as $page => $p) {
            if ($i++ >= 8) break;
            $topPages[] = [
                'page_name' => $p['page_name'],
                'visit_count' => (int) $p['visit_count'],
                'visitor_count' => (int) count($p['actors_set']),
                'last_visit' => $p['last_visit']
            ];
        }

        arsort($platforms);
        $platformList = [];
        foreach ($platforms as $pName => $cnt) {
            $platformList[] = ['platform_name' => $pName, 'visit_count' => (int) $cnt];
        }

        $criticalStmt = $this->db->prepare("SELECT l.created_at,
                COALESCE(NULLIF(u.adi_soyadi, ''), {$actorNameSql}, 'Sistem') AS actor_name,
                COALESCE(NULLIF(l.action_type, ''), 'Sistem Olayı') AS action_type,
                COALESCE(l.description, '') AS description
            FROM {$this->table} l
            LEFT JOIN users u ON u.id = l.user_id
            WHERE l.firma_id = :firma_id AND l.level = :critical_level
            ORDER BY l.created_at DESC, l.id DESC
            LIMIT 6");
        $criticalStmt->execute([':firma_id' => $firmaId, ':critical_level' => self::LEVEL_CRITICAL]);
        $recentCritical = $criticalStmt->fetchAll(PDO::FETCH_ASSOC);

        $result = [
            'total' => (int) ($summary['total'] ?? 0),
            'today_operations' => (int) ($summary['today_operations'] ?? 0),
            'today_logins' => (int) ($summary['today_logins'] ?? 0),
            'today_critical' => (int) ($summary['today_critical'] ?? 0),
            'today_views' => (int) ($summary['today_views'] ?? 0),
            'month_views' => (int) ($summary['month_views'] ?? 0),
            'month_pwa_views' => (int) ($summary['month_pwa_views'] ?? 0),
            'active_visitors' => count($visitors),
            'unique_pages' => count($pages),
            'top_visitors' => $topVisitors,
            'top_pages' => $topPages,
            'platforms' => $platformList,
            'recent_critical' => $recentCritical,
            'trend' => $trend,
        ];

        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0777, true);
        }
        @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return $result;
    }

    /**
     * Farklı aktivite kaynaklarını denetim günlüğü için ortak bir yapıda listeler.
     */
    public function getUnifiedActivities(array $filters = []): array
    {
        [$sql, $params] = $this->buildUnifiedActivityQuery($filters, false);
        $sortColumns = [
            'date' => 'activity_date',
            'user' => 'user_name',
            'type' => 'event_type',
            'module' => 'module_name',
            'detail' => 'detail',
            'related' => 'related_record',
        ];
        $sortColumn = $sortColumns[(string) ($filters['sort'] ?? 'date')] ?? 'activity_date';
        $sortDirection = strtolower((string) ($filters['direction'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $sql .= " ORDER BY activity.{$sortColumn} {$sortDirection}, activity.activity_date DESC, activity.id DESC LIMIT :limit OFFSET :offset";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', max(1, (int) ($filters['limit'] ?? 25)), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, (int) ($filters['offset'] ?? 0)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getUnifiedActivitiesCount(array $filters = []): int
    {
        $hasTextFilter = false;
        foreach (['search', 'date', 'user', 'type', 'module', 'detail', 'related'] as $filterKey) {
            if (!empty($filters[$filterKey])) {
                $hasTextFilter = true;
                break;
            }
        }
        if (!$hasTextFilter) {
            return $this->getUnifiedActivitiesFastCount($filters);
        }
        [$sql, $params] = $this->buildUnifiedActivityQuery($filters, true);
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** Arşiv ve zaman kapsamı tüm kaynaklarda sayım/liste için aynıdır. */
    private function activityScope(array $filters, string $alias, string $dateColumn, string $key, array &$params): string
    {
        $scope = $filters['scope'] ?? '7';
        $prefix = $alias === '' ? '' : $alias . '.';
        if ($scope === 'archive') {
            return " AND {$prefix}archived_at IS NOT NULL";
        }
        if ($scope === 'all') {
            return '';
        }
        $days = $scope === '90' ? 90 : ($scope === '30' ? 30 : 7);
        $params[':since_' . $key] = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
        return " AND {$prefix}archived_at IS NULL AND {$prefix}{$dateColumn} >= :since_{$key}";
    }

    /** CLI görevi: kalıcı silme yapmadan, sınırlı partilerle arşivler. */
    public function archiveExpiredActivities(int $batchSize = 1000): array
    {
        $batchSize = max(1, min(5000, $batchSize));
        $policies = [
            'system_logs' => ['created_at', "CASE
                WHEN level IN (1, 2) OR action_type LIKE '%Sil%' OR action_type LIKE '%Giriş%' OR action_type LIKE '%Çıkış%' OR description LIKE 'AUTH_FAIL%' THEN :important
                WHEN level = 3 THEN :views ELSE :routine END"],
            'personel_giris_loglari' => ['giris_tarihi', ':important'],
            'ai_agent_logs' => ['created_at', "CASE WHEN status = 'error' THEN :important ELSE :routine END"],
        ];
        $result = [];
        foreach ($policies as $table => [$date, $cutoff]) {
            $params = [];
            foreach (['important' => '-1 year', 'views' => '-30 days', 'routine' => '-90 days'] as $key => $interval) {
                if (strpos($cutoff, ':' . $key) !== false) {
                    $params[':' . $key] = date('Y-m-d H:i:s', strtotime($interval));
                }
            }
            $stmt = $this->db->prepare("UPDATE {$table} SET archived_at = NOW()
                WHERE archived_at IS NULL AND {$date} < ({$cutoff}) ORDER BY {$date}, id LIMIT :batch");
            foreach ($params as $key => $value) $stmt->bindValue($key, $value);
            $stmt->bindValue(':batch', $batchSize, PDO::PARAM_INT);
            $stmt->execute();
            $result[$table] = $stmt->rowCount();
        }
        return $result;
    }

    private function cronActionSql(string $alias): string
    {
        return "({$alias}action_type LIKE 'Cron - %' OR {$alias}action_type = 'EDM Gelen Fatura Senkronizasyonu')";
    }

    private function getUnifiedActivitiesFastCount(array $filters): int
    {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $category = (string) ($filters['category'] ?? '');
        $queries = [];
        $params = [];

        if ($category !== 'ai') {
            $systemWhere = 'firma_id = :firma_system_count';
            if ($category === 'view') $systemWhere .= ' AND level = 3';
            elseif ($category === 'login') $systemWhere .= " AND action_type = 'Başarılı Giriş'";
            elseif ($category === 'critical') $systemWhere .= ' AND level = 2';
            elseif ($category === 'delete') $systemWhere .= " AND action_type LIKE '%Sil%'";
            elseif ($category === 'cron') $systemWhere .= " AND " . $this->cronActionSql('');
            elseif ($category === 'operation') $systemWhere .= " AND COALESCE(level, 0) <> 3 AND action_type <> 'Başarılı Giriş' AND level <> 2 AND action_type NOT LIKE '%Sil%' AND NOT (" . $this->cronActionSql('') . ")";
            $systemWhere .= $this->activityScope($filters, '', 'created_at', 'system_count', $params);
            $queries[] = "SELECT COUNT(*) AS cnt FROM system_logs WHERE {$systemWhere}";
            $params[':firma_system_count'] = $firmaId;
        }
        if (in_array($category, ['', 'login'], true)) {
            $queries[] = 'SELECT COUNT(*) AS cnt FROM personel_giris_loglari pg INNER JOIN personel p ON p.id = pg.personel_id WHERE p.firma_id = :firma_personel_count' . $this->activityScope($filters, 'pg', 'giris_tarihi', 'personel_count', $params);
            $params[':firma_personel_count'] = $firmaId;
        }
        if (!empty($filters['include_ai']) && in_array($category, ['', 'ai'], true)) {
            $queries[] = 'SELECT COUNT(*) AS cnt FROM ai_agent_logs WHERE firma_id = :firma_ai_count' . $this->activityScope($filters, '', 'created_at', 'ai_count', $params);
            $params[':firma_ai_count'] = $firmaId;
        }

        $stmt = $this->db->prepare('SELECT COALESCE(SUM(counts.cnt), 0) FROM (' . implode(' UNION ALL ', $queries) . ') counts');
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    private function buildUnifiedActivityQuery(array $filters, bool $countOnly): array
    {
        $firmaId = (int) ($_SESSION['firma_id'] ?? 0);
        $category = (string) ($filters['category'] ?? '');
        $includeSystem = !in_array($category, ['ai'], true);
        $includePersonnel = in_array($category, ['', 'login'], true);
        $includeAi = !empty($filters['include_ai']) && in_array($category, ['', 'ai'], true);
        $cronL = $this->cronActionSql('l.');
        $systemDetailSql = $this->detailColumnsAvailable()
            ? "l.changes AS changes_json, CONCAT_WS(' · ', NULLIF(l.ip_address, ''), NULLIF(l.user_agent, '')) AS meta_info"
            : "NULL AS changes_json, NULL AS meta_info";
        $systemCategorySql = '';
        if ($category === 'view') {
            $systemCategorySql = ' AND l.level = 3';
        } elseif ($category === 'login') {
            $systemCategorySql = " AND l.action_type = 'Başarılı Giriş'";
        } elseif ($category === 'critical') {
            $systemCategorySql = ' AND l.level = 2';
        } elseif ($category === 'delete') {
            $systemCategorySql = " AND l.action_type LIKE '%Sil%'";
        } elseif ($category === 'cron') {
            $systemCategorySql = " AND {$cronL}";
        } elseif ($category === 'operation') {
            $systemCategorySql = " AND COALESCE(l.level, 0) <> 3 AND l.action_type <> 'Başarılı Giriş' AND l.level <> 2 AND l.action_type NOT LIKE '%Sil%' AND NOT ({$cronL})";
        }

        $parts = [];
        $params = [];
        $systemScope = $includeSystem ? $this->activityScope($filters, 'l', 'created_at', 'system', $params) : '';
        $personnelScope = $includePersonnel ? $this->activityScope($filters, 'pg', 'giris_tarihi', 'personel', $params) : '';
        $aiScope = $includeAi ? $this->activityScope($filters, 'a', 'created_at', 'ai', $params) : '';
        if ($includeSystem) {
            $actorNameSql = $this->systemLogActorNameSql('l', 'u');
            $parts[] = "
            SELECT l.id, l.created_at AS activity_date,
                   COALESCE(NULLIF(u.adi_soyadi, ''), {$actorNameSql}, 'Sistem') AS user_name,
                   CASE
                       WHEN l.level = 3 THEN 'Sayfa Ziyareti'
                       WHEN l.action_type = 'Başarılı Giriş' THEN 'Yönetici Girişi'
                       WHEN l.level = 2 THEN 'Kritik Olay'
                       ELSE COALESCE(NULLIF(l.action_type, ''), 'Sistem İşlemi')
                   END AS event_type,
                   CASE WHEN l.level = 3 THEN 'Navigasyon' WHEN l.action_type = 'Başarılı Giriş' THEN 'Oturum' WHEN {$cronL} THEN 'Cron' ELSE 'Sistem' END AS module_name,
                   l.description AS detail,
                   CASE WHEN l.level = 3 THEN 'Sayfa' WHEN l.action_type = 'Başarılı Giriş' THEN 'Yönetici Oturumu' ELSE CONCAT('Log #', l.id) END AS related_record,
                   CASE WHEN l.level = 3 THEN 'view' WHEN l.action_type = 'Başarılı Giriş' THEN 'login' WHEN {$cronL} THEN 'cron' WHEN l.level = 2 THEN 'critical' WHEN l.action_type LIKE '%Sil%' THEN 'delete' ELSE 'operation' END AS category,
                   COALESCE(l.level, 0) AS severity,
                   {$systemDetailSql}
            FROM system_logs l
            LEFT JOIN users u ON u.id = l.user_id
            WHERE l.firma_id = :firma_system{$systemCategorySql}{$systemScope}";
        }
        if ($includePersonnel) {
            $parts[] = "
            SELECT pg.id, pg.giris_tarihi AS activity_date, p.adi_soyadi AS user_name, 'Personel Girişi' AS event_type, 'Personel PWA' AS module_name,
                   CONCAT('Personel uygulamasına giriş yapıldı', CASE WHEN pg.tarayici IS NOT NULL AND pg.tarayici <> '' THEN CONCAT(' · ', pg.tarayici) ELSE '' END) AS detail,
                   COALESCE(NULLIF(pg.ip_adresi, ''), 'Personel Oturumu') AS related_record, 'login' AS category, 0 AS severity,
                   NULL AS changes_json, NULL AS meta_info
            FROM personel_giris_loglari pg
            INNER JOIN personel p ON p.id = pg.personel_id
            WHERE p.firma_id = :firma_personel{$personnelScope}";
        }

        if ($includeAi) {
            $parts[] = "
            SELECT a.id, a.created_at AS activity_date, COALESCE(NULLIF(u.adi_soyadi, ''), NULLIF(u.user_name, ''), CONCAT('Kullanıcı #', a.user_id)) AS user_name,
                   'Yapay Zeka Sorgusu' AS event_type, 'Yapay Zeka' AS module_name,
                   CONCAT(COALESCE(a.prompt, ''), CASE WHEN a.status IS NOT NULL THEN CONCAT(' · Durum: ', a.status) ELSE '' END) AS detail,
                   COALESCE(NULLIF(a.model_used, ''), 'AI Agent') AS related_record, 'ai' AS category, CASE WHEN a.status = 'error' THEN 2 ELSE 0 END AS severity,
                   NULL AS changes_json, NULL AS meta_info
            FROM ai_agent_logs a
            LEFT JOIN users u ON u.id = a.user_id
            WHERE a.firma_id = :firma_ai{$aiScope}";
        }
        $hasOuterFilter = false;
        foreach (['search', 'date', 'user', 'type', 'module', 'detail', 'related'] as $outerFilterKey) {
            if (!empty($filters[$outerFilterKey])) {
                $hasOuterFilter = true;
                break;
            }
        }
        $isDefaultSort = ($filters['sort'] ?? 'date') === 'date'
            && strtolower((string) ($filters['direction'] ?? 'desc')) === 'desc';
        if (!$countOnly && !$hasOuterFilter && $isDefaultSort) {
            $candidateLimit = max(1, (int) ($filters['offset'] ?? 0) + (int) ($filters['limit'] ?? 25));
            $parts = array_map(
                static fn(string $part): string => '(' . $part . ' ORDER BY 2 DESC LIMIT ' . $candidateLimit . ')',
                $parts
            );
        }
        $union = implode(' UNION ALL ', $parts);

        $conditions = [];
        if ($includeSystem) {
            $params[':firma_system'] = $firmaId;
        }
        if ($includePersonnel) {
            $params[':firma_personel'] = $firmaId;
        }
        if ($includeAi) {
            $params[':firma_ai'] = $firmaId;
        }
        $searchColumns = ['date' => 'activity_date', 'user' => 'user_name', 'type' => 'event_type', 'module' => 'module_name', 'detail' => 'detail', 'related' => 'related_record'];
        foreach ($searchColumns as $key => $column) {
            if (!empty($filters[$key])) {
                if ($key === 'date') {
                    $conditions[] = 'DATE(activity.activity_date) = :filter_date';
                    $params[':filter_date'] = $filters[$key];
                } else {
                    $conditions[] = "activity.{$column} LIKE :filter_{$key}";
                    $params[":filter_{$key}"] = '%' . $filters[$key] . '%';
                }
            }
        }
        if (!empty($filters['search'])) {
            $conditions[] = '(activity.user_name LIKE :global_search OR activity.event_type LIKE :global_search OR activity.module_name LIKE :global_search OR activity.detail LIKE :global_search OR activity.related_record LIKE :global_search)';
            $params[':global_search'] = '%' . $filters['search'] . '%';
        }

        $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
        $sql = $countOnly
            ? "SELECT COUNT(*) FROM ({$union}) activity{$where}"
            : "SELECT * FROM ({$union}) activity{$where}";
        return [$sql, $params];
    }

    /**
     * Get recent personnel login logs
     */
    public function getPersonelLoginLogs($limit = 1000, $offset = 0, $search = '')
    {
        $where = "p.firma_id = :firma_id";
        $params = [':firma_id' => $_SESSION['firma_id']];

        if (!empty($search)) {
            $where .= " AND (p.adi_soyadi LIKE :search OR pg.ip_adresi LIKE :search OR pg.tarayici LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "SELECT STRAIGHT_JOIN p.adi_soyadi, pg.id, pg.giris_tarihi as tarih, pg.ip_adresi, pg.tarayici
                FROM personel_giris_loglari pg 
                JOIN personel p ON p.id = pg.personel_id
                WHERE {$where}
                ORDER BY pg.giris_tarihi DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', intval($limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', intval($offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getPersonelLoginLogsCount($search = '')
    {
        $where = "p.firma_id = :firma_id";
        $params = [':firma_id' => $_SESSION['firma_id']];

        if (!empty($search)) {
            $where .= " AND (p.adi_soyadi LIKE :search OR pg.ip_adresi LIKE :search OR pg.tarayici LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "SELECT COUNT(*) as total
                FROM personel_giris_loglari pg 
                JOIN personel p ON p.id = pg.personel_id
                WHERE {$where}";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_OBJ)->total;
    }

    /**
     * Get user login logs
     */
    public function getUserLoginLogs($limit = 1000, $offset = 0, $search = '')
    {
        $where = "sl.action_type = 'Başarılı Giriş' AND FIND_IN_SET(:firma_id, u.firma_ids)";
        $params = [':firma_id' => $_SESSION['firma_id']];

        if (!empty($search)) {
            $where .= " AND (u.adi_soyadi LIKE :search OR sl.description LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "SELECT u.adi_soyadi, sl.id, sl.created_at as tarih, SUBSTR(sl.description, LOCATE('IP:', sl.description) + 4) as ip_adresi, 'Sistem' as tarayici
                FROM system_logs sl 
                JOIN users u ON u.id = sl.user_id
                WHERE {$where}
                ORDER BY sl.created_at DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', intval($limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', intval($offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getUserLoginLogsCount($search = '')
    {
        $where = "sl.action_type = 'Başarılı Giriş' AND FIND_IN_SET(:firma_id, u.firma_ids)";
        $params = [':firma_id' => $_SESSION['firma_id']];

        if (!empty($search)) {
            $where .= " AND (u.adi_soyadi LIKE :search OR sl.description LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "SELECT COUNT(*) as total
                FROM system_logs sl 
                JOIN users u ON u.id = sl.user_id
                WHERE {$where}";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_OBJ)->total;
    }

    /**
     * Get AI Agent query logs for dashboard and log lists
     */
    public function getAiAgentLogs($limit = 10, $offset = 0, $search = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 1;
        $where = "l.firma_id = :firma_id";
        $params = [':firma_id' => $firmaId];

        if (!empty($search)) {
            $where .= " AND (u.adi_soyadi LIKE :search OR u.user_name LIKE :search OR l.prompt LIKE :search OR l.response LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "SELECT l.id, l.user_id, COALESCE(u.adi_soyadi, u.user_name, CONCAT('Kullanıcı #', l.user_id)) as adi_soyadi, 
                       l.prompt, l.response, l.model_used, l.status, l.execution_time_ms, l.created_at
                FROM ai_agent_logs l 
                LEFT JOIN users u ON u.id = l.user_id
                WHERE {$where}
                ORDER BY l.created_at DESC LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', intval($limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', intval($offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getAiAgentLogsCount($search = '')
    {
        $firmaId = $_SESSION['firma_id'] ?? 1;
        $where = "l.firma_id = :firma_id";
        $params = [':firma_id' => $firmaId];

        if (!empty($search)) {
            $where .= " AND (u.adi_soyadi LIKE :search OR u.user_name LIKE :search OR l.prompt LIKE :search OR l.response LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "SELECT COUNT(*) as total
                FROM ai_agent_logs l 
                LEFT JOIN users u ON u.id = l.user_id
                WHERE {$where}";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_OBJ)->total;
    }

    /**
     * Get page view logs
     */
    public function getPageViewLogs($limit = 1000, $offset = 0, $search = '')
    {
        $where = "l.firma_id = :firma_id AND l.level = :level";
        $params = [':firma_id' => $_SESSION['firma_id'], ':level' => self::LEVEL_PAGE_VIEW];

        if (!empty($search)) {
            $where .= " AND (u.adi_soyadi LIKE :search OR l.description LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "SELECT l.*, u.adi_soyadi 
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE {$where}
                ORDER BY l.created_at DESC 
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', intval($limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', intval($offset), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getPageViewLogsCount($search = '')
    {
        $where = "l.firma_id = :firma_id AND l.level = :level";
        $params = [':firma_id' => $_SESSION['firma_id'], ':level' => self::LEVEL_PAGE_VIEW];

        if (!empty($search)) {
            $where .= " AND (u.adi_soyadi LIKE :search OR l.description LIKE :search)";
            $params[':search'] = '%' . $search . '%';
        }

        $sql = "SELECT COUNT(*) as total 
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                WHERE {$where}";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_OBJ)->total;
    }

    /**
     * Mobil SPA için logları filtreleme, arama ve sayfalama ile getirir
     */
    public function getMobileLogs(array $filters = [], int $firmaId = 0, bool $isSuperAdmin = false): array
    {
        $conditions = [];
        $params = [];

        if (!$isSuperAdmin && $firmaId > 0) {
            $conditions[] = '(l.firma_id = :firma_id OR l.firma_id = 0)';
            $params[':firma_id'] = $firmaId;
        } elseif ($firmaId > 0) {
            $conditions[] = '(l.firma_id = :firma_id OR l.firma_id = 0)';
            $params[':firma_id'] = $firmaId;
        }

        if (!empty($filters['date_start'])) {
            $conditions[] = 'DATE(l.created_at) >= :date_start';
            $params[':date_start'] = $filters['date_start'];
        }
        if (!empty($filters['date_end'])) {
            $conditions[] = 'DATE(l.created_at) <= :date_end';
            $params[':date_end'] = $filters['date_end'];
        }

        if (isset($filters['level']) && $filters['level'] !== '' && $filters['level'] !== null && $filters['level'] !== 'all') {
            $conditions[] = 'l.level = :level';
            $params[':level'] = (int) $filters['level'];
        }

        if (!empty($filters['action_type'])) {
            $conditions[] = 'l.action_type = :action_type';
            $params[':action_type'] = $filters['action_type'];
        }

        if (!empty($filters['user_id'])) {
            $conditions[] = 'l.user_id = :user_id';
            $params[':user_id'] = (int) $filters['user_id'];
        }

        if (!empty($filters['search'])) {
            $conditions[] = '(l.description LIKE :search OR l.action_type LIKE :search OR u.adi_soyadi LIKE :search)';
            $params[':search'] = '%' . trim($filters['search']) . '%';
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $limit = max(1, min(100, (int) ($filters['limit'] ?? 30)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));

        $actorNameSql = $this->systemLogActorNameSql('l', 'u');
        $sql = "SELECT l.id, l.firma_id, l.user_id, l.action_type, l.description, l.level, l.created_at,
                       COALESCE(NULLIF(u.adi_soyadi, ''), {$actorNameSql}, 'Sistem') AS user_name,
                       u.user_name AS username
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                {$where}
                ORDER BY l.created_at DESC, l.id DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Mobil SPA için filtrelenen logların toplam sayısı
     */
    public function getMobileLogsCount(array $filters = [], int $firmaId = 0, bool $isSuperAdmin = false): int
    {
        $conditions = [];
        $params = [];

        if (!$isSuperAdmin && $firmaId > 0) {
            $conditions[] = '(l.firma_id = :firma_id OR l.firma_id = 0)';
            $params[':firma_id'] = $firmaId;
        } elseif ($firmaId > 0) {
            $conditions[] = '(l.firma_id = :firma_id OR l.firma_id = 0)';
            $params[':firma_id'] = $firmaId;
        }

        if (!empty($filters['date_start'])) {
            $conditions[] = 'DATE(l.created_at) >= :date_start';
            $params[':date_start'] = $filters['date_start'];
        }
        if (!empty($filters['date_end'])) {
            $conditions[] = 'DATE(l.created_at) <= :date_end';
            $params[':date_end'] = $filters['date_end'];
        }

        if (isset($filters['level']) && $filters['level'] !== '' && $filters['level'] !== null && $filters['level'] !== 'all') {
            $conditions[] = 'l.level = :level';
            $params[':level'] = (int) $filters['level'];
        }

        if (!empty($filters['action_type'])) {
            $conditions[] = 'l.action_type = :action_type';
            $params[':action_type'] = $filters['action_type'];
        }

        if (!empty($filters['user_id'])) {
            $conditions[] = 'l.user_id = :user_id';
            $params[':user_id'] = (int) $filters['user_id'];
        }

        if (!empty($filters['search'])) {
            $conditions[] = '(l.description LIKE :search OR l.action_type LIKE :search OR u.adi_soyadi LIKE :search)';
            $params[':search'] = '%' . trim($filters['search']) . '%';
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "SELECT COUNT(*) as total
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                {$where}";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->execute();
        return (int) ($stmt->fetch(PDO::FETCH_OBJ)->total ?? 0);
    }

    /**
     * Mobil SPA için özet KPI istatistikleri
     */
    public function getMobileLogStats(array $filters = [], int $firmaId = 0, bool $isSuperAdmin = false): array
    {
        $conditions = [];
        $params = [];

        if (!$isSuperAdmin && $firmaId > 0) {
            $conditions[] = '(l.firma_id = :firma_id OR l.firma_id = 0)';
            $params[':firma_id'] = $firmaId;
        } elseif ($firmaId > 0) {
            $conditions[] = '(l.firma_id = :firma_id OR l.firma_id = 0)';
            $params[':firma_id'] = $firmaId;
        }

        if (!empty($filters['date_start'])) {
            $conditions[] = 'DATE(l.created_at) >= :date_start';
            $params[':date_start'] = $filters['date_start'];
        }
        if (!empty($filters['date_end'])) {
            $conditions[] = 'DATE(l.created_at) <= :date_end';
            $params[':date_end'] = $filters['date_end'];
        }

        if (!empty($filters['action_type'])) {
            $conditions[] = 'l.action_type = :action_type';
            $params[':action_type'] = $filters['action_type'];
        }

        if (!empty($filters['user_id'])) {
            $conditions[] = 'l.user_id = :user_id';
            $params[':user_id'] = (int) $filters['user_id'];
        }

        if (!empty($filters['search'])) {
            $conditions[] = '(l.description LIKE :search OR l.action_type LIKE :search OR u.adi_soyadi LIKE :search)';
            $params[':search'] = '%' . trim($filters['search']) . '%';
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $sql = "SELECT
                    COUNT(*) as total,
                    SUM(CASE WHEN l.level = 2 THEN 1 ELSE 0 END) as critical_count,
                    SUM(CASE WHEN l.level = 1 THEN 1 ELSE 0 END) as warning_count,
                    SUM(CASE WHEN l.level = 0 THEN 1 ELSE 0 END) as info_count,
                    SUM(CASE WHEN l.level = 3 THEN 1 ELSE 0 END) as view_count,
                    SUM(CASE WHEN l.action_type LIKE '%Giriş%' THEN 1 ELSE 0 END) as login_count
                FROM {$this->table} l
                LEFT JOIN users u ON l.user_id = u.id
                {$where}";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->execute();
        $res = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'total' => (int) ($res['total'] ?? 0),
            'critical' => (int) ($res['critical_count'] ?? 0),
            'warning' => (int) ($res['warning_count'] ?? 0),
            'info' => (int) ($res['info_count'] ?? 0),
            'views' => (int) ($res['view_count'] ?? 0),
            'logins' => (int) ($res['login_count'] ?? 0),
        ];
    }

    /**
     * Mobil filtreleme için işlem tipleri ve log üreten kullanıcılar
     */
    public function getMobileFilterOptions(int $firmaId = 0, bool $isSuperAdmin = false): array
    {
        $firmaWhere = (!$isSuperAdmin && $firmaId > 0) ? "WHERE (firma_id = :firma_id OR firma_id = 0)" : "";
        $firmaWhereL = (!$isSuperAdmin && $firmaId > 0) ? "WHERE (l.firma_id = :firma_id OR l.firma_id = 0)" : "";
        $params = (!$isSuperAdmin && $firmaId > 0) ? [':firma_id' => $firmaId] : [];

        // İşlem tipleri
        $sqlTypes = "SELECT DISTINCT action_type FROM {$this->table} {$firmaWhere} ORDER BY action_type ASC";
        $stmtTypes = $this->db->prepare($sqlTypes);
        $stmtTypes->execute($params);
        $types = $stmtTypes->fetchAll(PDO::FETCH_COLUMN);

        // Kullanıcılar
        $sqlUsers = "SELECT DISTINCT l.user_id, u.adi_soyadi
                     FROM {$this->table} l
                     INNER JOIN users u ON l.user_id = u.id
                     {$firmaWhereL}
                     ORDER BY u.adi_soyadi ASC";
        $stmtUsers = $this->db->prepare($sqlUsers);
        $stmtUsers->execute($params);
        $users = $stmtUsers->fetchAll(PDO::FETCH_OBJ);

        return [
            'action_types' => $types,
            'users' => $users,
        ];
    }
}
