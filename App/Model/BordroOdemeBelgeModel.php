<?php

namespace App\Model;

use PDO;

class BordroOdemeBelgeModel extends Model
{
    protected $table = 'bordro_odeme_belgeleri';

    public const TURLER = [
        'dekont' => 'Banka Dekontu',
        'banka_listesi' => 'Banka Listesi',
        'diger' => 'Diğer Belge',
    ];

    public function __construct()
    {
        parent::__construct($this->table);
    }

    public function donem(int $firmaId, int $donemId): ?object
    {
        $stmt = $this->db->prepare(
            "SELECT id, donem_adi, kapali_mi FROM bordro_donemi
             WHERE id = ? AND firma_id = ? AND silinme_tarihi IS NULL"
        );
        $stmt->execute([$donemId, $firmaId]);
        return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
    }

    public function listele(int $firmaId, int $donemId): array
    {
        $stmt = $this->db->prepare(
            "SELECT b.*, u.adi_soyadi AS yukleyen
             FROM {$this->table} b
             LEFT JOIN users u ON u.id = b.yukleyen_kullanici_id
             WHERE b.firma_id = ? AND b.donem_id = ? AND b.is_active = 1 AND b.deleted_at IS NULL
             ORDER BY b.created_at DESC, b.id DESC"
        );
        $stmt->execute([$firmaId, $donemId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function adet(int $firmaId, int $donemId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM {$this->table}
             WHERE firma_id = ? AND donem_id = ? AND is_active = 1 AND deleted_at IS NULL"
        );
        $stmt->execute([$firmaId, $donemId]);
        return (int) $stmt->fetchColumn();
    }

    public function bul(int $firmaId, int $id): ?object
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM {$this->table}
             WHERE id = ? AND firma_id = ? AND is_active = 1 AND deleted_at IS NULL"
        );
        $stmt->execute([$id, $firmaId]);
        return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
    }

    public function ayniDosya(int $firmaId, int $donemId, string $hash): bool
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM {$this->table}
             WHERE firma_id = ? AND donem_id = ? AND dosya_hash = ? AND is_active = 1 AND deleted_at IS NULL"
        );
        $stmt->execute([$firmaId, $donemId, $hash]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function topluKaydet(int $firmaId, int $donemId, int $kullaniciId, array $bilgi, array $dosyalar): void
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                "INSERT INTO {$this->table}
                    (firma_id, donem_id, belge_turu, odeme_tarihi, aciklama, dosya_adi, dosya_yolu,
                     mime_tipi, dosya_boyutu, dosya_hash, yukleyen_kullanici_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            foreach ($dosyalar as $dosya) {
                $stmt->execute([
                    $firmaId,
                    $donemId,
                    $bilgi['belge_turu'],
                    $bilgi['odeme_tarihi'],
                    $bilgi['aciklama'],
                    $dosya['adi'],
                    $dosya['yol'],
                    $dosya['mime'],
                    $dosya['boyut'],
                    $dosya['hash'],
                    $kullaniciId,
                ]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function pasifYap(int $firmaId, int $id, int $kullaniciId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table}
             SET is_active = 0, deleted_at = NOW(), silen_kullanici_id = ?
             WHERE id = ? AND firma_id = ? AND is_active = 1"
        );
        $stmt->execute([$kullaniciId, $id, $firmaId]);
        return $stmt->rowCount() > 0;
    }
}
