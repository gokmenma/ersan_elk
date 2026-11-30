<?php

namespace App\Service;

use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class IkIlanQrService
{
    private const KOK = __DIR__ . '/../../';
    private const VARSAYILAN_LOGO = 'assets/images/logo.png';

    public static function logoYolu(?string $firmaLogoYolu): ?string
    {
        $adaylar = [];
        $firmaLogoYolu = trim((string) $firmaLogoYolu);
        if ($firmaLogoYolu !== '') {
            $adaylar[] = ltrim($firmaLogoYolu, '/');
        }
        $adaylar[] = self::VARSAYILAN_LOGO;

        $kok = realpath(self::KOK);
        foreach ($adaylar as $aday) {
            $yol = realpath(self::KOK . $aday);
            if ($kok !== false && $yol !== false && strpos($yol, $kok . DIRECTORY_SEPARATOR) === 0 && is_file($yol)) {
                return $yol;
            }
        }
        return null;
    }

    public static function png(string $link, ?string $logoDosyasi, int $boyut = 1200): string
    {
        $secenekler = new QROptions([
            'version' => QRCode::VERSION_AUTO,
            'outputType' => QRCode::OUTPUT_IMAGE_PNG,
            'eccLevel' => QRCode::ECC_H,
            'scale' => 20,
            'quietzoneSize' => 3,
            'outputBase64' => false,
            'imageBase64' => false,
            'returnResource' => true,
        ]);
        $kaynak = (new QRCode($secenekler))->render($link);
        if (!self::gorselMi($kaynak)) {
            throw new \RuntimeException('QR görseli üretilemedi.');
        }

        $tuval = imagecreatetruecolor($boyut, $boyut);
        imagefill($tuval, 0, 0, imagecolorallocate($tuval, 255, 255, 255));
        imagecopyresampled($tuval, $kaynak, 0, 0, 0, 0, $boyut, $boyut, imagesx($kaynak), imagesy($kaynak));
        imagedestroy($kaynak);

        if ($logoDosyasi !== null) {
            self::logoYerlestir($tuval, $logoDosyasi, $boyut);
        }

        ob_start();
        imagepng($tuval, null, 6);
        $icerik = (string) ob_get_clean();
        imagedestroy($tuval);
        return $icerik;
    }

    private static function gorselMi($nesne): bool
    {
        return is_resource($nesne) || (is_object($nesne) && get_class($nesne) === 'GdImage');
    }

    private static function logoYerlestir($tuval, string $logoDosyasi, int $boyut): void
    {
        $bilgi = @getimagesize($logoDosyasi);
        if (!$bilgi || !in_array($bilgi[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            return;
        }
        $logo = $bilgi[2] === IMAGETYPE_PNG ? @imagecreatefrompng($logoDosyasi) : @imagecreatefromjpeg($logoDosyasi);
        if (!$logo) {
            return;
        }

        $kutu = (int) round($boyut * 0.22);
        $kenar = (int) round($kutu * 0.12);
        $ic = $kutu - 2 * $kenar;
        $oran = min($ic / imagesx($logo), $ic / imagesy($logo));
        $lw = max(1, (int) round(imagesx($logo) * $oran));
        $lh = max(1, (int) round(imagesy($logo) * $oran));

        $x0 = (int) round(($boyut - $kutu) / 2);
        $beyaz = imagecolorallocate($tuval, 255, 255, 255);
        imagefilledrectangle($tuval, $x0, $x0, $x0 + $kutu - 1, $x0 + $kutu - 1, $beyaz);

        imagealphablending($tuval, true);
        imagecopyresampled(
            $tuval,
            $logo,
            (int) round(($boyut - $lw) / 2),
            (int) round(($boyut - $lh) / 2),
            0,
            0,
            $lw,
            $lh,
            imagesx($logo),
            imagesy($logo)
        );
        imagedestroy($logo);
    }

    public static function dosyaAdi(string $baslik): string
    {
        $sade = strtr($baslik, ['İ' => 'I', 'ı' => 'i', 'Ş' => 'S', 'ş' => 's', 'Ğ' => 'G', 'ğ' => 'g', 'Ü' => 'U', 'ü' => 'u', 'Ö' => 'O', 'ö' => 'o', 'Ç' => 'C', 'ç' => 'c']);
        $sade = trim(preg_replace('/[^A-Za-z0-9]+/', '-', $sade), '-');
        return 'is-ilani-qr-' . ($sade !== '' ? strtolower(substr($sade, 0, 60)) : 'ilan') . '.png';
    }
}
