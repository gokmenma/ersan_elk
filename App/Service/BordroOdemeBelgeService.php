<?php

namespace App\Service;

use App\Helper\Security;
use App\Model\BordroOdemeBelgeModel;
use App\Model\SystemLogModel;
use DomainException;
use RuntimeException;

class BordroOdemeBelgeService
{
    public const KLASOR = 'uploads/bordro-odeme-belgeleri';
    public const MAKS_BOYUT = 15 * 1024 * 1024;
    public const MAKS_ADET = 10;
    public const ONIZLENEBILIR = ['application/pdf', 'image/jpeg', 'image/png'];

    private const TIPLER = [
        'pdf' => ['application/pdf', ['application/pdf']],
        'jpg' => ['image/jpeg', ['image/jpeg']],
        'jpeg' => ['image/jpeg', ['image/jpeg']],
        'png' => ['image/png', ['image/png']],
        'xlsx' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        ],
        'xls' => [
            'application/vnd.ms-excel',
            ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2', 'application/octet-stream', 'text/html', 'text/xml', 'text/plain'],
        ],
        'csv' => ['text/csv', ['text/csv', 'text/plain', 'application/csv']],
        'txt' => ['text/plain', ['text/plain', 'text/csv', 'application/csv']],
    ];

    private BordroOdemeBelgeModel $model;
    private string $kok;

    public function __construct(private int $firmaId, private int $kullaniciId)
    {
        $this->model = new BordroOdemeBelgeModel();
        $this->kok = dirname(__DIR__, 2);
    }

    public static function kabulEdilenUzantilar(): array
    {
        return array_keys(self::TIPLER);
    }

    public function listele(int $donemId): array
    {
        $donem = $this->donem($donemId);
        $belgeler = array_map(static fn(object $b): array => [
            'token' => Security::encrypt((int) $b->id),
            'tur' => $b->belge_turu,
            'tur_adi' => BordroOdemeBelgeModel::TURLER[$b->belge_turu] ?? $b->belge_turu,
            'odeme_tarihi' => $b->odeme_tarihi ? date('d.m.Y', strtotime($b->odeme_tarihi)) : '',
            'aciklama' => (string) $b->aciklama,
            'dosya_adi' => $b->dosya_adi,
            'boyut' => (int) $b->dosya_boyutu,
            'onizlenebilir' => in_array($b->mime_tipi, self::ONIZLENEBILIR, true),
            'yukleyen' => (string) $b->yukleyen,
            'yukleme_tarihi' => date('d.m.Y H:i', strtotime($b->created_at)),
        ], $this->model->listele($this->firmaId, $donemId));

        return ['kapali' => (int) $donem->kapali_mi === 1, 'belgeler' => $belgeler];
    }

    public function yukle(int $donemId, array $girdi, array $files): int
    {
        $donem = $this->donem($donemId);
        if ((int) $donem->kapali_mi !== 1) {
            throw new DomainException('Ödeme belgesi yalnız kapatılmış döneme yüklenebilir.');
        }

        $bilgi = $this->bilgiDogrula($girdi);
        $dosyalar = $this->dosyalariDogrula($donemId, $files);
        $yazilanlar = [];

        try {
            foreach ($dosyalar as &$dosya) {
                $dosya['yol'] = $this->diskeYaz($dosya['icerik']);
                $yazilanlar[] = $dosya['yol'];
                unset($dosya['icerik']);
            }
            unset($dosya);
            $this->model->topluKaydet($this->firmaId, $donemId, $this->kullaniciId, $bilgi, $dosyalar);
        } catch (\Throwable $e) {
            foreach ($yazilanlar as $yol) {
                @unlink($this->kok . '/' . $yol);
            }
            throw $e;
        }

        $this->log(
            'Bordro Ödeme Belgesi Yükleme',
            sprintf(
                '%s dönemine (ID: %d) %s yüklendi: %s',
                $donem->donem_adi,
                $donemId,
                BordroOdemeBelgeModel::TURLER[$bilgi['belge_turu']],
                implode(', ', array_column($dosyalar, 'adi'))
            )
        );

        return count($dosyalar);
    }

    public function sil(int $belgeId): void
    {
        $belge = $this->model->bul($this->firmaId, $belgeId);
        if (!$belge || !$this->model->pasifYap($this->firmaId, $belgeId, $this->kullaniciId)) {
            throw new DomainException('Belge bulunamadı.');
        }
        $this->log(
            'Bordro Ödeme Belgesi Silme',
            sprintf('Ödeme belgesi silindi: %s (Belge ID: %d, Dönem ID: %d)', $belge->dosya_adi, $belgeId, $belge->donem_id)
        );
    }

    public function oku(int $belgeId): array
    {
        $belge = $this->model->bul($this->firmaId, $belgeId);
        if (!$belge) {
            throw new DomainException('Belge bulunamadı.');
        }
        $klasor = realpath($this->kok . '/' . self::KLASOR);
        $yol = realpath($this->kok . '/' . $belge->dosya_yolu);
        if (!$klasor || !$yol || !str_starts_with($yol, $klasor . DIRECTORY_SEPARATOR) || !is_file($yol)) {
            throw new DomainException('Belge dosyası bulunamadı.');
        }
        $sifreli = file_get_contents($yol);
        if ($sifreli === false) {
            throw new RuntimeException('Belge dosyası okunamadı: ' . $belgeId);
        }
        $this->log(
            'Bordro Ödeme Belgesi Görüntüleme',
            sprintf('Ödeme belgesi açıldı: %s (Belge ID: %d)', $belge->dosya_adi, $belgeId),
            SystemLogModel::LEVEL_INFO
        );

        return ['belge' => $belge, 'icerik' => Security::decryptFile($sifreli)];
    }

    private function donem(int $donemId): object
    {
        $donem = $this->model->donem($this->firmaId, $donemId);
        if (!$donem) {
            throw new DomainException('Dönem bulunamadı.');
        }
        return $donem;
    }

    private function bilgiDogrula(array $girdi): array
    {
        $tur = (string) ($girdi['belge_turu'] ?? '');
        if (!isset(BordroOdemeBelgeModel::TURLER[$tur])) {
            throw new DomainException('Belge türünü seçin.');
        }

        $tarihMetni = trim((string) ($girdi['odeme_tarihi'] ?? ''));
        $tarih = null;
        if ($tarihMetni !== '') {
            $nesne = \DateTimeImmutable::createFromFormat('!d.m.Y', $tarihMetni);
            if (!$nesne || $nesne->format('d.m.Y') !== $tarihMetni) {
                throw new DomainException('Ödeme tarihi geçersiz.');
            }
            $tarih = $nesne->format('Y-m-d');
        }

        $aciklama = trim((string) ($girdi['aciklama'] ?? ''));

        return [
            'belge_turu' => $tur,
            'odeme_tarihi' => $tarih,
            'aciklama' => $aciklama === '' ? null : mb_substr($aciklama, 0, 255, 'UTF-8'),
        ];
    }

    private function dosyalariDogrula(int $donemId, array $files): array
    {
        $adlar = $files['name'] ?? null;
        if (!is_array($adlar) || !$adlar || ($files['error'][0] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new DomainException('Yüklenecek dosyayı seçin.');
        }
        if (count($adlar) > self::MAKS_ADET) {
            throw new DomainException('Tek seferde en fazla ' . self::MAKS_ADET . ' dosya yüklenebilir.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $sonuc = [];
        foreach ($adlar as $i => $hamAd) {
            $ad = mb_substr(basename(str_replace('\\', '/', (string) $hamAd)), -255, null, 'UTF-8');
            $hata = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            $boyut = (int) ($files['size'][$i] ?? 0);
            $gecici = (string) ($files['tmp_name'][$i] ?? '');

            if (in_array($hata, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $boyut > self::MAKS_BOYUT) {
                throw new DomainException($ad . ': dosya en fazla 15 MB olabilir.');
            }
            if ($hata !== UPLOAD_ERR_OK || !is_uploaded_file($gecici)) {
                throw new DomainException($ad . ': dosya yüklenemedi, tekrar deneyin.');
            }
            if ($boyut === 0) {
                throw new DomainException($ad . ': dosya boş.');
            }

            $uzanti = strtolower(pathinfo($ad, PATHINFO_EXTENSION));
            $mime = (string) $finfo->file($gecici);
            if (!isset(self::TIPLER[$uzanti]) || !in_array($mime, self::TIPLER[$uzanti][1], true)) {
                throw new DomainException($ad . ': yalnız PDF, JPG, PNG, Excel, CSV veya TXT dosyası yüklenebilir.');
            }

            $icerik = file_get_contents($gecici);
            if ($icerik === false) {
                throw new RuntimeException('Yüklenen geçici dosya okunamadı.');
            }
            $hash = hash('sha256', $icerik);
            if (isset($sonuc[$hash]) || $this->model->ayniDosya($this->firmaId, $donemId, $hash)) {
                throw new DomainException($ad . ': bu dosya döneme zaten eklenmiş.');
            }

            $sonuc[$hash] = [
                'adi' => $ad,
                'mime' => self::TIPLER[$uzanti][0],
                'boyut' => $boyut,
                'hash' => $hash,
                'icerik' => $icerik,
            ];
        }

        return array_values($sonuc);
    }

    private function diskeYaz(string $icerik): string
    {
        $klasor = $this->kok . '/' . self::KLASOR;
        if (!is_dir($klasor) && !mkdir($klasor, 0770, true) && !is_dir($klasor)) {
            throw new RuntimeException('Ödeme belgesi dizini oluşturulamadı.');
        }
        $yol = self::KLASOR . '/' . bin2hex(random_bytes(20)) . '.enc';
        $sifreli = Security::encryptFile($icerik);
        if (file_put_contents($this->kok . '/' . $yol, $sifreli, LOCK_EX) !== strlen($sifreli)) {
            @unlink($this->kok . '/' . $yol);
            throw new RuntimeException('Ödeme belgesi diske yazılamadı.');
        }
        return $yol;
    }

    private function log(string $islem, string $aciklama, int $seviye = SystemLogModel::LEVEL_IMPORTANT): void
    {
        (new SystemLogModel())->logAction($this->kullaniciId, $islem, $aciklama, $seviye);
    }
}
