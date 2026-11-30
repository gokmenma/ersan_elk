<?php

namespace App\Service;

use App\Helper\Security;
use App\Model\PersonelEvrakModel;
use App\Model\PersonelKarsilamaModel;
use App\Model\PersonelModel;
use PDO;
use Throwable;

class KarsilamaAdayAktarService
{
    public function aktar(int $firmaId, int $basvuruId, int $personelId): int
    {
        $Karsilama = new PersonelKarsilamaModel();
        $db = $Karsilama->getDb();
        $kok = dirname(__DIR__, 2);
        $aktarilan = 0;

        $stmt = $db->prepare("SELECT * FROM personel_karsilama_mesajlari
            WHERE firma_id = :firma_id AND basvuru_id = :basvuru_id AND personel_id = 0 AND is_active = 1 AND deleted_at IS NULL");
        $stmt->execute(['firma_id' => $firmaId, 'basvuru_id' => $basvuruId]);
        $kayitlar = $stmt->fetchAll(PDO::FETCH_OBJ);
        if (!$kayitlar) {
            return 0;
        }

        $Evrak = new PersonelEvrakModel();
        $hedefDizin = $kok . '/uploads/personel_evraklar/' . $personelId . '/';

        foreach ($kayitlar as $kayit) {
            $dosyalar = $db->prepare("SELECT * FROM personel_karsilama_yuklemeleri
                WHERE karsilama_id = :id AND durum = 'basarili' AND is_active = 1 AND dosya_adi IS NOT NULL AND evrak_id IS NULL");
            $dosyalar->execute(['id' => (int) $kayit->id]);
            foreach ($dosyalar->fetchAll(PDO::FETCH_OBJ) as $y) {
                $kaynak = $kok . '/uploads/ik_basvuru_evrak/' . $firmaId . '/' . (int) $kayit->id . '/' . basename((string) $y->dosya_adi);
                $kopya = null;
                try {
                    if (!is_file($kaynak)) {
                        continue;
                    }
                    if (!is_dir($hedefDizin) && !@mkdir($hedefDizin, 0733, true) && !is_dir($hedefDizin)) {
                        continue;
                    }
                    $kopya = $hedefDizin . basename((string) $y->dosya_adi);
                    if (!@copy($kaynak, $kopya)) {
                        $kopya = null;
                        continue;
                    }
                    $sifreli = $Evrak->saveWithAttr([
                        'id' => 0,
                        'personel_id' => $personelId,
                        'evrak_adi' => mb_substr((string) $y->madde_adi, 0, 255, 'UTF-8'),
                        'evrak_turu' => $y->evrak_turu ?: 'diger',
                        'dosya_adi' => basename((string) $y->dosya_adi),
                        'orijinal_dosya_adi' => mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u', '', (string) $y->madde_adi) ?: 'evrak', 0, 100, 'UTF-8'),
                        'dosya_boyutu' => (int) $y->dosya_boyutu,
                        'dosya_tipi' => $y->dosya_tipi,
                        'aciklama' => 'Aday olarak karşılama bağlantısından yüklendi (Başvuru ID: ' . $basvuruId . '). İnceleme bekliyor.',
                        'yukleyen_id' => null,
                    ]);
                    $evrakId = (int) Security::decrypt((string) $sifreli);
                    if ($evrakId > 0) {
                        $up = $db->prepare("UPDATE personel_karsilama_yuklemeleri SET evrak_id = :evrak, personel_id = :pid WHERE id = :id");
                        $up->execute(['evrak' => $evrakId, 'pid' => $personelId, 'id' => (int) $y->id]);
                        $aktarilan++;
                    }
                } catch (Throwable $e) {
                    error_log('KarsilamaAdayAktarService dosya aktarılamadı: ' . $e->getMessage());
                    if ($kopya !== null && is_file($kopya)) {
                        @unlink($kopya);
                    }
                }
            }

            $iban = PersonelKarsilamaModel::adayIban($kayit);
            if ($iban !== '') {
                try {
                    $PersonelModel = new PersonelModel();
                    $personel = $PersonelModel->find($personelId);
                    if ($personel && trim((string) ($personel->iban_numarasi ?? '')) === '') {
                        $guncelle = ['id' => $personelId, 'iban_numarasi' => $iban];
                        $banka = PersonelKarsilamaModel::bankaAdi($iban);
                        if ($banka !== null && trim((string) ($personel->banka ?? '')) === '') {
                            $guncelle['banka'] = $banka;
                        }
                        $PersonelModel->saveWithAttr($guncelle);
                    }
                } catch (Throwable $e) {
                    error_log('KarsilamaAdayAktarService IBAN aktarılamadı: ' . $e->getMessage());
                }
            }

            $son = $db->prepare("UPDATE personel_karsilama_yuklemeleri SET personel_id = :pid WHERE karsilama_id = :id");
            $son->execute(['pid' => $personelId, 'id' => (int) $kayit->id]);
            $bag = $db->prepare("UPDATE personel_karsilama_mesajlari SET personel_id = :pid WHERE id = :id");
            $bag->execute(['pid' => $personelId, 'id' => (int) $kayit->id]);
        }

        return $aktarilan;
    }
}
