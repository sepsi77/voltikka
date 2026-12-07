// Cartoon toolkit: wobbly ink shapes ("boil" at 12 drawings per second), watercolour washes,
// paper texture, the karaoke pill, comic sound words, the price meter and the two characters.
// Pure functions of t. Cached offscreen canvases depend only on their key, never on time.

const INK = '#2A2233';
const LINE = 5;
const C = {
    skin: '#F4C9A4', cheek: '#F08A7E', hair: '#5A3A2A', sweater: '#C8362B', sweaterBand: '#F5F1E6',
    pants: '#2F4A7A', sock: '#F5F1E6', sockRed: '#C8362B', sockGreen: '#1F7A55',
    wall: '#F3E2C7', floor: '#C98A4E', floorDark: '#A8703C', night: '#24304F', curtain: '#C8302F',
    gold: '#F2B42C', low: '#2BB37F', mid: '#F2A12C', high: '#E5332A', sky: '#9FC6E8',
};

// ---------- boil + wobbly shapes ----------
const boilFrame = (t) => Math.floor(t * 12);
function jitter(points, t, seed, amp = 1.6) {
    const f = boilFrame(t);
    return points.map(([x, y], i) => {
        const r = rng(f * 7919 + seed * 104729 + i * 31);
        return [x + (r() - 0.5) * 2 * amp, y + (r() - 0.5) * 2 * amp];
    });
}
function smoothClosed(ctx, pts) {
    const n = pts.length;
    ctx.beginPath();
    const mid = (a, b) => [(a[0] + b[0]) / 2, (a[1] + b[1]) / 2];
    let m = mid(pts[n - 1], pts[0]);
    ctx.moveTo(m[0], m[1]);
    for (let i = 0; i < n; i++) { const p = pts[i], q = mid(p, pts[(i + 1) % n]); ctx.quadraticCurveTo(p[0], p[1], q[0], q[1]); }
    ctx.closePath();
}
function ellipsePts(cx, cy, rx, ry, n = 24) {
    return Array.from({ length: n }, (_, i) => { const a = (i / n) * Math.PI * 2; return [cx + Math.cos(a) * rx, cy + Math.sin(a) * ry]; });
}
function rrectPts(x, y, w, h, r, per = 4) {
    r = Math.min(r, w / 2, h / 2);
    const pts = [];
    const corner = (cx, cy, a0) => { for (let i = 0; i <= per; i++) { const a = a0 + (i / per) * Math.PI / 2; pts.push([cx + Math.cos(a) * r, cy + Math.sin(a) * r]); } };
    const edge = (x0, y0, x1, y1) => { const len = Math.hypot(x1 - x0, y1 - y0); const k = Math.max(1, Math.floor(len / 60)); for (let i = 1; i < k; i++) pts.push([lerp(x0, x1, i / k), lerp(y0, y1, i / k)]); };
    corner(x + w - r, y + r, -Math.PI / 2); edge(x + w, y + r, x + w, y + h - r);
    corner(x + w - r, y + h - r, 0); edge(x + w - r, y + h, x + r, y + h);
    corner(x + r, y + h - r, Math.PI / 2); edge(x, y + h - r, x, y + r);
    corner(x + r, y + r, Math.PI); edge(x + r, y, x + w - r, y);
    return pts;
}
function shape(ctx, pts, t, seed, { fill, stroke = INK, width = LINE, amp = 1.6 } = {}) {
    smoothClosed(ctx, jitter(pts, t, seed, amp));
    if (fill) { ctx.fillStyle = fill; ctx.fill(); }
    if (stroke) { ctx.lineWidth = width; ctx.strokeStyle = stroke; ctx.lineJoin = 'round'; ctx.stroke(); }
}
const blob = (ctx, cx, cy, rx, ry, t, seed, o) => shape(ctx, ellipsePts(cx, cy, rx, ry), t, seed, o);
const box = (ctx, x, y, w, h, r, t, seed, o) => shape(ctx, rrectPts(x, y, w, h, r), t, seed, o);
function inkLine(ctx, pts, t, seed, { color = INK, width = LINE, amp = 1.2, cap = 'round' } = {}) {
    if (pts.length < 2) return; // e.g. a panel still off-screen
    const j = jitter(pts, t, seed, amp);
    ctx.beginPath(); ctx.moveTo(j[0][0], j[0][1]);
    for (let i = 1; i < j.length; i++) ctx.lineTo(j[i][0], j[i][1]);
    ctx.lineWidth = width; ctx.strokeStyle = color; ctx.lineCap = cap; ctx.lineJoin = 'round'; ctx.stroke();
}
// Limb from p0 through two segments; returns end point.
function limb(ctx, x, y, a1, l1, a2, l2, t, seed, color, width) {
    const ex = x + Math.cos(a1) * l1, ey = y + Math.sin(a1) * l1;
    const hx = ex + Math.cos(a1 + a2) * l2, hy = ey + Math.sin(a1 + a2) * l2;
    inkLine(ctx, [[x, y], [ex, ey], [hx, hy]], t, seed, { color: INK, width: width + LINE * 2 });
    inkLine(ctx, [[x, y], [ex, ey], [hx, hy]], t, seed, { color, width, amp: 0 });
    return [hx, hy];
}

