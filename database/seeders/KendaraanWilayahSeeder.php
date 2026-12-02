<?php

namespace Database\Seeders;

use App\Support\Wilayah;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeder kendaraan simulasi per kelurahan.
 *
 * Membuat minimal 20 kendaraan untuk setiap kelurahan sesuai cakupan
 * wilayah pada APP_KABKOTA (config/wilayah.php):
 * - APP_KABKOTA kosong : seluruh Jawa Tengah.
 * - APP_KABKOTA diisi  : hanya Kabupaten/Kota tersebut.
 *
 * Data wilayah, id_kecamatan, id_kelurahan, dan id_lokasi diambil langsung
 * dari config/coordinator.php agar konsisten dengan fitur undian.
 *
 * Cara pakai (jalankan KendaraanCleanupSeeder dulu bila ingin menggantikan
 * data lama):
 *   php artisan db:seed --class=KendaraanCleanupSeeder
 *   php artisan db:seed --class=KendaraanWilayahSeeder
 */
class KendaraanWilayahSeeder extends Seeder
{
    protected int $perKelurahan;

    /**
     * Ukuran batch insert. Maksimum aman untuk SQL Server adalah
     * 2.100 parameter per query; 24 kolom x 80 baris = 1.920 parameter.
     */
    protected int $chunkSize = 80;

    /** id_kendaraan simulasi mulai dari sini agar tidak bentrok data lama. */
    protected int $idKendaraanStart = 2000000000;

    protected string $idBillingPrefix = '9825';

    /** Mapping sesuai data riil (sumber: jsons/kendaraans.json). */
    protected array $warnaTnkb = [
        1 => 'HITAM/PUTIH',
        2 => 'KUNING/HITAM',
        3 => 'MERAH/PUTIH',
    ];

    protected array $fungsiKend = [
        1 => 'Pribadi',
        2 => 'Umum',
        3 => 'Dinas',
    ];

    protected array $pendaftaran = [
        1 => 'Baru',
        2 => 'Mutasi',
        3 => 'P.U./ Pembaharuan',
        4 => 'Ganti STNK',
    ];

    protected array $namaDepan = [
        'AGUS', 'BUDI', 'SITI', 'RIKA', 'DEWI', 'JOKO', 'SRI', 'AHMAD', 'TUTIK', 'SUNARTO',
        'EKO', 'SLAMET', 'YULI', 'HENDRA', 'RATNA', 'WAHYU', 'FITRI', 'AGUNG', 'NUR', 'ENDANG',
        'SUPARTO', 'MIRA', 'DARMINTO', 'LILIS', 'PURWANTO', 'ANIS', 'GUNAWAN', 'TRI', 'SUMARSIH', 'HADI',
    ];

    protected array $namaBelakang = [
        'SANTOSO', 'HANDAYANI', 'PRASETYO', 'WATI', 'SETIAWAN', 'RAHAYU', 'LESTARI', 'PRATAMA', 'KUSUMA', 'SAPUTRA',
        'MURNI', 'HARTONO', 'SAFITRI', 'WIJAYA', 'PERMATA', 'SUSANTI', 'FIRMANSYAH', 'MAULANA', 'NINGSIH', 'UTOMO',
    ];

    protected array $jalan = [
        'PANDANARAN', 'PEMUDA', 'SILIWANGI', 'DIPONEGORO', 'KARTINI', 'PATTIMURA', 'GATOT SUBROTO', 'AHMAD YANI',
        'MT. HARYONO', 'KH. AGUS SALIM', 'KALIGAWE', 'SRONDOL', 'PLEBURAN', 'TELESI', 'SOEKARNO HATTA', 'PRAMUKA',
        'REVOLUSI', 'KAMPUNG BARU', 'GARUDA', 'BRIGJEN SUDIRMAN',
    ];

    /** Set no_polisi yang sudah dipakai (termasuk data lama) agar unik. */
    protected array $usedPlates = [];

    public function __construct(int $perKelurahan = 20)
    {
        $this->perKelurahan = max(1, $perKelurahan);
    }

    public function run(): void
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        $kabkota = trim((string) config('wilayah.active'));
        $records = $this->wilayahRecords($kabkota);

        if ($records === []) {
            $this->command?->warn("Wilayah '{$kabkota}' tidak ditemukan pada config/coordinator.php. Tidak ada data dibuat.");

            return;
        }

