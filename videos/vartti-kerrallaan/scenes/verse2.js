// Verse 2, 69.70–91.28 s: a mild autumn and full reservoirs -> the hydrological balance tips ->
// Forsmark in maintenance and Fenno-Skan cut -> wind forecast as a horoscope -> a flat wind
// production chart -> "Tuuli, puhalla mulle vielä".
// Seeds 3000–3999. Every top-level name starts with v2_.

meterKey(70.0, 5); meterKey(74.8, 5); meterKey(75.6, 15); meterKey(78.7, 17); meterKey(79.7, 30);
meterKey(83.8, 30); meterKey(85.0, 25); meterKey(89.0, 25); meterKey(90.2, 12);

// Adds points along each edge so smoothClosed keeps a polygon's corners instead of turning it into a blob.
function v2_dense(pts, step = 40) {
    const out = [];
    for (let i = 0; i < pts.length; i++) {
        const [x0, y0] = pts[i], [x1, y1] = pts[(i + 1) % pts.length];
        const n = Math.max(1, Math.round(Math.hypot(x1 - x0, y1 - y0) / step));
        for (let k = 0; k < n; k++) out.push([lerp(x0, x1, k / n), lerp(y0, y1, k / n)]);
    }
    return out;
}
const v2_poly = (ctx, pts, t, seed, o) => shape(ctx, v2_dense(pts), t, seed, o);
const v2_beatsIn = (a, b) => BEATS.filter((x) => x >= a && x < b);
// Head centre of Mä (no lean, no tilt): used to put a scarf, puffed cheeks or glowing eyes on her.
const v2_head = (x, feetY, s, bob = 0) => [x, feetY + s * (-262 - bob - 64)];

function v2_rain(ctx, t, amount, seed = 3000, { n = 90, color = '#DCE6F0' } = {}) {
    if (amount <= 0) return;
    ctx.save(); ctx.globalAlpha = 0.65 * amount; ctx.strokeStyle = color; ctx.lineWidth = 3; ctx.lineCap = 'round';
    for (let i = 0; i < n; i++) {
        const sp = 1300 + hash(seed + i * 3) * 600;
        const x = ((hash(seed + i) * (W + 300) - t * 260) % (W + 300) + W + 300) % (W + 300) - 100;
        const y = ((hash(seed + i * 7) * (H + 200) + t * sp) % (H + 200)) - 100;
        ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x - 10, y + 34); ctx.stroke();
    }
    ctx.restore();
}

function v2_fish(ctx, x, y, s, t, seed, { dir = 1, wave = 0, sweat = false, color = '#F28C3A' } = {}) {
    ctx.save(); ctx.translate(x, y); ctx.scale(dir * s, s);
    shape(ctx, [[-46, 0], [-74, -22], [-70, 0], [-74, 22]], t, seed, { fill: color, width: 4, amp: 0.6 });
    blob(ctx, 0, 0, 52, 28, t, seed + 1, { fill: color, width: 4 });
    blob(ctx, 24, -6, 9, 9, t, seed + 2, { fill: '#fff', width: 3 });
    blob(ctx, 26, -6, 4, 4, t, seed + 3, { fill: INK, stroke: null });
    inkLine(ctx, [[30, 10], [40, 14], [48, 8]], t, seed + 4, { width: 3.5 });
    // a waving fin, like a little hand
    const a = -1.2 + Math.sin(wave) * 0.6;
    inkLine(ctx, [[-4, -18], [-4 + Math.cos(a) * 30, -18 + Math.sin(a) * 30]], t, seed + 5, { width: 12, color: INK });
    inkLine(ctx, [[-4, -18], [-4 + Math.cos(a) * 30, -18 + Math.sin(a) * 30]], t, seed + 5, { width: 6, color: '#F8B26A', amp: 0 });
    if (sweat) blob(ctx, 46, -30, 6, 9, t, seed + 6, { fill: '#9FD3F5', width: 2.5 });
    ctx.restore();
}

