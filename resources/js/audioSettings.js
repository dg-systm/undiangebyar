import { reactive, watch } from "vue";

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

// Setiap perubahan slider langsung disimpan.
watch(
    soundVolumes,
    () => {
        SOUND_VOLUME_FIELDS.forEach(({ key }) => {
            try {
                localStorage.setItem(
                    `${STORAGE_PREFIX}_${key}`,
                    String(soundVolumes[key]),
                );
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
};

export const soundVolumeScale = (key) => {
    const value = Number(soundVolumes[key]);
    if (!Number.isFinite(value)) return 1;
    return Math.min(100, Math.max(0, value)) / 100;
};
