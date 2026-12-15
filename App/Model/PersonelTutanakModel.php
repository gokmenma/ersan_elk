<?php

namespace App\Model;

use PDO;

class PersonelTutanakModel extends Model
{
    protected $table = 'personel_tutanaklari';

    public const TURLER = [
        'olay_tespit' => ['etiket' => 'Olay / Durum Tespit Tutanağı', 'kisa' => 'Olay Tespit', 'renk' => 'danger', 'ikon' => 'bx bx-error-circle'],
        'savunma_istemi' => ['etiket' => 'Yazılı Savunmaya Davet ve İhtar Yazısı', 'kisa' => 'Savunma İstemi', 'renk' => 'warning', 'ikon' => 'bx bx-envelope'],
        'tebellug_imtina' => ['etiket' => 'Tebellüğden İmtina Tutanağı', 'kisa' => 'Tebellüğ İmtina', 'renk' => 'info', 'ikon' => 'bx bx-block'],
        'savunma_imtina' => ['etiket' => 'Savunma Vermekten İmtina Tutanağı', 'kisa' => 'Savunma İmtina', 'renk' => 'secondary', 'ikon' => 'bx bx-user-x'],
    ];

    private const KOLONLAR = [
        'personel_id', 'tutanak_turu', 'ust_tutanak_id', 'duzenleme_tarihi', 'duzenleme_saati', 'duzenleme_yeri',
        'olay_tarihi', 'olay_saati', 'konu', 'olay_aciklamasi', 'zarar_etki', 'savunma_suresi_gun', 'teblig_tarihi',
        'teblig_saati', 'savunma_son_tarihi', 'imza_imtina', 'duzenleyen_ad', 'duzenleyen_unvan', 'sorumlu_ad',
        'sorumlu_unvan', 'tanik1_ad', 'tanik1_tc', 'tanik1_gorev', 'tanik2_ad', 'tanik2_tc', 'tanik2_gorev',
    ];

    public function __construct()
    {
        parent::__construct($this->table);
    }

    private function firmaId(): int
    {
        return (int) ($_SESSION['firma_id'] ?? 0);
    }

