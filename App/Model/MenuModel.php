<?php

namespace App\Model;

use App\Helper\Helper;
use App\Model\Model;
use App\Model\UserModel;
use PDO;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

class MenuModel extends Model
{
    protected $table = 'menus';

    // Cache ayarları
    private string $baseCacheDir; // Ana cache dizini
    private int $cacheLifetime = 3600; // Saniye cinsinden (1 saat)

    private int $ownerId; // Mevcut kiracının (owner) ID'si
    private string $ownerSpecificCacheDir; // Kiracıya özel cache alt dizini
    private static ?bool $hasExplicitMenuPermission = null;
    private static ?array $menusByLinkCache = null;
    private static array $userRoleIdsCache = [];
    private static array $superAdminCache = [];
    private static array $accessibleMenuIdsCache = [];

    public function __construct()
    {
        parent::__construct($this->table);

        // Doğru baseCacheDir tanımı:
        // __DIR__ şu anki dosyanın (MenuModel.php) dizinidir: C:\xampp\htdocs\cansen\admin\App\Model
        $this->baseCacheDir = dirname(__DIR__, 2) . '/cache';

        $this->ownerId = isset($_SESSION['owner_id']) ? (int) $_SESSION['owner_id'] : 0; // Kiracı ID'si, oturumdan alınır. Eğer oturumda yoksa 0 olarak ayarlanır.

        if ($this->ownerId !== 0) {
            // $this->baseCacheDir şimdi doğru yolu (C:\xampp\htdocs\cansen\admin/cache) göstermeli
            $this->ownerSpecificCacheDir = $this->baseCacheDir . '/tenant_' . $this->ownerId;

            if (!is_dir($this->ownerSpecificCacheDir)) {
                // Hata kontrolü eklenebilir (örneğin loglama)
                if (!mkdir($this->ownerSpecificCacheDir, 0775, true) && !is_dir($this->ownerSpecificCacheDir)) {
                    // Dizin oluşturulamadıysa logla veya bir istisna fırlat
                    error_log("Failed to create directory: " . $this->ownerSpecificCacheDir);
                    $this->ownerSpecificCacheDir = ''; // Hata durumunda cache dizinini geçersiz kıl
                }
            }
        }
        // ownerId 0 ise veya dizin oluşturulamadıysa $this->ownerSpecificCacheDir boş kalır.
    }

