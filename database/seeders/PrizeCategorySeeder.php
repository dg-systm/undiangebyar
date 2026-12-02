<?php

namespace Database\Seeders;

use App\Models\PrizeCategory;
use App\Traits\QuerySqlsrvTrait;
use Illuminate\Database\Seeder;

class PrizeCategorySeeder extends Seeder
{
    use QuerySqlsrvTrait;

    public function run(): void
    {
        // Disesuaikan dengan data saat ini (kategori "emas" id 2 sudah dihapus,
        // Grand Prize kini ber-id 3). id eksplisit + firstOrCreate agar
        // penyesuaian lewat Filament tidak ditimpa saat re-seed.
        $data = [
            [
                'id'          => 1,
                'name'        => 'Hadiah Lainnya',
                'level'       => 1,
                'description' => null,
            ],
            [
                'id'          => 3,
                'name'        => 'Grand Prize',
                'level'       => 2,
                'description' => null,
            ],
        ];

        $this->withIdentityInsert('dbo.prize_categories', function () use ($data) {
            foreach ($data as $value) {
                PrizeCategory::firstOrCreate(['id' => $value['id']], $value);
            }
        });
    }
}
