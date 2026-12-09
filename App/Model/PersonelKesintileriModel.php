<?php

namespace App\Model;

use App\Model\Model;
use PDO;

class PersonelKesintileriModel extends Model
{
    protected $table = 'personel_kesintileri';
    protected $primaryKey = 'id';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    public function getPersonelKesintileri($personel_id, $filters = [])
    {
        // Ana kesintileri (bağımsız tek seferlik kayıtlar ve sürekli/taksitli ana tanımları) getirir.
        // Otomatik oluşturulan alt taksit/sürekli kayıtlarını (ana_kesinti_id IS NOT NULL) gizleyerek mükerrer görünümü engeller.
        $actualOnly = $filters['actual_only'] ?? false;
        
        $where = "pk.personel_id = ? AND pk.silinme_tarihi IS NULL";
        if ($actualOnly) {
            // Sadece gerçek tutarları (tek seferlik kayıtlar, ister manuel ister otomatik oluşturulmuş) getir
            $where .= " AND pk.tekrar_tipi = 'tek_sefer'";
        } else {
            // UI görünümü: Ana tanımları getir, otomatik alt kayıtları gizle
            $where .= " AND pk.ana_kesinti_id IS NULL";
        }
        
        $params = [$personel_id];
        $mode = $filters['filter_kesinti_mode'] ?? 'donem';

        if ($mode === 'tarih') {
            if (!empty($filters['filter_kesinti_baslangic'])) {
                $baslangic = $filters['filter_kesinti_baslangic'];
                if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $baslangic)) {
                    $baslangic = \DateTime::createFromFormat('d.m.Y', $baslangic)->format('Y-m-d');
                }
                $where .= " AND pk.tarih >= ?";
                $params[] = $baslangic;
            }
            if (!empty($filters['filter_kesinti_bitis'])) {
                $bitis = $filters['filter_kesinti_bitis'];
                if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $bitis)) {
                    $bitis = \DateTime::createFromFormat('d.m.Y', $bitis)->format('Y-m-d');
                }
                $where .= " AND pk.tarih <= ?";
                $params[] = $bitis;
            }
        } elseif ($mode === 'donem') {
            if (!empty($filters['filter_kesinti_donem'])) {
                $donem_id = $filters['filter_kesinti_donem'];
                
                if ($actualOnly) {
                    // Sadece o döneme ait kayıtları getir
                    $where .= " AND pk.donem_id = ?";
                    $params[] = $donem_id;
                } else {
                    // Dönem tarihlerini al
                    $donemQuery = $this->db->prepare("SELECT baslangic_tarihi, bitis_tarihi FROM bordro_donemi WHERE id = ?");
                    $donemQuery->execute([$donem_id]);
                    $donemInfo = $donemQuery->fetch(PDO::FETCH_OBJ);
                    $donemBas = $donemInfo->baslangic_tarihi ?? '2000-01-01';
                    $donemBit = $donemInfo->bitis_tarihi ?? '2099-12-31';

                    $where .= " AND (
                        (pk.tekrar_tipi = 'tek_sefer' AND pk.donem_id = ?) 
                        OR 
                        ((pk.tekrar_tipi = 'surekli' OR pk.tekrar_tipi = 'taksitli') AND EXISTS (
                            SELECT 1 FROM bordro_donemi bd_target
                            LEFT JOIN bordro_donemi bd_start ON bd_start.id = pk.donem_id
                            WHERE bd_target.id = ? 
                            AND (
                                -- Sürekli için: başlangıç-bitiş kontrolü (Dönem bitmeden başlamış olmalı)
                                (pk.tekrar_tipi = 'surekli' AND pk.baslangic_donemi <= ? AND (pk.bitis_donemi IS NULL OR pk.bitis_donemi >= ?))
                                OR
                                -- Taksitli için: başlangıç dönemi ve taksit sayısı kontrolü
                                (pk.tekrar_tipi = 'taksitli' AND bd_start.baslangic_tarihi IS NOT NULL AND bd_target.baslangic_tarihi >= bd_start.baslangic_tarihi AND bd_target.baslangic_tarihi < DATE_ADD(bd_start.baslangic_tarihi, INTERVAL pk.taksit_sayisi MONTH))
                            )
                        ))
                    )";
                    $params[] = $donem_id;
                    $params[] = $donem_id;
                    $params[] = $donemBit;
                    $params[] = $donemBas;
                }
            }
        } elseif ($mode === 'ay_yil') {
            if (!empty($filters['filter_kesinti_ay_yil'])) {
                $where .= " AND DATE_FORMAT(pk.tarih, '%Y-%m') = ?";
                $params[] = $filters['filter_kesinti_ay_yil'];
            }
        } elseif ($mode === 'yil') {
            if (!empty($filters['filter_kesinti_yil'])) {
                $where .= " AND YEAR(COALESCE(pk.tarih, pk.olusturma_tarihi)) = ?";
                $params[] = $filters['filter_kesinti_yil'];
            }
        }

        $sql = $this->db->prepare("
            SELECT pk.*, pi.dosya_no, pi.icra_dairesi, bp.etiket as parametre_adi, bp.kod as parametre_kodu, bd.donem_adi, bd.kapali_mi,
                                     bp.hesaplama_tipi AS param_hesaplama_tipi,
                                     COALESCE(pk.durum, 'beklemede') as durum,
                                     COALESCE(ky.adi_soyadi, ky.user_name) as kayit_yapan_ad_soyad
            FROM {$this->table} pk
            LEFT JOIN personel_icralari pi ON pk.icra_id = pi.id
            LEFT JOIN bordro_parametreleri bp ON pk.parametre_id = bp.id
            LEFT JOIN bordro_donemi bd ON pk.donem_id = bd.id
            LEFT JOIN users ky ON pk.kayit_yapan = ky.id
            WHERE {$where}
            ORDER BY pk.tekrar_tipi DESC, pk.baslangic_donemi DESC, pk.donem_id DESC, pk.olusturma_tarihi DESC
        ");
        $sql->execute($params);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Personelin aktif sürekli kesintilerini getirir
     * @param int $personel_id
     * @param string $donem YYYY-MM formatında dönem (dönem başlangıç tarihi olarak kullanılır)
     * @return array
     */
    public function getAktifSurekliKesintiler($personel_id, $donem)
    {
        // Dönemden tarihleri oluştur (ayın başı ve sonu)
        $donemBas = $donem . '-01';
        $donemBit = date('Y-m-t', strtotime($donemBas));

        $sql = $this->db->prepare("
            SELECT pk.*, bp.etiket as parametre_adi, bp.kod as parametre_kodu, bp.hesaplama_tipi as param_hesaplama_tipi,
                   bd.baslangic_tarihi as start_donem_date
            FROM {$this->table} pk
            LEFT JOIN bordro_parametreleri bp ON pk.parametre_id = bp.id
            LEFT JOIN bordro_donemi bd ON pk.donem_id = bd.id
            WHERE pk.personel_id = ? 
              AND pk.aktif = 1
              AND pk.silinme_tarihi IS NULL
              AND pk.ana_kesinti_id IS NULL
              AND (
                (pk.tekrar_tipi = 'surekli' AND pk.baslangic_donemi <= ? AND (pk.bitis_donemi IS NULL OR pk.bitis_donemi >= ?))
                OR
                (pk.tekrar_tipi = 'taksitli' AND bd.baslangic_tarihi IS NOT NULL AND ? >= bd.baslangic_tarihi AND ? < DATE_ADD(bd.baslangic_tarihi, INTERVAL pk.taksit_sayisi MONTH))
              )
            ORDER BY pk.olusturma_tarihi ASC
        ");
        $sql->execute([$personel_id, $donemBit, $donemBas, $donemBas, $donemBas]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Dönem için sürekli kesintiden otomatik oluşturulan kayıt var mı kontrol eder
     */
    public function donemdeKaynakKayitVarMi($ana_kesinti_id, $donem_id)
    {
        $sql = $this->db->prepare("
            SELECT COUNT(*) as adet 
            FROM {$this->table} 
            WHERE ana_kesinti_id = ? AND donem_id = ? AND silinme_tarihi IS NULL
        ");
        $sql->execute([$ana_kesinti_id, $donem_id]);
        return $sql->fetch(PDO::FETCH_OBJ)->adet > 0;
    }

    /**
     * Sürekli kesintiden dönem için otomatik kesinti oluşturur
     * @param object $surekliKesinti Sürekli kesinti kaydı
     * @param int $donem_id Dönem ID
     * @param float $tutar Hesaplanan tutar (oran bazlı ise hesaplanmış tutar)
     * @return int|string|bool Eklenen kayıt ID'si veya false
     */
    public function olusturDonemKesintisi($surekliKesinti, $donem_id, $tutar)
    {
        // Bu dönem için zaten kayıt var mı kontrol et
        if ($this->donemdeKaynakKayitVarMi($surekliKesinti->id, $donem_id)) {
            return false; // Zaten mevcut
        }

        $data = [
            'personel_id' => $surekliKesinti->personel_id,
            'donem_id' => $donem_id,
            'tur' => $surekliKesinti->tur,
            'tekrar_tipi' => 'tek_sefer', // Oluşturulan kayıt tek seferlik olarak işaretlenir
            'hesaplama_tipi' => $surekliKesinti->hesaplama_tipi,
            'tutar' => $tutar,
            'oran' => $surekliKesinti->oran,
            'aciklama' => $surekliKesinti->aciklama . ' (Otomatik)',
            'parametre_id' => $surekliKesinti->parametre_id,
            'icra_id' => $surekliKesinti->icra_id,
            'tarih' => $surekliKesinti->tarih,
            'banka_matrahina_ekle' => intval($surekliKesinti->banka_matrahina_ekle ?? 1),
            'ana_kesinti_id' => $surekliKesinti->id, // Ana kayıt referansı
            'aktif' => 1
        ];

        return $this->saveWithAttr($data);
    }

    /**
     * Sürekli kesintiyi pasife alır (sonlandırır)
     */
    public function sonlandirSurekliKesinti($id, $bitis_donemi = null)
    {
        $bitis = $bitis_donemi ?? date('Y-m');
        $sql = $this->db->prepare("
            UPDATE {$this->table} 
            SET bitis_donemi = ?, aktif = 0, updated_at = NOW()
            WHERE id = ? AND tekrar_tipi = 'surekli'
        ");
        return $sql->execute([$bitis, $id]);
    }

    /**
     * Kesinti detayını getirir
     */
    public function getKesinti($id)
    {
        $sql = $this->db->prepare("
            SELECT pk.*, pi.dosya_no, pi.icra_dairesi, bp.etiket as parametre_adi, bp.kod as parametre_kodu
            FROM {$this->table} pk
            LEFT JOIN personel_icralari pi ON pk.icra_id = pi.id
            LEFT JOIN bordro_parametreleri bp ON pk.parametre_id = bp.id
            WHERE pk.id = ?
        ");
        $sql->execute([$id]);
        return $sql->fetch(PDO::FETCH_OBJ);
    }

    /**
     * Kesinti günceller
     */
    public function updateKesinti($id, $data)
    {
        // Mevcut durumu kontrol et
        $mevcut = $this->getKesinti($id);
        if (!$mevcut) {
            throw new \Exception('Kesinti bulunamadı.');
        }

        // Eğer mevcut durum 'onaylandi' ve yeni durum 'beklemede' ise engelle
        if (
            isset($mevcut->durum) && $mevcut->durum === 'onaylandi' &&
            isset($data['durum']) && $data['durum'] === 'beklemede'
        ) {
            throw new \Exception('Onaylanmış bir kesinti tekrar beklemede durumuna alınamaz.');
        }

        $sets = [];
        $params = [];

        foreach ($data as $key => $value) {
            $sets[] = "{$key} = ?";
            $params[] = $value;
        }

        $sets[] = "updated_at = NOW()";
        $params[] = $id;

        $sql = $this->db->prepare("
            UPDATE {$this->table} 
            SET " . implode(', ', $sets) . "
            WHERE id = ?
        ");
        return $sql->execute($params);
    }

    /**
     * Ana kesintiden oluşturulan tüm dönem kayıtlarını getirir
     */
    public function getDonemKayitlari($ana_kesinti_id)
    {
        $sql = $this->db->prepare("
            SELECT pk.*, bd.donem_adi
            FROM {$this->table} pk
            LEFT JOIN bordro_donemi bd ON pk.donem_id = bd.id
            WHERE pk.ana_kesinti_id = ? AND pk.silinme_tarihi IS NULL
            ORDER BY pk.donem_id DESC
        ");
        $sql->execute([$ana_kesinti_id]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Raporlama için döneme ait kesintileri getirir
     */
    public function getDonemKesintileriRaporu($donem_id, $tur = null)
    {
        $params = [$donem_id];
        $turCondition = "";

        if (!empty($tur)) {
            $turCondition = " AND pk.tur = ? ";
            $params[] = $tur;
        }

        $sql = $this->db->prepare("
            SELECT pk.*, p.adi_soyadi, p.tc_kimlik_no, p.departman,
                   pi.dosya_no, pi.icra_dairesi, pi.iban, pi.hesap_bilgileri, bp.etiket as parametre_adi
            FROM {$this->table} pk
            INNER JOIN personel p ON pk.personel_id = p.id
            LEFT JOIN personel_icralari pi ON pk.icra_id = pi.id
            LEFT JOIN bordro_parametreleri bp ON pk.parametre_id = bp.id
            WHERE pk.donem_id = ? 
              AND pk.silinme_tarihi IS NULL
              $turCondition
            ORDER BY p.adi_soyadi ASC, pk.tutar DESC
        ");

        $sql->execute($params);
        $results = $sql->fetchAll(PDO::FETCH_OBJ);
        $pm = new PersonelModel();
        return array_map(fn($r) => $pm->decryptFields($r), $results);
    }

    /**
     * Bozuk/hasarlı aparat iadesi için personele Malzeme Zarar - Ziyan kesintisi ekler.
     */
    public function ekleAparatCezasi(array $veri): bool
    {
        $paramStmt = $this->db->prepare("SELECT id, kod FROM bordro_parametreleri
            WHERE kategori = 'kesinti' AND (kod = 'Malzeme Zarar - Ziyan' OR kod = 'ceza')
            ORDER BY CASE WHEN kod = 'Malzeme Zarar - Ziyan' THEN 0 ELSE 1 END, id ASC
            LIMIT 1");
        $paramStmt->execute();
        $param = $paramStmt->fetch(PDO::FETCH_ASSOC);
        $paramId = $param ? (int) $param['id'] : null;
        $turAdi = $param ? (string) $param['kod'] : 'Malzeme Zarar - Ziyan';

        $donemStmt = $this->db->prepare("SELECT id FROM bordro_donemi
            WHERE baslangic_tarihi <= CURDATE() AND bitis_tarihi >= CURDATE()
            ORDER BY id DESC LIMIT 1");
        $donemStmt->execute();
        $donemId = $donemStmt->fetchColumn();
        if (!$donemId) {
            $sonDonemStmt = $this->db->prepare("SELECT id FROM bordro_donemi ORDER BY bitis_tarihi DESC, id DESC LIMIT 1");
            $sonDonemStmt->execute();
            $donemId = $sonDonemStmt->fetchColumn() ?: null;
        }

        $stmt = $this->db->prepare("INSERT INTO {$this->table}
            (personel_id, donem_id, tur, tekrar_tipi, hesaplama_tipi, banka_matrahina_ekle,
             parametre_id, aparat_hareket_grup_id, aktif, durum, odeme_durumu, tutar, aciklama,
             kayit_yapan, tarih, onaylayan_id, onay_tarihi)
            VALUES (?, ?, ?, 'tek_sefer', 'sabit', 1, ?, ?, 1, 'onaylandi', 'odenmedi', ?, ?, ?, ?, ?, NOW())");

        return $stmt->execute([
            (int) $veri['personel_id'],
            $donemId ? (int) $donemId : null,
            $turAdi,
            $paramId,
            (int) $veri['aparat_hareket_grup_id'],
            round((float) $veri['tutar'], 2),
            (string) ($veri['aciklama'] ?? ''),
            !empty($veri['kayit_yapan']) ? (int) $veri['kayit_yapan'] : null,
            date('Y-m-d'),
            !empty($veri['kayit_yapan']) ? (int) $veri['kayit_yapan'] : null,
        ]);
    }

    /**
     * Aparat hareketi geri alındığında ilgili bozuk aparat ceza kesintilerini pasife alır.
     */
    public function iptalByAparatGrup(int $grupId): bool
    {
        if ($grupId <= 0) {
            return false;
        }
        $stmt = $this->db->prepare("UPDATE {$this->table}
            SET silinme_tarihi = NOW(), aktif = 0, updated_at = NOW()
            WHERE aparat_hareket_grup_id = ? AND silinme_tarihi IS NULL");
        return $stmt->execute([$grupId]);
    }
}