// ---------- cached textures ----------
const _cache = new Map();
function cached(key, w, h, paint) {
    if (_cache.has(key)) return _cache.get(key);
    const c = document.createElement('canvas'); c.width = w; c.height = h;
    paint(c.getContext('2d'), w, h); _cache.set(key, c); return c;
}
// Watercolour wash: soft blotches of the given colours on a base, like the P(doom) backdrops.
function wash(key, base, colors, { blotches = 26, blur = 40, w = W, h = H, rays = 0 } = {}) {
    return cached(`wash:${key}`, w, h, (g) => {
        const r = rng(key.split('').reduce((a, ch) => a * 31 + ch.charCodeAt(0), 7) >>> 0);
        g.fillStyle = base; g.fillRect(0, 0, w, h);
        g.filter = `blur(${blur}px)`;
        if (rays) { // sunburst
            for (let i = 0; i < rays; i++) {
                const a0 = (i / rays) * Math.PI * 2, a1 = a0 + Math.PI / rays;
                g.globalAlpha = 0.35; g.fillStyle = colors[i % colors.length];
                g.beginPath(); g.moveTo(w / 2, h * 0.45);
                g.arc(w / 2, h * 0.45, w, a0, a1); g.closePath(); g.fill();
            }
        }
        for (let i = 0; i < blotches; i++) {
            g.globalAlpha = 0.18 + r() * 0.25; g.fillStyle = colors[Math.floor(r() * colors.length)];
            g.beginPath(); g.ellipse(r() * w, r() * h, 80 + r() * 320, 60 + r() * 220, r() * 3, 0, Math.PI * 2); g.fill();
        }
        g.filter = 'none'; g.globalAlpha = 1;
        // pigment edges
        for (let i = 0; i < blotches / 2; i++) {
            g.globalAlpha = 0.06; g.strokeStyle = colors[Math.floor(r() * colors.length)]; g.lineWidth = 3;
            g.beginPath(); g.ellipse(r() * w, r() * h, 60 + r() * 260, 50 + r() * 180, r() * 3, 0, Math.PI * 2); g.stroke();
        }
        g.globalAlpha = 1;
    });
}
const PAPER = cached('paper', W, H, (g, w, h) => {
    const r = rng(42);
    g.fillStyle = '#808080'; g.fillRect(0, 0, w, h);
    const img = g.getImageData(0, 0, w, h);
    for (let i = 0; i < img.data.length; i += 4) { const v = 128 + (r() - 0.5) * 34; img.data[i] = img.data[i + 1] = img.data[i + 2] = v; }
    g.putImageData(img, 0, 0);
    g.globalAlpha = 0.05; g.strokeStyle = '#000';
    for (let i = 0; i < 1800; i++) { g.lineWidth = 0.6 + r(); const x = r() * w, y = r() * h, a = r() * 3.14, l = 6 + r() * 30; g.beginPath(); g.moveTo(x, y); g.lineTo(x + Math.cos(a) * l, y + Math.sin(a) * l); g.stroke(); }
});
function paper(ctx, amount = 0.35) {
    ctx.save(); ctx.globalCompositeOperation = 'overlay'; ctx.globalAlpha = amount; ctx.drawImage(PAPER, 0, 0); ctx.restore();
}

