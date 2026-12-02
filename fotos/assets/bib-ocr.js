/* ================================================================
 *  RV HARD – OFFLINE STARTNUMMER-ERKENNUNG (OCR mit Tesseract.js)
 * ================================================================
 *  Läuft KOMPLETT im Browser des Admins:
 *   - kostenlos & open source (Tesseract.js / WASM)
 *   - kein API-Key, kein Server-Aufruf, kein Limit
 *   - Fotos verlassen den PC NICHT
 *
 *  Ergebnis: pro Foto werden NUR klar lesbare Startnummern übernommen
 *  und in `photo.bibNumbers` (String-Array) geschrieben – exakt das
 *  Format, das die Galerie bereits nutzt (z.B. ["42","17"]).
 *  Ist nichts sicher lesbar, bleibt das Feld leer (NICHT raten!).
 *
 *  Öffentliche API (window.FGBibOcr):
 *    on({ onResult, onState })  → Callbacks registrieren
 *    enqueue(photos)            → Fotos zur Erkennung einreihen
 *    clear()                    → Warteschlange leeren
 *    stop()                     → laufende Erkennung abbrechen
 *    queueLength()              → Anzahl wartender Fotos
 *    isRunning()                → läuft gerade eine Erkennung?
 * ================================================================ */
(function () {
    'use strict';
    if (window.FGBibOcr) return;

    /* ---- Konfiguration ---- */
    const TESSERACT_CDN = 'https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js';
    const LANG          = 'eng';   /* Zahlen funktionieren mit dem englischen Modell zuverlässig */
    const MAX_WIDTH     = 1800;    /* Arbeitsbreite für OCR – kleiner = schneller, größer = genauer */
    const MIN_CONF      = 78;      /* Tesseract-Wort-Konfidenz (0..100) – darunter = verwerfen (kein Raten!) */
    const MAX_PER_PHOTO = 4;       /* Schutz gegen Müll: max. so viele Startnummern pro Foto */

    let _libPromise   = null;   /* lädt Tesseract.js nur EINMAL */
    let _workerPromise = null;  /* erzeugt den Worker nur EINMAL und verwendet ihn wieder */
    let _worker        = null;

    let _queue         = [];    /* [{ photo }] */
    let _running       = false;
    let _stopRequested = false;

    let _handlers = { onResult: null, onState: null };

    /* ---------- Tesseract.js nachladen (erst bei Bedarf!) ---------- */
    function loadLib() {
        if (window.Tesseract) return Promise.resolve(window.Tesseract);
        if (_libPromise) return _libPromise;
        _libPromise = new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = TESSERACT_CDN;
            s.async = true;
            s.onload = () => window.Tesseract ? resolve(window.Tesseract) : reject(new Error('Tesseract nicht verfügbar'));
            s.onerror = () => reject(new Error('Tesseract.js konnte nicht geladen werden (Internet nötig?)'));
            document.head.appendChild(s);
        });
        return _libPromise;
    }

    /* ---------- Worker holen (wird wiederverwendet) ---------- */
    async function getWorker() {
        if (_worker) return _worker;
        if (_workerPromise) return _workerPromise;

        _workerPromise = (async () => {
            const Tesseract = await loadLib();
            /* createWorker(lang, oem=1 (LSTM), options) – Modell wird beim 1. Mal geladen
               und danach im Browser (IndexedDB) gecacht → danach praktisch offline. */
            const worker = await Tesseract.createWorker(LANG, 1, {
                logger: () => {} /* Fortschritt je Bild melden wir selbst über die Warteschlange */
            });
            /* Nur Ziffern erkennen + Textsatz „sparse text“ (verstreute Zahlen wie Startnummern) */
            try {
                await worker.setParameters({
                    tessedit_char_whitelist: '0123456789',
                    tessedit_pageseg_mode: '11'
                });
            } catch (e) { /* Parameter nicht unterstützt → Standard nutzen */ }
            _worker = worker;
            return worker;
        })();

        return _workerPromise;
    }

    /* ---------- Datei → Canvas (verkleinert, spart Rechenzeit) ---------- */
    async function fileToCanvas(file) {
        let source = null;
        try {
            if (window.createImageBitmap) {
                source = await createImageBitmap(file);
            }
        } catch (e) { source = null; }

        if (!source) {
            /* Fallback für alte Browser: klassisches Image-Objekt */
            source = await new Promise((resolve, reject) => {
                const url = URL.createObjectURL(file);
                const img = new Image();
                img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
                img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('Bild nicht lesbar')); };
                img.src = url;
            });
        }

        const w = source.width || source.naturalWidth;
        const h = source.height || source.naturalHeight;
        const scale = Math.min(1, MAX_WIDTH / w);
        const cw = Math.max(1, Math.round(w * scale));
        const ch = Math.max(1, Math.round(h * scale));

        const canvas = document.createElement('canvas');
        canvas.width = cw;
        canvas.height = ch;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(source, 0, 0, cw, ch);
        if (source.close) { try { source.close(); } catch (e) {} }
        return canvas;
    }

    /* ---------- Wörter aus der Tesseract-Antwort sammeln (v4 + v5 kompatibel) ---------- */
    function collectWords(data) {
        const out = [];
        if (Array.isArray(data.words) && data.words.length) {
            return data.words;
        }
        const blocks = data.blocks || [];
        blocks.forEach(b => (b.paragraphs || []).forEach(p =>
            (p.lines || []).forEach(l => (l.words || []).forEach(w => out.push(w)))
        ));
        return out;
    }

    /* ---------- Startnummern aus dem OCR-Ergebnis filtern (KEIN Raten!) ---------- */
    function extractBibs(data) {
        const words = collectWords(data);
        const byValue = new Map(); /* value → höchste Konfidenz */

        for (const w of words) {
            const raw = String(w.text || '').replace(/[^0-9]/g, '').trim();
            /* Nur reine Zahlen mit 1–4 Ziffern sind plausible Startnummern */
            if (!/^\d{1,4}$/.test(raw)) continue;

            const value = parseInt(raw, 10);
            if (!(value >= 1 && value <= 9999)) continue;

            const conf = typeof w.confidence === 'number' ? w.confidence : 0;
            if (conf < MIN_CONF) continue; /* unsicher → verwerfen */

            if (!byValue.has(value) || byValue.get(value) < conf) byValue.set(value, conf);
        }

        return Array.from(byValue.entries())
            .sort((a, b) => b[1] - a[1])
            .slice(0, MAX_PER_PHOTO)
            .map(e => String(e[0]));
    }

    /* ---------- Status an die Oberfläche melden ---------- */
    function emitState(extra) {
        if (typeof _handlers.onState === 'function') {
            _handlers.onState(Object.assign({ running: _running, pending: _queue.length }, extra || {}));
        }
    }
    function emitResult(photo) {
        if (typeof _handlers.onResult === 'function') _handlers.onResult(photo);
    }

    /* ---------- Warteschlange abarbeiten (immer nur 1 Bild gleichzeitig) ---------- */
    async function runQueue() {
        if (_running) return;
        _running = true;
        _stopRequested = false;
        emitState();

        try {
            while (_queue.length) {
                if (_stopRequested) break;
                const job = _queue.shift();
                const photo = job.photo;

                /* Schon manuell getaggt? → nicht überschreiben! */
                if (photo.bibNumbers && photo.bibNumbers.length) { emitState(); continue; }

                try {
                    const worker = await getWorker();
                    const canvas = await fileToCanvas(photo.file);
                    const { data } = await worker.recognize(canvas, {}, { text: true, blocks: true });
                    const bibs = extractBibs(data);
                    if (bibs.length) {
                        photo.bibNumbers = bibs;
                        photo._autoBib = true; /* merken: automatisch erkannt → Admin soll prüfen */
                    }
                } catch (e) {
                    console.warn('[FGBibOcr] Erkennung fehlgeschlagen für', photo.filename || photo.id, e);
                }

                emitResult(photo);
                emitState();
            }
        } finally {
            _running = false;
            if (_stopRequested) _queue = [];
            emitState();
        }
    }

    /* ---------- Öffentliche API ---------- */
    window.FGBibOcr = {
        on(handlers) {
            if (handlers && typeof handlers === 'object') {
                if (typeof handlers.onResult === 'function') _handlers.onResult = handlers.onResult;
                if (typeof handlers.onState === 'function') _handlers.onState = handlers.onState;
            }
        },
        enqueue(photos) {
            if (!Array.isArray(photos) || !photos.length) return;
            let added = 0;
            for (const p of photos) {
                if (!p || !p.file) continue;
                if (_queue.some(j => j.photo === p)) continue;
                _queue.push({ photo: p });
                added++;
            }
            if (added) { emitState(); runQueue(); }
        },
        clear() { _queue = []; emitState(); },
        stop() { _stopRequested = true; },
        queueLength() { return _queue.length; },
        isRunning() { return _running; }
    };
})();
