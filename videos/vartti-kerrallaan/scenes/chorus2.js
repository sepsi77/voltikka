// Chorus 2, 91.28–117.00 s: red-alarm stage -> EV charging while Finland sleeps -> the record:
// 5.1.2024 at 19:00, 235 snt (189,6 snt VAT 0 + 24 % VAT), the meter cracks, then darkness and a
// candle -> "kWh ≠ kW" chalkboard -> dance break -> stage hook, flash out.
// Seeds 4000–4999 (shared stage) and 5000–5999. Every top-level name starts with c2_.

meterKey(92.0, 12); meterKey(94.6, 12); meterKey(95.6, 1); meterKey(101.85, 1); meterKey(102.5, 235);
meterKey(105.0, 235); meterKey(106.0, 10); meterKey(109.6, 10); meterKey(112.3, 12); meterKey(116.9, 12);

const c2_QV = [82, 83, 84, 85].map((i) => Q[i]); // 20:30–21:15 on 2.11.2026: 15,0 / 10,5 / 14,3 / 11,2 snt
const c2_QL = ['20:30', '20:45', '21:00', '21:15'];
const c2_REC = SONG.record.prices.map((v) => v * 1.24); // 5.1.2024 hourly, with the 24 % VAT of that time
const c2_beatsIn = (a, b) => BEATS.filter((x) => x >= a && x < b);
const c2_downsIn = (a, b) => DOWNBEATS.filter((x) => x >= a && x < b);

// ---------- the chorus stage with alarm beacons ----------
function c2_stage(ctx, t, { alarm = 1, gold = 0 } = {}) {
    ctx.drawImage(wash('c2-stage-red', '#EFA48C', ['#E5332A', '#F2B42C', '#F08FA0', '#C8302F'], { rays: 18, blur: 30 }), 0, 0);
    if (gold > 0) { ctx.save(); ctx.globalAlpha = gold; ctx.drawImage(wash('stage-sunburst', '#F6C38A', ['#F9A86B', '#F7D36B', '#F08FA0', '#FBE3A8'], { rays: 18, blur: 30 }), 0, 0); ctx.restore(); }
    // red alarm wash pulses on the beat
    ctx.save(); ctx.globalAlpha = alarm * (0.08 + 0.18 * beat.pulse(t, 5)); ctx.fillStyle = C.high; ctx.fillRect(0, 0, W, H); ctx.restore();
    floorBand(ctx, t, 790, '#B8794A', '#8E5A34', 4000);
    // two rotating beacons hanging from the valance, sweeping red beams
    for (const [bx, dir, sd] of [[520, 1, 4010], [1400, -1, 4020]]) {
        const a = t * 4.2 * dir + (dir < 0 ? 1.4 : 0);
        ctx.save(); ctx.globalAlpha = alarm * 0.28;
        for (const off of [0, Math.PI]) {
            const aa = Math.PI / 2 + Math.sin(a + off) * 1.1;
            ctx.beginPath(); ctx.moveTo(bx, 150);
            ctx.lineTo(bx + Math.cos(aa - 0.16) * 1400, 150 + Math.sin(aa - 0.16) * 1400);
            ctx.lineTo(bx + Math.cos(aa + 0.16) * 1400, 150 + Math.sin(aa + 0.16) * 1400);
            ctx.closePath(); ctx.fillStyle = gold > 0.5 ? C.gold : '#FF3B2F'; ctx.fill();
        }
        ctx.restore();
        inkLine(ctx, [[bx, 90], [bx, 120]], t, sd, { width: 6 });
        box(ctx, bx - 40, 150, 80, 22, 6, t, sd + 1, { fill: '#4A4F5A' });
        const lit = Math.cos(a * 2) > 0;
        shape(ctx, [[bx - 34, 152], [bx - 30, 116], [bx, 104], [bx + 30, 116], [bx + 34, 152]], t, sd + 2, { fill: alarm > 0.5 && lit ? '#FF4A3A' : '#B8302A', width: 5 });
    }
}
// Four quarter bars on a chart floor (the real 20:30–21:15 quarters of 2.11.2026).
function c2_quarters(ctx, t, x0, gap, base, { split = 1, from = null, hopK = 0, w = 110, wave = null } = {}) {
    const qx = (k) => x0 + k * gap;
    chartFloor(ctx, t, qx(0) - 60, qx(3) + 60, base, { ticks: [0, 1, 2, 3].map((k) => [qx(k), c2_QL[k]]), seed: 4100 });
    for (let k = 0; k < 4; k++) {
        const v = c2_QV[k];
        const x = from == null ? qx(k) : lerp(from, qx(k), split);
        let hop = (beat.index(t) + k + hopK) % 2 === 0 ? beat.pulse(t, 6) * 50 : 0;
        if (wave != null) hop = Math.max(0, Math.sin(wave - k * 0.9)) * 70;
        drawSa(ctx, x, base, w, 110 + v * 12, t, { price: v, tagScale: 0.75, face: k % 2 ? 'happy' : 'star', bob: hop, squash: hop / 120, armsUp: hop > 10 ? 1 : 0.3 });
    }
}
function c2_danceMa(ctx, t, x, y, s, extra = {}) {
    const bi = beat.index(t);
    drawMa(ctx, x, y, s, t, {
        bob: beat.pulse(t) * 26, eyes: 'closed', mouth: 'open', blush: 1,
        armL: bi % 2 ? [-1.1, -0.4] : [0.2, -1.4], armR: bi % 2 ? [0.2, -1.4] : [-1.1, -0.4], lean: bi % 2 ? 0.06 : -0.06,
        legL: bi % 2 ? 0.25 : 0.05, legR: bi % 2 ? -0.05 : -0.25, ...extra,
    });
}

