<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

/**
 * Rekap kendaraan berdasarkan "point" (jumlah kupon) — data hardcode.
 *
 * Satu kendaraan yang sama (id_kendaraan) dapat tercatat pada beberapa
 * baris jurnal/kupon; jumlah baris itulah point kendaraan. Angka pada
 * widget ini diisi manual (hardcode) sesuai rekap undian terakhir,
 * sehingga tidak melakukan query ke database.
 */
class PointKendaraanWidget extends Widget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected static string $view = 'filament.widgets.point-kendaraan';

    /**
     * Data hardcode: jumlah kendaraan untuk tiap nilai point.
     * Total = 5.949.080 kendaraan.
     */
    private const POINT_KENDARAAN = [
        6 => 277346,
        3 => 2883561,
        2 => 853115,
        1 => 1935058,
    ];

    /**
     * Total kendaraan undian (pembagi persentase) — hardcode.
     */
    private const TOTAL_KENDARAAN = 5949080;

    protected function getViewData(): array
    {
        $rows = [];

        foreach (self::POINT_KENDARAAN as $point => $jumlahKendaraan) {
            $rows[] = [
                'point' => $point,
                'jumlah' => $jumlahKendaraan,
            ];
        }

        return [
            'rows' => $rows,
            'total' => self::TOTAL_KENDARAAN,
        ];
    }
}
