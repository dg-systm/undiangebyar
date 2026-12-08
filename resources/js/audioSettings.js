import { reactive, watch, ref } from "vue";

// Pengaturan volume per jenis suara. Nilai 0-100 dan disimpan di
// localStorage agar tetap sama saat halaman dimuat ulang / pindah sesi.
const STORAGE_PREFIX = "undianVolume";

export const SOUND_VOLUME_DEFAULTS = {
    // 70% x MUSIC_BASE_GAIN (2.0) = 1.4, sama dengan volume drum sebelumnya.
    music: 70,
    // Nada reveal dibuat lebih jelas di atas drum roll.
    reveal: 100,
    fanfare: 100,
    effects: 100,
};

export const SOUND_VOLUME_FIELDS = [
    { key: "music", label: "Musik Pengundian", icon: "fa-music" },
    { key: "reveal", label: "Nada Reveal per Baris", icon: "fa-trophy" },
    { key: "fanfare", label: "Fanfare Akhir", icon: "fa-star" },
    { key: "effects", label: "Efek Tombol", icon: "fa-hand-pointer" },
];

// Volume dasar nada reveal pada slider 100%. Nilai ini sengaja lebih
// tinggi dari sebelumnya (0.14) agar tetap terdengar saat drum berbunyi.
export const REVEAL_BASE_VOLUME = 0.3;
export const REVEAL_TONE_DURATION = 0.14;

// ===== Pilihan musik pengundian =====
// Opsi 1: drum roll klasik (file bawaan). Opsi 2: tick roll cepat yang
// disintesis meniru bunyi "tek-tek" slot milik halaman ini (bukan drum).
// Path relatif folder public/audio.
export const MUSIC_TRACK_DEFAULT = "drumroll";
export const MUSIC_TRACKS = [
    {
        key: "drumroll",
        label: "Drum Roll Klasik (Default)",
        // File asli bawaan aplikasi.
        src: "/audio/drum-roll-loop-undian.mp3",
    },
    {
        key: "tick",
        label: "Tick Roll Cepat",
        // Tidak memakai file: buffer disintesis di drawMusic.js meniru
        // bunyi "tek-tek" slot milik halaman ini (triangle 900-1400 Hz,
        // decay 30ms) dengan irama 70ms sama seperti ticker nama halaman.
        synth: "tick",
    },
];

const MUSIC_TRACK_STORAGE_KEY = "undianMusicTrack";

export const musicTrackSrc = (key) => {
    const found = MUSIC_TRACKS.find((track) => track.key === key);
    return found ? found.src : MUSIC_TRACKS[0].src;
};

const readMusicTrack = () => {
    try {
        const raw = localStorage.getItem(MUSIC_TRACK_STORAGE_KEY);
        if (raw && MUSIC_TRACKS.some((track) => track.key === raw)) {
            return raw;
        }
    } catch (e) {
        /* localStorage tidak tersedia: pakai default */
    }
    return MUSIC_TRACK_DEFAULT;
};

// Pilihan aktif dibagi lintas halaman (per koordinator & Grand Prize)
// lewat localStorage, sama seperti pengaturan volume.
export const selectedMusicTrack = ref(readMusicTrack());

watch(selectedMusicTrack, (key) => {
    try {
        // Tulis hanya bila nilainya berbeda: perubahan yang berasal dari
        // sinkronisasi tab lain sudah tersimpan sehingga tidak ditulis ulang.
        if (localStorage.getItem(MUSIC_TRACK_STORAGE_KEY) !== key) {
            localStorage.setItem(MUSIC_TRACK_STORAGE_KEY, key);
        }
    } catch (e) {
        /* abaikan */
    }
});

// ===== Saklar suara aktif/mati =====
// Nilai kunci "undianSound" dibaca lewat ref bersama (bukan sekali di setup
// komponen) agar perubahan di satu tab ikut terpakai di tab lain.
const SOUND_ON_STORAGE_KEY = "undianSound";

const readSoundOn = () => {
    try {
        return (localStorage.getItem(SOUND_ON_STORAGE_KEY) ?? "1") !== "0";
    } catch (e) {
        /* localStorage tidak tersedia: default aktif */
        return true;
    }
};

export const soundOn = ref(readSoundOn());

