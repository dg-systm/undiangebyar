<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Endpoint pemicu SP "deploy" pengundian.
 *
 * Kedua SP baru tidak memiliki parameter. Endpoint ini hanya menjalankan SP
 * dan tidak mengembalikan data apa pun; front-end (shortcut Q/W) memanggilnya
 * secara fire-and-forget tanpa menampilkan notifikasi saat berhasil.
 */
class DeployWinnerController extends Controller
{
    /**
     * Shortcut Q -> SP sp_DeployGetWinnerUPPD.
     */
    public function uppd(): Response
    {
        return $this->run('sp_DeployGetWinnerUPPD');
    }

    /**
     * Shortcut W -> SP sp_DeployGetWinnerSAMSAT.
     */
    public function samsat(): Response
    {
        return $this->run('sp_DeployGetWinnerSAMSAT');
    }

    /**
     * Jalankan SP tanpa parameter pada driver yang dipakai aplikasi.
     */
    protected function run(string $procedure): Response
    {
        // Pemicu ini fire-and-forget: pastikan SP tetap diselesaikan walau
        // operator langsung berpindah halaman/menutup browser, dan beri
        // waktu lebih dari batas default PHP untuk SP yang berat.
        ignore_user_abort(true);
        @set_time_limit(300);

        try {
            $connection = DB::connection();

            if ($connection->getDriverName() === 'sqlsrv') {
                // PDO::exec mengeksekusi SP tanpa perlu membaca result set.
                // Ini aman untuk SP yang mengembalikan baris maupun yang
                // tidak mengembalikan apa pun (DB::select gagal dengan
                // "The active result for the query contains no fields" bila
                // SP tidak punya result set).
                $connection->getPdo()->exec('EXEC dbo.' . $procedure);
            } else {
                $connection->select('CALL ' . $procedure . '()');
            }

            return response()->noContent();
        } catch (Throwable $e) {
            // Tidak ada tampilan ke operator; error tetap dicatat untuk
            // penelusuran bila SP belum dibuat atau gagal dieksekusi.
            Log::error("Gagal menjalankan SP {$procedure}: {$e->getMessage()}", [
                'exception' => $e,
            ]);

            return response()->json([
                'message' => "Gagal menjalankan SP {$procedure}.",
            ], 500);
        }
    }
}
