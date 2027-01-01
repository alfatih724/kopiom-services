<?php

namespace Tests\Feature;

use App\Services\QrisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QrisDinamis\Exception\InvalidQrisException;
use QrisDinamis\Qris;
use RuntimeException;
use Tests\TestCase;

class QrisServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['kopiom.qris.static' => '']);
    }

    public function test_amount_is_locked_and_merchant_unchanged(): void
    {
        $qris = app(QrisService::class);
        $data = Qris::parse($qris->forAmount(35963));

        $this->assertTrue($data->isDynamic());
        $this->assertSame('35963', $data->amount);
        $this->assertSame($qris->merchant()->nmid(), $data->nmid());
        $this->assertNull($data->tipIndicator, 'tidak boleh ada biaya tambahan untuk pelanggan');
    }

    /** Checksum berawalan nol merusak sebagian konverter QRIS lain. */
    public function test_checksum_is_valid_for_every_amount_including_leading_zero_ones(): void
    {
        $qris = app(QrisService::class);
        $leadingZero = 0;
        for ($amount = 9901; $amount <= 13000; $amount++) {
            $payload = $qris->forAmount($amount);
            $this->assertSame($this->referenceCrc(substr($payload, 0, -4)), substr($payload, -4));
            $leadingZero += str_starts_with(substr($payload, -4), '00') ? 1 : 0;
        }
        $this->assertGreaterThan(0, $leadingZero);
    }

    public function test_corrupted_store_qris_is_rejected(): void
    {
        $valid = Qris::convert(app(QrisService::class)->forAmount(1000), 1000);
        config(['kopiom.qris.static' => str_replace('KOPI OM', 'KOPI UM', $valid)]);

        $this->expectException(InvalidQrisException::class);
        app(QrisService::class)->forAmount(1000);
    }

    public function test_demo_qris_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        app(QrisService::class)->forAmount(1000);
    }

    /** Implementasi terpisah (berbasis tabel) supaya library tidak menguji dirinya sendiri. */
    private function referenceCrc(string $data): string
    {
        static $table = null;
        $table ??= array_map(function (int $byte) {
            $r = $byte << 8;
            for ($i = 0; $i < 8; $i++) {
                $r = ($r << 1) ^ ($r & 0x8000 ? 0x1021 : 0);
            }

            return $r & 0xFFFF;
        }, range(0, 255));
        $crc = 0xFFFF;
        foreach (unpack('C*', $data) as $byte) {
            $crc = (($crc << 8) & 0xFFFF) ^ $table[(($crc >> 8) ^ $byte) & 0xFF];
        }

        return sprintf('%04X', $crc);
    }
}
