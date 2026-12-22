<?php
namespace App\Helper;

final class MpdfOnbellek
{
    public static function onar(string $tempDir): void
    {
        foreach (glob($tempDir . '/mpdf/ttfontdata/*.mtx.json') ?: [] as $mtx) {
            $kok = substr($mtx, 0, -strlen('.mtx.json'));
            $font = json_decode((string) file_get_contents($mtx), true);
            $ekler = ['.cw.dat', '.gid.dat'];
            if (!empty($font['useOTL'])) array_push($ekler, '.GSUBGPOStables.dat', '.GDEFdata.json', '.GSUBdata.json', '.GPOSdata.json');
            foreach ($ekler as $ek) {
                if (!is_file($kok . $ek) || filesize($kok . $ek) === 0) {
                    unlink($mtx);
                    break;
                }
            }
        }
    }
}
