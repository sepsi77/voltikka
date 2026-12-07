// Shared engine for the "Vartti kerrallaan" music video.
// Every frame is a pure function of song time t (seconds): no clocks, no unseeded random,
// no state carried between frames. render.mjs calls window.renderFrame(t).

// index.html?vertical renders the native vertical version (1080 × 1920) from scenes-v/;
// the default is the 16:9 version from scenes/. W and H follow the format.
const VERTICAL = new URLSearchParams(location.search).has('vertical');
const W = VERTICAL ? 1080 : 1920;
const H = VERTICAL ? 1920 : 1080;
const SONG = window.SONG;

// ---------- palette (Voltikka tokens, pushed brighter for light on a dark screen) ----------
const P = {
    night: '#0B1426', navy: '#14213A', ink: '#16202E', snow: '#F5F6F1', ice: '#B7C6D9',
    fox: '#FF6A2B', foxDeep: '#C4501C', aurora: '#2BD39A', auroraDeep: '#1C7A5E',
    violet: '#8E6BD6', red: '#E5332A', gold: '#F2B42C', lake: '#3B7FC4',
    blueprint: '#0F3463', spruce: '#1F5A45', wool: '#EFE6D2',
};

// ---------- math ----------
const clamp = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x));
const lerp = (a, b, x) => a + (b - a) * x;
const span = (t, a, b) => clamp((t - a) / (b - a));
const ease = {
    out: (x) => 1 - Math.pow(1 - x, 3),
    in: (x) => x * x * x,
    inOut: (x) => (x < 0.5 ? 4 * x * x * x : 1 - Math.pow(-2 * x + 2, 3) / 2),
    back: (x) => { const c1 = 1.9, c3 = c1 + 1; return 1 + c3 * Math.pow(x - 1, 3) + c1 * Math.pow(x - 1, 2); },
    expo: (x) => (x >= 1 ? 1 : 1 - Math.pow(2, -10 * x)),
};
function rng(seed) { // mulberry32
    let a = seed >>> 0;
    return () => { a = (a + 0x6D2B79F5) >>> 0; let r = Math.imul(a ^ (a >>> 15), 1 | a); r = (r + Math.imul(r ^ (r >>> 7), 61 | r)) ^ r; return ((r ^ (r >>> 14)) >>> 0) / 4294967296; };
}
const hash = (n) => rng(Math.floor(n) * 7919 + 13)();

// ---------- beat grid ----------
const BEATS = SONG.beats;
const DOWNBEATS = BEATS.filter((_, i) => i % 4 === SONG.downbeatOffset);
function idxBefore(list, t) { // index of last element <= t, or -1
    let lo = 0, hi = list.length - 1, ans = -1;
    while (lo <= hi) { const m = (lo + hi) >> 1; if (list[m] <= t) { ans = m; lo = m + 1; } else hi = m - 1; }
    return ans;
}
const beat = {
    index: (t) => idxBefore(BEATS, t),
    pulse: (t, k = 7) => { const i = idxBefore(BEATS, t); return i < 0 ? 0 : Math.exp(-(t - BEATS[i]) * k); },
    down: (t, k = 5) => { const i = idxBefore(DOWNBEATS, t); return i < 0 ? 0 : Math.exp(-(t - DOWNBEATS[i]) * k); },
    bar: (t) => idxBefore(DOWNBEATS, t),
    phase: (t) => { const i = idxBefore(BEATS, t); if (i < 0 || i >= BEATS.length - 1) return 0; return (t - BEATS[i]) / (BEATS[i + 1] - BEATS[i]); },
    after: (t0, t) => BEATS.filter((b) => b >= t0 && b <= t).length, // beats since t0
};

// ---------- lyrics ----------
// word('pois', 32) -> the word "pois" whose start is nearest 32 s: {w, s, e}
function word(text, near) {
    let best = null;
    for (const l of SONG.lines) for (const w of l.words) {
        if (w.w.toLowerCase() !== text.toLowerCase()) continue;
        if (!best || Math.abs(w.s - near) < Math.abs(best.s - near)) best = w;
    }
    if (!best) throw new Error(`word not found: ${text} near ${near}`);
    return best;
}

