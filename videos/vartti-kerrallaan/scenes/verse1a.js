// Verse 1a 16.56–30.40 s (section A). Four shots, one per lyric line:
//   v1_kayra     Mä at her laptop at night; the price line spikes and Sä pops out of the screen.
//   v1_pakkanen  Finland frosts over, the thermometer drops to −30, the wind turbines stop; Sä grows.
//   v1_kello     13:44 -> 13:45 "PLING!", tomorrow's 24 hourly bars rain onto a chart floor.
//   v1_f5        Mä hammers F5; every refresh flips in a new page with a new quarter price; blur.
// Prices: the real 15-minute and hourly prices of 2.11.2026 (SONG.quarterDay), as in the intro.

const v1_Q = SONG.quarterDay.prices;
const v1_HOURLY = Array.from({ length: 24 }, (_, h) => (v1_Q[4 * h] + v1_Q[4 * h + 1] + v1_Q[4 * h + 2] + v1_Q[4 * h + 3]) / 4);
const v1_punch = (t, times, k = 6) => times.reduce((a, s) => a + (t >= s ? Math.exp(-(t - s) * k) : 0), 0);
// Camera that looks at (px, py) with zoom z.
function v1_look(ctx, z, px, py, sh = { x: 0, y: 0 }, rot = 0) {
    ctx.translate(W / 2 + sh.x, H / 2 + sh.y); ctx.rotate(rot); ctx.scale(z, z); ctx.translate(-px, -py);
}
const v1_qTime = (i) => `${String(Math.floor(i / 4)).padStart(2, '0')}:${String((i % 4) * 15).padStart(2, '0')}`;

meterKey(19.4, 41.6); meterKey(23.2, 45); meterKey(24.6, 45); meterKey(26.2, 40.2); meterKey(29.6, 40.2); meterKey(30.35, 38);

// ---------- shared props ----------
function v1_nightRoom(ctx, t, seed) {
    ctx.drawImage(wash('v1-night-room', '#1D2747', ['#28365E', '#30295A', '#1A2A4A', '#3A4878']), 0, 0);
    for (let x = 40; x < W; x += 140) inkLine(ctx, [[x, 0], [x, 760]], t, seed + x, { color: '#253258', width: 12, amp: 0.6 });
}
function v1_laptop(ctx, t, x, y, w, h, seed, paint) {
    box(ctx, x - 20, y - 20, w + 40, h + 40, 16, t, seed, { fill: '#3B4152' });
    box(ctx, x, y, w, h, 6, t, seed + 1, { fill: '#0E1A31', width: 3 });
    ctx.save(); ctx.beginPath(); ctx.rect(x, y, w, h); ctx.clip(); paint(); ctx.restore();
    shape(ctx, [[x - 40, y + h + 20], [x + w + 40, y + h + 20], [x + w + 95, y + h + 62], [x - 95, y + h + 62]], t, seed + 2, { fill: '#C9CED6' });
    for (let r = 0; r < 2; r++) for (let k = 0; k < 9; k++) {
        const kx = x - 10 + k * ((w + 20) / 9) + r * 14, ky = y + h + 28 + r * 15;
        box(ctx, kx, ky, (w + 20) / 9 - 10, 10, 3, t, seed + 10 + r * 10 + k, { fill: '#AEB5C0', width: 2, amp: 0.4 });
    }
}
function v1_turbine(ctx, t, x, y, ang, seed, s = 1) {
    inkLine(ctx, [[x, y], [x, y - 96 * s]], t, seed, { width: 12 * s });
    inkLine(ctx, [[x, y], [x, y - 96 * s]], t, seed, { color: '#F4F6F8', width: 6 * s, amp: 0 });
    for (let k = 0; k < 3; k++) {
        const a = ang + (k * Math.PI * 2) / 3;
        const ex = x + Math.cos(a) * 50 * s, ey = y - 96 * s + Math.sin(a) * 50 * s;
        inkLine(ctx, [[x, y - 96 * s], [ex, ey]], t, seed + 1 + k, { width: 11 * s });
        inkLine(ctx, [[x, y - 96 * s], [ex, ey]], t, seed + 1 + k, { color: '#FFFFFF', width: 5 * s, amp: 0 });
    }
    blob(ctx, x, y - 96 * s, 8 * s, 8 * s, t, seed + 5, { fill: '#DDE3EA', width: 3 });
}
// rough outline of Finland (lon, lat), clockwise from Hanko
const v1_FI = [[22.9, 59.85], [23.6, 60.0], [24.5, 60.1], [25.2, 60.2], [26.2, 60.4], [27.0, 60.45], [27.8, 60.55], [28.8, 61.1], [29.7, 61.6], [30.6, 62.1], [31.4, 62.7], [31.5, 63.0], [30.9, 63.4], [30.0, 63.9], [29.9, 64.4], [30.1, 64.8], [29.7, 65.2], [29.9, 65.7], [29.4, 66.1], [29.1, 66.7], [29.9, 67.3], [29.3, 67.9], [28.7, 68.3], [28.5, 68.9], [28.9, 69.1], [29.3, 69.5], [28.9, 69.9], [28.0, 70.05], [27.2, 69.95], [26.4, 69.9], [25.8, 69.4], [25.2, 69.0], [24.6, 68.7], [23.8, 68.8], [22.7, 68.75], [21.6, 69.25], [20.6, 69.05], [21.3, 68.75], [22.3, 68.4], [23.1, 68.15], [23.7, 67.8], [23.6, 67.2], [23.8, 66.6], [23.9, 66.1], [24.2, 65.8], [24.8, 65.65], [25.3, 65.4], [25.4, 65.0], [24.9, 64.9], [24.5, 64.65], [23.9, 64.3], [23.2, 63.9], [22.4, 63.55], [21.6, 63.2], [21.3, 62.8], [21.3, 62.3], [21.5, 61.8], [21.5, 61.3], [21.4, 60.9], [21.6, 60.6], [22.0, 60.4], [22.5, 60.2]];
const v1_MAP = { x: 860, y: 480, ky: 72, kx: 38 };
const v1_proj = ([lon, lat]) => [v1_MAP.x + (lon - 26) * v1_MAP.kx, v1_MAP.y - (lat - 65) * v1_MAP.ky];

