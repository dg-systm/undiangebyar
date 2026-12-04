<?php

namespace App\Http\Controllers;

use App\Models\Kendaraan;
use App\Models\Prize;
use App\Support\Wilayah;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ApiController extends Controller
{
    /**
     * Kunci cache daftar hadiah. Di-flush setiap ada undian baru
     * (stok berubah) lewat ApiController::flushDrawSensitiveCache().
     */
    public const CACHE_PRIZE_KEY = 'api:prize-all';

    /**
     * Kunci cache sampel kendaraan (Grand Prize). Juga berubah tiap undian.
     */
    public const CACHE_SCRAMBLE_KEY = 'api:scramble-stock';

    /**
     * Hapus cache data yang bergantung pada hasil undian (stok hadiah,
     * sampel kendaraan yang belum menang). Dipanggil DrawController
     * setiap kali pemenang baru tersimpan.
     */
    public static function flushDrawSensitiveCache(): void
    {
        Cache::forget(self::CACHE_PRIZE_KEY);
        Cache::forget(self::CACHE_SCRAMBLE_KEY);
    }

    public function prizeAll()
    {
        return response()->json($this->prizeData(), 200);
    }

    /**
     * Daftar hadiah + stok (memakai cache 2 menit, di-flush tiap undian).
     */
    protected function prizeData()
    {
        // Daftar hadiah + stok dimuat di setiap kali halaman dibuka (dan
        // ping keep-alive tiap 5 menit). Tanpa cache, tiap request menjalankan
        // query join + count ke SQL Server dan memperlambat pembukaan halaman.
        // Data hanya berubah saat ada undian/admin mengubah hadiah, jadi
        // cukup disegarkan setelah undian atau setelah 2 menit.
        return Cache::remember(
            self::CACHE_PRIZE_KEY,
            now()->addMinutes(2),
            fn () => Prize::with('prize_category')->withCount('winners')->get()
        );
    }

    /**
     * Pemanasan koneksi & rencana query sebelum undian pertama.
     *
     * `php artisan serve` menjalankan PHP per-request: setiap request membuka
     * koneksi SQL Server baru, dan eksekusi pertama SP getWinner pada sebuah
     * koneksi membawa biaya compile plan (terasa sebagai delay saat tombol
     * Start pertama kali ditekan). Endpoint ini membuka koneksi dan memanggil
     * SP getWinner sekali (read-only, 1 kandidat) agar biaya itu dibayar saat
     * halaman dibuka, bukan saat operator menekan Start.
     *
     * Tidak pernah gagal: bila database belum siap, hasilnya hanya status.
     */
    public function warmup()
    {
        $info = [
            'db'    => false,
            'sp'    => false,
            'ms'    => 0,
            'error' => '',
        ];

        $start = microtime(true);

        try {
            DB::select('SELECT 1');
            $info['db'] = true;

            // Pre-compile rencana eksekusi SP getWinner (hanya SELECT).
            app(\App\Services\DrawingService::class)->getWinner(999, '', 1);
            $info['sp'] = true;
        } catch (\Throwable $e) {
            $info['error'] = $e->getMessage();
        }

        $info['ms'] = (int) round((microtime(true) - $start) * 1000);

        return response()->json($info, 200);
    }

    public function locationsAll()
    {
        $locations = Kendaraan::select('id_lokasi', 'lokasi')
            ->distinct()
            ->orderBy('lokasi')
            ->get();
        return response()->json($locations, 200);
    }

    /**
     * Mapping koordinator (Plat) -> label wilayah + daftar Samsat.
     *
     * Format respons mengikuti aplikasi undianbapenda:
     *
     *     {
     *       "Plat H": {
     *         "label": "Semarang Raya",
     *         "samsat": ["Semarang I", "Semarang II", ...]
     *       },
     *       ...
     *     }
     *
     * Samsat Pembantu tidak ditampilkan; hanya induknya, mis. "Blora".
     */
    public function coordinatorMapping()
    {
        return response()->json(Wilayah::coordinatorOptions(), 200);
    }

    /**
     * Informasi wilayah untuk halaman undian.
     *
     * Bila APP_KABKOTA kosong, data yang dikembalikan mencakup seluruh
     * Jawa Tengah (semua koordinator/Samsat).
     */
    public function wilayah()
    {
        return response()->json($this->wilayahData(), 200);
    }

    /**
     * Muat SEMUA data awal halaman dalam SATU request.
     *
     * `php artisan serve` boot framework untuk setiap request (~600 ms di
     * server dev). Halaman memanggil 3-4 API sekaligus; karena server dev
     * Windows hanya melayani 1 request pada satu waktu, request itu
     * mengantre dan total waktu muat data jadi ~2-3 detik. Dengan endpoint
     * gabungan ini cukup 1 request (+1 boot) untuk seluruh data awal.
     *
     * ?grand=1 menambahkan sampel kendaraan (dipakai halaman Grand Prize).
     */
    public function bootstrap(Request $request)
    {
        $payload = [
            'prize'       => $this->prizeData(),
            'wilayah'     => $this->wilayahData(),
            'coordinator' => Wilayah::coordinatorOptions(),
        ];

        if ($request->boolean('grand')) {
            $payload['scramble'] = collect($this->scrambleData());
        }

        return response()->json($payload, 200);
    }

    /**
     * Data wilayah aktif untuk halaman undian (tanpa bungkus response).
     */
    protected function wilayahData()
    {
        $active = trim((string) config('wilayah.active', ''));
        $isProvince = $active === '';
        $winnersPerPage = (int) config('wilayah.winners_per_page', 5);
        $idLokasi = collect(config('wilayah.id_lokasi', []))
            ->map(fn($id) => (int) $id)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $info = $isProvince ? Wilayah::province() : Wilayah::find($active);

        // APP_KABKOTA yang tidak ditemukan tidak boleh menghentikan aplikasi;
        // jatuh kembali ke cakupan seluruh Jawa Tengah.
        if (!$info['found']) {
            $isProvince = true;
            $info = Wilayah::province();
        }

        // Validasi silang APP_ID_LOKASI hanya relevan saat dibatasi ke satu
        // Kabupaten/Kota.
        $idLokasiMismatch = [];
        $idLokasiTidakTerpakai = [];

        if (!$isProvince && !empty($idLokasi)) {
            $idLokasiMismatch = array_values(array_diff($info['samsat_ids'], $idLokasi));
            $idLokasiTidakTerpakai = array_values(array_diff($idLokasi, $info['samsat_ids']));
        }

        return [
            'scope'            => $isProvince ? 'province' : 'kabkota',
            'kabkota'          => $info['name'],
            'label'            => $isProvince ? config('wilayah.province_name', 'Provinsi Jawa Tengah') : $info['label'],
            'plat'             => $info['plat'],
            'samsat'           => array_keys($info['samsat']),
            'kecamatan'        => $info['kecamatan'],
            'kecamatan_samsat' => $info['kecamatan_samsat'],
            'samsat_ids'       => $info['samsat_ids'],
            'id_lokasi'        => $idLokasi,
            'id_lokasi_mismatch' => $idLokasiMismatch,
            'id_lokasi_tidak_terpakai' => $idLokasiTidakTerpakai,
            'total_kecamatan'  => $info['kecamatan_count'],
            'total_kelurahan'  => $info['kelurahan_count'],
            'winners_per_page' => $winnersPerPage,
            // Kode plat untuk animasi pengundian.
            'plat_kode'        => $isProvince
                ? ($info['plats'] ?? [])
                : self::extractPlateCode($info['plat']),
        ];
    }

    /**
     * Stok data acakan untuk animasi pengundian Grand Prize.
     *
     * Mengambil sampel kendaraan yang BELUM pernah menang langsung dari
     * database sehingga tampilan pengacakan (nama, alamat, kecamatan, roda)
     * terasa nyata dan bervariatif — tetapi bukan data pemenang, jadi hasil
     * undian tidak bocor sebelum di-reveal.
     */
    public function scrambleStock()
    {
        return response()->json(collect($this->scrambleData()), 200);
    }

    /**
     * Sampel kendaraan untuk animasi Grand Prize (cache 1 menit, di-flush
     * setiap undian lewat flushDrawSensitiveCache).
     */
    protected function scrambleData()
    {
        // Sampel dimuat tiap halaman Grand Prize dibuka. Query memakai dua
        // anti-join + inRandomOrder, cukup berat di SQL Server, padahal hasil
        //nya hanya berubah setelah ada undian baru. Disimpan di cache 1 menit
        // dan di-flush setiap undian (flushDrawSensitiveCache).
        return Cache::remember(
            self::CACHE_SCRAMBLE_KEY,
            now()->addMinutes(1),
            function () {
                $query = Kendaraan::query()
                    ->select('id_kendaraan', 'nama', 'alamat', 'id_kecamatan', 'id_kelurahan', 'lokasi', 'roda')
                    // Kendaraan yang sudah pernah menang tidak boleh ikut sampel.
                    ->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('winners as w')
                            ->whereColumn('w.id_kendaraan', 'kendaraans.id_kendaraan');
                    });

                // Kendaraan yang masuk daftar grand prize juga dikeluarkan.
                // Perbandingan mengikuti SP getWinner: id_kendaraan dicast ke angka.
                if (DB::connection()->getDriverName() === 'sqlsrv') {
                    $query->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('grand_prizes as g')
                            ->whereColumn('g.id', DB::raw('TRY_CAST(kendaraans.id_kendaraan AS BIGINT)'));
                    });
                } else {
                    $query->whereNotExists(function ($q) {
                        $q->select(DB::raw(1))
                            ->from('grand_prizes as g')
                            ->whereColumn('g.id', DB::raw('CAST(kendaraans.id_kendaraan AS SIGNED)'));
                    });
                }

                return $query->inRandomOrder()->limit(60)->get()->all();
            }
        );
    }

    /**
     * Ambil kode plat dari label mapping wilayah (mis. "Plat AD" -> "AD").
     * Bila berisi beberapa kode dipisah spasi/koma, kembalikan semuanya.
     *
     * @return array<int, string>
     */
    public static function extractPlateCode(?string $platLabel): array
    {
        return \App\Support\Wilayah::plateCodesFromLabel($platLabel);
    }
}
