<?php

namespace App\Model;

use App\Helper\EkipHelper;
use PDO;

/**
 * Anlık aparat bakiyelerinin okunması ve ekip × tip matrisinin üretilmesi.
 * Yazma işlemleri AparatHareketModel üzerinden yapılır.
 */
class AparatStokModel extends Model
{
    protected $table = 'aparat_stok';

    public function __construct()
    {
        parent::__construct($this->table);
    }

    private function firmaId(): int
    {
        return (int) ($_SESSION['firma_id'] ?? 0);
    }

    private array $sahipOnbellek = [];

    public function stokSahibiCoz(int $firmaId, int $ekipId, ?string $tarih = null): array
    {
        $tarih = substr((string) ($tarih ?: date('Y-m-d')), 0, 10);
        $anahtar = $firmaId . '|' . $ekipId . '|' . $tarih;
        if (isset($this->sahipOnbellek[$anahtar])) {
            return $this->sahipOnbellek[$anahtar];
        }

        $sonuc = ['sahip_tipi' => 'ekip', 'sahip_id' => $ekipId];
        if ($ekipId > 0 && $firmaId > 0) {
            $stmt = $this->db->prepare("SELECT DISTINCT pg.personel_id
                FROM personel_ekip_gecmisi pg
                INNER JOIN personel p ON p.id = pg.personel_id
                WHERE pg.firma_id = ? AND pg.ekip_kodu_id = ?
                  AND pg.baslangic_tarihi <= ?
                  AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= ?)
                  AND p.silinme_tarihi IS NULL
                  AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00' OR p.isten_cikis_tarihi >= ?)
                LIMIT 2");
            $stmt->execute([$firmaId, $ekipId, $tarih, $tarih, $tarih]);
            $uyeler = $stmt->fetchAll(PDO::FETCH_COLUMN);
            if (count($uyeler) === 1) {
                $sonuc = ['sahip_tipi' => 'personel', 'sahip_id' => (int) $uyeler[0]];
            }
        }

        return $this->sahipOnbellek[$anahtar] = $sonuc;
    }

    private function sahipNormallestir(int $firmaId, string $sahipTipi, int $sahipId): array
    {
        if ($sahipTipi === 'ekip' && $sahipId > 0) {
            $cozum = $this->stokSahibiCoz($firmaId, $sahipId);
            return [$cozum['sahip_tipi'], $cozum['sahip_id']];
        }
        return [$sahipTipi, $sahipId];
    }

    public function bakiye(string $sahipTipi, int $sahipId, int $aparatTipId): int
    {
        return $this->bakiyeFirma($this->firmaId(), $sahipTipi, $sahipId, $aparatTipId);
    }

