// Loop musik pengundian berbasis Web Audio.
// Dipakai halaman undian biasa & Grand Prize.
//
// MP3 di-decode menjadi AudioBuffer lalu diputar dengan
// AudioBufferSourceNode.loop = true. Loop dilakukan di level sample,
// sehingga tidak ada jeda/reinit decoder seperti pada elemen <audio>.

import { watch } from "vue";
import {
    soundVolumes,
    selectedMusicTrack,
    musicTrackSrc,
    MUSIC_TRACK_DEFAULT,
    MUSIC_TRACKS,
} from "./audioSettings";
import { blobCacheGet, blobCacheSet, blobCacheDelete } from "./blobCache";

// URL file untuk key track: track bawaan boleh dioverride lewat
// window.appConfig.drawMusicUrl (dari Blade), track lain memakai path
// yang terdaftar di audioSettings.js.
const trackUrl = (key) =>
    key === MUSIC_TRACK_DEFAULT && window.appConfig?.drawMusicUrl
        ? window.appConfig.drawMusicUrl
        : musicTrackSrc(key);

// Gain dasar saat slider volume musik 100%. Default slider 70%
// menghasilkan 2.0 x 0.7 = 1.4, sama dengan volume drum sebelumnya.
const MUSIC_BASE_GAIN = 2.0;

// Cache musik lokal (IndexedDB via blobCache): MP3 hanya diunduh SEKALI.
// Navigasi antar halaman selanjutnya membaca dari IndexedDB — tanpa request
// jaringan — sehingga Start langsung berbunyi tanpa menunggu unduhan.
const cacheKey = (key) => `music:${key}`;

const fetchArrayBuffer = async (url) => {
    const response = await fetch(url);
    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }
    return response.arrayBuffer();
};

const loadArrayBuffer = async (key, url) => {
    // 1) Coba cache lokal (IndexedDB).
    const cached = await blobCacheGet(cacheKey(key));
    if (cached instanceof ArrayBuffer && cached.byteLength > 0) {
        return cached;
    }

    // 2) Belum ada cache: unduh dari server lalu simpan.
    const data = await fetchArrayBuffer(url);
    await blobCacheSet(cacheKey(key), data.slice(0));
    return data;
};

const decodeBuffer = (ctx, data) =>
    new Promise((resolve, reject) => {
        const decoded = ctx.decodeAudioData(data, resolve, reject);
        // Safari lama mengembalikan Promise; callback di atas
        // tetap aman bila keduanya terpanggil.
        if (decoded && typeof decoded.then === "function") {
            decoded.then(resolve, reject);
        }
    });

// Decode + trim. Bila buffer cache korup (decode gagal), cache dibuang dan
// diunduh ulang dari server sekali.
const decodeCached = async (ctx, key, url, data) => {
    try {
        const decoded = await decodeBuffer(ctx, data);
        return decoded;
    } catch (error) {
        console.warn(`Buffer musik tercache korup, unduh ulang (${url}).`);
        await blobCacheDelete(cacheKey(key));
        const fresh = await fetchArrayBuffer(url);
        await blobCacheSet(cacheKey(key), fresh.slice(0));
        return decodeBuffer(ctx, fresh);
    }
};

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
 * Sintesis buffer tick roll yang MENIRU bunyi "tek-tek" slot milik
 * halaman undian ini (testSound): gelombang triangle 900-1400 Hz dengan
 * decay eksponensial 30ms persis seperti fungsi tone() halaman.
 * Jarak antar tick 70ms = interval ticker nama (spinTick) di halaman,
 * sehingga iramanya sama dengan deretan nama yang berganti-ganti.
 * Loop dibuat kelipatan jarak antar tick sehingga loop level sample mulus.
 */