// ---------- the dam valley (used by S1 and the draining half of S2) ----------
// level 1 = water at the brim, 0 = empty. Sä sits in a deckchair on a chart floor in the valley.
function v2_damValley(ctx, t, { level = 1, rain = 1, sun = 0, damFace = 'happy', saPrice = 5, saFace = 'happy', saSweat = false, drain = 0 } = {}) {
    ctx.drawImage(wash('v2-autumn', '#B8C3CC', ['#9FB0BE', '#C9B79A', '#D9A877', '#A9B8C6']), 0, 0);
    if (sun > 0) { ctx.save(); ctx.globalAlpha = sun; ctx.drawImage(wash('v2-dry', '#F4D9A0', ['#F7C46B', '#F2A65A', '#F9E2B0']), 0, 0); ctx.restore(); }
    if (sun > 0.2) {
        ctx.save(); ctx.globalAlpha = sun;
        const r = 70 + beat.pulse(t) * 8;
        for (let k = 0; k < 10; k++) { const a = k * 0.628 + t * 0.6; inkLine(ctx, [[260 + Math.cos(a) * (r + 20), 170 + Math.sin(a) * (r + 20)], [260 + Math.cos(a) * (r + 60), 170 + Math.sin(a) * (r + 60)]], t, 3010 + k, { color: '#E8902A', width: 6 }); }
        blob(ctx, 260, 170, r, r, t, 3009, { fill: '#F7C13A' });
        ctx.restore();
    }
    // far hills with autumn trees
    blob(ctx, 320, 520, 520, 150, t, 3020, { fill: '#8C9B6A' });
    blob(ctx, 1500, 540, 640, 170, t, 3021, { fill: '#9AA46E' });
    for (let i = 0; i < 9; i++) {
        const x = 1180 + i * 85, y = 470 + (i % 3) * 18;
        inkLine(ctx, [[x, y + 40], [x, y + 80]], t, 3030 + i, { width: 8, color: '#6B4A2E' });
        blob(ctx, x, y + 10, 34, 42, t, 3040 + i, { fill: ['#E07A2E', '#D9532B', '#F2B42C'][i % 3], width: 4 });
    }
    // valley floor on the right
    box(ctx, 1100, 860, W + 200, 300, 0, t, 3050, { fill: '#8E9A58' });
    // reservoir: a lake between the left bank and the dam; the dry bed shows when the level falls
    const bankX = (y) => lerp(-80, 280, clamp((y - 330) / 560));
    v2_poly(ctx, [[bankX(890), 890], [1010, 890], [1010, 960], [-80, 960]], t, 3051, { fill: '#B48A5A' });
    for (let i = 0; i < 5; i++) { const x = 340 + i * 130; inkLine(ctx, [[x, 892], [x + 30, 905], [x + 10, 920], [x + 50, 935]], t, 3052 + i, { color: '#8A6640', width: 3 }); }
    const wy = lerp(890, 372, level);
    if (level > 0.01) {
        const pts = [[bankX(wy), wy]];
        for (let x = Math.ceil(bankX(wy) / 40) * 40; x < 1000; x += 40) pts.push([x, wy + Math.sin(x * 0.03 + t * 4) * 6]);
        pts.push([1002, wy], [1002, 892], [bankX(892), 892]);
        shape(ctx, pts, t, 3060, { fill: '#3D7FC0', width: 5, amp: 0.8 });
        for (let k = 1; k < 4; k++) { const yy = wy + k * 110; if (yy < 870) inkLine(ctx, [[bankX(yy) + 80 + k * 40, yy], [bankX(yy) + 280 + k * 40, yy]], t, 3061 + k, { color: '#6AA3D8', width: 4 }); }
        if (drain > 0) {
            ctx.save(); ctx.globalAlpha = drain;
            for (let k = 0; k < 4; k++) { const pts2 = []; for (let a = 0; a < 5; a += 0.25) pts2.push([640 + Math.cos(a + t * 8 + k * 1.57) * (10 + a * 18), Math.max(wy + 30, 850) + Math.sin(a + t * 8 + k * 1.57) * (4 + a * 5)]); inkLine(ctx, pts2, t, 3066 + k, { color: '#BFE3FF', width: 4, amp: 0.5 }); }
            ctx.restore();
        }
    }
    // the left bank, grassy
    v2_poly(ctx, [[-80, 330], [-80, 960], [bankX(960), 960], [bankX(330) + 10, 330]], t, 3058, { fill: '#7E9455' });
    // fish: wave in deep water, flop on the dry bed when it is empty
    for (let k = 0; k < 3; k++) {
        const deep = wy < 760;
        const fx = 400 + k * 210, fy = deep ? Math.min(840, wy + 120 + k * 80 + Math.sin(t * 2 + k) * 10) : 872 - Math.abs(Math.sin(t * 9 + k)) * 30;
        v2_fish(ctx, fx + (deep ? Math.sin(t * 1.3 + k) * 30 : 0), fy, 0.9, t, 3070 + k * 10, { dir: k % 2 ? -1 : 1, wave: t * 9 + k, sweat: !deep, color: ['#F28C3A', '#E9C23A', '#E9746A'][k] });
    }
    // the dam wall with a face
    v2_poly(ctx, [[995, 330], [1110, 330], [1290, 900], [985, 900]], t, 3090, { fill: '#C9CCD0', width: 6 });
    for (const yy of [460, 600, 740]) inkLine(ctx, [[1000, yy], [1100 + (yy - 330) * 0.3, yy]], t, 3091 + yy, { color: '#A5AAB0', width: 3 });
    const fx = 1110, fyy = 520;
    for (const s of [-1, 1]) {
        if (damFace === 'happy') inkLine(ctx, [[fx + s * 34 - 12, fyy + 4], [fx + s * 34, fyy - 8], [fx + s * 34 + 12, fyy + 4]], t, 3095 + s, { width: 5 });
        else { blob(ctx, fx + s * 34, fyy, 15, 18, t, 3095 + s, { fill: '#fff', width: 4 }); blob(ctx, fx + s * 34, fyy + 4, 6, 8, t, 3097 + s, { fill: INK, stroke: null }); inkLine(ctx, [[fx + s * 34 - 14, fyy - 26 + s * 5], [fx + s * 34 + 14, fyy - 26 - s * 5]], t, 3099 + s, { width: 4 }); }
    }
    if (damFace === 'happy') inkLine(ctx, [[fx - 26, fyy + 50], [fx, fyy + 66], [fx + 26, fyy + 50]], t, 3101, { width: 5 });
    else inkLine(ctx, [[fx - 24, fyy + 62], [fx - 8, fyy + 54], [fx + 8, fyy + 62], [fx + 24, fyy + 54]], t, 3101, { width: 5 });
    // brim: water trickles over the top
    if (level > 0.94) for (let k = 0; k < 3; k++) { const p = (t * 1.4 + k * 0.33) % 1; blob(ctx, 1100 + p * 120, 340 + p * 420, 7, 10, t, 3102 + k, { fill: '#6AA3D8', width: 2.5 }); }
    // Sä in a deckchair under a beach umbrella, on a chart floor
    const sx = 1500, fy = 880;
    chartFloor(ctx, t, 1310, 1680, fy, { values: [3, 4, 6, 5, 2, 4, 7], barW: 34, gap: 22, skip: [3], ticks: [[1330, '06'], [1660, '18']], seed: 3110 });
    inkLine(ctx, [[1690, fy], [1700, 470]], t, 3120, { width: 8 });
    shape(ctx, [[1520, 500], [1700, 420], [1860, 520], [1700, 480]], t, 3121, { fill: sun > 0.5 ? '#F2B42C' : '#4FA3D8', width: 5 });
    inkLine(ctx, [[1410, fy], [1450, fy - 90]], t, 3122, { width: 7, color: '#8A5A32' });
    inkLine(ctx, [[1600, fy], [1560, fy - 110]], t, 3123, { width: 7, color: '#8A5A32' });
    const relax = Math.sin(t * 2.2) * 0.04;
    ctx.save(); ctx.translate(sx, fy - 70); ctx.rotate(-0.22 + relax);
    shape(ctx, [[-90, 0], [70, 0], [110, -170], [-20, -190]], t, 3124, { fill: '#F5F1E6', width: 5 });
    for (const yy of [-40, -100, -150]) inkLine(ctx, [[-80 + (-yy) * 0.35, yy], [76 + (-yy) * 0.2, yy]], t, 3125 + yy, { color: '#D9532B', width: 12, amp: 0.6 });
    drawSa(ctx, 0, -4, 112, 110 + saPrice * 9, t, { price: saPrice, face: saFace, sweat: saSweat, legs: false, armsUp: saFace === 'happy' ? 0.9 : 0.2, bob: beat.pulse(t) * 6, tagScale: 0.8 });
    ctx.restore();
}