// ---------- karaoke pill ----------
function karaoke(ctx, t) {
    const L = SONG.lines;
    let i = L.findIndex((l, k) => t >= l.start - 0.25 && (k === L.length - 1 || t < L[k + 1].start - 0.25));
    if (i < 0 || t > L[i].end + 1.2) return;
    const line = L[i];
    const text = line.text.replace(/[,.]$/, '');
    setFont(ctx, 44, { family: FONT.sans, weight: 800 });
    ctx.letterSpacing = '0.5px';
    const tw = ctx.measureText(text).width;
    const pw = tw + 90, ph = 74, x = W / 2 - pw / 2, y = H - 112;
    ctx.save();
    ctx.globalAlpha = 0.9;
    shape(ctx, rrectPts(x, y, pw, ph, 18), 0, 900, { fill: '#2B2440', stroke: null });
    ctx.globalAlpha = 1;
    // draw words; sung part gold, never before its sound
    let cx = W / 2 - tw / 2;
    const tokens = text.split(/(\s+)/);
    let wi = 0;
    ctx.textBaseline = 'middle'; ctx.textAlign = 'left';
    for (const tok of tokens) {
        const tokW = ctx.measureText(tok).width;
        if (/\S/.test(tok)) {
            const core = tok.replace(/^[^\wäöÄÖ]+|[^\wäöÄÖ]+$/g, '');
            const wd = core ? line.words[wi++] : null;
            const p = wd ? span(t, wd.s, Math.min(wd.e, wd.s + 0.6)) : (t >= line.start ? 1 : 0);
            ctx.fillStyle = '#FFFFFF'; ctx.fillText(tok, cx, y + ph / 2 + 2);
            if (p > 0) {
                ctx.save(); ctx.beginPath(); ctx.rect(cx, y, tokW * p, ph); ctx.clip();
                ctx.fillStyle = C.gold; ctx.fillText(tok, cx, y + ph / 2 + 2); ctx.restore();
            }
        }
        cx += tokW;
    }
    ctx.restore();
    ctx.letterSpacing = '0px';
}

// ---------- comic sound word ----------
function sfx(ctx, text, x, y, size, t0, t, { color = C.gold, rot = -0.12, dur = 0.7, stroke = INK } = {}) {
    if (t < t0 || t > t0 + dur) return;
    const p = span(t, t0, t0 + 0.12), out = span(t, t0 + dur - 0.15, t0 + dur);
    ctx.save();
    ctx.translate(x, y); ctx.rotate(rot + Math.sin((t - t0) * 30) * 0.02);
    const s = lerp(0.2, 1, ease.back(p)) * (1 + out * 0.3);
    ctx.scale(s, s); ctx.globalAlpha = 1 - out;
    setFont(ctx, size, { family: FONT.display, weight: 800 });
    ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.lineJoin = 'round'; ctx.lineWidth = size * 0.16; ctx.strokeStyle = stroke; ctx.strokeText(text, 0, 0);
    ctx.fillStyle = color; ctx.fillText(text, 0, 0);
    ctx.restore();
}

// ---------- the price meter (running gag, top right) ----------
const priceColor = (v) => (v <= 5 ? C.low : v <= 20 ? C.mid : C.high);
function meter(ctx, t, value, { x = W - 100, y = 40, wobble = 0 } = {}) {
    const top = y, hgt = 240, bw = 40;
    ctx.save();
    ctx.translate(x, top);
    const tag = 'SNT/KWH';
    setFont(ctx, 20, { family: FONT.sans, weight: 800 });
    box(ctx, -64, -6, 128, 38, 10, t, 801, { fill: '#F5E6C8' });
    ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText(tag, 0, 14);
    box(ctx, -bw / 2, 48, bw, hgt, bw / 2, t, 802, { fill: '#FBF6EC' });
    const f = clamp(value / 40, 0, 1.08);
    const col = priceColor(value);
    const fillTop = 48 + hgt - 40 - (hgt - 60) * f + Math.sin(t * 20) * wobble;
    ctx.save(); ctx.beginPath(); ctx.rect(-bw / 2 + 6, fillTop, bw - 12, 48 + hgt - fillTop); ctx.clip();
    box(ctx, -bw / 2 + 8, 52, bw - 16, hgt - 8, (bw - 16) / 2, t, 803, { fill: col, stroke: null });
    ctx.restore();
    blob(ctx, 0, 48 + hgt + 18, 40, 40, t, 804, { fill: col });
    setFont(ctx, value >= 100 || value <= -10 ? 22 : 28, { family: FONT.sans, weight: 900 });
    ctx.fillStyle = '#fff'; ctx.fillText(formatPrice(value), 0, 48 + hgt + 20);
    ctx.restore();
}
const formatPrice = (v) => (Math.abs(v) >= 10 ? Math.round(v).toString() : v.toFixed(1).replace('.', ',')).replace('-', '−');

