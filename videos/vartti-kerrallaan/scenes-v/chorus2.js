// Vertical chorus 2, 91.28–117.00 s (the story and the meter keys are in scenes/chorus2.js):
// red-alarm stage with a big siren -> a sleeping block of flats over the charging car -> the tear-off
// calendar stacked over the clock, the tall 5.1.2024 chart -> the 19:00 bar (235 snt) shoots out
// through the top of the frame and cracks the meter, then a candle in the dark -> "kWh ≠ kW" stacked
// big on a tall chalkboard -> dance break -> stage hook with a jump, flash out.
// Seeds 24000–24999. Every top-level name starts with vc2_. Reuses c2_* and v2_* helpers from
// scenes/chorus2.js and scenes/verse2.js, and vv2_cam from scenes-v/verse2.js.

const vc2_beatsIn = (a, b) => BEATS.filter((x) => x >= a && x < b);
const vc2_downsIn = (a, b) => DOWNBEATS.filter((x) => x >= a && x < b);

// ---------- the chorus stage with hanging alarm beacons ----------
function vc2_beacon(ctx, t, x, y, s, alarm, a, seed) {
    inkLine(ctx, [[x, 250], [x, y - 22 * s]], t, seed, { width: 6 });
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    box(ctx, -40, -22, 80, 24, 6, t, seed + 1, { fill: '#4A4F5A' });
    const lit = Math.cos(a * 2) > 0;
    shape(ctx, [[-34, 0], [-30, 36], [0, 50], [30, 36], [34, 0]], t, seed + 2, { fill: alarm > 0.5 && lit ? '#FF4A3A' : '#B8302A', width: 5 });
    ctx.globalAlpha = 0.5; blob(ctx, -12, 22, 7, 12, t, seed + 3, { fill: '#fff', stroke: null }); ctx.globalAlpha = 1;
    ctx.restore();
}
function vc2_stage(ctx, t, { alarm = 1, gold = 0, floorY = 1300, beacons = [[200, 470, 1.0], [540, 540, 1.7], [880, 470, 1.0]] } = {}) {
    ctx.drawImage(wash('vc2-stage-red', '#EFA48C', ['#E5332A', '#F2B42C', '#F08FA0', '#C8302F'], { rays: 18, blur: 30 }), -80, -80, W + 160, H + 160);
    if (gold > 0) { ctx.save(); ctx.globalAlpha = gold; ctx.drawImage(wash('stage-sunburst', '#F6C38A', ['#F9A86B', '#F7D36B', '#F08FA0', '#FBE3A8'], { rays: 18, blur: 30 }), -80, -80, W + 160, H + 160); ctx.restore(); }
    ctx.save(); ctx.globalAlpha = alarm * (0.08 + 0.18 * beat.pulse(t, 5)); ctx.fillStyle = C.high; ctx.fillRect(-100, -100, W + 200, H + 200); ctx.restore();
    floorBand(ctx, t, floorY, '#B8794A', '#8E5A34', 24000);
    // the beacons sweep red (or gold) beams down the whole tall stage
    beacons.forEach(([bx, by, s], k) => {
        const dir = k % 2 ? -1 : 1, a = t * 4.2 * dir + k * 1.3;
        ctx.save(); ctx.globalAlpha = (alarm * 0.26 + gold * 0.12) * (s > 1.2 ? 1.2 : 1);
        for (const off of [0, Math.PI]) {
            const aa = Math.PI / 2 + Math.sin(a + off) * 1.1, wdt = 0.12 * s;
            ctx.beginPath(); ctx.moveTo(bx, by + 20 * s);
            ctx.lineTo(bx + Math.cos(aa - wdt) * 2200, by + Math.sin(aa - wdt) * 2200);
            ctx.lineTo(bx + Math.cos(aa + wdt) * 2200, by + Math.sin(aa + wdt) * 2200);
            ctx.closePath(); ctx.fillStyle = gold > 0.5 ? C.gold : '#FF3B2F'; ctx.fill();
        }
        ctx.restore();
        vc2_beacon(ctx, t, bx, by, s, alarm, a, 24010 + k * 10);
    });
}
// Four quarter bars (the real 20:30–21:15 quarters of 2.11.2026), taller than in 16:9.
function vc2_quarters(ctx, t, xs, base, { split = 1, from = null, w = 104, wave = null, tagScale = 0.8, floor = true, h0 = 140, hk = 16 } = {}) {
    if (floor) chartFloor(ctx, t, xs[0] - 60, xs[3] + 50, base, { ticks: xs.map((x, k) => [x, c2_QL[k]]), seed: 24100 });
    for (let k = 0; k < 4; k++) {
        const v = c2_QV[k];
        const x = from == null ? xs[k] : lerp(from, xs[k], split);
        let hop = (beat.index(t) + k) % 2 === 0 ? beat.pulse(t, 6) * 60 : 0;
        if (wave != null) hop = Math.max(0, Math.sin(wave - k * 0.9)) * 80;
        drawSa(ctx, x, base, w, h0 + v * hk, t, { price: v, tagScale, face: k % 2 ? 'happy' : 'star', bob: hop, squash: hop / 130, armsUp: hop > 10 ? 1 : 0.3 });
    }
}