// ---------- S1: "Meil oli leuto syksy ja vettä tekoaltaissa" (69.70–73.18) ----------
scene({
    name: 'v2_syksy', start: 69.70, end: 73.18,
    draw(ctx, t) {
        const vetta = word('vettä', 71.6).s, altaissa = word('tekoaltaissa', 72.2).s;
        const downs = v2_beatsIn(69.7, 73.2).filter((b) => DOWNBEATS.includes(b));
        const push = ease.inOut(span(t, 69.7, 73.18));
        camera(ctx, { zoom: lerp(1.16, 1.02, push) * (1 + 0.035 * punch(t, downs)), x: lerp(120, -10, push), y: lerp(30, 0, push) });
        const level = lerp(0.82, 1, ease.back(span(t, vetta, vetta + 0.4)));
        v2_damValley(ctx, t, { level, rain: 1 });
        // a fish leaps out on "tekoaltaissa"
        if (t >= altaissa && t < altaissa + 0.9) {
            const p = span(t, altaissa, altaissa + 0.9);
            v2_fish(ctx, lerp(520, 760, p), 400 - Math.sin(p * Math.PI) * 260, 1.1, t, 3130, { wave: t * 14, color: '#E9C23A' });
        }
        // falling autumn leaves
        for (let i = 0; i < 12; i++) {
            const p = (t * 0.35 + hash(3140 + i)) % 1;
            const x = hash(3150 + i) * W + Math.sin(t * 2 + i) * 60, y = -40 + p * (H + 80);
            ctx.save(); ctx.translate(x, y); ctx.rotate(t * 3 + i);
            blob(ctx, 0, 0, 16, 9, t, 3160 + i, { fill: ['#E07A2E', '#D9532B', '#F2B42C'][i % 3], width: 3 });
            ctx.restore();
        }
        v2_rain(ctx, t, 1);
        sfx(ctx, 'BLUB!', 420, 300, 110, vetta, t, { color: '#9FD3F5' });
        sfx(ctx, 'PLOP!', 760, 200, 100, altaissa + 0.15, t, { color: C.gold, rot: 0.1 });
    },
});

// ---------- S2: "mut hydrologinen tase kääntyi, ja nyt ollaan pulassa" (73.18–77.05) ----------
function v2_scale(ctx, t, ang, { weightDrop = 0, dropsGone = 0, tipT = 1e9 } = {}) {
    ctx.drawImage(wash('v2-tase', '#EFE0C4', ['#F3D7A6', '#E8CBA0', '#F6E8CE', '#DDBB92']), 0, 0);
    floorBand(ctx, t, 860, '#B98656', '#946640', 3200);
    const px = 960, py = 270, L = 440;
    // stand
    v2_poly(ctx, [[px - 160, 900], [px + 160, 900], [px + 60, 830], [px - 60, 830]], t, 3210, { fill: '#C9A24A' });
    box(ctx, px - 22, py, 44, 560, 10, t, 3211, { fill: '#D8B55A' });
    // beam
    const ends = [-1, 1].map((s) => [px + s * Math.cos(ang) * L, py + s * Math.sin(ang) * L]);
    ctx.save(); ctx.translate(px, py); ctx.rotate(ang);
    box(ctx, -L - 20, -16, 2 * L + 40, 32, 14, t, 3212, { fill: '#E5C25E' });
    ctx.restore();
    // the scale's face on the pivot plate
    blob(ctx, px, py, 58, 58, t, 3213, { fill: '#F2D27A' });
    const shocked = t >= tipT;
    for (const s of [-1, 1]) {
        if (shocked) { blob(ctx, px + s * 20, py - 6, 11, 13, t, 3214 + s, { fill: '#fff', width: 3 }); blob(ctx, px + s * 20, py - 4, 4, 5, t, 3216 + s, { fill: INK, stroke: null }); }
        else blob(ctx, px + s * 20, py - 6, 5, 7, t, 3214 + s, { fill: INK, stroke: null });
    }
    if (shocked) blob(ctx, px, py + 26, 10, 12, t, 3218, { fill: '#7A2E2E', width: 3 });
    else inkLine(ctx, [[px - 14, py + 22], [px, py + 30], [px + 14, py + 22]], t, 3218, { width: 4 });
    // pans hang straight down from the ends
    const pans = ends.map(([ex, ey], k) => {
        const by = ey + 250;
        inkLine(ctx, [[ex, ey], [ex - 120, by]], t, 3220 + k, { width: 4 });
        inkLine(ctx, [[ex, ey], [ex + 120, by]], t, 3222 + k, { width: 4 });
        v2_poly(ctx, [[ex - 150, by], [ex + 150, by], [ex + 110, by + 50], [ex - 110, by + 50]], t, 3224 + k, { fill: '#E5C25E' });
        return [ex, by];
    });
    // left pan: a heap of water drops with little faces (they fly off when it flips)
    const [lx, ly] = pans[0];
    for (let i = 0; i < 7; i++) {
        const row = i < 4 ? 0 : i < 6 ? 1 : 2, col = i < 4 ? i - 1.5 : i < 6 ? i - 4.5 : 0;
        let dx = lx + col * 62, dy = ly - 34 - row * 58;
        if (dropsGone > 0) { const p = clamp(dropsGone * 1.2 - i * 0.04); dx += (col * 120 - 160) * p; dy -= Math.sin(p * Math.PI) * 300 + p * p * -900; }
        if (dy > H + 60) continue;
        const bob = Math.sin(t * 8 + i) * 4;
        shape(ctx, [[dx, dy - 40 + bob], [dx + 26, dy + bob], [dx + 22, dy + 18 + bob], [dx, dy + 28 + bob], [dx - 22, dy + 18 + bob], [dx - 26, dy + bob]], t, 3230 + i, { fill: '#4C9BE0', width: 4 });
        blob(ctx, dx - 8, dy + 6 + bob, 3, 4, t, 3240 + i, { fill: INK, stroke: null });
        blob(ctx, dx + 8, dy + 6 + bob, 3, 4, t, 3250 + i, { fill: INK, stroke: null });
    }
    // right pan: the heavy iron weight drops in from the sky
    const [rx, ry] = pans[1];
    if (weightDrop > 0) {
        const wy = lerp(-300, ry, ease.in(clamp(weightDrop)));
        v2_poly(ctx, [[rx - 110, wy], [rx + 110, wy], [rx + 80, wy - 170], [rx - 80, wy - 170]], t, 3260, { fill: '#4A4F5A', width: 6 });
        box(ctx, rx - 40, wy - 220, 80, 60, 30, t, 3261, { fill: null, width: 14 });
        ctx.globalAlpha = 0.3; box(ctx, rx - 70, wy - 150, 30, 120, 10, t, 3262, { fill: '#fff', stroke: null }); ctx.globalAlpha = 1;
    }
}

