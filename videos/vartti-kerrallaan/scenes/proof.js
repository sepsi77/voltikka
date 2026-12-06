// Proof segment 30.8–51.1 s: floor heating off -> wool socks -> "sä päätät" -> Olkiluoto -> chorus -> laundry at 3 am.

// ---------- shared props ----------
const punch = (t, times, k = 6) => times.reduce((a, s) => a + (t >= s ? Math.exp(-(t - s) * k) : 0), 0);

function floorBand(ctx, t, y0, color = C.floor, dark = C.floorDark, seed = 500) {
    box(ctx, -40, y0, W + 80, H - y0 + 40, 0, t, seed, { fill: color });
    for (let i = 1; i < 5; i++) {
        const y = y0 + ((H - y0) * i) / 5;
        inkLine(ctx, [[-20, y], [W + 20, y]], t, seed + i, { color: dark, width: 3, amp: 1 });
        for (let k = 0; k < 6; k++) { const x = ((k * 397 + i * 211) % W); inkLine(ctx, [[x, y], [x, y - (H - y0) / 5]], t, seed + i * 10 + k, { color: dark, width: 3, amp: 0.8 }); }
    }
}
function nightWindow(ctx, t, x, y, w, h, seed, { moon = true, snow = 0 } = {}) {
    box(ctx, x - 14, y - 14, w + 28, h + 28, 6, t, seed, { fill: '#E9DCC4' });
    box(ctx, x, y, w, h, 4, t, seed + 1, { fill: '#26335A' });
    ctx.save(); ctx.beginPath(); ctx.rect(x, y, w, h); ctx.clip();
    if (moon) blob(ctx, x + w * 0.72, y + h * 0.28, 34, 34, t, seed + 2, { fill: '#F7EBC0', width: 3 });
    const r = rng(seed);
    for (let i = 0; i < 18; i++) { const sx = x + r() * w, sy = y + r() * h * 0.6; ctx.fillStyle = '#F7EBC0'; ctx.globalAlpha = 0.5 + 0.5 * Math.sin(t * 3 + i); ctx.fillRect(sx, sy, 3, 3); }
    ctx.globalAlpha = 1;
    for (let i = 0; i < snow; i++) { const sx = x + ((r() * w + t * 40 * (0.5 + r())) % w), sy = y + ((r() * h + t * 90 * (0.6 + r())) % h); blob(ctx, sx, sy, 4, 4, t, seed + 40 + i, { fill: '#fff', stroke: null, amp: 0.3 }); }
    ctx.restore();
    inkLine(ctx, [[x + w / 2, y], [x + w / 2, y + h]], t, seed + 3, { width: 10, color: '#E9DCC4' });
    inkLine(ctx, [[x, y + h / 2], [x + w, y + h / 2]], t, seed + 4, { width: 10, color: '#E9DCC4' });
    box(ctx, x, y, w, h, 4, t, seed + 5, { fill: null });
}
function drawSock(ctx, x, y, rot, s, t, seed) {
    ctx.save(); ctx.translate(x, y); ctx.rotate(rot); ctx.scale(s, s);
    box(ctx, -26, -90, 52, 96, 18, t, seed, { fill: C.sock });
    blob(ctx, 22, 2, 46, 26, t, seed + 1, { fill: C.sock });
    for (const yy of [-70, -48]) inkLine(ctx, [[-22, yy], [22, yy]], t, seed + 2 + yy, { color: C.sockRed, width: 8, amp: 0.6 });
    for (let k = -1; k <= 1; k++) starShape(ctx, k * 15, -24, 7, t, seed + 5 + k, C.sockGreen);
    blob(ctx, 50, 6, 14, 14, t, seed + 9, { fill: C.sockRed, width: 3 });
    ctx.restore();
}
function curtains(ctx, t) {
    for (const side of [-1, 1]) {
        const x0 = side < 0 ? -30 : W - 300, x1 = side < 0 ? 300 : W + 30;
        const pts = side < 0 ? [[x0, -20], [x1, -20], [x1 - 40, 300], [x1 - 110, 700], [x1 - 60, H + 20], [x0, H + 20]]
            : [[x0, -20], [x1, -20], [x1, H + 20], [x0 + 60, H + 20], [x0 + 110, 700], [x0 + 40, 300]];
        shape(ctx, pts, t, 600 + side, { fill: C.curtain, amp: 1 });
        for (let k = 1; k < 4; k++) { const fx = side < 0 ? x0 + k * 70 : x1 - k * 70; inkLine(ctx, [[fx, 0], [fx + side * 20, 500], [fx, H]], t, 610 + k * side, { color: '#9E2220', width: 6, amp: 1 }); }
        blob(ctx, side < 0 ? 250 : W - 250, 520, 26, 16, t, 620 + side, { fill: C.gold });
    }
    // valance
    const pts = [[-20, -20], [W + 20, -20], [W + 20, 70]];
    for (let x = W; x >= 0; x -= 120) pts.push([x, 100], [x - 60, 70]);
    pts.push([-20, 70]);
    shape(ctx, pts, t, 630, { fill: C.curtain, amp: 1 });
}

