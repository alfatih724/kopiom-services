<?php

namespace App\Services;

use App\Models\Setting;

/** Pengaturan toko: nilai dari halaman admin, atau nilai awal dari config bila belum pernah disimpan. */
class StoreSettings
{
    /** kunci => alamat nilai awalnya di config */
    private const DEFAULTS = [
        'name' => 'kopiom.store.name',
        'address' => 'kopiom.store.address',
        'maps_url' => 'kopiom.store.maps_url',
        'phone' => 'kopiom.store.phone',
        'hours' => 'kopiom.store.hours',
        'accepting_orders' => 'kopiom.store.accepting_orders',
        'payment_minutes' => 'kopiom.order.payment_minutes',
        'qris_static' => 'kopiom.qris.static',
    ];

    public const PUBLIC = ['name', 'address', 'maps_url', 'phone', 'hours', 'accepting_orders'];

    /** @var array<string, string|null>|null */
    private ?array $saved = null;

    public function get(string $key): mixed
    {
        $this->saved ??= Setting::pluck('value', 'key')->all();

        return array_key_exists($key, $this->saved)
            ? json_decode((string) $this->saved[$key], true)
            : config(self::DEFAULTS[$key]);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        return array_combine($keys, array_map($this->get(...), $keys));
    }

    /** @param array<string, mixed> $values */
    public function save(array $values): void
    {
        foreach (array_intersect_key($values, self::DEFAULTS) as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        }
        $this->saved = null;
    }
}