        $plateCodes = Wilayah::plateCodes($kabkota !== '' ? $kabkota : null);
        if ($plateCodes === []) {
            $plateCodes = ['H'];
        }

        $total = count($records) * $this->perKelurahan;

        $this->command?->info(sprintf(
            'Membuat %d kendaraan untuk %d kelurahan (%d kendaraan per kelurahan) ...',
            $total,
            count($records),
            $this->perKelurahan
        ));

        // Bila masih ada data lama, pastikan no_polisi baru tidak bentrok.
        $existingCount = DB::table('kendaraans')->count();
        if ($existingCount > 0) {
            $this->command?->warn("Peringatan: tabel kendaraans masih berisi {$existingCount} data lama. Sebaiknya jalankan KendaraanCleanupSeeder terlebih dahulu.");
            $this->loadExistingPlates();
        }

        $now = now()->format('Y-m-d H:i:s');
        $buffer = [];
        $batch = 0;
        $counter = 0;

        foreach ($records as $record) {
            for ($i = 0; $i < $this->perKelurahan; $i++) {
                $buffer[] = $this->makeRow($record, $plateCodes, $counter, $now);
                $counter++;

                if (count($buffer) >= $this->chunkSize) {
                    DB::table('kendaraans')->insert($buffer);
                    $buffer = [];

                    if (++$batch % 100 === 0) {
                        $this->command?->getOutput()->writeln("  {$counter}/{$total} baris ...");
                    }
                }
            }
        }

        if ($buffer !== []) {
            DB::table('kendaraans')->insert($buffer);
        }

