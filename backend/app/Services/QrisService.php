<?php

namespace App\Services;

use QrisDinamis\Converter;
use QrisDinamis\Crc16;
use QrisDinamis\Qris;
use QrisDinamis\QrisData;
use QrisDinamis\Tlv;
use RuntimeException;

/**
 * Membuat QRIS dinamis dari QRIS statis toko dengan library dhank77/qris-dinamis.
 *
 * Nominal terkunci di QR, tetapi library ini tidak tahu kapan uang masuk.
 * Pelunasan dipastikan oleh kasir atau webhook (lihat OrderService).
 */
class QrisService
{
    public function __construct(private StoreSettings $settings) {}

    public function isDemo(): bool
    {
        return $this->configured() === '';
    }

    public function forAmount(int $amount): string
    {
        // Tanpa biaya tambahan: MDR ditanggung merchant, tidak boleh dibebankan ke pelanggan.
        return Qris::convert($this->staticPayload(), $amount);
    }

    public function merchant(): QrisData
    {
        return Qris::parse($this->staticPayload());
    }

    private function configured(): string
    {
        return trim((string) $this->settings->get('qris_static'));
    }

    private function staticPayload(): string
    {
        if (! $this->isDemo()) {
            return $this->configured();
        }
        if (app()->isProduction()) {
            throw new RuntimeException('QRIS_STATIC belum diisi.');
        }

        return $this->demoPayload();
    }

    /** Struktur valid, tetapi merchant-nya fiktif sehingga tidak bisa dibayar. */
    private function demoPayload(): string
    {
        $body = Converter::buildTlvString([
            Tlv::make('00', '01'),
            Tlv::make('01', '11'),
            new Tlv('26', '', 0, '', [
                Tlv::make('00', 'ID.DEMO.WWW'), Tlv::make('01', '936000000000000000'),
                Tlv::make('02', 'DEMO'), Tlv::make('03', 'UMI'),
            ]),
            new Tlv('51', '', 0, '', [
                Tlv::make('00', 'ID.CO.QRIS.WWW'), Tlv::make('02', 'ID0000000000000'), Tlv::make('03', 'UMI'),
            ]),
            Tlv::make('52', '5814'),
            Tlv::make('53', '360'),
            Tlv::make('58', 'ID'),
            Tlv::make('59', 'KOPI OM DEMO'),
            Tlv::make('60', 'JAKARTA'),
            Tlv::make('61', '10110'),
        ]).'6304';

        return $body.Crc16::calculate($body);
    }
}