// ---------- type ----------
const FONT = { display: '"Bricolage Grotesque"', sans: 'Figtree', mono: '"JetBrains Mono"' };
function setFont(ctx, size, { family = FONT.display, weight = 800, stretch = 'normal' } = {}) {
    ctx.font = `${weight} ${size}px ${family}`;
    ctx.fontStretch = stretch; // 'condensed' = wdth 75 for Bricolage
    ctx.fontKerning = 'normal';
}
// A word that slams in at its sung time: big and transparent -> snapped in place. Never before its sound.
function slam(ctx, text, x, y, size, t0, t, o = {}) {
    if (t < t0) return 0;
    const p = span(t, t0, t0 + (o.dur ?? 0.13));
    const s = lerp(o.from ?? 1.5, 1, ease.out(p));
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate(o.rot ?? 0);
    ctx.scale(s, s);
    ctx.globalAlpha *= clamp(p * 2.5) * (o.alpha ?? 1);
    setFont(ctx, size, o);
    ctx.textAlign = o.align ?? 'center';
    ctx.textBaseline = o.baseline ?? 'alphabetic';
    if (o.letterSpacing) ctx.letterSpacing = `${o.letterSpacing}px`;
    if (o.glow) { ctx.shadowColor = o.glow; ctx.shadowBlur = o.glowBlur ?? 30; }
    if (o.stroke) { ctx.lineWidth = o.strokeWidth ?? 6; ctx.strokeStyle = o.stroke; ctx.lineJoin = 'round'; ctx.strokeText(text, 0, 0); }
    ctx.fillStyle = o.color ?? P.snow;
    ctx.fillText(text, 0, 0);
    ctx.restore();
    return p;
}

// ---------- drawing helpers ----------
function camera(ctx, { zoom = 1, rot = 0, x = 0, y = 0 } = {}) {
    ctx.translate(W / 2 + x, H / 2 + y);
    ctx.rotate(rot);
    ctx.scale(zoom, zoom);
    ctx.translate(-W / 2, -H / 2);
}
function shake(t, amount, seed = 1) {
    const f = Math.floor(t * 30);
    return { x: (hash(f * 3 + seed) - 0.5) * 2 * amount, y: (hash(f * 5 + seed + 1) - 0.5) * 2 * amount };
}
// Polyline of a price series fitted into a box; returns points.
function seriesPoints(values, x, y, w, h, { min, max } = {}) {
    const lo = min ?? Math.min(...values), hi = max ?? Math.max(...values);
    return values.map((v, i) => [x + (i / (values.length - 1)) * w, y + h - ((v - lo) / (hi - lo || 1)) * h]);
}
function strokePath(ctx, pts, upTo = 1) {
    const n = Math.max(2, Math.floor(pts.length * clamp(upTo)));
    ctx.beginPath();
    ctx.moveTo(pts[0][0], pts[0][1]);
    for (let i = 1; i < n; i++) ctx.lineTo(pts[i][0], pts[i][1]);
    const frac = pts.length * clamp(upTo) - n;
    if (n < pts.length && frac > 0) ctx.lineTo(lerp(pts[n - 1][0], pts[n][0], frac), lerp(pts[n - 1][1], pts[n][1], frac));
    ctx.stroke();
}
// The motif: the spot price line, glowing. Drawn twice (wide glow + core).
function glowLine(ctx, pts, { color = P.fox, width = 6, glow = 28, upTo = 1 } = {}) {
    ctx.save();
    ctx.lineJoin = 'round'; ctx.lineCap = 'round';
    ctx.strokeStyle = color; ctx.shadowColor = color; ctx.shadowBlur = glow;
    ctx.lineWidth = width; strokePath(ctx, pts, upTo);
    ctx.shadowBlur = 0; ctx.strokeStyle = '#FFE9D8'; ctx.lineWidth = width * 0.35; strokePath(ctx, pts, upTo);
    ctx.restore();
}