        $this->command?->info("Selesai. Total kendaraan dibuat: {$counter}.");
    }

    /**
     * Daftar kelurahan aktif beserta kecamatan & lokasi Samsat-nya.
     *
     * Dedupe mengikuti logika App\Support\Wilayah: Samsat Pembantu bisa
     * mengulang kecamatan/kelurahan yang sama dengan ID berbeda, maka
     * hanya kemunculan pertama (Samsat induk) yang dipakai.
     *
     * @return array<int, array{
     *     id_kecamatan: string, id_kelurahan: string,
     *     kecamatan: string, kelurahan: string,
     *     id_lokasi: int, lokasi: string
     * }>
     */
    protected function wilayahRecords(string $kabkota): array
    {
        $samsats = $kabkota === ''
            ? Wilayah::province()['samsat']
            : Wilayah::find($kabkota)['samsat'];

        $kecamatanSeen = [];
        $kelurahanSeen = [];
        $records = [];

        foreach ($samsats as $samsatName => $samsat) {
            $idLokasi = (int) ($samsat['id_lokasi'] ?? 0);

            if ($idLokasi === 0) {
                continue;
            }

            foreach (($samsat['kecamatan'] ?? []) as $kecId => $kec) {
                $kecId = (string) $kecId;
                $kecName = strtoupper(preg_replace('/\s+/', ' ', trim((string) ($kec['nama'] ?? $kecId))));

                if ($kecName === '' || isset($kecamatanSeen[$kecName])) {
                    continue;
                }
                $kecamatanSeen[$kecName] = true;

                foreach (($kec['kelurahan'] ?? []) as $kelId => $kelName) {
                    $kelId = (string) $kelId;
                    $kelName = strtoupper(preg_replace('/\s+/', ' ', trim((string) $kelName)));
                    $kelKey = $kecName . '|' . $kelName;

                    if ($kelName === '' || isset($kelurahanSeen[$kelKey])) {
                        continue;
                    }
                    $kelurahanSeen[$kelKey] = true;

                    $records[] = [
                        'id_kecamatan' => $kecId,
                        'id_kelurahan' => $kelId,
                        'kecamatan'    => $kecName,
                        'kelurahan'    => $kelName,
                        'id_lokasi'    => $idLokasi,
                        'lokasi'       => strtoupper(preg_replace('/\s+/', ' ', trim((string) $samsatName))),
                    ];
                }
            }
        }

        return $records;
    }

    /**
     * Satu baris kendaraan simulasi.
     */
    protected function makeRow(array $record, array $plateCodes, int $counter, string $now): array
    {
        $warnaId = $this->pickWeighted([1 => 80, 2 => 12, 3 => 8]);
        $fungsiId = $this->pickWeighted([1 => 70, 2 => 20, 3 => 10]);
        $pendaftaranId = $this->pickWeighted([1 => 35, 2 => 25, 3 => 25, 4 => 15]);

        // tgl_bayar acak dalam 1 tahun terakhir.
        $bayarTs = time() - mt_rand(0, 365 * 86400);
        $tglBayar = date('Y-m-d', $bayarTs);

        // Contoh pola data riil: jatuh tempo = bayar + 1 tahun,
        // akhir STNK = bayar + 3 tahun - 1 hari.
        [$y, $m, $d] = array_map('intval', explode('-', $tglBayar));
        $tglJatuhTempo = date('Y-m-d', mktime(0, 0, 0, $m, $d, $y + 1));
        $tglAkhirStnk = date('Y-m-d', mktime(0, 0, 0, $m, $d, $y + 3) - 86400);

        return [
            'id_kendaraan'    => (string) ($this->idKendaraanStart + $counter),
            'no_polisi'       => $this->makePlate($plateCodes),
            'nama'            => $this->makeNama(),
            'alamat'          => $this->makeAlamat($record['kelurahan']),
            'no_hp'           => '08' . mt_rand(11, 89) . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
            'id_kecamatan'    => $record['id_kecamatan'],
            'id_kelurahan'    => $record['id_kelurahan'],
            'id_lokasi'       => $record['id_lokasi'],
            'lokasi'          => $record['lokasi'],
            'id_lokasi_proses' => $record['id_lokasi'],
            'lokasi_proses'   => $record['lokasi'],
            'id_billing'      => $this->idBillingPrefix . str_pad((string) ($counter + 1), 12, '0', STR_PAD_LEFT),
            'id_warna_tnkb'   => $warnaId,
            'warna_tnkb'      => $this->warnaTnkb[$warnaId],
            'id_fungsi_kend'  => $fungsiId,
            'fungsi_kend'     => $this->fungsiKend[$fungsiId],
            'roda'            => mt_rand(1, 100) <= 75 ? 2 : 4,
            'id_pendaftaran'  => $pendaftaranId,
            'pendaftaran'     => $this->pendaftaran[$pendaftaranId],
            'tgl_daftar'      => $tglBayar,
            'tgl_bayar'       => $tglBayar,
            'tgl_jatuh_tempo' => $tglJatuhTempo,
            'tgl_akhir_stnk'  => $tglAkhirStnk,
            'created_at'      => $now,
            'updated_at'      => $now,
        ];
    }

    /**
     * no_polisi unik: kode plat daerah + nomor + 2 huruf, contoh: H1234AB.
     */
    protected function makePlate(array $plateCodes): string
    {
        do {
            $plate = $plateCodes[array_rand($plateCodes)]
                . mt_rand(1, 9999)
                . chr(mt_rand(65, 90))
                . chr(mt_rand(65, 90));
        } while (isset($this->usedPlates[$plate]));

        $this->usedPlates[$plate] = true;

        return $plate;
    }

    protected function makeNama(): string
    {
        $nama = $this->namaDepan[array_rand($this->namaDepan)] . ' '
            . $this->namaBelakang[array_rand($this->namaBelakang)];

        // 20% bernama tiga suku kata.
        if (mt_rand(1, 100) <= 20) {
            $nama .= ' ' . $this->namaBelakang[array_rand($this->namaBelakang)];
        }

        return $nama;
    }

    protected function makeAlamat(string $kelurahan): string
    {
        return sprintf(
            'JL. %s NO.%d RT/RW %03d/%03d %s',
            $this->jalan[array_rand($this->jalan)],
            mt_rand(1, 200),
            mt_rand(1, 20),
            mt_rand(1, 15),
            $kelurahan
        );
    }

    /**
     * Pilih kunci array berdasarkan bobot.
     *
     * @param array<int, int> $weights kunci => bobot
     */
    protected function pickWeighted(array $weights): int
    {
        $total = array_sum($weights);
        $roll = mt_rand(1, $total);

        foreach ($weights as $key => $weight) {
            if ($roll <= $weight) {
                return $key;
            }
            $roll -= $weight;
        }

        return array_key_first($weights);
    }

    /**
     * Muat no_polisi data lama ke set agar tidak terjadi duplikat.
     */
    protected function loadExistingPlates(): void
    {
        $lastId = 0;

        while (true) {
            $rows = DB::table('kendaraans')
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit(1000)
                ->get(['id', 'no_polisi']);

            if ($rows->isEmpty()) {
                break;
            }

            foreach ($rows as $row) {
                $this->usedPlates[$row->no_polisi] = true;
                $lastId = $row->id;
            }
        }
    }
}
