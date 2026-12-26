<?php

namespace App\Model;

use App\Model\Model;
use PDO;

/**
 * Personel Hareketleri Model
 * Saha personelinin görev giriş-çıkış konum takibi
 */
class PersonelHareketleriModel extends Model
{
    protected $table = 'personel_hareketleri';
    protected $primaryKey = 'id';
    private array $sahaGunPersonelDurumlari = [];

    public function __construct()
    {
        parent::__construct();
    }

    public function updateCanliKonum(int $personelId, int $firmaId, float $enlem, float $boylam, ?float $hassasiyet): void
    {
        $stmt = $this->db->prepare("INSERT INTO personel_canli_konumlari
            (personel_id, firma_id, enlem, boylam, hassasiyet, son_guncelleme)
            VALUES (:personel_id, :firma_id, :enlem, :boylam, :hassasiyet, NOW())
            ON DUPLICATE KEY UPDATE firma_id = VALUES(firma_id), enlem = VALUES(enlem),
                boylam = VALUES(boylam), hassasiyet = VALUES(hassasiyet), son_guncelleme = NOW()");
        $stmt->execute([':personel_id' => $personelId, ':firma_id' => $firmaId, ':enlem' => $enlem,
            ':boylam' => $boylam, ':hassasiyet' => $hassasiyet]);
    }

    public function requestKacakPersonelKonumlari(int $firmaId): int
    {
        $stmt = $this->db->prepare("SELECT p.id FROM personel p
            INNER JOIN personel_hareketleri ph ON ph.id = (
                SELECT ph2.id FROM personel_hareketleri ph2 WHERE ph2.personel_id = p.id
                  AND ph2.silinme_tarihi IS NULL ORDER BY ph2.zaman DESC, ph2.id DESC LIMIT 1)
            WHERE p.firma_id = ? AND p.aktif_mi = 1 AND p.saha_takibi = 1 AND p.silinme_tarihi IS NULL
              AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00' OR p.isten_cikis_tarihi = '')
              AND (p.departman LIKE '%Kaçak%' OR p.departman LIKE '%kacak%' OR p.departman LIKE '%KACAK%' OR p.personel_tipi = 'kaski_kacak' OR FIND_IN_SET('kacak', COALESCE(p.gorunum_modulleri, '')) > 0)
              AND ph.islem_tipi = 'BASLA'
              AND DATE(ph.zaman) = CURDATE()
              AND NOT EXISTS (SELECT 1 FROM personel_konum_istekleri k WHERE k.personel_id = p.id
                  AND k.durum = 'BEKLIYOR' AND k.istek_zamani >= DATE_SUB(NOW(), INTERVAL 2 MINUTE))");
        $stmt->execute([$firmaId]);
        $insert = $this->db->prepare("INSERT INTO personel_konum_istekleri (personel_id, durum, istek_zamani)
            VALUES (?, 'BEKLIYOR', NOW())");
        $count = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $personelId) {
            $insert->execute([(int) $personelId]);
            $count++;
        }
        return $count;
    }

    public function getBekleyenKacakKonumIstegiSayisi(int $firmaId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM personel_konum_istekleri k
            JOIN personel p ON p.id = k.personel_id
            WHERE p.firma_id = ?
              AND p.silinme_tarihi IS NULL
              AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00' OR p.isten_cikis_tarihi = '')
              AND (p.departman LIKE '%Kaçak%' OR p.departman LIKE '%kacak%' OR p.departman LIKE '%KACAK%' OR p.personel_tipi = 'kaski_kacak' OR FIND_IN_SET('kacak', COALESCE(p.gorunum_modulleri, '')) > 0)
              AND k.durum = 'BEKLIYOR'
              AND k.istek_zamani >= DATE_SUB(NOW(), INTERVAL 2 MINUTE)");
        $stmt->execute([$firmaId]);
        return (int) $stmt->fetchColumn();
    }

    public function getBekleyenKonumIstegi(int $personelId): ?int
    {
        $stmt = $this->db->prepare("SELECT id FROM personel_konum_istekleri WHERE personel_id = ?
            AND durum = 'BEKLIYOR' ORDER BY istek_zamani DESC LIMIT 1");
        $stmt->execute([$personelId]);
        $id = (int) ($stmt->fetchColumn() ?: 0);
        return $id > 0 ? $id : null;
    }

    public function respondKonumIstegi(int $istekId, int $personelId, int $firmaId, float $lat, float $lng): bool
    {
        $stmt = $this->db->prepare("UPDATE personel_konum_istekleri SET enlem = ?, boylam = ?, durum = 'TAMAMLANDI',
            yanit_zamani = NOW() WHERE id = ? AND personel_id = ? AND durum = 'BEKLIYOR'");
        $stmt->execute([$lat, $lng, $istekId, $personelId]);
        if ($stmt->rowCount() === 0) return false;
        $this->updateCanliKonum($personelId, $firmaId, $lat, $lng, null);
        return true;
    }

    /**
     * Personelin bugün açık (bitirilmemiş) görevi var mı kontrol eder
     * Eğer görev başlangıç günü geçmişse veya aynı gün 23:50'yi geçmişse otomatik sonlandırır
     * @param int $personel_id
     * @return object|null Açık görev varsa BASLA kaydını döner, yoksa null
     */
    public function getAcikGorev($personel_id)
    {
        // Son BASLA kaydını bul (bitirilmemiş)
        $sql = "SELECT ph.* 
                FROM {$this->table} ph
                WHERE ph.personel_id = :personel_id 
                AND ph.islem_tipi = 'BASLA'
                AND ph.silinme_tarihi IS NULL
                AND NOT EXISTS (
                    SELECT 1 FROM {$this->table} ph2 
                    WHERE ph2.personel_id = ph.personel_id 
                    AND ph2.islem_tipi = 'BITIR' 
                    AND ph2.zaman > ph.zaman
                    AND ph2.silinme_tarihi IS NULL
                )
                ORDER BY ph.zaman DESC
                LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':personel_id' => $personel_id]);
        $result = $stmt->fetch(PDO::FETCH_OBJ);

        if (!$result) {
            return null;
        }

        // Otomatik sonlandırma kontrolü (23:50 kuralı)
        $baslangicZamani = new \DateTime($result->zaman);
        $baslangicTarihi = $baslangicZamani->format('Y-m-d');
        $bugun = date('Y-m-d');
        $simdikiSaat = date('H:i');

        // Başlangıç günü bugünden önceyse VEYA bugün ama saat 23:50'yi geçmişse
        if ($baslangicTarihi < $bugun || ($baslangicTarihi === $bugun && $simdikiSaat >= '23:50')) {
            // Otomatik sonlandır - 23:50 olarak kaydet
            $this->otomatikSonlandir($personel_id, $result->id, $baslangicTarihi);
            return null;
        }

        return $result;
    }

    /**
     * Görevi otomatik olarak 23:50'de sonlandırır
     * @param int $personel_id
     * @param int $basla_id Başlangıç kaydının ID'si
     * @param string $tarih Y-m-d formatında tarih
     * @return bool
     */
    public function otomatikSonlandir($personel_id, $basla_id, $tarih)
    {
        // Bitiş zamanı - 23:50 olarak
        $bitisZamani = $tarih . ' 23:50:00';

        // Önce bu tarihte zaten BITIR kaydı var mı kontrol et
        $checkSql = "SELECT id FROM {$this->table} 
                     WHERE personel_id = :personel_id 
                     AND islem_tipi = 'BITIR'
                     AND DATE(zaman) = :tarih
                     AND silinme_tarihi IS NULL
                     LIMIT 1";

        $checkStmt = $this->db->prepare($checkSql);
        $checkStmt->execute([':personel_id' => $personel_id, ':tarih' => $tarih]);

        if ($checkStmt->fetch()) {
            return true; // Zaten sonlandırılmış
        }

        // Başlangıç kaydından firma_id'yi al
        $firmaStmt = $this->db->prepare("SELECT firma_id FROM {$this->table} WHERE id = :id");
        $firmaStmt->execute([':id' => $basla_id]);
        $firma = $firmaStmt->fetch(\PDO::FETCH_OBJ);
        $firma_id = $firma ? $firma->firma_id : null;

        // aciklama kolonu varsa onu kullan, yoksa basit insert yap
        try {
            $sql = "INSERT INTO {$this->table} 
                    (personel_id, islem_tipi, zaman, aciklama, firma_id)
                    VALUES (:personel_id, 'BITIR', :bitis_zamani, 'Otomatik sonlandırıldı (23:50 kuralı)', :firma_id)";

            $stmt = $this->db->prepare($sql);
            $result = $stmt->execute([
                ':personel_id' => $personel_id,
                ':bitis_zamani' => $bitisZamani,
                ':firma_id' => $firma_id
            ]);
        } catch (\PDOException $e) {
            // aciklama kolonu yoksa kolonsuz dene
            if (strpos($e->getMessage(), 'aciklama') !== false) {
                $sql = "INSERT INTO {$this->table} 
                        (personel_id, islem_tipi, zaman, firma_id)
                        VALUES (:personel_id, 'BITIR', :bitis_zamani, :firma_id)";

                $stmt = $this->db->prepare($sql);
                $result = $stmt->execute([
                    ':personel_id' => $personel_id,
                    ':bitis_zamani' => $bitisZamani,
                    ':firma_id' => $firma_id
                ]);
            } else {
                throw $e;
            }
        }

        if ($result) {
            // Log kaydı
            error_log("[" . date('Y-m-d H:i:s') . "] Personel ID: {$personel_id} için görev otomatik sonlandırıldı. Tarih: {$tarih}");
        }

        return $result;
    }

    /**
     * Tüm açık görevleri otomatik sonlandırır (Cron job için)
     * @return array Sonlandırılan görevlerin listesi
     */
    public function tumAcikGorevleriSonlandir()
    {
        // 23:50'yi geçmiş tüm açık görevleri bul
        $sql = "SELECT ph.* 
                FROM {$this->table} ph
                WHERE ph.islem_tipi = 'BASLA'
                AND ph.silinme_tarihi IS NULL
                AND (
                    DATE(ph.zaman) < CURDATE() 
                    OR (DATE(ph.zaman) = CURDATE() AND TIME(NOW()) >= '23:50:00')
                )
                AND NOT EXISTS (
                    SELECT 1 FROM {$this->table} ph2 
                    WHERE ph2.personel_id = ph.personel_id 
                    AND ph2.islem_tipi = 'BITIR' 
                    AND ph2.zaman > ph.zaman
                    AND ph2.silinme_tarihi IS NULL
                )";

        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        $acikGorevler = $stmt->fetchAll(PDO::FETCH_OBJ);

        $sonlandirilanlar = [];

        foreach ($acikGorevler as $gorev) {
            $baslangicTarihi = date('Y-m-d', strtotime($gorev->zaman));
            $sonuc = $this->otomatikSonlandir($gorev->personel_id, $gorev->id, $baslangicTarihi);

            if ($sonuc) {
                $sonlandirilanlar[] = [
                    'personel_id' => $gorev->personel_id,
                    'baslangic' => $gorev->zaman,
                    'tarih' => $baslangicTarihi
                ];
            }
        }

        return $sonlandirilanlar;
    }

    /**
     * Göreve başlama işlemi kaydet
     * @param array $data [personel_id, konum_enlem, konum_boylam, konum_hassasiyeti, cihaz_bilgisi, ip_adresi, firma_id]
     * @return int|false Eklenen kayıt ID'si veya hata durumunda false
     */
    public function baslaGorev($data)
    {
        // Zaten açık görev var mı kontrol et
        $acikGorev = $this->getAcikGorev($data['personel_id']);
        if ($acikGorev) {
            return false; // Zaten başlamış bir görev var
        }

        $sql = "INSERT INTO {$this->table} 
                (personel_id, islem_tipi, zaman, konum_enlem, konum_boylam, konum_hassasiyeti, cihaz_bilgisi, ip_adresi, firma_id)
                VALUES 
                (:personel_id, 'BASLA', NOW(), :konum_enlem, :konum_boylam, :konum_hassasiyeti, :cihaz_bilgisi, :ip_adresi, :firma_id)";

        $stmt = $this->db->prepare($sql);
        $result = $stmt->execute([
            ':personel_id' => $data['personel_id'],
            ':konum_enlem' => $data['konum_enlem'],
            ':konum_boylam' => $data['konum_boylam'],
            ':konum_hassasiyeti' => $data['konum_hassasiyeti'] ?? null,
            ':cihaz_bilgisi' => $data['cihaz_bilgisi'] ?? null,
            ':ip_adresi' => $data['ip_adresi'] ?? null,
            ':firma_id' => $data['firma_id'] ?? null
        ]);

        if ($result) {
            return $this->db->lastInsertId();
        }

        return false;
    }

    /**
     * Görevi bitirme işlemi kaydet
     * @param array $data [personel_id, konum_enlem, konum_boylam, konum_hassasiyeti, cihaz_bilgisi, ip_adresi, firma_id]
     * @return int|false Eklenen kayıt ID'si veya hata durumunda false
     */
    public function bitirGorev($data)
    {
        // Açık görev var mı kontrol et
        $acikGorev = $this->getAcikGorev($data['personel_id']);
        if (!$acikGorev) {
            return false; // Bitirilecek görev yok
        }

        $sql = "INSERT INTO {$this->table} 
                (personel_id, islem_tipi, zaman, konum_enlem, konum_boylam, konum_hassasiyeti, cihaz_bilgisi, ip_adresi, firma_id)
                VALUES 
                (:personel_id, 'BITIR', NOW(), :konum_enlem, :konum_boylam, :konum_hassasiyeti, :cihaz_bilgisi, :ip_adresi, :firma_id)";

        $stmt = $this->db->prepare($sql);
        $result = $stmt->execute([
            ':personel_id' => $data['personel_id'],
            ':konum_enlem' => $data['konum_enlem'],
            ':konum_boylam' => $data['konum_boylam'],
            ':konum_hassasiyeti' => $data['konum_hassasiyeti'] ?? null,
            ':cihaz_bilgisi' => $data['cihaz_bilgisi'] ?? null,
            ':ip_adresi' => $data['ip_adresi'] ?? null,
            ':firma_id' => $data['firma_id'] ?? null
        ]);

        if ($result) {
            return $this->db->lastInsertId();
        }

        return false;
    }

    /**
     * Personelin günlük çalışma özetini getirir
     * @param int $personel_id
     * @param string $tarih Y-m-d formatında tarih (varsayılan bugün)
     * @return object Günlük özet bilgileri
     */
    public function getGunlukOzet($personel_id, $tarih = null)
    {
        if (!$tarih) {
            $tarih = date('Y-m-d');
        }

        $sql = "SELECT 
                    ph.*,
                    (SELECT ph2.zaman FROM {$this->table} ph2 
                     WHERE ph2.personel_id = ph.personel_id 
                     AND ph2.islem_tipi = 'BITIR' 
                     AND ph2.zaman > ph.zaman 
                     AND DATE(ph2.zaman) = :tarih
                     AND ph2.silinme_tarihi IS NULL
                     ORDER BY ph2.zaman ASC LIMIT 1) as bitis_zamani
                FROM {$this->table} ph
                WHERE ph.personel_id = :personel_id 
                AND ph.islem_tipi = 'BASLA'
                AND DATE(ph.zaman) = :tarih2
                AND ph.silinme_tarihi IS NULL
                ORDER BY ph.zaman ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':personel_id' => $personel_id,
            ':tarih' => $tarih,
            ':tarih2' => $tarih
        ]);

        $hareketler = $stmt->fetchAll(PDO::FETCH_OBJ);

        $toplam_dakika = 0;
        $baslangic = null;
        $bitis = null;

        foreach ($hareketler as $hareket) {
            if ($hareket->bitis_zamani) {
                $start = new \DateTime($hareket->zaman);
                $end = new \DateTime($hareket->bitis_zamani);
                $diff = $start->diff($end);
                $toplam_dakika += ($diff->h * 60) + $diff->i;

                if (!$baslangic) {
                    $baslangic = $hareket->zaman;
                }
                $bitis = $hareket->bitis_zamani;
            }
        }

        return (object) [
            'tarih' => $tarih,
            'toplam_dakika' => $toplam_dakika,
            'toplam_saat' => round($toplam_dakika / 60, 2),
            'baslangic' => $baslangic,
            'bitis' => $bitis,
            'hareket_sayisi' => count($hareketler)
        ];
    }

