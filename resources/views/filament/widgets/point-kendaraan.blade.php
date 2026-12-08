<x-filament-widgets::widget class="fi-wi-table">
    <x-filament::section>
        <x-slot name="heading">
            Rekap Kendaraan per Point
        </x-slot>

        <x-slot name="description">
            Point = jumlah kupon kendaraan yang sama (satu kendaraan dapat
            tercatat pada beberapa baris jurnal). Data mengikuti rekap
            undian terakhir.
        </x-slot>

        <table
            class="fi-ta-table w-full table-auto divide-y divide-gray-200 text-start dark:divide-white/5"
        >
            <thead class="divide-y divide-gray-200 dark:divide-white/5">
                <tr class="bg-gray-50 dark:bg-white/5">
                    <th
                        class="fi-ta-header-cell px-3 py-3.5 text-start sm:first-of-type:ps-6 sm:last-of-type:pe-6"
                    >
                        <span
                            class="fi-ta-header-cell-label text-sm font-semibold text-gray-950 dark:text-white"
                        >
                            Point
                        </span>
                    </th>
                    <th
                        class="fi-ta-header-cell px-3 py-3.5 text-end sm:first-of-type:ps-6 sm:last-of-type:pe-6"
                    >
                        <span
                            class="fi-ta-header-cell-label text-sm font-semibold text-gray-950 dark:text-white"
                        >
                            Jumlah Kendaraan
                        </span>
                    </th>
                </tr>
            </thead>

            <tbody
                class="divide-y divide-gray-200 whitespace-nowrap dark:divide-white/5"
            >
                @foreach ($rows as $row)
                    @php
                        $warnaPoint = match (true) {
                            $row['point'] >= 6 => 'success',
                            $row['point'] >= 4 => 'warning',
                            $row['point'] >= 2 => 'info',
                            default => 'gray',
                        };
                    @endphp

                    <tr class="fi-ta-row">
                        <td
                            class="fi-ta-cell px-3 py-4 sm:first-of-type:ps-6 sm:last-of-type:pe-6"
                        >
                            <x-filament::badge :color="$warnaPoint">
                                Point {{ $row['point'] }}
                            </x-filament::badge>
                        </td>

                        <td
                            class="fi-ta-cell px-3 py-4 text-end font-semibold sm:first-of-type:ps-6 sm:last-of-type:pe-6"
                        >
                            {{ number_format($row['jumlah'], 0, ',', '.') }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </x-filament::section>
</x-filament-widgets::widget>