scene({
    name: 'v2_tase', start: 73.18, end: 77.05,
    draw(ctx, t) {
        const tase = word('tase', 74.35).s, tip = 74.81, nyt = DOWNBEATS.find((d) => d > 75.0 && d < 75.5), pulassa = word('pulassa', 76.1).s;
        if (t < nyt) {
            const p = punch(t, [tip], 5);
            const sh = shake(t, p * 16, 3);
            camera(ctx, { zoom: lerp(1.0, 1.08, span(t, 73.18, nyt)) * (1 + 0.05 * p), x: sh.x, y: sh.y - 20 });
            const flip = ease.back(span(t, tip, tip + 0.32));
            const ang = t < tip ? -0.16 + Math.sin(t * 5) * 0.03 : lerp(-0.16, 0.36, flip);
            v2_scale(ctx, t, ang, { weightDrop: span(t, tase, tip), dropsGone: span(t, tip, tip + 0.9), tipT: tip });
            sfx(ctx, 'KLONK!', 1420, 260, 150, tip, t, { color: C.gold, dur: 0.6 });
            sfx(ctx, '?!', 960, 140, 90, tip + 0.1, t, { color: '#fff', dur: 0.4 });
            return;
        }
        // the reservoir drains; Sä grows orange and starts sweating
        const p = punch(t, [nyt, pulassa], 6);
        camera(ctx, { zoom: lerp(1.15, 1.02, ease.out(span(t, nyt, nyt + 0.5))) * (1 + 0.03 * p), x: lerp(-60, 0, span(t, nyt, 77)) });
        const lv = lerp(0.97, 0.06, ease.inOut(span(t, nyt, 76.7)));
        const v = meterValue(t);
        v2_damValley(ctx, t, { level: lv, rain: 0, sun: span(t, nyt, nyt + 0.4), damFace: 'worried', saPrice: v, saFace: t >= pulassa ? 'worried' : 'dots', saSweat: t >= pulassa, drain: 1 - span(t, 76.5, 76.8) });
        [0, 1, 2].forEach((k) => sfx(ctx, 'GLUG', 560 + k * 140, 640 - k * 60, 80, nyt + 0.1 + k * 0.44, t, { color: '#9FD3F5', rot: k % 2 ? 0.12 : -0.1, dur: 0.5 }));
        sfx(ctx, 'HUPS!', 1500, 380, 110, pulassa, t, { color: C.mid });
    },
});