// ---------- C1: "Mä elän vartin kerrallaan" with alarm lights (91.28–94.36) ----------
vscene({
    name: 'vc2_halytys', start: 91.28, end: 94.36,
    draw(ctx, t) {
        const vartin = word('vartin', 91.97).s;
        const downs = vc2_downsIn(91.0, 94.4);
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1.06, 1.0, span(t, 91.28, 92.2)) * (1 + 0.04 * punch(t, [91.28, ...downs, vartin], 5)), ax: 540, ay: 1000, rot: Math.sin(t * 2) * 0.008 });
        vc2_stage(ctx, t);
        const split = ease.back(span(t, vartin, vartin + 0.3));
        const xs = [160, 300, 440, 580];
        if (t < vartin) {
            chartFloor(ctx, t, 100, 640, 1300, { ticks: [[160, c2_QL[0]], [580, c2_QL[3]]], seed: 24100 });
            drawSa(ctx, 370, 1300, 180, 180 + 12 * 22, t, { price: 12, face: 'worried', sweat: true, bob: beat.pulse(t) * 24, squash: beat.pulse(t) * 0.5, armsUp: 1 });
        } else vc2_quarters(ctx, t, xs, 1300, { split, from: 370, w: 100, h0: 180, hk: 22 });
        c2_danceMa(ctx, t, 820, 1340, 1.15);
        vp_curtains(ctx, t);
        ctx.restore();
        sfx(ctx, 'IIU-IIU', 540, 760, 100, 91.35, t, { color: '#FFD0C8', dur: 0.8, rot: -0.06 });
        sfx(ctx, 'POKS!', 370, 880, 130, vartin, t, { color: C.high });
    },
});

// ---------- C2: "sähköauto latautuu, kun Suomi nukkuu vaan" (94.36–98.82) ----------
// Close on the car plugging in, then the camera pulls back up to a tall block of flats whose windows
// go dark floor by floor from the top, and the sleeping moon.
function vc2_block(ctx, t, darkFloors, seed) {
    box(ctx, 60, 560, 460, 790, 6, t, seed, { fill: '#3A4468' });
    box(ctx, 40, 534, 500, 40, 14, t, seed + 1, { fill: '#F5F6F1', width: 4 });
    for (let f = 0; f < 4; f++) for (let c = 0; c < 2; c++) {
        const wx = 110 + c * 220, wy = 620 + f * 170, dark = f < darkFloors, k = f * 2 + c;
        box(ctx, wx, wy, 140, 110, 6, t, seed + 10 + k, { fill: dark ? '#1B2340' : '#F7D49A', width: 4 });
        if (!dark) { blob(ctx, wx + 70, wy + 80, 30, 26, t, seed + 30 + k, { fill: '#E8B98F', width: 3 }); continue; }
        for (const sd of [-1, 1]) inkLine(ctx, [[wx + 70 + sd * 24 - 12, wy + 50], [wx + 70 + sd * 24, wy + 58], [wx + 70 + sd * 24 + 12, wy + 50]], t, seed + 50 + k * 2 + sd, { color: '#7C88B0', width: 3 });
        const zp = (t * 0.8 + k * 0.17) % 1;
        setFont(ctx, 30 + zp * 22, { weight: 800 }); ctx.globalAlpha = 1 - zp; ctx.fillStyle = '#C9D3E3'; ctx.textAlign = 'center'; ctx.textBaseline = 'alphabetic';
        ctx.fillText('z', wx + 120 + zp * 24, wy + 20 - zp * 50); ctx.globalAlpha = 1;
    }
    box(ctx, 250, 1240, 80, 110, 6, t, seed + 70, { fill: '#6B4A2E', width: 4 });
}
vscene({
    name: 'vc2_sahkoauto', start: 94.36, end: 98.82,
    draw(ctx, t) {
        const latautuu = word('latautuu', 95.52).s, suomi = word('Suomi', 96.31).s, nukkuu = word('nukkuu', 97.01).s;
        const wide = ease.inOut(span(t, 95.75, suomi + 0.45));
        const p = punch(t, [94.36, latautuu, nukkuu], 6);
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1.35, 1.0, wide) * (1 + 0.03 * p) * lerp(1, 1.06, span(t, suomi + 0.5, 98.82)), ax: lerp(560, 540, wide), ay: lerp(1330, 1000, wide), sx: 540, sy: lerp(1150, 1000, wide) });
        ctx.fillStyle = '#16213D'; ctx.fillRect(-200, -200, W + 400, H + 400);
        ctx.drawImage(wash('vc2-night', '#1E2A4A', ['#2B3A66', '#26335A', '#33507A']), -100, -100, W + 200, H + 200);
        for (let i = 0; i < 80; i++) { const x = hash(24200 + i) * W, y = 300 + hash(24300 + i) * 700; ctx.globalAlpha = 0.4 + 0.6 * Math.abs(Math.sin(t * 2 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, 3, 3); }
        ctx.globalAlpha = 1;
        // the sleeping moon
        const mx = 800, my = 580;
        blob(ctx, mx, my, 86, 86, t, 24400, { fill: '#F7EBC0' });
        for (const s of [-1, 1]) inkLine(ctx, [[mx + s * 28 - 11, my - 4], [mx + s * 28, my + 5], [mx + s * 28 + 11, my - 4]], t, 24401 + s, { width: 4 });
        blob(ctx, mx, my + 36, 9 + 3 * Math.sin(t * 3), 7 + 3 * Math.sin(t * 3), t, 24403, { fill: '#7A2E2E', width: 3 });
        // houses and the tall block; its windows go dark floor by floor from "Suomi"
        const snore = span(t, nukkuu, nukkuu + 0.3);
        c2_house(ctx, t, 700, 1330, 200, 230, 24410, { snore: 0.4 + snore * 0.6 });
        c2_house(ctx, t, 920, 1330, 180, 200, 24430, { snore: 0.4 + snore * 0.6 });
        vc2_block(ctx, t, BEATS.filter((b) => b >= suomi - 0.05 && b <= t).length, 24450);
        // snowy kerb and the street
        box(ctx, -100, 1330, W + 200, 70, 0, t, 24530, { fill: '#DCE6F0' });
        box(ctx, -100, 1390, W + 200, 700, 0, t, 24531, { fill: '#5A6378' });
        for (let k = 0; k < 5; k++) box(ctx, -60 + k * 260, 1470, 130, 14, 4, t, 24532 + k, { fill: '#F5F6F1', width: 3 });
        // charger post, cable with pulses, and the car filling its battery on the beats
        box(ctx, 110, 1130, 74, 230, 12, t, 24540, { fill: '#E9EEF2' });
        box(ctx, 126, 1160, 42, 40, 6, t, 24541, { fill: C.low, width: 3 });
        const cable = [[148, 1230], [190, 1330], [290, 1372], [368, 1300]];
        inkLine(ctx, cable, t, 24542, { width: 8 });
        for (let k = 0; k < 3; k++) { const q = (t * 1.2 + k / 3) % 1; const seg = Math.min(2, Math.floor(q * 3)), f = q * 3 - seg; blob(ctx, lerp(cable[seg][0], cable[seg + 1][0], f), lerp(cable[seg][1], cable[seg + 1][1], f), 7, 7, t, 24543 + k, { fill: C.gold, width: 2 }); }
        c2_car(ctx, t, 560, 1420, clamp((beat.after(94.4, t) + 1) / 10), 24550);
        // Sä: tiny, green and sleepy, on a chart floor by the kerb
        const v = meterValue(t);
        chartFloor(ctx, t, 766, 918, 1330, { values: [1, 2, 0, 1], barW: 26, gap: 16, skip: [2], ticks: [[785, '02'], [905, '04']], seed: 24580 });
        drawSa(ctx, 863, 1330, 70, 70 + v * 9, t, { price: v, face: t >= nukkuu ? 'blink' : 'happy', bob: beat.pulse(t) * 6, tagScale: 0.7, armsUp: 0 });
        if (t >= nukkuu) { setFont(ctx, 34, { weight: 800 }); ctx.fillStyle = '#C9D3E3'; ctx.textAlign = 'center'; const zp = (t * 0.9) % 1; ctx.globalAlpha = 1 - zp; ctx.fillText('z', 900 + zp * 20, 1140 - zp * 50); ctx.globalAlpha = 1; }
        vc2_beatsIn(latautuu, 98.8).forEach((b, i) => { if (i % 2 === 0) sfx(ctx, 'BLIP', 560 + (i % 4 ? 130 : -130), 1010, 64, b, t, { color: C.low, rot: 0.1, dur: 0.4 }); });
        ctx.restore();
        sfx(ctx, 'KLIK!', 300, 1020, 100, 94.45, t, { color: C.gold });
    },
});

