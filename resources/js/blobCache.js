// Cache blob lokal (IndexedDB) untuk aset yang diunduh ulang tiap kali
// halaman dimuat (musik pengundian, gambar background bawaan).
//
// Kenapa IndexedDB, bukan localStorage?
// - localStorage hanya bisa menyimpan string; blob harus di-encode
//   base64 ( Ukuran +33%, lambat, mudah melebihi kuota ~5MB ).
// - IndexedDB menyimpan blob/ArrayBuffer asli dengan kuota besar.
//
// Pola sama dengan cache background di BackgroundSetting.vue
// (DB 'undianBackgroundStore'). Di sini dipakai satu database terpisah
// agar data background custom tidak tersentuh saat cache aset dibersihkan.
//
// Pemakaian:
//   const ab = await blobCacheGet('music:drumroll');      // ArrayBuffer|null
//   await blobCacheSet('music:drumroll', arrayBuffer);    // simpan hasil fetch
//   await blobCacheDelete('music:drumroll');              // hapus entri

const DB_NAME = "undianAssetCache";
const STORE_NAME = "blobs";
const DB_VERSION = 1;

let dbPromise = null;

const openDatabase = () => {
    if (dbPromise) return dbPromise;

    dbPromise = new Promise((resolve, reject) => {
        if (typeof indexedDB === "undefined") {
            reject(new Error("Browser ini tidak mendukung IndexedDB."));
            return;
        }

        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains(STORE_NAME)) {
                db.createObjectStore(STORE_NAME);
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });

    return dbPromise;
};

// Baca satu entri cache. Kembalikan null bila tidak ada / DB gagal dibuka
// (cache boleh gagal tanpa memutus fitur utama).
export const blobCacheGet = async (key) => {
    try {
        const db = await openDatabase();
        return await new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, "readonly");
            const request = tx.objectStore(STORE_NAME).get(key);
            request.onsuccess = () => {
                const value = request.result ?? null;
                // Normalisasi kembali ke ArrayBuffer (Blob -> ArrayBuffer)
                // agar bisa langsung didecode AudioContext / dibuat URL.
                if (value instanceof Blob) {
                    value.arrayBuffer().then(resolve, () => resolve(null));
                } else {
                    resolve(value);
                }
            };
            request.onerror = () => reject(request.error);
        });
    } catch (error) {
        console.warn("Cache blob baca gagal:", error?.message || error);
        return null;
    }
};

// Simpan ArrayBuffer/Blob ke cache. Gagal ditelan (cache bersifat opsional).
export const blobCacheSet = async (key, value) => {
    try {
        const db = await openDatabase();
        await new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, "readwrite");
            tx.objectStore(STORE_NAME).put(value, key);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
            tx.onabort = () => reject(tx.error);
        });
        return true;
    } catch (error) {
        console.warn("Cache blob tulis gagal:", error?.message || error);
        return false;
    }
};

// Hapus satu entri (mis. bila unduhan sebelumnya ternyata korup).
export const blobCacheDelete = async (key) => {
    try {
        const db = await openDatabase();
        await new Promise((resolve, reject) => {
            const tx = db.transaction(STORE_NAME, "readwrite");
            tx.objectStore(STORE_NAME).delete(key);
            tx.oncomplete = () => resolve(true);
            tx.onerror = () => reject(tx.error);
            tx.onabort = () => reject(tx.error);
        });
        return true;
    } catch (error) {
        console.warn("Cache blob hapus gagal:", error?.message || error);
        return false;
    }
};
