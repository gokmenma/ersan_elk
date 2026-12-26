<?php

namespace App\Model;

use PDO;

class AracRuhsatPaylasimModel extends Model
{
    public const GECERLILIK_GUN = 7;

    protected $table = 'arac_ruhsat_paylasimlari';

    public function __construct()
    {
        parent::__construct('arac_ruhsat_paylasimlari');
    }

    public function olustur(int $firmaId, int $aracId, string $dosyaAdi, int $kullaniciId): array
    {
        $token = bin2hex(random_bytes(24));
        $stmt = $this->db->prepare(
            "INSERT INTO arac_ruhsat_paylasimlari
                (firma_id, arac_id, ruhsat_dosya_adi, token_hash, bitis_tarihi, olusturan_id, created_at)
             VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY), ?, NOW())"
        );
        $stmt->bindValue(1, $firmaId, PDO::PARAM_INT);
        $stmt->bindValue(2, $aracId, PDO::PARAM_INT);
        $stmt->bindValue(3, $dosyaAdi);
        $stmt->bindValue(4, hash('sha256', $token));
        $stmt->bindValue(5, self::GECERLILIK_GUN, PDO::PARAM_INT);
        $stmt->bindValue(6, $kullaniciId, PDO::PARAM_INT);
        $stmt->execute();
        $id = (int) $this->db->lastInsertId();

        $stmt = $this->db->prepare("SELECT bitis_tarihi FROM arac_ruhsat_paylasimlari WHERE id = ?");
        $stmt->execute([$id]);
        return ['id' => $id, 'token' => $token, 'bitis_tarihi' => (string) $stmt->fetchColumn()];
    }

    public function iptalEt(int $id, int $firmaId): ?object
    {
        $stmt = $this->db->prepare(
            "UPDATE arac_ruhsat_paylasimlari SET iptal_tarihi = NOW()
             WHERE id = ? AND firma_id = ? AND iptal_tarihi IS NULL"
        );
        $stmt->execute([$id, $firmaId]);
        if ($stmt->rowCount() === 0) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT p.id, p.arac_id, a.plaka
             FROM arac_ruhsat_paylasimlari p
             INNER JOIN araclar a ON a.id = p.arac_id AND a.firma_id = p.firma_id
             WHERE p.id = ? AND p.firma_id = ?"
        );
        $stmt->execute([$id, $firmaId]);
        return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
    }

    public function gecerliPaylasimBul(string $token): ?object
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT p.id, p.firma_id, p.arac_id, p.bitis_tarihi, a.plaka,
                    a.ruhsat_dosya_adi, a.ruhsat_orijinal_ad, a.ruhsat_mime_tipi
             FROM arac_ruhsat_paylasimlari p
             INNER JOIN araclar a ON a.id = p.arac_id AND a.firma_id = p.firma_id
                    AND a.ruhsat_dosya_adi = p.ruhsat_dosya_adi AND a.silinme_tarihi IS NULL
             WHERE p.token_hash = ? AND p.iptal_tarihi IS NULL AND p.bitis_tarihi > NOW()
             LIMIT 1"
        );
        $stmt->execute([hash('sha256', $token)]);
        return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
    }

    public function goruntulenmeArtir(int $id): void
    {
        $stmt = $this->db->prepare(
            "UPDATE arac_ruhsat_paylasimlari SET goruntulenme_sayisi = goruntulenme_sayisi + 1 WHERE id = ?"
        );
        $stmt->execute([$id]);
    }
}