watch(soundOn, (value) => {
    try {
        const stored = localStorage.getItem(SOUND_ON_STORAGE_KEY) ?? "1";
        if (stored !== (value ? "1" : "0")) {
            localStorage.setItem(SOUND_ON_STORAGE_KEY, value ? "1" : "0");
        }
    } catch (e) {
        /* abaikan */
    }
});

const clampVolume = (value, fallback) => {
    const number = Number(value);
    if (!Number.isFinite(number)) return fallback;
    return Math.min(100, Math.max(0, Math.round(number)));
};

const readVolume = (key) => {
    try {
        const raw = localStorage.getItem(`${STORAGE_PREFIX}_${key}`);
        if (raw !== null && raw !== "") {
            return clampVolume(raw, SOUND_VOLUME_DEFAULTS[key]);
        }
    } catch (e) {
        /* localStorage tidak tersedia: pakai default */
    }
    return SOUND_VOLUME_DEFAULTS[key];
};

export const soundVolumes = reactive(
    Object.fromEntries(
        SOUND_VOLUME_FIELDS.map((field) => [
            field.key,
            readVolume(field.key),
        ]),
    ),
);

// Setiap perubahan slider langsung disimpan (dilewati bila nilai sudah
// sama dengan isi localStorage, mis. hasil sinkronisasi dari tab lain).
watch(
    soundVolumes,
    () => {
        SOUND_VOLUME_FIELDS.forEach(({ key }) => {
            try {
                const stored = localStorage.getItem(`${STORAGE_PREFIX}_${key}`);
                const next = String(soundVolumes[key]);
                if (stored !== next) {
                    localStorage.setItem(`${STORAGE_PREFIX}_${key}`, next);
                }
            } catch (e) {
                /* abaikan */
            }
        });
    },
    { deep: true },
);

export const resetSoundVolumes = () => {
    SOUND_VOLUME_FIELDS.forEach(({ key }) => {
        soundVolumes[key] = SOUND_VOLUME_DEFAULTS[key];
    });
    // Pilihan musik pengundian juga dikembalikan ke bawaan.
    selectedMusicTrack.value = MUSIC_TRACK_DEFAULT;
};

export const soundVolumeScale = (key) => {
    const value = Number(soundVolumes[key]);
    if (!Number.isFinite(value)) return 1;
    return Math.min(100, Math.max(0, value)) / 100;
};

// ===== Sinkronisasi pengaturan lintas tab =====
// Event "storage" hanya terpicu di tab LAIN, jadi perubahan pengaturan suara
// di satu tab langsung diterapkan di tab lain yang terbuka: pilihan musik
// berganti (langsung ikut memutar bila drum sedang berbunyi), saklar suara
// aktif/mati, dan volume. Tanpa ini, tab yang sudah terbuka memakai
// pengaturan lama saat pengundian dimulai.
window.addEventListener("storage", (event) => {
    try {
        if (event.key === MUSIC_TRACK_STORAGE_KEY) {
            const track = readMusicTrack();
            if (selectedMusicTrack.value !== track) {
                selectedMusicTrack.value = track;
            }
        } else if (event.key === SOUND_ON_STORAGE_KEY) {
            const value = readSoundOn();
            if (soundOn.value !== value) {
                soundOn.value = value;
            }
        } else if (
            event.key !== null &&
            event.key.startsWith(`${STORAGE_PREFIX}_`)
        ) {
            const key = event.key.slice(`${STORAGE_PREFIX}_`.length);
            // Hanya kunci volume yang dikenal; kunci lain diabaikan.
            if (!SOUND_VOLUME_FIELDS.some((field) => field.key === key)) {
                return;
            }

            // Baca ulang dari localStorage agar kunci yang terhapus kembali
            // ke nilai default (readVolume menangani nilainya).
            const value = readVolume(key);
            if (soundVolumes[key] !== value) {
                soundVolumes[key] = value;
            }
        }
        // event.key null = localStorage dikosongkan tab lain; volume & pilihan
        // musik memakai nilai default agar konsisten.
        else if (event.key === null) {
            const track = readMusicTrack();
            if (selectedMusicTrack.value !== track) {
                selectedMusicTrack.value = track;
            }

            const soundValue = readSoundOn();
            if (soundOn.value !== soundValue) {
                soundOn.value = soundValue;
            }

            SOUND_VOLUME_FIELDS.forEach(({ key }) => {
                const value = readVolume(key);
                if (soundVolumes[key] !== value) {
                    soundVolumes[key] = value;
                }
            });
        }
    } catch (e) {
        /* abaikan */
    }
});
