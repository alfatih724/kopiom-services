<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    private const EXTRA_SHOT = ['code' => 'extra_shot', 'name' => 'Extra shot', 'price' => 4000];

    private const MILK = '#FBF5EA';

    /**
     * Menu dari frontend/assets/poster/daftar-menu-terbaru.webp. Menjalankan seeder lagi mengembalikan harga ke daftar ini.
     *
     * `visual` mengatur minuman 3D: lapisan dari dasar ke atas (jumlah height sekitar 0.9),
     * `marble` seberapa bercampur, `streak` warna sirup di dinding cup, `topping`, dan
     * `print` warna logo di cup: 'gelap' atau 'emas'.
     */
    public function run(): void
    {
        $this->admin();

        $sweet = 'Sweet Coffee Variant';
        $classic = 'Classic Coffee Variant';
        $non = 'Non Coffee Variant';
        $crumble = '#B9753A';

        $aren = ['layers' => [['#1C0D07', .07], ['#F1DFC6', .57], ['#BE8044', .25]], 'marble' => .5, 'streak' => '#B55A12'];
        $spanish = ['layers' => [['#F6E7C6', .16], ['#D9B083', .4], ['#8A5230', .33]], 'marble' => .25];
        $americano = ['layers' => [['#2A130A', .5], ['#4A2413', .39]], 'marble' => .15, 'print' => 'emas'];
        $latte = ['layers' => [[self::MILK, .3], ['#CFA077', .36], ['#8F5A35', .23]], 'marble' => .3];

        $cups = [
            [$sweet, 'kopi-susu-aren', 'Kopi Susu Aren', 17000, '1 shot espresso, gula aren, susu UHT, creamer', 'Aren', '#280B0B', $aren],
            [$sweet, 'spanish-latte', 'Spanish Latte', 16000, '1 shot espresso, kental manis, susu UHT', 'Spanish', '#DDB98C', $spanish],
            [$sweet, 'salty-caramel-cream', 'Salty Caramel Cream', 18000, '1 shot espresso, caramel syrup, salt, susu UHT, creamer, crumble', 'Caramel', '#C26A25',
                ['layers' => [[self::MILK, .32], ['#AD6226', .36], ['#F4E5CC', .21]], 'marble' => .32, 'topping' => $crumble]],
            [$sweet, 'butterscotch-creamy-latte', 'Butterscotch Creamy Latte', 18000, '1 shot espresso, butterscotch syrup, susu UHT, creamer, crumble', 'Butterscotch', '#E7AC4E',
                ['layers' => [['#D9922E', .08], [self::MILK, .26], ['#C08A4C', .34], ['#F6EAD3', .21]], 'marble' => .32, 'topping' => $crumble]],
            [$sweet, 'vanilla-creamy-latte', 'Vanilla Creamy Latte', 18000, '1 shot espresso, vanilla syrup, susu UHT, creamer, crumble', 'Vanilla', '#EBD6B4',
                ['layers' => [[self::MILK, .32], ['#BD7A38', .34], ['#FCF7EC', .23]], 'marble' => .28, 'topping' => '#2A1813']],
            [$classic, 'americano', 'Americano', 12000, '1 shot espresso, air', 'Americano', '#A8582C', $americano],
            [$classic, 'cappuchino', 'Cappuchino', 16000, '1 shot espresso, susu segar', 'Cappuchino', '#6B3A22',
                ['layers' => [['#8C5836', .5], ['#C99A6C', .17], ['#F5EBDB', .22]], 'marble' => .2]],
            [$classic, 'creamy-latte', 'Creamy Latte', 16000, '1 shot espresso, susu UHT, creamer', 'Creamy', '#D3A77C', $latte],
            [$non, 'matcha-aren-latte', 'Matcha Aren Latte', 18000, 'Pure matcha, creamer, gula aren, susu UHT', 'Matcha', '#7E9A45',
                ['layers' => [['#1C0D07', .08], ['#F3EEDC', .4], ['#8DAE3F', .41]], 'marble' => .34, 'streak' => '#B55A12', 'print' => 'gelap']],
            [$non, 'dirty-hazelnut-choco', 'Dirty Hazelnut Choco', 18000, 'Choco powder, creamer, syrup, susu UHT, SKM', 'Hazelnut', '#4C2517',
                ['layers' => [['#5A3A1E', .05], ['#F1EBE1', .31], ['#4A2317', .52]], 'marble' => .34, 'print' => 'emas']],
            [$non, 'cheese-matcha-latte', 'Cheese Matcha Latte', 18000, 'Cheese cream, matcha, susu UHT', 'Cheese', '#C3CF86',
                ['layers' => [['#5D6B22', .06], ['#F5F3E8', .4], ['#7E9A2E', .42]], 'marble' => .55, 'print' => 'emas']],
        ];

        $slugs = [];
        $save = function (array $row) use (&$slugs) {
            $row['sort'] = count($slugs);
            $slugs[] = $row['slug'];
            Product::updateOrCreate(['slug' => $row['slug']], [...$row, 'temps' => [], 'has_sugar' => false]);
        };

        foreach ($cups as [$category, $slug, $name, $price, $description, $word, $backdrop, $look]) {
            $hasCoffee = in_array($category, [$sweet, $classic], true);
            $save([
                'slug' => $slug, 'name' => $name, 'description' => $description, 'category' => $category, 'price' => $price,
                'visual' => $this->visual('cup', $word, $backdrop, $look),
                'addons' => array_values(array_filter([
                    $hasCoffee ? self::EXTRA_SHOT : null,
                    str_contains($description, 'susu') ? $this->oatMilk(2000) : null,
                ])),
            ]);
        }

        // "Dirty Hazelnut Choco" botol masih "Soon" di daftar menu, jadi belum dijual di sini.
        $bottles = [
            ['kopi-susu-aren', 'Kopi Susu Aren', 22000, 75000, '#280B0B', $aren, true],
            ['spanish-latte', 'Spanish Latte', 21000, 70000, '#DDB98C', $spanish, true],
            ['americano', 'Americano', 16000, 49000, '#A8582C', $americano, false],
            ['creamy-latte', 'Creamy Latte', 21000, 70000, '#D3A77C', $latte, true],
        ];
        foreach ($bottles as [$slug, $name, $small, $large, $backdrop, $look, $milk]) {
            foreach ([[250, $small, '250 ml', 3000], [1000, $large, '1 liter', 10000]] as [$ml, $price, $size, $oat]) {
                $save([
                    'slug' => "{$slug}-botol-{$ml}", 'name' => "{$name} {$size}", 'description' => "Botol {$size}",
                    'category' => 'Bottle Packaging', 'price' => $price,
                    'visual' => $this->visual($ml === 250 ? 'botol-kecil' : 'botol', $size, $backdrop, $look),
                    'addons' => $milk ? [$this->oatMilk($oat)] : [],
                ]);
            }
        }
    }

    private function oatMilk(int $price): array
    {
        return ['code' => 'oat_milk', 'name' => 'Ganti oat milk', 'price' => $price];
    }

    private function visual(string $vessel, string $word, string $backdrop, array $look): array
    {
        return [
            'vessel' => $vessel,
            'word' => $word,
            'backdrop' => $backdrop,
            'layers' => array_map(fn ($l) => ['color' => $l[0], 'height' => $l[1]], $look['layers']),
            'marble' => $look['marble'],
            'streak' => $look['streak'] ?? null,
            'topping' => $look['topping'] ?? null,
            'print' => $look['print'] ?? 'gelap',
        ];
    }

    private function admin(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');
        if (! $email || ! $password) {
            throw new RuntimeException('Isi ADMIN_EMAIL dan ADMIN_PASSWORD di .env sebelum seeding.');
        }
        if (app()->isProduction() && $password === 'kopiom-lokal') {
            throw new RuntimeException('Ganti ADMIN_PASSWORD sebelum seeding di production.');
        }
        User::updateOrCreate(['email' => $email], ['name' => 'Kasir', 'password' => $password]);
    }
}
