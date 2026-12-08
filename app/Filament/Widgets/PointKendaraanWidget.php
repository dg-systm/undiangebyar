<?php

namespace App\Filament\Widgets;

use App\Models\Kendaraan;
use App\Support\Wilayah;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

/**
 * Rekap kendaraan berdasarkan "point" (jumlah kupon).
 *
 * Satu kendaraan yang sama (id_kendaraan) dapat tercatat pada beberapa
 * baris jurnal/kupon; jumlah baris itulah point kendaraan. Widget ini
 * menampilkan berapa kendaraan untuk tiap nilai point, mis.
 * "Point 6 = 12 kendaraan".
 */
class PointKendaraanWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int | string | array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        // Sumber data wilayah: config/coordinator.php (melalui helper Wilayah).
        // APP_KABKOTA kosong = cakupan seluruh Jawa Tengah.
        $active = trim((string) config('wilayah.active'));
        $isProvince = $active === '';

        $info = $isProvince ? Wilayah::province() : Wilayah::find($active);

        if (!$info['found']) {
            $isProvince = true;
            $info = Wilayah::province();
        }

        $wilayahName = $isProvince
            ? config('wilayah.province_name', 'Provinsi Jawa Tengah')
            : ($info['name'] ?: 'Wilayah');

        // Kendaraan mengikuti daftar Samsat mapping wilayah.
        $samsatIds = $isProvince ? [] : $info['samsat_ids'];

        return $table
            ->heading('Rekap Kendaraan per Point')
            ->description(
                "Point = jumlah kupon kendaraan yang sama (satu kendaraan dapat tercatat "
                    . "pada beberapa baris jurnal) di {$wilayahName}"
            )
            ->query(
                Kendaraan::query()
                    ->fromSub(
                        // Subquery: hitung jumlah baris (kupon) per kendaraan
                        // yang sama; jumlah baris kelompok itulah point.
                        $this->kendaraanWilayahQuery($samsatIds)
                            ->selectRaw('id_kendaraan, COUNT(*) AS CNT')
                            ->groupBy('id_kendaraan'),
                        'kelompok'
                    )
                    ->selectRaw(implode(', ', [
                        // id tiruan agar tiap baris rekap punya kunci unik
                        // untuk Livewire/Filament.
                        'ROW_NUMBER() OVER (ORDER BY CNT DESC) AS id',
                        'CNT AS point',
                        'COUNT(*) AS kendaraan_count',
                        'SUM(CNT) AS kupon_count',
                        'COUNT(*) * 100.0 / SUM(COUNT(*)) OVER () AS persen_kendaraan',
                    ]))
                    ->groupBy('CNT')
                    ->orderByDesc('CNT')
            )
            ->columns([
                Tables\Columns\TextColumn::make('point')
                    ->label('Point')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => 'Point ' . $state)
                    ->color(fn ($state): string => match (true) {
                        (int) $state >= 6 => 'success',
                        (int) $state >= 4 => 'warning',
                        (int) $state >= 2 => 'info',
                        default => 'gray',
                    }),

                Tables\Columns\TextColumn::make('kendaraan_count')
                    ->label('Jumlah Kendaraan')
                    ->weight('bold')
                    ->formatStateUsing(fn ($state): string => number_format((int) $state, 0, ',', '.')),

                Tables\Columns\TextColumn::make('kupon_count')
                    ->label('Total Kupon')
                    ->color('gray')
                    ->formatStateUsing(fn ($state): string => number_format((int) $state, 0, ',', '.')),

                Tables\Columns\TextColumn::make('persen_kendaraan')
                    ->label('Persentase')
                    ->color('gray')
                    ->formatStateUsing(fn ($state): string => number_format((float) $state, 2, ',', '.') . ' %'),
            ])
            ->paginated(false);
    }

    /**
     * Query kendaraan yang dibatasi ke Samsat wilayah aktif.
     * Bila daftar Samsat kosong (cakupan seluruh Jawa Tengah), semua
     * kendaraan dihitung.
     */
    protected function kendaraanWilayahQuery(array $samsatIds)
    {
        $query = Kendaraan::query();

        if (!empty($samsatIds)) {
            $query->whereIn('id_lokasi', $samsatIds);
        }

        return $query;
    }
}