// ---------- C3: "Viides tammikuuta, kello seitsemän illalla" (98.82–101.83) ----------
// The tear-off calendar on top tears four pages up and away and lands on 5; on "kello" a clock rises
// from the floor beneath it and spins to 19:00; on "illalla" both fly up and the tall record chart grows.
const VC2_RX0 = 110, VC2_RSLOT = (980 - 110) / 24, VC2_RBASE = 1380, VC2_RK = 3.1;
const vc2_rx = (i) => VC2_RX0 + (i + 0.5) * VC2_RSLOT;
function vc2_recordChart(ctx, t, grow, { hero = 'gap' } = {}) {
    setFont(ctx, 54, { family: FONT.display, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.globalAlpha = clamp(grow * 3); ctx.fillText('Pörssisähkö 5.1.2024', VC2_RX0 - 40, 490);
    setFont(ctx, 28, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.fillText('snt/kWh sis. alv 24 %, tuntihinnat', VC2_RX0 - 40, 534); ctx.globalAlpha = 1;
    setFont(ctx, 24, { family: FONT.sans, weight: 800 }); ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
    for (const v of [50, 100, 150, 200]) {
        const y = VC2_RBASE - v * VC2_RK;
        ctx.save(); ctx.setLineDash([10, 12]); inkLine(ctx, [[VC2_RX0, y], [VC2_RX0 + 24 * VC2_RSLOT, y]], t, 24600 + v, { color: '#D8CBB4', width: 3, amp: 0.5 }); ctx.restore();
        ctx.fillStyle = '#7A6E62'; ctx.fillText(String(v), VC2_RX0 - 12, y);
    }
    for (let i = 0; i < 24; i++) {
        const v = c2_REC[i];
        if (i === 19) {
            if (hero === 'gap') { ctx.save(); ctx.setLineDash([8, 8]); box(ctx, vc2_rx(i) - 13, VC2_RBASE - v * VC2_RK * grow, 26, v * VC2_RK * grow, 4, t, 24620 + i, { fill: null, stroke: '#B9A88E', width: 3, amp: 0.5 }); ctx.restore(); }
            continue;
        }
        const g = ease.back(span(grow, i / 30, i / 30 + 0.25));
        if (g <= 0) continue;
        box(ctx, vc2_rx(i) - 13, VC2_RBASE - v * VC2_RK * g, 26, v * VC2_RK * g, 4, t, 24620 + i, { fill: priceColor(v), width: 3, amp: 0.5 });
    }
    chartFloor(ctx, t, VC2_RX0, VC2_RX0 + 24 * VC2_RSLOT, VC2_RBASE, { ticks: [[vc2_rx(0), '00'], [vc2_rx(6), '06'], [vc2_rx(12), '12'], [vc2_rx(19), '19']], seed: 24660 });
}
function vc2_calendar(ctx, t, x, y, s, flips, seed) {
    const n = Math.floor(flips), f = flips - n;
    const top = f > 0 ? Math.min(5, n + 2) : Math.min(5, n + 1);
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    box(ctx, -230, -290, 460, 560, 20, t, seed, { fill: '#FBF6EC', width: 7 });
    box(ctx, -230, -290, 460, 130, 20, t, seed + 1, { fill: C.high, width: 7 });
    for (const rx of [-120, 120]) blob(ctx, rx, -290, 18, 18, t, seed + 2 + rx, { fill: '#D6DCE3', width: 4 });
    setFont(ctx, 48, { family: FONT.display, weight: 800 }); ctx.fillStyle = '#FFFFFF'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText('TAMMIKUU 2024', 0, -222);
    setFont(ctx, 300, { family: FONT.display, weight: 800 }); ctx.fillStyle = top === 5 ? C.high : INK; ctx.fillText(String(top), 0, 60);
    if (f > 0 && n < 4) { // the torn page flies straight up out of the frame
        ctx.save(); ctx.translate(f * 260 * (n % 2 ? -1 : 1), 60 - f * 1100); ctx.rotate(f * 1.6 * (n % 2 ? -1 : 1)); ctx.globalAlpha = 1 - f * 0.5;
        box(ctx, -230, -230, 460, 430, 14, t, seed + 9, { fill: '#FBF6EC', width: 6 });
        ctx.fillStyle = INK; ctx.fillText(String(n + 1), 0, 0);
        ctx.restore();
    }
    ctx.restore();
}
vscene({
    name: 'vc2_ennatys', start: 98.82, end: 101.83,
    draw(ctx, t) {
        const tammi = word('tammikuuta', 99.38).s, kello = word('kello', 100.32).s, seitseman = word('seitsemän', 100.65).s, illalla = word('illalla', 101.25).s;
        const away = ease.in(span(t, illalla, illalla + 0.32)) * 1700;
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(0.98, 1.05, ease.inOut(span(t, 98.82, illalla))) * (1 + 0.04 * punch(t, [98.82, tammi, seitseman + 0.25], 6)), ax: 540, ay: 820, rot: lerp(-0.025, 0.015, span(t, 98.82, illalla)) });
        ctx.drawImage(wash('vc2-drama', '#F1DCC0', ['#E8B4A0', '#F3D7A6', '#D99A8A', '#F6E8CE'], { rays: 16, blur: 30 }), -100, -100, W + 200, H + 200);
        if (t >= illalla) {
            ctx.restore(); ctx.save();
            vv2_cam(ctx, { zoom: lerp(1.1, 1.0, ease.out(span(t, illalla, illalla + 0.5))), ax: 540, ay: 1100 });
            ctx.drawImage(wash('chart-paper', '#F8F1E2', ['#F3E6CC', '#F9F3E6', '#EFE2C8', '#F6E2C0']), -100, -100, W + 200, H + 200);
            vc2_recordChart(ctx, t, span(t, illalla + 0.05, illalla + 0.55));
        }
        ctx.translate(0, -away);
        // the calendar on top
        const flips = clamp((t - 98.82) / (tammi - 98.82)) * 4;
        vc2_calendar(ctx, t, 540, 700, 0.9, Math.min(4, flips), 24700);
        // the clock rises from the floor on "kello" and spins to 19:00
        if (t >= kello) {
            const cy = lerp(2250, 1150, ease.back(span(t, kello, kello + 0.35)));
            const spin = ease.out(span(t, kello + 0.1, seitseman + 0.25));
            c2_clock(ctx, t, 540, cy, 180, lerp(13, 19, spin), 24720);
            box(ctx, 420, cy + 196, 240, 74, 12, t, 24750, { fill: '#1D2B24', width: 5 });
            setFont(ctx, 54, { family: FONT.mono, weight: 700 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.fillStyle = spin >= 1 && Math.floor(t * 4) % 2 ? '#FF6B5E' : '#7CF2B6'; ctx.fillText(`${Math.floor(lerp(13, 19, spin))}:00`, 540, cy + 235);
        }
        ctx.restore();
        if (t < illalla) {
            for (let k = 0; k < 4; k++) sfx(ctx, 'RITS', 800 - (k % 2) * 520, 760 - k * 90, 74, 98.82 + (k / 4) * (tammi - 98.82), t, { color: '#fff', rot: k % 2 ? -0.15 : 0.15, dur: 0.3 });
            sfx(ctx, 'TSÄDÄM!', 540, 1220, 120, tammi, t, { color: C.high, dur: 0.85 });
            sfx(ctx, 'DONG!', 540, 990, 120, seitseman + 0.25, t, { color: C.gold });
        }
    },
});

// ---------- C4: "kaks euroo kolkytviis, ja mä istuin pimeällä" (101.83–105.55) ----------
// The 19:00 bar rises crowned out of its slot and shoots up through the top of the frame, straight
// through the meter, which cracks; then lights out: Mä by one candle, only eyes and glasses.
function vc2_meterCrack(ctx, t, t0) {
    if (t < t0) return;
    const p = ease.out(span(t, t0, t0 + 0.15));
    const cx = 816, cy = 186;
    for (let k = 0; k < 11; k++) {
        const a = (k / 11) * Math.PI * 2 + (hash(24800 + k) - 0.5) * 0.4;
        const len = (150 + hash(24820 + k) * 260) * p;
        const pts = [[cx, cy]];
        for (let j = 1; j <= 4; j++) { const r = (len * j) / 4; const da = (hash(24840 + k * 5 + j) - 0.5) * 0.4; pts.push([cx + Math.cos(a + da) * r, cy + Math.sin(a + da) * r]); }
        inkLine(ctx, pts, 0, 24900 + k, { color: INK, width: 7, amp: 0 });
        inkLine(ctx, pts, 0, 24900 + k, { color: '#FFFFFF', width: 3, amp: 0 });
    }
    const dt = t - t0;
    for (let k = 0; k < 12; k++) { // red overflow
        const vx = (hash(24920 + k) - 0.55) * 600, vy = -200 - hash(24940 + k) * 400;
        const x = cx + vx * dt, y = cy + vy * dt + 1300 * dt * dt;
        if (y > H) continue;
        blob(ctx, x, y, 12 + (k % 3) * 6, 14 + (k % 3) * 6, t, 24960 + k, { fill: C.high, width: 3 });
    }
    for (let k = 0; k < 10; k++) { // glass shards rain down the frame
        const vx = (hash(24980 + k) - 0.6) * 700, vy = -100 - hash(24990 + k) * 300;
        const x = cx + vx * dt, y = cy + vy * dt + 1500 * dt * dt;
        if (y > H) continue;
        ctx.save(); ctx.translate(x, y); ctx.rotate(dt * 8 + k);
        shape(ctx, [[-16, -9], [18, -4], [0, 16]], t, 24995 + k, { fill: '#DFF3FF', width: 3, amp: 0.4 });
        ctx.restore();
    }
}
vscene({
    name: 'vc2_235', start: 101.83, end: 105.55,
    meterWobble: (t) => (t > 102.4 && t < 103.39 ? 18 : 0),
    draw(ctx, t) {
        const kaks = 101.83, euroo = word('euroo', 102.08).s, kolkyt = word('kolkytviis', 102.51).s, ja = word('ja', 103.39).s;
        const crack = BEATS.find((b) => b >= kolkyt);
        if (t < ja) {
            const shootP = ease.in(span(t, kolkyt, kolkyt + 0.22));
            const sh = shake(t, punch(t, [crack], 4) * 22, 11);
            ctx.save();
            vv2_cam(ctx, { zoom: (1 + 0.05 * punch(t, [kaks, euroo, crack], 6)) * lerp(1, 0.96, shootP), ax: 540, ay: 1100, sx: 540 + sh.x, sy: 1100 + sh.y + shootP * 40 });
            ctx.drawImage(wash('chart-paper', '#F8F1E2', ['#F3E6CC', '#F9F3E6', '#EFE2C8', '#F6E2C0']), -100, -100, W + 200, H + 200);
            if (shootP > 0) { ctx.save(); ctx.globalAlpha = 0.25 * shootP + 0.15 * beat.pulse(t); ctx.fillStyle = C.high; ctx.fillRect(-100, -100, W + 200, H + 200); ctx.restore(); }
            vc2_recordChart(ctx, t, 1, { hero: 'none' });
            const rise = ease.back(span(t, kaks, kaks + 0.3));
            const h = lerp(20, c2_REC[19] * VC2_RK, rise) + shootP * 2400;
            const x = vc2_rx(19);
            drawSa(ctx, x, VC2_RBASE, lerp(26, 92, rise), h, t, {
                price: 235, label: '', crown: true, face: t >= kolkyt ? 'star' : 'smug', squash: t >= euroo && t < kolkyt ? beat.pulse(t) * 0.4 : 0, armsUp: t >= kolkyt ? 1 : 0.4,
            });
            ctx.restore();
            // its tooltip stays pinned inside the frame, below the lyrics
            const tagY = Math.max(530, VC2_RBASE - (lerp(20, c2_REC[19] * VC2_RK, rise) + shootP * 2400) - 64);
            priceTag(ctx, x - 14 * shootP, tagY, '235 snt', t, lerp(1.1, 1.7, shootP));
            vc2_meterCrack(ctx, t, crack);
            sfx(ctx, 'KRÄKS!', 420, 650, 150, crack, t, { color: '#DFF3FF', rot: -0.12, dur: 0.85 });
            sfx(ctx, 'ZIUU!', 420, 900, 130, kolkyt, t, { color: C.gold, rot: -0.1, dur: 0.5 });
            return;
        }
        // lights out: Mä by one candle, only her eyes and glasses show
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1.25, 1.42, span(t, ja, 105.55)), ax: 560, ay: 1060, sy: 980 });
        ctx.fillStyle = '#0A0C14'; ctx.fillRect(-100, -100, W + 200, H + 200);
        const mx = 400, feet = 1500, s = 1.4;
        drawMa(ctx, mx, feet, s, t, { armL: [1.2, 0.4], armR: [1.2, 0.4], eyes: 'wide', mouth: 'flat', blush: 0, shiver: 3 });
        v2_poly(ctx, [[40, 1200], [1040, 1200], [1080, 1700], [0, 1700]], t, 24700, { fill: '#5A3A28', width: 6 });
        const cx = 730, cyTop = 1080;
        box(ctx, cx - 24, cyTop, 48, 124, 6, t, 24701, { fill: '#F5F1E6', width: 4 });
        blob(ctx, cx, 1204, 64, 15, t, 24702, { fill: '#C9A24A', width: 4 });
        const fl = 1 + 0.15 * Math.sin(t * 23) + 0.1 * (hash(Math.floor(t * 20)) - 0.5);
        const g = ctx.createRadialGradient(cx, cyTop - 20, 10, cx, cyTop - 20, 460 * fl);
        g.addColorStop(0, 'rgba(255,190,110,0.05)'); g.addColorStop(0.35, 'rgba(10,8,14,0.78)'); g.addColorStop(1, 'rgba(6,6,12,0.97)');
        ctx.fillStyle = g; ctx.fillRect(-100, -100, W + 200, H + 200);
        ctx.save(); ctx.globalAlpha = 0.35; ctx.globalCompositeOperation = 'lighter';
        blob(ctx, cx, cyTop - 30, 96 * fl, 118 * fl, t, 24703, { fill: '#7A4A1A', stroke: null }); ctx.restore();
        shape(ctx, [[cx, cyTop - 74 * fl], [cx + 17, cyTop - 26], [cx, cyTop - 6], [cx - 17, cyTop - 26]], t, 24704, { fill: '#FFC24A', width: 3, amp: 0.8 });
        blob(ctx, cx, cyTop - 23, 6, 11, t, 24705, { fill: '#FFF3B0', stroke: null });
        const [hx, hy] = v2_head(mx, feet, s);
        const blink = beat.down(t, 14) > 0.5;
        for (const sd of [-1, 1]) {
            const ex = hx + sd * 22 * s, ey = hy + 6 * s;
            ctx.beginPath(); ctx.arc(ex, ey, 19 * s, 0, Math.PI * 2); ctx.lineWidth = 4.5; ctx.strokeStyle = '#E9C98A'; ctx.stroke();
            if (blink) inkLine(ctx, [[ex - 12, ey], [ex + 12, ey]], t, 24706 + sd, { color: '#F5F1E6', width: 4 });
            else { blob(ctx, ex, ey, 13, 14, t, 24708 + sd, { fill: '#F5F1E6', stroke: null }); blob(ctx, ex + 5, ey + 1, 6, 6, t, 24710 + sd, { fill: INK, stroke: null }); }
            ctx.globalAlpha = 0.8; inkLine(ctx, [[ex + 7, ey - 14], [ex + 14, ey - 7]], t, 24712 + sd, { color: '#FFF3B0', width: 3 }); ctx.globalAlpha = 1;
        }
        ctx.restore();
        sfx(ctx, 'KLIK.', 300, 640, 110, ja, t, { color: '#8C99A6', dur: 0.6 });
        flash(ctx, (1 - span(t, ja, ja + 0.08)) * 0.6, '#000');
    },
});