// ---------- S3: "Forsmark on huollossa ja Fenno-Skan on poikki" (77.05–80.26) ----------
function v2_plant(ctx, t, ox, oy, sc = 1) {
    ctx.save(); ctx.translate(ox, oy); ctx.scale(sc, sc);
    // reactor building with a dome, turbine hall, scaffolding over everything
    box(ctx, 250, 230, 380, 260, 8, t, 3300, { fill: '#D6DCE3' });
    for (let k = 0; k < 5; k++) box(ctx, 280 + k * 68, 280, 36, 46, 4, t, 3301 + k, { fill: '#9DB3C8', width: 3 });
    box(ctx, -40, 120, 280, 370, 12, t, 3310, { fill: '#F2F4F7' });
    blob(ctx, 100, 120, 140, 72, t, 3311, { fill: '#F2F4F7' });
    box(ctx, -38, 116, 276, 30, 0, t, 3312, { fill: '#F2F4F7', stroke: null });
    // sleeping face
    for (const s of [-1, 1]) inkLine(ctx, [[100 + s * 48 - 16, 250], [100 + s * 48, 262], [100 + s * 48 + 16, 250]], t, 3313 + s, { width: 5 });
    const snore = 0.6 + 0.4 * Math.sin(t * 3.2);
    blob(ctx, 100, 320, 14 * snore + 6, 12 * snore + 6, t, 3315, { fill: '#7A2E2E', width: 4 });
    // scaffolding grid
    for (let x = -60; x <= 640; x += 70) inkLine(ctx, [[x, 70], [x, 500]], t, 3320 + x, { color: '#A0703A', width: 6, amp: 0.8 });
    for (let y = 120; y <= 480; y += 90) {
        inkLine(ctx, [[-70, y], [650, y]], t, 3330 + y, { color: '#A0703A', width: 6, amp: 0.8 });
        box(ctx, -70, y - 10, 720, 12, 3, t, 3340 + y, { fill: '#D9A24E', width: 3, amp: 0.5 });
    }
    // crane with a swinging hook
    inkLine(ctx, [[720, 500], [720, -40]], t, 3350, { color: '#E9B62C', width: 18 });
    inkLine(ctx, [[560, -30], [1000, -30]], t, 3351, { color: '#E9B62C', width: 14 });
    const sw = Math.sin(t * 2.6) * 0.25, hx = 930 + Math.sin(sw) * 200, hy = -30 + Math.cos(sw) * 200;
    inkLine(ctx, [[930, -30], [hx, hy]], t, 3352, { width: 3 });
    inkLine(ctx, [[hx, hy], [hx, hy + 24], [hx - 14, hy + 30]], t, 3353, { width: 5 });
    // ground + a traffic cone
    box(ctx, -300, 490, 1400, 260, 0, t, 3360, { fill: '#7E8C6A' });
    v2_poly(ctx, [[460, 640], [560, 640], [528, 520], [492, 520]], t, 3361, { fill: '#F2742C' });
    inkLine(ctx, [[480, 590], [540, 590]], t, 3362, { color: '#fff', width: 10, amp: 0.5 });
    box(ctx, 440, 632, 140, 20, 6, t, 3363, { fill: '#F2742C' });
    ctx.restore();
}
function v2_cablePanel(ctx, t, x0, snapT) {
    // sea cutaway between two shores; the cable lies on the seabed
    ctx.drawImage(wash('v2-sea', '#A9C6DE', ['#8FB4D6', '#C2D6E6', '#9EC0DC']), 0, 0);
    box(ctx, x0 - 40, 470, W - x0 + 80, 600, 0, t, 3400, { fill: '#2F6FA6' });
    for (let k = 0; k < 4; k++) { const pts = []; for (let x = x0; x <= W + 20; x += 40) pts.push([x, 500 + k * 80 + Math.sin(x * 0.02 + t * 3 + k) * 6]); inkLine(ctx, pts, t, 3401 + k, { color: '#4C8BC0', width: 4, amp: 0.4 }); }
    box(ctx, x0 - 40, 790, W - x0 + 80, 300, 0, t, 3406, { fill: '#C9A46A' });
    v2_poly(ctx, [[x0 - 40, 420], [x0 + 190, 430], [x0 + 270, 800], [x0 - 40, 800]], t, 3407, { fill: '#7E8C6A' });
    v2_poly(ctx, [[W + 40, 430], [W - 220, 440], [W - 290, 800], [W + 40, 800]], t, 3408, { fill: '#8E9A6A' });
    // converter halls on both shores (no flags)
    box(ctx, x0 + 40, 360, 120, 70, 6, t, 3409, { fill: '#D6DCE3' });
    box(ctx, W - 190, 380, 120, 70, 6, t, 3410, { fill: '#D6DCE3' });
    // the cable
    const L0 = [x0 + 200, 430], L1 = [x0 + 260, 790], R1 = [W - 280, 790], R0 = [W - 210, 445];
    const mid = (L1[0] + R1[0]) / 2;
    const snapped = t >= snapT, rec = snapped ? ease.out(span(t, snapT, snapT + 0.4)) : 0;
    const left = [L0, L1, [mid - 4 - rec * 60, 790 - rec * 40]], right = [[mid + 4 + rec * 60, 790 - rec * 40], R1, R0];
    for (const [pts, sd] of [[left, 3411], [right, 3412]]) {
        inkLine(ctx, pts, t, sd, { width: 30 });
        inkLine(ctx, pts, t, sd, { color: '#3A3A44', width: 20, amp: 0 });
        inkLine(ctx, pts, t, sd, { color: snapped ? '#55555F' : '#E9B62C', width: 6, amp: 0 });
    }
    if (!snapped || t < snapT + 0.05) {
        // energy pulses travel along the whole cable
        for (let k = 0; k < 6; k++) {
            const p = (t * 0.6 + k / 6) % 1;
            const x = lerp(L1[0], R1[0], p);
            blob(ctx, x, 790, 14, 14, t, 3413 + k, { fill: '#FFF3B0', width: 3 });
        }
    } else {
        // sparks from both broken ends
        for (let k = 0; k < 14; k++) {
            const a = hash(3420 + k) * Math.PI * 2, r = ((t - snapT) * 300 + hash(3440 + k) * 80) % 120;
            const side = k % 2 ? 1 : -1;
            const sx = mid + side * (4 + rec * 60), sy = 750;
            inkLine(ctx, [[sx + Math.cos(a) * r * 0.4, sy + Math.sin(a) * r * 0.4], [sx + Math.cos(a) * r, sy + Math.sin(a) * r]], t, 3460 + k, { color: k % 3 ? C.gold : '#fff', width: 5 });
        }
    }
}
scene({
    name: 'v2_forsmark', start: 77.05, end: 80.26,
    draw(ctx, t) {
        const huollossa = word('huollossa', 77.8).s, fenno = word('Fenno-Skan', 78.66).s, poikki = word('poikki', 79.6).s;
        const snap = BEATS.find((b) => b >= poikki - 0.02);
        const slide = ease.out(span(t, fenno, fenno + 0.3));
        const p = punch(t, [77.05, huollossa, snap], 6);
        const sh = shake(t, punch(t, [snap], 5) * 14, 7);
        ctx.save();
        camera(ctx, { zoom: 1 + 0.04 * p, x: sh.x, y: sh.y });
        // left: the sleeping plant under scaffolding
        ctx.drawImage(wash('v2-coast', '#C7CFD6', ['#B5C2CE', '#D7DDE2', '#AFC0CF']), 0, 0);
        v2_plant(ctx, t, lerp(250, 160, slide), lerp(250, 330, slide), lerp(1.3, 1, slide));
        // "Zzz" from the plant, the snore rhythm on the beats
        for (let k = 0; k < 3; k++) { const zp = ((t - 77.05) * 0.9 + k * 0.33) % 1; setFont(ctx, 46 + zp * 30, { weight: 800 }); ctx.globalAlpha = 1 - zp; ctx.fillStyle = '#5A6A80'; ctx.textAlign = 'center'; ctx.fillText('z', lerp(360, 160, slide) + 260 + zp * 90, 420 - zp * 160); ctx.globalAlpha = 1; }
        // right: the sea cable, wiped in on "Fenno-Skan"
        if (slide > 0) {
            const xe = lerp(W + 200, 900, slide);
            ctx.save(); ctx.beginPath(); ctx.moveTo(xe + 120, -20); ctx.lineTo(W + 40, -20); ctx.lineTo(W + 40, H + 20); ctx.lineTo(xe - 40, H + 20); ctx.closePath(); ctx.clip();
            v2_cablePanel(ctx, t, xe, snap);
            ctx.restore();
            inkLine(ctx, [[xe + 120, -20], [xe - 40, H + 20]], t, 3480, { width: 14 });
        }
        ctx.restore();
        // Sä in front: orange next to the plant, then hops to the middle and turns red when the cable snaps
        const hop = ease.inOut(span(t, fenno, fenno + 0.4));
        const sx = lerp(1300, 920, hop), lift = Math.sin(hop * Math.PI) * 120;
        const v = meterValue(t);
        const grow = t >= snap ? Math.exp(-(t - snap) * 7) : 0;
        chartFloor(ctx, t, sx - 170, sx + 170, 880, { values: [12, 14, 0, 18, 16], barW: 40, gap: 30, skip: [2], ticks: [[sx - 150, '18'], [sx + 150, '21']], seed: 3490 });
        drawSa(ctx, sx, 880 - lift, 120, 100 + v * 9, t, {
            price: v, face: t >= snap ? 'smug' : t >= huollossa ? 'dots' : 'happy', crown: t >= snap, squash: grow * 0.8 + beat.pulse(t) * 0.25,
            armsUp: t >= snap ? 1 : 0.3, bob: beat.pulse(t) * 10,
        });
        sfx(ctx, 'NAPS!', 1420, 330, 160, snap, t, { color: C.high, dur: 0.75 });
        sfx(ctx, 'KOPS', 520, 210, 80, huollossa, t, { color: C.gold, rot: 0.1, dur: 0.5 });
    },
});

