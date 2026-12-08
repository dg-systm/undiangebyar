<?php

namespace App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatistikKendaraanWidget extends BaseWidget
{
    protected static ?string $pollingInterval = null;

    protected static ?int $sort = 0;

    protected int | string | array $columnSpan = 'full';

    /**
     * Kartu statistik dashboard memakai data hardcode sesuai rekap
     * undian terakhir, sehingga tampilan tidak bergantung pada
     * perhitungan query database.
     */
    protected function getStats(): array
    {
        return [
            Stat::make('Total Kendaraan Undian', '5.949.080')
                ->description('Seluruh kendaraan peserta undian')
                ->descriptionIcon('heroicon-m-truck')
                ->color('primary'),

            Stat::make('Berdasarkan Roda 2', '5.145.549')
                ->description('Kendaraan roda dua')
                ->descriptionIcon('heroicon-m-square-2-stack')
                ->color('success'),

            Stat::make('Berdasarkan Roda 4', '803.531')
                ->description('Kendaraan roda empat')
                ->descriptionIcon('heroicon-m-squares-2x2')
                ->color('warning'),
        ];
    }
}