// ---------- S1: floor heating off, wool socks on (30.80–34.10) ----------
meterKey(30.8, 38); meterKey(37.7, 38);
scene({
    name: 'lattia', start: 30.4, end: 34.10,
    draw(ctx, t) {
        const pois = word('pois', 32).s, sukat = word('villasukat', 32.6).s, jalkaan = word('jalkaan', 33.5).s;
        const z = 1 + 0.05 * punch(t, [pois, jalkaan]);
        camera(ctx, { zoom: z * lerp(1.0, 1.06, span(t, 30.4, 34.1)) });
        ctx.drawImage(wash('room-warm', '#F3E2C7', ['#F7D9A8', '#EBC9A0', '#F2E6D0', '#E8C2A0']), 0, 0);
        for (let x = 60; x < W; x += 120) inkLine(ctx, [[x, 0], [x, 790]], t, 700 + x, { color: '#E6CFAE', width: 10, amp: 0.6 });
        nightWindow(ctx, t, 1320, 170, 360, 330, 710, { snow: t > pois ? 14 : 4 });
        floorBand(ctx, t, 790);
        // thermostat
        const tx = 520, ty = 430;
        box(ctx, tx - 60, ty - 80, 120, 160, 18, t, 720, { fill: '#FBF6EC' });
        const heat = 1 - span(t, pois, pois + 0.35);
        blob(ctx, tx, ty - 10, 40, 40, t, 721, { fill: heat > 0.5 ? '#F7B267' : '#BFD8EE' });
        const da = lerp(-2.4, 0.9, 1 - heat);
        inkLine(ctx, [[tx, ty - 10], [tx + Math.cos(da) * 30, ty - 10 + Math.sin(da) * 30]], t, 722, { width: 6 });
        blob(ctx, tx, ty + 50, 8, 8, t, 723, { fill: heat > 0.5 ? C.high : '#8C99A6', width: 3 });
        // heat squiggles from the floor
        if (heat > 0.01) for (let i = 0; i < 9; i++) {
            const x = 140 + i * 200, ph = (t * 0.9 + i * 0.37) % 1;
            const pts = []; for (let k = 0; k <= 8; k++) pts.push([x + Math.sin(k * 0.9 + t * 6 + i) * 14, 840 - ph * 220 - k * 16]);
            ctx.globalAlpha = heat * (1 - ph) * 0.9; inkLine(ctx, pts, t, 730 + i, { color: '#F08A3C', width: 7, amp: 0.5 }); ctx.globalAlpha = 1;
        }
        // Mä
        const cold = span(t, pois + 0.1, pois + 0.3) * (1 - span(t, jalkaan, jalkaan + 0.2));
        const happy = t >= jalkaan;
        const bob = happy ? beat.pulse(t) * 14 : 0;
        const pose = t < pois + 0.15
            ? { armL: [-0.3, 0.15], armR: [1.35, 0.2], mouth: 'flat', look: -1, tilt: -0.05 }
            : happy ? { armL: [-0.9, -0.6], armR: [-0.9, -0.6], mouth: 'open', eyes: 'closed', bob, blush: 1 }
                : { armL: [0.9, 2.2], armR: [0.9, 2.2], mouth: 'grit', eyes: 'wide', shiver: 10 * cold + 4, blush: 0 };
        drawMa(ctx, 1000, 960, 1.18, t, { ...pose, socks: happy });
        if (cold > 0.2 && !happy) for (let i = 0; i < 3; i++) { const p = ((t * 1.3 + i * 0.33) % 1); ctx.globalAlpha = 1 - p; blob(ctx, 1080 + i * 30, 500 - p * 60, 10 + p * 10, 8 + p * 8, t, 740 + i, { fill: '#DCEBFA', width: 3 }); ctx.globalAlpha = 1; }
        // flying socks
        if (t >= sukat && t < jalkaan + 0.05) {
            for (const [k, side] of [[0, -1], [1, 1]]) {
                const p = ease.inOut(span(t, sukat + k * 0.12, jalkaan));
                const x = lerp(1750 + k * 80, 1000 + side * 34, p), y = lerp(-120, 900, p) - Math.sin(p * Math.PI) * 260;
                drawSock(ctx, x, y, (1 - p) * 6 + k, 1.4 - p * 0.5, t, 750 + k * 20);
            }
        }
        sfx(ctx, 'NAKS!', tx + 40, ty - 150, 110, pois, t, { color: C.gold });
        sfx(ctx, 'BRRR', 1300, 640, 90, pois + 0.35, t, { color: '#BFD8EE', rot: 0.1, dur: 0.6 });
        sfx(ctx, 'HOP!', 1260, 760, 120, jalkaan, t, { color: C.low, rot: -0.15 });
    },
});

