<?php

use App\Model\BordroPersonelModel;
use PHPUnit\Framework\TestCase;

final class BordroHaftaTatiliGunSayisiTest extends TestCase
{
    private function dagilim(array $htc, array $izinler, ?string $giris = null, int $toplam = 30, int $ucretli = 0): array
    {
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetchAll')->willReturn([]);
        $pdo = $this->createMock(PDO::class);
        $pdo->method('prepare')->willReturn($stmt);
        $model = $this->getMockBuilder(BordroPersonelModel::class)->disableOriginalConstructor()
            ->onlyMethods(['getOzelCalismaTarihleri'])->getMock();
        $model->method('getOzelCalismaTarihleri')->willReturn($htc);
        $model->db = $pdo;
        $satirlar = array_map(static fn(array $i): object => (object) [
            'personel_id' => 1, 'baslangic_tarihi' => $i[1], 'bitis_tarihi' => $i[2] ?? $i[1],
            'onay_durumu' => $i[3] ?? 'Onaylandı', 'grup' => 'izin_turu', 'kisa_kod' => $i[0],
        ], $izinler);
        (new ReflectionProperty(BordroPersonelModel::class, 'izinlerBulkCache'))
            ->setValue($model, ['2026-11-01|2026-11-30' => [1 => $satirlar]]);

        return array_values($model->getResmiGunDagilimi(1, '2026-11-01', '2026-11-30', $giris, null, $toplam, $ucretli, 0));
    }

    public function testKayitYokkenTumPazarlarSayilir(): void
    {
        self::assertSame([25, 5], $this->dagilim([], []));
    }

    public function testTekHtcDigerPazarlariSilmez(): void
    {
        self::assertSame([25, 5], $this->dagilim(['2026-11-29'], [['HTÇ', '2026-11-29']]));
    }

    public function testHaftaIciHtKaydiPazarlaraEklenir(): void
    {
        self::assertSame([24, 6], $this->dagilim([], [['HT', '2026-11-04']]));
    }

    public function testPazaraDenkGelenBaskaKayitHaftaTatiliSayilmaz(): void
    {
        self::assertSame([24, 4], $this->dagilim([], [['Üİ', '2026-11-07', '2026-11-08']], null, 30, 2));
        self::assertSame([25, 5], $this->dagilim([], [['Üİ', '2026-11-08', null, 'Reddedildi']]));
    }

    public function testIseGiristenOncekiPazarlarSayilmaz(): void
    {
        self::assertSame([10, 2], $this->dagilim([], [], '2026-11-19', 12));
    }
}