// ---------- character: Mä (the pörssisähköilijä) ----------
// Feet centre at (x, y). pose fields are all optional.
function drawMa(ctx, x, y, s, t, pose = {}) {
    const {
        bob = 0, lean = 0, armL = [2.4, -0.5], armR = [0.7, 0.5], legL = 0.08, legR = -0.08,
        tilt = 0, mouth = 'smile', eyes = 'dot', blush = 0.6, shiver = 0, look = 0, socks = true, towel = false, hold = null,
    } = pose;
    const sh = shiver ? (hash(boilFrame(t) * 13) - 0.5) * shiver : 0;
    ctx.save();
    ctx.translate(x + sh, y);
    ctx.scale(s, s);
    ctx.rotate(lean);
    const hipY = -130 - bob, shY = -262 - bob;
    // legs
    for (const [side, a, seed] of [[-1, legL, 11], [1, legR, 12]]) {
        const hx = side * 26, ang = Math.PI / 2 + a;
        const fx = hx + Math.cos(ang) * (125 - bob * 0.4), fy = hipY + Math.sin(ang) * (125 - bob * 0.4);
        inkLine(ctx, [[hx, hipY], [fx, fy]], t, seed, { width: 34 + LINE * 2 });
        inkLine(ctx, [[hx, hipY], [fx, fy]], t, seed, { color: C.pants, width: 34, amp: 0 });
        // wool sock
        if (socks) {
            box(ctx, fx - 22, fy - 40, 44, 46, 14, t, seed + 20, { fill: C.sock });
            inkLine(ctx, [[fx - 18, fy - 26], [fx + 18, fy - 26]], t, seed + 21, { color: C.sockRed, width: 7, amp: 0.6 });
            blob(ctx, fx + side * 14, fy + 2, 30, 16, t, seed + 22, { fill: C.sock });
            inkLine(ctx, [[fx + side * 2, fy + 1], [fx + side * 22, fy + 1]], t, seed + 23, { color: C.sockGreen, width: 5, amp: 0.6 });
        } else blob(ctx, fx + side * 12, fy, 28, 14, t, seed + 22, { fill: C.skin });
    }
    // torso (sweater with a Nordic band)
    box(ctx, -60, shY - 8, 120, hipY - shY + 20, 34, t, 13, { fill: towel ? '#FFFFFF' : C.sweater });
    if (!towel) {
        ctx.save(); ctx.beginPath(); ctx.rect(-58, shY + 52, 116, 26); ctx.clip();
        ctx.fillStyle = C.sweaterBand; ctx.fillRect(-60, shY + 52, 120, 26);
        ctx.fillStyle = C.sweater;
        for (let i = -60; i < 60; i += 20) { ctx.beginPath(); ctx.moveTo(i, shY + 78); ctx.lineTo(i + 10, shY + 60); ctx.lineTo(i + 20, shY + 78); ctx.fill(); }
        ctx.restore();
    }
    // arms
    const ends = [];
    for (const [side, a, seed] of [[-1, armL, 14], [1, armR, 15]]) {
        const ax = side * 52;
        const e = limb(ctx, ax, shY + 18, side < 0 ? Math.PI - a[0] : a[0], 68, side < 0 ? -a[1] : a[1], 62, t, seed, towel ? C.skin : C.sweater, 26);
        blob(ctx, e[0], e[1], 16, 16, t, seed + 5, { fill: C.skin });
        ends.push(e);
    }
    if (hold) hold(ctx, ends);
    // head
    ctx.save();
    ctx.translate(0, shY - 64);
    ctx.rotate(tilt);
    blob(ctx, 0, -78, 30, 26, t, 16, { fill: C.hair }); // bun
    blob(ctx, 0, 0, 66, 64, t, 17, { fill: C.skin });
    // hair cap
    ctx.save(); smoothClosed(ctx, jitter(ellipsePts(0, 0, 66, 64), t, 17)); ctx.clip();
    blob(ctx, -8, -52, 84, 40, t, 18, { fill: C.hair, stroke: null });
    ctx.restore();
    smoothClosed(ctx, jitter(ellipsePts(0, 0, 66, 64), t, 17)); ctx.lineWidth = LINE; ctx.strokeStyle = INK; ctx.stroke();
    if (towel) box(ctx, -60, -72, 120, 56, 26, t, 19, { fill: '#FFFFFF' });
    // face
    const ex = 22, ey = 6 + look * 0;
    for (const sx of [-1, 1]) {
        const cx = sx * ex + look * 8;
        if (eyes === 'dot') blob(ctx, cx, ey, 6, 8, t, 30 + sx, { fill: INK, stroke: null, amp: 0.4 });
        else if (eyes === 'closed') inkLine(ctx, [[cx - 9, ey + 2], [cx, ey - 5], [cx + 9, ey + 2]], t, 32 + sx, { width: 4 });
        else if (eyes === 'wide') { blob(ctx, cx, ey, 12, 13, t, 34 + sx, { fill: '#fff', width: 3 }); blob(ctx, cx, ey, 5, 5, t, 36 + sx, { fill: INK, stroke: null }); }
        else if (eyes === 'star') starShape(ctx, cx, ey, 12, t, 38 + sx, C.gold);
        // round glasses
        ctx.beginPath(); ctx.arc(cx, ey, 19, 0, Math.PI * 2); ctx.lineWidth = 3.5; ctx.strokeStyle = INK; ctx.stroke();
    }
    inkLine(ctx, [[-3, ey], [3, ey]], t, 40, { width: 3.5 });
    if (blush) for (const sx of [-1, 1]) { ctx.globalAlpha = blush * 0.5; blob(ctx, sx * 40, 30, 12, 7, t, 41 + sx, { fill: C.cheek, stroke: null }); ctx.globalAlpha = 1; }
    const my = 36;
    if (mouth === 'smile') inkLine(ctx, [[-14, my - 2], [0, my + 8], [14, my - 2]], t, 43, { width: 4 });
    else if (mouth === 'o') blob(ctx, 0, my + 2, 9, 11, t, 44, { fill: '#7A2E2E', width: 3.5 });
    else if (mouth === 'open') box(ctx, -16, my - 6, 32, 22, 10, t, 45, { fill: '#7A2E2E', width: 3.5 });
    else if (mouth === 'grit') { box(ctx, -18, my - 6, 36, 16, 5, t, 46, { fill: '#fff', width: 3.5 }); inkLine(ctx, [[-18, my + 2], [18, my + 2]], t, 47, { width: 2.5 }); }
    else if (mouth === 'flat') inkLine(ctx, [[-12, my], [12, my]], t, 48, { width: 4 });
    else if (mouth === 'wavy') inkLine(ctx, [[-16, my], [-8, my - 5], [0, my], [8, my - 5], [16, my]], t, 49, { width: 4 });
    ctx.restore();
    ctx.restore();
}
function starShape(ctx, cx, cy, r, t, seed, fill) {
    const pts = [];
    for (let i = 0; i < 8; i++) { const a = (i / 8) * Math.PI * 2 - Math.PI / 2; const rr = i % 2 ? r * 0.42 : r; pts.push([cx + Math.cos(a) * rr, cy + Math.sin(a) * rr]); }
    shape(ctx, pts, t, seed, { fill, width: 3, amp: 0.5 });
}

