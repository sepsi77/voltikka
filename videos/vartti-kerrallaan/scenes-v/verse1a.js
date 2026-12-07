// Vertical verse 1a, 16.56–30.40 s (the story is in scenes/verse1a.js). Four shots, one per line,
// composed for the tall frame (SAFE_V: key action y 420–1460, x < 940 below y 950):
//   vv1_kayra     Mä's lit face peeks over her laptop; the spike bursts out of the screen and towers over her.
//   vv1_pakkanen  a tall Finland frosts over from the north, a tall thermometer drops to −30, the
//                 turbines stop one by one, and Sä rises from the floor behind the map.
//   vv1_kello     the wall clock 13:44 -> 13:45 "PLING!"; tomorrow's 24 bars rain from the top of the frame.
//   vv1_f5        a tall browser window over Mä and the F5 key; each refresh drops a new page in from the top.
// Reuses the 16:9 section helpers (v1_look, v1_laptop, v1_turbine, v1_FI, v1_HOURLY, v1_LAND, v1_HITS,
// v1_qTime) and shared props (nightWindow, floorBand, heart, punch). Seeds 13000–13999.

const vv1_GLOW = (ctx, x, y, r0, r1, col) => { // a light source in screen space
    ctx.save(); ctx.globalCompositeOperation = 'screen';
    const g = ctx.createRadialGradient(x, y, r0, x, y, r1);
    g.addColorStop(0, col); g.addColorStop(1, 'rgba(0,0,0,0)');
    ctx.fillStyle = g; ctx.fillRect(0, 0, W, H); ctx.restore();
};
function vv1_nightRoom(ctx, t, seed) {
    ctx.drawImage(wash('vv1-night-room', '#1D2747', ['#28365E', '#30295A', '#1A2A4A', '#3A4878']), 0, 0);
}