// ---------- film finish: grain + vignette ----------
const GRAIN = [0, 1, 2, 3].map((k) => {
    const c = document.createElement('canvas'); c.width = 480; c.height = 270;
    const g = c.getContext('2d'); const img = g.createImageData(480, 270); const r = rng(1000 + k);
    for (let i = 0; i < img.data.length; i += 4) { const v = 128 + (r() - 0.5) * 255; img.data[i] = img.data[i + 1] = img.data[i + 2] = v; img.data[i + 3] = 255; }
    g.putImageData(img, 0, 0); return c;
});
function finish(ctx, t, { grain = 0.10, vignette = 0.55 } = {}) {
    ctx.save();
    ctx.globalCompositeOperation = 'overlay';
    ctx.globalAlpha = grain;
    ctx.imageSmoothingEnabled = false;
    ctx.drawImage(GRAIN[Math.floor(t * 24) % 4], 0, 0, W, H);
    ctx.restore();
    if (vignette > 0) {
        const g = VERTICAL ? ctx.createRadialGradient(W / 2, H / 2, W * 0.5, W / 2, H / 2, H * 0.62)
            : ctx.createRadialGradient(W / 2, H / 2, H * 0.35, W / 2, H / 2, H * 1.05);
        g.addColorStop(0, 'rgba(0,0,0,0)'); g.addColorStop(1, `rgba(0,0,0,${vignette})`);
        ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
    }
}
function flash(ctx, amount, color = '#fff') {
    if (amount <= 0.003) return;
    ctx.save(); ctx.globalAlpha = clamp(amount); ctx.fillStyle = color; ctx.fillRect(0, 0, W, H); ctx.restore();
}

// ---------- scenes ----------
// Each scene file pushes {name, start, end, draw(ctx, t, lt)} (lt = t - start). scene() registers a
// 16:9 scene (scenes/), vscene() a vertical one (scenes-v/); only the current format's list is kept,
// so both sets of files load in either format and the vertical files can reuse 16:9 helpers.
window.SCENES = [];
function scene(def) { if (!VERTICAL) window.SCENES.push(def); }
function vscene(def) { if (VERTICAL) window.SCENES.push(def); }

// The price meter's story: [time, c/kWh]; eased between keys. Scenes add keys with meterKey().
const METER = [];
function meterKey(t, v) { METER.push([t, v]); METER.sort((a, b) => a[0] - b[0]); }
function meterValue(t) {
    if (!METER.length) return 0;
    if (t <= METER[0][0]) return METER[0][1];
    for (let i = 1; i < METER.length; i++) {
        const [t1, v1] = METER[i], [t0, v0] = METER[i - 1];
        if (t <= t1) return lerp(v0, v1, ease.inOut(span(t, Math.max(t0, t1 - 0.6), t1))); // reach v1 at t1
    }
    return METER[METER.length - 1][1];
}

function renderFrame(t) {
    const ctx = window.__ctx;
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.globalAlpha = 1; ctx.globalCompositeOperation = 'source-over'; ctx.shadowBlur = 0; ctx.letterSpacing = '0px';
    ctx.fillStyle = P.night; ctx.fillRect(0, 0, W, H);
    const s = window.SCENES.find((x) => t >= x.start && t < x.end);
    if (s) { ctx.save(); s.draw(ctx, t, t - s.start); ctx.restore(); }
    else { setFont(ctx, 40, { family: FONT.mono, weight: 400 }); ctx.fillStyle = P.ice; ctx.textAlign = 'center'; ctx.fillText(`(no scene) ${t.toFixed(2)} s`, W / 2, H / 2); }
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.globalAlpha = 1; ctx.shadowBlur = 0; ctx.filter = 'none';
    paper(ctx, 0.32);
    const flag = (v) => (typeof v === 'function' ? v(t) : v);
    if (!flag(s?.noMeter)) (VERTICAL ? meterV : meter)(ctx, t, meterValue(t), { wobble: s?.meterWobble?.(t) ?? 0 });
    if (!flag(s?.noKaraoke)) (VERTICAL ? karaokeV : karaoke)(ctx, t);
    if (!flag(s?.noWatermark)) (VERTICAL ? watermarkV : watermark)(ctx);
    finish(ctx, t, s?.finish ?? { grain: 0.06, vignette: 0.25 });
}
window.renderFrame = renderFrame;