// ---------- C1: "Mä elän vartin kerrallaan" with alarm lights (91.28–94.36) ----------
scene({
    name: 'c2_halytys', start: 91.28, end: 94.36,
    draw(ctx, t) {
        const vartin = word('vartin', 91.97).s;
        const downs = c2_downsIn(91.0, 94.4);
        camera(ctx, { zoom: lerp(1.06, 1.0, span(t, 91.28, 92.2)) * (1 + 0.04 * punch(t, [91.28, ...downs, vartin], 5)), rot: Math.sin(t * 2) * 0.006 });
        c2_stage(ctx, t);
        const split = ease.back(span(t, vartin, vartin + 0.3));
        if (t < vartin) {
            chartFloor(ctx, t, 400, 980, 880, { ticks: [[470, '20:30'], [910, '21:15']], seed: 4100 });
            drawSa(ctx, 700, 880, 170, 110 + 12 * 12, t, { price: 12, face: 'worried', sweat: true, bob: beat.pulse(t) * 24, squash: beat.pulse(t) * 0.5, armsUp: 1 });
        } else c2_quarters(ctx, t, 430, 175, 880, { split, from: 700 });
        c2_danceMa(ctx, t, 1380, 930, 1.1);
        sfx(ctx, 'IIU-IIU', 960, 250, 90, 91.35, t, { color: '#FFD0C8', dur: 0.8, rot: -0.06 });
        sfx(ctx, 'POKS!', 700, 360, 120, vartin, t, { color: C.high });
        curtains(ctx, t);
    },
});