// ---------- V1: "Mä nään sun käyrässä piikin taas" (16.56–19.47) ----------
// Stack: Mä's face (lit blue by the screen) above the laptop screen. On "piikin" the spike bursts out of
// the screen as Sä and towers over her up to the top of the frame; the camera pulls back to show it.
const VV1_SCR = { x: 70, y: 980, w: 620, h: 310 };
vscene({
    name: 'vv1_kayra', start: 16.56, end: 19.47,
    draw(ctx, t) {
        const piikin = word('piikin', 18.4).s;
        const popped = t >= piikin;
        const pop = ease.back(span(t, piikin, piikin + 0.32));
        const back = ease.out(span(t, piikin, piikin + 0.55));
        // close two-shot of her lit face and the screen, drifting down onto the line; pull back on the spike
        const zPre = lerp(1.28, 1.42, ease.inOut(span(t, 16.56, piikin)));
        const z = lerp(zPre, 1.0, back) * (1 + 0.035 * punch(t, [18.81, 19.25]));
        const px = lerp(lerp(600, 520, ease.inOut(span(t, 17.4, piikin))), 540, back);
        const py = lerp(lerp(980, 1080, ease.inOut(span(t, 17.4, piikin))), 960, back) + Math.sin(t * 1.3) * 6;
        const sh = shake(t, popped ? 18 * Math.exp(-(t - piikin) * 5) : 0, 13001);
        vv1_nightRoom(ctx, t, 13000);
        ctx.save();
        v1_look(ctx, z, px, py, sh);
        for (let x = 40; x < W; x += 140) inkLine(ctx, [[x, -200], [x, 1340]], t, 13002 + x, { color: '#253258', width: 12, amp: 0.6 });
        nightWindow(ctx, t, 60, 470, 270, 290, 13010, { snow: 10 });
        const { x: sx, y: sy, w: sw, h: sh2 } = VV1_SCR;
        // Mä at the desk beside the laptop, big, eyes on the screen
        const tp = beat.pulse(t, 10);
        drawMa(ctx, 810, 1430, 1.5, t, popped ? {
            eyes: 'wide', mouth: 'o', blush: 1, shiver: 6, bob: beat.pulse(t) * 10, tilt: -0.12, look: -1,
            armL: [-1.0, -0.5], armR: [-0.9, -0.6],
        } : {
            eyes: 'dot', mouth: 'flat', look: -1, tilt: -0.08, blush: 0.3, bob: tp * 4,
            armL: [0.75 - tp * 0.25, 0.6], armR: [1.3, 0.3 + tp * 0.2],
        });
        // desk
        box(ctx, -60, 1335, W + 120, 700, 8, t, 13020, { fill: '#7A4E32' });
        box(ctx, -80, 1320, W + 160, 40, 10, t, 13021, { fill: '#9A6440' });
        box(ctx, 930, 1236, 70, 86, 16, t, 13022, { fill: '#F2B42C' }); // a mug
        inkLine(ctx, [[1000, 1258], [1024, 1268], [1020, 1298], [1000, 1304]], t, 13023, { width: 6 });
        for (let i = 0; i < 2; i++) { const q = ((t * 0.7 + i * 0.5) % 1); ctx.globalAlpha = (1 - q) * 0.7; inkLine(ctx, [[950 + i * 22, 1220 - q * 90], [960 + i * 22, 1195 - q * 90], [948 + i * 22, 1170 - q * 90]], t, 13024 + i, { color: '#DDE3EA', width: 5 }); ctx.globalAlpha = 1; }
        // the laptop and its price line
        const pts = seriesPoints(v1_Q, sx + 26, sy + 46, sw - 52, sh2 - 76, { min: 0, max: 45 });
        const upTo = popped ? lerp(56 / 96, 1, span(t, piikin, piikin + 0.8)) : (56 / 96) * span(t, 16.62, piikin);
        v1_laptop(ctx, t, sx, sy, sw, sh2, 13030, () => {
            ctx.fillStyle = '#0E1A31'; ctx.fillRect(sx, sy, sw, sh2);
            ctx.fillStyle = '#1B2B4C'; ctx.fillRect(sx, sy, sw, 30);
            for (let k = 0; k < 3; k++) { ctx.fillStyle = ['#E5332A', '#F2B42C', '#2BB37F'][k]; ctx.beginPath(); ctx.arc(sx + 20 + k * 20, sy + 15, 6, 0, 7); ctx.fill(); }
            ctx.strokeStyle = '#22345A'; ctx.lineWidth = 2;
            for (const v of [10, 20, 30, 40]) { const yy = sy + 46 + (sh2 - 76) * (1 - v / 45); ctx.beginPath(); ctx.moveTo(sx + 20, yy); ctx.lineTo(sx + sw - 20, yy); ctx.stroke(); }
            glowLine(ctx, pts, { color: P.fox, width: 6, glow: 24, upTo });
            if (!popped && upTo > 0.05) { const n = Math.min(pts.length - 1, Math.floor(upTo * 96)); blob(ctx, pts[n][0], pts[n][1], 8, 8, t, 13040, { fill: '#FFE9D8', stroke: null, amp: 0.3 }); }
            if (popped) { ctx.globalAlpha = 0.6 * (1 - span(t, piikin, piikin + 0.6)); ctx.fillStyle = '#FFFFFF'; ctx.fillRect(sx, sy, sw, sh2); ctx.globalAlpha = 1; }
        });
        // Sä bursts out of the screen as the spike and towers up the frame
        if (popped) {
            const peak = pts[55];
            const base = sy + sh2 - 12;
            const w = lerp(18, 170, clamp(pop, 0, 1.2)), h = lerp(base - peak[1], 690, pop);
            const bi = beat.index(t);
            for (let i = 0; i < 12; i++) { // glass shards fly up and out
                const r = rng(13050 + i), a = -Math.PI * (0.12 + r() * 0.76), p = ease.out(span(t, piikin, piikin + 0.8));
                if (p >= 1) continue;
                ctx.globalAlpha = 1 - p;
                starShape(ctx, peak[0] + Math.cos(a) * p * (220 + r() * 240), peak[1] + Math.sin(a) * p * (300 + r() * 260) + p * p * 160, 15 + r() * 10, t, 13060 + i, '#CFE8FF');
                ctx.globalAlpha = 1;
            }
            drawSa(ctx, peak[0], base, w, h, t, {
                price: 41.6, face: t < piikin + 0.25 ? 'dots' : 'smug', crown: t > piikin + 0.2, legs: false,
                squash: t > piikin + 0.32 ? beat.pulse(t) * 0.22 : 0, armsUp: bi % 2 ? 1 : 0.3, bob: beat.pulse(t) * 12, tagScale: 1.2,
            });
            // hearts and cold sweat at once
            for (let i = 0; i < 6; i++) {
                const s0 = piikin + 0.15 + i * 0.17; if (t < s0) continue;
                const p = span(t, s0, s0 + 1.0); if (p >= 1) continue;
                ctx.globalAlpha = 1 - p;
                if (i % 2 === 0) heart(ctx, 800 + (i - 2) * 50 + Math.sin(p * 6 + i) * 20, 760 - p * 240, 28, t, 13070 + i);
                else blob(ctx, 880 + i * 10, 860 + p * 130, 10, 15, t, 13080 + i, { fill: '#9FD3F5', width: 3 });
                ctx.globalAlpha = 1;
            }
        }
        // typing clicks
        if (!popped) for (const b of [17.02, 17.46, 17.9]) sfx(ctx, 'tik', 520 + (b * 10 % 3) * 40, 1250 - (b * 7 % 2) * 30, 56, b, t, { color: '#BFE3FF', dur: 0.35 });
        ctx.restore();
        // the screen lights the room (and Mä's face)
        vv1_GLOW(ctx, 470, popped ? 760 : 940, 60, 1000, popped ? 'rgba(255,120,90,0.36)' : 'rgba(110,170,255,0.34)');
        sfx(ctx, 'PIIK!', 250, 760, 160, piikin, t, { color: C.high, rot: -0.14, dur: 0.8 });
        flash(ctx, (1 - span(t, 16.56, 16.8)) * 0.85);
    },
});

