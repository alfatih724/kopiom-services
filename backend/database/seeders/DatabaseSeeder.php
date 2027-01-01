<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Courier;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    private const MILK = '#FBF5EA';

    /**
     * Isi awal dari assets/poster/daftar-menu-terbaru.webp. Hanya berjalan selama master masih
     * kosong; setelah itu menu, harga, dan pilihan dikelola dari halaman admin dan tidak pernah
     * ditimpa dari sini.
     *
     * `visual` mengatur minuman 3D: lapisan dari dasar ke atas (jumlah height paling banyak 0.95),
     * `marble` seberapa bercampur, `streak` sirup di dinding cup, `topping`, dan `print` warna logo.
     */
    public function run(): void
    {
        $this->admin();
        if (Category::exists()) {
            return;
        }
        $this->couriers();
        [$cup, $bottle250, $bottle1000] = $this->categories();
        [$coffee, $nonCoffee] = $this->subcategories();
        $groups = $this->optionGroups();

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

        $position = 0;
        $save = function (array $row, array $groupIds) use (&$position) {
            // Produk dari versi sebelum ada master: harganya dipertahankan.
            $product = Product::firstOrNew(['slug' => $row['slug']]);
            $product->fill($product->exists ? collect($row)->only(['category_id', 'subcategory_id', 'visual'])->all() : $row);
            $product->sort = $position++;
            $product->save();
            $product->optionGroups()->sync(array_filter($groupIds));
        };

        foreach ($cups as [$section, $slug, $name, $price, $description, $word, $backdrop, $look]) {
            $isCoffee = $section !== $non;
            $save([
                'slug' => $slug, 'name' => $name, 'description' => $description, 'price' => $price,
                'category_id' => $cup, 'subcategory_id' => $isCoffee ? $coffee : $nonCoffee,
                'visual' => $this->visual($word, $backdrop, $look),
            ], [
                $groups['sugar'], $groups['ice'], $isCoffee ? $groups['shot'] : null,
                str_contains($description, 'susu') ? $groups['oat-cup'] : null,
            ]);
        }

        // "Dirty Hazelnut Choco" botol masih "Soon" di daftar menu, jadi belum dijual di sini.
        $bottles = [
            ['kopi-susu-aren', 'Kopi Susu Aren', 22000, 75000, '#280B0B', $aren, true],
            ['spanish-latte', 'Spanish Latte', 21000, 70000, '#DDB98C', $spanish, true],
            ['americano', 'Americano', 16000, 49000, '#A8582C', $americano, false],
            ['creamy-latte', 'Creamy Latte', 21000, 70000, '#D3A77C', $latte, true],
        ];
        foreach ([[250, '250 ml', $bottle250, 'oat-250'], [1000, '1 liter', $bottle1000, 'oat-1000']] as [$ml, $size, $category, $oat]) {
            foreach ($bottles as [$slug, $name, $small, $large, $backdrop, $look, $milk]) {
                $save([
                    'slug' => "{$slug}-botol-{$ml}", 'name' => "{$name} {$size}", 'description' => "Botol {$size}",
                    'price' => $ml === 250 ? $small : $large, 'category_id' => $category, 'subcategory_id' => $coffee,
                    'visual' => $this->visual($size, $backdrop, $look),
                ], [$groups['sugar'], $milk ? $groups[$oat] : null]);
            }
        }
    }

    private function couriers(): void
    {
        foreach ([
            ['gosend', 'GoSend', 'Instant', 'https://www.gojek.com/gosend/'],
            ['grabexpress', 'GrabExpress', 'Instant', 'https://www.grab.com/id/express/'],
            ['maxim', 'Maxim', 'Delivery', 'https://id.taximaxim.com/'],
            ['lalamove', 'Lalamove', 'Motor', 'https://www.lalamove.com/id/'],
            ['lainnya', 'Kurir lain', 'Bebas', null],
        ] as $i => [$code, $name, $service, $url]) {
            Courier::create(['code' => $code, 'name' => $name, 'service' => $service, 'url' => $url, 'sort' => $i]);
        }
    }

    /** @return list<int> */
    private function categories(): array
    {
        return array_map(
            fn ($row, $i) => Category::create(['name' => $row[0], 'vessel' => $row[1], 'sort' => $i])->id,
            $rows = [['Cup', 'cup'], ['Botol 250 ml', 'botol-kecil'], ['Botol 1 liter', 'botol']],
            array_keys($rows),
        );
    }

    /** @return list<int> */
    private function subcategories(): array
    {
        return [
            Subcategory::create(['name' => 'Kopi', 'sort' => 0])->id,
            Subcategory::create(['name' => 'Non kopi', 'sort' => 1])->id,
        ];
    }

    /** @return array<string, int> */
    private function optionGroups(): array
    {
        $ids = [];
        $rows = [
            // kunci, nama, catatan, wajib, pilihan [nama, harga]; pilihan pertama jadi bawaan bila wajib
            ['sugar', 'Level gula', null, true, [['Normal sugar', 0], ['Less sugar', 0], ['No sugar', 0]]],
            ['ice', 'Es', null, true, [['Normal ice', 0], ['Split ice', 0], ['No ice', 0]]],
            ['shot', 'Espresso', 'Kopi cup', false, [['Extra shot', 4000]]],
            ['oat-cup', 'Susu', 'Cup', false, [['Ganti oat milk', 2000]]],
            ['oat-250', 'Susu', 'Botol 250 ml', false, [['Ganti oat milk', 3000]]],
            ['oat-1000', 'Susu', 'Botol 1 liter', false, [['Ganti oat milk', 10000]]],
        ];
        foreach ($rows as $sort => [$key, $name, $note, $required, $options]) {
            $group = OptionGroup::create(['name' => $name, 'note' => $note, 'is_required' => $required, 'sort' => $sort]);
            foreach ($options as $i => [$option, $price]) {
                $group->options()->create(['name' => $option, 'price' => $price, 'sort' => $i, 'is_default' => $required && $i === 0]);
            }
            $ids[$key] = $group->id;
        }

        return $ids;
    }

    private function visual(string $word, string $backdrop, array $look): array
    {
        return [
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
        User::firstOrCreate(['email' => $email], ['name' => 'Pemilik', 'password' => $password, 'role' => 'owner']);
    }
}
