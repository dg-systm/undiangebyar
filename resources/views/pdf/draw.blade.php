<div>
    <h1>{{ config('app.name') }}</h1>
    <table width="100%">
        <thead>
            <tr>
                <td width="15%">Tanggal</td>
                <td>: {{ \Carbon\Carbon::parse($draw->created_at)->format('d/m/Y H:i') }}</td>
            </tr>
            <tr>
                <td>Kategori Hadiah</td>
                <td>: {{ $categoryLabel ?? ($draw->prize?->prize_category->name ?? '-') }}</td>
            </tr>
            <tr>
                <td>Hadiah</td>
                <td>: {{ $prizeLabel ?? ($draw->prize?->name ?? '-') }}</td>
            </tr>
        </thead>
    </table>
    <hr>
    <h4>Daftar Pemenang</h4>
    <table border="1" cellpadding="4" cellspacing="0" width="100%">
        <thead>
            <tr>
                <th align="left">
                    #
                </th>
                <th align="left">
                    Nomor Polisi
                </th>
                <th align="center">
                    Roda
                </th>
                <th align="left">
                    Nama Pemilik
                </th>
                <th align="left">
                    Nomor HP
                </th>
                <th align="left">
                    Alamat
                </th>
                <th align="left">
                    Lokasi
                </th>
                <th align="left" width="10%">
                    Hadiah
                </th>
            </tr>
        </thead>
        <tbody>
            @php
                // Pewarnaan mengikuti DRAW ID, bukan per Samsat/lokasi.
                // Satu PDF berisi satu draw id, sehingga seluruh baris
                // undian biasa memakai satu band penuh (bukan berganti
                // warna antar Samsat). Undian Grand Prize (is_global)
                // tidak diwarnai (tetap putih) sesuai perilaku lama.
                $prevDrawId = null;
                $band = 0;
            @endphp
            @foreach ($draw->winners as $item)
            @php
                if (!empty($draw->is_global)) {
                    $rowBg = '#ffffff';
                } else {
                    if ($draw->id !== $prevDrawId) {
                        $band = ($band + 1) % 2;
                    }
                    $rowBg = $band === 1 ? '#d9d9d9' : '#ffffff';
                    $prevDrawId = $draw->id;
                }
            @endphp
            <tr>
                <td bgcolor="{{ $rowBg }}">
                    {{ $loop->iteration }}.
                </td>
                <td bgcolor="{{ $rowBg }}">
                    {{ $item->kendaraan->masked_no_polisi }}
                </td>
                <td bgcolor="{{ $rowBg }}" align="center">
                    {{ $item->kendaraan->roda }}
                </td>
                <td bgcolor="{{ $rowBg }}">
                    {{ $item->kendaraan->nama }}
                </td>
                <td bgcolor="{{ $rowBg }}">
                    {{ $item->kendaraan->no_hp ?? '-' }}
                </td>
                <td bgcolor="{{ $rowBg }}">
                    {{ $item->kendaraan->alamat }}
                </td>
                <td bgcolor="{{ $rowBg }}">
                    {{ $item->kendaraan->lokasi }}
                </td>
                <td bgcolor="{{ $rowBg }}">
                    {{ optional($item->prize)->name ?? $prizeLabel ?? ($draw->prize?->name ?? '-') }}
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <small><i>dicetak pada: {{ date('d/m/Y H:i') }}</i></small>

    <br><br>
    <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center" colspan="3" style="padding-bottom: 16px;">
                <strong>Mengetahui dan Menyetujui:</strong>
            </td>
        </tr>
        <tr>
            @foreach(config('pdf.signatures', []) as $signature)
            <td align="center" width="33%" style="padding: 0 10px;">
                <table width="100%" cellpadding="0" cellspacing="0">
                    <tr>
                        <td align="center" style="font-size: 10px;">{{ $signature['label'] ?? '' }}</td>
                    </tr>
                    <td align="center" style="height: 120px; vertical-align: bottom;">
                        &nbsp;
                    </td>
                    <tr>
                        <td align="center" style="padding-top: 4px; font-size: 10px;">({{ $signature['name'] ?? '________________________' }})</td>
                    </tr>
                </table>
            </td>
            @endforeach
        </tr>
    </table>
</div>