    /**
     * Personelin son 7 günlük hareketlerini getirir
     * @param int $personel_id
     * @return array
     */
    public function getHaftaOzet($personel_id)
    {
        $sql = "SELECT 
                    DATE(zaman) as tarih,
                    islem_tipi,
                    zaman,
                    konum_enlem,
                    konum_boylam
                FROM {$this->table}
                WHERE personel_id = :personel_id
                AND zaman >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                AND silinme_tarihi IS NULL
                ORDER BY zaman DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':personel_id' => $personel_id]);

        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Tüm personellerin bugünkü durumunu getirir (Admin için)
     * @param int|null $firma_id
     * @return array
     */
    public function getTumPersonelDurumu($firma_id = null, $tarih = null, $departman = null)
    {
        if (!$tarih) {
            $tarih = date('Y-m-d');
        }

        $sql = "SELECT 
                    p.id as personel_id,
                    p.adi_soyadi,
                    p.resim_yolu as foto,
                    p.departman,
                    (SELECT ph.zaman FROM personel_hareketleri ph 
                     WHERE ph.personel_id = p.id AND ph.islem_tipi = 'BASLA' 
                     AND ph.zaman >= :tarih_bas AND ph.zaman < :tarih_son AND ph.silinme_tarihi IS NULL
                     ORDER BY ph.zaman ASC LIMIT 1) as son_baslama,
                    (SELECT ph.zaman FROM personel_hareketleri ph 
                     WHERE ph.personel_id = p.id AND ph.islem_tipi = 'BITIR' 
                     AND ph.zaman >= :tarih2_bas AND ph.zaman < :tarih2_son AND ph.silinme_tarihi IS NULL
                     ORDER BY ph.zaman DESC LIMIT 1) as son_bitis,
                    (SELECT ph.konum_enlem FROM personel_hareketleri ph 
                     WHERE ph.personel_id = p.id AND ph.silinme_tarihi IS NULL
                     ORDER BY ph.zaman DESC LIMIT 1) as son_enlem,
                    (SELECT ph.konum_boylam FROM personel_hareketleri ph 
                     WHERE ph.personel_id = p.id AND ph.silinme_tarihi IS NULL
                     ORDER BY ph.zaman DESC LIMIT 1) as son_boylam
                FROM personel p
                WHERE p.silinme_tarihi IS NULL
                AND p.aktif_mi = 1
                AND p.saha_takibi = 1";

        $gunBas = \DateTime::createFromFormat('!Y-m-d', (string) $tarih);
        $aralikBas = $gunBas ? $gunBas->format('Y-m-d H:i:s') : '1000-01-01 00:00:00';
        $aralikSon = $gunBas ? $gunBas->modify('+1 day')->format('Y-m-d H:i:s') : '1000-01-01 00:00:00';
        $params = [
            ':tarih_bas' => $aralikBas,
            ':tarih_son' => $aralikSon,
            ':tarih2_bas' => $aralikBas,
            ':tarih2_son' => $aralikSon,
        ];

        if ($firma_id) {
            $sql .= " AND p.firma_id = :firma_id";
            $params[':firma_id'] = $firma_id;
        }

        if (!empty($departman)) {
            $sql .= " AND p.departman = :departman";
            $params[':departman'] = $departman;
        }

        $sql .= " ORDER BY p.adi_soyadi ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $personeller = $stmt->fetchAll(PDO::FETCH_OBJ);

        $saatlikIzinler = $tarih === date('Y-m-d')
            ? (new PersonelIzinleriModel())->onayliSaatlikIzinler($tarih, $tarih, $firma_id ? (int) $firma_id : null)
            : [];

        // Her personel için aktif görev durumunu belirle
        foreach ($personeller as &$personel) {
            if ($personel->son_baslama && (!$personel->son_bitis || $personel->son_baslama > $personel->son_bitis)) {
                $personel->durum = 'aktif';
                $personel->durum_text = 'Görevde';
            } elseif ($personel->son_bitis) {
                $personel->durum = 'bitti';
                $personel->durum_text = 'Görevi Tamamladı';
            } else {
                $personel->durum = 'baslamadi';
                $personel->durum_text = 'Henüz Başlamadı';
            }

            $personel->saatlik_izin = PersonelIzinleriModel::saatlikIzinDurumu($saatlikIzinler[(int) $personel->personel_id][$tarih] ?? []);
            if ($personel->saatlik_izin && $personel->saatlik_izin['durum'] === 'molada' && $personel->durum !== 'bitti') {
                $personel->durum = 'molada';
                $personel->durum_text = 'Molada · ' . $personel->saatlik_izin['bas'] . '–' . $personel->saatlik_izin['bit'];
            }
        }

        return $personeller;
    }

    /**
     * Tarih aralığına göre hareket raporunu getirir
     * @param int|null $personel_id (null ise tümü)
     * @param string $baslangic_tarihi Y-m-d
     * @param string $bitis_tarihi Y-m-d
     * @param int|null $firma_id
     * @return array
     */
    public function getRapor($personel_id = null, $baslangic_tarihi = null, $bitis_tarihi = null, $firma_id = null)
    {
        $sql = "SELECT 
                    ph.*,
                    p.adi_soyadi,
                    p.resim_yolu as foto
                FROM {$this->table} ph
                INNER JOIN personel p ON ph.personel_id = p.id
                WHERE ph.silinme_tarihi IS NULL";

        $params = [];

        if ($personel_id) {
            $sql .= " AND ph.personel_id = :personel_id";
            $params[':personel_id'] = $personel_id;
        }

        if ($baslangic_tarihi) {
            $sql .= " AND DATE(ph.zaman) >= :baslangic";
            $params[':baslangic'] = $baslangic_tarihi;
        }

        if ($bitis_tarihi) {
            $sql .= " AND DATE(ph.zaman) <= :bitis";
            $params[':bitis'] = $bitis_tarihi;
        }

        if ($firma_id) {
            $sql .= " AND ph.firma_id = :firma_id";
            $params[':firma_id'] = $firma_id;
        }

        $sql .= " ORDER BY ph.zaman DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getSahaGunOzeti($firma_id = null, $tarih = null, $departman = null, ?array $departmanlar = null): array
    {
        return $this->sahaGunSinifla($firma_id, $tarih, $departman, $departmanlar)['ozet'];
    }

    public function getSahaGunPersonelleri($firma_id, string $grup, $tarih = null, $departman = null, ?array $departmanlar = null): array
    {
        $satirlar = $this->sahaGunSinifla($firma_id, $tarih, $departman, $departmanlar)['satirlar'];
        $liste = [];
        foreach ($satirlar as $satir) {
            $uygun = $grup === 'gec_kalan' ? $satir['gec'] : $satir['grup'] === $grup;
            if ($uygun) {
                $liste[] = $satir;
            }
        }
        return $liste;
    }

    private function sahaGunSinifla($firma_id, $tarih, $departman, ?array $departmanlar): array
    {
        $gun = $tarih ?: date('Y-m-d');
        $bugunMu = $gun === date('Y-m-d');
        $now = new \DateTime();

        $deptMesaileri = [];
        try {
            $json = (new SettingsModel())->getSettings('personel_takip_departman_mesaileri');
            $deptMesaileri = $json ? (json_decode($json, true) ?: []) : [];
        } catch (\Throwable $e) {
            error_log('PersonelHareketleriModel::sahaGunSinifla mesai ayari okunamadi: ' . $e->getMessage());
        }

        $durumAnahtari = (int) $firma_id . '|' . $gun . '|' . (string) $departman;
        $personeller = $this->sahaGunPersonelDurumlari[$durumAnahtari] ??= $this->getTumPersonelDurumu($firma_id, $gun, $departman);
        if (!empty($departmanlar)) {
            $personeller = array_values(array_filter($personeller, static function ($p) use ($departmanlar) {
                return in_array(trim((string) ($p->departman ?? '')), $departmanlar, true);
            }));
        }

        $izinliler = [];
        $stmtIzin = $this->db->prepare("SELECT pi.personel_id FROM personel_izinleri pi LEFT JOIN tanimlamalar t ON t.id = pi.izin_tipi_id WHERE pi.baslangic_tarihi <= :gun AND pi.bitis_tarihi >= :gun2 AND pi.onay_durumu = 'Onaylandı' AND pi.silinme_tarihi IS NULL AND (t.kisa_kod IS NULL OR (t.kisa_kod NOT IN ('X', 'x') AND (t.normal_mesai_sayilir IS NULL OR t.normal_mesai_sayilir = 0)))");
        $stmtIzin->execute([':gun' => $gun, ':gun2' => $gun]);
        while ($row = $stmtIzin->fetch(PDO::FETCH_ASSOC)) {
            $izinliler[] = $row['personel_id'];
        }

        $ozet = ['gorevde' => 0, 'tamamladi' => 0, 'baslamadi' => 0, 'izinli' => 0, 'molada' => 0, 'gec_kalan' => 0, 'toplam' => count($personeller)];
        $satirlar = [];

        foreach ($personeller as $p) {
            $isIzinli = in_array($p->personel_id, $izinliler) || $p->durum === 'molada';
            $limitSaat = (!empty($p->departman) && isset($deptMesaileri[$p->departman])) ? $deptMesaileri[$p->departman] : '08:30';
            try {
                $limitTime = new \DateTime($gun . ' ' . $limitSaat);
            } catch (\Exception $e) {
                $limitSaat = '08:30';
                $limitTime = new \DateTime($gun . ' 08:30');
            }

            $gec = false;
            if ($p->durum === 'aktif') {
                $grup = 'gorevde';
                $ozet['gorevde']++;
                if (!$isIzinli && !empty($p->son_baslama) && $p->son_baslama !== '0000-00-00 00:00:00') {
                    try {
                        $baslama = new \DateTime($p->son_baslama);
                        $gec = $baslama->format('Y-m-d') === $gun && $baslama->format('H:i') > $limitSaat;
                    } catch (\Exception $e) {
                        $gec = false;
                    }
                }
            } elseif ($p->durum === 'bitti') {
                $grup = 'tamamladi';
                $ozet['tamamladi']++;
            } elseif ($p->durum === 'izinli') {
                $grup = 'izinli';
                $ozet['izinli']++;
            } elseif ($p->durum === 'molada') {
                $grup = 'izinli';
                $ozet['molada']++;
            } elseif (in_array($p->personel_id, $izinliler)) {
                $grup = 'izinli';
                $ozet['izinli']++;
            } else {
                $grup = 'baslamadi';
                $ozet['baslamadi']++;
                $gec = $bugunMu && !$isIzinli && $now > $limitTime;
            }

            if ($gec) {
                $ozet['gec_kalan']++;
            }
            $satirlar[] = ['p' => $p, 'grup' => $grup, 'gec' => $gec, 'limit_saat' => $limitSaat];
        }

        return ['ozet' => $ozet, 'satirlar' => $satirlar];
    }

    /**
     * Belirli bir tarihteki geç kalan personel sayısını getirir
     * @param int|null $firma_id
     * @param string|null $tarih
     * @param string $limit_saat
     * @return int
     */
    public function getGecKalanlarCount($firma_id = null, $tarih = null, $limit_saat = '08:30')
    {
        return (int) ($this->getSahaGunOzeti($firma_id, $tarih)['gec_kalan'] ?? 0);
    }
}