    public function findForFirm(int $id): ?object
    {
        $stmt = $this->db->prepare("SELECT t.*, p.adi_soyadi AS personel_adi
            FROM {$this->table} t
            INNER JOIN personel p ON p.id = t.personel_id AND p.firma_id = t.firma_id
            WHERE t.id = :id AND t.firma_id = :firma_id AND t.is_active = 1 AND t.deleted_at IS NULL LIMIT 1");
        $stmt->execute(['id' => $id, 'firma_id' => $this->firmaId()]);
        return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
    }

    public function findByEvrak(int $evrakId, int $firmaId): ?array
    {
        $stmt = $this->db->prepare("SELECT t.*, p.adi_soyadi AS personel_adi
            FROM {$this->table} t
            INNER JOIN personel p ON p.id = t.personel_id AND p.firma_id = t.firma_id
            WHERE t.evrak_takip_id = :evrak_id AND t.firma_id = :firma_id AND t.is_active = 1 AND t.deleted_at IS NULL LIMIT 1");
        $stmt->execute(['evrak_id' => $evrakId, 'firma_id' => $firmaId]);
        $kayit = $stmt->fetch(PDO::FETCH_OBJ);
        if (!$kayit) {
            return null;
        }
        $ust = null;
        if (!empty($kayit->ust_tutanak_id)) {
            $s = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id AND firma_id = :firma_id AND is_active = 1 AND deleted_at IS NULL");
            $s->execute(['id' => (int) $kayit->ust_tutanak_id, 'firma_id' => $firmaId]);
            $ust = $s->fetch(PDO::FETCH_OBJ) ?: null;
        }
        return ['kayit' => $kayit, 'personel' => $this->personelFirmaDogrula((int) $kayit->personel_id), 'ust' => $ust];
    }

    public function mapByEvrakIds(array $evrakIds): array
    {
        $evrakIds = array_values(array_filter(array_map('intval', $evrakIds)));
        if ($evrakIds === []) {
            return [];
        }
        $yer = implode(',', array_fill(0, count($evrakIds), '?'));
        $stmt = $this->db->prepare("SELECT id, evrak_takip_id, tutanak_turu, personel_id, imzali_dosya_yolu FROM {$this->table}
            WHERE firma_id = ? AND is_active = 1 AND deleted_at IS NULL AND evrak_takip_id IN ($yer)");
        $stmt->execute(array_merge([$this->firmaId()], $evrakIds));
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $r) {
            $map[(int) $r->evrak_takip_id] = $r;
        }
        return $map;
    }

    public function evrakNoMap(array $evrakIds): array
    {
        $evrakIds = array_values(array_filter(array_map('intval', $evrakIds)));
        if ($evrakIds === []) {
            return [];
        }
        $yer = implode(',', array_fill(0, count($evrakIds), '?'));
        $stmt = $this->db->prepare("SELECT id, evrak_no FROM evrak_takip WHERE firma_id = ? AND silinme_tarihi IS NULL AND id IN ($yer)");
        $stmt->execute(array_merge([$this->firmaId()], $evrakIds));
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $r) {
            $map[(int) $r->id] = htmlspecialchars((string) $r->evrak_no, ENT_QUOTES, 'UTF-8');
        }
        return $map;
    }

    public function getByPersonel(int $personelId): array
    {
        $stmt = $this->db->prepare("SELECT t.*, u.adi_soyadi AS olusturan_adi
            FROM {$this->table} t
            LEFT JOIN users u ON u.id = t.olusturan_kullanici_id
            WHERE t.personel_id = :personel_id AND t.firma_id = :firma_id AND t.is_active = 1 AND t.deleted_at IS NULL
            ORDER BY t.duzenleme_tarihi DESC, t.id DESC");
        $stmt->execute(['personel_id' => $personelId, 'firma_id' => $this->firmaId()]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getOlayTespitOptions(int $personelId): array
    {
        $stmt = $this->db->prepare("SELECT id, duzenleme_tarihi, konu FROM {$this->table}
            WHERE personel_id = :personel_id AND firma_id = :firma_id AND tutanak_turu IN ('olay_tespit','savunma_istemi')
              AND is_active = 1 AND deleted_at IS NULL
            ORDER BY duzenleme_tarihi DESC, id DESC");
        $stmt->execute(['personel_id' => $personelId, 'firma_id' => $this->firmaId()]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function summary(): object
    {
        $stmt = $this->db->prepare("SELECT
                COUNT(*) AS toplam,
                SUM(tutanak_turu = 'olay_tespit') AS olay_tespit,
                SUM(tutanak_turu = 'savunma_istemi') AS savunma_istemi,
                SUM(tutanak_turu IN ('tebellug_imtina','savunma_imtina')) AS imtina,
                SUM(tutanak_turu = 'savunma_istemi' AND savunma_son_tarihi IS NOT NULL AND savunma_son_tarihi >= CURDATE()
                    AND NOT EXISTS (SELECT 1 FROM {$this->table} s WHERE s.ust_tutanak_id = {$this->table}.id AND s.tutanak_turu = 'savunma_imtina' AND s.is_active = 1 AND s.deleted_at IS NULL)) AS suresi_devam,
                SUM(imzali_dosya_yolu IS NULL OR imzali_dosya_yolu = '') AS imzasiz
            FROM {$this->table}
            WHERE firma_id = :firma_id AND is_active = 1 AND deleted_at IS NULL");
        $stmt->execute(['firma_id' => $this->firmaId()]);
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        foreach (['toplam', 'olay_tespit', 'savunma_istemi', 'imtina', 'suresi_devam', 'imzasiz'] as $alan) {
            $row->$alan = (int) ($row->$alan ?? 0);
        }
        return $row;
    }

    public function ajaxList(array $params): array
    {
        $firmaId = $this->firmaId();
        $kolonlar = [
            0 => 't.id', 1 => 't.duzenleme_tarihi', 2 => 'p.adi_soyadi', 3 => 't.tutanak_turu',
            4 => 't.konu', 5 => 'e.evrak_no', 6 => 't.savunma_son_tarihi', 7 => 't.imzali_dosya_yolu',
        ];
        $where = "t.firma_id = :firma_id AND t.is_active = 1 AND t.deleted_at IS NULL";
        $bind = ['firma_id' => $firmaId];

        $durum = (string) ($params['durum_filtre'] ?? '');
        if ($durum === 'imza_bekleyen') {
            $where .= " AND (t.imzali_dosya_yolu IS NULL OR t.imzali_dosya_yolu = '')";
        } elseif ($durum === 'sure_devam') {
            $where .= " AND t.tutanak_turu = 'savunma_istemi' AND t.savunma_son_tarihi >= CURDATE()
                AND NOT EXISTS (SELECT 1 FROM {$this->table} s WHERE s.ust_tutanak_id = t.id AND s.tutanak_turu = 'savunma_imtina' AND s.is_active = 1 AND s.deleted_at IS NULL)";
        }

        $arama = trim((string) ($params['search']['value'] ?? ''));
        if ($arama !== '') {
            $where .= " AND (p.adi_soyadi LIKE :ara1 OR t.konu LIKE :ara2 OR e.evrak_no LIKE :ara3)";
            $bind['ara1'] = $bind['ara2'] = $bind['ara3'] = '%' . $arama . '%';
        }

        foreach ((array) ($params['columns'] ?? []) as $i => $kolon) {
            $deger = trim((string) ($kolon['search']['value'] ?? ''));
            $i = (int) $i;
            if ($deger === '' || !isset($kolonlar[$i]) || in_array($i, [0, 7], true)) {
                continue;
            }
            $anahtar = 'kf' . $i;
            if ($i === 3) {
                $where .= " AND t.tutanak_turu = :$anahtar";
                $bind[$anahtar] = $deger;
            } else {
                $ifade = in_array($i, [1, 6], true) ? "DATE_FORMAT({$kolonlar[$i]}, '%d.%m.%Y')" : $kolonlar[$i];
                $where .= " AND $ifade LIKE :$anahtar";
                $bind[$anahtar] = '%' . $deger . '%';
            }
        }

        $from = "FROM {$this->table} t
            INNER JOIN personel p ON p.id = t.personel_id AND p.firma_id = t.firma_id
            LEFT JOIN evrak_takip e ON e.id = t.evrak_takip_id AND e.silinme_tarihi IS NULL";

        $toplam = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE firma_id = :firma_id AND is_active = 1 AND deleted_at IS NULL");
        $toplam->execute(['firma_id' => $firmaId]);
        $recordsTotal = (int) $toplam->fetchColumn();

        $filtreli = $this->db->prepare("SELECT COUNT(*) $from WHERE $where");
        $filtreli->execute($bind);
        $recordsFiltered = (int) $filtreli->fetchColumn();

        $siraIdx = (int) ($params['order'][0]['column'] ?? 1);
        $siraYon = strtolower((string) ($params['order'][0]['dir'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $siraKolon = $kolonlar[$siraIdx] ?? 't.duzenleme_tarihi';

        $stmt = $this->db->prepare("SELECT t.id, t.personel_id, t.tutanak_turu, t.duzenleme_tarihi, t.duzenleme_saati, t.konu,
                t.savunma_son_tarihi, t.imzali_dosya_yolu, t.imzali_dosya_adi, t.evrak_takip_id, p.adi_soyadi AS personel_adi,
                e.evrak_no
            $from WHERE $where ORDER BY $siraKolon $siraYon, t.id DESC LIMIT :baslangic, :uzunluk");
        foreach ($bind as $anahtar => $deger) {
            $stmt->bindValue(':' . $anahtar, $deger);
        }
        $stmt->bindValue(':baslangic', max(0, (int) ($params['start'] ?? 0)), PDO::PARAM_INT);
        $stmt->bindValue(':uzunluk', max(1, min(500, (int) ($params['length'] ?? 25))), PDO::PARAM_INT);
        $stmt->execute();

        return [
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'rows' => $stmt->fetchAll(PDO::FETCH_OBJ),
        ];
    }

    public static function isGunuEkle(string $baslangic, int $gun): string
    {
        $tarih = new \DateTimeImmutable($baslangic);
        $eklenen = 0;
        while ($eklenen < $gun) {
            $tarih = $tarih->modify('+1 day');
            if ((int) $tarih->format('N') < 6) {
                $eklenen++;
            }
        }
        return $tarih->format('Y-m-d');
    }

    public function personelFirmaDogrula(int $personelId): ?object
    {
        $stmt = $this->db->prepare("SELECT id, adi_soyadi, tc_kimlik_no, gorev, departman FROM personel
            WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL LIMIT 1");
        $stmt->execute(['id' => $personelId, 'firma_id' => $this->firmaId()]);
        $kayit = $stmt->fetch(PDO::FETCH_OBJ);
        return $kayit ? (new PersonelModel())->decryptFields($kayit) : null;
    }

    public function kaydet(int $id, array $veri, int $kullaniciId): int
    {
        $alanlar = [];
        foreach (self::KOLONLAR as $kolon) {
            $alanlar[$kolon] = array_key_exists($kolon, $veri) && $veri[$kolon] !== '' ? $veri[$kolon] : null;
        }

        $this->db->beginTransaction();
        try {
            if ($id > 0) {
                $set = [];
                foreach ($alanlar as $kolon => $deger) {
                    $set[] = "$kolon = :$kolon";
                }
                $stmt = $this->db->prepare("UPDATE {$this->table} SET " . implode(', ', $set) . ",
                    guncelleyen_kullanici_id = :kullanici_id
                    WHERE id = :id AND firma_id = :firma_id AND is_active = 1 AND deleted_at IS NULL");
                $stmt->execute($alanlar + ['kullanici_id' => $kullaniciId, 'id' => $id, 'firma_id' => $this->firmaId()]);
            } else {
                $kolonlar = array_keys($alanlar);
                $stmt = $this->db->prepare("INSERT INTO {$this->table} (firma_id, olusturan_kullanici_id, guncelleyen_kullanici_id, "
                    . implode(', ', $kolonlar) . ") VALUES (:firma_id, :kullanici_id, :kullanici_id2, :" . implode(', :', $kolonlar) . ")");
                $stmt->execute($alanlar + ['firma_id' => $this->firmaId(), 'kullanici_id' => $kullaniciId, 'kullanici_id2' => $kullaniciId]);
                $id = (int) $this->db->lastInsertId();
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $id;
    }

    public function evrakTakipKaydi(object $tutanak, int $kullaniciId): int
    {
        $tur = self::TURLER[$tutanak->tutanak_turu]['etiket'] ?? 'Tutanak';
        $konu = mb_substr($tur . ' - ' . ($tutanak->personel_adi ?? ''), 0, 255);
        $ust = !empty($tutanak->ust_tutanak_id) ? $this->findForFirm((int) $tutanak->ust_tutanak_id) : null;
        $aciklama = \App\Service\TutanakMetinService::govde($tutanak, $this->personelFirmaDogrula((int) $tutanak->personel_id), \App\Service\TutanakMetinService::firmaBilgi(), $ust);

        if (!empty($tutanak->evrak_takip_id)) {
            $stmt = $this->db->prepare("UPDATE evrak_takip SET tarih = :tarih, konu = :konu, kurum_adi = :kurum, aciklama = :aciklama,
                personel_id = :personel_id, son_tarih = :son_tarih
                WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL");
            $stmt->execute([
                'tarih' => $tutanak->duzenleme_tarihi, 'konu' => $konu, 'kurum' => $tutanak->personel_adi, 'aciklama' => $aciklama,
                'personel_id' => $tutanak->personel_id, 'son_tarih' => $tutanak->savunma_son_tarihi,
                'id' => (int) $tutanak->evrak_takip_id, 'firma_id' => $this->firmaId(),
            ]);
            return (int) $tutanak->evrak_takip_id;
        }

        $sifreliId = (new EvrakTakipModel())->saveWithAttr([
            'firma_id' => $this->firmaId(),
            'evrak_tipi' => 'gelen',
            'gelen_tur' => 'bilgi',
            'kaynak_tipi' => 'manuel',
            'tarih' => $tutanak->duzenleme_tarihi,
            'son_tarih' => $tutanak->savunma_son_tarihi,
            'konu' => $konu,
            'kurum_adi' => $tutanak->personel_adi,
            'aciklama' => $aciklama,
            'personel_id' => $tutanak->personel_id,
            'olusturan_kullanici_id' => $kullaniciId,
            'olusturma_tarihi' => date('Y-m-d H:i:s'),
        ]);
        $evrakId = (int) \App\Helper\Security::decrypt((string) $sifreliId);

        $bagla = $this->db->prepare("UPDATE {$this->table} SET evrak_takip_id = :evrak_id WHERE id = :id AND firma_id = :firma_id");
        $bagla->execute(['evrak_id' => $evrakId, 'id' => (int) $tutanak->id, 'firma_id' => $this->firmaId()]);
        return $evrakId;
    }

    public function dosyaKaydet(int $id, string $yol, string $ad, int $kullaniciId): int
    {
        $stmt = $this->db->prepare("UPDATE {$this->table} SET imzali_dosya_yolu = :yol, imzali_dosya_adi = :ad
            WHERE id = :id AND firma_id = :firma_id AND is_active = 1 AND deleted_at IS NULL");
        $stmt->execute(['yol' => $yol, 'ad' => $ad, 'id' => $id, 'firma_id' => $this->firmaId()]);

        $evrakId = $this->evrakTakipKaydi($this->findForFirm($id), $kullaniciId);
        (new EvrakTakipModel())->evrakNoAta($evrakId, $this->firmaId());

        $evrak = $this->db->prepare("UPDATE evrak_takip e INNER JOIN {$this->table} t ON t.evrak_takip_id = e.id
            SET e.dosya_yolu = :yol, e.onay_durumu = 'onaylandi', e.onay_turu = 'islak_imza'
            WHERE t.id = :id AND t.firma_id = :firma_id AND e.firma_id = t.firma_id");
        $evrak->execute(['yol' => $yol, 'id' => $id, 'firma_id' => $this->firmaId()]);
        return $evrakId;
    }

    public function sil(int $id): ?object
    {
        $kayit = $this->findForFirm($id);
        if (!$kayit) {
            return null;
        }
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("UPDATE {$this->table} SET is_active = 0, deleted_at = NOW()
                WHERE id = :id AND firma_id = :firma_id");
            $stmt->execute(['id' => $id, 'firma_id' => $this->firmaId()]);
            if (!empty($kayit->evrak_takip_id)) {
                $evrak = $this->db->prepare("UPDATE evrak_takip SET silinme_tarihi = NOW()
                    WHERE id = :id AND firma_id = :firma_id AND silinme_tarihi IS NULL");
                $evrak->execute(['id' => (int) $kayit->evrak_takip_id, 'firma_id' => $this->firmaId()]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $kayit;
    }
}
