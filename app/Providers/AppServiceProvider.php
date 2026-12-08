<?php

namespace App\Providers;

use App\Http\Controllers\ApiController;
use App\Models\Draw;
use App\Models\Prize;
use App\Models\Winner;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(CommandStarting::class, function ($event) {
            if ($event->command === 'migrate:fresh') {
                throw new \Exception('migrate:fresh dinonaktifkan.');
            }
        });

        // Cache stok hadiah & sampel acakan (ApiController::flushDrawSensitiveCache)
        // hanya di-flush otomatis saat undian baru berhasil. Perubahan lewat
        // admin — mis. menghapus pemenang/draw atau mengubah hadiah — tidak
        // memicu flush, sehingga halaman undian masih menampilkan stok lama
        // hingga TTL cache (2 menit) habis. Listener di bawah membuang cache
        // segera setiap data yang memengaruhi stok berubah lewat Eloquent,
        // sehingga stok di halaman undian langsung pulih/mutakhir.
        $flushDrawSensitiveCache = fn () => ApiController::flushDrawSensitiveCache();

        Draw::deleted($flushDrawSensitiveCache);
        Draw::saved($flushDrawSensitiveCache);
        Winner::deleted($flushDrawSensitiveCache);
        Winner::saved($flushDrawSensitiveCache);
        Prize::saved($flushDrawSensitiveCache);
        Prize::deleted($flushDrawSensitiveCache);
    }
}
