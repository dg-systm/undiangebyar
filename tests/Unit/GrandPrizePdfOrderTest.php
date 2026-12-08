<?php

namespace Tests\Unit;

use App\Http\Controllers\DownloadController;
use App\Models\Kendaraan;
use App\Models\Prize;
use App\Models\Winner;
use PHPUnit\Framework\TestCase;

class GrandPrizePdfOrderTest extends TestCase
{
    /**
     * Urutan pemenang Grand Prize di PDF: tabungan Rp 15 jt, Rp 10 jt,
     * Rp 7,5 jt, lalu Motor Honda Beat di akhir.
     */
    public function test_grand_prize_winners_are_ordered_by_prize_value_with_motor_last(): void
    {
        $winners = collect([
            $this->makeWinner(1, 'Motor Honda Beat', '1 Honda Beat', 10),
            $this->makeWinner(2, 'Tabungan Rp 7,5 jt', 'Tab. Rp 7,5 jt', 11),
            $this->makeWinner(3, 'Tabungan Rp 10 jt', 'Tab. Rp 10 jt', 12),
            $this->makeWinner(4, 'Tabungan Rp 15 jt', 'Tab. Rp 15 jt', 13),
            $this->makeWinner(5, 'Motor Honda Beat', '1 Honda Beat', 14),
        ]);

        $controller = new class extends DownloadController {
            public function sortForTest($winners, array $uppdOrder)
            {
                return $this->sortGrandPrizeWinners($winners, $uppdOrder);
            }
        };

        $sorted = $controller->sortForTest($winners, []);

        $this->assertSame([
            'Tabungan Rp 15 jt',
            'Tabungan Rp 10 jt',
            'Tabungan Rp 7,5 jt',
            'Motor Honda Beat',
            'Motor Honda Beat',
        ], $sorted->pluck('prize.name')->all());
    }

    private function makeWinner(int $id, string $prizeName, string $description, int $locationId): Winner
    {
        $prize = new Prize([
            'name' => $prizeName,
            'description' => $description,
        ]);

        $kendaraan = new Kendaraan();
        $kendaraan->id_lokasi = $locationId;
        $kendaraan->lokasi = 'Lokasi ' . $locationId;

        $winner = new Winner();
        $winner->id = $id;
        $winner->setRelation('prize', $prize);
        $winner->setRelation('kendaraan', $kendaraan);

        return $winner;
    }
}