// ---------- V1: "Mä nään sun käyrässä piikin taas" (16.56–19.47) ----------
scene({
    name: 'v1_kayra', start: 16.56, end: 19.47,
    draw(ctx, t) {
        const piikin = word('piikin', 18.4).s;
        const popped = t >= piikin;
        const pop = ease.back(span(t, piikin, piikin + 0.32));
        const back = ease.out(span(t, piikin, piikin + 0.5));
        const zPre = lerp(1.32, 1.48, ease.inOut(span(t, 16.56, piikin)));
        const z = (popped ? lerp(zPre, 1.0, back) : zPre) * (1 + 0.035 * v1_punch(t, [18.81, 19.25]));
        const px = popped ? lerp(940, 960, back) : 940, py = popped ? lerp(520, 540, back) : 520;
        const sh = shake(t, popped ? 16 * Math.exp(-(t - piikin) * 5) : 0, 3001);
        v1_nightRoom(ctx, t, 3000);
        ctx.save();
        v1_look(ctx, z, px, py, sh);
        nightWindow(ctx, t, 120, 130, 300, 260, 3010, { snow: 10 });
        // Mä behind the desk, eyes on the screen
        const sx = 520, sy = 330, sw = 600, sh2 = 340;
        const typing = !popped;
        const tp = beat.pulse(t, 10);
        drawMa(ctx, 1290, 955, 1.25, t, popped ? {
            eyes: 'wide', mouth: 'o', blush: 1, shiver: 5, bob: beat.pulse(t) * 8,
            armL: [-0.9, -0.5], armR: [-0.9, -0.5], tilt: -0.06,
        } : {
            eyes: 'dot', mouth: 'flat', look: -1, tilt: -0.08, blush: 0.3,
            armL: [0.55 - tp * 0.25, 0.5], armR: [1.2, 0.4 + tp * 0.2],
        });
        // desk
        box(ctx, 220, 728, 1480, 420, 8, t, 3020, { fill: '#7A4E32' });
        box(ctx, 200, 712, 1520, 40, 10, t, 3021, { fill: '#9A6440' });
        // a mug
        box(ctx, 330, 640, 70, 80, 14, t, 3022, { fill: '#F2B42C' });
        inkLine(ctx, [[400, 660], [425, 670], [422, 700], [400, 705]], t, 3023, { width: 6 });
        // the laptop and its price line
        const pts = seriesPoints(v1_Q, sx + 26, sy + 46, sw - 52, sh2 - 76, { min: 0, max: 45 });
        const upTo = popped ? lerp(56 / 96, 1, span(t, piikin, piikin + 0.8)) : (56 / 96) * span(t, 16.62, piikin);
        v1_laptop(ctx, t, sx, sy, sw, sh2, 3030, () => {
            ctx.fillStyle = '#0E1A31'; ctx.fillRect(sx, sy, sw, sh2);
            ctx.fillStyle = '#1B2B4C'; ctx.fillRect(sx, sy, sw, 30);
            for (let k = 0; k < 3; k++) { ctx.fillStyle = ['#E5332A', '#F2B42C', '#2BB37F'][k]; ctx.beginPath(); ctx.arc(sx + 20 + k * 20, sy + 15, 6, 0, 7); ctx.fill(); }
            ctx.strokeStyle = '#22345A'; ctx.lineWidth = 2;
            for (const v of [10, 20, 30, 40]) { const yy = sy + 46 + (sh2 - 76) * (1 - v / 45); ctx.beginPath(); ctx.moveTo(sx + 20, yy); ctx.lineTo(sx + sw - 20, yy); ctx.stroke(); }
            glowLine(ctx, pts, { color: P.fox, width: 5, glow: 22, upTo });
            if (!popped && upTo > 0.05) { const n = Math.min(pts.length - 1, Math.floor(upTo * 96)); blob(ctx, pts[n][0], pts[n][1], 7, 7, t, 3040, { fill: '#FFE9D8', stroke: null, amp: 0.3 }); }
        });
        // typing clicks
        if (!popped) for (const b of [17.02, 17.46, 17.9]) sfx(ctx, 'tik', 1130 + (b * 10 % 3) * 30, 640 - (b * 7 % 2) * 30, 44, b, t, { color: '#BFE3FF', dur: 0.35 });
        // Sä pops out of the screen as the spike
        if (popped) {
            const peak = pts[55];
            const base = sy + sh2 - 12;
            const w = lerp(18, 150, clamp(pop, 0, 1.2)), h = lerp(base - peak[1], 430, pop);
            const bi = beat.index(t);
            for (let i = 0; i < 9; i++) { // glass shards
                const r = rng(3050 + i), a = -Math.PI * (0.1 + r() * 0.8), p = ease.out(span(t, piikin, piikin + 0.7));
                if (p >= 1) continue;
                ctx.globalAlpha = 1 - p;
                starShape(ctx, peak[0] + Math.cos(a) * p * (200 + r() * 200), peak[1] + Math.sin(a) * p * (200 + r() * 160) + p * p * 120, 14 + r() * 10, t, 3060 + i, '#CFE8FF');
                ctx.globalAlpha = 1;
            }
            drawSa(ctx, peak[0], base, w, h, t, {
                price: 41.6, face: t < piikin + 0.25 ? 'dots' : 'smug', crown: t > piikin + 0.2, legs: false,
                squash: t > piikin + 0.32 ? beat.pulse(t) * 0.25 : 0, armsUp: bi % 2 ? 1 : 0.3, bob: beat.pulse(t) * 10, tagScale: 1.1,
            });
            // hearts and cold sweat at once
            for (let i = 0; i < 5; i++) {
                const s0 = piikin + 0.15 + i * 0.2; if (t < s0) continue;
                const p = span(t, s0, s0 + 1.0); if (p >= 1) continue;
                ctx.globalAlpha = 1 - p;
                if (i % 2 === 0) heart(ctx, 1290 + (i - 2) * 60 + Math.sin(p * 6 + i) * 20, 440 - p * 220, 24, t, 3070 + i);
                else blob(ctx, 1220 + i * 40, 520 + p * 120, 9, 14, t, 3080 + i, { fill: '#9FD3F5', width: 3 });
                ctx.globalAlpha = 1;
            }
        }
        ctx.restore();
        // the screen lights the room
        ctx.save(); ctx.globalCompositeOperation = 'screen';
        const g = ctx.createRadialGradient(W * 0.46, H * 0.5, 50, W * 0.46, H * 0.5, 900);
        g.addColorStop(0, popped ? 'rgba(255,120,90,0.35)' : 'rgba(110,170,255,0.32)'); g.addColorStop(1, 'rgba(0,0,0,0)');
        ctx.fillStyle = g; ctx.fillRect(0, 0, W, H); ctx.restore();
        sfx(ctx, 'PIIK!', 470, 250, 140, piikin, t, { color: C.high, rot: -0.14, dur: 0.8 });
        flash(ctx, (1 - span(t, 16.56, 16.8)) * 0.85);
    },
});