const synthTickBuffer = (ctx) => {
    const sampleRate = ctx.sampleRate;
    // Jarak antar tick: 70ms, sama dengan interval spinTick di halaman.
    const tickInterval = Math.round(sampleRate * 0.07);
    // Loop 20 tick (1.4s): kelipatan interval, tidak ada tick terpotong.
    const length = tickInterval * 20;
    // Durasi tick 30ms, sama dengan durasi tone() "tek-tek" di halaman.
    const tickLength = Math.round(sampleRate * 0.03);

    const buffer = ctx.createBuffer(1, length, sampleRate);
    const data = buffer.getChannelData(0);

    // Gelombang triangle ala oscillator "triangle" Web Audio.
    const triangle = (phase) => (2 / Math.PI) * Math.asin(Math.sin(phase));

    for (
        let start = 0;
        start + tickLength <= length;
        start += tickInterval
    ) {
        // Frekuensi acak 900-1400 Hz per tick, persis testSound halaman.
        const freq = 900 + Math.random() * 500;
        for (let i = 0; i < tickLength; i++) {
            const t = i / sampleRate;
            // Decay eksponensial dari puncak ke 0.0001 dalam 30ms,
            // sama dengan exponentialRampToValueAtTime di tone().
            const env = Math.exp((Math.log(0.0001) * t) / 0.03);
            data[start + i] += 0.25 * env * triangle(2 * Math.PI * freq * t);
        }
    }

    return buffer;
};

/**
 * @param {Object} options
 * @param {() => AudioContext|null} options.ensureContext
 * @param {() => boolean} options.isEnabled
 */
export const createDrawMusicPlayer = ({ ensureContext, isEnabled }) => {
    let trackKey = selectedMusicTrack.value;
    // Buffer didekode per track: dipakai ulang agar ganti track langsung
    // berbunyi tanpa mengunduh ulang.
    const bufferCache = new Map();
    // Promise unduhan per key agar ganti track saat unduhan berjalan
    // tidak saling menimpa (hasil bisa ter-cache ke key yang salah).
    const loadPromises = new Map();
    let source = null;
    let gainNode = null;
    let wanted = false;
    let token = 0;

    const load = (key) => {
        if (bufferCache.has(key)) return Promise.resolve(bufferCache.get(key));
        if (loadPromises.has(key)) return loadPromises.get(key);

        const ctx = ensureContext();
        if (!ctx) return Promise.resolve(null);

        // Track sintesis (mis. tick roll): buffer dibuat langsung lewat
        // Web Audio, tanpa unduhan file.
        const track = MUSIC_TRACKS.find((item) => item.key === key);
        if (track && track.synth === "tick") {
            try {
                const buffer = synthTickBuffer(ctx);
                bufferCache.set(key, buffer);
                return Promise.resolve(buffer);
            } catch (error) {
                console.error("Gagal mensintesis tick roll:", error);
                return Promise.resolve(null);
            }
        }

        if (typeof fetch === "undefined") {
            return Promise.resolve(null);
        }

        const url = trackUrl(key);
        const promise = loadArrayBuffer(key, url)
            .then((data) => decodeCached(ctx, key, url, data))
            .then((decodedBuffer) => {
                const buffer = trimSilence(decodedBuffer, ctx);
                bufferCache.set(key, buffer);
                return buffer;
            })
            .catch((error) => {
                console.error(`Gagal memuat musik pengundian (${url}):`, error);
                return null;
            })
            .finally(() => {
                loadPromises.delete(key);
            });

        loadPromises.set(key, promise);
        return promise;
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

        // Muat track terpilih; bila gagal, jatuh ke track bawaan agar
        // pengundian tidak berjalan tanpa musik.
        let decodedBuffer = await load(trackKey);
        if (!decodedBuffer && trackKey !== MUSIC_TRACK_DEFAULT) {
            decodedBuffer = await load(MUSIC_TRACK_DEFAULT);
        }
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

    // Ganti track musik pengundian. Bila drum sedang berbunyi (pengundian
    // atau pratinjau), musik langsung lanjut memakai track baru.
    const setTrack = (key) => {
        if (!key || key === trackKey) return;
        const wasWanted = wanted;
        stop();
        trackKey = key;
        if (wasWanted) start();
    };

    // Watcher pilihan bersama (localStorage) dari audioSettings.js:
    // kedua halaman otomatis ikut berganti tanpa wiring tambahan.
    watch(selectedMusicTrack, (key) => setTrack(key));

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

    // Pra-muat track terpilih: dipanggil sejak interaksi pertama agar
    // Start langsung berbunyi tanpa menunggu unduhan file.
    const preload = () => load(trackKey);

    return { preload, start, stop, applyVolume };
};