    public function bakiyeFirma(int $firmaId, string $sahipTipi, int $sahipId, int $aparatTipId): int
    {
        [$sahipTipi, $sahipId] = $this->sahipNormallestir($firmaId, $sahipTipi, $sahipId);
        $stmt = $this->db->prepare("SELECT adet FROM {$this->table}
            WHERE firma_id = ? AND sahip_tipi = ? AND sahip_id = ? AND aparat_tip_id = ?");
        $stmt->execute([$firmaId, $sahipTipi, $sahipId, $aparatTipId]);
        return (int) $stmt->fetchColumn();
    }

    public function bakiyeKilitle(string $sahipTipi, int $sahipId, int $aparatTipId): int
    {
        [$sahipTipi, $sahipId] = $this->sahipNormallestir($this->firmaId(), $sahipTipi, $sahipId);
        $stmt = $this->db->prepare("SELECT adet FROM {$this->table}
            WHERE firma_id = ? AND sahip_tipi = ? AND sahip_id = ? AND aparat_tip_id = ?
            FOR UPDATE");
        $stmt->execute([$this->firmaId(), $sahipTipi, $sahipId, $aparatTipId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Bir ekibin (tek kişilik ekipte ekip personelinin) tip bazında güncel stoğu: [aparat_tip_id => adet]
     */
    public function ekipBakiyeleri(int $ekipId): array
    {
        [$sahipTipi, $sahipId] = $this->sahipNormallestir($this->firmaId(), 'ekip', $ekipId);
        $stmt = $this->db->prepare("SELECT aparat_tip_id, adet FROM {$this->table}
            WHERE firma_id = ? AND sahip_tipi = ? AND sahip_id = ?");
        $stmt->execute([$this->firmaId(), $sahipTipi, $sahipId]);

        $sonuc = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $satir) {
            $sonuc[(int) $satir['aparat_tip_id']] = (int) $satir['adet'];
        }
        return $sonuc;
    }

    /**
     * Tüm havuzların tip bazında bakiyesi: [sahip_tipi][sahip_id][tip_id] => adet
     */
    public function tumBakiyeler(): array
    {
        $stmt = $this->db->prepare("SELECT sahip_tipi, sahip_id, aparat_tip_id, adet
            FROM {$this->table} WHERE firma_id = ?");
        $stmt->execute([$this->firmaId()]);

        $sonuc = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $satir) {
            $sonuc[$satir['sahip_tipi']][(int) $satir['sahip_id']][(int) $satir['aparat_tip_id']] = (int) $satir['adet'];
        }
        return $sonuc;
    }

    /**
     * Kesme-açma işi yapan ekipler. Ayarlardaki `ekip_aralik_kesme` aralığı
     * dışında kalsa da stok hareketi görmüş ekipler listeye dahil edilir.
     */
    public function ekipler(bool $sadeceKesme = true): array
    {
        $stmt = $this->db->prepare("SELECT id, tur_adi, ekip_bolge FROM tanimlamalar
            WHERE grup = 'ekip_kodu' AND firma_id = ? AND silinme_tarihi IS NULL
            ORDER BY tur_adi ASC");
        $stmt->execute([$this->firmaId()]);
        $tumEkipler = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$sadeceKesme) {
            return $this->ekipleriSirala($tumEkipler);
        }

        $stokluEkipler = $this->stokHareketiOlanEkipler();

        $ayarlar = new SettingsModel();
        $liste = [];
        foreach ($tumEkipler as $ekip) {
            $ekipId = (int) $ekip['id'];
            if (in_array($ekipId, $stokluEkipler, true)
                || EkipHelper::isTeamInTabRange($ekip['tur_adi'], 'kesme', $ayarlar)
                || EkipHelper::isTeamInTabRange($ekip['tur_adi'], 'kacakkontrol', $ayarlar)) {
                $liste[] = $ekip;
            }
        }

        return $this->ekipleriSirala($liste);
    }

    private function ekipleriSirala(array $ekipler): array
    {
        usort($ekipler, function ($a, $b) {
            return EkipHelper::extractTeamNo($a['tur_adi']) <=> EkipHelper::extractTeamNo($b['tur_adi']);
        });
        return $ekipler;
    }

    private function stokHareketiOlanEkipler(): array
    {
        $stmt = $this->db->prepare("SELECT DISTINCT sahip_id FROM {$this->table}
            WHERE firma_id = ? AND sahip_tipi = 'ekip' AND sahip_id > 0");
        $stmt->execute([$this->firmaId()]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Personelin belirtilen tarihte geçerli olan ekibi (varsayılan: bugün).
     *
     * Çevrimdışı kayıt günler sonra gönderilebildiği için hareket, kaydın
     * gönderildiği gün değil işlemin yapıldığı gün geçerli olan ekibe yazılır;
     * aksi halde ekip değiştiren personelin eski kaydı yanlış ekipten düşer.
     */
    public function aktifEkip(int $personelId, ?string $tarih = null): ?array
    {
        $tarih = $tarih ?: date('Y-m-d');

        $stmt = $this->db->prepare("SELECT pg.ekip_kodu_id AS id, t.tur_adi, t.ekip_bolge, pg.ekip_sefi_mi
            FROM personel_ekip_gecmisi pg
            INNER JOIN tanimlamalar t ON t.id = pg.ekip_kodu_id
            WHERE pg.personel_id = ? AND pg.firma_id = ?
              AND pg.baslangic_tarihi <= ?
              AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= ?)
            ORDER BY pg.baslangic_tarihi DESC
            LIMIT 1");
        $stmt->execute([$personelId, $this->firmaId(), $tarih, $tarih]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Bir ekibin bugün geçerli üyeleri. Stok ekibe zimmetli olsa da ekranlarda
     * ekip kodu yerine kimlerin çalıştığı gösterilir.
     */
    public function ekipUyeleri(int $ekipId): array
    {
        $stmt = $this->db->prepare("SELECT p.id, p.adi_soyadi, pg.ekip_sefi_mi
            FROM personel_ekip_gecmisi pg
            INNER JOIN personel p ON p.id = pg.personel_id
            WHERE pg.ekip_kodu_id = ? AND pg.firma_id = ?
              AND pg.baslangic_tarihi <= CURDATE()
              AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= CURDATE())
              AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00')
            ORDER BY pg.ekip_sefi_mi DESC, p.adi_soyadi ASC");
        $stmt->execute([$ekipId, $this->firmaId()]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tüm ekiplerin üye adları: [ekip_id => "Ad Soyad, Ad Soyad"]
     */
    public function ekipUyeHaritasi(): array
    {
        $stmt = $this->db->prepare("SELECT pg.ekip_kodu_id,
                   GROUP_CONCAT(p.adi_soyadi ORDER BY pg.ekip_sefi_mi DESC, p.adi_soyadi ASC SEPARATOR ', ') AS uyeler
            FROM personel_ekip_gecmisi pg
            INNER JOIN personel p ON p.id = pg.personel_id
            WHERE pg.firma_id = ?
              AND pg.baslangic_tarihi <= CURDATE()
              AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= CURDATE())
              AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00')
            GROUP BY pg.ekip_kodu_id");
        $stmt->execute([$this->firmaId()]);

        $harita = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $satir) {
            $harita[(int) $satir['ekip_kodu_id']] = (string) $satir['uyeler'];
        }
        return $harita;
    }

    public function ekipAdi(int $ekipId): string
    {
        $stmt = $this->db->prepare("SELECT tur_adi FROM tanimlamalar
            WHERE id = ? AND grup = 'ekip_kodu' AND firma_id = ?");
        $stmt->execute([$ekipId, $this->firmaId()]);
        return (string) $stmt->fetchColumn();
    }

    public function ekipAktifPersonelIdleri(int $ekipId): array
    {
        $stmt = $this->db->prepare("SELECT DISTINCT pg.personel_id
            FROM personel_ekip_gecmisi pg
            INNER JOIN personel p ON p.id = pg.personel_id
            WHERE pg.firma_id = ?
              AND pg.ekip_kodu_id = ?
              AND pg.baslangic_tarihi <= CURDATE()
              AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= CURDATE())
              AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00')
            ORDER BY pg.ekip_sefi_mi DESC, pg.personel_id ASC");
        $stmt->execute([$this->firmaId(), $ekipId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function aparatTipAdi(int $tipId): string
    {
        $stmt = $this->db->prepare("SELECT ad FROM aparat_tipleri WHERE id = ? AND firma_id = ?");
        $stmt->execute([$tipId, $this->firmaId()]);
        return (string) $stmt->fetchColumn();
    }

    /**
     * Ekip ataması olmadan çalışan Kaçak Kontrol personeli ile aparat stoğu
     * bulunan (ekip ataması sonradan yapılmış olsa bile) personeller.
     */
    public function kacakPersoneller(bool $sadeceStoklu = false): array
    {
        $stmt = $this->db->prepare("SELECT p.id, p.adi_soyadi, p.gorev,
                   CASE WHEN s.sahip_id IS NULL THEN 0 ELSE 1 END AS stoklu
            FROM personel p
            LEFT JOIN (SELECT DISTINCT sahip_id FROM {$this->table}
                       WHERE firma_id = ? AND sahip_tipi = 'personel') s ON s.sahip_id = p.id
            WHERE p.firma_id = ? AND p.silinme_tarihi IS NULL
              AND (
                    s.sahip_id IS NOT NULL
                    OR (
                        (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00')
                        AND p.departman LIKE '%Kaçak Kontrol%'
                        AND NOT EXISTS (
                            SELECT 1 FROM personel_ekip_gecmisi pg
                            WHERE pg.personel_id = p.id AND pg.firma_id = p.firma_id
                              AND pg.baslangic_tarihi <= CURDATE()
                              AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= CURDATE())
                        )
                    )
                  )
            ORDER BY p.adi_soyadi ASC");
        $stmt->execute([$this->firmaId(), $this->firmaId()]);
        $liste = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $sadeceStoklu ? array_values(array_filter($liste, fn($p) => (int) $p['stoklu'] === 1)) : $liste;
    }

    public function kacakKontrolPersoneliMi(int $firmaId, int $personelId): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM personel
            WHERE id = ? AND firma_id = ? AND silinme_tarihi IS NULL
              AND departman LIKE '%Kaçak Kontrol%'");
        $stmt->execute([$personelId, $firmaId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function personelGecerliMi(int $personelId): bool
    {
        if ($personelId <= 0) {
            return false;
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM personel
            WHERE id = ? AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$personelId, $this->firmaId()]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function stokSahipleri(): array
    {
        $firmaId = $this->firmaId();
        $bakiyeler = $this->tumBakiyeler();
        $ayarlar = new SettingsModel();

        $stmt = $this->db->prepare("SELECT pg.ekip_kodu_id, pg.personel_id, p.adi_soyadi, p.gorev
            FROM personel_ekip_gecmisi pg
            INNER JOIN personel p ON p.id = pg.personel_id
            WHERE pg.firma_id = ?
              AND pg.baslangic_tarihi <= CURDATE()
              AND (pg.bitis_tarihi IS NULL OR pg.bitis_tarihi >= CURDATE())
              AND p.silinme_tarihi IS NULL
              AND (p.isten_cikis_tarihi IS NULL OR p.isten_cikis_tarihi = '0000-00-00' OR p.isten_cikis_tarihi >= CURDATE())
            ORDER BY pg.ekip_sefi_mi DESC, p.adi_soyadi ASC");
        $stmt->execute([$firmaId]);

        $ekipUyeleri = [];
        $personelEkipleri = [];
        $personelBilgi = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $ekipId = (int) $r['ekip_kodu_id'];
            $pid = (int) $r['personel_id'];
            $ekipUyeleri[$ekipId][$pid] = (string) $r['adi_soyadi'];
            $personelEkipleri[$pid][$ekipId] = true;
            $personelBilgi[$pid] = ['adi_soyadi' => (string) $r['adi_soyadi'], 'gorev' => (string) ($r['gorev'] ?? '')];
        }

        $tumEkipler = [];
        foreach ($this->ekipler(false) as $e) {
            $tumEkipler[(int) $e['id']] = $e;
        }

        $grupBul = static function (string $turAdi) use ($ayarlar): string {
            if (EkipHelper::isTeamInTabRange($turAdi, 'kesme', $ayarlar)) {
                return 'kesme';
            }
            if (EkipHelper::isTeamInTabRange($turAdi, 'kacakkontrol', $ayarlar)) {
                return 'kacak';
            }
            return 'diger';
        };

        $personelSahipler = [];
        $ekipSahipler = [];

        foreach ($this->ekipler() as $ekip) {
            $ekipId = (int) $ekip['id'];
            $uyeler = $ekipUyeleri[$ekipId] ?? [];
            $ekipStoguVar = !empty(array_filter($bakiyeler['ekip'][$ekipId] ?? []));

            if (count($uyeler) === 1) {
                $personelSahipler[(int) array_key_first($uyeler)] = true;
                if (!$ekipStoguVar) {
                    continue;
                }
            }

            $ekipSahipler[] = [
                'sahip_tipi' => 'ekip',
                'sahip_id' => $ekipId,
                'baslik' => $uyeler ? implode(', ', $uyeler) : (string) $ekip['tur_adi'],
                'ekip_kodu' => (string) $ekip['tur_adi'],
                'ekip_idleri' => [$ekipId],
                'uyeler' => implode(', ', $uyeler),
                'bolge' => (string) ($ekip['ekip_bolge'] ?? ''),
                'gorev' => '',
                'grup' => $grupBul((string) $ekip['tur_adi']),
                'sira' => EkipHelper::extractTeamNo((string) $ekip['tur_adi']),
            ];
        }

        foreach ($this->kacakPersoneller() as $kp) {
            $pid = (int) $kp['id'];
            $personelSahipler[$pid] = true;
            $personelBilgi[$pid] ??= ['adi_soyadi' => (string) $kp['adi_soyadi'], 'gorev' => (string) ($kp['gorev'] ?? '')];
        }

        $sonuc = $ekipSahipler;
        foreach (array_keys($personelSahipler) as $pid) {
            $ekipIdleri = array_keys($personelEkipleri[$pid] ?? []);
            usort($ekipIdleri, static fn($a, $b) => EkipHelper::extractTeamNo((string) ($tumEkipler[$a]['tur_adi'] ?? ''))
                <=> EkipHelper::extractTeamNo((string) ($tumEkipler[$b]['tur_adi'] ?? '')));
            $kodlar = [];
            $bolge = '';
            foreach ($ekipIdleri as $ekipId) {
                if (isset($tumEkipler[$ekipId])) {
                    $kodlar[] = (string) $tumEkipler[$ekipId]['tur_adi'];
                    $bolge = $bolge !== '' ? $bolge : (string) ($tumEkipler[$ekipId]['ekip_bolge'] ?? '');
                }
            }
            $ad = (string) ($personelBilgi[$pid]['adi_soyadi'] ?? ('Personel #' . $pid));

            $sonuc[] = [
                'sahip_tipi' => 'personel',
                'sahip_id' => $pid,
                'baslik' => $ad,
                'ekip_kodu' => $kodlar ? implode(', ', $kodlar) : 'Ekipsiz',
                'ekip_idleri' => $ekipIdleri,
                'uyeler' => $ad,
                'bolge' => $bolge,
                'gorev' => (string) ($personelBilgi[$pid]['gorev'] ?? ''),
                'grup' => $kodlar ? $grupBul($kodlar[0]) : 'personel',
                'sira' => $kodlar ? EkipHelper::extractTeamNo($kodlar[0]) : PHP_INT_MAX,
            ];
        }

        usort($sonuc, static function ($a, $b) {
            return [$a['sira'], $a['baslik']] <=> [$b['sira'], $b['baslik']];
        });

        return $sonuc;
    }

    public function personelAdlari(array $idler): array
    {
        $idler = array_values(array_filter(array_map('intval', $idler)));
        if (!$idler) {
            return [];
        }
        $yer = implode(',', array_fill(0, count($idler), '?'));
        $stmt = $this->db->prepare("SELECT id, adi_soyadi FROM personel WHERE firma_id = ? AND id IN ($yer)");
        $stmt->execute(array_merge([$this->firmaId()], $idler));
        $sonuc = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sonuc[(int) $r['id']] = (string) $r['adi_soyadi'];
        }
        return $sonuc;
    }

    private ?array $uyelikGecmisi = null;

    public function tarihliTekUye(int $ekipId, string $tarih): ?array
    {
        if ($this->uyelikGecmisi === null) {
            $stmt = $this->db->prepare("SELECT pg.ekip_kodu_id, pg.personel_id, p.adi_soyadi,
                       pg.baslangic_tarihi, pg.bitis_tarihi, p.isten_cikis_tarihi
                FROM personel_ekip_gecmisi pg
                INNER JOIN personel p ON p.id = pg.personel_id
                WHERE pg.firma_id = ? AND p.silinme_tarihi IS NULL");
            $stmt->execute([$this->firmaId()]);
            $this->uyelikGecmisi = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cikis = (string) ($r['isten_cikis_tarihi'] ?? '');
                $this->uyelikGecmisi[(int) $r['ekip_kodu_id']][] = [
                    'id' => (int) $r['personel_id'],
                    'adi_soyadi' => (string) $r['adi_soyadi'],
                    'bas' => (string) $r['baslangic_tarihi'],
                    'bit' => (string) ($r['bitis_tarihi'] ?? ''),
                    'cikis' => $cikis === '0000-00-00' ? '' : $cikis,
                ];
            }
        }

        $gun = substr($tarih, 0, 10);
        $uyeler = [];
        foreach ($this->uyelikGecmisi[$ekipId] ?? [] as $u) {
            if ($u['bas'] <= $gun && ($u['bit'] === '' || $u['bit'] >= $gun) && ($u['cikis'] === '' || $u['cikis'] >= $gun)) {
                $uyeler[$u['id']] = $u;
            }
        }

        return count($uyeler) === 1 ? reset($uyeler) : null;
    }

    public function sahipAnahtari(string $sahipTipi, int $sahipId): int
    {
        return $sahipTipi === 'personel' ? -$sahipId : $sahipId;
    }

    public function ekipGecerliMi(int $ekipId): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM tanimlamalar
            WHERE id = ? AND grup = 'ekip_kodu' AND firma_id = ? AND silinme_tarihi IS NULL");
        $stmt->execute([$ekipId, $this->firmaId()]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Panel ana ekranı: satırlar = ekipler + depo + saha + hurda + kayıp,
     * sütunlar = aparat tipleri.
     */
    public function matris(): array
    {
        $tipModel = new AparatTipiModel();
        $tipler = $tipModel->listele(false);
        $bakiyeler = $this->tumBakiyeler();
        $satirlar = [];
        $sutunToplam = [];
        $genelToplam = 0;

        foreach ($tipler as $tip) {
            $sutunToplam[(int) $tip['id']] = 0;
        }

        foreach ($this->stokSahipleri() as $sahip) {
            $sahipTipi = $sahip['sahip_tipi'];
            $sahipId = (int) $sahip['sahip_id'];
            $satir = [
                'sahip_tipi' => $sahipTipi,
                'sahip_id' => $sahipId,
                'sahip_anahtar' => $this->sahipAnahtari($sahipTipi, $sahipId),
                'baslik' => $sahip['baslik'],
                'ekip_kodu' => $sahip['ekip_kodu'],
                'ekip_idleri' => $sahip['ekip_idleri'],
                'uyeler' => $sahip['uyeler'],
                'bolge' => $sahip['bolge'],
                'adetler' => [],
                'toplam' => 0,
                'negatif' => false,
            ];

            foreach ($tipler as $tip) {
                $tipId = (int) $tip['id'];
                $adet = (int) ($bakiyeler[$sahipTipi][$sahipId][$tipId] ?? 0);
                $satir['adetler'][$tipId] = $adet;
                $satir['toplam'] += $adet;
                $sutunToplam[$tipId] += $adet;
                $genelToplam += $adet;
                if ($adet < 0) {
                    $satir['negatif'] = true;
                }
            }

            $satirlar[] = $satir;
        }

        foreach (['depo', 'saha', 'hurda', 'kayip'] as $havuz) {
            $satir = [
                'sahip_tipi' => $havuz,
                'sahip_id' => 0,
                'baslik' => AparatHareketModel::HAVUZLAR[$havuz],
                'ekip_kodu' => '',
                'uyeler' => '',
                'bolge' => '',
                'adetler' => [],
                'toplam' => 0,
                'negatif' => false,
            ];

            foreach ($tipler as $tip) {
                $tipId = (int) $tip['id'];
                $adet = (int) ($bakiyeler[$havuz][0][$tipId] ?? 0);
                $satir['adetler'][$tipId] = $adet;
                $satir['toplam'] += $adet;
                $sutunToplam[$tipId] += $adet;
                $genelToplam += $adet;
                if ($adet < 0 && $havuz !== 'kayip') {
                    $satir['negatif'] = true;
                }
            }

            $satirlar[] = $satir;
        }

        return [
            'tipler' => $tipler,
            'satirlar' => $satirlar,
            'sutun_toplam' => $sutunToplam,
            'genel_toplam' => $genelToplam,
        ];
    }

    public function kritikStoklar(): array
    {
        $tipler = array_values(array_filter(
            (new AparatTipiModel())->listele(true),
            fn($t) => (int) $t['depo_kritik_stok'] > 0 || (int) $t['ekip_kritik_stok'] > 0
        ));

        $sonuc = ['depo' => [], 'ekipler' => [], 'toplam' => 0];
        if (empty($tipler)) {
            return $sonuc;
        }

        $bakiyeler = $this->tumBakiyeler();

        foreach ($tipler as $tip) {
            $esik = (int) $tip['depo_kritik_stok'];
            $adet = (int) ($bakiyeler['depo'][0][(int) $tip['id']] ?? 0);
            if ($esik > 0 && $adet <= $esik) {
                $sonuc['depo'][] = $this->kritikSatiri($tip, $adet, $esik);
            }
        }

        foreach ($this->stokSahipleri() as $sahip) {
            if ($sahip['uyeler'] === '') {
                continue;
            }
            $sahipTipi = $sahip['sahip_tipi'];
            $sahipId = (int) $sahip['sahip_id'];
            $eksikler = [];
            foreach ($tipler as $tip) {
                $esik = (int) $tip['ekip_kritik_stok'];
                if ($esik <= 0 || !isset($bakiyeler[$sahipTipi][$sahipId][(int) $tip['id']])) {
                    continue;
                }
                $adet = (int) $bakiyeler[$sahipTipi][$sahipId][(int) $tip['id']];
                if ($adet <= $esik) {
                    $eksikler[] = $this->kritikSatiri($tip, $adet, $esik);
                }
            }
            if ($eksikler) {
                $sonuc['ekipler'][] = [
                    'ekip_id' => $this->sahipAnahtari($sahipTipi, $sahipId),
                    'sahip_tipi' => $sahipTipi,
                    'sahip_id' => $sahipId,
                    'ekip_kodu' => $sahip['ekip_kodu'],
                    'uyeler' => $sahip['uyeler'],
                    'eksikler' => $eksikler,
                ];
            }
        }

        $sonuc['toplam'] = count($sonuc['depo']) + array_sum(array_map(fn($e) => count($e['eksikler']), $sonuc['ekipler']));
        return $sonuc;
    }

    public function ekipKritikleri(int $ekipId): array
    {
        $bakiyeler = $this->ekipBakiyeleri($ekipId);
        $sonuc = [];
        foreach ((new AparatTipiModel())->listele(true) as $tip) {
            $esik = (int) $tip['ekip_kritik_stok'];
            if ($esik <= 0 || !isset($bakiyeler[(int) $tip['id']])) {
                continue;
            }
            $adet = (int) $bakiyeler[(int) $tip['id']];
            if ($adet <= $esik) {
                $sonuc[(int) $tip['id']] = $this->kritikSatiri($tip, $adet, $esik);
            }
        }
        return $sonuc;
    }

    private function kritikSatiri(array $tip, int $adet, int $esik): array
    {
        return [
            'aparat_tip_id' => (int) $tip['id'],
            'aparat_adi' => $tip['ad'],
            'adet' => $adet,
            'esik' => $esik,
            'seviye' => $adet <= 0 ? 'bitti' : 'azaldi',
        ];
    }

    /**
     * Sahada takılı aparatların abone bazlı dökümü (kaç gündür takılı).
     */
    public function sahadaTakililar(?int $aparatTipId = null, int $minGun = 0): array
    {
        $sql = "SELECT i.id, i.abone_no, i.sayac_no, i.abone_adi, i.ilce, i.mahalle,
                       i.tarih, i.adet, i.aparat_tip_id, t.ad AS aparat_adi,
                       ek.tur_adi AS ekip_adi, p.adi_soyadi AS personel_adi,
                       DATEDIFF(CURDATE(), i.tarih) AS gun_sayisi
                FROM kesme_acma_islem i
                LEFT JOIN aparat_tipleri t ON t.id = i.aparat_tip_id
                LEFT JOIN tanimlamalar ek ON ek.id = i.ekip_id
                LEFT JOIN personel p ON p.id = i.personel_id
                WHERE i.firma_id = ?
                  AND i.islem_tipi = 'kesme'
                  AND i.durum = 'aktif'
                  AND i.silinme_tarihi IS NULL
                  AND i.aparatsiz = 0
                  AND i.abone_no IS NOT NULL AND i.abone_no <> ''
                  AND NOT EXISTS (
                        SELECT 1 FROM kesme_acma_islem a
                        WHERE a.firma_id = i.firma_id
                          AND a.abone_no = i.abone_no
                          AND a.islem_tipi = 'acma'
                          AND a.durum = 'aktif'
                          AND a.silinme_tarihi IS NULL
                          AND a.tarih >= i.tarih
                  )";

        $parametreler = [$this->firmaId()];

        if ($aparatTipId) {
            $sql .= " AND i.aparat_tip_id = ?";
            $parametreler[] = $aparatTipId;
        }
        if ($minGun > 0) {
            $sql .= " AND DATEDIFF(CURDATE(), i.tarih) >= ?";
            $parametreler[] = $minGun;
        }

        $sql .= " ORDER BY i.tarih ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($parametreler);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