// ---------- S2: "sä päätät, milloin mä syön ja milloin meen saunaan" (34.10–37.76) ----------
scene({
    name: 'paattaa', start: 34.10, end: 37.76,
    draw(ctx, t) {
        const sa = word('sä', 34.1).s, paatat = word('päätät', 34.45).s, syon = word('syön', 35.3).s;
        const milloin2 = word('milloin', 36.0).s, saunaan = word('saunaan', 36.9).s;
        camera(ctx, { zoom: 1 + 0.05 * punch(t, [sa + 0.22, syon, saunaan]) });
        ctx.drawImage(wash('boss-violet', '#CDBDEB', ['#B7A3E0', '#E3C7E8', '#A9C2EA', '#D9B8F0']), 0, 0);
        floorBand(ctx, t, 800, '#7C5FA8', '#5E4486', 520);
        // sauna door at the right
        const dx = 1440, dy = 380, dw = 250, dh = 430;
        box(ctx, dx - 14, dy - 14, dw + 28, dh + 28, 6, t, 800, { fill: '#8A5A32' });
        const open = span(t, saunaan + 0.1, saunaan + 0.35);
        box(ctx, dx, dy, dw, dh, 4, t, 801, { fill: '#3A2418' });
        if (open < 1) {
            ctx.save(); ctx.translate(dx, dy); ctx.scale(1 - open * 0.85, 1);
            box(ctx, 0, 0, dw, dh, 4, t, 802, { fill: '#C68A4C' });
            box(ctx, dw * 0.28, 60, dw * 0.44, 110, 8, t, 803, { fill: '#F7D49A' });
            ctx.restore();
        }
        if (open > 0) for (let i = 0; i < 7; i++) { const p = ((t - saunaan) * 0.9 + i * 0.14) % 1; ctx.globalAlpha = (1 - p) * open; blob(ctx, dx + 40 + i * 30 - p * 160, dy + 140 - p * 260, 50 + p * 60, 40 + p * 50, t, 810 + i, { fill: '#F4F1EA', width: 3 }); ctx.globalAlpha = 1; }
        // Sä: the boss, a tall price bar with a crown; drops in, then dips (sauna time)
        const drop = ease.out(span(t, sa, sa + 0.22));
        const land = t >= sa + 0.22 ? Math.exp(-(t - sa - 0.22) * 9) : 0;
        const dip = ease.back(span(t, milloin2, milloin2 + 0.35));
        const h = lerp(520, 250, dip);
        chartFloor(ctx, t, 330, 870, 880, { values: Q.slice(60, 71), skip: [3, 4, 5, 6, 7], ticks: [[350, '15:00'], [850, '17:30']] });
        if (t >= sa) drawSa(ctx, 600, 880 - (1 - drop) * 1000, 190, h, t, {
            price: lerp(38, 3, dip), face: dip > 0.5 ? 'happy' : 'smug', crown: true,
            squash: land, armsUp: t >= paatat ? 1 - 0.3 * beat.pulse(t) : 0, bob: beat.pulse(t) * 8,
        });
        // Mä: attentive -> eats -> towel and runs to the sauna
        const run = ease.in(span(t, saunaan, saunaan + 0.75));
        const eating = t >= syon && t < saunaan;
        const chew = eating && beat.phase(t) < 0.5;
        drawMa(ctx, lerp(1150, 1580, run), 940, 1.08, t, {
            towel: t >= saunaan, lean: run * 0.35,
            eyes: t < syon ? 'wide' : t >= saunaan ? 'closed' : 'dot', mouth: eating ? (chew ? 'open' : 'smile') : t >= saunaan ? 'open' : 'flat',
            armL: eating ? [-1.0, -1.2] : t >= saunaan ? [-1.2, 0] : [1.3, 0.1], armR: eating ? [0.9, 0.4] : t >= saunaan ? [-1.2, 0] : [1.3, 0.1],
            bob: t >= saunaan ? Math.abs(Math.sin(t * 22)) * 20 : 0,
            hold: eating ? (c, [l, r]) => {
                box(c, r[0] - 70, r[1] - 8, 140, 20, 10, t, 820, { fill: '#FFFFFF' });
                blob(c, r[0], r[1] - 22, 46, 18, t, 821, { fill: '#E3A55A' }); // a karjalanpiirakka
                inkLine(c, [[l[0], l[1]], [l[0] + 40, l[1] - 50]], t, 822, { width: 6, color: '#9AA4AE' });
            } : null,
        });
        sfx(ctx, 'NAM!', 1420, 420, 110, syon, t, { color: C.gold, rot: 0.12 });
        sfx(ctx, 'PLING!', 600, 300, 100, milloin2, t, { color: C.low });
        sfx(ctx, 'SIH!', 1560, 300, 120, saunaan + 0.2, t, { color: '#FFFFFF', rot: -0.1 });
    },
});