// ---------- C2: "sähköauto latautuu, kun Suomi nukkuu vaan" (94.36–98.82) ----------
function c2_house(ctx, t, x, base, w, h, seed, { lit = false, snore = 0 } = {}) {
    box(ctx, x - w / 2, base - h, w, h, 6, t, seed, { fill: '#3A4468' });
    shape(ctx, v2_dense([[x - w / 2 - 24, base - h + 4], [x, base - h - w * 0.45], [x + w / 2 + 24, base - h + 4]], 30), t, seed + 1, { fill: '#5A2E3A' });
    // snow on the roof
    shape(ctx, v2_dense([[x - w / 2 - 14, base - h - 8], [x, base - h - w * 0.45 - 6], [x + w / 2 + 14, base - h - 8], [x, base - h - w * 0.32]], 30), t, seed + 2, { fill: '#F5F6F1', width: 3 });
    for (const sx of [-1, 1]) {
        const wx = x + sx * w * 0.22, wy = base - h * 0.62;
        box(ctx, wx - 22, wy - 22, 44, 44, 4, t, seed + 3 + sx, { fill: lit ? '#F7D49A' : '#1B2340', width: 4 });
        // sleeping window eyes
        if (!lit) inkLine(ctx, [[wx - 12, wy + 2], [wx, wy + 8], [wx + 12, wy + 2]], t, seed + 6 + sx, { color: '#7C88B0', width: 3 });
    }
    box(ctx, x - 18, base - 60, 36, 60, 4, t, seed + 9, { fill: '#6B4A2E', width: 4 });
    if (snore > 0) {
        const zp = (t * 0.8 + (seed % 7) * 0.13) % 1;
        setFont(ctx, 34 + zp * 24, { weight: 800 }); ctx.globalAlpha = (1 - zp) * snore; ctx.fillStyle = '#C9D3E3'; ctx.textAlign = 'center';
        ctx.fillText('z', x + w * 0.3 + zp * 30, base - h - w * 0.5 - zp * 60); ctx.globalAlpha = 1;
    }
}
function c2_car(ctx, t, x, base, charge, seed) {
    const bounce = beat.pulse(t) * 6;
    ctx.save(); ctx.translate(x, base - bounce);
    v2_poly(ctx, [[-200, -40], [-190, -110], [-110, -120], [-60, -190], [90, -190], [150, -120], [200, -100], [210, -40]], t, seed, { fill: '#2BB3A3', width: 6 });
    v2_poly(ctx, [[-45, -178], [80, -178], [125, -122], [-90, -122]], t, seed + 1, { fill: '#BFE7F7', width: 4 });
    inkLine(ctx, [[20, -178], [20, -122]], t, seed + 2, { width: 5 });
    // face on the front: sleepy headlight eyes, a content smile
    for (const ex of [150, 182]) inkLine(ctx, [[ex - 10, -86], [ex, -80], [ex + 10, -86]], t, seed + 3 + ex, { width: 4 });
    inkLine(ctx, [[150, -62], [166, -54], [184, -62]], t, seed + 4, { width: 4 });
    ctx.restore();
    for (const wx of [-120, 120]) { blob(ctx, x + wx, base - 30, 38, 38, t, seed + 5 + wx, { fill: '#2E3440' }); blob(ctx, x + wx, base - 30, 14, 14, t, seed + 6 + wx, { fill: '#B5BDC6', width: 3 }); }
    // battery icon above the roof, one segment per beat
    const bx = x - 70, by = base - 330;
    box(ctx, bx, by, 140, 62, 10, t, seed + 7, { fill: '#FBF6EC', width: 5 });
    box(ctx, bx + 140, by + 18, 14, 26, 4, t, seed + 8, { fill: INK, stroke: null });
    const segs = Math.floor(charge * 5);
    for (let k = 0; k < segs; k++) box(ctx, bx + 10 + k * 25, by + 10, 20, 42, 4, t, seed + 9 + k, { fill: C.low, width: 2.5, amp: 0.5 });
    shape(ctx, [[bx + 76, by - 30], [bx + 56, by + 4], [bx + 72, by + 4], [bx + 62, by + 34], [bx + 90, by - 6], [bx + 74, by - 6]], t, seed + 20, { fill: C.gold, width: 3, amp: 0.4 });
}
scene({
    name: 'c2_sahkoauto', start: 94.36, end: 98.82,
    draw(ctx, t) {
        const latautuu = word('latautuu', 95.52).s, suomi = word('Suomi', 96.31).s, nukkuu = word('nukkuu', 97.01).s;
        const pan = ease.inOut(span(t, 94.36, suomi));
        const wide = ease.inOut(span(t, suomi, suomi + 0.9));
        camera(ctx, { zoom: lerp(1.12, 0.9, wide) * (1 + 0.03 * punch(t, [94.36, latautuu, nukkuu])), x: lerp(lerp(380, -120, pan), -40, wide), y: lerp(0, 30, wide) });
        ctx.fillStyle = '#16213D'; ctx.fillRect(-400, -300, W + 800, H + 600);
        ctx.drawImage(wash('c2-night', '#1E2A4A', ['#2B3A66', '#26335A', '#33507A']), -300, -200, W + 600, H + 400);
        for (let i = 0; i < 90; i++) { const x = hash(5000 + i) * (W + 600) - 300, y = hash(5100 + i) * 520 - 150; ctx.globalAlpha = 0.4 + 0.6 * Math.abs(Math.sin(t * 2 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, 3, 3); }
        ctx.globalAlpha = 1;
        // the sleeping moon
        const mx = 520, my = 150;
        blob(ctx, mx, my, 80, 80, t, 5200, { fill: '#F7EBC0' });
        for (const s of [-1, 1]) inkLine(ctx, [[mx + s * 26 - 10, my - 4], [mx + s * 26, my + 4], [mx + s * 26 + 10, my - 4]], t, 5201 + s, { width: 4 });
        blob(ctx, mx, my + 34, 9 + 3 * Math.sin(t * 3), 7 + 3 * Math.sin(t * 3), t, 5203, { fill: '#7A2E2E', width: 3 });
        // snowy street
        box(ctx, -400, 800, W + 800, 400, 0, t, 5210, { fill: '#DCE6F0' });
        box(ctx, -400, 880, W + 800, 300, 0, t, 5211, { fill: '#5A6378' });
        for (let k = 0; k < 8; k++) box(ctx, -300 + k * 320, 930, 150, 14, 4, t, 5212 + k, { fill: '#F5F6F1', width: 3 });
        const snore = span(t, nukkuu, nukkuu + 0.3);
        [[-200, 230, 260], [120, 260, 300], [460, 220, 250], [860, 240, 280], [1660, 250, 300], [2000, 230, 260]].forEach(([x, w, h], k) => c2_house(ctx, t, x, 800, w, h, 5230 + k * 20, { snore: 0.4 + snore * 0.6 }));
        // charger post + cable + car
        box(ctx, 1200, 610, 70, 190, 12, t, 5350, { fill: '#E9EEF2' });
        box(ctx, 1214, 640, 42, 40, 6, t, 5351, { fill: C.low, width: 3 });
        const charge = clamp((beat.after(94.4, t) + 1) / 10);
        inkLine(ctx, [[1235, 700], [1300, 780], [1420, 770], [1480, 700]], t, 5352, { width: 8 });
        // pulses run through the cable
        for (let k = 0; k < 3; k++) { const p = (t * 1.2 + k / 3) % 1; const px = lerp(1235, 1480, p), py = 700 + Math.sin(p * Math.PI) * 75; blob(ctx, px, py, 7, 7, t, 5353 + k, { fill: C.gold, width: 2 }); }
        c2_car(ctx, t, 1640, 850, charge, 5300);
        // Sä: tiny, green and sleepy, on a chart floor by the kerb
        const v = meterValue(t);
        chartFloor(ctx, t, 860, 1120, 850, { values: [1, 2, 0, 1], barW: 34, gap: 26, skip: [2], ticks: [[880, '02'], [1100, '04']], seed: 5360 });
        drawSa(ctx, 1000, 850, 80, 70 + v * 9, t, { price: v, face: t >= nukkuu ? 'blink' : 'happy', bob: beat.pulse(t) * 6, tagScale: 0.7, arms: true, armsUp: 0 });
        if (t >= nukkuu) { setFont(ctx, 34, { weight: 800 }); ctx.fillStyle = '#C9D3E3'; ctx.textAlign = 'center'; const zp = (t * 0.9) % 1; ctx.globalAlpha = 1 - zp; ctx.fillText('z', 1050 + zp * 20, 640 - zp * 50); ctx.globalAlpha = 1; }
        c2_beatsIn(latautuu, 98.8).forEach((b, i) => { if (i % 2 === 0) sfx(ctx, 'BLIP', 1640 + (i % 4 ? 90 : -90), 420, 60, b, t, { color: C.low, rot: 0.1, dur: 0.4 }); });
        sfx(ctx, 'KLIK!', 1300, 560, 80, 94.45, t, { color: C.gold });
    },
});

// ---------- C3: "Viides tammikuuta, kello seitsemän illalla" (98.82–101.83) ----------
const c2_RX0 = 250, c2_RSLOT = 58, c2_RBASE = 850, c2_RK = 1.75;
const c2_rx = (i) => c2_RX0 + (i + 0.5) * c2_RSLOT;
function c2_recordChart(ctx, t, grow, { hero = 'gap' } = {}) {
    // the real hourly prices of 5.1.2024 (VAT 24 %), with the 19:00 bar left for Sä
    setFont(ctx, 44, { family: FONT.display, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.globalAlpha = clamp(grow * 3); ctx.fillText('Pörssisähkö 5.1.2024', c2_RX0, 150);
    setFont(ctx, 26, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.fillText('snt/kWh sis. alv 24 %, tuntihinnat', c2_RX0, 190); ctx.globalAlpha = 1;
    setFont(ctx, 24, { family: FONT.sans, weight: 800 }); ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
    for (const v of [50, 100, 150, 200]) {
        const y = c2_RBASE - v * c2_RK;
        ctx.save(); ctx.setLineDash([10, 12]); inkLine(ctx, [[c2_RX0, y], [c2_RX0 + 24 * c2_RSLOT, y]], t, 5400 + v, { color: '#D8CBB4', width: 3, amp: 0.5 }); ctx.restore();
        ctx.fillStyle = '#7A6E62'; ctx.fillText(String(v), c2_RX0 - 14, y);
    }
    for (let i = 0; i < 24; i++) {
        const v = c2_REC[i];
        if (i === 19) {
            if (hero === 'gap') { ctx.save(); ctx.setLineDash([8, 8]); box(ctx, c2_rx(i) - 22, c2_RBASE - v * c2_RK * grow, 44, v * c2_RK * grow, 4, t, 5420 + i, { fill: null, stroke: '#B9A88E', width: 3, amp: 0.5 }); ctx.restore(); }
            continue;
        }
        const g = ease.back(span(grow, i / 30, i / 30 + 0.25));
        if (g <= 0) continue;
        box(ctx, c2_rx(i) - 22, c2_RBASE - v * c2_RK * g, 44, v * c2_RK * g, 4, t, 5420 + i, { fill: priceColor(v), width: 3, amp: 0.5 });
    }
    chartFloor(ctx, t, c2_RX0, c2_RX0 + 24 * c2_RSLOT, c2_RBASE, { ticks: [[c2_rx(0), '00'], [c2_rx(6), '06'], [c2_rx(12), '12'], [c2_rx(19), '19']], seed: 5460 });
}
function c2_calendar(ctx, t, x, y, flips, seed) {
    // tear-off calendar: pages fly off; the top page shows the day
    const n = Math.floor(flips), f = flips - n;
    const top = f > 0 ? Math.min(5, n + 2) : Math.min(5, n + 1);
    box(ctx, x - 230, y - 290, 460, 560, 20, t, seed, { fill: '#FBF6EC', width: 7 });
    box(ctx, x - 230, y - 290, 460, 130, 20, t, seed + 1, { fill: C.high, width: 7 });
    for (const rx of [-120, 120]) blob(ctx, x + rx, y - 290, 18, 18, t, seed + 2 + rx, { fill: '#D6DCE3', width: 4 });
    setFont(ctx, 48, { family: FONT.display, weight: 800 }); ctx.fillStyle = '#FFFFFF'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText('TAMMIKUU 2024', x, y - 222);
    setFont(ctx, 300, { family: FONT.display, weight: 800 }); ctx.fillStyle = top === 5 ? C.high : INK; ctx.fillText(String(top), x, y + 60);
    if (f > 0 && n < 4) {
        // the torn page flies away
        ctx.save(); ctx.translate(x + f * 600, y + 60 - f * 380); ctx.rotate(f * 1.8); ctx.globalAlpha = 1 - f * 0.7;
        box(ctx, -230, -230, 460, 430, 14, t, seed + 9, { fill: '#FBF6EC', width: 6 });
        ctx.fillStyle = INK; ctx.fillText(String(n + 1), 0, 0);
        ctx.restore();
    }
}
function c2_clock(ctx, t, x, y, R, hour, seed) {
    blob(ctx, x, y, R + 20, R + 20, t, seed, { fill: '#C9A24A', width: 6 });
    blob(ctx, x, y, R, R, t, seed + 1, { fill: '#FBF6EC', width: 5 });
    for (let k = 0; k < 12; k++) { const a = (k / 12) * Math.PI * 2; inkLine(ctx, [[x + Math.cos(a) * R * 0.82, y + Math.sin(a) * R * 0.82], [x + Math.cos(a) * R * 0.94, y + Math.sin(a) * R * 0.94]], t, seed + 2 + k, { width: k % 3 ? 4 : 8 }); }
    const ha = ((hour % 12) / 12) * Math.PI * 2 - Math.PI / 2, ma = (hour % 1) * Math.PI * 2 - Math.PI / 2;
    inkLine(ctx, [[x, y], [x + Math.cos(ha) * R * 0.5, y + Math.sin(ha) * R * 0.5]], t, seed + 20, { width: 16 });
    inkLine(ctx, [[x, y], [x + Math.cos(ma) * R * 0.78, y + Math.sin(ma) * R * 0.78]], t, seed + 21, { width: 9 });
    blob(ctx, x, y, 14, 14, t, seed + 22, { fill: INK });
}
scene({
    name: 'c2_ennatys', start: 98.82, end: 101.83,
    draw(ctx, t) {
        const tammi = word('tammikuuta', 99.38).s, kello = word('kello', 100.32).s, seitseman = word('seitsemän', 100.65).s, illalla = word('illalla', 101.25).s;
        ctx.drawImage(wash('c2-drama', '#F1DCC0', ['#E8B4A0', '#F3D7A6', '#D99A8A', '#F6E8CE'], { rays: 16, blur: 30 }), -100, -100, W + 200, H + 200);
        if (t < kello) {
            // tear-off calendar: four pages fly off on the beats, landing on 5 on "tammikuuta"
            const z = lerp(0.95, 1.25, ease.inOut(span(t, 98.82, kello)));
            camera(ctx, { zoom: z * (1 + 0.05 * punch(t, [98.82, tammi], 6)), rot: lerp(-0.03, 0.02, span(t, 98.82, kello)) });
            ctx.drawImage(wash('c2-drama', '#F1DCC0', ['#E8B4A0', '#F3D7A6', '#D99A8A', '#F6E8CE'], { rays: 16, blur: 30 }), -100, -100, W + 200, H + 200);
            const flips = clamp((t - 98.82) / (tammi - 98.82)) * 4;
            c2_calendar(ctx, t, 960, 500, Math.min(4, flips), 5500);
            for (let k = 0; k < 4; k++) sfx(ctx, 'RITS', 1320, 260 + k * 40, 70, 98.82 + (k / 4) * (tammi - 98.82), t, { color: '#fff', rot: 0.15, dur: 0.3 });
            sfx(ctx, 'TSÄDÄM!', 960, 150, 100, tammi, t, { color: C.high, dur: 0.8 });
            return;
        }
        if (t < illalla) {
            // the clock spins to 19:00 (dramatic zoom)
            const spin = ease.out(span(t, kello, seitseman + 0.25));
            camera(ctx, { zoom: lerp(1.3, 1.0, ease.out(span(t, kello, kello + 0.35))) * (1 + 0.06 * punch(t, [seitseman + 0.25], 6)), rot: lerp(0.05, 0, spin) });
            ctx.drawImage(wash('c2-drama', '#F1DCC0', ['#E8B4A0', '#F3D7A6', '#D99A8A', '#F6E8CE'], { rays: 16, blur: 30 }), -100, -100, W + 200, H + 200);
            c2_clock(ctx, t, 960, 470, 300, lerp(13, 19, spin) + spin * 0, 5600);
            box(ctx, 840, 820, 240, 80, 12, t, 5640, { fill: '#1D2B24', width: 5 });
            setFont(ctx, 54, { family: FONT.mono, weight: 700 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            const hh = Math.floor(lerp(13, 19, spin));
            ctx.fillStyle = spin >= 1 && Math.floor(t * 4) % 2 ? '#FF6B5E' : '#7CF2B6'; ctx.fillText(`${hh}:00`, 960, 862);
            sfx(ctx, 'DONG!', 1380, 260, 130, seitseman + 0.25, t, { color: C.gold });
            return;
        }
        // the record day's chart grows in, the 19:00 slot still empty
        camera(ctx, { zoom: lerp(1.12, 1.0, ease.out(span(t, illalla, illalla + 0.5))) });
        ctx.drawImage(wash('chart-paper', '#F8F1E2', ['#F3E6CC', '#F9F3E6', '#EFE2C8', '#F6E2C0']), 0, 0);
        c2_recordChart(ctx, t, span(t, illalla, illalla + 0.5));
    },
});

// ---------- C4: "kaks euroo kolkytviis, ja mä istuin pimeällä" (101.83–105.55) ----------
function c2_meterCrack(ctx, t, t0) {
    if (t < t0) return;
    const p = ease.out(span(t, t0, t0 + 0.15));
    const cx = W - 100, cy = 180;
    // cracks in the glass around the meter
    for (let k = 0; k < 9; k++) {
        const a = Math.PI * 0.55 + (k / 8) * Math.PI * 1.1 + (hash(5700 + k) - 0.5) * 0.3;
        const len = (140 + hash(5720 + k) * 220) * p;
        const pts = [[cx, cy]];
        for (let j = 1; j <= 4; j++) { const r = (len * j) / 4; const da = (hash(5740 + k * 5 + j) - 0.5) * 0.4; pts.push([cx + Math.cos(a + da) * r, cy + Math.sin(a + da) * r]); }
        inkLine(ctx, pts, 0, 5760 + k, { color: INK, width: 7, amp: 0 });
        inkLine(ctx, pts, 0, 5760 + k, { color: '#FFFFFF', width: 3, amp: 0 });
    }
    // red overflow bubbling out of the top and glass shards flying
    const dt = t - t0;
    for (let k = 0; k < 10; k++) {
        const vx = (hash(5800 + k) - 0.6) * 500, vy = -300 - hash(5820 + k) * 400;
        const x = cx + vx * dt, y = 40 + vy * dt + 900 * dt * dt;
        if (y > H) continue;
        blob(ctx, x, y, 12 + (k % 3) * 5, 14 + (k % 3) * 5, t, 5840 + k, { fill: C.high, width: 3 });
    }
    for (let k = 0; k < 8; k++) {
        const vx = (hash(5860 + k) - 0.7) * 700, vy = -200 - hash(5880 + k) * 300;
        const x = cx + vx * dt, y = cy + vy * dt + 1100 * dt * dt;
        if (y > H) continue;
        ctx.save(); ctx.translate(x, y); ctx.rotate(dt * 8 + k);
        shape(ctx, [[-14, -8], [16, -4], [0, 14]], t, 5900 + k, { fill: '#DFF3FF', width: 3, amp: 0.4 });
        ctx.restore();
    }
}
scene({
    name: 'c2_235', start: 101.83, end: 105.55,
    meterWobble: (t) => (t > 102.4 && t < 103.39 ? 18 : 0),
    draw(ctx, t) {
        const kaks = 101.83, euroo = word('euroo', 102.08).s, kolkyt = word('kolkytviis', 102.51).s, ja = word('ja', 103.39).s;
        const crack = BEATS.find((b) => b >= kolkyt);
        if (t < ja) {
            const shootP = ease.in(span(t, kolkyt, kolkyt + 0.22));
            const sh = shake(t, punch(t, [crack], 4) * 22, 11);
            camera(ctx, { zoom: (1 + 0.05 * punch(t, [kaks, euroo, crack], 6)) * lerp(1, 0.94, shootP), x: sh.x, y: sh.y + shootP * 60 });
            ctx.drawImage(wash('chart-paper', '#F8F1E2', ['#F3E6CC', '#F9F3E6', '#EFE2C8', '#F6E2C0']), -100, -100, W + 200, H + 200);
            if (shootP > 0) { ctx.save(); ctx.globalAlpha = 0.25 * shootP + 0.15 * beat.pulse(t); ctx.fillStyle = C.high; ctx.fillRect(-100, -100, W + 200, H + 200); ctx.restore(); }
            c2_recordChart(ctx, t, 1, { hero: 'none' });
            // Sä rises out of the 19:00 slot, crowned; on "kolkytviis" it shoots through the top of the frame
            const rise = ease.back(span(t, kaks, kaks + 0.3));
            const hNorm = c2_REC[19] * c2_RK;
            const h = lerp(20, hNorm, rise) + shootP * 1400;
            const x = c2_rx(19);
            drawSa(ctx, x, c2_RBASE, lerp(44, 110, rise), h, t, {
                price: 235, label: '', crown: true, face: t >= kolkyt ? 'star' : 'smug', squash: t >= euroo && t < kolkyt ? beat.pulse(t) * 0.4 : 0,
                armsUp: t >= kolkyt ? 1 : 0.4, bob: 0,
            });
            // its tooltip stays pinned inside the frame
            const tagY = Math.max(190, c2_RBASE - h - 64);
            priceTag(ctx, x, tagY, '235 snt', t, lerp(1, 1.7, shootP));
            c2_meterCrack(ctx, t, crack);
            sfx(ctx, 'KRÄKS!', 1500, 470, 140, crack, t, { color: '#DFF3FF', rot: 0.12, dur: 0.85 });
            sfx(ctx, 'ZIUU!', 980, 300, 120, kolkyt, t, { color: C.gold, rot: -0.1, dur: 0.5 });
            return;
        }
        // lights out: Mä in the dark by one candle, only her eyes and glasses show
        camera(ctx, { zoom: lerp(1.0, 1.12, span(t, ja, 105.55)) });
        ctx.fillStyle = '#0A0C14'; ctx.fillRect(0, 0, W, H);
        const mx = 900, feet = 1000, s = 1.1;
        drawMa(ctx, mx, feet, s, t, { armL: [1.2, 0.4], armR: [1.2, 0.4], eyes: 'wide', mouth: 'flat', blush: 0, shiver: 3 });
        v2_poly(ctx, [[300, 760], [1620, 760], [1680, 1120], [240, 1120]], t, 5950, { fill: '#5A3A28', width: 6 });
        const cx = 1150, cyTop = 640;
        box(ctx, cx - 22, cyTop, 44, 120, 6, t, 5951, { fill: '#F5F1E6', width: 4 });
        blob(ctx, cx, 760, 60, 14, t, 5952, { fill: '#C9A24A', width: 4 });
        const fl = 1 + 0.15 * Math.sin(t * 23) + 0.1 * (hash(Math.floor(t * 20)) - 0.5);
        // darkness with one warm hole around the candle
        const g = ctx.createRadialGradient(cx, cyTop - 20, 10, cx, cyTop - 20, 420 * fl);
        g.addColorStop(0, 'rgba(255,190,110,0.05)'); g.addColorStop(0.35, 'rgba(10,8,14,0.78)'); g.addColorStop(1, 'rgba(6,6,12,0.97)');
        ctx.fillStyle = g; ctx.fillRect(-100, -100, W + 200, H + 200);
        ctx.save(); ctx.globalAlpha = 0.35; ctx.globalCompositeOperation = 'lighter';
        blob(ctx, cx, cyTop - 30, 90 * fl, 110 * fl, t, 5953, { fill: '#7A4A1A', stroke: null }); ctx.restore();
        shape(ctx, [[cx, cyTop - 70 * fl], [cx + 16, cyTop - 24], [cx, cyTop - 6], [cx - 16, cyTop - 24]], t, 5954, { fill: '#FFC24A', width: 3, amp: 0.8 });
        blob(ctx, cx, cyTop - 22, 6, 10, t, 5955, { fill: '#FFF3B0', stroke: null });
        // eyes and glasses catch the candle light; they blink on the downbeats
        const [hx, hy] = v2_head(mx, feet, s);
        const blink = beat.down(t, 14) > 0.5;
        for (const sd of [-1, 1]) {
            const ex = hx + sd * 22 * s, ey = hy + 6 * s;
            ctx.beginPath(); ctx.arc(ex, ey, 19 * s, 0, Math.PI * 2); ctx.lineWidth = 4; ctx.strokeStyle = '#E9C98A'; ctx.stroke();
            if (blink) inkLine(ctx, [[ex - 10, ey], [ex + 10, ey]], t, 5960 + sd, { color: '#F5F1E6', width: 4 });
            else { blob(ctx, ex, ey, 11, 12, t, 5962 + sd, { fill: '#F5F1E6', stroke: null }); blob(ctx, ex + 4, ey + 1, 5, 5, t, 5964 + sd, { fill: INK, stroke: null }); }
            ctx.globalAlpha = 0.8; inkLine(ctx, [[ex + 6, ey - 12], [ex + 12, ey - 6]], t, 5966 + sd, { color: '#FFF3B0', width: 3 }); ctx.globalAlpha = 1;
        }
        sfx(ctx, 'KLIK.', 560, 260, 100, ja, t, { color: '#8C99A6', dur: 0.6 });
        flash(ctx, (1 - span(t, ja, ja + 0.08)) * 0.6, '#000');
    },
});

// ---------- C5: "Se on kilowattitunti, ei kilowatti, muistakaa" (105.55–109.70) ----------
scene({
    name: 'c2_kwh', start: 105.55, end: 109.70,
    draw(ctx, t) {
        const kwh = word('kilowattitunti', 106.06).s, ei = word('ei', 107.6).s, kw = word('kilowatti', 107.83).s, muistakaa = word('muistakaa', 108.68).s;
        const taps = c2_beatsIn(105.6, 109.7);
        const tapP = punch(t, taps, 10);
        const zoomIn = ease.inOut(span(t, muistakaa, muistakaa + 0.4));
        camera(ctx, { zoom: lerp(1.0, 1.18, zoomIn) * (1 + 0.03 * punch(t, [105.55, kwh, kw, muistakaa], 6)), x: 0, y: lerp(0, 40, zoomIn) });
        ctx.drawImage(wash('c2-class', '#E3D3B0', ['#D9C49A', '#EFE2C4', '#CDB98E']), -100, -100, W + 200, H + 200);
        floorBand(ctx, t, 860, '#B98656', '#946640', 5000);
        // the chalkboard
        box(ctx, 120, 110, 1300, 600, 14, t, 5010, { fill: '#8A5A32', width: 7 });
        box(ctx, 150, 140, 1240, 540, 8, t, 5011, { fill: '#2F4A3E', width: 5 });
        ctx.save(); ctx.globalAlpha = 0.12; for (let k = 0; k < 5; k++) blob(ctx, 300 + k * 230, 300 + (k % 2) * 160, 120, 50, t, 5012 + k, { fill: '#fff', stroke: null }); ctx.restore();
        box(ctx, 150, 680, 1240, 26, 6, t, 5018, { fill: '#A8703C', width: 4 });
        // chalk text, written in as it is sung
        setFont(ctx, 230, { family: FONT.display, weight: 700 });
        ctx.textBaseline = 'alphabetic'; ctx.textAlign = 'left';
        const parts = [['kWh', kwh, 0.6], [' ≠ ', ei, 0.2], ['kW', kw, 0.45]];
        const widths = parts.map(([s]) => ctx.measureText(s).width), total = widths.reduce((a, b) => a + b, 0);
        let x = 770 - total / 2; const y = 500;
        const centers = [];
        parts.forEach(([s, t0, d], k) => {
            const p = span(t, t0, t0 + d);
            centers.push(x + widths[k] / 2);
            if (p > 0) {
                ctx.save(); ctx.beginPath(); ctx.rect(x - 10, 140, widths[k] * p + 10, 540); ctx.clip();
                ctx.fillStyle = 'rgba(244,241,230,0.92)'; ctx.fillText(s, x + Math.sin(t * 9 + k) * 1.5, y);
                ctx.restore();
            }
            x += widths[k];
        });
        // double underline under kWh on "muistakaa"
        for (let u = 0; u < 2; u++) {
            const p = span(t, muistakaa + u * 0.2, muistakaa + u * 0.2 + 0.2);
            if (p > 0) inkLine(ctx, [[centers[0] - 190, 545 + u * 26], [lerp(centers[0] - 190, centers[0] + 190, p), 545 + u * 26 + 4]], t, 5020 + u, { color: '#F4F1E6', width: 9 });
        }
        // Mä the teacher walks from kWh to kW and taps the board with her pointer
        const target = t < kw ? [centers[0], 380] : [centers[2], 380];
        const walk = ease.inOut(span(t, ei, kw + 0.1));
        const mx = lerp(1180, 1560, walk), feet = 960, s = 1.15;
        const pointing = t >= kwh - 0.3;
        drawMa(ctx, mx, feet, s, t, {
            armL: pointing ? [-0.45 - tapP * 0.08, 0.2] : [1.3, 0.2], armR: t >= muistakaa ? [-1.2, -0.9 + Math.sin(t * 18) * 0.4] : [1.2, 0.4],
            eyes: 'dot', mouth: t >= muistakaa ? 'open' : 'smile', blush: 0.5, bob: Math.abs(Math.sin(walk * Math.PI * 4)) * 10 + beat.pulse(t) * 6,
            hold: pointing ? (c, [l]) => {
                // hold() runs in Mä's local frame (translated to her feet, scaled by s)
                const lt = [(target[0] - mx) / s, (target[1] - feet) / s];
                const dx = lt[0] - l[0], dy = lt[1] - l[1], len = Math.hypot(dx, dy);
                const reach = Math.min(len, 600 / s) * (1 - tapP * 0.06);
                const tip = [l[0] + (dx / len) * reach, l[1] + (dy / len) * reach];
                inkLine(c, [l, tip], t, 5030, { width: 12 });
                inkLine(c, [l, tip], t, 5030, { color: '#C98A4E', width: 6, amp: 0 });
            } : null,
        });
        // chalk dust puffs on the taps
        if (pointing) taps.filter((b) => b >= kwh - 0.3).forEach((b, i) => {
            const p = span(t, b, b + 0.5); if (p <= 0 || p >= 1) return;
            const tx = (b < kw ? centers[0] : centers[2]), ty = 380;
            for (let k = 0; k < 5; k++) { ctx.globalAlpha = 1 - p; blob(ctx, tx + Math.cos(k * 1.3 + i) * 70 * p, ty + Math.sin(k * 1.3 + i) * 50 * p, 10 + p * 14, 8 + p * 10, t, 5040 + k, { fill: '#F4F1E6', stroke: null }); ctx.globalAlpha = 1; }
            sfx(ctx, 'TAP', tx + 110, ty - 150, 70, b, t, { color: '#FFFFFF', rot: i % 2 ? 0.12 : -0.12, dur: 0.35 });
        });
    },
});

// ---------- C6: dance break, instrumental (109.70–112.42) ----------
scene({
    name: 'c2_tanssi', start: 109.70, end: 112.42,
    draw(ctx, t) {
        const beats = c2_beatsIn(109.6, 112.5);
        const bi = beat.index(t);
        // camera punches on every beat; a new angle every two beats
        const angle = Math.floor(bi / 2) % 3;
        const zx = [0, -220, 220][angle], zz = [1.0, 1.15, 1.12][angle];
        camera(ctx, { zoom: zz * (1 + 0.06 * punch(t, beats, 8)), x: zx, rot: (bi % 2 ? 1 : -1) * 0.02 * beat.pulse(t) });
        c2_stage(ctx, t, { alarm: 0.6, gold: 0.5 + 0.5 * (bi % 2) });
        // disco ball
        const dx = 960, dy = 230;
        inkLine(ctx, [[dx, 90], [dx, dy - 60]], t, 5100, { width: 5 });
        blob(ctx, dx, dy, 62, 62, t, 5101, { fill: '#C9D3E3', width: 5 });
        for (let k = 0; k < 8; k++) { const a = k * 0.8 + t * 2; ctx.globalAlpha = 0.6; blob(ctx, dx + Math.cos(a) * 32, dy + Math.sin(a) * 24, 10, 8, t, 5102 + k, { fill: '#fff', stroke: null }); ctx.globalAlpha = 1; }
        for (let k = 0; k < 16; k++) { const a = k * 0.4 + t * 1.5; const r = 300 + (k % 4) * 140; ctx.globalAlpha = 0.5 + 0.5 * beat.pulse(t); starShape(ctx, dx + Math.cos(a) * r * 1.6, dy + 200 + Math.sin(a) * r * 0.6, 8, t, 5120 + k, '#FFF3B0'); ctx.globalAlpha = 1; }
        // two quarter bars on each side of Mä, hopping alternately
        chartFloor(ctx, t, 330, 1590, 880, { ticks: [[400, c2_QL[0]], [620, c2_QL[1]], [1300, c2_QL[2]], [1520, c2_QL[3]]], seed: 5140 });
        [400, 620, 1300, 1520].forEach((x, k) => {
            const v = c2_QV[k];
            const hop = (bi + k) % 2 === 0 ? beat.pulse(t, 6) * 70 : 0;
            drawSa(ctx, x, 880, 110, 110 + v * 12, t, { price: v, tagScale: 0.75, face: (bi + k) % 2 ? 'happy' : 'star', bob: hop, squash: hop / 140, armsUp: hop > 10 ? 1 : 0.2 });
        });
        // Mä: a new dance move on every beat
        const moves = [
            { armL: [-1.3, -0.2], armR: [-1.3, -0.2], legL: 0.3, legR: -0.3, lean: 0 },
            { armL: [0.3, -1.6], armR: [-1.0, -0.5], legL: 0.05, legR: -0.45, lean: 0.12 },
            { armL: [-0.2, 0.0], armR: [-0.2, 0.0], legL: 0.35, legR: -0.05, lean: -0.1 },
            { armL: [-1.0, -0.5], armR: [0.3, -1.6], legL: 0.45, legR: -0.05, lean: -0.12 },
        ];
        drawMa(ctx, 960, 940, 1.12, t, { ...moves[((bi % 4) + 4) % 4], bob: beat.pulse(t) * 30, eyes: bi % 4 === 0 ? 'star' : 'closed', mouth: 'open', blush: 1 });
        beats.forEach((b, i) => { if (i % 2 === 0) sfx(ctx, ['TSIH!', 'BUM!', 'TSAK!', 'BUM!'][(i / 2) % 4], [520, 1420, 600, 1380][(i / 2) % 4], [380, 400, 330, 360][(i / 2) % 4], 100, b, t, { color: [C.gold, C.high, C.low, '#fff'][(i / 2) % 4], rot: i % 4 ? 0.12 : -0.12, dur: 0.4 }); });
        curtains(ctx, t);
    },
});

// ---------- C7: "mä elän vartin kerrallaan" stage hook, flash out (112.42–117.00) ----------
scene({
    name: 'c2_koukku', start: 112.42, end: 117.00,
    draw(ctx, t) {
        const vartin = word('vartin', 113.02).s, kerrallaan = word('kerrallaan', 113.33).s;
        const downs = c2_downsIn(112.2, 117.0);
        const pull = ease.inOut(span(t, kerrallaan + 0.6, 116.9));
        camera(ctx, { zoom: lerp(1.08, 0.94, pull) * (1 + 0.05 * punch(t, [112.42, vartin, kerrallaan, ...downs], 6)), rot: Math.sin(t * 1.5) * 0.012 * pull });
        c2_stage(ctx, t, { alarm: 1 - span(t, kerrallaan, kerrallaan + 0.5), gold: span(t, kerrallaan, kerrallaan + 0.5) });
        // the quarter bars do a wave from left to right, again and again
        const wave = t >= kerrallaan ? (t - kerrallaan) * 9 : null;
        c2_quarters(ctx, t, 300, 165, 880, { wave });
        // Mä: big pose on "kerrallaan", then dances on
        const pose = t >= kerrallaan && t < kerrallaan + 1.2;
        if (pose) drawMa(ctx, 1320, 930, 1.18, t, { armL: [-1.2, -0.3], armR: [-1.2, -0.3], legL: 0.32, legR: -0.32, eyes: 'star', mouth: 'open', blush: 1, bob: beat.pulse(t) * 20 });
        else c2_danceMa(ctx, t, 1320, 930, 1.12, t > kerrallaan ? { eyes: 'star' } : {});
        // confetti burst
        if (t >= kerrallaan) for (let k = 0; k < 60; k++) {
            const dt = t - kerrallaan;
            const x = 1320 + (hash(5200 + k) - 0.5) * 1600 * Math.min(1, dt * 1.6) + Math.sin(dt * 3 + k) * 30;
            const y = 420 - (hash(5300 + k) * 500) * Math.min(1, dt * 2) + dt * dt * 220 + hash(5400 + k) * 200;
            if (y > 960) continue;
            ctx.save(); ctx.translate(x, y); ctx.rotate(dt * 6 + k);
            box(ctx, -9, -5, 18, 10, 2, t, 5500 + k, { fill: [C.high, C.gold, C.low, '#8E6BD6', '#4FA3D8'][k % 5], width: 2, amp: 0.3 });
            ctx.restore();
        }
        sfx(ctx, 'BÄM!', 1320, 330, 150, kerrallaan, t, { color: C.gold });
        downs.filter((d) => d > kerrallaan + 0.4).forEach((d, i) => sfx(ctx, i % 2 ? 'HEP!' : 'HOI!', i % 2 ? 1560 : 1080, 420, 90, d, t, { color: i % 2 ? C.low : '#fff', rot: i % 2 ? 0.12 : -0.12, dur: 0.45 }));
        curtains(ctx, t);
        flash(ctx, span(t, 116.75, 116.98) * 0.92);
    },
});