// ---------- C5: "Se on kilowattitunti, ei kilowatti, muistakaa" (105.55–109.70) ----------
// A tall chalkboard: kWh / ≠ / kW stacked big, written in as sung; Mä the teacher taps with a pointer.
vscene({
    name: 'vc2_kwh', start: 105.55, end: 109.70,
    draw(ctx, t) {
        const kwh = word('kilowattitunti', 106.06).s, ei = word('ei', 107.6).s, kw = word('kilowatti', 107.83).s, muistakaa = word('muistakaa', 108.68).s;
        const taps = vc2_beatsIn(105.6, 109.7);
        const tapP = punch(t, taps, 10);
        const zoomIn = ease.inOut(span(t, muistakaa, muistakaa + 0.4));
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1.0, 1.1, zoomIn) * (1 + 0.03 * punch(t, [105.55, kwh, kw, muistakaa], 6)), ax: 480, ay: 820 });
        ctx.drawImage(wash('vc2-class', '#E3D3B0', ['#D9C49A', '#EFE2C4', '#CDB98E']), -100, -100, W + 200, H + 200);
        floorBand(ctx, t, 1440, '#B98656', '#946640', 24750);
        box(ctx, 30, 436, 1020, 790, 14, t, 24751, { fill: '#8A5A32', width: 7 });
        box(ctx, 60, 466, 960, 730, 8, t, 24752, { fill: '#2F4A3E', width: 5 });
        ctx.save(); ctx.globalAlpha = 0.12; for (let k = 0; k < 6; k++) blob(ctx, 200 + (k % 2) * 520, 560 + Math.floor(k / 2) * 220, 140, 50, t, 24753 + k, { fill: '#fff', stroke: null }); ctx.restore();
        box(ctx, 60, 1186, 960, 26, 6, t, 24760, { fill: '#A8703C', width: 4 });
        // chalk text, written in as it is sung
        const TX = 410;
        const rows = [['kWh', kwh, 0.6, 700], ['≠', ei, 0.2, 905], ['kW', kw, 0.45, 1120]];
        setFont(ctx, 260, { family: FONT.display, weight: 700 }); ctx.textBaseline = 'alphabetic'; ctx.textAlign = 'left';
        const ws = rows.map(([s]) => ctx.measureText(s).width);
        rows.forEach(([s, t0, d, y], k) => {
            const p = span(t, t0, t0 + d);
            if (p <= 0) return;
            const x = TX - ws[k] / 2;
            ctx.save(); ctx.beginPath(); ctx.rect(x - 10, y - 260, ws[k] * p + 20, 320); ctx.clip();
            ctx.fillStyle = 'rgba(244,241,230,0.92)'; ctx.fillText(s, x + Math.sin(t * 9 + k) * 1.5, y);
            ctx.restore();
        });
        for (let u = 0; u < 2; u++) { // double underline under kWh on "muistakaa"
            const p = span(t, muistakaa + u * 0.2, muistakaa + u * 0.2 + 0.2);
            if (p > 0) inkLine(ctx, [[TX - ws[0] / 2, 742 + u * 28], [lerp(TX - ws[0] / 2, TX + ws[0] / 2, p), 742 + u * 28 + 4]], t, 24761 + u, { color: '#F4F1E6', width: 10 });
        }
        // Mä the teacher: points at kWh, then down at kW, then wags a finger on "muistakaa"
        const target = t < kw ? [TX + 60, 600] : [TX + 60, 1040];
        const step = ease.inOut(span(t, ei, kw + 0.1));
        const mx = lerp(830, 800, step), feet = 1440, s = 1.25;
        const pointing = t >= kwh - 0.3;
        drawMa(ctx, mx, feet, s, t, {
            armL: pointing ? (t < kw ? [-0.5 - tapP * 0.08, 0.2] : [0.25 - tapP * 0.08, 0.1]) : [1.3, 0.2],
            armR: t >= muistakaa ? [-1.2, -0.9 + Math.sin(t * 18) * 0.4] : [1.2, 0.4],
            eyes: 'dot', mouth: t >= muistakaa ? 'open' : 'smile', blush: 0.5, look: -1, bob: Math.abs(Math.sin(step * Math.PI * 3)) * 12 + beat.pulse(t) * 6,
            hold: pointing ? (c, [l]) => {
                const lt = [(target[0] - mx) / s, (target[1] - feet) / s];
                const dx = lt[0] - l[0], dy = lt[1] - l[1], len = Math.hypot(dx, dy);
                const reach = Math.min(len - 40 / s, 600 / s) * (1 - tapP * 0.06);
                const tip = [l[0] + (dx / len) * reach, l[1] + (dy / len) * reach];
                inkLine(c, [l, tip], t, 24770, { width: 12 });
                inkLine(c, [l, tip], t, 24770, { color: '#C98A4E', width: 6, amp: 0 });
            } : null,
        });
        if (pointing) taps.filter((b) => b >= kwh - 0.3).forEach((b, i) => {
            const p = span(t, b, b + 0.5); if (p <= 0 || p >= 1) return;
            const [tx, ty] = b < kw ? [TX + 100, 620] : [TX + 100, 1050];
            for (let k = 0; k < 5; k++) { ctx.globalAlpha = 1 - p; blob(ctx, tx + Math.cos(k * 1.3 + i) * 70 * p, ty + Math.sin(k * 1.3 + i) * 50 * p, 10 + p * 14, 8 + p * 10, t, 24780 + k, { fill: '#F4F1E6', stroke: null }); ctx.globalAlpha = 1; }
            sfx(ctx, 'TAP', tx + 160, ty - 110, 74, b, t, { color: '#FFFFFF', rot: i % 2 ? 0.12 : -0.12, dur: 0.35 });
        });
        ctx.restore();
    },
});

