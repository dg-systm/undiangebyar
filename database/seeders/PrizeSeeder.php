<?php

namespace Database\Seeders;

use App\Models\Prize;
use App\Traits\QuerySqlsrvTrait;
use Illuminate\Database\Seeder;

class PrizeSeeder extends Seeder
{
    use QuerySqlsrvTrait;

    public function run(): void
    {
        // Disesuaikan dengan data hadiah saat ini di database.
        // id eksplisit + firstOrCreate agar penyesuaian lewat Filament
        // tidak ditimpa saat re-seed.
        $data = [
            [
                'id'                => 1,
                'prize_category_id' => 1,
                'name'              => 'Tabungan Rp 2,5 jt',
                'description'       => 'Tab. BIMA Rp 2,5 jt',
                'quantity'          => 185,
            ],
            [
                'id'                => 7,
                'prize_category_id' => 3,
                'name'              => 'Tabungan Rp 15 jt',
                'description'       => 'Tab. Rp 15 jt',
                'quantity'          => 1,
            ],
            [
                'id'                => 8,
                'prize_category_id' => 3,
                'name'              => 'Tabungan Rp 10 jt',
                'description'       => 'Tab. Rp 10 jt',
                'quantity'          => 1,
            ],
            [
                'id'                => 9,
                'prize_category_id' => 3,
                'name'              => 'Tabungan Rp 7,5 jt',
                'description'       => 'Tab. Rp 7,5 jt',
                'quantity'          => 1,
            ],
            [
                'id'                => 10,
                'prize_category_id' => 3,
                'name'              => 'Motor Honda Beat',
                'description'       => '1 Honda Beat',
                'quantity'          => 2,
            ],
        ];

        $this->withIdentityInsert('dbo.prizes', function () use ($data) {
            foreach ($data as $value) {
                Prize::firstOrCreate(['id' => $value['id']], $value);
            }
        });
    }
}
