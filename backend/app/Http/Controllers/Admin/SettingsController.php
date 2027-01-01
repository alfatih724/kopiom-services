<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\QrisService;
use App\Services\StoreSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use QrisDinamis\Exception\InvalidQrisException;
use QrisDinamis\Qris;

class SettingsController extends Controller
{
    public function __construct(private StoreSettings $settings, private QrisService $qris) {}

    public function show(): array
    {
        $merchant = $this->qris->isDemo() ? null : $this->qris->merchant();

        return [
            'store' => $this->settings->only([...StoreSettings::PUBLIC, 'payment_minutes']),
            'qris' => $merchant ? ['merchant' => $merchant->merchantName, 'city' => $merchant->merchantCity, 'nmid' => $merchant->nmid()] : null,
        ];
    }

    public function update(Request $request): array
    {
        $this->settings->save($request->validate([
            'name' => ['required', 'string', 'max:60'],
            'address' => ['present', 'nullable', 'string', 'max:255'],
            'maps_url' => ['present', 'nullable', 'string', 'max:500', 'url:https'],
            'phone' => ['required', 'string', 'regex:/^(\+?62|0)\d{8,13}$/'],
            'hours' => ['present', 'nullable', 'string', 'max:120'],
            'accepting_orders' => ['required', 'boolean'],
            'payment_minutes' => ['required', 'integer', 'between:5,180'],
        ]));

        return $this->show();
    }

    /** QRIS menentukan ke mana uang pelanggan pergi, jadi kata sandi diminta lagi. */
    public function updateQris(Request $request): array
    {
        $data = $request->validate(['payload' => ['required', 'string', 'max:600'], 'password' => ['required', 'current_password:sanctum']]);
        $payload = trim($data['payload']);
        try {
            $merchant = Qris::parse($payload);
        } catch (InvalidQrisException) {
            throw ValidationException::withMessages(['payload' => 'Teks ini bukan QRIS yang valid. Salin ulang seluruh hasil scan, diawali 000201.']);
        }
        if (! $merchant->isStatic()) {
            throw ValidationException::withMessages(['payload' => 'Ini QRIS dinamis untuk sekali bayar. Pakai QRIS statis dari stiker toko.']);
        }
        $this->settings->save(['qris_static' => $payload]);

        return $this->show();
    }
}