// ---------- character: Sä (the spot price, a bar from a price chart) ----------
// Base centre at (x, y); height h px. Colour follows the price unless given.
function drawSa(ctx, x, y, w, h, t, o = {}) {
    const { price = null, face = 'happy', bob = 0, squash = 0, armsUp = 0, crown = false, legs = true, arms = true, look = 0, sweat = false } = o;
    const color = o.color ?? (price != null ? priceColor(price) : C.mid);
    const label = o.label !== undefined ? o.label : (price != null ? `${formatPrice(price)} snt` : null); // null = no tag
    const sx = 1 + squash * 0.18, sy = 1 - squash * 0.18;
    ctx.save();
    ctx.translate(x, y - bob);
    ctx.scale(sx, sy);
    const top = -h;
    if (legs) for (const side of [-1, 1]) {
        inkLine(ctx, [[side * w * 0.22, -4], [side * w * 0.24, 26]], t, 60 + side, { width: 8 });
        blob(ctx, side * w * 0.24 + side * 6, 30, 14, 8, t, 62 + side, { fill: INK, stroke: null });
    }
    if (arms) for (const side of [-1, 1]) { // arms: armsUp 0 = down and out, 1 = up
        const ay = top + Math.min(h * 0.45, 90);
        const down = side > 0 ? 0.7 : Math.PI - 0.7, up = side > 0 ? -1.0 : Math.PI + 1.0;
        const ang = lerp(down, up, armsUp);
        inkLine(ctx, [[side * w / 2, ay], [side * w / 2 + Math.cos(ang) * 46, ay + Math.sin(ang) * 46]], t, 64 + side, { width: 8 });
        blob(ctx, side * w / 2 + Math.cos(ang) * 50, ay + Math.sin(ang) * 50, 8, 8, t, 68 + side, { fill: INK, stroke: null });
    }
    box(ctx, -w / 2, top, w, h, Math.min(16, w * 0.2), t, 66, { fill: color });
    // shine stripe
    ctx.globalAlpha = 0.25; box(ctx, -w / 2 + 10, top + 10, w * 0.18, Math.max(0, h - 20), 6, t, 67, { fill: '#fff', stroke: null }); ctx.globalAlpha = 1;
    // face near the top
    const fy = top + Math.min(52, h * 0.5), ex = Math.min(22, w * 0.2);
    if (face === 'happy') for (const s of [-1, 1]) inkLine(ctx, [[s * ex - 9 + look, fy + 3], [s * ex + look, fy - 6], [s * ex + 9 + look, fy + 3]], t, 70 + s, { width: 5 });
    else if (face === 'dots') for (const s of [-1, 1]) blob(ctx, s * ex + look, fy, 6, 8, t, 70 + s, { fill: INK, stroke: null });
    else if (face === 'star') for (const s of [-1, 1]) starShape(ctx, s * ex + look, fy, 13, t, 72 + s, '#FFF3B0');
    else if (face === 'smug') for (const s of [-1, 1]) inkLine(ctx, [[s * ex - 10 + look, fy], [s * ex + 10 + look, fy]], t, 74 + s, { width: 5 });
    else if (face === 'blink') for (const s of [-1, 1]) inkLine(ctx, [[s * ex - 9 + look, fy], [s * ex + 9 + look, fy]], t, 74 + s, { width: 5 });
    else if (face === 'worried') for (const s of [-1, 1]) { blob(ctx, s * ex + look, fy, 6, 8, t, 70 + s, { fill: INK, stroke: null }); inkLine(ctx, [[s * ex - 10, fy - 16 + s * 4], [s * ex + 10, fy - 16 - s * 4]], t, 76 + s, { width: 4 }); }
    const my = fy + 22;
    if (face === 'none' || face === 'blink') { /* a plain chart bar, or eyes just opening */ }
    else if (face === 'worried') inkLine(ctx, [[-10, my + 4], [0, my - 2], [10, my + 4]], t, 78, { width: 4.5 });
    else if (face === 'smug') inkLine(ctx, [[-12, my], [4, my + 5], [14, my - 4]], t, 78, { width: 4.5 });
    else box(ctx, -12, my - 4, 24, 14, 7, t, 79, { fill: '#7A2E2E', width: 4 });
    if (sweat) blob(ctx, w / 2 - 6, fy - 20, 7, 11, t, 80, { fill: '#9FD3F5', width: 3 });
    if (crown) {
        const cy = top - 6;
        shape(ctx, [[-28, cy], [-28, cy - 30], [-14, cy - 16], [0, cy - 38], [14, cy - 16], [28, cy - 30], [28, cy]], t, 81, { fill: C.gold, width: 4, amp: 0.8 });
    }
    ctx.restore();
    // chart tooltip: the price above its head, so Sä always reads as a bar from a price chart
    if (label) priceTag(ctx, x, y - bob - h * sy - (crown ? 64 : 22), label, t, o.tagScale ?? 1);
}
function priceTag(ctx, x, y, text, t, s = 1) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    setFont(ctx, 30, { family: FONT.sans, weight: 900 });
    const tw = ctx.measureText(text).width + 30;
    shape(ctx, [[-tw / 2, -50], [tw / 2, -50], [tw / 2, -8], [10, -8], [0, 4], [-10, -8], [-tw / 2, -8]], t, 85, { fill: '#FFFFFF', width: 4, amp: 0.8 });
    ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText(text, 0, -28);
    ctx.restore();
}
// A chart floor under Sä: axis line, time ticks and faint neighbour bars, so the creature reads as a chart bar.
function chartFloor(ctx, t, x0, x1, y, { values = null, barW = 40, gap = 10, skip = [], ticks = [], alpha = 0.35, seed = 860 } = {}) {
    if (values) {
        ctx.save(); ctx.globalAlpha = alpha;
        values.forEach((v, i) => {
            const bx = x0 + i * (barW + gap); if (bx + barW > x1 || skip.includes(i)) return;
            box(ctx, bx, y - (40 + v * 9), barW, 40 + v * 9, 6, t, seed + i, { fill: priceColor(v), width: 3, amp: 0.6 });
        });
        ctx.restore();
    }
    inkLine(ctx, [[x0 - 20, y], [x1 + 20, y]], t, seed - 1, { width: 6 });
    setFont(ctx, 24, { family: FONT.sans, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'top';
    for (const [tx, label] of ticks) { inkLine(ctx, [[tx, y], [tx, y + 14]], t, seed + 200 + tx, { width: 4 }); ctx.fillText(label, tx, y + 44); }
}

// ---------- small brand mark, bottom left ----------
function watermark(ctx) {
    ctx.save();
    setFont(ctx, 26, { family: FONT.display, weight: 800 });
    ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.globalAlpha = 0.7; ctx.lineWidth = 5; ctx.strokeStyle = 'rgba(42,34,51,0.6)'; ctx.lineJoin = 'round';
    ctx.strokeText('voltikka.fi', 36, H - 34); ctx.fillStyle = '#FFFFFF'; ctx.fillText('voltikka.fi', 36, H - 34);
    ctx.restore();
}

// ---------- vertical overlays (index.html?vertical) ----------
// Safe areas of the 1080 × 1920 frame. TikTok, YouTube Shorts and Instagram Reels put their UI
// over the top ~150 px, the bottom ~420 px (caption, channel, music) and a column of buttons at the
// right (x > 940, y 950–1500). So: meter row y 160–220, lyrics y 236–412 (one or two rows), key
// action (faces, gags, sound words, numbers) y 420–1460, x 40–1040 (x < 940 below y 950); the floor
// and the bottom 460 px carry only background (floor, legs, bar bases), never something to read.
const SAFE_V = { lyrics: 236, top: 420, floor: 1460, right: 940 };
// ?lyricsEnd=<s>: lines that start after that time are never shown (the 2:59 cut ends mid-song).
const LYRICS_END = Number(new URLSearchParams(location.search).get('lyricsEnd') ?? Infinity);
function karaokeV(ctx, t) {
    const L = SONG.lines.filter((l) => l.start < LYRICS_END);
    const i = L.findIndex((l, k) => t >= l.start - 0.25 && (k === L.length - 1 || t < L[k + 1].start - 0.25));
    if (i < 0 || t > L[i].end + 1.2) return;
    const line = L[i];
    const text = line.text.replace(/[,.]$/, '');
    setFont(ctx, 58, { family: FONT.sans, weight: 800 });
    ctx.letterSpacing = '0.5px';
    const toks = [];
    let wi = 0;
    for (const tok of text.split(/\s+/)) {
        const core = tok.replace(/^[^\wäöÄÖ]+|[^\wäöÄÖ]+$/g, '');
        toks.push({ tok, wd: core ? line.words[wi++] : null, w: ctx.measureText(tok).width });
    }
    const space = ctx.measureText(' ').width, maxW = 900, rows = [[]];
    let rw = 0;
    for (const k of toks) { // wrap to rows of at most maxW
        const add = (rows[rows.length - 1].length ? space : 0) + k.w;
        if (rw + add > maxW && rows[rows.length - 1].length) { rows.push([k]); rw = k.w; } else { rows[rows.length - 1].push(k); rw += add; }
    }
    const rowH = 70, padY = 18, y0 = SAFE_V.lyrics;
    const widths = rows.map((r) => r.reduce((a, k) => a + k.w, 0) + space * (r.length - 1));
    const pw = Math.max(...widths) + 70, ph = rows.length * rowH + padY * 2;
    ctx.save();
    ctx.globalAlpha = 0.9;
    shape(ctx, rrectPts(W / 2 - pw / 2, y0, pw, ph, 22), 0, 900, { fill: '#2B2440', stroke: null });
    ctx.globalAlpha = 1;
    ctx.textBaseline = 'middle'; ctx.textAlign = 'left';
    rows.forEach((r, ri) => {
        let cx = W / 2 - widths[ri] / 2;
        const cy = y0 + padY + rowH * ri + rowH / 2 + 2;
        for (const k of r) {
            const p = k.wd ? span(t, k.wd.s, Math.min(k.wd.e, k.wd.s + 0.6)) : (t >= line.start ? 1 : 0);
            ctx.fillStyle = '#FFFFFF'; ctx.fillText(k.tok, cx, cy);
            if (p > 0) {
                ctx.save(); ctx.beginPath(); ctx.rect(cx, cy - rowH / 2, k.w * p, rowH); ctx.clip();
                ctx.fillStyle = C.gold; ctx.fillText(k.tok, cx, cy); ctx.restore();
            }
            cx += k.w + space;
        }
    });
    ctx.restore();
    ctx.letterSpacing = '0px';
}
// The price meter as a horizontal bar across the top: label, fill by price, value bubble.
function meterV(ctx, t, value, { wobble = 0 } = {}) {
    const y = 166, x0 = 196, x1 = 770, bh = 40;
    ctx.save();
    setFont(ctx, 21, { family: FONT.sans, weight: 800 });
    box(ctx, 40, y - 2, 140, 44, 10, t, 801, { fill: '#F5E6C8' });
    ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('SNT/KWH', 110, y + 21);
    box(ctx, x0, y, x1 - x0, bh, bh / 2, t, 802, { fill: '#FBF6EC' });
    const f = clamp(value / 40, 0, 1.08);
    const col = priceColor(value);
    const fillR = x0 + 30 + (x1 - x0 - 50) * f + Math.sin(t * 20) * wobble;
    ctx.save(); ctx.beginPath(); ctx.rect(x0 + 6, y, Math.max(0, fillR - x0 - 6), bh); ctx.clip();
    box(ctx, x0 + 6, y + 7, x1 - x0 - 12, bh - 14, (bh - 14) / 2, t, 803, { fill: col, stroke: null });
    ctx.restore();
    blob(ctx, x1 + 46, y + bh / 2, 44, 40, t, 804, { fill: col });
    setFont(ctx, value >= 100 || value <= -10 ? 24 : 30, { family: FONT.sans, weight: 900 });
    ctx.fillStyle = '#fff'; ctx.fillText(formatPrice(value), x1 + 46, y + bh / 2 + 2);
    ctx.restore();
}
function watermarkV(ctx) {
    ctx.save();
    setFont(ctx, 26, { family: FONT.display, weight: 800 });
    ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
    ctx.globalAlpha = 0.8; ctx.lineWidth = 5; ctx.strokeStyle = 'rgba(42,34,51,0.6)'; ctx.lineJoin = 'round';
    ctx.strokeText('voltikka.fi', W - 36, 188); ctx.fillStyle = '#FFFFFF'; ctx.fillText('voltikka.fi', W - 36, 188);
    ctx.restore();
}