// ---------- V2: "pakkasta kolmekymmentä ja tyyntä koko maas" (19.47–23.42) ----------
// Finland is tall: it fills the frame next to a tall thermometer. Frost sweeps the map from Lapland
// down to the south coast while the camera follows the mercury down; then wide, the turbines stop,
// and Sä rises from the floor behind the map until its crown towers over Karelia.
const VV1_MAP = { x: 560, y: 1430, kx: 50, ky: 88 };
const vv1_proj = ([lon, lat]) => [VV1_MAP.x + (lon - 26) * VV1_MAP.kx, VV1_MAP.y - (lat - 59.8) * VV1_MAP.ky];
const VV1_TH = { x: 150, top: 470, y0: 520, y30: 960, bulb: 1030 }; // y0 = 0 °C, y30 = −30 °C
vscene({
    name: 'vv1_pakkanen', start: 19.47, end: 23.42,
    draw(ctx, t) {
        const kolme = word('kolmekymmentä', 20.1).s, tyynta = word('tyyntä', 21.5).s;
        const T = lerp(-2, -30, ease.inOut(span(t, kolme, kolme + 1.05)));
        const thY = (v) => lerp(VV1_TH.y0, VV1_TH.y30, -v / 30);
        // camera: close on the thermometer, following the mercury down, then wide, then a slow push to Sä
        const wide = ease.inOut(span(t, 21.15, 21.75));
        const follow = thY(T);
        const z = lerp(1.5, 1.0, wide) * lerp(1, 1.07, ease.inOut(span(t, 21.75, 23.42))) * (1 + 0.035 * punch(t, [20.13, 21.92, 23.27]));
        const px = lerp(400, lerp(540, 600, span(t, 21.75, 23.42)), wide), py = lerp(follow + 120, lerp(960, 930, span(t, 21.75, 23.42)), wide);
        ctx.drawImage(wash('vv1-frost-sky', '#BFD6EA', ['#A9C8E6', '#D8E6F2', '#9DB8D8', '#E2ECF5']), 0, 0);
        ctx.save();
        v1_look(ctx, z, px, py);
        // snowy ground
        box(ctx, -300, 1400, W + 600, 800, 0, t, 13100, { fill: '#EEF4FA' });
        for (let k = 0; k < 4; k++) inkLine(ctx, [[-100, 1470 + k * 70], [W + 100, 1460 + k * 70]], t, 13101 + k, { color: '#D2E0EE', width: 4, amp: 1 });
        // Sä rises from the floor behind the map (drawn first, so the map covers its body)
        const price = lerp(41.6, 45, ease.inOut(span(t, tyynta, 23.2)));
        const rise = ease.back(span(t, 21.2, 21.75));
        const saX = 880, saBase = 1405;
        chartFloor(ctx, t, 790, 990, saBase, { values: rise > 0.6 ? [v1_HOURLY[12], 0, v1_HOURLY[14]] : null, barW: 50, gap: 70, skip: [1], seed: 13300 });
        if (rise > 0) drawSa(ctx, saX, saBase + (1 - rise) * 1000, 190, price * 18, t, {
            price, crown: true, face: t > tyynta ? 'smug' : 'happy', armsUp: beat.index(t) % 2 ? 0.9 : 0.2,
            bob: beat.pulse(t) * 12, squash: beat.down(t) * 0.3, tagScale: 1.15, legs: false,
        });
        // Finland frosting over from the north
        const poly = v1_FI.map(vv1_proj);
        const top = Math.min(...poly.map((p) => p[1])), bot = Math.max(...poly.map((p) => p[1]));
        shape(ctx, poly, t, 13130, { fill: '#6FAE6A', amp: 1.2 });
        ctx.save(); smoothClosed(ctx, jitter(poly, t, 13130, 1.2)); ctx.clip();
        for (let i = 0; i < 12; i++) { const r = rng(13140 + i); blob(ctx, 380 + r() * 360, 1000 + r() * 380, 20 + r() * 18, 12 + r() * 10, t, 13141 + i, { fill: '#3B7FC4', width: 3 }); }
        const front = lerp(top - 40, bot + 80, ease.inOut(span(t, 19.55, kolme + 1.1)));
        const fr = []; for (let x = 200; x <= 900; x += 30) fr.push([x, front + Math.sin(x * 0.06 + 1) * 22]);
        fr.push([900, top - 200], [200, top - 200]);
        ctx.globalAlpha = 0.9; shape(ctx, fr, t, 13150, { fill: '#EAF5FC', stroke: null, amp: 2 }); ctx.globalAlpha = 1;
        for (let i = 0; i < 26; i++) { const r = rng(13160 + i), cx = 300 + r() * 520, cy = top + r() * (bot - top); if (cy < front - 10) starShape(ctx, cx, cy, 9 + r() * 7, t, 13170 + i, '#FFFFFF'); }
        ctx.restore();
        shape(ctx, poly, t, 13130, { fill: null, amp: 1.2, width: 6 });
        // wind turbines stop one by one
        v1_TURB.forEach((ll, i) => {
            const [x, y] = vv1_proj(ll);
            const T0 = v1_STOP[i] - 0.5, w0 = 9 + i;
            let ang;
            if (t < T0) ang = w0 * t; else { const u = Math.min(t - T0, 0.5); ang = w0 * T0 + w0 * (u - (u * u) / (2 * 0.5)); }
            v1_turbine(ctx, t, x, y, ang + i, 13200 + i * 10, 1.15);
            sfx(ctx, '...', x + 10, y - 185, 96, v1_STOP[i], t, { color: '#9FC6E8', dur: 0.9, rot: 0 });
        });
        // the thermometer, tall at the left
        const { x: tx } = VV1_TH;
        const liq = T < -12 ? '#3B7FC4' : C.high;
        box(ctx, tx - 36, VV1_TH.top, 72, VV1_TH.bulb - VV1_TH.top, 36, t, 13110, { fill: '#FFFFFF' });
        box(ctx, tx - 15, thY(T), 30, VV1_TH.bulb - thY(T), 13, t, 13111, { fill: liq, stroke: null });
        blob(ctx, tx, VV1_TH.bulb, 58, 58, t, 13112, { fill: liq });
        setFont(ctx, 34, { family: FONT.sans, weight: 900 }); ctx.textAlign = 'left'; ctx.textBaseline = 'middle'; ctx.fillStyle = INK;
        for (const v of [0, -10, -20, -30]) { inkLine(ctx, [[tx + 12, thY(v)], [tx + 36, thY(v)]], t, 13120 - v, { width: 4 }); ctx.fillText(String(v).replace('-', '−'), tx + 48, thY(v)); }
        // Mä in a blanket under the thermometer, shivering
        drawMa(ctx, 170, 1455, 0.86, t, { eyes: 'wide', mouth: 'grit', shiver: 9, blush: 0, armL: [0.9, 2.2], armR: [0.9, 2.2] });
        box(ctx, 112, 1215, 116, 140, 40, t, 13310, { fill: '#7C5FA8' });
        for (let k = 0; k < 3; k++) inkLine(ctx, [[120, 1250 + k * 36], [220, 1250 + k * 36]], t, 13311 + k, { color: '#B79BE0', width: 6, amp: 0.8 });
        for (let i = 0; i < 2; i++) { const p = ((t * 1.2 + i * 0.5) % 1); ctx.globalAlpha = 1 - p; blob(ctx, 230 + p * 50, 1110 - p * 50, 11 + p * 11, 9 + p * 9, t, 13320 + i, { fill: '#FFFFFF', width: 3 }); ctx.globalAlpha = 1; }
        // wind lines blow until it goes calm
        const calm = span(t, tyynta - 0.3, tyynta + 0.2);
        for (let i = 0; i < 8; i++) {
            const r = rng(13260 + i), y = 520 + r() * 800, ph = (t * 0.9 + r()) % 1;
            const x = -60 + ph * 1100; const pts = []; for (let k = 0; k < 7; k++) pts.push([x + k * 22, y + Math.sin(k * 0.8 + t * 8) * 8]);
            ctx.globalAlpha = (1 - calm) * Math.sin(ph * Math.PI) * 0.9; inkLine(ctx, pts, t, 13270 + i, { color: '#FFFFFF', width: 6, amp: 0.4 }); ctx.globalAlpha = 1;
        }
        // snowfall over the whole tall frame
        for (let i = 0; i < 90; i++) { const r = rng(13400 + i), x = r() * 1300 - 110 + t * 30 * (r() - 0.3), y = ((r() * 2100 + t * (90 + r() * 80)) % 2100) - 90; blob(ctx, x, y, 4 + r() * 4, 4 + r() * 4, t, 13500 + i, { fill: '#FFFFFF', stroke: null, amp: 0.3 }); }
        ctx.restore();
        sfx(ctx, 'BRRR!', 620, 640, 130, kolme + 1.05, t, { color: '#BFE3FF', rot: -0.1 });
    },
});

