// Final chorus 170.06–195.42 s: the full party. Every chorus callback comes back built anew for the
// party stage: the washing machine dances with Mä, the varaaja gives a thumbs up, the house robot
// DJs, coins fly into the sock, and SIIRTO and VERO come to take them... and join the dance.
// Seeds 17000–18999.

meterKey(170.6, 15); meterKey(173.0, 15); meterKey(173.8, 3.0); meterKey(177.4, 3.0);
meterKey(178.3, 6); meterKey(179.4, 6); meterKey(180.0, 0.1); meterKey(184.6, 0.1);
meterKey(185.9, -0.5); meterKey(191.0, -0.5); meterKey(192.1, 6); meterKey(195.3, 6);

const FC_QK = [29, 30, 31, 32]; // 07:15–08:00 quarters of 2.11.2026 (15,0 · 19,8 · 22,2 · 35,0 snt)

// ---------- the party stage ----------
function fc_stage(ctx, t, { seed = 17000, wall = null, floorY = 830 } = {}) {
    ctx.drawImage(wash('fc-party', '#2E1A52', ['#6E2C8E', '#2B4A9A', '#B8407E', '#45307A']), 0, 0);
    // sweeping light cones from the rig
    ctx.save(); ctx.globalCompositeOperation = 'lighter';
    const cols = ['242,180,44', '43,211,154', '240,96,122', '120,180,255'];
    const bi = Math.max(0, beat.index(t));
    for (let k = 0; k < 4; k++) {
        const ox = 260 + k * 466, a = Math.PI / 2 + Math.sin(t * 1.3 + k * 1.7) * 0.5;
        const g = ctx.createLinearGradient(ox, 0, ox + Math.cos(a) * 1000, Math.sin(a) * 1000);
        g.addColorStop(0, `rgba(${cols[(k + bi) % 4]},0.32)`); g.addColorStop(1, `rgba(${cols[(k + bi) % 4]},0)`);
        ctx.fillStyle = g; ctx.beginPath(); ctx.moveTo(ox, -10);
        ctx.lineTo(ox + Math.cos(a - 0.13) * 1300, Math.sin(a - 0.13) * 1300); ctx.lineTo(ox + Math.cos(a + 0.13) * 1300, Math.sin(a + 0.13) * 1300); ctx.closePath(); ctx.fill();
    }
    ctx.restore();
    // back wall: a price chart made of stage lights, bouncing like an equalizer
    const wv = wall ?? SONG.quarterDay.prices.slice(24, 44);
    for (let i = 0; i < wv.length; i++) {
        const bx = 300 + i * ((W - 600) / wv.length), bw = ((W - 600) / wv.length) * 0.7;
        const hgt = 60 + wv[i] * 7 + beat.pulse(t, 5) * 40 * ((i + bi) % 3 === 0 ? 1 : 0.3);
        ctx.save(); ctx.globalAlpha = 0.55; ctx.shadowColor = priceColor(wv[i]); ctx.shadowBlur = 24;
        box(ctx, bx, floorY - 10 - hgt, bw, hgt, 6, t, seed + i, { fill: priceColor(wv[i]), stroke: null });
        ctx.restore();
    }
    // floor
    box(ctx, -40, floorY, W + 80, H - floorY + 40, 0, t, seed + 50, { fill: '#4A2F6E' });
    for (let k = 0; k < 14; k++) {
        const x0 = -100 + k * 160;
        inkLine(ctx, [[x0, floorY], [lerp(x0, (x0 - 960) * 1.8 + 960, 1), H + 10]], t, seed + 60 + k, { color: '#3A2358', width: 3, amp: 0.6 });
    }
    inkLine(ctx, [[-20, floorY], [W + 20, floorY]], t, seed + 80, { width: 6 });
    for (let k = 0; k < 3; k++) {
        const fx = 960 + Math.sin(t * 1.3 + k * 1.7) * 600;
        ctx.save(); ctx.globalAlpha = 0.18; blob(ctx, fx, floorY + 120, 190, 40, t, seed + 90 + k, { fill: `rgb(${cols[(k + bi) % 4]})`, stroke: null }); ctx.restore();
    }
}
function fc_disco(ctx, t, x = 960, y = 120, r = 62, seed = 17100) {
    inkLine(ctx, [[x, -20], [x, y - r]], t, seed, { width: 5 });
    blob(ctx, x, y, r, r, t, seed + 1, { fill: '#C9D1DA' });
    ctx.save(); ctx.beginPath(); ctx.arc(x, y, r - 3, 0, Math.PI * 2); ctx.clip();
    const rot = t * 1.6;
    for (let gy = -r; gy < r; gy += 16) for (let gx = -r; gx < r; gx += 16) {
        const k = Math.floor((gx + rot * 40) / 16) + Math.floor(gy / 16) * 3;
        ctx.fillStyle = hash(k + 1000) > 0.7 ? '#FFFFFF' : hash(k + 2000) > 0.5 ? '#9AA6B4' : '#B8C2CE';
        ctx.fillRect(x + gx + ((rot * 40) % 16), y + gy, 14, 14);
    }
    ctx.restore();
    blob(ctx, x, y, r, r, t, seed + 1, { fill: null });
    for (let i = 0; i < 5; i++) {
        const a = i * 1.26 + t * 0.9, rr = r + 30 + 20 * Math.sin(t * 4 + i);
        ctx.save(); ctx.globalAlpha = 0.6 + 0.4 * Math.sin(t * 7 + i);
        starShape(ctx, x + Math.cos(a) * rr, y + Math.sin(a) * rr * 0.7, 12, t, seed + 10 + i, '#FFF3B0');
        ctx.restore();
    }
}
function fc_confetti(ctx, t, n = 70, seed = 17200, from = -99, amt = 1) {
    const cols = [C.gold, C.low, C.high, '#7FD8F0', '#F0607A', '#8E6BD6'];
    for (let i = 0; i < n; i++) {
        const r = rng(seed + i);
        const x0 = r() * W, speed = 160 + r() * 220, ph = r() * (H + 200), sw = r() * 6;
        const tt = Math.max(0, t - from);
        const y = from > -50 ? -60 - ph * 0.6 + tt * speed * 1.6 : ((ph + tt * speed) % (H + 200)) - 100;
        if (y > H + 40 || y < -80) continue;
        const x = x0 + Math.sin(t * 2 + sw) * 40;
        ctx.save(); ctx.translate(x, y); ctx.rotate(t * (2 + r() * 4) + sw); ctx.scale(1, Math.cos(t * 5 + i));
        ctx.globalAlpha = amt; ctx.fillStyle = cols[i % cols.length]; ctx.fillRect(-9, -5, 18, 10);
        ctx.restore();
    }
}
const fc_dancePose = (t, k = 0) => {
    const bi = beat.index(t) + k;
    return { bob: beat.pulse(t) * 22, eyes: 'closed', mouth: 'open', blush: 1, armL: bi % 2 ? [-1.1, -0.4] : [0.2, -1.4], armR: bi % 2 ? [0.2, -1.4] : [-1.1, -0.4], lean: bi % 2 ? 0.06 : -0.06 };
};
function fc_hat(ctx, x, y, s, t, seed, col = '#F0607A', rot = 0) {
    ctx.save(); ctx.translate(x, y); ctx.rotate(rot); ctx.scale(s, s);
    shape(ctx, [[-26, 0], [0, -70], [26, 0]], t, seed, { fill: col, width: 4, amp: 0.6 });
    inkLine(ctx, [[-14, -22], [14, -30]], t, seed + 1, { color: C.gold, width: 6, amp: 0.4 });
    blob(ctx, 0, -72, 10, 10, t, seed + 2, { fill: C.gold, width: 3 });
    ctx.restore();
}
function fc_quartets(ctx, t, x0, dx, y, { w = 110, k = 1, tagScale = 0.75, ticks = true, seed = 17300 } = {}) {
    if (ticks) chartFloor(ctx, t, x0 - w * 0.6, x0 + dx * 3 + w * 0.6, y, { ticks: FC_QK.map((q, i) => [x0 + i * dx, `${String(Math.floor(q / 4)).padStart(2, '0')}:${String((q % 4) * 15).padStart(2, '0')}`]), seed });
    FC_QK.forEach((q, i) => {
        const v = SONG.quarterDay.prices[q];
        const hop = (beat.index(t) + i) % 2 === 0 ? beat.pulse(t, 6) * 50 * k : 0;
        drawSa(ctx, x0 + i * dx, y, w, (100 + v * 9) * k, t, { price: v, tagScale, face: i % 2 ? 'happy' : 'star', bob: hop, squash: hop / 130, armsUp: hop > 8 ? 1 : 0.3 });
    });
}