// ---------- C6: dance break, instrumental (109.70–112.42) ----------
function vc2_riser(ctx, t, y) {
    box(ctx, 50, y - 8, 980, 40, 8, t, 24800, { fill: '#C98A4E' });
    box(ctx, 70, y + 32, 940, 300, 4, t, 24801, { fill: '#8E5A34' });
    for (let k = 0; k < 6; k++) { ctx.globalAlpha = 0.5 + 0.5 * Math.sin(t * 8 + k); blob(ctx, 140 + k * 160, y + 70, 12, 12, t, 24802 + k, { fill: k % 2 ? C.gold : '#FFF3B0', width: 3 }); ctx.globalAlpha = 1; }
}
vscene({
    name: 'vc2_tanssi', start: 109.70, end: 112.42,
    draw(ctx, t) {
        const beats = vc2_beatsIn(109.6, 112.5);
        const bi = beat.index(t);
        const angle = Math.floor(bi / 2) % 3;
        const cam = [{ z: 1.0, x: 0, y: 0 }, { z: 1.12, x: 110, y: 70 }, { z: 1.1, x: -110, y: 50 }][angle];
        ctx.save();
        vv2_cam(ctx, { zoom: cam.z * (1 + 0.06 * punch(t, beats, 8)), ax: 540, ay: 1000, sx: 540 + cam.x, sy: 1000 + cam.y, rot: (bi % 2 ? 1 : -1) * 0.02 * beat.pulse(t) });
        vc2_stage(ctx, t, { alarm: 0.6, gold: 0.5 + 0.5 * (bi % 2), beacons: [[200, 470, 1.0], [880, 470, 1.0]] });
        // disco ball
        const dx = 540, dy = 520;
        inkLine(ctx, [[dx, 250], [dx, dy - 66]], t, 24820, { width: 5 });
        blob(ctx, dx, dy, 68, 68, t, 24821, { fill: '#C9D3E3', width: 5 });
        for (let k = 0; k < 8; k++) { const a = k * 0.8 + t * 2; ctx.globalAlpha = 0.6; blob(ctx, dx + Math.cos(a) * 34, dy + Math.sin(a) * 26, 11, 9, t, 24822 + k, { fill: '#fff', stroke: null }); ctx.globalAlpha = 1; }
        for (let k = 0; k < 18; k++) { const a = k * 0.4 + t * 1.5, r = 160 + (k % 4) * 110; ctx.globalAlpha = 0.5 + 0.5 * beat.pulse(t); starShape(ctx, dx + Math.cos(a) * r * 1.1, dy + 420 + Math.sin(a) * r * 1.2, 8, t, 24830 + k, '#FFF3B0'); ctx.globalAlpha = 1; }
        // the four quarter bars dance on a riser behind Mä
        vc2_riser(ctx, t, 1000);
        vc2_quarters(ctx, t, [205, 350, 730, 875], 1000, { w: 88, tagScale: 0.72 });
        const moves = [
            { armL: [-1.3, -0.2], armR: [-1.3, -0.2], legL: 0.3, legR: -0.3, lean: 0 },
            { armL: [0.3, -1.6], armR: [-1.0, -0.5], legL: 0.05, legR: -0.45, lean: 0.12 },
            { armL: [-0.2, 0.0], armR: [-0.2, 0.0], legL: 0.35, legR: -0.05, lean: -0.1 },
            { armL: [-1.0, -0.5], armR: [0.3, -1.6], legL: 0.45, legR: -0.05, lean: -0.12 },
        ];
        drawMa(ctx, 540, 1430, 1.3, t, { ...moves[((bi % 4) + 4) % 4], bob: beat.pulse(t) * 34, eyes: bi % 4 === 0 ? 'star' : 'closed', mouth: 'open', blush: 1 });
        vp_curtains(ctx, t);
        ctx.restore();
        beats.forEach((b, i) => { if (i % 2 === 0) { const j = (i / 2) % 4; sfx(ctx, ['TSIH!', 'BUM!', 'TSAK!', 'BUM!'][j], [290, 790, 300, 780][j], [700, 720, 880, 860][j], 110, b, t, { color: [C.gold, C.high, C.low, '#fff'][j], rot: j % 2 ? 0.12 : -0.12, dur: 0.4 }); } });
    },
});