// ---------- S4: "mä luen tuuliennustetta kuin horoskooppii" (80.26–83.82) ----------
function v2_turbine(ctx, t, x, baseY, hubY, bl, rot, seed, { face = null, tower = true, scale = 1 } = {}) {
    if (tower) {
        shape(ctx, [[x - 22 * scale, baseY], [x + 22 * scale, baseY], [x + 9 * scale, hubY], [x - 9 * scale, hubY]], t, seed, { fill: '#F2F4F7', width: 5 * scale });
        box(ctx, x - 40 * scale, hubY - 22 * scale, 80 * scale, 40 * scale, 14 * scale, t, seed + 1, { fill: '#F2F4F7', width: 5 * scale });
    }
    for (let k = 0; k < 3; k++) {
        const a = rot + (k * Math.PI * 2) / 3, c = Math.cos(a), s = Math.sin(a);
        const pts = [[0, -10], [bl * 0.25, -16], [bl, -4], [bl, 4], [0, 10]].map(([u, v]) => [x + u * c * scale - v * s * scale, hubY + u * s * scale + v * c * scale]);
        shape(ctx, pts, t, seed + 2 + k, { fill: '#FBFBF7', width: 4.5 * scale, amp: 0.8 });
    }
    blob(ctx, x, hubY, 16 * scale, 16 * scale, t, seed + 6, { fill: '#D6DCE3', width: 4 * scale });
    if (face && tower) {
        const fy = hubY + 160 * scale;
        for (const s of [-1, 1]) {
            if (face === 'sleep') inkLine(ctx, [[x + s * 10 - 6, fy], [x + s * 10 + 6, fy]], t, seed + 7 + s, { width: 4 });
            else blob(ctx, x + s * 10, fy, 4, 6, t, seed + 7 + s, { fill: INK, stroke: null });
        }
        if (face === 'happy') inkLine(ctx, [[x - 9, fy + 18], [x, fy + 26], [x + 9, fy + 18]], t, seed + 10, { width: 4 });
        else inkLine(ctx, [[x - 6, fy + 20], [x + 6, fy + 20]], t, seed + 10, { width: 4 });
    }
}
function v2_windArrow(ctx, t, x, y, a, len, seed) {
    const c = Math.cos(a), s = Math.sin(a);
    inkLine(ctx, [[x - c * len / 2, y - s * len / 2], [x + c * len / 2, y + s * len / 2]], t, seed, { color: '#F7EBC0', width: 6 });
    const hx = x + c * len / 2, hy = y + s * len / 2;
    inkLine(ctx, [[hx - c * 18 - s * 12, hy - s * 18 + c * 12], [hx, hy], [hx - c * 18 + s * 12, hy - s * 18 - c * 12]], t, seed + 1, { color: '#F7EBC0', width: 6 });
    // wind-barb feathers on the tail
    const tx = x - c * len / 2, ty = y - s * len / 2;
    for (let k = 0; k < 2; k++) inkLine(ctx, [[tx + c * k * 12, ty + s * k * 12], [tx + c * k * 12 - s * 16, ty + s * k * 12 + c * 16]], t, seed + 2 + k, { color: '#F7EBC0', width: 4 });
}
scene({
    name: 'v2_horoskooppi', start: 80.26, end: 83.82,
    draw(ctx, t) {
        const ennuste = word('tuuliennustetta', 80.9).s, kuin = word('kuin', 82.4).s, horo = word('horoskooppii', 82.74).s;
        const bx = 960, by = 740;
        const zoomIn = ease.inOut(span(t, kuin, horo + 0.3));
        const p = punch(t, [80.26, ennuste, horo], 6);
        ctx.save(); ctx.translate(bx, by); ctx.scale(lerp(1, 1.55, zoomIn) * (1 + 0.03 * p), lerp(1, 1.55, zoomIn) * (1 + 0.03 * p)); ctx.translate(-bx, -lerp(by, by - 40, zoomIn));
        ctx.drawImage(wash('v2-mystic', '#3A2A5E', ['#5A3A8A', '#2A2050', '#7A4A9A', '#2E3A6A']), -200, -200, W + 400, H + 400);
        for (let i = 0; i < 70; i++) { const x = hash(3500 + i) * W, y = hash(3600 + i) * 700; ctx.globalAlpha = 0.3 + 0.7 * Math.abs(Math.sin(t * 2.5 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, 3, 3); }
        ctx.globalAlpha = 1;
        // the star-sign wheel: twelve signs, each one a wind arrow; it clicks one sign per beat
        const cx = 960, cy = 380, R = 330;
        const steps = beat.after(80.26, t) + ease.back(clamp(beat.phase(t) * 4));
        const rot = steps * (Math.PI / 6) * 0.5;
        blob(ctx, cx, cy, R + 20, R + 20, t, 3700, { fill: '#2A1E48', width: 6 });
        blob(ctx, cx, cy, R, R, t, 3701, { fill: '#4A3478', width: 4 });
        blob(ctx, cx, cy, R * 0.55, R * 0.55, t, 3702, { fill: '#3A2A66', width: 4 });
        for (let k = 0; k < 12; k++) {
            const a = rot + (k * Math.PI) / 6;
            inkLine(ctx, [[cx + Math.cos(a) * R * 0.55, cy + Math.sin(a) * R * 0.55], [cx + Math.cos(a) * R, cy + Math.sin(a) * R]], t, 3710 + k, { color: '#C9A6F0', width: 3 });
            const am = a + Math.PI / 12, rr = R * 0.78;
            v2_windArrow(ctx, t, cx + Math.cos(am) * rr, cy + Math.sin(am) * rr, k * 2.1 + rot * 0.5, 40 + (k % 4) * 14, 3730 + k * 5);
        }
        starShape(ctx, cx, cy, 60 + beat.pulse(t) * 10, t, 3790, C.gold);
        // Mä the fortune teller behind a table
        const mx = 960, feet = 870, s = 1.08;
        const hover = Math.sin(t * 5) * 0.14;
        drawMa(ctx, mx, feet, s, t, { armL: [0.3 + hover, 0.9], armR: [0.3 - hover, 0.9], eyes: t >= horo ? 'star' : 'closed', mouth: t >= horo ? 'open' : 'o', blush: 0.8, bob: beat.pulse(t) * 6 });
        const [hx, hy] = v2_head(mx, feet, s, beat.pulse(t) * 6);
        shape(ctx, [[hx - 74, hy - 20], [hx - 60, hy - 66], [hx, hy - 84], [hx + 60, hy - 66], [hx + 74, hy - 20], [hx, hy - 44]], t, 3800, { fill: '#8E3AB0', width: 5 });
        blob(ctx, hx, hy - 52, 12, 14, t, 3801, { fill: '#2BD39A', width: 3 });
        // table with a starry cloth
        v2_poly(ctx, [[380, 780], [1540, 780], [1600, 1120], [320, 1120]], t, 3810, { fill: '#6A2E8E', width: 6 });
        for (let k = 0; k < 7; k++) starShape(ctx, 520 + k * 150, 860 + (k % 2) * 50, 14, t, 3811 + k, C.gold);
        // the crystal ball shows a turbine
        blob(ctx, bx, 790, 110, 24, t, 3820, { fill: '#C9A24A' });
        blob(ctx, bx, by - 20, 110, 110, t, 3821, { fill: '#BFE7F7', width: 6 });
        ctx.save(); ctx.beginPath(); ctx.arc(bx, by - 20, 103, 0, Math.PI * 2); ctx.clip();
        for (let k = 0; k < 3; k++) { ctx.globalAlpha = 0.35; blob(ctx, bx + Math.cos(t * 2 + k * 2) * 50, by - 20 + Math.sin(t * 1.7 + k) * 40, 70, 40, t, 3822 + k, { fill: '#E9D7FF', stroke: null }); }
        ctx.globalAlpha = 1;
        const appear = span(t, ennuste, ennuste + 0.5);
        if (appear > 0) { ctx.globalAlpha = appear; v2_turbine(ctx, t, bx, by + 90, by - 40, 62, t * 3, 3830, { face: 'happy', scale: 0.85 }); ctx.globalAlpha = 1; }
        ctx.restore();
        ctx.globalAlpha = 0.5; blob(ctx, bx - 50, by - 70, 26, 16, t, 3840, { fill: '#fff', stroke: null }); ctx.globalAlpha = 1;
        // sparkles around the ball on every beat
        const bi = beat.index(t);
        for (let k = 0; k < 6; k++) {
            const a = k * 1.05 + bi * 0.7, r = 160 + beat.pulse(t) * 50 + (k % 2) * 30;
            ctx.globalAlpha = 0.4 + beat.pulse(t) * 0.6;
            starShape(ctx, bx + Math.cos(a) * r, by - 20 + Math.sin(a) * r * 0.8, 12 + beat.pulse(t) * 10, t, 3850 + k, '#FFF3B0');
            ctx.globalAlpha = 1;
        }
        ctx.restore();
        sfx(ctx, 'HMMM…', 520, 220, 90, ennuste, t, { color: '#E9D7FF', dur: 1.2 });
        sfx(ctx, 'PLING!', 1380, 260, 120, horo, t, { color: C.gold });
    },
});

// ---------- S5: "Mä katson tuulivoiman tuotantoa Fingridin sivulta" (83.82–88.26) ----------
function v2_tumbleweed(ctx, t, x, y, r, seed) {
    const rot = -x / r;
    for (let k = 0; k < 5; k++) {
        ctx.save(); ctx.translate(x, y); ctx.rotate(rot + k * 0.7);
        shape(ctx, ellipsePts(0, 0, r * (0.6 + 0.1 * k), r * (0.9 - 0.08 * k), 14), t, seed + k, { fill: null, stroke: '#8A6A3A', width: 5, amp: 2.4 });
        ctx.restore();
    }
}
// A generic wind production line chart; `level` 0..1 lifts the line from flat.
function v2_windChart(ctx, t, x, y, w, h, { level = 0, seed = 3900, labels = true } = {}) {
    box(ctx, x, y, w, h, 10, t, seed, { fill: '#FBF6EC', width: 5 });
    const px0 = x + (labels ? 110 : 30), px1 = x + w - 30, py0 = y + 40, py1 = y + h - (labels ? 60 : 30);
    ctx.save(); ctx.setLineDash([8, 10]);
    for (let k = 0; k <= 2; k++) { const yy = lerp(py1, py0, k / 2); inkLine(ctx, [[px0, yy], [px1, yy]], t, seed + 1 + k, { color: '#D8CBB4', width: 3, amp: 0.4 }); }
    ctx.restore();
    if (labels) {
        setFont(ctx, 26, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
        ['0', '4000', '8000'].forEach((s, k) => ctx.fillText(s, px0 - 14, lerp(py1, py0, k / 2)));
        ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic'; ctx.fillText('MW', px0 - 84, py0 - 12);
        ctx.textAlign = 'center'; ['00', '06', '12', '18', '24'].forEach((s, k) => ctx.fillText(s, lerp(px0, px1, k / 4), py1 + 40));
    }
    inkLine(ctx, [[px0, py1], [px1, py1]], t, seed + 5, { width: 4 });
    inkLine(ctx, [[px0, py0], [px0, py1]], t, seed + 6, { width: 4 });
    const n = 48, vals = [];
    for (let i = 0; i < n; i++) {
        const flat = 0.03 + 0.012 * Math.sin(i * 0.9) + 0.008 * Math.sin(i * 2.3);
        const k = clamp(level * 1.4 - (1 - i / n) * 0.4);
        vals.push(lerp(flat, 0.55 + 0.25 * Math.sin(i * 0.35), k));
    }
    const pts = vals.map((v, i) => [lerp(px0, px1, i / (n - 1)), lerp(py1, py0, v)]);
    glowLine(ctx, pts, { color: '#2B9FD3', width: 7, glow: 14 });
    return { px0, px1, py0, py1, pts };
}
scene({
    name: 'v2_tuulivoima', start: 83.82, end: 88.26,
    draw(ctx, t) {
        const tuotantoa = word('tuotantoa', 85.36).s, fingrid = word('Fingridin', 86.67).s;
        const taps = v2_beatsIn(tuotantoa, 88.26);
        const tapPulse = punch(t, taps, 10);
        if (t < fingrid) {
            // wide: Mä at her laptop, the wind line lies flat; a tumbleweed rolls through the room
            camera(ctx, { zoom: lerp(1.0, 1.08, span(t, 83.82, fingrid)) * (1 + 0.03 * punch(t, [83.82, tuotantoa])) });
            ctx.drawImage(wash('v2-office', '#E9DFC9', ['#DCCFB0', '#F2E8D2', '#D9C6A3']), 0, 0);
            nightWindow(ctx, t, 1380, 140, 300, 260, 3950);
            floorBand(ctx, t, 820, '#B98656', '#946640', 3960);
            // laptop facing the viewer
            const ch = v2_windChart(ctx, t, 430, 250, 640, 400, { seed: 3970 });
            box(ctx, 410, 230, 680, 440, 18, t, 3980, { fill: null, width: 10 });
            shape(ctx, [[360, 690], [1140, 690], [1100, 666], [400, 666]], t, 3981, { fill: '#B5BDC6' });
            // desk
            box(ctx, 220, 690, 1500, 40, 8, t, 3982, { fill: '#A8703C' });
            box(ctx, 260, 730, 1420, 150, 6, t, 3983, { fill: '#8E5A34' });
            // Mä behind the desk, tapping the screen on the beats
            const tap = t >= tuotantoa ? tapPulse : 0;
            drawMa(ctx, 1250, 890, 1.1, t, {
                armL: [-0.15 + tap * 0.2, 0.15 + tap * 0.15], armR: [1.3, 0.2], eyes: 'dot', mouth: t >= tuotantoa ? 'flat' : 'o', look: -1, lean: -0.05, blush: 0.2,
            });
            box(ctx, 260, 730, 1420, 150, 6, t, 3983, { fill: '#8E5A34' }); // desk front hides her legs
            // tumbleweed across the floor
            const tw = span(t, 84.4, fingrid + 0.1);
            if (tw > 0 && tw < 1) v2_tumbleweed(ctx, t, lerp(W + 120, -160, tw), 940 - Math.abs(Math.sin(tw * 18)) * 50, 70, 3990);
            taps.forEach((b) => sfx(ctx, 'TAP', ch.px1 - 60, 330, 70, b, t, { color: '#fff', rot: 0.1, dur: 0.35 }));
            return;
        }
        // close: the flat line fills the frame; her finger taps it; the tumbleweed rolls along the line
        camera(ctx, { zoom: lerp(1.08, 1.0, ease.out(span(t, fingrid, fingrid + 0.4))) * (1 + 0.025 * tapPulse) });
        ctx.drawImage(wash('v2-office', '#E9DFC9', ['#DCCFB0', '#F2E8D2', '#D9C6A3']), 0, 0);
        box(ctx, 110, 60, 1600, 860, 30, t, 3985, { fill: '#2E3440', width: 8 });
        const ch = v2_windChart(ctx, t, 160, 110, 1500, 760, { seed: 3986 });
        const tw = span(t, fingrid + 0.2, 88.26);
        const lineY = ch.py1 - 40;
        if (tw > 0) v2_tumbleweed(ctx, t, lerp(ch.px1 + 60, ch.px0 - 200, tw), lineY - 60 - Math.abs(Math.sin(tw * 14)) * 60, 80, 3995);
        // the finger
        const fx = 1180, fy = lerp(lineY - 30, lineY - 130, 1 - tapPulse);
        inkLine(ctx, [[fx + 40, fy + 10], [fx + 420, fy + 300]], t, 3996, { width: 70 + LINE * 2 });
        inkLine(ctx, [[fx + 40, fy + 10], [fx + 420, fy + 300]], t, 3996, { color: C.sweater, width: 70, amp: 0 });
        blob(ctx, fx + 40, fy + 10, 46, 40, t, 3997, { fill: C.skin });
        box(ctx, fx - 40, fy - 14, 80, 30, 14, t, 3998, { fill: C.skin });
        taps.forEach((b, i) => sfx(ctx, 'TAP', fx - 120 + (i % 2) * 60, fy - 90, 80, b, t, { color: '#fff', rot: i % 2 ? 0.12 : -0.1, dur: 0.35 }));
    },
});

// ---------- S6: "Tuuli, puhalla mulle vielä" (88.26–91.28) ----------
scene({
    name: 'v2_puhalla', start: 88.26, end: 91.28,
    draw(ctx, t) {
        const puhalla = word('puhalla', 88.92).s, mulle = word('mulle', 89.7).s, viela = word('vielä', 90.21).s;
        const blow = BEATS.find((b) => b >= puhalla - 0.05);
        const pull = ease.inOut(span(t, mulle, 91.28));
        camera(ctx, { zoom: lerp(1.08, 0.98, pull) * (1 + 0.04 * punch(t, [88.26, blow, viela])), x: lerp(60, 0, pull) });
        ctx.drawImage(wash('v2-hill', '#BFD3E4', ['#A9C6DE', '#D9E4EC', '#9FC0DA']), -40, -40, W + 80, H + 80);
        // clouds drift faster once the wind is back
        const wind = t >= blow ? ease.in(span(t, blow, blow + 1.2)) : 0;
        for (let k = 0; k < 4; k++) { const x = ((k * 520 + (t - 88.26) * (40 + wind * 600)) % (W + 400)) - 200; blob(ctx, x, 140 + (k % 2) * 90, 120, 44, t, 4000 + k, { fill: '#F5F6F1', width: 4 }); }
        blob(ctx, 960, 1060, 1300, 260, t, 4010, { fill: '#7FA05A' });
        // the turbine starts on the beat
        const dt = Math.max(0, t - blow);
        const rot = 0.4 + (dt < 1 ? 2.5 * dt * dt : 2.5 + 5 * (dt - 1)) + (t >= viela ? 2 * (t - viela) * (t - viela) : 0);
        v2_turbine(ctx, t, 1000, 860, 320, 220, rot, 4020, { face: t >= blow ? 'happy' : 'sleep' });
        // Mä blows: inhale (cheeks puffed), then FUUH
        const inhale = t < blow;
        const puff2 = t >= viela && t < viela + 0.5;
        const s = 1.12, mx = 440, feet = 960;
        drawMa(ctx, mx, feet, s, t, {
            lean: inhale ? -0.05 : 0.08, armL: inhale ? [0.9, 2.0] : [-0.2, -0.3], armR: inhale ? [0.9, 2.0] : [0.6, 0.3],
            eyes: inhale ? 'closed' : 'wide', mouth: inhale || puff2 ? 'flat' : 'o', blush: 1, bob: beat.pulse(t) * 6,
        });
        if (inhale || puff2) { const [hx, hy] = v2_head(mx, feet, s, beat.pulse(t) * 6); for (const sd of [-1, 1]) blob(ctx, hx + sd * 50, hy + 32, 22, 20, t, 4030 + sd, { fill: '#F4A592', width: 4 }); }
        // wind lines from her mouth to the rotor
        if (!inhale) for (let k = 0; k < 5; k++) {
            const ph = ((t - blow) * 1.6 + k * 0.2) % 1;
            const pts = []; for (let j = 0; j <= 10; j++) { const u = j / 10; pts.push([lerp(520, 960, u) + ph * 60, 600 + (k - 2) * 34 - u * 240 + Math.sin(u * 8 + t * 10 + k) * 12]); }
            ctx.globalAlpha = 0.85 * (1 - ph); inkLine(ctx, pts, t, 4040 + k, { color: '#FFFFFF', width: 6, amp: 0.5 }); ctx.globalAlpha = 1;
        }
        // the wind chart on a little sign: the line jumps up
        inkLine(ctx, [[230, 860], [230, 360]], t, 4050, { width: 10, color: '#8A5A32' });
        v2_windChart(ctx, t, 60, 150, 400, 220, { level: span(t, blow + 0.3, blow + 1.4), labels: false, seed: 4060 });
        // Sä shrinks back towards orange-low
        const v = meterValue(t);
        chartFloor(ctx, t, 1210, 1700, 880, { values: [20, 24, 0, 14, 10], barW: 40, gap: 30, skip: [2], ticks: [[1230, '18'], [1680, '21']], seed: 4070 });
        drawSa(ctx, 1360, 880, 110, 100 + v * 9, t, { price: v, face: t >= mulle ? 'happy' : 'worried', squash: beat.pulse(t) * 0.3, bob: beat.pulse(t) * 8, armsUp: t >= mulle ? 1 : 0, tagScale: 0.85 });
        sfx(ctx, 'FUUH!', 720, 330, 150, blow, t, { color: '#FFFFFF', dur: 0.8 });
        sfx(ctx, 'FUUH!', 760, 300, 110, viela, t, { color: '#BFE3FF', rot: 0.08, dur: 0.6 });
        sfx(ctx, 'VUUM', 1180, 200, 90, mulle, t, { color: C.gold, rot: 0.1, dur: 0.5 });
    },
});
