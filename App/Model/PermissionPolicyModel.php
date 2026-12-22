<?php

namespace App\Model;

use PDO;

class PermissionPolicyModel extends Model
{
    private static ?bool $ready = null;
    private static array $columnCache = [];
    private static array $resolveCache = [];

    public function isReady(): bool
    {
        if (self::$ready !== null) {
            return self::$ready;
        }

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
        );
        $stmt->execute(['permission_policies']);
        return self::$ready = (int) $stmt->fetchColumn() > 0;
    }

    public function resolve(string $scope, string $resource, string $action = '', string $httpMethod = '*'): ?object
    {
        if (!$this->isReady()) {
            return null;
        }

        $scope = $scope === 'api' ? 'api' : 'page';
        $resource = trim($resource, '/');
        $action = trim($action);
        $httpMethod = strtoupper(trim($httpMethod)) ?: '*';

        $cacheKey = implode('|', [$scope, $resource, $action, $httpMethod]);
        if (array_key_exists($cacheKey, self::$resolveCache)) {
            return self::$resolveCache[$cacheKey];
        }

        $permissionKeySelect = $this->hasPermissionKeyColumn()
            ? "COALESCE(NULLIF(p.permission_key, ''), p.auth_name)"
            : 'p.auth_name';

        $accessModeSelect = $this->hasAccessModeColumn() ? 'pp.access_mode' : "'write' AS access_mode";
        $stmt = $this->db->prepare(
            "SELECT pp.id, pp.scope, pp.resource, pp.action, pp.http_method,
                    pp.permission_id, pp.superadmin_only, pp.authenticated_only,
                    {$accessModeSelect},
                    {$permissionKeySelect} AS permission_key
             FROM permission_policies pp
             LEFT JOIN permissions p ON p.id = pp.permission_id AND p.is_active = 1
             WHERE pp.scope = ?
               AND pp.resource = ?
               AND pp.action IN (?, '*')
               AND pp.is_active = 1
               AND pp.http_method IN (?, '*')
             ORDER BY (pp.action = ?) DESC, (pp.http_method = ?) DESC
             LIMIT 1"
        );
        $stmt->execute([$scope, $resource, $action, $httpMethod, $action, $httpMethod]);
        $policy = $stmt->fetch(PDO::FETCH_OBJ);

        return self::$resolveCache[$cacheKey] = $policy ?: null;
    }

    private function hasPermissionKeyColumn(): bool
    {
        return $this->hasColumn('permissions', 'permission_key');
    }

    private function hasAccessModeColumn(): bool
    {
        return $this->hasColumn('permission_policies', 'access_mode');
    }

    private function hasColumn(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (isset(self::$columnCache[$key])) {
            return self::$columnCache[$key];
        }

        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
        );
        $stmt->execute([$table, $column]);
        return self::$columnCache[$key] = (int) $stmt->fetchColumn() > 0;
    }
}