    public function getHierarchicalMenuForRole(int $user_id): array
    {
        if ($this->ownerId === 0 || empty($this->ownerSpecificCacheDir) || !is_dir($this->ownerSpecificCacheDir)) {
            // Geçerli bir kiracı yoksa veya kiracıya özel cache dizini ayarlanamadıysa,
            // önbellekleme yapmadan doğrudan veritabanından çek.
            // VEYA burada bir istisna fırlatabilirsiniz.
            $menuData = $this->fetchAndBuildMenuFromDb($user_id);
            return $this->applyUserOrderToMenuData($menuData, $user_id);
        }

        //$this->clearMenuCacheForRole(0); // Genel önbelleği temizle


        $Users = new UserModel(); // Bağımlılık enjeksiyonu düşünülebilir
        $roleIds = $Users->getUserRoleID($user_id);
        $roleIdArray = $this->normalizeRoleIds($roleIds);

        if (empty($roleIdArray)) {
            return [];
        }

        //Helper::dd("Fetching menu for user_id: {$user_id} with role_ids: {$roleIds}");

        $cacheKey = $this->buildMenuCacheKey($roleIdArray);
        $cacheFile = $this->ownerSpecificCacheDir . "/menu_role_{$cacheKey}.cache";

        if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < $this->cacheLifetime)) {
            $cachedData = @file_get_contents($cacheFile); // @ ile hata bastırma yerine try-catch veya is_readable kontrolü daha iyi
            if ($cachedData !== false) {
                $unserializedData = @unserialize($cachedData); // Aynı şekilde hata kontrolü
                if ($unserializedData !== false) {
                    return $this->applyUserOrderToMenuData($unserializedData, $user_id);
                }
                // Unserialize başarısız olursa, cache dosyasını bozuk kabul et ve sil.
                @unlink($cacheFile);
            }
        }

        $menuData = $this->fetchAndBuildMenuFromDb($user_id, $roleIds); // roleIds parametresini ekledim


        // Sadece geçerli bir kiracı varsa ve dizin oluşturulmuşsa cache'e yaz
        // (Bu kontrol yukarıda yapıldığı için burada sadece file_put_contents yeterli olabilir,
        // ama iki kez kontrol etmek zarar vermez)
        if (is_writable($this->ownerSpecificCacheDir)) { // Yazılabilir olup olmadığını kontrol et
            $written = @file_put_contents($cacheFile, serialize($menuData));
            if ($written === false) {
                // Cache yazma hatası loglanabilir.
            }
        }

        return $this->applyUserOrderToMenuData($menuData, $user_id);
    }

    private function normalizeRoleIds($roleIds): array
    {
        if (is_string($roleIds)) {
            $parts = explode(',', $roleIds);
        } else {
            $parts = [$roleIds];
        }

        $clean = [];
        foreach ($parts as $part) {
            $id = (int) trim((string) $part);
            if ($id > 0) {
                $clean[] = $id;
            }
        }

        $clean = array_values(array_unique($clean));
        sort($clean);
        return $clean;
    }

    private function buildMenuCacheKey(array $roleIdArray): string
    {
        $rolePart = implode('-', $roleIdArray);
        $permissionHash = 'none';

        if (!empty($roleIdArray)) {
            $placeholders = implode(',', array_fill(0, count($roleIdArray), '?'));
            $sql = "SELECT GROUP_CONCAT(DISTINCT permission_id ORDER BY permission_id SEPARATOR ',')
                    FROM user_role_permissions
                    WHERE role_id IN ({$placeholders})";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($roleIdArray);
            $permissionList = (string) ($stmt->fetchColumn() ?: '');
            $permissionHash = md5($permissionList);
        }

        // Menü-yetki eşleştirme kuralı değiştiğinde eski ağaç cache'ini kullanma.
        $mappingVersion = $this->hasExplicitMenuPermissionColumn() ? 'explicit' : 'legacy';
        $mappingHash = 'none';
        if ($mappingVersion === 'explicit') {
            $stmt = $this->db->prepare(
                "SELECT GROUP_CONCAT(CONCAT(id, ':', COALESCE(permission_id, 0), ':', is_menu) ORDER BY id SEPARATOR ',')
                 FROM menus WHERE is_active = ?"
            );
            $stmt->execute([1]);
            $mappingHash = md5((string) ($stmt->fetchColumn() ?: ''));
        }

        return 'v9_' . $mappingVersion . '_' . $rolePart . '_' . $permissionHash . '_' . $mappingHash;
    }

    /**
     * Fazlı geçiş boyunca yeni kolon uygulanmamış kurulumlarda eski sistemi çalışır tutar.
     */
    private function hasExplicitMenuPermissionColumn(): bool
    {
        if (self::$hasExplicitMenuPermission !== null) {
            return self::$hasExplicitMenuPermission;
        }

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
        );
        $stmt->execute([$this->table, 'permission_id']);
        self::$hasExplicitMenuPermission = (int) $stmt->fetchColumn() > 0;

        return self::$hasExplicitMenuPermission;
    }

    /**
     * Yeni permission_id önceliklidir; geçiş tamamlanıncaya kadar eski eşleşmeler fallback'tir.
     */
    private function permissionMenuMatchSql(string $permissionAlias = 'p', string $menuAlias = 'm'): string
    {
        $legacyMatch = "(
            {$permissionAlias}.auth_name = {$menuAlias}.menu_link
            OR {$permissionAlias}.name = {$menuAlias}.menu_link
            OR ({$permissionAlias}.id = {$menuAlias}.id AND {$menuAlias}.id <= 944)
            OR (
                {$menuAlias}.menu_link = 'kullanici-gruplari/list'
                AND {$permissionAlias}.auth_name IN ('yetki_gruplari', 'yetki_gruplari_izleme')
            )
        )";

        if (!$this->hasExplicitMenuPermissionColumn()) {
            return $legacyMatch;
        }

        return "(
            {$permissionAlias}.id = {$menuAlias}.permission_id
            OR ({$menuAlias}.permission_id IS NULL AND {$legacyMatch})
        )";
    }

    // Veritabanından menüyü çekip oluşturan yardımcı fonksiyon
    private function fetchAndBuildMenuFromDb(int $user_id, $roleIds = null): array
    {
        if ($roleIds === null) {
            $Users = new UserModel();
            $roleIds = $Users->getUserRoleID($user_id);
        }

        if (empty($roleIds)) {
            return []; // Geçerli rol yoksa boş menü
        }

        // $roleIds string (örn: "11,2") veya int olabilir.
        if (is_string($roleIds)) {
            $roleIdArray = explode(',', $roleIds);
        } else {
            $roleIdArray = [$roleIds];
        }

        $rolePlaceholders = implode(',', array_fill(0, count($roleIdArray), '?'));
        $permissionMatch = $this->permissionMenuMatchSql();

        $sql = "SELECT DISTINCT m.id
                FROM {$this->table} m
                WHERE m.is_active = 1
                  AND m.is_menu = 1
                  AND EXISTS (
                        SELECT 1
                        FROM permissions p
                        INNER JOIN user_role_permissions urp ON urp.permission_id = p.id
                        WHERE urp.role_id IN ({$rolePlaceholders})
                          AND p.is_active = 1
                          AND {$permissionMatch}
                  )";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($roleIdArray);
        $permittedMenuIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if ($this->isUserSuperAdmin($user_id)) {
            $links = $this->superAdminMenuLinks();
            $linkPlaceholders = implode(',', array_fill(0, count($links), '?'));
            $stmt = $this->db->prepare(
                "SELECT id FROM {$this->table} WHERE is_active = 1 AND is_menu = 1 AND menu_link IN ({$linkPlaceholders})"
            );
            $stmt->execute($links);
            $permittedMenuIds = array_values(array_unique(array_merge($permittedMenuIds, $stmt->fetchAll(PDO::FETCH_COLUMN))));
        }

        if (empty($permittedMenuIds)) {
            return [];
        }

        $allRequiredIds = $this->fetchParentMenuIds($permittedMenuIds);

        if (empty($allRequiredIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($allRequiredIds), '?'));
        $sql = "SELECT * FROM {$this->table} as m
                WHERE m.is_active = 1 AND m.id IN ({$placeholders})
                ORDER BY m.group_order, m.menu_order";
        //sql çıktısını göster 

        $stmt = $this->db->prepare($sql);
        $stmt->execute(array_values($allRequiredIds)); // array_values burada da önemli
        $accessibleMenus = $stmt->fetchAll(PDO::FETCH_OBJ);

        return $this->buildMenuTree($accessibleMenus);
    }


    private function fetchParentMenuIds(array $menuIds): array
    {
        if (empty($menuIds)) {
            return [];
        }
        $allIds = array_values($menuIds); // Başlangıçta da indeksleri düzelt
        $idsToCheck = array_values($menuIds);

        while (!empty($idsToCheck)) {
            $placeholders = implode(',', array_fill(0, count($idsToCheck), '?'));
            $stmt = $this->db->prepare("SELECT DISTINCT parent_id FROM {$this->table} WHERE id IN ({$placeholders}) AND parent_id != 0");
            $stmt->execute($idsToCheck); // array_values($idsToCheck) zaten $idsToCheck'in kendisi döngü içinde düzgün
            $parentIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $newParentIds = array_diff($parentIds, $allIds);

            if (empty($newParentIds)) {
                break;
            }

            $allIds = array_merge($allIds, $newParentIds);
            $idsToCheck = array_values($newParentIds); // Bir sonraki iterasyon için önemli
        }

        return array_values(array_unique($allIds)); // Sonuçta da indeksleri düzelt
    }

    // Mevcut kiracının TÜM menü önbelleklerini temizler
    public function clearAllMenuCachesForCurrentTenant(): void
    {
        if ($this->ownerId === 0 || empty($this->ownerSpecificCacheDir) || !is_dir($this->ownerSpecificCacheDir)) {
            return;
        }

        $pattern = $this->ownerSpecificCacheDir . '/menu_role_*.cache';
        $files = glob($pattern);

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file); // Hata kontrolü eklenebilir
            }
        }
    }

    // Mevcut kiracının belirli bir rolünün menü önbelleğini temizler
    // Not: Birden fazla rol desteği geldiği için, bir rol değiştiğinde 
    // o rolü içeren tüm kombinasyonları temizlemek yerine tüm kiracı önbelleğini temizlemek daha güvenlidir.
    public function clearMenuCacheForRole(int $roleId): void
    {
        $this->clearAllMenuCachesForCurrentTenant();
    }

    private function buildMenuTree(array $items): array
    {
        $structuredMenu = [];
        $itemsById = [];

        foreach ($items as $item) {
            $item->children = []; // Her öğeye çocuk dizisi ekle
            $itemsById[$item->id] = $item;
        }

        foreach ($items as $item) {
            if ($item->parent_id != 0 && isset($itemsById[$item->parent_id])) {
                $itemsById[$item->parent_id]->children[] = $itemsById[$item->id]; // Doğru referansla ekle
            } else {
                // Grup adına göre gruplandırma
                if (!isset($structuredMenu[$item->group_name])) {
                    $structuredMenu[$item->group_name] = [];
                }
                $structuredMenu[$item->group_name][] = $itemsById[$item->id];
            }
        }

        // Çocuksuz ve linki olmayan boş klasör/grup ana menülerini temizle
        foreach ($structuredMenu as $groupName => &$groupItems) {
            $groupItems = array_values(array_filter($groupItems, function ($item) {
                if (!empty($item->menu_link)) {
                    return true;
                }
                return !empty($item->children);
            }));
            if (empty($groupItems)) {
                unset($structuredMenu[$groupName]);
            }
        }
        unset($groupItems);

        return $structuredMenu;
    }

    public function getMenuByLink(string $link): ?object
    {
        // 1. Tam link eşleşmesi ara
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE menu_link = ? LIMIT 1");
        $stmt->execute([$link]);
        $result = $stmt->fetch(PDO::FETCH_OBJ);
        if ($result) {
            return $result;
        }

        // 2. Alt rotalar için modül öneki eşleşmesi (örn: personel/manage -> personel/list)
        $parts = explode('/', $link);
        if (count($parts) > 1) {
            $prefix = $parts[0] . '/';
            $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE menu_link LIKE ? AND is_active = 1 ORDER BY (CASE WHEN menu_link = ? THEN 0 WHEN menu_link = ? THEN 1 ELSE 2 END), menu_order ASC LIMIT 1");
            $stmt->execute([$prefix . '%', $prefix . 'list', $prefix . 'index']);
            $result = $stmt->fetch(PDO::FETCH_OBJ);
            if ($result) {
                return $result;
            }
        }

        return null;
    }

    public function getActiveMenuIds(?object $currentMenu): array
    {
        $activeIds = [];
        if (!$currentMenu) {
            return $activeIds;
        }

        $activeIds[] = (int) $currentMenu->id;
        $parentId = (int) $currentMenu->parent_id;

        while ($parentId != 0) {
            $stmt = $this->db->prepare("SELECT id, parent_id FROM {$this->table} WHERE id = ?");
            $stmt->execute([$parentId]);
            $parent = $stmt->fetch(PDO::FETCH_OBJ);

            if ($parent) {
                $activeIds[] = (int) $parent->id;
                $parentId = (int) $parent->parent_id;
            } else {
                break;
            }
        }

        return $activeIds;
    }

    /**
     * Kullanıcının, verilen menü linkine erişim yetkisi olup olmadığını kontrol eder.
     * Kontrol user_role_permissions.permission_id -> menus.id eşleşmesi üzerinden yapılır.
     */
    public function userCanAccessMenuLink(int $userId, string $menuLink): bool
    {
        $menu = $this->menusByLink()[$menuLink] ?? $this->getMenuByLink($menuLink);

        if (!array_key_exists($userId, self::$userRoleIdsCache)) {
            self::$userRoleIdsCache[$userId] = (new UserModel())->getUserRoleID($userId);
        }
        $roleIds = self::$userRoleIdsCache[$userId];

        if (empty($roleIds)) {
            return false;
        }

        $roleIdArray = is_string($roleIds) ? array_filter(explode(',', $roleIds)) : [(string) $roleIds];

        if (empty($roleIdArray)) {
            return false;
        }

        if ($this->isUserSuperAdmin($userId) && in_array($menuLink, $this->superAdminMenuLinks(), true)) {
            return true;
        }

        if (!$menu) {
            $placeholders = implode(',', array_fill(0, count($roleIdArray), '?'));

            $hasPermissionSql = "SELECT COUNT(*)
                                 FROM permissions p
                                 INNER JOIN user_role_permissions urp ON urp.permission_id = p.id
                                 WHERE urp.role_id IN ({$placeholders})
                                   AND (p.name = ? OR p.auth_name = ?)";

            $hasPermissionStmt = $this->db->prepare($hasPermissionSql);
            $hasPermissionParams = array_merge(array_values($roleIdArray), [$menuLink, $menuLink]);
            $hasPermissionStmt->execute($hasPermissionParams);

            if ((int) $hasPermissionStmt->fetchColumn() > 0) {
                return true;
            }

            $permissionExistsStmt = $this->db->prepare("SELECT COUNT(*) FROM permissions WHERE name = ? OR auth_name = ?");
            $permissionExistsStmt->execute([$menuLink, $menuLink]);
            if ((int) $permissionExistsStmt->fetchColumn() > 0) {
                return false;
            }

            // Tanımsız bir menü/yetki anahtarı erişim sağlamamalıdır. Aksi halde
            // eski veya hatalı bir bağlantı adı, yetkisi olmayan kullanıcıların
            // istemci tarafındaki menü ve rotaları görmesine neden olur.
            return false;
        }

        return isset($this->accessibleMenuIds(array_values($roleIdArray))[(int) $menu->id]);
    }

    private function menusByLink(): array
    {
        if (self::$menusByLinkCache === null) {
            self::$menusByLinkCache = [];
            $stmt = $this->db->prepare("SELECT id, menu_link FROM {$this->table} WHERE menu_link IS NOT NULL AND menu_link <> '' ORDER BY id");
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_OBJ) ?: [] as $menu) {
                self::$menusByLinkCache[$menu->menu_link] ??= $menu;
            }
        }
        return self::$menusByLinkCache;
    }

    private function accessibleMenuIds(array $roleIds): array
    {
        $cacheKey = implode(',', $roleIds);
        if (isset(self::$accessibleMenuIdsCache[$cacheKey])) {
            return self::$accessibleMenuIdsCache[$cacheKey];
        }

        $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
        $permissionMatch = $this->permissionMenuMatchSql();
        $stmt = $this->db->prepare(
            "SELECT m.id
             FROM {$this->table} m
             WHERE m.is_active = 1
               AND EXISTS (
                     SELECT 1
                     FROM permissions p
                     INNER JOIN user_role_permissions urp ON urp.permission_id = p.id
                     WHERE urp.role_id IN ({$placeholders})
                       AND p.is_active = 1
                       AND {$permissionMatch}
               )"
        );
        $stmt->execute($roleIds);

        return self::$accessibleMenuIdsCache[$cacheKey] = array_fill_keys(
            array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []),
            true
        );
    }

    private function superAdminMenuLinks(): array
    {
        $links = \App\Service\Gate::SUPERADMIN_RESOURCES;
        if ((new PermissionPolicyModel())->isReady()) {
            $stmt = $this->db->prepare(
                "SELECT resource FROM permission_policies WHERE scope = ? AND superadmin_only = ? AND is_active = ?"
            );
            $stmt->execute(['page', 1, 1]);
            $links = array_merge($links, $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
        }
        return array_values(array_unique($links));
    }

    private function isUserSuperAdmin(int $userId): bool
    {
        return self::$superAdminCache[$userId] ??= $this->querySuperAdmin($userId);
    }

    private function querySuperAdmin(int $userId): bool
    {
        $stmt = $this->db->prepare("SELECT role, roles FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_OBJ);

        if (!$user) {
            return false;
        }

        if (($user->role ?? '') === 'superadmin') {
            return true;
        }

        $roleIds = (new UserRoleAssignmentModel())->activeRoleIdsForUser($userId);
        if ($roleIds) {
            $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
            $stmtSuper = $this->db->prepare(
                "SELECT COUNT(*) FROM user_roles
                 WHERE id IN ({$placeholders}) AND (superadmin = 1 OR role_type = 'superadmin')"
            );
            $stmtSuper->execute($roleIds);
            if ((int) $stmtSuper->fetchColumn() > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Kullanıcının favori menü ID'lerini döndürür.
     */
    public function getFavoriteMenuIds(int $userId): array
    {
        $stmt = $this->db->prepare("SELECT menu_id FROM user_favorites WHERE user_id = ? ORDER BY sort_order ASC, id ASC");
        $stmt->execute([$userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /**
     * Kullanıcının favori menülerini (hiyerarşik değil, düz liste) sıralı olarak döndürür.
     */
    public function getFavoriteMenus(int $userId): array
    {
        $sql = "SELECT m.*, uf.sort_order as fav_sort, uf.id as fav_id 
                FROM {$this->table} m 
                INNER JOIN user_favorites uf ON uf.menu_id = m.id 
                WHERE uf.user_id = ? AND m.is_active = 1 
                ORDER BY uf.sort_order ASC, uf.id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$userId]);
        $menus = $stmt->fetchAll(PDO::FETCH_OBJ) ?: [];

        if (empty($menus)) {
            return [];
        }

        // Kullanıcının erişim izni olan menüleri filtrele
        $allowedMenus = [];
        foreach ($menus as $m) {
            if (empty($m->link) || $this->userCanAccessMenuLink($userId, $m->link)) {
                $allowedMenus[] = $m;
            }
        }

        return $allowedMenus;
    }

    /**
     * Favori menü durumunu değiştirir (varsa siler, yoksa ekler).
     */
    public function toggleFavorite(int $userId, int $menuId): bool
    {
        $stmt = $this->db->prepare("SELECT id FROM user_favorites WHERE user_id = ? AND menu_id = ?");
        $stmt->execute([$userId, $menuId]);
        $exists = $stmt->fetch();

        $menu = $this->find($menuId);
        $menuTitle = $menu->title ?? "Menü #{$menuId}";

        if ($exists) {
            $stmt = $this->db->prepare("DELETE FROM user_favorites WHERE user_id = ? AND menu_id = ?");
            $result = $stmt->execute([$userId, $menuId]);
            if ($result) {
                try {
                    $log = new SystemLogModel();
                    $log->logAction($userId, 'Favori Menü', "'{$menuTitle}' favorilerden çıkarıldı.");
                } catch (\Exception $e) {}
            }
            return $result;
        } else {
            $stmt = $this->db->prepare("INSERT INTO user_favorites (user_id, menu_id) VALUES (?, ?)");
            $result = $stmt->execute([$userId, $menuId]);
            if ($result) {
                try {
                    $log = new SystemLogModel();
                    $log->logAction($userId, 'Favori Menü', "'{$menuTitle}' favorilere eklendi.");
                } catch (\Exception $e) {}
            }
            return $result;
        }
    }

    /**
     * Kullanıcının özel menü sıralama tercihlerini getirir.
     */
    public function getUserMenuOrder(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        try {
            $stmt = $this->db->prepare("SELECT order_data FROM user_menu_orders WHERE user_id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $json = $stmt->fetchColumn();
            if ($json) {
                $data = json_decode($json, true);
                if (is_array($data)) {
                    return $data;
                }
            }
        } catch (\Exception $e) {
            error_log('getUserMenuOrder Error: ' . $e->getMessage());
        }
        return null;
    }

    /**
     * Kullanıcının özel menü sıralama tercihlerini kaydeder.
     */
    public function saveUserMenuOrder(int $userId, array $orderData): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $existing = $this->getUserMenuOrder($userId);
            if (is_array($existing) && isset($existing['mobile']) && !isset($orderData['mobile'])) {
                $orderData['mobile'] = $existing['mobile'];
            }

            $json = json_encode($orderData, JSON_UNESCAPED_UNICODE);
            $stmt = $this->db->prepare("INSERT INTO user_menu_orders (user_id, order_data) 
                                        VALUES (?, ?) 
                                        ON DUPLICATE KEY UPDATE order_data = VALUES(order_data), updated_at = NOW()");
            $res = $stmt->execute([$userId, $json]);
            if ($res) {
                try {
                    $log = new SystemLogModel();
                    $log->logAction($userId, 'Menü Düzeni', "Kullanıcı menü sırasını özelleştirdi.");
                } catch (\Exception $e) {}
            }
            return $res;
        } catch (\Exception $e) {
            error_log('saveUserMenuOrder Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kullanıcının menü sıralama tercihlerini sıfırlayıp varsayılana döndürür.
     */
    public function resetUserMenuOrder(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $existing = $this->getUserMenuOrder($userId);
            if (is_array($existing) && !empty($existing['mobile'])) {
                $preserved = ['mobile' => $existing['mobile']];
                $json = json_encode($preserved, JSON_UNESCAPED_UNICODE);
                $stmt = $this->db->prepare("UPDATE user_menu_orders SET order_data = ?, updated_at = NOW() WHERE user_id = ?");
                $res = $stmt->execute([$json, $userId]);
            } else {
                $stmt = $this->db->prepare("DELETE FROM user_menu_orders WHERE user_id = ?");
                $res = $stmt->execute([$userId]);
            }
            if ($res) {
                try {
                    $log = new SystemLogModel();
                    $log->logAction($userId, 'Menü Düzeni', "Kullanıcı menü sırasını varsayılana sıfırladı.");
                } catch (\Exception $e) {}
            }
            return true;
        } catch (\Exception $e) {
            error_log('resetUserMenuOrder Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kullanıcının mobil SPA menü ve alt bar (navbar) tercihlerini getirir.
     */
    public function getMobileMenuOrder(int $userId): ?array
    {
        $order = $this->getUserMenuOrder($userId);
        if (!is_array($order) || empty($order['mobile']) || !is_array($order['mobile'])) {
            return null;
        }
        return $order['mobile'];
    }

    /**
     * Kullanıcının mobil SPA menü ve alt bar (navbar) tercihlerini kaydeder.
     */
    public function saveMobileMenuOrder(int $userId, array $mobileOrder): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $existing = $this->getUserMenuOrder($userId);
            if (!is_array($existing)) {
                $existing = [];
            }
            $existing['mobile'] = [
                'navbar' => array_values($mobileOrder['navbar'] ?? []),
                'groups' => array_values($mobileOrder['groups'] ?? []),
                'items' => is_array($mobileOrder['items'] ?? null) ? $mobileOrder['items'] : [],
            ];

            $json = json_encode($existing, JSON_UNESCAPED_UNICODE);
            $stmt = $this->db->prepare("INSERT INTO user_menu_orders (user_id, order_data) 
                                        VALUES (?, ?) 
                                        ON DUPLICATE KEY UPDATE order_data = VALUES(order_data), updated_at = NOW()");
            $res = $stmt->execute([$userId, $json]);
            if ($res) {
                try {
                    $log = new SystemLogModel();
                    $log->logAction($userId, 'Mobil Menü Düzeni', "Kullanıcı mobil menü ve alt bar sırasını özelleştirdi.");
                } catch (\Exception $e) {}
            }
            return $res;
        } catch (\Exception $e) {
            error_log('saveMobileMenuOrder Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Kullanıcının mobil SPA menü ve alt bar (navbar) tercihlerini varsayılana sıfırlar.
     */
    public function resetMobileMenuOrder(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $existing = $this->getUserMenuOrder($userId);
            if (is_array($existing)) {
                unset($existing['mobile']);
                if (!empty($existing)) {
                    $json = json_encode($existing, JSON_UNESCAPED_UNICODE);
                    $stmt = $this->db->prepare("UPDATE user_menu_orders SET order_data = ?, updated_at = NOW() WHERE user_id = ?");
                    $res = $stmt->execute([$json, $userId]);
                } else {
                    $stmt = $this->db->prepare("DELETE FROM user_menu_orders WHERE user_id = ?");
                    $res = $stmt->execute([$userId]);
                }
                if ($res) {
                    try {
                        $log = new SystemLogModel();
                        $log->logAction($userId, 'Mobil Menü Düzeni', "Kullanıcı mobil menü ve alt bar sırasını varsayılana sıfırladı.");
                    } catch (\Exception $e) {}
                }
            }
            return true;
        } catch (\Exception $e) {
            error_log('resetMobileMenuOrder Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Ham veya önbellekteki hiyerarşik menü dizisini kullanıcının özel sıralamasına göre yeniden sıralar.
     */
    public function applyUserOrderToMenuData(array $menuData, int $userId): array
    {
        if (empty($menuData) || $userId <= 0) {
            return $menuData;
        }

        $userOrder = $this->getUserMenuOrder($userId);
        if (!$userOrder) {
            return $menuData;
        }

        $groupOrderList = $userOrder['groups'] ?? [];
        $menuOrdersByGroup = $userOrder['menus'] ?? [];
        $subOrdersByParent = $userOrder['submenus'] ?? [];

        // 1. Grupların Sıralanması
        $orderedMenuData = [];
        $menuDataMap = [];
        foreach ($menuData as $gName => $gMenus) {
            $menuDataMap[trim((string)$gName)] = ['orig' => $gName, 'menus' => $gMenus];
        }

        if (!empty($groupOrderList) && is_array($groupOrderList)) {
            foreach ($groupOrderList as $groupName) {
                $cleanGName = trim((string)$groupName);
                if (isset($menuDataMap[$cleanGName])) {
                    $origKey = $menuDataMap[$cleanGName]['orig'];
                    $orderedMenuData[$origKey] = $menuDataMap[$cleanGName]['menus'];
                    unset($menuDataMap[$cleanGName]);
                }
            }
        }
        // Sıralama listesinde olmayan kalan grupları sonuna ekle
        foreach ($menuDataMap as $cleanGName => $info) {
            $orderedMenuData[$info['orig']] = $info['menus'];
        }

        // 2. Her Grup Altındaki Üst Menülerin ve Alt Menülerin Sıralanması
        foreach ($orderedMenuData as $groupName => &$menus) {
            if (!is_array($menus)) {
                continue;
            }

            $groupMenuOrder = $menuOrdersByGroup[$groupName] ?? null;
            if (!empty($groupMenuOrder) && is_array($groupMenuOrder)) {
                $menuMap = [];
                foreach ($menus as $m) {
                    $menuMap[(int)$m->id] = $m;
                }

                $sortedMenus = [];
                foreach ($groupMenuOrder as $menuId) {
                    $mId = (int)$menuId;
                    if (isset($menuMap[$mId])) {
                        $sortedMenus[] = $menuMap[$mId];
                        unset($menuMap[$mId]);
                    }
                }
                // Listede olmayan kalan menüleri ekle
                foreach ($menuMap as $m) {
                    $sortedMenus[] = $m;
                }
                $menus = $sortedMenus;
            }

            // 3. Alt Menülerin (Children) Sıralanması
            foreach ($menus as &$menuItem) {
                if (!empty($menuItem->children) && is_array($menuItem->children)) {
                    $parentId = (int)$menuItem->id;
                    $subOrder = $subOrdersByParent[(string)$parentId] ?? $subOrdersByParent[$parentId] ?? null;
                    if (!empty($subOrder) && is_array($subOrder)) {
                        $subMap = [];
                        foreach ($menuItem->children as $sub) {
                            $subMap[(int)$sub->id] = $sub;
                        }

                        $sortedChildren = [];
                        foreach ($subOrder as $subId) {
                            $sId = (int)$subId;
                            if (isset($subMap[$sId])) {
                                $sortedChildren[] = $subMap[$sId];
                                unset($subMap[$sId]);
                            }
                        }
                        foreach ($subMap as $sub) {
                            $sortedChildren[] = $sub;
                        }
                        $menuItem->children = $sortedChildren;
                    }
                }
            }
            unset($menuItem);
        }
        unset($menus);

        return $orderedMenuData;
    }
}