// ---------- V3: "Huomisen hinnat tuli vähän ennen kahta" (23.42–26.80) ----------
// The clock and its readout high on the wall, Mä waiting at the bottom. On "tuli" the camera whips
// back and tomorrow's 24 hourly bars rain from the top of the frame onto a chart floor near the bottom.
const VV1_CH = { x0: 70, x1: 920, base: 1330, k: 11 };
const vv1_slotX = (i) => VV1_CH.x0 + (i + 0.5) * ((VV1_CH.x1 - VV1_CH.x0) / 24);
vscene({
    name: 'vv1_kello', start: 23.42, end: 26.80,
    draw(ctx, t) {
        const tuli = word('tuli', 24.7).s;
        const pl = t >= tuli;
        const whip = ease.out(span(t, tuli, tuli + 0.32));
        // waiting: a slow tilt from the clock down to Mä; PLING: whip back to the whole wall
        const wait = ease.inOut(span(t, 23.42, tuli));
        const z = (pl ? lerp(1.22, 1.0, whip) * lerp(1, 1.06, span(t, tuli + 0.3, 26.8)) : lerp(1.3, 1.16, wait)) * (1 + 0.035 * punch(t, [25.49, 25.93]));
        const px = pl ? lerp(470, lerp(540, 560, span(t, tuli + 0.3, 26.8)), whip) : lerp(520, 470, wait);
        const py = pl ? lerp(900, lerp(950, 990, span(t, tuli + 0.3, 26.8)), whip) : lerp(720, 900, wait);
        ctx.drawImage(wash('vv1-day-wall', '#F6E6CB', ['#F7D9A8', '#F2E6D0', '#EBD3B0', '#F8E9C8']), 0, 0);
        ctx.save();
        v1_look(ctx, z, px, py, shake(t, pl ? 12 * Math.exp(-(t - tuli) * 6) : 0, 13601), pl ? -0.05 * (1 - whip) : 0);
        for (let x = 60; x < W; x += 120) inkLine(ctx, [[x, -300], [x, 1400]], t, 13600 + x, { color: '#EDD5B2', width: 10, amp: 0.6 });
        floorBand(ctx, t, 1390, C.floor, C.floorDark, 13620);
        // the wall clock: 13:44 -> 13:45
        const cx = 650, cy = 610, R = 160;
        const ring = pl ? Math.exp(-(t - tuli) * 7) : 0;
        ctx.save(); ctx.translate(cx, cy); ctx.scale(1 + ring * 0.12, 1 - ring * 0.08); ctx.rotate(Math.sin((t - tuli) * 40) * ring * 0.08);
        blob(ctx, 0, 0, R + 16, R + 16, t, 13630, { fill: C.high });
        blob(ctx, 0, 0, R, R, t, 13631, { fill: '#FBF6EC' });
        for (let k = 0; k < 12; k++) { const a = (k / 12) * Math.PI * 2; inkLine(ctx, [[Math.cos(a) * (R - 12), Math.sin(a) * (R - 12)], [Math.cos(a) * (R - (k % 3 ? 24 : 36)), Math.sin(a) * (R - (k % 3 ? 24 : 36))]], t, 13632 + k, { width: k % 3 ? 4 : 7 }); }
        for (const s of [-1, 1]) {
            if (pl) inkLine(ctx, [[s * 46 - 13, -82], [s * 46, -95], [s * 46 + 13, -82]], t, 13650 + s, { width: 6 });
            else blob(ctx, s * 46, -88, 8, 10, t, 13650 + s, { fill: INK, stroke: null });
        }
        if (pl) box(ctx, -24, 74, 48, 28, 13, t, 13653, { fill: '#7A2E2E', width: 4 }); else inkLine(ctx, [[-18, 88], [18, 88]], t, 13653, { width: 5 });
        const minute = pl ? lerp(44, 45, ease.back(span(t, tuli, tuli + 0.2))) : 44;
        const mA = -Math.PI / 2 + (minute / 60) * Math.PI * 2, hA = -Math.PI / 2 + ((1 + minute / 60) / 12) * Math.PI * 2;
        inkLine(ctx, [[0, 0], [Math.cos(hA) * 84, Math.sin(hA) * 84]], t, 13654, { width: 13 });
        inkLine(ctx, [[0, 0], [Math.cos(mA) * 134, Math.sin(mA) * 134]], t, 13655, { width: 9 });
        const ticks = beat.after(23.4, t), secA = -Math.PI / 2 + Math.min(ticks, 3) * (Math.PI * 2 / 3);
        inkLine(ctx, [[0, 0], [Math.cos(secA) * 142, Math.sin(secA) * 142]], t, 13656, { color: C.high, width: 4 });
        blob(ctx, 0, 0, 11, 11, t, 13657, { fill: INK });
        ctx.restore();
        // digital readout, left of the clock
        box(ctx, 110, 568, 250, 84, 12, t, 13660, { fill: '#1D2B24' });
        setFont(ctx, 60, { family: FONT.mono, weight: 700 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillStyle = pl ? '#7CF2B6' : '#3FA878'; ctx.fillText(pl ? '13:45' : '13:44', 235, 612);
        // the chart floor and tomorrow's bars raining from the top of the frame
        chartFloor(ctx, t, VV1_CH.x0, VV1_CH.x1, VV1_CH.base, { ticks: [0, 6, 12, 18].map((hh) => [VV1_CH.x0 + (hh / 24) * (VV1_CH.x1 - VV1_CH.x0), String(hh).padStart(2, '0')]), seed: 13700 });
        const bw = ((VV1_CH.x1 - VV1_CH.x0) / 24) * 0.74;
        // tomorrow's empty slots, waiting (dashed), until each bar lands
        ctx.save(); ctx.setLineDash([8, 8]);
        for (let i = 0; i < 24; i++) {
            if (t >= v1_LAND[i]) continue;
            const hh = 40 + 110 * Math.abs(Math.sin(t * 3 + i * 0.7)) * (1 - span(t, tuli, tuli + 0.2));
            box(ctx, vv1_slotX(i) - bw / 2, VV1_CH.base - hh, bw, hh, 4, t, 13760 + i, { fill: null, stroke: '#9C8A70', width: 4, amp: 0.4 });
        }
        ctx.restore();
        const sky = VV1_CH.base + 900; // the bars start well above the frame
        for (let i = 0; i < 24; i++) {
            if (i === 13) continue;
            const l = v1_LAND[i], f0 = l - 0.34; if (t < f0) continue;
            const hgt = v1_HOURLY[i] * VV1_CH.k;
            const fall = 1 - ease.in(span(t, f0, l));
            const after = t >= l ? Math.exp(-(t - l) * 9) : 0;
            const hop = t >= l + 0.2 && (beat.index(t) + i) % 2 ? beat.pulse(t, 8) * 22 : 0;
            const sq = 1 - after * 0.25;
            const top = VV1_CH.base - hgt * sq - fall * sky - hop;
            box(ctx, vv1_slotX(i) - bw / 2 * (2 - sq), top, bw * (2 - sq), hgt * sq, 4, t, 13710 + i, { fill: priceColor(v1_HOURLY[i]), width: 3, amp: 0.6 });
        }
        if (t >= v1_LAND[13] - 0.34) {
            const l = v1_LAND[13], fall = 1 - ease.in(span(t, l - 0.34, l));
            drawSa(ctx, vv1_slotX(13), VV1_CH.base - fall * sky, 74, v1_HOURLY[13] * VV1_CH.k, t, {
                price: v1_HOURLY[13], crown: true, face: t < l ? 'dots' : 'smug', legs: false,
                squash: t >= l ? Math.exp(-(t - l) * 8) : -0.2, armsUp: t >= l ? 1 - beat.pulse(t) * 0.5 : 1, tagScale: 1.1,
            });
        }
        // Mä waits at the bottom, foot tapping; on PLING she jumps
        const jump = pl ? Math.sin(clamp((t - tuli) / 0.45) * Math.PI) * 90 : 0;
        drawMa(ctx, 200, 1430, 1.2, t, pl ? {
            eyes: 'wide', mouth: 'open', look: 1, bob: jump + beat.pulse(t) * 10, armL: [-1.0, -0.4], armR: [-1.0, -0.4], blush: 1,
        } : {
            eyes: 'dot', mouth: 'flat', look: 1, tilt: 0.06, armL: [0.9, 2.2], armR: [0.9, 2.2], legR: -0.08 - beat.pulse(t, 9) * 0.35, bob: beat.pulse(t, 9) * 6,
        });
        if (!pl) for (const b of BEATS.filter((x) => x > 23.4 && x < tuli)) sfx(ctx, 'TIK', cx + 150, cy - 150, 62, b, t, { color: '#FFFFFF', dur: 0.35, rot: 0.1 });
        ctx.restore();
        sfx(ctx, 'PLING!', 640, 530, 150, tuli, t, { color: C.gold, rot: -0.12 });
        sfx(ctx, 'TÖMS!', 760, 1010, 120, v1_LAND[13], t, { color: C.high, rot: 0.1 });
    },
});

// ---------- V4: "mä päivitän sivua, en sille mitään mahda" (26.80–30.40) ----------
// A tall browser window fills the top of the frame; Mä and the F5 key below. Each refresh drops a new
// page in from the top (the old one falls out of the bottom); faster and faster to a blur.
const VV1_BR = { x: 50, y: 440, w: 980, h: 690 };
function vv1_page(ctx, t, idx, dy, seed) {
    const { x: bx, y: by, w: bw, h: bh } = VV1_BR;
    ctx.save(); ctx.translate(0, dy);
    ctx.fillStyle = '#FBF8F1'; ctx.fillRect(bx + 6, by + 78, bw - 12, bh - 84);
    setFont(ctx, 28, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.fillText('snt/kWh', bx + 34, by + 122);
    const vals = v1_Q.slice(idx - 6, idx + 7);
    chartFloor(ctx, t, bx + 68, bx + bw - 40, by + bh - 90, { values: vals, barW: 54, gap: 14, skip: [5, 6, 7], ticks: [[540, v1_qTime(idx)]], seed, alpha: 0.4 });
    drawSa(ctx, 540, by + bh - 90, 140, 40 + v1_Q[idx] * 9.5, t, {
        price: v1_Q[idx], face: idx % 3 === 0 ? 'happy' : 'smug', legs: false, tagScale: 1.2,
        armsUp: idx % 2 ? 1 : 0.2, bob: beat.pulse(t) * 6,
    });
    ctx.restore();
}
vscene({
    name: 'vv1_f5', start: 26.80, end: 30.40,
    draw(ctx, t) {
        const en = word('en', 28.4).s;
        let n = 0; while (n < v1_HITS.length && v1_HITS[n] <= t) n++;
        const last = n > 0 ? v1_HITS[n - 1] : 26.4, next = n < v1_HITS.length ? v1_HITS[n] : 30.6;
        const dt = t - last, interval = next - last;
        const speed = span(t, 29.4, 30.4);
        const z = lerp(1.0, 1.16, ease.in(span(t, 28.2, 30.4))) * (1 + 0.025 * Math.exp(-dt * 12));
        vv1_nightRoom(ctx, t, 13800);
        ctx.save();
        v1_look(ctx, z, lerp(540, 540, speed), lerp(980, 840, ease.in(span(t, 28.2, 30.4))), shake(t, speed * 12, 13801));
        for (let x = 40; x < W; x += 140) inkLine(ctx, [[x, -200], [x, 1360]], t, 13802 + x, { color: '#253258', width: 12, amp: 0.6 });
        floorBand(ctx, t, 1420, '#3B3F5E', '#2A2D47', 13805);
        // the browser window (generic)
        const { x: bx, y: by, w: bw, h: bh } = VV1_BR;
        box(ctx, bx, by, bw, bh, 22, t, 13820, { fill: '#F7F3EA' });
        box(ctx, bx, by, bw, 76, 22, t, 13821, { fill: '#DCD3C2' });
        for (let k = 0; k < 3; k++) blob(ctx, bx + 32 + k * 28, by + 38, 9, 9, t, 13822 + k, { fill: ['#E5332A', '#F2B42C', '#2BB37F'][k], width: 2 });
        box(ctx, bx + 200, by + 19, 730, 40, 20, t, 13826, { fill: '#FFFFFF', width: 3 });
        // refresh arrow, spins on every hit
        const ra = n * Math.PI * 2 + ease.out(clamp(dt / 0.2)) * Math.PI * 2;
        ctx.save(); ctx.translate(bx + 158, by + 39); ctx.rotate(ra);
        ctx.beginPath(); ctx.arc(0, 0, 16, 0.4, Math.PI * 1.8); ctx.lineWidth = 5; ctx.strokeStyle = INK; ctx.stroke();
        shape(ctx, [[16, -4], [27, 8], [7, 8]], t, 13827, { fill: INK, stroke: null, amp: 0.3 });
        ctx.restore();
        // pages: the new one drops in from the top, the old one falls out of the bottom
        const idx = 51 + n;
        const sd = Math.min(0.2, interval * 0.8);
        const p = ease.out(clamp(dt / sd));
        const ch = bh - 84;
        ctx.save(); ctx.beginPath(); ctx.rect(bx + 6, by + 78, bw - 12, ch); ctx.clip();
        if (p < 1 && n > 0) vv1_page(ctx, t, idx - 1, p * ch, 13830);
        vv1_page(ctx, t, idx, -(1 - p) * ch, 13830);
        if (speed > 0) for (let i = 0; i < 26; i++) { // vertical blur streaks
            const r = rng(13900 + i + n * 31), x = bx + 30 + r() * (bw - 60);
            ctx.globalAlpha = Math.min(1, speed * 1.1); inkLine(ctx, [[x, by + 80 + r() * 200], [x, by + 300 + r() * 380]], t, 13910 + i, { color: '#FFFFFF', width: 6 + r() * 8, amp: 0 }); ctx.globalAlpha = 1;
        }
        ctx.restore();
        box(ctx, bx, by, bw, bh, 22, t, 13820, { fill: null });
        // the F5 key on a little stand, right of Mä
        const press = Math.exp(-dt * 16);
        box(ctx, 440, 1290, 250, 260, 10, t, 13840, { fill: '#7A4E32' });
        box(ctx, 460, 1232, 210, 66, 14, t, 13841, { fill: '#8C939E' });
        box(ctx, 470, 1200 + press * 24, 190, 70, 14, t, 13842, { fill: '#F4F1EA' });
        setFont(ctx, 50, { family: FONT.mono, weight: 700 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillText('F5', 565, 1236 + press * 24);
        // Mä hammers it
        const ph = clamp(dt / interval);
        const up = Math.sin(Math.PI * ph);
        const love = t >= en;
        drawMa(ctx, 300, 1470, 1.3, t, {
            eyes: love ? 'star' : 'wide', mouth: love ? 'open' : 'grit', blush: love ? 1 : 0.2, look: 1,
            armR: [lerp(0.55, -1.25, up), lerp(0.25, -0.5, up)], armL: [1.1, 0.3], lean: 0.05 - up * 0.04, bob: press * 12, tilt: 0.06,
        });
        if (love) for (let i = 0; i < 6; i++) {
            const s0 = en + i * 0.3; if (t < s0) continue;
            const q = span(t, s0, s0 + 1.1); if (q >= 1) continue;
            ctx.globalAlpha = 1 - q; heart(ctx, 220 + (i % 3) * 70 + Math.sin(q * 6 + i) * 18, 960 - q * 280, 24 + (i % 2) * 8, t, 13850 + i); ctx.globalAlpha = 1;
        }
        ctx.restore();
        // the screen light
        vv1_GLOW(ctx, 540, 760, 80, 900, 'rgba(150,190,255,0.18)');
        // KLIK on the hits (the fast ones stay small)
        v1_HITS.forEach((h, i) => sfx(ctx, 'KLIK!', 790 + (i % 2 ? 30 : -10), 1220 - (i % 3) * 60, i < 3 ? 100 : i < 9 ? 84 : 66, h, t, { color: i % 2 ? C.gold : '#FFFFFF', rot: i % 2 ? 0.14 : -0.12, dur: i < 9 ? 0.4 : 0.2 }));
        flash(ctx, span(t, 30.2, 30.4) * 0.35);
    },
});