// ---------- C7: "mä elän vartin kerrallaan" stage hook, flash out (112.42–117.00) ----------
// The bars wave on the riser; on "kerrallaan" Mä leaps high into the frame, confetti shoots up.
vscene({
    name: 'vc2_koukku', start: 112.42, end: 117.00,
    draw(ctx, t) {
        const vartin = word('vartin', 113.02).s, kerrallaan = word('kerrallaan', 113.33).s;
        const downs = vc2_downsIn(112.2, 117.0);
        const pull = ease.inOut(span(t, kerrallaan + 0.6, 116.9));
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1.08, 0.97, pull) * (1 + 0.05 * punch(t, [112.42, vartin, kerrallaan, ...downs], 6)), ax: 540, ay: 1000, rot: Math.sin(t * 1.5) * 0.012 * pull });
        vc2_stage(ctx, t, { alarm: 1 - span(t, kerrallaan, kerrallaan + 0.5), gold: span(t, kerrallaan, kerrallaan + 0.5) });
        vc2_riser(ctx, t, 1000);
        vc2_quarters(ctx, t, [205, 350, 730, 875], 1000, { w: 88, tagScale: 0.72, wave: t >= kerrallaan ? (t - kerrallaan) * 9 : null });
        // Mä: dances, leaps on "kerrallaan" with a big star pose, then dances on
        const jt = t - kerrallaan;
        const air = jt >= 0 && jt < 0.75 ? Math.sin(Math.PI * jt / 0.75) : 0;
        const land = jt >= 0.75 ? Math.exp(-(jt - 0.75) * 9) : 0;
        if (jt >= 0 && jt < 1.6) drawMa(ctx, 540, 1430 - air * 360, 1.25, t, { armL: [-1.2, -0.3], armR: [-1.2, -0.3], legL: 0.32 + air * 0.2, legR: -0.32 - air * 0.2, eyes: 'star', mouth: 'open', blush: 1, bob: -land * 30 + beat.pulse(t) * 16 });
        else c2_danceMa(ctx, t, 540, 1430, 1.25, jt > 0 ? { eyes: 'star' } : {});
        // confetti shoots up from the stage floor and rains down
        if (jt >= 0) for (let k = 0; k < 70; k++) {
            const side = k % 2 ? 1 : -1;
            const x = 540 + side * (120 + hash(24850 + k) * 420) * Math.min(1, jt * 1.6) + Math.sin(jt * 3 + k) * 30;
            const y = 1350 - (500 + hash(24900 + k) * 800) * Math.min(1, jt * 1.8) + jt * jt * 240;
            if (y > 1460 || y < 420) continue;
            ctx.save(); ctx.translate(x, y); ctx.rotate(jt * 6 + k);
            box(ctx, -10, -6, 20, 12, 2, t, 24860 + k, { fill: [C.high, C.gold, C.low, '#8E6BD6', '#4FA3D8'][k % 5], width: 2, amp: 0.3 });
            ctx.restore();
        }
        vp_curtains(ctx, t);
        ctx.restore();
        sfx(ctx, 'BÄM!', 290, 880, 150, kerrallaan + 0.3, t, { color: C.gold });
        downs.filter((d) => d > kerrallaan + 1.0).forEach((d, i) => sfx(ctx, i % 2 ? 'HEP!' : 'HOI!', i % 2 ? 760 : 320, 760, 100, d, t, { color: i % 2 ? C.low : '#fff', rot: i % 2 ? 0.12 : -0.12, dur: 0.45 }));
        flash(ctx, span(t, 116.75, 116.98) * 0.92);
    },
});
