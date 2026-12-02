<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder pembersih data kendaraan lama.
 *
 * Menghapus seluruh data yang menyangkut kendaraan lama sebelum
 * KendaraanWilayahSeeder membuat data baru:
 * - kendaraans  : data kendaraan lama (hasil import jurnal/seed lama)
 * - winners     : pemenang yang menunjuk kendaraan_id lama (FK cascade)
 * - draws       : sesi undian yang sudah tidak valid
 * - grand_prizes: berisi id_kendaraan dari data lama, jadi tidak berlaku lagi
 *
 * Cara pakai (urutan wajib):
 *   php artisan db:seed --class=KendaraanCleanupSeeder
 *   php artisan db:seed --class=KendaraanWilayahSeeder
 */
class KendaraanCleanupSeeder extends Seeder
{
    public function run(): void
    {
        $driver = DB::connection()->getDriverName();

        $counts = [
            'kendaraans'   => DB::table('kendaraans')->count(),
            'winners'      => DB::table('winners')->count(),
            'draws'        => DB::table('draws')->count(),
            'grand_prizes' => DB::table('grand_prizes')->count(),
        ];

        if (max($counts) === 0) {
            $this->command?->info('Tidak ada data kendaraan lama yang perlu dihapus.');

            return;
        }

        $this->command?->info(sprintf(
            'Menghapus data lama: %d kendaraan, %d winners, %d draws, %d grand prizes ...',
            $counts['kendaraans'],
            $counts['winners'],
            $counts['draws'],
            $counts['grand_prizes']
        ));

        // Winners dihapus lebih dulu karena menunjuk draws dan kendaraans.
        DB::table('winners')->delete();
        DB::table('draws')->delete();
        DB::table('kendaraans')->delete();
        DB::table('grand_prizes')->delete();

        // Reset penomoran otomatis agar id mulai dari 1 lagi.
        if ($driver === 'sqlsrv') {
            DB::unprepared("DBCC CHECKIDENT ('dbo.winners', RESEED, 0)");
            DB::unprepared("DBCC CHECKIDENT ('dbo.draws', RESEED, 0)");
            DB::unprepared("DBCC CHECKIDENT ('dbo.kendaraans', RESEED, 0)");
        } else {
            DB::statement('ALTER TABLE winners AUTO_INCREMENT = 1');
            DB::statement('ALTER TABLE draws AUTO_INCREMENT = 1');
            DB::statement('ALTER TABLE kendaraans AUTO_INCREMENT = 1');
        }

        $this->command?->info('Selesai. Data kendaraan lama beserta winners, draws, dan grand prizes sudah bersih.');
    }
}