// ---------- V2: "pakkasta kolmekymmentä ja tyyntä koko maas" (19.47–23.42) ----------
const v1_TURB = [[21.9, 61.7], [26.8, 62.7], [23.6, 64.1], [25.0, 64.95], [26.4, 67.4]];
const v1_STOP = [21.48, 21.92, 22.38, 22.82, 23.27];
scene({
    name: 'v1_pakkanen', start: 19.47, end: 23.42,
    draw(ctx, t) {
        const kolme = word('kolmekymmentä', 20.1).s, tyynta = word('tyyntä', 21.5).s;
        const wide = ease.inOut(span(t, 21.15, 21.75));
        const z = lerp(1.28, 1.0, wide) * lerp(1, 1.05, span(t, 21.75, 23.42)) * (1 + 0.035 * v1_punch(t, [20.13, 21.92, 23.27]));
        ctx.drawImage(wash('v1-frost-sky', '#BFD6EA', ['#A9C8E6', '#D8E6F2', '#9DB8D8', '#E2ECF5']), 0, 0);
        ctx.save();
        v1_look(ctx, z, lerp(650, 960, wide), lerp(500, 540, wide));
        // snowy ground
        box(ctx, -300, 900, W + 600, 400, 0, t, 3100, { fill: '#EEF4FA' });
        // thermometer
        const T = lerp(-2, -30, ease.inOut(span(t, kolme, kolme + 1.05)));
        const tx = 400, yOf = (v) => 300 + (-v / 30) * 440;
        box(ctx, tx - 34, 170, 68, 640, 34, t, 3110, { fill: '#FFFFFF' });
        const cold = T < -12;
        const liq = cold ? '#3B7FC4' : C.high;
        box(ctx, tx - 14, yOf(T), 28, 800 - yOf(T), 12, t, 3111, { fill: liq, stroke: null });
        blob(ctx, tx, 830, 56, 56, t, 3112, { fill: liq });
        setFont(ctx, 30, { family: FONT.sans, weight: 900 }); ctx.textAlign = 'right'; ctx.textBaseline = 'middle'; ctx.fillStyle = INK;
        for (const v of [0, -10, -20, -30]) { inkLine(ctx, [[tx - 34, yOf(v)], [tx - 12, yOf(v)]], t, 3120 - v, { width: 4 }); ctx.fillText(String(v).replace('-', '−'), tx - 46, yOf(v)); }
        // Finland frosting over from the north
        const poly = v1_FI.map(v1_proj);
        const top = Math.min(...poly.map((p) => p[1])), bot = Math.max(...poly.map((p) => p[1]));
        shape(ctx, poly, t, 3130, { fill: '#6FAE6A', amp: 1 });
        ctx.save(); smoothClosed(ctx, jitter(poly, t, 3130, 1)); ctx.clip();
        for (let i = 0; i < 9; i++) { const r = rng(3140 + i); blob(ctx, v1_MAP.x - 60 + r() * 220, v1_MAP.y + 150 + r() * 160, 18 + r() * 16, 10 + r() * 10, t, 3141 + i, { fill: '#3B7FC4', width: 3 }); }
        const front = lerp(top - 30, bot + 60, ease.inOut(span(t, 19.55, kolme + 1.1)));
        const fr = []; for (let x = v1_MAP.x - 300; x <= v1_MAP.x + 300; x += 30) fr.push([x, front + Math.sin(x * 0.07) * 16]);
        fr.push([v1_MAP.x + 300, top - 100], [v1_MAP.x - 300, top - 100]);
        ctx.globalAlpha = 0.88; shape(ctx, fr, t, 3150, { fill: '#EAF5FC', stroke: null, amp: 2 }); ctx.globalAlpha = 1;
        for (let i = 0; i < 16; i++) { const r = rng(3160 + i), cx = v1_MAP.x - 180 + r() * 360, cy = top + r() * (bot - top); if (cy < front - 10) starShape(ctx, cx, cy, 8 + r() * 6, t, 3170 + i, '#FFFFFF'); }
        ctx.restore();
        shape(ctx, poly, t, 3130, { fill: null, amp: 1, width: 6 });
        // wind turbines stop one by one
        v1_TURB.forEach((ll, i) => {
            const [x, y] = v1_proj(ll);
            const T0 = v1_STOP[i] - 0.5, w0 = 9 + i;
            let ang;
            if (t < T0) ang = w0 * t; else { const u = Math.min(t - T0, 0.5); ang = w0 * T0 + w0 * (u - (u * u) / (2 * 0.5)); }
            v1_turbine(ctx, t, x, y, ang + i, 3200 + i * 10, 0.95);
            sfx(ctx, '...', x + 10, y - 150, 60, v1_STOP[i], t, { color: '#FFFFFF', dur: 0.9, rot: 0 });
        });
        // wind lines blow until it goes calm
        const calm = span(t, tyynta - 0.3, tyynta + 0.2);
        for (let i = 0; i < 6; i++) {
            const r = rng(3260 + i), y = 200 + r() * 600, ph = (t * 0.9 + r()) % 1;
            const x = 500 + ph * 900; const pts = []; for (let k = 0; k < 7; k++) pts.push([x + k * 22, y + Math.sin(k * 0.8 + t * 8) * 8]);
            ctx.globalAlpha = (1 - calm) * Math.sin(ph * Math.PI) * 0.9; inkLine(ctx, pts, t, 3270 + i, { color: '#FFFFFF', width: 6, amp: 0.4 }); ctx.globalAlpha = 1;
        }
        // Sä grows taller next to the map
        const price = lerp(41.6, 45, ease.inOut(span(t, tyynta, 23.2)));
        const rise = ease.back(span(t, 21.2, 21.7));
        chartFloor(ctx, t, 1180, 1500, 900, { values: rise > 0.6 ? v1_HOURLY.slice(10, 17) : null, barW: 36, gap: 12, skip: [2, 3, 4], ticks: [[1330, '13:00']], seed: 3300 });
        if (rise > 0) drawSa(ctx, 1330, 900 + (1 - rise) * 700, 200, price * 11, t, {
            price, crown: true, face: t > tyynta ? 'smug' : 'happy', armsUp: beat.index(t) % 2 ? 0.9 : 0.2,
            bob: beat.pulse(t) * 10, squash: beat.down(t) * 0.3,
        });
        // Mä in a blanket, shivering
        drawMa(ctx, 1640, 990, 0.85, t, { eyes: 'wide', mouth: 'grit', shiver: 9, blush: 0, armL: [0.9, 2.2], armR: [0.9, 2.2] });
        box(ctx, 1574, 752, 132, 150, 40, t, 3310, { fill: '#7C5FA8' });
        for (let k = 0; k < 3; k++) inkLine(ctx, [[1582, 790 + k * 40], [1698, 790 + k * 40]], t, 3311 + k, { color: '#B79BE0', width: 6, amp: 0.8 });
        for (let i = 0; i < 2; i++) { const p = ((t * 1.2 + i * 0.5) % 1); ctx.globalAlpha = 1 - p; blob(ctx, 1600 - p * 60, 560 - p * 50, 12 + p * 12, 10 + p * 10, t, 3320 + i, { fill: '#FFFFFF', width: 3 }); ctx.globalAlpha = 1; }
        // snowfall
        for (let i = 0; i < 70; i++) { const r = rng(3400 + i), x = (r() * 2400 - 240 + t * 30 * (r() - 0.3)) , y = ((r() * 1200 + t * (90 + r() * 80)) % 1200) - 60; blob(ctx, x, y, 4 + r() * 4, 4 + r() * 4, t, 3500 + i, { fill: '#FFFFFF', stroke: null, amp: 0.3 }); }
        ctx.restore();
        sfx(ctx, 'BRRR!', 560, 230, 110, kolme + 1.05, t, { color: '#BFE3FF', rot: -0.1 });
    },
});

