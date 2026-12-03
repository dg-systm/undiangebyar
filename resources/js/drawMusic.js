// Loop musik pengundian berbasis Web Audio.
// Dipakai halaman undian biasa & Grand Prize.
//
// MP3 di-decode menjadi AudioBuffer lalu diputar dengan
// AudioBufferSourceNode.loop = true. Loop dilakukan di level sample,
// sehingga tidak ada jeda/reinit decoder seperti pada elemen <audio>.

import { soundVolumes } from "./audioSettings";

const DEFAULT_MUSIC_URL = "/audio/drum-roll-loop-undian.mp3";

// Gain dasar saat slider volume musik 100%. Default slider 70%
// menghasilkan 2.0 x 0.7 = 1.4, sama dengan volume drum sebelumnya.
const MUSIC_BASE_GAIN = 2.0;

const musicGain = () => {
    const volume = Number(soundVolumes.music);
    if (!Number.isFinite(volume)) return MUSIC_BASE_GAIN;
    return MUSIC_BASE_GAIN * (Math.min(100, Math.max(0, volume)) / 100);
};

// Potong keheningan di awal/akhir buffer (bila ada) agar sambungan loop
// tidak menyisakan jeda senyap akibat encoder delay MP3.
const trimSilence = (buffer, ctx) => {
    if (!buffer) return buffer;

    const threshold = 0.001;
    const minSamples = Math.ceil(buffer.sampleRate * 0.002);
    const channels = [];
    for (let ch = 0; ch < buffer.numberOfChannels; ch++) {
        channels.push(buffer.getChannelData(ch));
    }

    let start = 0;
    let end = buffer.length - 1;

    const isAudible = (index) => {
        for (let ch = 0; ch < channels.length; ch++) {
            if (Math.abs(channels[ch][index]) > threshold) return true;
        }
        return false;
    };

    while (start <= end && !isAudible(start)) start++;
    while (end >= start && !isAudible(end)) end--;

    const leading = start;
    const trailing = buffer.length - 1 - end;
    if (end <= start || (leading < minSamples && trailing < minSamples)) {
        return buffer;
    }

    const trimmed = ctx.createBuffer(
        buffer.numberOfChannels,
        end - start + 1,
        buffer.sampleRate,
    );
    for (let ch = 0; ch < buffer.numberOfChannels; ch++) {
        trimmed.copyToChannel(channels[ch].subarray(start, end + 1), ch);
    }
    return trimmed;
};

/**
 * @param {Object} options
 * @param {() => AudioContext|null} options.ensureContext
 * @param {() => boolean} options.isEnabled
 * @param {string} [options.src]
 */
export const createDrawMusicPlayer = ({ ensureContext, isEnabled, src }) => {
    const musicUrl =
        src || window.appConfig?.drawMusicUrl || DEFAULT_MUSIC_URL;

    let buffer = null;
    let loadPromise = null;
    let source = null;
    let gainNode = null;
    let wanted = false;
    let token = 0;

    const load = () => {
        if (buffer) return Promise.resolve(buffer);
        if (loadPromise) return loadPromise;

        const ctx = ensureContext();
        if (!ctx || typeof fetch === "undefined") {
            return Promise.resolve(null);
        }

        loadPromise = fetch(musicUrl)
            .then((response) => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }
                return response.arrayBuffer();
            })
            .then(
                (data) =>
                    new Promise((resolve, reject) => {
                        const decoded = ctx.decodeAudioData(
                            data,
                            resolve,
                            reject,
                        );
                        // Safari lama mengembalikan Promise; callback di atas
                        // tetap aman bila keduanya terpanggil.
                        if (decoded && typeof decoded.then === "function") {
                            decoded.then(resolve, reject);
                        }
                    }),
            )
            .then((decodedBuffer) => {
                buffer = trimSilence(decodedBuffer, ctx);
                return buffer;
            })
            .catch((error) => {
                console.error("Gagal memuat musik pengundian:", error);
                return null;
            })
            .finally(() => {
                loadPromise = null;
            });

        return loadPromise;
    };

    const stop = () => {
        wanted = false;
        token += 1;

        if (source) {
            try {
                source.stop();
            } catch (e) {
                /* sudah berhenti */
            }
            try {
                source.disconnect();
            } catch (e) {
                /* abaikan */
            }
            source = null;
        }

        if (gainNode) {
            try {
                gainNode.disconnect();
            } catch (e) {
                /* abaikan */
            }
            gainNode = null;
        }
    };

    const start = async () => {
        if (!isEnabled()) return;

        const ctx = ensureContext();
        if (!ctx) return;

        // Mulai dari awal setiap pengundian baru.
        stop();
        wanted = true;
        const current = ++token;

        const decodedBuffer = await load();
        if (!wanted || current !== token || !isEnabled()) return;
        if (!decodedBuffer) return;

        try {
            if (ctx.state === "suspended") {
                await ctx.resume();
            }
        } catch (e) {
            /* abaikan; source tetap dijadwalkan */
        }

        if (!wanted || current !== token || !isEnabled()) return;

        try {
            const nextSource = ctx.createBufferSource();
            nextSource.buffer = decodedBuffer;
            nextSource.loop = true;
            nextSource.loopStart = 0;
            nextSource.loopEnd = decodedBuffer.duration;

            const nextGain = ctx.createGain();
            nextGain.gain.value = musicGain();

            nextSource.connect(nextGain);
            nextGain.connect(ctx.destination);
            nextSource.start(0);

            source = nextSource;
            gainNode = nextGain;
        } catch (error) {
            console.error("Gagal memutar musik pengundian:", error);
        }
    };

    // Ubah volume drum yang sedang berbunyi tanpa memulai ulang loop.
    // Dipakai saat slider volume musik digeser.
    const applyVolume = () => {
        if (!gainNode) return;
        const ctx = ensureContext();
        if (!ctx) return;

        const target = musicGain();
        try {
            gainNode.gain.setTargetAtTime(target, ctx.currentTime, 0.03);
        } catch (e) {
            gainNode.gain.value = target;
        }
    };

    return { preload: load, start, stop, applyVolume };
};
