<template>
    <!-- Tombol pintas transparan di pojok kanan bawah: padanan klik/touch
         untuk shortcut keyboard 1, 2, q, w, u, p yang sudah ada di setiap halaman.
         Selalu tampil (fixed) dan berada di atas semua overlay/sidebar agar
         tetap bisa diklik. Disembunyikan otomatis saat ada panel terbuka
         agar tidak menutupi konten panel pengaturan. -->
    <div
        class="quick-nav"
        :class="{ 'is-hidden': panelOpen }"
        role="group"
        aria-label="Tombol pintas halaman"
    >
        <button
            type="button"
            class="quick-nav-btn"
            :class="{ 'is-active': currentPage === '/grand-prize' }"
            title="Grand Prize"
            aria-label="Ke halaman Grand Prize"
            @click="nav('/grand-prize')"
        >
            1
        </button>
        <button
            type="button"
            class="quick-nav-btn"
            :class="{ 'is-active': currentPage === '/' }"
            title="Tabungan"
            aria-label="Ke halaman Undian per Koordinator"
            @click="nav('/')"
        >
            2
        </button>
        <button
            type="button"
            class="quick-nav-btn"
            title="Deploy Get Winner UPPD"
            aria-label="Jalankan SP sp_DeployGetWinnerUPPD"
            @click="$emit('trigger-deploy', 'uppd')"
        >
            Q
        </button>
        <button
            type="button"
            class="quick-nav-btn"
            title="Deploy Get Winner SAMSAT"
            aria-label="Jalankan SP sp_DeployGetWinnerSAMSAT"
            @click="$emit('trigger-deploy', 'samsat')"
        >
            W
        </button>
        <button
            type="button"
            class="quick-nav-btn"
            title="Undian"
            aria-label="Buka atau tutup panel pengaturan"
            data-settings-toggle
            @click="$emit('toggle-sidebar')"
        >
            U
        </button>
        <button
            type="button"
            class="quick-nav-btn"
            title="Pengaturan"
            aria-label="Buka atau tutup pengaturan tampilan"
            data-settings-toggle
            @click="$emit('toggle-display')"
        >
            P
        </button>
    </div>
</template>

<style scoped>
/* Baris kaca tipis di pojok kanan bawah, tersusun HORIZONTAL
   (1, 2, Q, W, U, P dari kiri ke kanan). Sengaja tanpa animasi/transisi dan
   tanpa gaya hover apa pun — tampilan tombol selalu statis. Transparan
   tetapi cukup jelas terbaca. */
.quick-nav {
    position: fixed;
    right: 14px;
    bottom: 14px;
    z-index: 1036; /* di atas #page-overlay (1033), sidebar (1034), dan panel tampilan (1035) */
    display: flex;
    flex-direction: row;
    gap: 8px;
    opacity: 0.45;
}

/* Ada panel terbuka: tombol disembunyikan agar tidak menutupi konten
   panel. Panel punya tombol X sendiri dan shortcut u/p/Esc tetap aktif. */
.quick-nav.is-hidden {
    display: none;
}

/* Tombol bulat transparan (glass): tint gelap sangat tipis + blur latar.
   Teks putih dibuat lebih transparan dengan bayangan minimal agar tetap
   samar terbaca di background terang. Tidak ada gaya :hover/:active —
   tombol tampil sama persis kapan pun. Tombol non-aktif TANPA garis
   putih (border transparan). */
.quick-nav-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    height: 42px;
    padding: 0;
    border: 1px solid transparent;
    border-radius: 8px;
    background-color: rgba(15, 23, 42, 0.2);
    -webkit-backdrop-filter: blur(6px);
    backdrop-filter: blur(6px);
    color: rgba(255, 255, 255, 0.5);
    font-size: 0.85rem;
    font-weight: 700;
    line-height: 1;
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
    cursor: pointer;
}

/* Halaman yang sedang aktif tetap transparan, ditandai garis putih
   HAIRLINE (0,5px — setengah ketebalan border biasa) yang samar agar
   tidak terlalu terlihat; kliknya memang no-op — sudah dijaga guard
   isCurrentPage di goToPage tiap halaman. */
.quick-nav-btn.is-active {
    box-shadow: inset 0 0 0 0.5px rgba(255, 255, 255, 0.65);
}
</style>

<script>
// Komponen bersama App.vue (halaman "/") dan GrandPrize.vue (halaman
// "/grand-prize"). Komponen tidak tahu detail panel halaman — aksi
// didelegasikan ke parent lewat event:
// - navigate(path, isCurrentPage) : pindah halaman (parent pakai goToPage)
// - trigger-deploy(mode)          : shortcut "q"/"w" (SP deploy pengundian)
// - toggle-sidebar                : shortcut "u" (sidebar Pengaturan)
// - toggle-display                : shortcut "p" (panel Pengaturan Tampilan)
export default {
    props: {
        // Halaman aktif saat ini ("/" atau "/grand-prize") untuk
        // menandai tombol halaman aktif.
        currentPage: {
            type: String,
            default: "",
        },
    },
    emits: ["navigate", "toggle-sidebar", "toggle-display", "trigger-deploy"],
    data() {
        return {
            // true saat ada sidebar/panel pengaturan yang terbuka → tombol
            // disembunyikan agar tidak menutupi konten panel.
            panelOpen: false,
        };
    },
    mounted() {
        // Status panel diubah Codebase di luar reaktivitas Vue (kelas CSS
        // pada elemen), jadi dipantau lewat MutationObserver:
        // - "side-overlay-o" : sidebar Pengaturan (Undian/Grand Prize)
        // - "is-open"        : panel Pengaturan Tampilan
        this.syncPanelOpen = () => {
            const sidebarOpen =
                document
                    .getElementById("page-container")
                    ?.classList.contains("side-overlay-o") ||
                document
                    .getElementById("side-overlay")
                    ?.classList.contains("side-overlay-o");
            const displayOpen = document
                .getElementById("side-overlay-settings")
                ?.classList.contains("is-open");
            this.panelOpen = Boolean(sidebarOpen || displayOpen);
        };

        this.panelObserver = new MutationObserver(this.syncPanelOpen);
        ["page-container", "side-overlay", "side-overlay-settings"].forEach(
            (id) => {
                const el = document.getElementById(id);
                if (el) {
                    this.panelObserver.observe(el, {
                        attributes: true,
                        attributeFilter: ["class"],
                    });
                }
            },
        );
        this.syncPanelOpen();
    },
    unmounted() {
        this.panelObserver?.disconnect();
    },
    methods: {
        nav(path) {
            this.$emit("navigate", path, path === this.currentPage);
        },
    },
};
</script>