// ---------- S3: "Olkiluoto kolme, älä laukea nyt" + nyt nyt nyt (37.76–43.33) ----------
meterKey(40.2, 46); meterKey(41.5, 58);
scene({
    name: 'olkiluoto', start: 37.76, end: 43.33,
    meterWobble: (t) => (t > 41.4 ? 6 : 0),
    draw(ctx, t) {
        const ala = word('älä', 40.3).s;
        const nyts = BEATS.filter((b) => b >= 41.5 && b < 43.2);
        const p = punch(t, nyts, 7);
        const sh = shake(t, p * 14);
        const push = ease.inOut(span(t, 37.76, 41.4));
        camera(ctx, { zoom: lerp(1.0, 1.16, push) * (1 + 0.04 * p), x: lerp(0, -120, push) + sh.x, y: lerp(0, 80, push) + sh.y });
        ctx.drawImage(wash('night-coast', '#1E2A4A', ['#2B3A66', '#3A2F5E', '#1A2540', '#33507A']), 0, 0);
        const r = rng(901);
        for (let i = 0; i < 90; i++) { const x = r() * W, y = r() * 560; ctx.globalAlpha = 0.4 + 0.6 * Math.abs(Math.sin(t * 2 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, 3, 3); }
        ctx.globalAlpha = 1;
        // sea
        box(ctx, -40, 760, W + 80, 400, 0, t, 902, { fill: '#2B5F8C' });
        for (let k = 0; k < 4; k++) { const pts = []; for (let x = -20; x <= W + 20; x += 40) pts.push([x, 800 + k * 60 + Math.sin(x * 0.02 + t * 3 + k) * 6]); inkLine(ctx, pts, t, 903 + k, { color: '#4C82B3', width: 4, amp: 0.4 }); }
        // island + plant (OL3: a reactor dome next to a turbine hall)
        blob(ctx, 1220, 790, 520, 70, t, 910, { fill: '#6B7480' });
        const shk = shake(t, p * 8, 5);
        ctx.save(); ctx.translate(shk.x, shk.y);
        box(ctx, 1260, 560, 420, 210, 8, t, 911, { fill: '#D6DCE3' });
        for (let k = 0; k < 6; k++) box(ctx, 1290 + k * 64, 610, 36, 50, 4, t, 912 + k, { fill: '#F7D49A', width: 3 });
        box(ctx, 960, 470, 280, 300, 12, t, 920, { fill: '#F2F4F7' });
        blob(ctx, 1100, 470, 140, 70, t, 921, { fill: '#F2F4F7' });
        box(ctx, 962, 466, 276, 30, 0, t, 922, { fill: '#F2F4F7', stroke: null });
        inkLine(ctx, [[1520, 560], [1520, 380]], t, 923, { width: 26 }); inkLine(ctx, [[1520, 560], [1520, 384]], t, 924, { color: '#D6DCE3', width: 16, amp: 0 });
        // warning lamp
        const lamp = p > 0.3;
        blob(ctx, 1100, 392, 22, 22, t, 925, { fill: lamp ? C.high : '#7A3030', width: 4 });
        if (lamp) { ctx.globalAlpha = 0.35 * p; blob(ctx, 1100, 392, 80, 80, t, 926, { fill: C.high, stroke: null }); ctx.globalAlpha = 1; }
        // the plant's face: nervous -> gritted teeth on "älä laukea"
        const strain = t >= ala;
        for (const s of [-1, 1]) {
            blob(ctx, 1100 + s * 50, 590, 20, 24, t, 930 + s, { fill: '#fff', width: 4 });
            blob(ctx, 1100 + s * 50 + (strain ? 0 : -6), 594, 8, 10, t, 932 + s, { fill: INK, stroke: null });
            inkLine(ctx, [[1100 + s * 72, 552 - (strain ? s * 8 : 0)], [1100 + s * 28, 560 + (strain ? s * 8 : 0)]], t, 934 + s, { width: 5 });
        }
        if (strain) { box(ctx, 1060, 650, 80, 30, 8, t, 936, { fill: '#fff', width: 4 }); inkLine(ctx, [[1062, 665], [1138, 665]], t, 937, { width: 3 }); for (const xx of [1080, 1100, 1120]) inkLine(ctx, [[xx, 652], [xx, 678]], t, 938 + xx, { width: 3 }); }
        else inkLine(ctx, [[1076, 664], [1090, 656], [1104, 664], [1118, 656], [1130, 664]], t, 936, { width: 5 });
        for (let i = 0; i < 2; i++) { const q = ((t * 0.8 + i * 0.5) % 1); blob(ctx, 1210 + i * 18, 540 + q * 80, 9, 13, t, 940 + i, { fill: '#9FD3F5', width: 3 }); }
        ctx.restore();
        // Mä praying on the shore (foreground) with a worried Sä
        drawSa(ctx, 690, 1000, 130, lerp(260, 420, span(t, 38, 42)), t, { price: meterValue(t), tagScale: 0.85, face: 'worried', sweat: true, bob: beat.pulse(t) * 6 + p * 10 });
        drawMa(ctx, 420, 1150, 1.35, t, { armL: [2.2, -2.3], armR: [2.2, -2.3], eyes: 'closed', mouth: t >= ala ? 'o' : 'wavy', tilt: 0.08, shiver: p * 6 });
        blob(ctx, 300, 1080, 420, 120, t, 950, { fill: '#4E5763' });
        // "NYT!" on each beat of the ad-lib
        nyts.forEach((b, i) => sfx(ctx, 'NYT!', [620, 1560, 760, 1420][i % 4], [260, 230, 520, 480][i % 4], 120 + i * 18, b, t, { color: i % 2 ? C.gold : C.high, rot: i % 2 ? 0.14 : -0.14, dur: 0.42 }));
        flash(ctx, span(t, 43.15, 43.33) * 0.9);
    },
});

// ---------- S4: chorus stage "Mä elän vartin kerrallaan" (43.33–46.69) ----------
meterKey(43.6, 12); meterKey(46.4, 12);
const Q = SONG.quarterDay.prices;
scene({
    name: 'kertosae1', start: 43.33, end: 46.69,
    draw(ctx, t) {
        const vartin = word('vartin', 44.2).s;
        const downs = DOWNBEATS.filter((d) => d >= 43.3 && d < 46.7);
        camera(ctx, { zoom: 1 + 0.035 * punch(t, downs, 5) });
        ctx.drawImage(wash('stage-sunburst', '#F6C38A', ['#F9A86B', '#F7D36B', '#F08FA0', '#FBE3A8'], { rays: 18, blur: 30 }), 0, 0);
        // the quarter clock: one quarter lights up per beat
        const cx = 960, cy = 400, R = 250;
        blob(ctx, cx, cy, R + 18, R + 18, t, 1000, { fill: '#FBF3E2' });
        const nb = beat.after(43.33, t);
        const cols = [C.low, C.mid, C.high, '#8E6BD6'];
        for (let k = 0; k < 4; k++) {
            if (k >= Math.min(4, nb)) continue;
            ctx.beginPath(); ctx.moveTo(cx, cy); ctx.arc(cx, cy, R, -Math.PI / 2 + k * Math.PI / 2, -Math.PI / 2 + (k + 1) * Math.PI / 2); ctx.closePath();
            ctx.fillStyle = cols[(k + Math.floor(nb / 4)) % 4]; ctx.globalAlpha = 0.85; ctx.fill(); ctx.globalAlpha = 1;
        }
        blob(ctx, cx, cy, R, R, t, 1001, { fill: null, width: 7 });
        for (let k = 0; k < 4; k++) inkLine(ctx, [[cx, cy], [cx + Math.cos(-Math.PI / 2 + k * Math.PI / 2) * R, cy + Math.sin(-Math.PI / 2 + k * Math.PI / 2) * R]], t, 1002 + k, { width: 5 });
        const handA = -Math.PI / 2 + (nb + ease.back(beat.phase(t) < 0.25 ? beat.phase(t) * 4 : 1) - 1) * Math.PI / 2;
        inkLine(ctx, [[cx, cy], [cx + Math.cos(handA) * R * 0.85, cy + Math.sin(handA) * R * 0.85]], t, 1010, { width: 14 });
        blob(ctx, cx, cy, 20, 20, t, 1011, { fill: INK });
        floorBand(ctx, t, 790, '#B8794A', '#8E5A34', 1020);
        // Sä: one bar, then four quarter bars with party hats (the real 06:00–07:00 quarters of 2.11.2026)
        const split = ease.back(span(t, vartin, vartin + 0.3));
        const qx = (k) => 470 + k * 175;
        if (t >= vartin) chartFloor(ctx, t, qx(0) - 60, qx(3) + 60, 880, { ticks: [0, 1, 2, 3].map((k) => [qx(k), `06:${String(k * 15).padStart(2, '0')}`]) });
        if (t < vartin) drawSa(ctx, 760, 880, 170, 320, t, { price: 10.6, face: 'happy', bob: beat.pulse(t) * 24, squash: beat.pulse(t) * 0.6 });
        else for (let k = 0; k < 4; k++) {
            const v = Q[24 + k]; // 06:00–07:00, the morning ramp
            const x = lerp(760, 470 + k * 175, split);
            const hop = (beat.index(t) + k) % 2 === 0 ? beat.pulse(t, 6) * 50 : 0;
            const hgt = 100 + v * 9;
            drawSa(ctx, x, 880, 110, hgt, t, { price: v, tagScale: 0.75, face: k % 2 ? 'happy' : 'star', bob: hop, squash: hop / 120, armsUp: hop > 10 ? 1 : 0.3 });
        }
        // Mä dances
        const bi = beat.index(t);
        drawMa(ctx, 1380, 930, 1.1, t, { bob: beat.pulse(t) * 26, eyes: 'closed', mouth: 'open', armL: bi % 2 ? [-1.1, -0.4] : [0.2, -1.4], armR: bi % 2 ? [0.2, -1.4] : [-1.1, -0.4], lean: bi % 2 ? 0.06 : -0.06, blush: 1 });
        sfx(ctx, 'POKS!', 760, 380, 120, vartin, t, { color: C.high });
        curtains(ctx, t);
    },
});

// ---------- S5: "pyykit pyörii kolmelta, kun muut nukkuu vaan" (46.69–51.10) ----------
meterKey(47.2, 3.0); meterKey(51.1, 3.0); // 03:00 on 2.11.2026 was 3,0–3,4 c
scene({
    name: 'pyykit', start: 46.69, end: 51.10,
    draw(ctx, t) {
        const kolmelta = word('kolmelta', 47.8).s, muut = word('muut', 48.7).s, nukkuu = word('nukkuu', 49.1).s;
        camera(ctx, { zoom: 1 + 0.04 * punch(t, [46.69, kolmelta]) });
        ctx.drawImage(wash('night-room', '#2E3A63', ['#3A4A7A', '#26335A', '#45406E']), 0, 0);
        floorBand(ctx, t, 860, '#3B3F5E', '#2A2D47', 1100);
        // washing machine
        const mx = 360, my = 380, mw = 470, mh = 500;
        box(ctx, mx, my, mw, mh, 26, t, 1110, { fill: '#F4F6F8' });
        box(ctx, mx + 24, my + 20, mw - 48, 70, 12, t, 1111, { fill: '#DDE3EA' });
        box(ctx, mx + 250, my + 32, 170, 46, 8, t, 1112, { fill: '#1D2B24' });
        setFont(ctx, 38, { family: FONT.mono, weight: 700 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillStyle = t >= kolmelta ? (Math.floor(t * 2) % 2 ? '#7CF2B6' : '#3FA878') : '#3FA878'; ctx.fillText('03:00', mx + 335, my + 57);
        const pcx = mx + mw / 2, pcy = my + 300, pr = 150;
        blob(ctx, pcx, pcy, pr + 26, pr + 26, t, 1113, { fill: '#C9D1DA', width: 6 });
        blob(ctx, pcx, pcy, pr, pr, t, 1114, { fill: '#2D6E9E' });
        ctx.save(); ctx.beginPath(); ctx.arc(pcx, pcy, pr - 4, 0, Math.PI * 2); ctx.clip();
        const spin = (t - 46.69) * 7 + beat.pulse(t) * 0.6;
        for (let k = 0; k < 5; k++) { const a = spin + k * 1.26, rr = 60 + (k % 2) * 40; drawSock(ctx, pcx + Math.cos(a) * rr, pcy + Math.sin(a) * rr, a * 2, 0.55, t, 1120 + k * 7); }
        for (let k = 0; k < 10; k++) { const a = spin * 1.4 + k, rr = 30 + (k * 13) % 110; blob(ctx, pcx + Math.cos(a) * rr, pcy + Math.sin(a) * rr, 7, 7, t, 1160 + k, { fill: '#BFE3FF', width: 2 }); }
        ctx.restore();
        // tiny green quarter bars dance on the machine (low price at night)
        for (let k = 0; k < 4; k++) { const v = Q[12 + k]; const hop = (beat.index(t) + k) % 2 ? beat.pulse(t, 6) * 30 : 0; drawSa(ctx, mx + 70 + k * 110, my - 4, 70, 70 + v * 10, t, { color: C.low, face: 'happy', bob: hop, legs: false, armsUp: hop > 5 ? 1 : 0 }); }
        // Mä, proud, with an alarm clock
        drawMa(ctx, 1010, 980, 1.08, t, {
            eyes: t >= nukkuu ? 'closed' : 'dot', mouth: t >= nukkuu ? 'o' : 'smile', bob: beat.pulse(t) * 12,
            armL: [-1.1, -0.2], armR: [0.4, -1.5],
            hold: (c, [l]) => { blob(c, l[0], l[1] - 34, 36, 36, t, 1170, { fill: C.high }); blob(c, l[0], l[1] - 34, 26, 26, t, 1171, { fill: '#fff', width: 3 }); inkLine(c, [[l[0], l[1] - 34], [l[0], l[1] - 54]], t, 1172, { width: 3 }); inkLine(c, [[l[0], l[1] - 34], [l[0] + 12, l[1] - 34]], t, 1173, { width: 3 }); },
        });
        // the neighbours: lights go out one by one on the beat, then Zs
        const off = BEATS.filter((b) => b >= muut - 0.05 && b <= t).length;
        for (let k = 0; k < 6; k++) {
            const wx = 1290 + (k % 2) * 240, wy = 160 + Math.floor(k / 2) * 230;
            const dark = k < off;
            box(ctx, wx, wy, 200, 170, 8, t, 1180 + k, { fill: dark ? '#1B2340' : '#F7D49A' });
            blob(ctx, wx + 100, wy + 120, 40, 34, t, 1190 + k, { fill: dark ? '#56628A' : '#E8B98F', width: 4 });
            if (dark) { inkLine(ctx, [[wx + 84, wy + 116], [wx + 96, wy + 118]], t, 1200 + k, { width: 3 }); inkLine(ctx, [[wx + 106, wy + 118], [wx + 118, wy + 116]], t, 1210 + k, { width: 3 }); }
            if (dark) { const zp = ((t - muut) * 1.2 + k * 0.3) % 1; setFont(ctx, 34 + zp * 20, { weight: 800 }); ctx.globalAlpha = 1 - zp; ctx.fillStyle = '#C9D3E3'; ctx.fillText('z', wx + 150 + zp * 20, wy + 70 - zp * 50); ctx.globalAlpha = 1; }
        }
        // SURR on each bar
        DOWNBEATS.filter((d) => d >= 46.6 && d < 51).forEach((d, i) => sfx(ctx, 'SURR', 600 + (i % 2) * 60, 300, 90, d, t, { color: '#BFE3FF', rot: i % 2 ? 0.1 : -0.1, dur: 0.6 }));
    },
});