// ---------- V3: "Huomisen hinnat tuli vähän ennen kahta" (23.42–26.80) ----------
const v1_CH = { x0: 870, x1: 1690, base: 870, k: 11 };
const v1_slotX = (i) => v1_CH.x0 + (i + 0.5) * ((v1_CH.x1 - v1_CH.x0) / 24);
const v1_LAND = (() => { // each bar's landing time: four half-beat batches, the 13:00 bar (Sä) last on a beat
    const order = Array.from({ length: 24 }, (_, i) => i).filter((i) => i !== 13).sort((a, b) => hash(a + 70) - hash(b + 70));
    const batch = [24.83, 25.05, 25.27, 25.49];
    const land = []; order.forEach((i, k) => { land[i] = batch[k % 4] + (hash(i + 90) - 0.5) * 0.06; }); land[13] = 25.93;
    return land;
})();
scene({
    name: 'v1_kello', start: 23.42, end: 26.80,
    draw(ctx, t) {
        const tuli = word('tuli', 24.7).s;
        const pl = t >= tuli;
        const whip = ease.out(span(t, tuli, tuli + 0.32));
        const z = (pl ? lerp(1.35, 1.0, whip) * lerp(1, 1.07, span(t, tuli + 0.3, 26.8)) : lerp(1.3, 1.38, span(t, 23.42, tuli))) * (1 + 0.035 * v1_punch(t, [25.49, 25.93]));
        const px = pl ? lerp(480, lerp(960, 1080, span(t, tuli + 0.3, 26.8)), whip) : 480, py = pl ? lerp(470, 540, whip) : 470;
        ctx.drawImage(wash('v1-day-wall', '#F6E6CB', ['#F7D9A8', '#F2E6D0', '#EBD3B0', '#F8E9C8']), 0, 0);
        ctx.save();
        v1_look(ctx, z, px, py, shake(t, pl ? 10 * Math.exp(-(t - tuli) * 6) : 0, 3601), pl ? -0.04 * (1 - whip) : 0);
        for (let x = 60; x < W; x += 120) inkLine(ctx, [[x, 0], [x, 880]], t, 3600 + x, { color: '#EDD5B2', width: 10, amp: 0.6 });
        floorBand(ctx, t, 880, C.floor, C.floorDark, 3620);
        // the wall clock: 13:44 -> 13:45
        const cx = 400, cy = 400, R = 180;
        const ring = pl ? Math.exp(-(t - tuli) * 7) : 0;
        ctx.save(); ctx.translate(cx, cy); ctx.scale(1 + ring * 0.12, 1 - ring * 0.08); ctx.rotate(Math.sin((t - tuli) * 40) * ring * 0.08);
        blob(ctx, 0, 0, R + 16, R + 16, t, 3630, { fill: C.high });
        blob(ctx, 0, 0, R, R, t, 3631, { fill: '#FBF6EC' });
        for (let k = 0; k < 12; k++) { const a = (k / 12) * Math.PI * 2; inkLine(ctx, [[Math.cos(a) * (R - 12), Math.sin(a) * (R - 12)], [Math.cos(a) * (R - (k % 3 ? 26 : 40)), Math.sin(a) * (R - (k % 3 ? 26 : 40))]], t, 3632 + k, { width: k % 3 ? 4 : 7 }); }
        // a face that waits, then lights up
        for (const s of [-1, 1]) {
            if (pl) inkLine(ctx, [[s * 52 - 14, -92], [s * 52, -106], [s * 52 + 14, -92]], t, 3650 + s, { width: 6 });
            else blob(ctx, s * 52, -98, 8, 10, t, 3650 + s, { fill: INK, stroke: null });
        }
        if (pl) box(ctx, -26, 84, 52, 30, 14, t, 3653, { fill: '#7A2E2E', width: 4 }); else inkLine(ctx, [[-20, 98], [20, 98]], t, 3653, { width: 5 });
        const minute = pl ? lerp(44, 45, ease.back(span(t, tuli, tuli + 0.2))) : 44;
        const mA = -Math.PI / 2 + (minute / 60) * Math.PI * 2, hA = -Math.PI / 2 + ((1 + minute / 60) / 12) * Math.PI * 2;
        inkLine(ctx, [[0, 0], [Math.cos(hA) * 95, Math.sin(hA) * 95]], t, 3654, { width: 14 });
        inkLine(ctx, [[0, 0], [Math.cos(mA) * 150, Math.sin(mA) * 150]], t, 3655, { width: 9 });
        const ticks = beat.after(23.4, t), secA = -Math.PI / 2 + Math.min(ticks, 3) * (Math.PI * 2 / 3) + (pl ? 0 : 0);
        inkLine(ctx, [[0, 0], [Math.cos(secA) * 160, Math.sin(secA) * 160]], t, 3656, { color: C.high, width: 4 });
        blob(ctx, 0, 0, 12, 12, t, 3657, { fill: INK });
        ctx.restore();
        // digital readout under the clock
        box(ctx, cx - 110, 640, 220, 76, 12, t, 3660, { fill: '#1D2B24' });
        setFont(ctx, 54, { family: FONT.mono, weight: 700 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillStyle = pl ? '#7CF2B6' : '#3FA878'; ctx.fillText(pl ? '13:45' : '13:44', cx, 680);
        if (!pl) for (const b of BEATS.filter((x) => x > 23.4 && x < tuli)) sfx(ctx, 'TIK', cx + 210, cy - 150, 56, b, t, { color: '#FFFFFF', dur: 0.35, rot: 0.1 });
        // Mä waits, foot tapping, then jumps
        const jump = pl ? Math.sin(clamp((t - tuli) / 0.45) * Math.PI) * 70 : 0;
        drawMa(ctx, 720, 960, 1.0, t, pl ? {
            eyes: 'wide', mouth: 'open', look: 1, bob: jump + beat.pulse(t) * 8, armL: [-1.0, -0.4], armR: [-1.0, -0.4], blush: 1,
        } : {
            eyes: 'dot', mouth: 'flat', look: -1, tilt: -0.05, armL: [0.9, 2.2], armR: [0.9, 2.2], legR: -0.08 - beat.pulse(t, 9) * 0.35,
        });
        // tomorrow's 24 hourly bars rain down
        chartFloor(ctx, t, v1_CH.x0, v1_CH.x1, v1_CH.base, { ticks: [0, 6, 12, 18].map((hh) => [v1_CH.x0 + (hh / 24) * (v1_CH.x1 - v1_CH.x0), String(hh).padStart(2, '0')]), seed: 3700 });
        const bw = ((v1_CH.x1 - v1_CH.x0) / 24) * 0.72;
        for (let i = 0; i < 24; i++) {
            if (i === 13) continue;
            const l = v1_LAND[i], f0 = l - 0.3; if (t < f0) continue;
            const hgt = v1_HOURLY[i] * v1_CH.k;
            const fall = 1 - ease.in(span(t, f0, l));
            const after = t >= l ? Math.exp(-(t - l) * 9) : 0;
            const hop = t >= l + 0.2 && (beat.index(t) + i) % 2 ? beat.pulse(t, 8) * 16 : 0;
            const sq = 1 - after * 0.25;
            const top = v1_CH.base - hgt * sq - fall * (v1_CH.base + 60) - hop;
            box(ctx, v1_slotX(i) - bw / 2 * (2 - sq), top, bw * (2 - sq), hgt * sq, 4, t, 3710 + i, { fill: priceColor(v1_HOURLY[i]), width: 3, amp: 0.6 });
        }
        if (t >= v1_LAND[13] - 0.3) {
            const l = v1_LAND[13], fall = 1 - ease.in(span(t, l - 0.3, l));
            drawSa(ctx, v1_slotX(13), v1_CH.base - fall * (v1_CH.base + 80), 70, v1_HOURLY[13] * v1_CH.k, t, {
                price: v1_HOURLY[13], crown: true, face: t < l ? 'dots' : 'smug', legs: false,
                squash: t >= l ? Math.exp(-(t - l) * 8) : -0.2, armsUp: t >= l ? 1 - beat.pulse(t) * 0.5 : 1, tagScale: 1.05,
            });
        }
        ctx.restore();
        sfx(ctx, 'PLING!', 470, 170, 140, tuli, t, { color: C.gold, rot: -0.12 });
        sfx(ctx, 'TÖMS!', 1380, 260, 120, v1_LAND[13], t, { color: C.high, rot: 0.1 });
    },
});

// ---------- V4: "mä päivitän sivua, en sille mitään mahda" (26.80–30.40) ----------
const v1_HITS = (() => { // refresh hits: on beats, then half beats, then quarter beats
    const out = [];
    for (let i = 0; i < BEATS.length - 1; i++) {
        const b0 = BEATS[i], b1 = BEATS[i + 1];
        if (b0 < 26.7 || b0 >= 30.4) continue;
        const n = b0 < 28.1 ? 1 : b0 < 29.4 ? 2 : 4;
        for (let k = 0; k < n; k++) { const h = b0 + ((b1 - b0) * k) / n; if (h < 30.36) out.push(h); }
    }
    return out;
})();
function v1_page(ctx, t, idx, dx, seed) {
    ctx.save(); ctx.translate(dx, 0);
    ctx.fillStyle = '#FBF8F1'; ctx.fillRect(820, 228, 860, 600);
    setFont(ctx, 26, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.fillText('snt/kWh', 850, 270);
    const vals = v1_Q.slice(idx - 6, idx + 7);
    chartFloor(ctx, t, 862, 1640, 750, { values: vals, barW: 46, gap: 14, skip: [5, 6, 7], ticks: [[1245, v1_qTime(idx)]], seed, alpha: 0.4 });
    drawSa(ctx, 1245, 750, 120, 40 + v1_Q[idx] * 9, t, {
        price: v1_Q[idx], face: idx % 3 === 0 ? 'happy' : 'smug', legs: false, tagScale: 1.15,
        armsUp: idx % 2 ? 1 : 0.2, bob: beat.pulse(t) * 6,
    });
    ctx.restore();
}
scene({
    name: 'v1_f5', start: 26.80, end: 30.40,
    draw(ctx, t) {
        const en = word('en', 28.4).s;
        let n = 0; while (n < v1_HITS.length && v1_HITS[n] <= t) n++;
        const last = n > 0 ? v1_HITS[n - 1] : 26.4, next = n < v1_HITS.length ? v1_HITS[n] : 30.6;
        const dt = t - last, interval = next - last;
        const speed = span(t, 29.4, 30.4);
        const z = lerp(1.0, 1.14, ease.in(span(t, 28.2, 30.4))) * (1 + 0.02 * Math.exp(-dt * 12));
        v1_nightRoom(ctx, t, 3800);
        ctx.save();
        v1_look(ctx, z, lerp(960, 1080, speed), 540, shake(t, speed * 10, 3801));
        nightWindow(ctx, t, 110, 120, 260, 230, 3810, { snow: 6 });
        // browser window (generic)
        const bx = 800, by = 150, bw = 890, bh = 690;
        box(ctx, bx, by, bw, bh, 22, t, 3820, { fill: '#F7F3EA' });
        box(ctx, bx, by, bw, 76, 22, t, 3821, { fill: '#DCD3C2' });
        for (let k = 0; k < 3; k++) blob(ctx, bx + 30 + k * 26, by + 38, 8, 8, t, 3822 + k, { fill: ['#E5332A', '#F2B42C', '#2BB37F'][k], width: 2 });
        box(ctx, bx + 190, by + 20, 640, 38, 19, t, 3826, { fill: '#FFFFFF', width: 3 });
        // refresh arrow, spins on every hit
        const ra = n * Math.PI * 2 + ease.out(clamp(dt / 0.2)) * Math.PI * 2;
        ctx.save(); ctx.translate(bx + 150, by + 39); ctx.rotate(ra);
        ctx.beginPath(); ctx.arc(0, 0, 15, 0.4, Math.PI * 1.8); ctx.lineWidth = 5; ctx.strokeStyle = INK; ctx.stroke();
        shape(ctx, [[15, -4], [26, 8], [6, 8]], t, 3827, { fill: INK, stroke: null, amp: 0.3 });
        ctx.restore();
        // pages: the new one slides in, the old one slides out
        const idx = 51 + n;
        const sd = Math.min(0.2, interval * 0.8);
        const p = ease.out(clamp(dt / sd));
        ctx.save(); ctx.beginPath(); ctx.rect(bx + 6, by + 78, bw - 12, bh - 84); ctx.clip();
        if (p < 1 && n > 0) v1_page(ctx, t, idx - 1, -p * bw, 3830);
        v1_page(ctx, t, idx, (1 - p) * bw, 3830);
        if (speed > 0) for (let i = 0; i < 24; i++) { // blur streaks
            const r = rng(3900 + i + n * 31), y = by + 100 + r() * (bh - 120);
            ctx.globalAlpha = Math.min(1, speed * 1.1); inkLine(ctx, [[bx + r() * 300, y], [bx + 400 + r() * 500, y]], t, 3910 + i, { color: '#FFFFFF', width: 6 + r() * 8, amp: 0 }); ctx.globalAlpha = 1;
        }
        ctx.restore();
        // the F5 key on a little stand
        const press = Math.exp(-dt * 16);
        box(ctx, 480, 880, 330, 260, 10, t, 3840, { fill: '#7A4E32' });
        box(ctx, 506, 818, 190, 66, 14, t, 3841, { fill: '#8C939E' });
        box(ctx, 516, 790 + press * 22, 170, 66, 14, t, 3842, { fill: '#F4F1EA' });
        setFont(ctx, 44, { family: FONT.mono, weight: 700 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillText('F5', 601, 824 + press * 22);
        // Mä hammers it
        const ph = clamp(dt / interval);
        const up = Math.sin(Math.PI * ph);
        const love = t >= en;
        drawMa(ctx, 400, 1010, 1.15, t, {
            eyes: love ? 'star' : 'wide', mouth: love ? 'open' : 'grit', blush: love ? 1 : 0.2, look: 1,
            armR: [lerp(0.55, -1.25, up), lerp(0.25, -0.5, up)], armL: [1.1, 0.3], lean: 0.05 - up * 0.04, bob: press * 10, tilt: 0.06,
        });
        if (love) for (let i = 0; i < 6; i++) {
            const s0 = en + i * 0.3; if (t < s0) continue;
            const q = span(t, s0, s0 + 1.1); if (q >= 1) continue;
            ctx.globalAlpha = 1 - q; heart(ctx, 330 + (i % 3) * 70 + Math.sin(q * 6 + i) * 18, 520 - q * 260, 20 + (i % 2) * 8, t, 3850 + i); ctx.globalAlpha = 1;
        }
        ctx.restore();
        // KLIK on the hits (the fast ones stay small)
        v1_HITS.forEach((h, i) => sfx(ctx, 'KLIK!', 720 + (i % 2 ? 40 : -30), 720 - (i % 3) * 40, i < 3 ? 90 : i < 9 ? 76 : 60, h, t, { color: i % 2 ? C.gold : '#FFFFFF', rot: i % 2 ? 0.14 : -0.12, dur: i < 9 ? 0.4 : 0.2 }));
        flash(ctx, span(t, 30.2, 30.4) * 0.35);
    },
});