// ---------- the cast of callbacks ----------
// Washing machine with a face. Feet at (x, y).
function fc_washer(ctx, x, y, s, t, o = {}) {
    const { bob = 0, squash = 0, rot = 0, spin = 0, armL = [2.4, -0.6], armR = [0.7, -0.6], display = '03:00', lit = true, mouth = 'open', seed = 17400 } = o;
    ctx.save(); ctx.translate(x, y - bob); ctx.scale(s * (1 + squash * 0.12), s * (1 - squash * 0.12));
    ctx.translate(0, -230); ctx.rotate(rot); ctx.translate(0, 230);
    for (const side of [-1, 1]) {
        inkLine(ctx, [[side * 70, -40], [side * 78, 0]], t, seed + side, { width: 12 });
        blob(ctx, side * 90, 4, 26, 12, t, seed + 2 + side, { fill: INK, stroke: null });
    }
    const ends = [];
    for (const [side, a, sd] of [[-1, armL, 10], [1, armR, 11]]) {
        const e = limb(ctx, side * 148, -250, side < 0 ? Math.PI - a[0] : a[0], 70, side < 0 ? -a[1] : a[1], 60, t, seed + sd, '#E4E9EF', 14);
        blob(ctx, e[0], e[1], 18, 18, t, seed + sd + 5, { fill: '#FFFFFF' });
        ends.push(e);
    }
    box(ctx, -150, -440, 300, 400, 28, t, seed + 20, { fill: '#F4F6F8' });
    box(ctx, -128, -420, 256, 64, 12, t, seed + 21, { fill: '#DDE3EA' });
    box(ctx, 20, -410, 94, 42, 8, t, seed + 22, { fill: '#1D2B24' });
    setFont(ctx, 28, { family: FONT.mono, weight: 700 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillStyle = lit ? '#7CF2B6' : '#2F5A44'; ctx.fillText(display, 67, -388);
    // eyes on the panel
    for (const sx of [-1, 1]) { blob(ctx, -60 + sx * 26, -388, 13, 15, t, seed + 25 + sx, { fill: '#fff', width: 3.5 }); blob(ctx, -60 + sx * 26 + 3, -386, 6, 7, t, seed + 27 + sx, { fill: INK, stroke: null }); }
    // porthole with spinning socks
    const pcx = 0, pcy = -210, pr = 110;
    blob(ctx, pcx, pcy, pr + 20, pr + 20, t, seed + 30, { fill: '#C9D1DA', width: 6 });
    blob(ctx, pcx, pcy, pr, pr, t, seed + 31, { fill: '#2D6E9E' });
    ctx.save(); ctx.beginPath(); ctx.arc(pcx, pcy, pr - 4, 0, Math.PI * 2); ctx.clip();
    for (let k = 0; k < 4; k++) { const a = spin + k * 1.57, rr = 45 + (k % 2) * 30; drawSock(ctx, pcx + Math.cos(a) * rr, pcy + Math.sin(a) * rr, a * 2, 0.45, t, seed + 40 + k * 7); }
    for (let k = 0; k < 8; k++) { const a = spin * 1.4 + k, rr = 20 + (k * 13) % 80; blob(ctx, pcx + Math.cos(a) * rr, pcy + Math.sin(a) * rr, 6, 6, t, seed + 80 + k, { fill: '#BFE3FF', width: 2 }); }
    ctx.restore();
    // mouth under the porthole
    if (mouth === 'open') box(ctx, -24, -78, 48, 22, 10, t, seed + 90, { fill: '#7A2E2E', width: 3.5 });
    else inkLine(ctx, [[-22, -72], [0, -62], [22, -72]], t, seed + 90, { width: 4 });
    ctx.restore();
    return ends;
}
// Hot-water tank (varaaja) with a face, a red thermometer and a thumbs-up arm. Feet at (x, y).
function fc_varaaja(ctx, x, y, s, t, o = {}) {
    const { heat = 0.5, thumb = 0, bob = 0, squash = 0, mouth = 'smile', seed = 17500, steam = 1 } = o;
    ctx.save(); ctx.translate(x, y - bob); ctx.scale(s * (1 + squash * 0.1), s * (1 - squash * 0.1));
    for (const side of [-1, 1]) { inkLine(ctx, [[side * 60, -30], [side * 66, 0]], t, seed + side, { width: 12 }); blob(ctx, side * 76, 4, 24, 11, t, seed + 2 + side, { fill: INK, stroke: null }); }
    // copper pipes
    inkLine(ctx, [[70, -90], [140, -90], [140, -10]], t, seed + 5, { width: 18 }); inkLine(ctx, [[70, -90], [140, -90], [140, -10]], t, seed + 5, { color: '#C8763A', width: 10, amp: 0 });
    // thumbs-up arm (left side)
    const ta = lerp(2.6, 3.9, thumb);
    const sx = -112, sy = -300, ex = sx + Math.cos(ta) * 70, ey = sy + Math.sin(ta) * 70;
    inkLine(ctx, [[sx, sy], [ex, ey]], t, seed + 6, { width: 26 }); inkLine(ctx, [[sx, sy], [ex, ey]], t, seed + 6, { color: '#E4E9EF', width: 16, amp: 0 });
    if (thumb > 0.4) box(ctx, ex - 22, ey - 62, 22, 46, 11, t, seed + 8, { fill: '#FFFFFF' });
    box(ctx, ex - 26, ey - 26, 54, 50, 16, t, seed + 7, { fill: '#FFFFFF' });
    for (let k = 0; k < 3; k++) inkLine(ctx, [[ex + 8, ey - 12 + k * 13], [ex + 26, ey - 12 + k * 13]], t, seed + 9 + k, { width: 3 });
    box(ctx, -112, -560, 224, 530, 100, t, seed + 10, { fill: '#EEF1F4' });
    for (const yy of [-120, -470]) inkLine(ctx, [[-108, yy], [108, yy]], t, seed + 11 + yy, { color: '#C2CAD4', width: 6, amp: 0.6 });
    // valve on top
    box(ctx, -14, -590, 28, 36, 6, t, seed + 12, { fill: '#C8763A' });
    // thermometer
    box(ctx, 40, -430, 40, 280, 18, t, seed + 13, { fill: '#FFFFFF' });
    const fh = 250 * clamp(heat);
    ctx.save(); ctx.beginPath(); ctx.rect(46, -170 - fh, 28, fh + 30); ctx.clip();
    box(ctx, 48, -420, 24, 270, 12, t, seed + 14, { fill: C.high, stroke: null }); ctx.restore();
    blob(ctx, 60, -138, 30, 30, t, seed + 15, { fill: C.high });
    for (let k = 0; k < 4; k++) inkLine(ctx, [[80, -400 + k * 60], [94, -400 + k * 60]], t, seed + 16 + k, { width: 4 });
    // face
    const fx = -40, fy = -360;
    for (const e of [-1, 1]) { if (heat > 0.85) inkLine(ctx, [[fx + e * 26 - 10, fy + 3], [fx + e * 26, fy - 7], [fx + e * 26 + 10, fy + 3]], t, seed + 20 + e, { width: 5 }); else blob(ctx, fx + e * 26, fy, 7, 9, t, seed + 20 + e, { fill: INK, stroke: null }); }
    ctx.save(); ctx.globalAlpha = 0.25 + heat * 0.5; for (const e of [-1, 1]) blob(ctx, fx + e * 46, fy + 30, 14, 8, t, seed + 23 + e, { fill: C.cheek, stroke: null }); ctx.restore();
    if (mouth === 'open') box(ctx, fx - 18, fy + 30, 36, 22, 10, t, seed + 26, { fill: '#7A2E2E', width: 3.5 });
    else inkLine(ctx, [[fx - 18, fy + 32], [fx, fy + 44], [fx + 18, fy + 32]], t, seed + 26, { width: 4.5 });
    ctx.restore();
    // steam from the valve
    if (steam > 0) for (let i = 0; i < 4; i++) {
        const p = ((t * 0.9 + i * 0.25) % 1);
        ctx.save(); ctx.globalAlpha = (1 - p) * steam;
        blob(ctx, x + s * (Math.sin(t * 3 + i) * 20 + p * 30), y - bob - s * (600 + p * 160), s * (20 + p * 30), s * (16 + p * 22), t, seed + 30 + i, { fill: '#F4F1EA', width: 3 });
        ctx.restore();
    }
}
// A small, generic house-shaped smart-home robot with one glowing eye. Feet at (x, y).
function fc_robot(ctx, x, y, s, t, o = {}) {
    const { eye = '#5CF2FF', phones = false, armL = [1.0, 0.2], armR = [1.0, 0.2], bob = 0, seed = 17600, mouth = 'smile' } = o;
    ctx.save(); ctx.translate(x, y - bob); ctx.scale(s, s);
    for (const side of [-1, 1]) { inkLine(ctx, [[side * 50, -30], [side * 54, 0]], t, seed + side, { width: 12 }); blob(ctx, side * 62, 4, 22, 10, t, seed + 2 + side, { fill: INK, stroke: null }); }
    const ends = [];
    for (const [side, a, sd] of [[-1, armL, 5], [1, armR, 6]]) {
        const e = limb(ctx, side * 104, -130, side < 0 ? Math.PI - a[0] : a[0], 60, side < 0 ? -a[1] : a[1], 54, t, seed + sd, '#B9C4D2', 12);
        blob(ctx, e[0], e[1], 14, 14, t, seed + sd + 5, { fill: '#E8EEF4' }); ends.push(e);
    }
    box(ctx, -105, -220, 210, 190, 18, t, seed + 10, { fill: '#E8EEF4' });
    // antenna with a blinking light
    inkLine(ctx, [[50, -280], [50, -330]], t, seed + 11, { width: 5 });
    blob(ctx, 50, -336, 9, 9, t, seed + 12, { fill: Math.floor(t * 3) % 2 ? C.high : '#7A3030', width: 3 });
    shape(ctx, [[-130, -210], [0, -320], [130, -210]], t, seed + 13, { fill: '#5B6B8C' });
    // the one eye
    ctx.save(); ctx.shadowColor = eye; ctx.shadowBlur = 40;
    blob(ctx, 0, -140, 42, 42, t, seed + 14, { fill: '#16202E' });
    blob(ctx, 0, -140, 22, 22, t, seed + 15, { fill: eye, stroke: null });
    ctx.restore();
    blob(ctx, -7, -147, 6, 6, t, seed + 16, { fill: '#FFFFFF', stroke: null });
    if (mouth === 'smile') inkLine(ctx, [[-24, -76], [0, -64], [24, -76]], t, seed + 17, { width: 4.5 });
    else box(ctx, -18, -82, 36, 18, 8, t, seed + 17, { fill: '#2A2233', width: 3 });
    if (phones) {
        ctx.beginPath(); ctx.arc(0, -210, 150, Math.PI * 1.08, Math.PI * 1.92); ctx.lineWidth = 16; ctx.strokeStyle = INK; ctx.stroke();
        ctx.lineWidth = 8; ctx.strokeStyle = '#F0607A'; ctx.stroke();
        for (const side of [-1, 1]) box(ctx, side * 140 - 22, -230, 44, 70, 16, t, seed + 18 + side, { fill: '#F0607A' });
    }
    ctx.restore();
    return ends;
}
function fc_deck(ctx, x, y, t, seed = 17650) {
    box(ctx, x - 260, y - 20, 520, 190, 12, t, seed, { fill: '#2B2440' });
    box(ctx, x - 280, y - 40, 560, 40, 10, t, seed + 1, { fill: '#3E3460' });
    for (const side of [-1, 1]) {
        const cx = x + side * 150, cy = y - 46;
        ctx.save(); ctx.translate(cx, cy); ctx.scale(1, 0.32);
        blob(ctx, 0, 0, 92, 92, t, seed + 2 + side, { fill: '#16202E' });
        const a = t * 5 * side;
        inkLine(ctx, [[0, 0], [Math.cos(a) * 80, Math.sin(a) * 80]], t, seed + 4 + side, { color: '#F2B42C', width: 8, amp: 0.3 });
        blob(ctx, 0, 0, 22, 22, t, seed + 6 + side, { fill: C.high });
        ctx.restore();
    }
    for (let k = 0; k < 3; k++) { const yy = y + 40 + Math.sin(t * 4 + k) * 20; inkLine(ctx, [[x - 30 + k * 30, y + 20], [x - 30 + k * 30, y + 120]], t, seed + 10 + k, { color: '#6B6090', width: 6 }); box(ctx, x - 42 + k * 30, yy, 24, 14, 4, t, seed + 13 + k, { fill: '#7FD8F0', width: 3 }); }
}
function fc_speaker(ctx, x, y, w, h, t, seed) {
    box(ctx, x, y, w, h, 12, t, seed, { fill: '#2B2440' });
    const p = beat.pulse(t, 6);
    for (const [cy, r] of [[y + h * 0.3, w * 0.22], [y + h * 0.7, w * 0.34]]) {
        blob(ctx, x + w / 2, cy, r * (1 + p * 0.1), r * (1 + p * 0.1), t, seed + cy, { fill: '#4A3F70' });
        blob(ctx, x + w / 2, cy, r * 0.35, r * 0.35, t, seed + cy + 1, { fill: '#16202E' });
    }
}
function fc_coin(ctx, x, y, r, spin, t, seed) {
    const sx = Math.max(0.15, Math.abs(Math.cos(spin)));
    ctx.save(); ctx.translate(x, y); ctx.scale(sx, 1);
    blob(ctx, 0, 0, r, r, t, seed, { fill: C.gold, width: 4, amp: 0.5 });
    blob(ctx, 0, 0, r * 0.62, r * 0.62, t, seed + 1, { fill: null, stroke: '#C88A1C', width: 3, amp: 0.4 });
    ctx.restore();
}
// SIIRTO: a power pylon in a tie. Feet (x, y). mood 'stern' | 'party'.
function fc_pylon(ctx, x, y, s, t, o = {}) {
    const { mood = 'stern', bob = 0, armL = [1.2, 0.3], armR = [1.2, 0.3], hat = 0, seed = 17700, lean = 0 } = o;
    ctx.save(); ctx.translate(x, y - bob); ctx.rotate(lean); ctx.scale(s, s);
    const steel = (pts, sd, w = 9) => { inkLine(ctx, pts, t, sd, { width: w + 6 }); inkLine(ctx, pts, t, sd, { color: '#9AA4AE', width: w, amp: 0 }); };
    const L = (yy) => lerp(110, 26, (-yy) / 500);
    steel([[-110, 0], [-26, -500]], seed); steel([[110, 0], [26, -500]], seed + 1);
    for (let k = 0; k < 4; k++) {
        const y0 = -k * 110, y1 = -(k + 1) * 110;
        steel([[-L(y0), y0], [L(y1), y1]], seed + 2 + k, 5); steel([[L(y0), y0], [-L(y1), y1]], seed + 8 + k, 5);
    }
    // crossarm with insulators
    steel([[-170, -430], [170, -430]], seed + 14, 10);
    for (const ix of [-150, 150]) for (let k = 0; k < 3; k++) blob(ctx, ix, -415 + k * 14, 12, 6, t, seed + 15 + ix + k, { fill: '#BFE3FF', width: 3 });
    steel([[-26, -500], [0, -560], [26, -500]], seed + 20, 8);
    // arms
    for (const [side, a, sd] of [[-1, armL, 30], [1, armR, 31]]) {
        const e = limb(ctx, side * 60, -300, side < 0 ? Math.PI - a[0] : a[0], 74, side < 0 ? -a[1] : a[1], 64, t, seed + sd, '#9AA4AE', 12);
        blob(ctx, e[0], e[1], 15, 15, t, seed + sd + 5, { fill: '#C9D1DA' });
    }
    // face plate, tie, name sign
    box(ctx, -62, -390, 124, 92, 18, t, seed + 40, { fill: '#C9D1DA' });
    const fy = -350;
    for (const e of [-1, 1]) {
        if (mood === 'party') inkLine(ctx, [[e * 24 - 9, fy + 3], [e * 24, fy - 6], [e * 24 + 9, fy + 3]], t, seed + 41 + e, { width: 4.5 });
        else { blob(ctx, e * 24, fy, 6, 7, t, seed + 41 + e, { fill: INK, stroke: null }); inkLine(ctx, [[e * 36, fy - 18], [e * 12, fy - 10]], t, seed + 43 + e, { width: 5 }); }
    }
    if (mood === 'party') box(ctx, -16, fy + 18, 32, 18, 8, t, seed + 46, { fill: '#7A2E2E', width: 3.5 });
    else inkLine(ctx, [[-16, fy + 26], [16, fy + 26]], t, seed + 46, { width: 5 });
    const sw = mood === 'party' ? Math.sin(t * 9) * 0.35 : 0;
    ctx.save(); ctx.translate(0, -298); ctx.rotate(sw);
    shape(ctx, [[-12, 0], [12, 0], [6, 16], [18, 110], [0, 130], [-18, 110], [-6, 16]], t, seed + 47, { fill: '#C8302F', width: 4, amp: 0.5 });
    ctx.restore();
    box(ctx, -82, -200, 164, 56, 8, t, seed + 48, { fill: '#FFFFFF' });
    setFont(ctx, 38, { family: FONT.sans, weight: 900 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('SIIRTO', 0, -170);
    if (hat > 0) fc_hat(ctx, 0, -556 - (1 - hat) * 300, 1.1, t, seed + 50, '#7FD8F0', 0.1);
    ctx.restore();
}
// VERO: a grey tax official with a rubber stamp. Feet (x, y).
function fc_vero(ctx, x, y, s, t, o = {}) {
    const { mood = 'stern', bob = 0, armL = [1.3, 0.1], armR = [0.6, -1.4], hat = 0, seed = 17800, lean = 0 } = o;
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s); ctx.rotate(lean);
    const hipY = -140 - bob, shY = -270 - bob;
    for (const side of [-1, 1]) {
        inkLine(ctx, [[side * 26, hipY], [side * 30, -10]], t, seed + side, { width: 44 });
        inkLine(ctx, [[side * 26, hipY], [side * 30, -10]], t, seed + side, { color: '#4E5460', width: 32, amp: 0 });
        blob(ctx, side * 38, -4, 30, 13, t, seed + 2 + side, { fill: '#1E1E26', width: 3 });
    }
    box(ctx, -66, shY - 6, 132, hipY - shY + 30, 26, t, seed + 4, { fill: '#6E7480' });
    shape(ctx, [[-26, shY - 4], [26, shY - 4], [0, shY + 60]], t, seed + 5, { fill: '#FFFFFF', width: 3.5, amp: 0.4 });
    shape(ctx, [[-7, shY + 2], [7, shY + 2], [5, shY + 50], [0, shY + 58], [-5, shY + 50]], t, seed + 6, { fill: '#2F3A4A', width: 3, amp: 0.3 });
    box(ctx, 8, shY + 70, 52, 28, 5, t, seed + 7, { fill: '#FFFFFF', width: 3.5 });
    setFont(ctx, 19, { family: FONT.sans, weight: 900 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('VERO', 34, shY + 85);
    const ends = [];
    for (const [side, a, sd] of [[-1, armL, 10], [1, armR, 11]]) {
        const e = limb(ctx, side * 56, shY + 20, side < 0 ? Math.PI - a[0] : a[0], 66, side < 0 ? -a[1] : a[1], 58, t, seed + sd, '#6E7480', 24);
        blob(ctx, e[0], e[1], 15, 15, t, seed + sd + 5, { fill: C.skin }); ends.push(e);
    }
    // the stamp in the right hand
    const [hx, hy] = ends[1];
    box(ctx, hx - 10, hy - 50, 20, 50, 8, t, seed + 20, { fill: '#8A5A32' });
    blob(ctx, hx, hy - 58, 18, 14, t, seed + 21, { fill: '#8A5A32' });
    box(ctx, hx - 34, hy - 4, 68, 22, 5, t, seed + 22, { fill: C.high });
    // head
    ctx.save(); ctx.translate(0, shY - 60);
    blob(ctx, 0, 0, 58, 62, t, seed + 30, { fill: C.skin });
    ctx.save(); smoothClosed(ctx, jitter(ellipsePts(0, 0, 58, 62), t, seed + 30)); ctx.clip();
    blob(ctx, 10, -58, 70, 26, t, seed + 31, { fill: '#8C8C94', stroke: null }); ctx.restore();
    smoothClosed(ctx, jitter(ellipsePts(0, 0, 58, 62), t, seed + 30)); ctx.lineWidth = LINE; ctx.strokeStyle = INK; ctx.stroke();
    for (const e of [-1, 1]) {
        box(ctx, e * 22 - 17, -6, 34, 24, 4, t, seed + 32 + e, { fill: null, width: 3.5, amp: 0.4 });
        if (mood === 'party') inkLine(ctx, [[e * 22 - 8, 8], [e * 22, 1], [e * 22 + 8, 8]], t, seed + 34 + e, { width: 4 });
        else { blob(ctx, e * 22, 6, 5, 6, t, seed + 34 + e, { fill: INK, stroke: null }); inkLine(ctx, [[e * 34, -18], [e * 10, -12]], t, seed + 36 + e, { width: 5 }); }
    }
    inkLine(ctx, [[-5, 6], [5, 6]], t, seed + 38, { width: 3.5 });
    if (mood === 'party') box(ctx, -16, 30, 32, 18, 8, t, seed + 39, { fill: '#7A2E2E', width: 3.5 });
    else inkLine(ctx, [[-14, 38], [14, 38]], t, seed + 39, { width: 4.5 });
    if (hat > 0) fc_hat(ctx, 4, -54 - (1 - hat) * 300, 1.0, t, seed + 40, C.gold, -0.15);
    ctx.restore();
    ctx.restore();
}

// ---------- F1: "Mä elän vartin kerrallaan" party (170.06–173.15) ----------
scene({
    name: 'fc_bileet', start: 170.06, end: 173.15,
    draw(ctx, t) {
        const vartin = word('vartin', 170.7).s;
        const downs = DOWNBEATS.filter((d) => d >= 170 && d < 173.2);
        const p = punch(t, [vartin, ...downs], 6);
        camera(ctx, { zoom: lerp(1.12, 1.0, ease.out(span(t, 170.06, 170.8))) * (1 + 0.035 * p), rot: Math.sin(t * 2.1) * 0.01 });
        fc_stage(ctx, t);
        fc_disco(ctx, t);
        const split = ease.back(span(t, vartin, vartin + 0.3));
        const xs = [560, 740, 1180, 1360];
        if (t >= vartin) chartFloor(ctx, t, 480, 1440, 860, { ticks: FC_QK.map((q, i) => [xs[i], `0${Math.floor(q / 4)}:${String((q % 4) * 15).padStart(2, '0')}`]), seed: 17010 });
        if (t < vartin) drawSa(ctx, 960, 860, 200, 360, t, { price: 22.2, face: 'star', bob: beat.pulse(t) * 24, squash: beat.pulse(t) * 0.5, armsUp: 1 });
        else FC_QK.forEach((q, i) => {
            const v = SONG.quarterDay.prices[q];
            const x = lerp(960, xs[i], split);
            const kick = (beat.index(t) + i) % 2 === 0;
            const hop = kick ? beat.pulse(t, 6) * 60 : 0;
            ctx.save(); ctx.translate(x, 860); ctx.rotate(kick ? -0.08 * beat.pulse(t) : 0.06 * beat.pulse(t)); ctx.translate(-x, -860);
            drawSa(ctx, x, 860, 120, 100 + v * 9, t, { price: v, tagScale: 0.75, face: i % 2 ? 'happy' : 'star', bob: hop, squash: hop / 140, armsUp: hop > 10 ? 1 : 0.2 });
            ctx.restore();
        });
        const bi = beat.index(t);
        drawMa(ctx, lerp(1280, 960, split), 960, 1.05, t, {
            bob: beat.pulse(t) * 26, eyes: 'closed', mouth: 'open', blush: 1, lean: bi % 2 ? 0.08 : -0.08,
            armR: bi % 2 ? [-1.2, -0.2] : [1.3, 0.2], armL: bi % 2 ? [1.3, 0.2] : [-1.2, -0.2], // disco point
        });
        // confetti cannons on "vartin"
        if (t >= vartin) for (let i = 0; i < 40; i++) {
            const r = rng(17020 + i), side = i % 2 ? 1 : -1, tt = t - vartin - r() * 0.15;
            if (tt < 0) continue;
            const vx = side * -(500 + r() * 700), vy = -(900 + r() * 500);
            const x = (side < 0 ? 300 : W - 300) + vx * tt, y = 760 + vy * tt + 900 * tt * tt;
            if (y > H + 40) continue;
            ctx.save(); ctx.translate(x, y); ctx.rotate(tt * 8 + i); ctx.fillStyle = [C.gold, C.low, '#F0607A', '#7FD8F0'][i % 4]; ctx.fillRect(-10, -6, 20, 12); ctx.restore();
        }
        fc_confetti(ctx, t, 40, 17200);
        curtains(ctx, t);
        for (const side of [-1, 1]) { const x = side < 0 ? 300 : W - 300; box(ctx, x - 40, 760, 80, 80, 10, t, 17030 + side, { fill: '#3E3460' }); blob(ctx, x, 760, 30, 16, t, 17032 + side, { fill: '#16202E' }); }
        sfx(ctx, 'POKS!', 960, 380, 130, vartin, t, { color: C.high });
        sfx(ctx, 'PAM!', 360, 560, 110, vartin + 0.05, t, { color: C.gold, rot: 0.15 });
        sfx(ctx, 'PAM!', 1560, 560, 110, vartin + 0.12, t, { color: C.gold, rot: -0.15 });
        flash(ctx, (1 - span(t, 170.06, 170.3)) * 0.7);
    },
});

// ---------- F2: "pyykit pyörii kolmelta, kun muut nukkuu vaan" (173.15–177.48) ----------
scene({
    name: 'fc_pyykit', start: 173.15, end: 177.48,
    draw(ctx, t) {
        const t0 = 173.15, kolmelta = word('kolmelta', 174.2).s, muut = word('muut', 175.1).s, vaan = word('vaan', 176.5).s;
        const downs = DOWNBEATS.filter((d) => d >= 173 && d < 177.5);
        const pan = ease.inOut(span(t, t0, 177.48));
        camera(ctx, { zoom: (1.08 + 0.03 * punch(t, downs, 6)), x: lerp(70, -70, pan) });
        fc_stage(ctx, t, { wall: SONG.quarterDay.prices.slice(4, 24) });
        fc_disco(ctx, t);
        // a cardboard moon in a nightcap comes down on a rope: everybody else is asleep
        if (t >= muut - 0.2) {
            const dn = ease.back(span(t, muut - 0.2, muut + 0.4));
            const my = lerp(-140, 300, dn);
            inkLine(ctx, [[1430, -20], [1430, my - 66]], t, 17040, { width: 4, color: '#D8CBB4' });
            br_moon(ctx, 1430 + Math.sin(t * 2) * 10, my, 66, t, 17041);
            for (let i = 0; i < 3; i++) {
                const zp = ((t - muut) * 0.8 + i / 3) % 1;
                setFont(ctx, 36 + zp * 24, { weight: 800 }); ctx.textAlign = 'center'; ctx.globalAlpha = Math.sin(zp * Math.PI) * dn;
                ctx.lineWidth = 6; ctx.strokeStyle = INK; ctx.strokeText('z', 1520 + zp * 60, my - 60 - zp * 100); ctx.fillStyle = '#E9EEF5'; ctx.fillText('z', 1520 + zp * 60, my - 60 - zp * 100);
                ctx.globalAlpha = 1;
            }
        }
        // tiny green night quarters dance on the washer
        const wx = 700, wy = 900, ws = 0.95;
        const bi = beat.index(t);
        const spinMode = t >= vaan;
        const whole = spinMode ? ease.inOut(span(t, vaan, vaan + 0.8)) * Math.PI * 2 : 0;
        const hop = beat.pulse(t, 6) * 26;
        const ends = fc_washer(ctx, wx, wy, ws, t, {
            bob: hop, squash: beat.pulse(t, 6) * 0.6, rot: whole + (spinMode ? 0 : (bi % 2 ? 0.06 : -0.06)),
            spin: (t - t0) * (spinMode ? 16 : 6), display: '03:00', lit: t >= kolmelta ? Math.floor(t * 3) % 2 === 0 : false,
            armL: bi % 2 ? [-1.0, -0.5] : [0.4, -1.0], armR: [0.1, 0.1],
        });
        for (let k = 0; k < 4; k++) {
            const v = SONG.quarterDay.prices[12 + k];
            const h2 = (bi + k) % 2 ? beat.pulse(t, 6) * 28 : 0;
            drawSa(ctx, wx - 114 + k * 76, wy - hop - 440 * ws - 6, 56, 60 + v * 8, t, { price: v, tagScale: 0.42, face: 'happy', bob: h2, legs: false, armsUp: h2 > 5 ? 1 : 0 });
        }
        // Mä dances with the washer, holding its hand
        drawMa(ctx, 1110, 950, 1.05, t, {
            ...fc_dancePose(t), armL: [2.75, 0.2], look: -1, eyes: spinMode ? 'star' : 'closed',
            lean: spinMode ? Math.sin((t - vaan) * 10) * 0.12 : (bi % 2 ? -0.05 : 0.05),
        });
        fc_confetti(ctx, t, 30, 17210, -99, 0.8);
        curtains(ctx, t);
        sfx(ctx, 'DING!', 830, 330, 90, kolmelta, t, { color: '#7CF2B6', rot: 0.12 });
        downs.forEach((d, i) => sfx(ctx, 'SURR', 420 + (i % 2) * 60, 600, 80, d, t, { color: '#BFE3FF', rot: i % 2 ? 0.1 : -0.1, dur: 0.5 }));
        sfx(ctx, 'LINKOUS!', 760, 210, 110, vaan + 0.1, t, { color: C.gold, rot: -0.1, dur: 0.9 });
    },
});

// ---------- F3: "Varaaja kuumaksi, kun hinta painuu nollaan" (177.48–180.93) ----------
scene({
    name: 'fc_varaaja', start: 177.48, end: 180.93,
    draw(ctx, t) {
        const t0 = 177.48, kuum = word('kuumaksi', 178.07).s, painuu = word('painuu', 179.36).s, nollaan = word('nollaan', 179.89).s;
        const beats = BEATS.filter((b) => b >= t0 && b < 180.93);
        const drift = ease.inOut(span(t, t0, 180.93));
        camera(ctx, { zoom: lerp(1.0, 1.1, drift) * (1 + 0.03 * punch(t, DOWNBEATS.filter((d) => d >= 177 && d < 181), 6)), x: lerp(-40, 40, drift) });
        fc_stage(ctx, t, { wall: SONG.quarterDay.prices.slice(84, 96).concat(SONG.quarterDay.prices.slice(0, 8)) });
        fc_disco(ctx, t);
        const heat = ease.inOut(span(t, t0 + 0.1, nollaan + 0.4));
        const thumb = ease.back(span(t, kuum, kuum + 0.25));
        const bi = beat.index(t);
        fc_varaaja(ctx, 860, 930, 1.0, t, { heat: lerp(0.15, 1, heat), thumb, bob: beat.pulse(t, 6) * 16, squash: beat.pulse(t, 6) * 0.5, mouth: t >= kuum ? 'open' : 'smile', steam: 0.4 + heat * 0.6 });
        // Sä sinks to almost nothing on "painuu nollaan"
        const sx = 1330, sy = 880;
        chartFloor(ctx, t, 1190, 1470, sy, { ticks: [[1220, '02:45'], [1440, '03:15']], values: [3.3, 3.1, 3.4, 3.5, 3.6], barW: 40, gap: 18, skip: [2], seed: 17050 });
        const sink = ease.inOut(span(t, painuu, nollaan + 0.1));
        const price = lerp(6, 0.1, sink);
        drawSa(ctx, sx, sy, 150, lerp(300, 36, sink), t, {
            price, face: sink > 0.9 ? 'happy' : 'dots', bob: sink < 0.05 ? beat.pulse(t) * 12 : 0,
            squash: t >= nollaan + 0.1 ? Math.exp(-(t - nollaan - 0.1) * 6) * 0.7 : 0, armsUp: sink > 0.9 ? 1 : 0.2,
        });
        // Mä cheers when the price hits zero
        const cheer = t >= nollaan;
        drawMa(ctx, 430, 950, 1.02, t, cheer ? { ...fc_dancePose(t), eyes: 'star', armL: [-1.2, -0.3], armR: [-1.2, -0.3] } : { ...fc_dancePose(t), look: 1 });
        beats.forEach((b, i) => { if (i % 2 === 0) sfx(ctx, 'BLUB', 960 + (i % 4 ? 80 : -60), 250, 70, b, t, { color: '#F4F1EA', rot: i % 4 ? 0.1 : -0.1, dur: 0.45 }); });
        sfx(ctx, 'PLUMPS!', sx, 640, 100, nollaan + 0.1, t, { color: C.low, rot: -0.1 });
        fc_confetti(ctx, t, 30, 17220, -99, 0.8);
        curtains(ctx, t);
    },
});

// ---------- F4: "Home Assistant valvoo, kun mä nukahdan" (180.93–184.34) ----------
scene({
    name: 'fc_dj', start: 180.93, end: 184.34,
    draw(ctx, t) {
        const t0 = 180.93, valvoo = word('valvoo', 182.03).s, nukahdan = word('nukahdan', 182.87).s;
        const downs = DOWNBEATS.filter((d) => d >= 180.8 && d < 184.4);
        const asleep = t >= nukahdan;
        camera(ctx, { zoom: lerp(1.15, 1.03, ease.out(span(t, t0, t0 + 0.6))) * (1 + 0.03 * punch(t, downs, 6)), x: asleep ? lerp(0, -80, ease.inOut(span(t, nukahdan, nukahdan + 0.8))) : 0 });
        // the robot flips the quarter lights on every beat
        const bi = Math.max(0, beat.index(t));
        const qs = SONG.quarterDay.prices;
        const qv = qs[(bi * 7) % 96];
        fc_stage(ctx, t, { wall: Array.from({ length: 20 }, (_, i) => qs[(bi * 7 + i * 3) % 96]) });
        fc_disco(ctx, t);
        // speakers on the right, Mä falls asleep on them
        fc_speaker(ctx, 1240, 560, 300, 320, t, 17060);
        const scratch = beat.phase(t) < 0.5;
        const ends = fc_robot(ctx, 780, 760, 1.15, t, {
            phones: true, eye: priceColor(qv), bob: beat.pulse(t) * 14,
            armL: scratch ? [0.9, -0.9] : [0.6, -0.5], armR: bi % 2 ? [0.6, -0.6] : [-0.9, -0.4], mouth: t >= valvoo && t < valvoo + 0.6 ? 'open' : 'smile',
        });
        fc_deck(ctx, 780, 800, t);
        if (!asleep) {
            const yawn = t >= valvoo;
            drawMa(ctx, 1390, 960, 1.0, t, yawn ? { armL: [-1.2, -0.3], armR: [-1.2, -0.3], eyes: 'closed', mouth: 'o', look: -1, bob: 0, tilt: -0.1 } : { ...fc_dancePose(t), look: -1 });
        } else {
            const drop = ease.out(span(t, nukahdan, nukahdan + 0.25));
            ctx.save(); ctx.translate(1250, lerp(400, 560 - 56, drop)); ctx.rotate(Math.PI / 2 * drop + 0.0);
            drawMa(ctx, 0, 0, 0.82, t, { armL: [1.4, 0.4], armR: [1.0, -1.9], eyes: 'closed', mouth: 'smile', blush: 1, bob: 0 });
            ctx.restore();
            for (let i = 0; i < 3; i++) {
                const zp = ((t - nukahdan) * 0.8 + i / 3) % 1;
                setFont(ctx, 40 + zp * 26, { weight: 800 }); ctx.textAlign = 'center'; ctx.globalAlpha = Math.sin(zp * Math.PI);
                ctx.lineWidth = 6; ctx.strokeStyle = INK; ctx.strokeText('Z', 1560 + zp * 50, 430 - zp * 100); ctx.fillStyle = '#E9EEF5'; ctx.fillText('Z', 1560 + zp * 50, 430 - zp * 100);
                ctx.globalAlpha = 1;
            }
        }
        downs.forEach((d, i) => sfx(ctx, i % 2 ? 'WIKI!' : 'WAKA!', 420, 420 + (i % 2) * 60, 90, d, t, { color: '#7FD8F0', rot: i % 2 ? 0.12 : -0.12, dur: 0.5 }));
        sfx(ctx, 'HAUK…', 1470, 400, 80, valvoo + 0.1, t, { color: '#FFFFFF', rot: 0.1, dur: 0.7 });
        sfx(ctx, 'PLUMPS', 1330, 330, 80, nukahdan + 0.15, t, { color: C.gold, rot: -0.1, dur: 0.5 });
        fc_confetti(ctx, t, 30, 17230, -99, 0.8);
        curtains(ctx, t);
    },
});

// ---------- F5: "Kun hinta menee miinukselle, mulle maksetaan" (184.34–188.58) ----------
scene({
    name: 'fc_kolikot', start: 184.34, end: 188.58,
    draw(ctx, t) {
        const t0 = 184.34, miinus = word('miinukselle', 185.48).s, mulle = word('mulle', 186.36).s, maks = word('maksetaan', 187.12).s;
        const zoomIn = ease.out(span(t, miinus - 0.05, miinus + 0.3)) * (1 - ease.inOut(span(t, mulle - 0.1, mulle + 0.5)));
        camera(ctx, { zoom: 1.04 + 0.16 * zoomIn + 0.03 * punch(t, DOWNBEATS.filter((d) => d >= 184 && d < 188.6), 6), x: -260 * zoomIn, y: -60 * zoomIn });
        fc_stage(ctx, t, { wall: SONG.quarterDay.prices.slice(0, 20) });
        fc_disco(ctx, t);
        const sx = 1240, ay = 740;
        chartFloor(ctx, t, 1060, 1440, ay, { ticks: [[1100, '13:00'], [1400, '14:00']], values: [0.8, 0.4, 0.1, -0.2, 0.3, 0.6, 0.9], barW: 44, gap: 10, skip: [3], seed: 17070 });
        const flip = ease.back(span(t, miinus, miinus + 0.3));
        if (t < miinus) drawSa(ctx, sx, ay, 140, 180, t, { price: lerp(1.5, 0.3, span(t, t0, miinus)), face: 'happy', bob: beat.pulse(t) * 14, armsUp: 0.4 });
        else br_saNeg(ctx, sx, ay, 160, lerp(40, 170, flip), t, { price: -0.5, face: 'star', armsUp: 1, tagScale: 0.9 });
        // Mä holds the wool sock open
        const mx = 560, my = 960, ms = 1.05;
        const arms = { armL: [-0.9, -0.5], armR: [0.25, -0.35] };
        const rh = br_maHand(mx, my, ms, arms.armR, 1, beat.pulse(t) * 10);
        const coinsIn = BEATS.filter((b) => b >= mulle && b <= t).length;
        const sockS = 1.5 + Math.min(coinsIn, 8) * 0.05;
        const sockX = rh[0] + 10, sockY = rh[1] + 86 * sockS;
        drawMa(ctx, mx, my, ms, t, { ...arms, bob: beat.pulse(t) * 10, eyes: t >= mulle ? 'star' : 'wide', mouth: t >= mulle ? 'open' : 'o', blush: 1, look: 1 });
        drawSock(ctx, sockX, sockY, 0, sockS, t, 17080);
        blob(ctx, rh[0], rh[1], 17 * ms, 17 * ms, t, 17081, { fill: C.skin });
        // coins burst out of the chart where the price went negative and fly into the sock
        const target = [sockX - 10, sockY - 92 * sockS];
        if (t >= mulle - 0.2) for (let i = 0; i < 22; i++) {
            const st = mulle - 0.2 + i * 0.1, dur = 0.75;
            if (t < st || t > st + dur) continue;
            const p = span(t, st, st + dur), r = rng(17090 + i);
            const x0 = sx + (r() - 0.5) * 80, y0 = ay + 60;
            const x = lerp(x0, target[0] + (r() - 0.5) * 40, p), y = lerp(y0, target[1], p) - Math.sin(p * Math.PI) * (300 + r() * 160);
            fc_coin(ctx, x, y, 22, t * 9 + i, t, 17100 + i);
        }
        // and the party rains coins too
        if (t >= maks) for (let i = 0; i < 16; i++) {
            const r = rng(17130 + i), tt = t - maks - r() * 0.6; if (tt < 0) continue;
            fc_coin(ctx, 300 + r() * 1300, -40 + tt * (500 + r() * 300), 18, t * 8 + i, t, 17140 + i);
        }
        BEATS.filter((b) => b >= mulle && b < 188.6).forEach((b, i) => sfx(ctx, 'KLING!', target[0] + (i % 2 ? 140 : -120), target[1] - 110, 80, b, t, { color: C.gold, rot: i % 2 ? 0.14 : -0.14, dur: 0.45 }));
        sfx(ctx, 'FLIP!', sx + 20, 520, 100, miinus, t, { color: C.low, rot: 0.1 });
        fc_confetti(ctx, t, 26, 17240, -99, 0.7);
        curtains(ctx, t);
    },
});

// ---------- F6a: "(paitsi siirto ja vero) – mä elän…" (188.58–191.55) ----------
scene({
    name: 'fc_byrokraatit', start: 188.58, end: 191.55,
    draw(ctx, t) {
        const siirto = word('siirto', 188.95).s, vero = word('vero', 189.86).s, ma = word('mä', 190.86).s;
        const party = t >= ma;
        const hits = [siirto, vero, ma];
        camera(ctx, { zoom: 1.04 + 0.04 * punch(t, hits, 6) + (party ? 0.02 * beat.pulse(t) : 0), x: party ? 0 : lerp(0, 20, span(t, 188.58, ma)) });
        fc_stage(ctx, t, { wall: party ? undefined : Array(20).fill(25) });
        if (!party) { ctx.save(); ctx.globalAlpha = 0.35; ctx.fillStyle = '#1A1630'; ctx.fillRect(0, 0, W, H); ctx.restore(); }
        fc_disco(ctx, t);
        const bi = beat.index(t);
        // SIIRTO marches in from the right, VERO from the left
        const pIn = ease.out(span(t, siirto - 0.1, siirto + 0.4)), vIn = ease.out(span(t, vero - 0.1, vero + 0.4));
        const hat = ease.out(span(t, ma, ma + 0.3));
        const grab = !party;
        fc_pylon(ctx, lerp(2050, 1330, pIn), 950, 0.85, t, {
            mood: party ? 'party' : 'stern', hat, bob: party ? beat.pulse(t) * 20 : Math.abs(Math.sin(t * 10)) * 8 * (1 - pIn),
            armL: grab ? [2.9, 0.3] : bi % 2 ? [-1.1, -0.3] : [0.3, -1.3], armR: party ? (bi % 2 ? [0.3, -1.3] : [-1.1, -0.3]) : [1.3, 0.2], lean: party ? (bi % 2 ? 0.05 : -0.05) : 0,
        });
        fc_vero(ctx, lerp(-200, 420, vIn), 950, 1.0, t, {
            mood: party ? 'party' : 'stern', hat, bob: party ? beat.pulse(t) * 18 : 0,
            armL: party ? (bi % 2 ? [-1.0, -0.4] : [0.3, -1.3]) : [1.3, 0.1], armR: party ? (bi % 2 ? [-1.2, -0.2] : [-0.6, -0.8]) : (t >= vero + 0.3 ? [0.1, -0.2] : [0.6, -1.4]),
            lean: party ? (bi % 2 ? -0.05 : 0.05) : 0,
        });
        // Mä hugs her fat sock: worried, then relieved and dancing
        const mx = 880, my = 960, ms = 1.0;
        drawMa(ctx, mx, my, ms, t, party ? { ...fc_dancePose(t), eyes: 'star' } : { armL: [2.0, 0.9], armR: [1.0, 0.9], eyes: 'wide', mouth: 'wavy', shiver: 6, look: t >= vero ? -1 : 1 });
        if (!party) drawSock(ctx, mx + 30, my - 40, 0.1, 1.6, t, 17080);
        else drawSock(ctx, mx + 260, 930, 0.3, 1.8, t, 17080);
        if (party) for (let i = 0; i < 6; i++) { const r = rng(17150 + i); fc_coin(ctx, mx + 260 + Math.sin(t * 4 + i) * 120, 600 - ((t - ma) * 300 + i * 50) % 300, 16, t * 7 + i, t, 17160 + i); }
        sfx(ctx, 'TÖMPS', 1500, 500, 90, siirto + 0.2, t, { color: '#C9D1DA', rot: 0.1, dur: 0.5 });
        sfx(ctx, 'LEIMA!', 520, 420, 100, vero + 0.35, t, { color: C.high, rot: -0.12, dur: 0.6 });
        sfx(ctx, 'JEE!', 960, 300, 140, ma + 0.05, t, { color: C.gold, rot: -0.08, dur: 0.8 });
        if (party) fc_confetti(ctx, t, 50, 17250, ma);
        curtains(ctx, t);
    },
});

// ---------- F6b: "…vartin kerrallaan" group pose (191.55–195.42) ----------
scene({
    name: 'fc_loppukuva', start: 191.55, end: 195.42,
    draw(ctx, t) {
        const t0 = 191.55, kerr = word('kerrallaan', 192.0).s;
        const downs = DOWNBEATS.filter((d) => d >= 191.5 && d < 195.5);
        const back = ease.out(span(t, t0, t0 + 0.9));
        const push = ease.inOut(span(t, kerr + 0.6, 195.42));
        camera(ctx, { zoom: lerp(1.35, 1.0, back) * lerp(1, 1.08, push) * (1 + 0.03 * punch(t, downs, 5)), y: lerp(-120, 0, back) + lerp(0, 20, push) });
        fc_stage(ctx, t, { floorY: 760 });
        fc_disco(ctx, t, 960, 110, 56);
        const bi = beat.index(t), pose = fc_dancePose(t);
        const up = t >= kerr;
        // back row on the riser
        box(ctx, 200, 690, 1520, 70, 10, t, 18000, { fill: '#5B3A7A' });
        br_kiintea(ctx, 240, 690, 360, 62, t, { face: 'sleep', zzz: true, tagScale: 0.62, seed: 18010 });
        fc_robot(ctx, 1010, 690, 0.72, t, { phones: true, eye: priceColor(SONG.quarterDay.prices[(bi * 7) % 96]), bob: beat.pulse(t) * 10, armL: bi % 2 ? [-1, -0.4] : [0.6, -0.6], armR: bi % 2 ? [0.6, -0.6] : [-1, -0.4] });
        fc_deck(ctx, 1010, 712, t, 18020);
        fc_varaaja(ctx, 1400, 690, 0.55, t, { heat: 1, thumb: 1, bob: beat.pulse(t) * 10, mouth: 'open', steam: 0.7, seed: 18030 });
        // front row
        fc_vero(ctx, 250, 950, 0.82, t, { mood: 'party', hat: 1, bob: beat.pulse(t) * 16, armL: up ? [-1.1, -0.3] : [0.3, -1.3], armR: bi % 2 ? [-1.2, -0.2] : [-0.6, -0.8], lean: bi % 2 ? -0.05 : 0.05, seed: 18040 });
        fc_washer(ctx, 480, 950, 0.62, t, { bob: beat.pulse(t, 6) * 20, squash: beat.pulse(t, 6) * 0.5, spin: t * 8, rot: bi % 2 ? 0.07 : -0.07, armL: [-1.1, -0.3], armR: up ? [-1.1, -0.3] : [0.4, -1.0], seed: 18060 });
        drawSock(ctx, 615, 935, -0.3, 1.0, t, 18080);
        drawMa(ctx, 740, 960, 1.0, t, { ...pose, eyes: 'star', armL: up ? [-1.25, -0.3] : pose.armL, armR: up ? [-1.25, -0.3] : pose.armR });
        FC_QK.forEach((q, i) => {
            const v = SONG.quarterDay.prices[q];
            const hop = (bi + i) % 2 === 0 ? beat.pulse(t, 6) * 40 : 0;
            drawSa(ctx, 920 + i * 100, 950, 80, (100 + v * 9) * 0.72, t, { price: v, tagScale: 0.58, face: i % 2 ? 'happy' : 'star', bob: hop, squash: hop / 130, armsUp: up || hop > 8 ? 1 : 0.3 });
        });
        chartFloor(ctx, t, 880, 1260, 950, { seed: 18090 });
        fc_pylon(ctx, 1590, 955, 0.8, t, { mood: 'party', hat: 1, bob: beat.pulse(t) * 16, armL: up ? [-1.1, -0.3] : [0.3, -1.3], armR: bi % 2 ? [-1.1, -0.3] : [0.3, -1.3], lean: bi % 2 ? 0.04 : -0.04, seed: 18100 });
        fc_confetti(ctx, t, 90, 17260);
        downs.forEach((d, i) => sfx(ctx, ['JEE!', 'HEI!', 'JEE!', 'HEI!'][i % 4], [420, 1500, 640, 1300][i % 4], [300, 300, 220, 220][i % 4], 100, d, t, { color: [C.gold, C.low, '#F0607A', '#7FD8F0'][i % 4], rot: i % 2 ? 0.12 : -0.12, dur: 0.5 }));
        flash(ctx, span(t, 195.1, 195.42));
    },
});
