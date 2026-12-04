<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NoHpKendaraanSeeder extends Seeder
{
    /**
     * Mengisi nomor HP dummy untuk kendaraan yang belum memiliki nomor HP.
     *
     * Format: 0 + prefix operator (3 digit) + 8 digit acak, contoh: 081212345678.
     * Idempotent: hanya mengisi baris dengan no_hp NULL atau kosong.
     */
    public function run(): void
    {
        $prefixes = ['811', '812', '813', '821', '822', '823', '851', '852', '853', '856', '857', '858', '877', '878', '881', '882', '889'];
        $prefixSource = implode('', $prefixes); // diakses per blok 3 karakter

        $total = DB::table('kendaraans')
            ->where(function ($query) {
                $query->whereNull('no_hp')->orWhere('no_hp', '');
            })
            ->count();

        if ($total === 0) {
            $this->command?->info('Semua kendaraan sudah memiliki nomor HP, tidak ada yang diisi.');

            return;
        }

        $this->command?->info("Mengisi nomor HP dummy untuk {$total} kendaraan...");

        $minId = (int) DB::table('kendaraans')->min('id');
        $maxId = (int) DB::table('kendaraans')->max('id');

        $chunkSize = 50000;
        $updated = 0;

        for ($start = $minId; $start <= $maxId; $start += $chunkSize) {
            $end = $start + $chunkSize - 1;

            $updated += DB::table('kendaraans')
                ->whereBetween('id', [$start, $end])
                ->where(function ($query) {
                    $query->whereNull('no_hp')->orWhere('no_hp', '');
                })
                ->update(['no_hp' => DB::raw(
                    "'0' + SUBSTRING('{$prefixSource}', (ABS(CHECKSUM(NEWID())) % " . count($prefixes) . ") * 3 + 1, 3)"
                    . " + RIGHT('00000000' + CAST(ABS(CHECKSUM(NEWID())) % 100000000 AS varchar(8)), 8)"
                )]);

            $this->command?->info("  progres: {$updated} / {$total} baris terisi");
        }

        $this->command?->info("Selesai: {$updated} nomor HP dummy dibuat.");
    }
}
