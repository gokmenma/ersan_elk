<?php
namespace App\Model;

use App\Model\Model;
use App\Helper\Security;
use App\Helper\Helper;
use PDO;

class TanimlamalarModel extends Model
{
    protected $table = 'tanimlamalar';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    /**
     * Belirli bir gruba ait tanımlamaları getirir
     * @param string $grup Grup adı (departman, is_turu, izin_turu, ekip_kodu, vb.)
     * @return array Tanımlamalar listesi
     */
    public function getByGrup($grup)
    {
        $sql = "SELECT * FROM {$this->table} WHERE grup = ? AND firma_id = ? AND silinme_tarihi IS NULL ORDER BY tur_adi ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$grup, $_SESSION['firma_id']]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }


    public function getGelirGiderTurleriSelect($type = null)
    {
        $where = "silinme_tarihi IS NULL";
        $params = [];
        
        if (!empty($type)) {
            $where .= " AND type = ?";
            $params[] = $type;
        }

        // Kategori isimleri gelir_gider tablosunda direkt varchar olarak tutuluyormuş 
        // o yüzden tanimlamalar yerine gelir_gider tablosundan distinct olarak çekmeliyiz.
        $sql = $this->db->prepare("SELECT DISTINCT kategori as tur_adi, kategori as id FROM gelir_gider WHERE $where ORDER BY kategori ASC");
        $sql->execute($params);
        $result = $sql->fetchAll(PDO::FETCH_OBJ);

        $select = "<option value='0' disabled >Seçiniz</option>";

        foreach ($result as $item) {
            $select .= '<option value="' . $item->id . '">' . $item->tur_adi . '</option>';
        }

        return $select;
    }


    //ekleme yapıldıktan sonra eklenen kaydın bilgileri tabloya eklemek için
    public function getTableRow($id)
    {
        $data = $this->find($id);
        $enc_id = Security::encrypt($data->id);


        return '<tr id="row_' . $data->id . '"> 
            <td class="text-center">' . $data->id . '</td>
            <td class="text-center" style="width:8%">' . Helper::getBadge($data->type) . '</td>
            <td>' . $data->tur_adi . '</td>
            <td>' . $data->aciklama . '</td>
            <td>' . $data->kayit_tarihi . '</td>
            <td class="text-center" style="width:5%">
                <div class="flex-shrink-0">
                    <div class="dropdown align-self-start">
                        <a class="dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                             <i class="bx bx-dots-vertical-rounded font-size-24 text-dark"></i>
                        </a>
                        <div class="dropdown-menu">
                            <a class="dropdown-item duzenle" href="#" data-id="' . $enc_id . '">
                                <span class="mdi mdi-account-edit" style="font-size: 18px;"></span> Düzenle
                            </a>
                            <a class="dropdown-item sil" href="#" data-id="' . $enc_id . '">
                                <span class="mdi mdi-delete" style="font-size: 18px;"></span> Sil
                            </a>
                        </div>
                    </div>
                </div>
            </td>
        </tr>';
    }

    // Ekip Kodu için tablo satırı
    public function getEkipKoduTableRow($id)
    {
        $sql = "SELECT t.*, 
                (SELECT COUNT(DISTINCT p.id) FROM personel p 
                 WHERE p.firma_id = t.firma_id AND p.aktif_mi IN (1, 2) 
                 AND (EXISTS (SELECT 1 FROM personel_ekip_gecmisi peg 
                              WHERE peg.personel_id = p.id AND peg.ekip_kodu_id = t.id 
                              AND (peg.baslangic_tarihi IS NULL OR peg.baslangic_tarihi = '' OR DATE(peg.baslangic_tarihi) <= CURDATE())
                              AND (peg.bitis_tarihi IS NULL OR peg.bitis_tarihi = '' OR peg.bitis_tarihi = '0000-00-00' OR DATE(peg.bitis_tarihi) >= CURDATE()))
                      OR (p.ekip_no = t.id AND NOT EXISTS (SELECT 1 FROM personel_ekip_gecmisi peg2 WHERE peg2.personel_id = p.id)))) as kullanim_sayisi,
                (SELECT GROUP_CONCAT(DISTINCT p.adi_soyadi SEPARATOR ', ') FROM personel p 
                 WHERE p.firma_id = t.firma_id AND p.aktif_mi IN (1, 2) 
                 AND (EXISTS (SELECT 1 FROM personel_ekip_gecmisi peg 
                              WHERE peg.personel_id = p.id AND peg.ekip_kodu_id = t.id 
                              AND (peg.baslangic_tarihi IS NULL OR peg.baslangic_tarihi = '' OR DATE(peg.baslangic_tarihi) <= CURDATE())
                              AND (peg.bitis_tarihi IS NULL OR peg.bitis_tarihi = '' OR peg.bitis_tarihi = '0000-00-00' OR DATE(peg.bitis_tarihi) >= CURDATE()))
                      OR (p.ekip_no = t.id AND NOT EXISTS (SELECT 1 FROM personel_ekip_gecmisi peg2 WHERE peg2.personel_id = p.id)))) as personel_isimleri
                FROM $this->table t 
                WHERE t.id = ? AND t.firma_id = ?";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id, $_SESSION['firma_id']]);
        $data = $stmt->fetch(PDO::FETCH_OBJ);

        $enc_id = Security::encrypt($data->id);
        $durum = $data->kullanim_sayisi > 0 ? '<span class="badge bg-danger">Dolu</span>' : '<span class="badge bg-success">Boşta</span>';
        if (isset($data->birden_fazla_personel_kullanabilir) && $data->birden_fazla_personel_kullanabilir == 1) {
            $durum .= ' <span class="badge bg-info">Çoklu</span>';
        }
        $personel = !empty($data->personel_isimleri) ? '<br><small class="text-muted">' . $data->personel_isimleri . '</small>' : '';

        return '<tr id="row_' . $data->id . '">
            <td class="text-center">' . $data->id . '</td>
            <td class="text-center">' . $data->ekip_bolge . '</td>
            <td class="text-center">' . $data->tur_adi . '</td>
            <td class="text-center">' . $data->aciklama . '</td>
            <td class="text-center">' . $durum . $personel . '</td>
            <td class="text-center" style="width:5%">
                <div class="flex-shrink-0">
                    <div class="dropdown align-self-start">
                        <a class="dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                             <i class="bx bx-dots-vertical-rounded font-size-24 text-dark"></i>
                        </a>
                        <div class="dropdown-menu">
                            <a class="dropdown-item duzenle" href="#" data-id="' . $enc_id . '">
                                <span class="mdi mdi-account-edit" style="font-size: 18px;"></span> Düzenle
                            </a>
                            <a class="dropdown-item sil" href="#" data-id="' . $enc_id . '">
                                <span class="mdi mdi-delete" style="font-size: 18px;"></span> Sil
                            </a>
                        </div>
                    </div>
                </div>
            </td>
        </tr>';
    }

    // Defter Kodu için tablo satırı
    public function getDefterKoduTableRow($id)
    {
        $data = $this->find($id);
        $enc_id = Security::encrypt($data->id);

        $baslangic_tarihi = $data->baslangic_tarihi ? date('d.m.Y', strtotime($data->baslangic_tarihi)) : '';
        $bitis_tarihi = $data->bitis_tarihi ? date('d.m.Y', strtotime($data->bitis_tarihi)) : '';

        return '<tr id="row_' . $data->id . '">
            <td class="text-center">' . $data->id . '</td>
            <td class="text-center">' . $data->tur_adi . '</td>
            <td class="text-center">' . $data->defter_bolge . '</td>
            <td class="text-center">' . $data->defter_mahalle . '</td>
            <td class="text-center">' . $data->defter_abone_sayisi . '</td>
            <td class="text-center">' . ($data->defter_api_abone_sayisi ?? '-') . '</td>
            <td class="text-center">' . $baslangic_tarihi . '</td>
            <td class="text-center">' . $bitis_tarihi . '</td>
            <td class="text-center">' . $data->aciklama . '</td>
            <td class="text-center" style="width:5%">
                <div class="flex-shrink-0">
                    <div class="dropdown align-self-start">
                        <a class="dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                             <i class="bx bx-dots-vertical-rounded font-size-24 text-dark"></i>
                        </a>
                        <div class="dropdown-menu">
                            <a class="dropdown-item duzenle" href="#" data-id="' . $enc_id . '">
                                <span class="mdi mdi-account-edit" style="font-size: 18px;"></span> Düzenle
                            </a>
                            <a class="dropdown-item sil" href="#" data-id="' . $enc_id . '">
                                <span class="mdi mdi-delete" style="font-size: 18px;"></span> Sil
                            </a>
                        </div>
                    </div>
                </div>
            </td>
        </tr>';
    }

    public function getEkipKodlari()
    {
        $sql = $this->db->prepare("SELECT t.*,
                                   COUNT(DISTINCT a.personel_id) as kullanim_sayisi,
                                   GROUP_CONCAT(DISTINCT a.adi_soyadi SEPARATOR ', ') as personel_isimleri,
                                   TRIM(t.ekip_bolge) as ekip_bolge
                                   FROM $this->table t
                                   LEFT JOIN (
                                       SELECT peg.ekip_kodu_id as ekip_id, p.id as personel_id, p.adi_soyadi
                                       FROM personel p
                                       INNER JOIN personel_ekip_gecmisi peg ON peg.personel_id = p.id
                                       WHERE p.firma_id = ? AND p.aktif_mi IN (1, 2)
                                         AND (peg.baslangic_tarihi IS NULL OR peg.baslangic_tarihi = '' OR DATE(peg.baslangic_tarihi) <= CURDATE())
                                         AND (peg.bitis_tarihi IS NULL OR peg.bitis_tarihi = '' OR peg.bitis_tarihi = '0000-00-00' OR DATE(peg.bitis_tarihi) >= CURDATE())
                                       UNION
                                       SELECT p.ekip_no as ekip_id, p.id as personel_id, p.adi_soyadi
                                       FROM personel p
                                       WHERE p.firma_id = ? AND p.aktif_mi IN (1, 2) AND p.ekip_no IS NOT NULL
                                         AND NOT EXISTS (SELECT 1 FROM personel_ekip_gecmisi peg2 WHERE peg2.personel_id = p.id)
                                   ) a ON a.ekip_id = t.id
                                   WHERE t.grup = ? AND t.firma_id = ? AND t.silinme_tarihi IS NULL
                                   GROUP BY t.id
                                   ORDER BY t.id DESC");
        $sql->execute([$_SESSION['firma_id'], $_SESSION['firma_id'], 'ekip_kodu', $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Ekip kodunun personel tablosunda kullanılıp kullanılmadığını kontrol eder
     * @param int $id Ekip kodu ID'si
     * @return bool Boşta ise true, dolu ise false döner
     */
    public function getEkipKoduBosmu($id)
    {
        $sql = $this->db->prepare("SELECT COUNT(DISTINCT p.id) 
                                   FROM personel p 
                                   WHERE p.firma_id = ? AND p.aktif_mi IN (1, 2) 
                                     AND (EXISTS (SELECT 1 FROM personel_ekip_gecmisi peg 
                                                  WHERE peg.personel_id = p.id AND peg.ekip_kodu_id = ? 
                                                  AND (peg.baslangic_tarihi IS NULL OR peg.baslangic_tarihi = '' OR DATE(peg.baslangic_tarihi) <= CURDATE())
                                                  AND (peg.bitis_tarihi IS NULL OR peg.bitis_tarihi = '' OR peg.bitis_tarihi = '0000-00-00' OR DATE(peg.bitis_tarihi) >= CURDATE()))
                                          OR (p.ekip_no = ? AND NOT EXISTS (SELECT 1 FROM personel_ekip_gecmisi peg2 WHERE peg2.personel_id = p.id)))");
        $sql->execute([$_SESSION['firma_id'], $id, $id]);
        $count = $sql->fetchColumn();
        return $count > 0 ? false : true;
    }

    /**
     * Aktif personeli olmayan (müsait) ekip kodlarını getirir
     * @param string|null $includeEkipNo Dahil edilecek ekip kodu (güncelleme işlemlerinde mevcut personelin ekip kodunu göstermek için)
     * @return array Müsait ekip kodları listesi
     */
    public function getMusaitEkipKodlari($includeEkipNo = null)
    {
        $firma_id = $_SESSION['firma_id'];
        // Aktif veya Maaş Hesaplanmayan personelin direkt ekip_no'larını al (Sadece hiç geçmişi olmayanlar için)
        $personelSql = $this->db->prepare("SELECT DISTINCT ekip_no FROM personel 
                                           WHERE ekip_no IS NOT NULL AND ekip_no != 0 
                                           AND aktif_mi IN (1, 2) AND firma_id = ?
                                           AND NOT EXISTS (SELECT 1 FROM personel_ekip_gecmisi WHERE personel_id = personel.id)");
        $personelSql->execute([$firma_id]);
        $personelAktif = $personelSql->fetchAll(PDO::FETCH_COLUMN);

        // Aktif veya Maaş Hesaplanmayan personelin geçmişindeki aktif kayıtları al
        $gecmisSql = $this->db->prepare("SELECT DISTINCT peg.ekip_kodu_id 
                                         FROM personel_ekip_gecmisi peg
                                         JOIN personel p ON peg.personel_id = p.id
                                         WHERE peg.firma_id = ? AND p.aktif_mi IN (1, 2)
                                         AND (peg.baslangic_tarihi IS NULL OR peg.baslangic_tarihi = '' OR DATE(peg.baslangic_tarihi) <= CURDATE())
                                         AND (peg.bitis_tarihi IS NULL OR peg.bitis_tarihi = '' OR peg.bitis_tarihi = '0000-00-00' OR DATE(peg.bitis_tarihi) >= CURDATE())");
        $gecmisSql->execute([$firma_id]);
        $gecmisAktif = $gecmisSql->fetchAll(PDO::FETCH_COLUMN);

        $aktifEkipKodlariResult = array_unique(array_merge($personelAktif, $gecmisAktif));

        if ($includeEkipNo) {
            $aktifEkipKodlariResult = array_filter($aktifEkipKodlariResult, function ($kod) use ($includeEkipNo) {
                return (int) $kod != (int) $includeEkipNo;
            });
        }

        $sql = $this->db->prepare("SELECT * FROM $this->table WHERE grup = 'ekip_kodu' AND firma_id = ? AND silinme_tarihi IS NULL ORDER BY tur_adi ASC");
        $sql->execute([$firma_id]);
        $tumEkipKodlari = $sql->fetchAll(PDO::FETCH_OBJ);

        $musaitEkipKodlari = array_filter($tumEkipKodlari, function ($item) use ($aktifEkipKodlariResult) {
            return (isset($item->birden_fazla_personel_kullanabilir) && $item->birden_fazla_personel_kullanabilir == 1) || !in_array($item->id, $aktifEkipKodlariResult);
        });

        return array_values($musaitEkipKodlari);
    }


    /**
     * Ekip kodu varsa true döner
     */
    public function getEkipKoduVarmi($tur_adi, $id = 0)
    {
        $query = "SELECT * FROM $this->table WHERE tur_adi = ? and firma_id = ? and silinme_tarihi IS NULL";
        $params = [$tur_adi, $_SESSION['firma_id']];

        if ($id > 0) {
            $query .= " AND id != ?";
            $params[] = $id;
        }

        $query .= " ORDER BY id DESC";
        $sql = $this->db->prepare($query);
        $sql->execute($params);
        return $sql->fetch(PDO::FETCH_OBJ) ?: null;
    }

    public function getIsTurleri()
    {
        $sql = $this->db->prepare("
            SELECT
                t.*,
                COALESCE((
                    SELECT g.ucret
                    FROM is_turu_ucret_gecmisi g
                    WHERE g.firma_id = t.firma_id
                      AND g.is_turu_id = t.id
                      AND g.silinme_tarihi IS NULL
                      AND g.gecerlilik_baslangic <= CURDATE()
                      AND (g.gecerlilik_bitis IS NULL OR g.gecerlilik_bitis >= CURDATE())
                    ORDER BY g.gecerlilik_baslangic DESC, g.id DESC
                    LIMIT 1
                ), t.is_turu_ucret) AS is_turu_ucret,
                COALESCE((
                    SELECT g.aracli_ucret
                    FROM is_turu_ucret_gecmisi g
                    WHERE g.firma_id = t.firma_id
                      AND g.is_turu_id = t.id
                      AND g.silinme_tarihi IS NULL
                      AND g.gecerlilik_baslangic <= CURDATE()
                      AND (g.gecerlilik_bitis IS NULL OR g.gecerlilik_bitis >= CURDATE())
                    ORDER BY g.gecerlilik_baslangic DESC, g.id DESC
                    LIMIT 1
                ), t.aracli_personel_is_turu_ucret) AS aracli_personel_is_turu_ucret,
                COALESCE((
                    SELECT g.okuma_ucret
                    FROM is_turu_ucret_gecmisi g
                    WHERE g.firma_id = t.firma_id
                      AND g.is_turu_id = t.id
                      AND g.silinme_tarihi IS NULL
                      AND g.gecerlilik_baslangic <= CURDATE()
                      AND (g.gecerlilik_bitis IS NULL OR g.gecerlilik_bitis >= CURDATE())
                    ORDER BY g.gecerlilik_baslangic DESC, g.id DESC
                    LIMIT 1
                ), t.okuma_is_turu_ucret) AS okuma_is_turu_ucret
            FROM $this->table t
            WHERE t.grup = ? AND t.firma_id = ? AND t.silinme_tarihi IS NULL
            ORDER BY t.id DESC
        ");
        $sql->execute(['is_turu', $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * İş türü ücretini belirtilen tarih için getirir.
     * Öncelik yeni ücret geçmişi tablosudur, kayıt yoksa tanimlamalar tablosuna fallback yapılır.
     */
    public function getIsTuruUcretiByTarih($isTuruId, $tarih, $isAracli = false, $firmaId = null, $isOkuma = false, $personelId = null)
    {
        $isTuruId = intval($isTuruId);
        if ($isTuruId <= 0 || empty($tarih)) {
            return 0.0;
        }

        $firmaId = intval($firmaId ?: ($_SESSION['firma_id'] ?? 0));
        $personelId = intval($personelId);

        // 1. Öncelik: Personele özel tanımlanmış iş türü birim fiyatı var mı?
        if ($personelId > 0) {
            $persSql = $this->db->prepare("
                SELECT piu.ucret, piu.aracli_ucret
                FROM personel_is_turu_ucretleri piu
                WHERE piu.personel_id = ?
                AND (
                    piu.is_turu_id = ? 
                    OR piu.is_turu_id IN (
                        SELECT t2.id FROM tanimlamalar t2 
                        WHERE t2.is_emri_sonucu = (SELECT t1.is_emri_sonucu FROM tanimlamalar t1 WHERE t1.id = ?)
                        AND t2.silinme_tarihi IS NULL
                    )
                )
                AND piu.aktif = 1
                AND piu.silinme_tarihi IS NULL
                AND (piu.gecerlilik_baslangic IS NULL OR piu.gecerlilik_baslangic = '' OR piu.gecerlilik_baslangic = '0000-00-00' OR piu.gecerlilik_baslangic <= ?)
                AND (piu.gecerlilik_bitis IS NULL OR piu.gecerlilik_bitis = '' OR piu.gecerlilik_bitis = '0000-00-00' OR piu.gecerlilik_bitis >= ?)
                ORDER BY (piu.gecerlilik_baslangic IS NOT NULL AND piu.gecerlilik_baslangic != '0000-00-00') DESC, piu.gecerlilik_baslangic DESC, piu.id DESC
                LIMIT 1
            ");
            $persSql->execute([$personelId, $isTuruId, $isTuruId, $tarih, $tarih]);
            $persKayit = $persSql->fetch(PDO::FETCH_OBJ);
            if ($persKayit) {
                $normalUcret = floatval(Helper::formattedMoneyToNumber($persKayit->ucret ?? 0));
                $aracliUcret = floatval(Helper::formattedMoneyToNumber($persKayit->aracli_ucret ?? 0));
                if ($isAracli && $aracliUcret > 0) {
                    return $aracliUcret;
                }
                return $normalUcret;
            }
        }

        $sql = $this->db->prepare("
            SELECT ucret, aracli_ucret, okuma_ucret
            FROM is_turu_ucret_gecmisi
            WHERE is_turu_id = ?
            AND firma_id = ?
            AND silinme_tarihi IS NULL
            AND gecerlilik_baslangic <= ?
            AND (gecerlilik_bitis IS NULL OR gecerlilik_bitis >= ?)
            ORDER BY gecerlilik_baslangic DESC, id DESC
            LIMIT 1
        ");
        $sql->execute([$isTuruId, $firmaId, $tarih, $tarih]);
        $kayit = $sql->fetch(PDO::FETCH_OBJ);

        if ($kayit) {
            $normalUcret = floatval(Helper::formattedMoneyToNumber($kayit->ucret ?? 0));
            $aracliUcret = floatval(Helper::formattedMoneyToNumber($kayit->aracli_ucret ?? 0));
            $okumaUcret = floatval(Helper::formattedMoneyToNumber($kayit->okuma_ucret ?? 0));

            // Öncelik: Okuma > Araçlı > Normal
            if ($isOkuma && $okumaUcret > 0) {
                return $okumaUcret;
            }
            if ($isAracli && $aracliUcret > 0) {
                return $aracliUcret;
            }
            return $normalUcret;
        }

        // Geriye uyumluluk: yeni tabloda kayıt yoksa eski kolonlardan oku.
        $legacySql = $this->db->prepare("
            SELECT is_turu_ucret, aracli_personel_is_turu_ucret, okuma_is_turu_ucret
            FROM {$this->table}
            WHERE id = ? AND grup = 'is_turu' AND firma_id = ? AND silinme_tarihi IS NULL
            LIMIT 1
        ");
        $legacySql->execute([$isTuruId, $firmaId]);
        $legacy = $legacySql->fetch(PDO::FETCH_OBJ);

        if (!$legacy) {
            return 0.0;
        }

        $legacyNormal = floatval(Helper::formattedMoneyToNumber($legacy->is_turu_ucret ?? 0));
        $legacyAracli = floatval(Helper::formattedMoneyToNumber($legacy->aracli_personel_is_turu_ucret ?? 0));
        $legacyOkuma  = floatval(Helper::formattedMoneyToNumber($legacy->okuma_is_turu_ucret ?? 0));

        if ($isOkuma && $legacyOkuma > 0) {
            return $legacyOkuma;
        }
        if ($isAracli && $legacyAracli > 0) {
            return $legacyAracli;
        }

        return $legacyNormal;
    }

    public function getIzinTurleri()
    {
        $sql = $this->db->prepare("SELECT * FROM $this->table WHERE grup = ? AND firma_id = ? and silinme_tarihi IS NULL ORDER BY id DESC");
        $sql->execute(['izin_turu', $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    public function findIzinTuru(int $id, int $firma_id): ?object
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = ? AND grup = 'izin_turu' AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$id, $firma_id]);
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        return $row ?: null;
    }

    public function izinTuruSummary(int $firma_id): object
    {
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS toplam,
                COALESCE(SUM(ucretli_mi = 1), 0) AS ucretli,
                COALESCE(SUM(ucretli_mi = 0 OR ucretli_mi IS NULL), 0) AS ucretsiz,
                COALESCE(SUM(personel_gorebilir = 1), 0) AS personel_gorebilir,
                COALESCE(SUM(yetkili_onayina_tabi = 1), 0) AS onayli,
                COALESCE(SUM(normal_mesai_sayilir = 1), 0) AS mesai_sayilir
            FROM {$this->table}
            WHERE grup = 'izin_turu' AND firma_id = ? AND silinme_tarihi IS NULL
        ");
        $stmt->execute([$firma_id]);
        $s = $stmt->fetch(PDO::FETCH_OBJ);
        return (object) [
            'toplam' => (int) ($s->toplam ?? 0),
            'ucretli' => (int) ($s->ucretli ?? 0),
            'ucretsiz' => (int) ($s->ucretsiz ?? 0),
            'personel_gorebilir' => (int) ($s->personel_gorebilir ?? 0),
            'onayli' => (int) ($s->onayli ?? 0),
            'mesai_sayilir' => (int) ($s->mesai_sayilir ?? 0),
        ];
    }

    public function izinTuruAjaxList(array $params, int $firma_id): array
    {
        $draw = (int) ($params['draw'] ?? 0);
        $start = max(0, (int) ($params['start'] ?? 0));
        $length = (int) ($params['length'] ?? 25);
        $length = $length < 1 ? 25 : min($length, 500);
        $search = trim((string) ($params['search']['value'] ?? ''));
        $statusFilter = (string) ($params['status_filter'] ?? 'all');
        $columns = $params['columns'] ?? [];
        $orders = $params['order'] ?? [];

        $where = "grup = 'izin_turu' AND firma_id = :firma_id AND silinme_tarihi IS NULL";
        $bind = [':firma_id' => $firma_id];

        $statusMap = [
            'ucretli' => 'ucretli_mi = 1',
            'ucretsiz' => '(ucretli_mi = 0 OR ucretli_mi IS NULL)',
            'personel' => 'personel_gorebilir = 1',
            'onayli' => 'yetkili_onayina_tabi = 1',
        ];
        if (isset($statusMap[$statusFilter])) {
            $where .= ' AND ' . $statusMap[$statusFilter];
        }

        if ($search !== '') {
            $where .= ' AND (tur_adi LIKE :search OR kisa_kod LIKE :search OR aciklama LIKE :search)';
            $bind[':search'] = '%' . $search . '%';
        }

        $textCols = [1 => 'tur_adi', 2 => 'kisa_kod', 8 => 'aciklama'];
        $boolCols = [4 => 'ucretli_mi', 5 => 'normal_mesai_sayilir', 6 => 'personel_gorebilir', 7 => 'yetkili_onayina_tabi'];
        $yesLabels = ['ücretli', 'evet', '1'];
        $noLabels = ['ücretsiz', 'hayır', 'hayir', '0'];

        foreach ($columns as $i => $column) {
            $raw = trim((string) ($column['search']['value'] ?? ''));
            if ($raw === '') {
                continue;
            }
            $i = (int) $i;
            $mode = 'contains';
            $val = $raw;
            if (strpos($raw, ':') !== false) {
                [$mode, $val] = explode(':', $raw, 2);
            }

            if (isset($boolCols[$i])) {
                $field = $boolCols[$i];
                $parts = array_map(fn($p) => mb_strtolower(trim($p), 'UTF-8'), explode('|', $val));
                $hasYes = (bool) array_intersect($parts, $yesLabels);
                $hasNo = (bool) array_intersect($parts, $noLabels);
                if ($hasYes && !$hasNo) {
                    $where .= " AND {$field} = 1";
                } elseif ($hasNo && !$hasYes) {
                    $where .= " AND ({$field} = 0 OR {$field} IS NULL)";
                }
                continue;
            }

            if (isset($textCols[$i])) {
                $field = $textCols[$i];
                $p = ':col_' . $i;
                if ($mode === 'equals') {
                    $where .= " AND {$field} = {$p}";
                    $bind[$p] = $val;
                } elseif ($mode === 'multi') {
                    $items = array_values(array_filter(explode('|', $val), fn($v) => $v !== ''));
                    if ($items) {
                        $ph = [];
                        foreach ($items as $k => $item) {
                            $ph[] = $p . '_' . $k;
                            $bind[$p . '_' . $k] = $item;
                        }
                        $where .= " AND {$field} IN (" . implode(',', $ph) . ')';
                    }
                } elseif ($mode === 'startswith') {
                    $where .= " AND {$field} LIKE {$p}";
                    $bind[$p] = $val . '%';
                } elseif ($mode === 'endswith') {
                    $where .= " AND {$field} LIKE {$p}";
                    $bind[$p] = '%' . $val;
                } else {
                    $where .= " AND {$field} LIKE {$p}";
                    $bind[$p] = '%' . $val . '%';
                }
            }
        }

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE grup = 'izin_turu' AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$firma_id]);
        $recordsTotal = (int) $stmt->fetchColumn();

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE {$where}");
        $stmt->execute($bind);
        $recordsFiltered = (int) $stmt->fetchColumn();

        $orderMap = [
            1 => 'tur_adi', 2 => 'kisa_kod', 4 => 'ucretli_mi', 5 => 'normal_mesai_sayilir',
            6 => 'personel_gorebilir', 7 => 'yetkili_onayina_tabi', 8 => 'aciklama',
        ];
        $orderBy = 'id DESC';
        if (!empty($orders)) {
            $idx = (int) ($orders[0]['column'] ?? -1);
            $dir = strtoupper((string) ($orders[0]['dir'] ?? '')) === 'ASC' ? 'ASC' : 'DESC';
            if (isset($orderMap[$idx])) {
                $orderBy = "{$orderMap[$idx]} {$dir}, id DESC";
            }
        }

        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE {$where} ORDER BY {$orderBy} LIMIT {$start}, {$length}");
        $stmt->execute($bind);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $tw = [
            'blue' => ['#dbeafe', '#2563eb'], 'amber' => ['#fef3c7', '#d97706'], 'red' => ['#fee2e2', '#dc2626'],
            'pink' => ['#fce7f3', '#db2777'], 'gray' => ['#f3f4f6', '#4b5563'], 'green' => ['#dcfce7', '#16a34a'],
            'purple' => ['#f3e8ff', '#9333ea'],
        ];
        $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $badge = fn(bool $on, string $yesCls, string $yesTxt, string $noCls, string $noTxt) =>
            '<span class="badge ' . ($on ? $yesCls : $noCls) . ' border rounded-pill px-2 py-1 font-size-11 fw-semibold">' . ($on ? $yesTxt : $noTxt) . '</span>';

        $data = [];
        $sira = $start + 1;
        foreach ($rows as $row) {
            $encId = Security::encrypt($row->id);

            $bg = 'rgba(85, 110, 230, 0.1)';
            $fg = '#556ee6';
            foreach ($tw as $key => $colors) {
                if (strpos((string) $row->renk, $key) !== false) {
                    [$bg, $fg] = $colors;
                    break;
                }
            }
            $ikon = preg_match('/^[a-z0-9_]+$/', (string) $row->ikon) ? $row->ikon : 'event';

            $flags = '';
            if (!empty($row->resmi_tatil_calismasi)) {
                $flags .= '<span class="badge bg-warning-subtle text-warning border border-warning-subtle rounded-pill px-2 py-1 font-size-10 fw-semibold me-1">Resmi Tatil Çalışması</span>';
            }
            if (!empty($row->hafta_tatili_calismasi)) {
                $flags .= '<span class="badge bg-purple-subtle border rounded-pill px-2 py-1 font-size-10 fw-semibold" style="color:#9333ea;background:#f3e8ff;border-color:#e9d5ff !important;">Hafta Tatili Çalışması</span>';
            }

            $actions = '<div class="d-flex align-items-center justify-content-center gap-1 action-btn-group">'
                . '<button type="button" class="btn btn-sm btn-subtle-warning table-action-btn duzenle" data-id="' . $encId . '" title="Düzenle"><i class="bx bx-pencil"></i></button>'
                . '<button type="button" class="btn btn-sm btn-subtle-danger table-action-btn sil" data-id="' . $encId . '" data-name="' . $esc($row->tur_adi) . '" title="Sil"><i class="bx bx-trash"></i></button>'
                . '</div>';

            $data[] = [
                'sira' => '<div class="text-center font-size-12 fw-medium text-muted">' . $sira++ . '</div>',
                'tur_adi' => '<div class="d-flex flex-column"><span class="fw-bold text-dark font-size-13">' . $esc($row->tur_adi) . '</span>' . ($flags !== '' ? '<div class="mt-1">' . $flags . '</div>' : '') . '</div>',
                'kisa_kod' => '<div class="text-center"><span class="badge bg-light text-dark border font-size-12 px-2">' . $esc($row->kisa_kod) . '</span></div>',
                'gorunum' => '<div class="d-flex align-items-center justify-content-center gap-2"><div class="d-flex align-items-center justify-content-center rounded-3" style="background-color:' . $bg . ';color:' . $fg . ';width:36px;height:36px;"><span class="material-symbols-outlined" style="font-size:22px;">' . $ikon . '</span></div><small class="text-muted font-size-11">' . $esc($ikon) . '</small></div>',
                'ucretli_mi' => '<div class="text-center">' . $badge((int) $row->ucretli_mi === 1, 'bg-success-subtle text-success border-success-subtle', 'Ücretli', 'bg-danger-subtle text-danger border-danger-subtle', 'Ücretsiz') . '</div>',
                'normal_mesai_sayilir' => '<div class="text-center">' . $badge((int) $row->normal_mesai_sayilir === 1, 'bg-success-subtle text-success border-success-subtle', 'Evet', 'bg-secondary-subtle text-secondary border-secondary-subtle', 'Hayır') . '</div>',
                'personel_gorebilir' => '<div class="text-center">' . $badge((int) $row->personel_gorebilir === 1, 'bg-info-subtle text-info border-info-subtle', 'Evet', 'bg-secondary-subtle text-secondary border-secondary-subtle', 'Hayır') . '</div>',
                'yetkili_onayina_tabi' => '<div class="text-center">' . $badge((int) $row->yetkili_onayina_tabi === 1, 'bg-warning-subtle text-warning border-warning-subtle', 'Evet', 'bg-secondary-subtle text-secondary border-secondary-subtle', 'Hayır') . '</div>',
                'aciklama' => '<span class="text-muted font-size-12">' . $esc($row->aciklama) . '</span>',
                'actions' => $actions,
                'enc_id' => $encId,
            ];
        }

        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ];
    }

    public function unvanUcretSummary(int $firma_id): object
    {
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS toplam,
                COUNT(DISTINCT unvan_departman) AS departman,
                COALESCE(SUM(unvan_ucret > 0), 0) AS tanimli,
                COALESCE(SUM(unvan_ucret IS NULL OR unvan_ucret <= 0), 0) AS tanimsiz,
                COALESCE(AVG(CASE WHEN unvan_ucret > 0 THEN unvan_ucret END), 0) AS ortalama,
                COALESCE(MAX(unvan_ucret), 0) AS en_yuksek
            FROM {$this->table}
            WHERE grup = 'unvan_ucret' AND firma_id = ? AND silinme_tarihi IS NULL
        ");
        $stmt->execute([$firma_id]);
        $s = $stmt->fetch(PDO::FETCH_OBJ);
        return (object) [
            'toplam' => (int) ($s->toplam ?? 0),
            'departman' => (int) ($s->departman ?? 0),
            'tanimli' => (int) ($s->tanimli ?? 0),
            'tanimsiz' => (int) ($s->tanimsiz ?? 0),
            'ortalama' => (float) ($s->ortalama ?? 0),
            'en_yuksek' => (float) ($s->en_yuksek ?? 0),
        ];
    }

    public function unvanUcretAjaxList(array $params, int $firma_id): array
    {
        $draw = (int) ($params['draw'] ?? 0);
        $start = max(0, (int) ($params['start'] ?? 0));
        $length = (int) ($params['length'] ?? 25);
        $length = $length < 1 ? 25 : min($length, 500);
        $search = trim((string) ($params['search']['value'] ?? ''));
        $statusFilter = (string) ($params['status_filter'] ?? 'all');
        $columns = $params['columns'] ?? [];
        $orders = $params['order'] ?? [];

        $where = "grup = 'unvan_ucret' AND firma_id = :firma_id AND silinme_tarihi IS NULL";
        $bind = [':firma_id' => $firma_id];

        $statusMap = [
            'tanimli' => 'unvan_ucret > 0',
            'tanimsiz' => '(unvan_ucret IS NULL OR unvan_ucret <= 0)',
        ];
        if (isset($statusMap[$statusFilter])) {
            $where .= ' AND ' . $statusMap[$statusFilter];
        }

        if ($search !== '') {
            $where .= ' AND (unvan_departman LIKE :search OR tur_adi LIKE :search OR aciklama LIKE :search)';
            $bind[':search'] = '%' . $search . '%';
        }

        $textCols = [1 => 'unvan_departman', 2 => 'tur_adi', 4 => 'aciklama'];

        foreach ($columns as $i => $column) {
            $raw = trim((string) ($column['search']['value'] ?? ''));
            if ($raw === '') {
                continue;
            }
            $i = (int) $i;
            $mode = 'contains';
            $val = $raw;
            if (strpos($raw, ':') !== false) {
                [$mode, $val] = explode(':', $raw, 2);
            }

            if ($i === 3) {
                $num = Helper::formattedMoneyToNumber($val);
                if ($val !== '' && is_numeric($num)) {
                    $where .= ' AND unvan_ucret = :col_3';
                    $bind[':col_3'] = $num;
                }
                continue;
            }

            if (isset($textCols[$i])) {
                $field = $textCols[$i];
                $p = ':col_' . $i;
                if ($mode === 'equals') {
                    $where .= " AND {$field} = {$p}";
                    $bind[$p] = $val;
                } elseif ($mode === 'multi') {
                    $items = array_values(array_filter(explode('|', $val), fn($v) => $v !== ''));
                    if ($items) {
                        $ph = [];
                        foreach ($items as $k => $item) {
                            $ph[] = $p . '_' . $k;
                            $bind[$p . '_' . $k] = $item;
                        }
                        $where .= " AND {$field} IN (" . implode(',', $ph) . ')';
                    }
                } elseif ($mode === 'startswith') {
                    $where .= " AND {$field} LIKE {$p}";
                    $bind[$p] = $val . '%';
                } elseif ($mode === 'endswith') {
                    $where .= " AND {$field} LIKE {$p}";
                    $bind[$p] = '%' . $val;
                } else {
                    $where .= " AND {$field} LIKE {$p}";
                    $bind[$p] = '%' . $val . '%';
                }
            }
        }

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE grup = 'unvan_ucret' AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$firma_id]);
        $recordsTotal = (int) $stmt->fetchColumn();

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE {$where}");
        $stmt->execute($bind);
        $recordsFiltered = (int) $stmt->fetchColumn();

        $orderMap = [1 => 'unvan_departman', 2 => 'tur_adi', 3 => 'unvan_ucret', 4 => 'aciklama'];
        $orderBy = 'unvan_departman ASC, tur_adi ASC';
        if (!empty($orders)) {
            $idx = (int) ($orders[0]['column'] ?? -1);
            $dir = strtoupper((string) ($orders[0]['dir'] ?? '')) === 'DESC' ? 'DESC' : 'ASC';
            if (isset($orderMap[$idx])) {
                $orderBy = "{$orderMap[$idx]} {$dir}, id DESC";
            }
        }

        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE {$where} ORDER BY {$orderBy} LIMIT {$start}, {$length}");
        $stmt->execute($bind);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        $data = [];
        $sira = $start + 1;
        foreach ($rows as $row) {
            $encId = Security::encrypt($row->id);
            $ucret = (float) ($row->unvan_ucret ?? 0);

            $actions = '<div class="d-flex align-items-center justify-content-center gap-1 action-btn-group">'
                . '<button type="button" class="btn btn-sm btn-subtle-warning table-action-btn duzenle" data-id="' . $encId . '" title="Düzenle"><i class="bx bx-pencil"></i></button>'
                . '<button type="button" class="btn btn-sm btn-subtle-danger table-action-btn sil" data-id="' . $encId . '" data-name="' . $esc($row->tur_adi) . '" title="Sil"><i class="bx bx-trash"></i></button>'
                . '</div>';

            $data[] = [
                'sira' => '<div class="text-center"><span class="row-index-badge">' . $sira++ . '</span></div>',
                'departman' => '<span class="badge-group">' . $esc($row->unvan_departman ?: '---') . '</span>',
                'tur_adi' => '<span class="fw-medium text-dark font-size-13">' . $esc($row->tur_adi) . '</span>',
                'unvan_ucret' => '<div class="text-center text-nowrap">' . ($ucret > 0
                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">' . $esc(Helper::formattedMoney($ucret)) . '</span>'
                    : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Tanımsız</span>') . '</div>',
                'aciklama' => '<span class="text-secondary font-size-12">' . $esc($row->aciklama) . '</span>',
                'actions' => $actions,
                'enc_id' => $encId,
            ];
        }

        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ];
    }

    public function defterKoduSummary(int $firma_id): object
    {
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS toplam,
                COUNT(DISTINCT NULLIF(defter_bolge, '')) AS bolge,
                COALESCE(SUM(defter_abone_sayisi), 0) AS abone,
                COALESCE(SUM(defter_api_abone_sayisi), 0) AS api_abone,
                COALESCE(SUM(defter_api_abone_sayisi IS NOT NULL), 0) AS api_sorgulanan,
                COALESCE(SUM(CASE WHEN defter_api_abone_sayisi IS NOT NULL THEN defter_abone_sayisi - defter_api_abone_sayisi ELSE 0 END), 0) AS fark
            FROM {$this->table}
            WHERE grup = 'defter_kodu' AND firma_id = ? AND silinme_tarihi IS NULL
        ");
        $stmt->execute([$firma_id]);
        $s = $stmt->fetch(PDO::FETCH_OBJ);
        return (object) [
            'toplam' => (int) ($s->toplam ?? 0),
            'bolge' => (int) ($s->bolge ?? 0),
            'abone' => (int) ($s->abone ?? 0),
            'api_abone' => (int) ($s->api_abone ?? 0),
            'api_sorgulanan' => (int) ($s->api_sorgulanan ?? 0),
            'fark' => (int) ($s->fark ?? 0),
        ];
    }

    public function findDemirbasKategorisi(int $id, int $firma_id): ?object
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = ? AND grup = 'demirbas_kategorisi' AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$id, $firma_id]);
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        return $row ?: null;
    }

    public function demirbasKategoriSummary(int $firma_id): object
    {
        $stmt = $this->db->prepare("
            SELECT
                COUNT(*) AS toplam,
                COALESCE(SUM(x.adet > 0), 0) AS kullanimda,
                COALESCE(SUM(x.adet = 0), 0) AS bos,
                COALESCE(SUM(x.adet), 0) AS toplam_demirbas
            FROM (
                SELECT t.id, (
                    SELECT COUNT(*) FROM demirbas d
                    WHERE d.kategori_id = t.id AND d.firma_id = t.firma_id AND d.silinme_tarihi IS NULL
                ) AS adet
                FROM {$this->table} t
                WHERE t.grup = 'demirbas_kategorisi' AND t.firma_id = ? AND t.silinme_tarihi IS NULL
            ) x
        ");
        $stmt->execute([$firma_id]);
        $s = $stmt->fetch(PDO::FETCH_OBJ);
        return (object) [
            'toplam' => (int) ($s->toplam ?? 0),
            'kullanimda' => (int) ($s->kullanimda ?? 0),
            'bos' => (int) ($s->bos ?? 0),
            'toplam_demirbas' => (int) ($s->toplam_demirbas ?? 0),
        ];
    }

    public function demirbasKategoriAjaxList(array $params, int $firma_id): array
    {
        $draw = (int) ($params['draw'] ?? 0);
        $start = max(0, (int) ($params['start'] ?? 0));
        $length = (int) ($params['length'] ?? 25);
        $length = $length < 1 ? 25 : min($length, 500);
        $search = trim((string) ($params['search']['value'] ?? ''));
        $statusFilter = (string) ($params['status_filter'] ?? 'all');
        $columns = $params['columns'] ?? [];
        $orders = $params['order'] ?? [];

        $adetSql = "(SELECT COUNT(*) FROM demirbas d WHERE d.kategori_id = t.id AND d.firma_id = t.firma_id AND d.silinme_tarihi IS NULL)";
        $where = "t.grup = 'demirbas_kategorisi' AND t.firma_id = :firma_id AND t.silinme_tarihi IS NULL";
        $bind = [':firma_id' => $firma_id];

        if ($statusFilter === 'kullanimda') {
            $where .= " AND {$adetSql} > 0";
        } elseif ($statusFilter === 'bos') {
            $where .= " AND {$adetSql} = 0";
        }

        if ($search !== '') {
            $where .= ' AND (t.tur_adi LIKE :search OR t.aciklama LIKE :search)';
            $bind[':search'] = '%' . $search . '%';
        }

        $textCols = [1 => 't.tur_adi', 2 => 't.aciklama'];
        foreach ($columns as $i => $column) {
            $raw = trim((string) ($column['search']['value'] ?? ''));
            $i = (int) $i;
            if ($raw === '' || !isset($textCols[$i])) {
                continue;
            }
            $mode = 'contains';
            $val = $raw;
            if (strpos($raw, ':') !== false) {
                [$mode, $val] = explode(':', $raw, 2);
            }
            $field = $textCols[$i];
            $p = ':col_' . $i;
            if ($mode === 'equals') {
                $where .= " AND {$field} = {$p}";
                $bind[$p] = $val;
            } elseif ($mode === 'startswith') {
                $where .= " AND {$field} LIKE {$p}";
                $bind[$p] = $val . '%';
            } elseif ($mode === 'endswith') {
                $where .= " AND {$field} LIKE {$p}";
                $bind[$p] = '%' . $val;
            } else {
                $where .= " AND {$field} LIKE {$p}";
                $bind[$p] = '%' . $val . '%';
            }
        }

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} WHERE grup = 'demirbas_kategorisi' AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$firma_id]);
        $recordsTotal = (int) $stmt->fetchColumn();

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$this->table} t WHERE {$where}");
        $stmt->execute($bind);
        $recordsFiltered = (int) $stmt->fetchColumn();

        $orderMap = [1 => 't.tur_adi', 2 => 't.aciklama', 3 => 'adet', 4 => 't.id'];
        $orderBy = 't.tur_adi ASC';
        if (!empty($orders)) {
            $idx = (int) ($orders[0]['column'] ?? -1);
            $dir = strtoupper((string) ($orders[0]['dir'] ?? '')) === 'DESC' ? 'DESC' : 'ASC';
            if (isset($orderMap[$idx])) {
                $orderBy = "{$orderMap[$idx]} {$dir}, t.id DESC";
            }
        }

        $stmt = $this->db->prepare("SELECT t.*, {$adetSql} AS adet FROM {$this->table} t WHERE {$where} ORDER BY {$orderBy} LIMIT {$start}, {$length}");
        $stmt->execute($bind);
        $rows = $stmt->fetchAll(PDO::FETCH_OBJ);

        $esc = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $data = [];
        $sira = $start + 1;
        foreach ($rows as $row) {
            $encId = Security::encrypt($row->id);
            $adet = (int) $row->adet;
            $adetBadge = $adet > 0
                ? '<span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">' . $adet . ' Demirbaş</span>'
                : '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill px-2 py-1 font-size-11 fw-semibold">Kullanılmıyor</span>';

            $actions = '<div class="d-flex align-items-center justify-content-center gap-1 action-btn-group">'
                . '<button type="button" class="btn btn-sm btn-subtle-warning table-action-btn duzenle" data-id="' . $encId . '" title="Düzenle"><i class="bx bx-pencil"></i></button>'
                . '<button type="button" class="btn btn-sm btn-subtle-danger table-action-btn sil" data-id="' . $encId . '" data-name="' . $esc($row->tur_adi) . '" title="Sil"><i class="bx bx-trash"></i></button>'
                . '</div>';

            $data[] = [
                'sira' => '<div class="text-center font-size-12 fw-medium text-muted">' . $sira++ . '</div>',
                'tur_adi' => '<span class="fw-bold text-dark font-size-13">' . $esc($row->tur_adi) . '</span>',
                'aciklama' => '<span class="text-muted font-size-12">' . $esc($row->aciklama) . '</span>',
                'adet' => '<div class="text-center">' . $adetBadge . '</div>',
                'kayit_tarihi' => '<div class="text-center font-size-12">' . $esc($row->kayit_tarihi) . '</div>',
                'actions' => $actions,
                'enc_id' => $encId,
            ];
        }

        return [
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $data,
        ];
    }

    public function getDemirbasKategorileri()
    {
        $sql = $this->db->prepare("SELECT * FROM $this->table WHERE grup = ? AND firma_id = ? AND silinme_tarihi IS NULL ORDER BY id DESC");
        $sql->execute(['demirbas_kategorisi', $_SESSION['firma_id']]);
        return $sql->fetchAll(PDO::FETCH_OBJ);
    }

    //Tur adını getir
    public function getTurAdi($id)
    {
        $data = $this->find($id);
        return $data->tur_adi;
    }

    /**
     * Belirli bir sütun değerine göre kayıt bul
     * @param string $column Aranacak sütun adı
     * @param mixed $value Aranacak değer
     * @param string|null $additionalWhere Ek WHERE koşulu
     * @return object|null Bulunan kayıt veya null
     */
    public function findByColumn($column, $value, $additionalWhere = null)
    {
        $sql = "SELECT * FROM $this->table WHERE $column = ?";
        if ($additionalWhere) {
            $sql .= " AND " . $additionalWhere;
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$value]);
        return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
    }

    /**
     * Birden fazla sütun değerine göre kayıt bul
     * @param array $criteria [sütun => değer] şeklinde dizi
     * @param string|null $additionalWhere Ek WHERE koşulu
     * @return object|null Bulunan kayıt veya null
     */
    public function findByColumns($criteria, $additionalWhere = null)
    {
        $where = [];
        $params = [];
        foreach ($criteria as $column => $value) {
            $where[] = "$column = ?";
            $params[] = $value;
        }

        $sql = "SELECT * FROM $this->table WHERE " . implode(" AND ", $where);
        if ($additionalWhere) {
            $sql .= " AND " . $additionalWhere;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_OBJ) ?: null;
    }

    /**Ekip Kodundan id bulur */
    public function getEkipKodId($ekip_no)
    {

        $firma_id = $_SESSION['firma_id'];
        $sql = "SELECT id FROM $this->table WHERE tur_adi = ? AND firma_id = ? AND silinme_tarihi IS NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$ekip_no, $firma_id]);
        return $stmt->fetch(PDO::FETCH_OBJ);
    }
    private static $cachedDefterAndEkipData = null;

    private function loadCachedDefinitions()
    {
        if (self::$cachedDefterAndEkipData === null) {
            $sql = "SELECT grup, TRIM(ekip_bolge) as ekip_bolge, TRIM(tur_adi) as tur_adi, TRIM(defter_mahalle) as defter_mahalle 
                    FROM $this->table 
                    WHERE grup IN ('ekip_kodu', 'defter_kodu') AND firma_id = ? AND silinme_tarihi IS NULL";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([$_SESSION['firma_id']]);
            self::$cachedDefterAndEkipData = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        return self::$cachedDefterAndEkipData;
    }

    /**
     * Ekip bölgelerini getirir
     * @return array Bölgeler listesi
     */
    public function getEkipBolgeleri()
    {
        $data = $this->loadCachedDefinitions();
        $results = [];
        foreach ($data as $row) {
            if ($row['grup'] === 'ekip_kodu' && $row['ekip_bolge'] !== null && $row['ekip_bolge'] !== '' && $row['ekip_bolge'] !== '0') {
                $results[] = $row['ekip_bolge'];
            }
        }
        return array_values(array_unique($results));
    }

    /**
     * Filtrelenmiş ekip bölgelerini getirir ("Tüm ilçeler", "Tüm i̇lçeler", "Merkez" hariç)
     * @return array Filtrelenmiş bölgeler listesi
     */
    public function getFilteredEkipBolgeleri()
    {
        $regionList = $this->getEkipBolgeleri();
        $filtered = [];
        foreach ($regionList as $r) {
            $trimmedLower = trim(mb_strtolower($r, 'UTF-8'));
            if ($r && $trimmedLower !== 'tüm ilçeler' && $trimmedLower !== 'tüm i̇lçeler' && $trimmedLower !== 'merkez') {
                $filtered[] = $r;
            }
        }
        return $filtered;
    }

    /**
     * Defter kodlarını getirir
     * @return array Defter kodları listesi
     */
    public function getDefterKodlari()
    {
        $data = $this->loadCachedDefinitions();
        $results = [];
        foreach ($data as $row) {
            if ($row['grup'] === 'defter_kodu' && $row['tur_adi'] !== null && $row['tur_adi'] !== '') {
                $results[] = $row['tur_adi'];
            }
        }
        sort($results);
        return array_values(array_unique($results));
    }

    /**
     * Defter mahallelerini getirir
     * @return array Mahalle listesi
     */
    public function getDefterMahalleleri()
    {
        $data = $this->loadCachedDefinitions();
        $results = [];
        foreach ($data as $row) {
            if ($row['grup'] === 'defter_kodu' && $row['defter_mahalle'] !== null && $row['defter_mahalle'] !== '') {
                $results[] = $row['defter_mahalle'];
            }
        }
        sort($results);
        return array_values(array_unique($results));
    }

    /**
     * Belirli bir bölgedeki müsait ekip kodlarını getirir
     * @param string $bolge Bölge adı
     * @param int|null $includeEkipNo Dahil edilecek ekip kodu ID'si
     * @return array Müsait ekip kodları listesi
     */
    public function getMusaitEkipKodlariByBolge($bolge, $includeEkipNo = null)
    {
        $firma_id = $_SESSION['firma_id'];
        // Aktif veya Maaş Hesaplanmayan personelin direkt ekip_no'larını al (Sadece hiç geçmişi olmayanlar için)
        $personelSql = $this->db->prepare("SELECT DISTINCT ekip_no FROM personel 
                                           WHERE ekip_no IS NOT NULL AND ekip_no != 0 
                                           AND aktif_mi IN (1, 2) AND firma_id = ?
                                           AND NOT EXISTS (SELECT 1 FROM personel_ekip_gecmisi WHERE personel_id = personel.id)");
        $personelSql->execute([$firma_id]);
        $personelAktif = $personelSql->fetchAll(PDO::FETCH_COLUMN);

        // Aktif veya Maaş Hesaplanmayan personelin geçmişindeki aktif kayıtları al
        $gecmisSql = $this->db->prepare("SELECT DISTINCT peg.ekip_kodu_id 
                                         FROM personel_ekip_gecmisi peg
                                         JOIN personel p ON peg.personel_id = p.id
                                         WHERE peg.firma_id = ? AND p.aktif_mi IN (1, 2)
                                         AND (peg.baslangic_tarihi IS NULL OR peg.baslangic_tarihi = '' OR DATE(peg.baslangic_tarihi) <= CURDATE())
                                         AND (peg.bitis_tarihi IS NULL OR peg.bitis_tarihi = '' OR peg.bitis_tarihi = '0000-00-00' OR DATE(peg.bitis_tarihi) >= CURDATE())");
        $gecmisSql->execute([$firma_id]);
        $gecmisAktif = $gecmisSql->fetchAll(PDO::FETCH_COLUMN);

        $aktifEkipKodlariResult = array_unique(array_merge($personelAktif, $gecmisAktif));

        if ($includeEkipNo) {
            $aktifEkipKodlariResult = array_filter($aktifEkipKodlariResult, function ($kod) use ($includeEkipNo) {
                return (int) $kod != (int) $includeEkipNo;
            });
        }

        $sql = "SELECT * FROM $this->table WHERE grup = 'ekip_kodu' AND ekip_bolge = ? AND firma_id = ? AND silinme_tarihi IS NULL ORDER BY tur_adi ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$bolge, $firma_id]);
        $bolgeEkipKodlari = $stmt->fetchAll(PDO::FETCH_OBJ);

        $musaitEkipKodlari = array_filter($bolgeEkipKodlari, function ($item) use ($aktifEkipKodlariResult) {
            return (isset($item->birden_fazla_personel_kullanabilir) && $item->birden_fazla_personel_kullanabilir == 1) || !in_array($item->id, $aktifEkipKodlariResult);
        });

        return array_values($musaitEkipKodlari);
    }

    public function getEkipKodlariByBolgeAll($bolge)
    {
        $sql = "SELECT * FROM $this->table WHERE grup = 'ekip_kodu' AND ekip_bolge = ? AND firma_id = ? AND silinme_tarihi IS NULL ORDER BY tur_adi ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$bolge, $_SESSION['firma_id']]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getUcretliIsTurleri()
    {
        $firmaId = intval($_SESSION['firma_id'] ?? 1);
        $sql = "SELECT t.id, t.tur_adi, TRIM(t.is_emri_sonucu) as is_emri_sonucu, t.is_turu_ucret, t.aracli_personel_is_turu_ucret, t.okuma_is_turu_ucret, t.rapor_sekmesi 
            FROM {$this->table} t 
            WHERE t.grup = 'is_turu' 
              AND t.firma_id = ? 
              AND t.silinme_tarihi IS NULL
              AND (
                  t.is_turu_ucret > 0 
                  OR t.aracli_personel_is_turu_ucret > 0 
                  OR t.okuma_is_turu_ucret > 0
                  OR EXISTS (
                      SELECT 1 FROM is_turu_ucret_gecmisi ug 
                      WHERE ug.is_turu_id = t.id 
                        AND ug.firma_id = t.firma_id 
                        AND (ug.ucret > 0 OR ug.aracli_ucret > 0 OR ug.okuma_ucret > 0)
                        AND ug.silinme_tarihi IS NULL
                  )
              )
            ORDER BY t.tur_adi ASC, t.is_emri_sonucu ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$firmaId]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getIsTurleriByRaporTuru($raporTuru)
    {
        // Aynı isimli iş türlerini tekilleştir (Trimleyerek)
        $sql = "SELECT id, tur_adi, TRIM(is_emri_sonucu) as is_emri_sonucu, is_turu_ucret, rapor_sekmesi 
            FROM $this->table 
            WHERE id IN (
                SELECT MAX(id) 
                FROM $this->table 
                WHERE grup = 'is_turu' AND rapor_sekmesi = ? AND firma_id = ? AND is_turu_ucret > 0 AND silinme_tarihi IS NULL 
                GROUP BY TRIM(is_emri_sonucu)
            )
            ORDER BY id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$raporTuru, $_SESSION['firma_id']]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }
    public function getIsTurleriAdlari()
    {
        $sql = "SELECT DISTINCT tur_adi FROM $this->table WHERE grup = 'is_turu' AND tur_adi IS NOT NULL AND tur_adi != '' AND firma_id = ? AND silinme_tarihi IS NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$_SESSION['firma_id']]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }



    public function isEmriSonucu($isEmriTipi, $isEmriSonucu)
    {
        // Gelen verileri ve veritabanı değerlerini trim ile karşılaştır
        $sql = "SELECT * FROM $this->table 
                        WHERE grup = 'is_turu' 
                        AND TRIM(tur_adi) = :tur_adi 
                        AND TRIM(is_emri_sonucu) = :is_emri_sonucu 
                        AND firma_id = :firma_id 
                        AND silinme_tarihi IS NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'tur_adi' => trim($isEmriTipi),
            'is_emri_sonucu' => trim($isEmriSonucu),
            'firma_id' => $_SESSION['firma_id']
        ]);
        return $stmt->fetch(PDO::FETCH_OBJ);
    }


    /**Ekip Kodu silerken personel, personel_ekip_gecmisi, yapilan_isler ve endeks_okuma tablolarında kontrol eder */
    public function ekipKoduKullaniliyormu($id)
    {
        $sql = "SELECT 
                (SELECT COUNT(*) FROM personel_ekip_gecmisi WHERE ekip_kodu_id = ?) as gecmis_sayisi,
                (SELECT COUNT(*) FROM endeks_okuma WHERE ekip_kodu_id = ? AND silinme_tarihi IS NULL) as okuma_sayisi,
                (SELECT COUNT(*) FROM yapilan_isler WHERE ekip_kodu_id = ? AND silinme_tarihi IS NULL) as is_sayisi,
                (SELECT COUNT(*) FROM personel WHERE ekip_no = ? AND silinme_tarihi IS NULL) as personel_sayisi";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id, $id, $id, $id]);
        $res = $stmt->fetch(PDO::FETCH_OBJ);

        if (!$res) {
            return false;
        }

        return ($res->gecmis_sayisi > 0 || $res->okuma_sayisi > 0 || $res->is_sayisi > 0 || $res->personel_sayisi > 0);
    }

    /**İş türü kullanılıyor mu kontrol et */
    public function isTuruKullaniliyor($id)
    {
        $sql = "SELECT * FROM yapilan_isler WHERE is_emri_sonucu_id = ? AND silinme_tarihi IS NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_OBJ);
    }

    /**
     * Demirbaş kategorisi kullanılıyor mu kontrol et
     */
    public function isDemirbasKategorisiKullaniliyor($id)
    {
        $sql = "SELECT id FROM demirbas WHERE kategori_id = ? LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_OBJ) ? true : false;
    }

    /**
     * Benzersiz iş emri sonuçlarını getirir (Demirbaş otomatik zimmet için)
     * @return array İş emri sonuçları listesi
     */
    public function getIsEmriSonuclari()
    {
        $sql = "SELECT DISTINCT is_emri_sonucu 
                FROM {$this->table} 
                WHERE grup = 'is_turu' 
                AND is_emri_sonucu IS NOT NULL 
                AND is_emri_sonucu != '' 
                AND firma_id = ? 
                AND silinme_tarihi IS NULL 
                ORDER BY is_emri_sonucu ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$_SESSION['firma_id']]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * İş emri sonuçlarını id ve adıyla getirir (Demirbaş otomatik zimmet için)
     * @return array İş emri sonuçları listesi (id, tur_adi, is_emri_sonucu)
     */
    public function getIsEmriSonuclariWithId()
    {
        $sql = "SELECT id, is_emri_sonucu, tur_adi 
                FROM {$this->table} 
                WHERE grup = 'is_turu' 
                AND is_emri_sonucu IS NOT NULL 
                AND is_emri_sonucu != '' 
                AND firma_id = ? 
                AND silinme_tarihi IS NULL 
                ORDER BY tur_adi ASC, is_emri_sonucu ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$_SESSION['firma_id']]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }


    /**
     * Departmana göre unvan/ücret tanımlamalarını getirir
     * @param string $departman Departman adı
     * @return array Unvan/ücret listesi
     */
    public function getUnvanUcretlerByDepartman($departman)
    {
        $sql = "SELECT * FROM {$this->table} WHERE grup = 'unvan_ucret' AND unvan_departman = ? AND firma_id = ? AND silinme_tarihi IS NULL ORDER BY tur_adi ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$departman, $_SESSION['firma_id']]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Ekip kodunun geçmişini getirir
     * @param int $ekip_kodu_id Ekip kodu ID'si
     * @return array Geçmiş listesi
     */
    public function getEkipGecmisi($ekip_kodu_id)
    {
        $sql = "SELECT peg.*, p.adi_soyadi 
                FROM personel_ekip_gecmisi peg
                JOIN personel p ON peg.personel_id = p.id
                WHERE peg.ekip_kodu_id = ? AND peg.firma_id = ?
                ORDER BY peg.baslangic_tarihi DESC, peg.id DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$ekip_kodu_id, $_SESSION['firma_id']]);
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Server-side DataTables verilerini getirir
     */
    public function getServerSideData($grup, $params)
    {
        $draw = $params['draw'] ?? 0;
        $start = $params['start'] ?? 0;
        $length = $params['length'] ?? 25;
        $orderColumn = $params['order'][0]['column'] ?? 0;
        $orderDir = $params['order'][0]['dir'] ?? 'asc';
        $columns = $params['columns'] ?? [];
        list($where, $sqlParams) = $this->buildWhereClause($grup, $params);

        // Toplam kayıt sayısı (filtresiz)
        $totalSql = "SELECT COUNT(*) FROM {$this->table} WHERE grup = ? AND firma_id = ? AND silinme_tarihi IS NULL";
        $totalStmt = $this->db->prepare($totalSql);
        $totalStmt->execute([$grup, $_SESSION['firma_id']]);
        $totalData = $totalStmt->fetchColumn();

        // Filtrelenmiş kayıt sayısı
        $filterSql = "SELECT COUNT(*) FROM {$this->table} $where";
        $filterStmt = $this->db->prepare($filterSql);
        $filterStmt->execute($sqlParams);
        $totalFiltered = $filterStmt->fetchColumn();

        // Sıralama
        $orderColName = $columns[$orderColumn]['data'] ?? 'id';
        // Güvenlik için sütun adını kontrol et
        $allowedColumns = ['id', 'tur_adi', 'defter_bolge', 'defter_mahalle', 'defter_abone_sayisi', 'defter_api_abone_sayisi', 'baslangic_tarihi', 'bitis_tarihi', 'aciklama'];
        if (!in_array($orderColName, $allowedColumns)) {
            $orderColName = 'id';
        }

        // Verileri getir
        $dataSql = "SELECT * FROM {$this->table} $where ORDER BY $orderColName $orderDir LIMIT $start, $length";
        $dataStmt = $this->db->prepare($dataSql);
        $dataStmt->execute($sqlParams);
        $dataRows = $dataStmt->fetchAll(PDO::FETCH_OBJ);

        return [
            "draw" => intval($draw),
            "recordsTotal" => intval($totalData),
            "recordsFiltered" => intval($totalFiltered),
            "data" => $dataRows
        ];
    }

    /**
     * Filtrelenmiş verilerin bölge bazlı özetini getirir
     */
    public function getFilteredAggregates($grup, $params)
    {
        list($where, $sqlParams) = $this->buildWhereClause($grup, $params);

        $sql = "SELECT 
                    defter_bolge AS bolge, 
                    COUNT(id) AS defter_sayisi, 
                    SUM(COALESCE(defter_abone_sayisi, 0)) AS abone_sayisi
                FROM {$this->table} 
                $where
                GROUP BY defter_bolge
                ORDER BY defter_bolge ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($sqlParams);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * DataTable parametrelerine göre WHERE cümlesini oluşturur
     */
    protected function buildWhereClause($grup, $params)
    {
        $searchValue = $params['search']['value'] ?? '';
        $columns = $params['columns'] ?? [];

        $where = "WHERE grup = :grup AND firma_id = :firma_id AND silinme_tarihi IS NULL";
        $sqlParams = [
            'grup' => $grup,
            'firma_id' => $_SESSION['firma_id']
        ];

        if (!empty($searchValue)) {
            $where .= " AND (tur_adi LIKE :search 
                        OR defter_bolge LIKE :search 
                        OR defter_mahalle LIKE :search 
                        OR aciklama LIKE :search)";
            $sqlParams['search'] = "%$searchValue%";
        }

        // Sütun bazlı aramalar
        foreach ($columns as $index => $column) {
            $searchVal = trim((string)($column['search']['value'] ?? ''));
            if (!empty($searchVal)) {
                $colName = $column['data'] ?? '';
                // Güvenlik için sütun adını doğrula
                $allowedSearchColumns = ['id', 'tur_adi', 'defter_bolge', 'defter_mahalle', 'defter_abone_sayisi', 'defter_api_abone_sayisi', 'baslangic_tarihi', 'bitis_tarihi', 'aciklama'];
                if (in_array($colName, $allowedSearchColumns)) {
                    if (strpos($searchVal, ':') !== false) {
                        list($mode, $pureVal) = explode(':', $searchVal, 2);

                        // Tarih sütunları için format dönüşümü
                        if (in_array($colName, ['baslangic_tarihi', 'bitis_tarihi'])) {
                            if (!empty($pureVal)) {
                                if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $pureVal)) {
                                    $p = explode('.', $pureVal);
                                    $pureVal = $p[2] . '-' . $p[1] . '-' . $p[0];
                                } elseif (strpos($pureVal, '|') !== false) {
                                    $dateParts = explode('|', $pureVal);
                                    foreach ($dateParts as &$dp) {
                                        if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $dp)) {
                                            $p = explode('.', $dp);
                                            $dp = $p[2] . '-' . $p[1] . '-' . $p[0];
                                        }
                                    }
                                    $pureVal = implode('|', $dateParts);
                                }
                            }
                        }

                        $paramName = "col_search_" . $index;
                        switch ($mode) {
                            case 'equals':
                                $where .= " AND $colName = :$paramName";
                                break;
                            case 'not_equals':
                                $where .= " AND $colName <> :$paramName";
                                break;
                            case 'contains':
                                $where .= " AND $colName LIKE :$paramName";
                                $pureVal = "%$pureVal%";
                                break;
                            case 'not_contains':
                                $where .= " AND $colName NOT LIKE :$paramName";
                                $pureVal = "%$pureVal%";
                                break;
                            case 'starts_with':
                                $where .= " AND $colName LIKE :$paramName";
                                $pureVal = "$pureVal%";
                                break;
                            case 'ends_with':
                                $where .= " AND $colName LIKE :$paramName";
                                $pureVal = "%$pureVal%";
                                break;
                            case 'after':
                            case 'greater_than':
                            case 'greater_equal':
                                $op = ($mode === 'greater_than' || $mode === 'after') ? '>' : '>=';
                                $where .= " AND $colName $op :$paramName";
                                break;
                            case 'before':
                            case 'less_than':
                            case 'less_equal':
                                $op = ($mode === 'less_than' || $mode === 'before') ? '<' : '<=';
                                $where .= " AND $colName $op :$paramName";
                                break;
                            case 'null':
                                $where .= " AND ($colName IS NULL OR $colName = '')";
                                $pureVal = null;
                                break;
                            case 'not_null':
                                $where .= " AND ($colName IS NOT NULL AND $colName <> '')";
                                $pureVal = null;
                                break;
                            case 'between':
                                $parts = explode('|', $pureVal);
                                if (count($parts) == 2) {
                                    $param1 = $paramName . "_1";
                                    $param2 = $paramName . "_2";
                                    $where .= " AND $colName BETWEEN :$param1 AND :$param2";
                                    $sqlParams[$param1] = $parts[0];
                                    $sqlParams[$param2] = $parts[1];
                                }
                                $pureVal = null; // Zaten atandı
                                break;
                            default:
                                $where .= " AND $colName LIKE :$paramName";
                                $pureVal = "%$pureVal%";
                        }
                        if ($pureVal !== null) {
                            $sqlParams[$paramName] = $pureVal;
                        }
                    } else {
                        $paramName = "col_search_" . $index;
                        $where .= " AND $colName LIKE :$paramName";
                        $sqlParams[$paramName] = "%$searchVal%";
                    }
                }
            }
        }
        return [$where, $sqlParams];
    }
}
