// Vertical verse 2, 69.70–91.28 s (the story and the meter keys are in scenes/verse2.js):
// a mild autumn and a full reservoir (tall cross-section) -> the hydrological balance tips and the
// water level falls down the frame -> the sleeping plant on top, the sea cable rising from below and
// snapping -> the horoscope wheel as a halo above the fortune teller -> a tall, empty wind chart ->
// "Tuuli, puhalla" at a tall turbine.
// Seeds 23000–23999. Every top-level name starts with vv2_. Reuses v2_* helpers from scenes/verse2.js.

const vv2_beatsIn = (a, b) => BEATS.filter((x) => x >= a && x < b);
const vv2_downsIn = (a, b) => DOWNBEATS.filter((x) => x >= a && x < b);
// Zoom about a world point (ax, ay) that lands on the screen point (sx, sy).
function vv2_cam(ctx, { zoom = 1, ax = W / 2, ay = H / 2, sx = ax, sy = ay, rot = 0 } = {}) {
    ctx.translate(sx, sy); ctx.rotate(rot); ctx.scale(zoom, zoom); ctx.translate(-ax, -ay);
}

// ---------- the reservoir as a tall cross-section (S1 and the draining half of S2) ----------
const VV2_BRIM = 780, VV2_BED = 1440, VV2_DAM = 660;
const vv2_bankX = (y) => lerp(20, 200, clamp((y - VV2_BRIM) / (VV2_BED - VV2_BRIM)));
function vv2_cloud(ctx, t, x, y, s, seed, { face = 'happy', squash = 0 } = {}) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s * (1 + squash * 0.08), s * (1 - squash * 0.08));
    for (const [cx, cy, r] of [[-110, 20, 70], [-40, -30, 90], [60, -20, 80], [130, 25, 62], [0, 40, 100]]) blob(ctx, cx, cy, r * 1.15, r, t, seed + cx + 300, { fill: '#E4E9EF', width: 5 });
    box(ctx, -160, 20, 320, 60, 28, t, seed + 1, { fill: '#E4E9EF', stroke: null });
    for (const sd of [-1, 1]) {
        if (face === 'happy') inkLine(ctx, [[sd * 36 - 12, 26], [sd * 36, 14], [sd * 36 + 12, 26]], t, seed + 3 + sd, { width: 5 });
        else blob(ctx, sd * 36, 22, 6, 8, t, seed + 3 + sd, { fill: INK, stroke: null });
    }
    inkLine(ctx, [[-16, 50], [0, 60], [16, 50]], t, seed + 6, { width: 5 });
    ctx.globalAlpha = 0.5; for (const sd of [-1, 1]) blob(ctx, sd * 64, 46, 14, 8, t, seed + 7 + sd, { fill: C.cheek, stroke: null }); ctx.globalAlpha = 1;
    ctx.restore();
}
function vv2_valley(ctx, t, { level = 1, sun = 0, damFace = 'happy', saPrice = 5, saFace = 'happy', saSweat = false, drain = 0, cloudSquash = 0 } = {}) {
    // a tall sky (the opening tilt starts 520 px above the frame)
    ctx.drawImage(wash('vv2-autumn', '#B8C3CC', ['#9FB0BE', '#C9B79A', '#D9A877', '#A9B8C6']), -40, -760, W + 80, H + 800);
    if (sun > 0) { ctx.save(); ctx.globalAlpha = sun; ctx.drawImage(wash('vv2-dry', '#F4D9A0', ['#F7C46B', '#F2A65A', '#F9E2B0']), -40, -760, W + 80, H + 800); ctx.restore(); }
    if (sun > 0.2) {
        ctx.save(); ctx.globalAlpha = sun;
        const r = 70 + beat.pulse(t) * 10, sx = 200, sy = 560;
        for (let k = 0; k < 10; k++) { const a = k * 0.628 + t * 0.6; inkLine(ctx, [[sx + Math.cos(a) * (r + 20), sy + Math.sin(a) * (r + 20)], [sx + Math.cos(a) * (r + 64), sy + Math.sin(a) * (r + 64)]], t, 23010 + k, { color: '#E8902A', width: 6 }); }
        blob(ctx, sx, sy, r, r, t, 23009, { fill: '#F7C13A' });
        for (const sd of [-1, 1]) inkLine(ctx, [[sx + sd * 24 - 10, sy - 4], [sx + sd * 24 + 10, sy - 4]], t, 23007 + sd, { width: 5 });
        inkLine(ctx, [[sx - 14, sy + 26], [sx, sy + 34], [sx + 14, sy + 26]], t, 23006, { width: 5 });
        ctx.restore();
    }
    // mild rain clouds (they fade when the sun comes out)
    if (sun < 1) {
        ctx.save(); ctx.globalAlpha = 1 - sun;
        vv2_cloud(ctx, t, 300, 160, 1.25, 23020, { squash: cloudSquash });
        vv2_cloud(ctx, t, 820, -60, 1.0, 23030, { squash: cloudSquash * 0.6 });
        vv2_cloud(ctx, t, 180, -380, 0.9, 23040);
        ctx.restore();
    }
    // far hills with autumn trees, on the horizon above the reservoir
    blob(ctx, 200, 780, 420, 130, t, 23050, { fill: '#8C9B6A' });
    blob(ctx, 900, 790, 420, 120, t, 23051, { fill: '#9AA46E' });
    for (let i = 0; i < 8; i++) {
        const x = 70 + i * 128, y = 690 + (i % 3) * 16;
        inkLine(ctx, [[x, y + 30], [x, y + 74]], t, 23052 + i, { width: 8, color: '#6B4A2E' });
        blob(ctx, x, y, 34, 42, t, 23060 + i, { fill: ['#E07A2E', '#D9532B', '#F2B42C'][i % 3], width: 4 });
    }
    // downstream valley behind the dam
    box(ctx, 780, 1240, W - 700, 800, 0, t, 23070, { fill: '#8E9A58' });
    // the basin: dry bed shows as the level falls
    v2_poly(ctx, [[vv2_bankX(VV2_BRIM), VV2_BRIM], [VV2_DAM + 10, VV2_BRIM], [VV2_DAM + 10, VV2_BED + 30], [vv2_bankX(VV2_BED), VV2_BED + 30]], t, 23071, { fill: '#B48A5A' });
    for (let i = 0; i < 4; i++) { const x = 250 + i * 100; inkLine(ctx, [[x, VV2_BED - 6], [x + 26, VV2_BED + 6], [x + 8, VV2_BED + 16]], t, 23072 + i, { color: '#8A6640', width: 3 }); }
    const wy = lerp(VV2_BED - 24, VV2_BRIM, level);
    if (level > 0.01) {
        const pts = [[vv2_bankX(wy), wy]];
        for (let x = Math.ceil(vv2_bankX(wy) / 40) * 40; x < VV2_DAM; x += 40) pts.push([x, wy + Math.sin(x * 0.03 + t * 4) * 7]);
        pts.push([VV2_DAM + 6, wy], [VV2_DAM + 6, VV2_BED + 4], [vv2_bankX(VV2_BED), VV2_BED + 4]);
        shape(ctx, pts, t, 23080, { fill: '#3D7FC0', width: 5, amp: 0.8 });
        for (let k = 1; k < 6; k++) { const yy = wy + k * 120; if (yy < VV2_BED - 30) inkLine(ctx, [[vv2_bankX(yy) + 60 + (k % 2) * 80, yy], [vv2_bankX(yy) + 240 + (k % 2) * 80, yy]], t, 23081 + k, { color: '#6AA3D8', width: 4 }); }
        if (drain > 0) { // a whirlpool by the bed
            ctx.save(); ctx.globalAlpha = drain;
            const dy = Math.max(wy + 40, VV2_BED - 60);
            for (let k = 0; k < 4; k++) { const p2 = []; for (let a = 0; a < 5; a += 0.25) p2.push([420 + Math.cos(a + t * 8 + k * 1.57) * (10 + a * 20), dy + Math.sin(a + t * 8 + k * 1.57) * (4 + a * 6)]); inkLine(ctx, p2, t, 23088 + k, { color: '#BFE3FF', width: 4, amp: 0.5 }); }
            ctx.restore();
        }
    }
    // the grassy left bank
    v2_poly(ctx, [[-80, VV2_BRIM - 6], [vv2_bankX(VV2_BRIM) + 6, VV2_BRIM - 6], [vv2_bankX(VV2_BED) + 4, VV2_BED + 30], [-80, VV2_BED + 30]], t, 23092, { fill: '#7E9455' });
    box(ctx, -40, VV2_BED + 20, W + 80, 600, 0, t, 23093, { fill: '#6E8048' });
    // fish: three depths in the full reservoir, flopping on the dry bed when it is empty
    for (let k = 0; k < 3; k++) {
        const deep = wy < VV2_BED - 140;
        const fy = deep ? Math.min(VV2_BED - 60, wy + 130 + k * 170 + Math.sin(t * 2 + k) * 12) : VV2_BED - 22 - Math.abs(Math.sin(t * 9 + k)) * 34;
        const fx = 210 + k * 150 + (deep ? Math.sin(t * 1.3 + k) * 36 : 0);
        v2_fish(ctx, fx, fy, 1.1, t, 23100 + k * 10, { dir: k % 2 ? -1 : 1, wave: t * 9 + k, sweat: !deep, color: ['#F28C3A', '#E9C23A', '#E9746A'][k] });
    }
    // the dam wall with a face
    v2_poly(ctx, [[VV2_DAM - 10, VV2_BRIM - 20], [800, VV2_BRIM - 20], [1000, VV2_BED + 40], [VV2_DAM - 10, VV2_BED + 40]], t, 23130, { fill: '#C9CCD0', width: 6 });
    for (const yy of [900, 1060, 1220, 1380]) inkLine(ctx, [[VV2_DAM, yy], [800 + (yy - VV2_BRIM) * 0.29 - 8, yy]], t, 23131 + yy, { color: '#A5AAB0', width: 3 });
    const fx = 745, fyy = 940;
    for (const s of [-1, 1]) {
        if (damFace === 'happy') inkLine(ctx, [[fx + s * 32 - 12, fyy + 4], [fx + s * 32, fyy - 8], [fx + s * 32 + 12, fyy + 4]], t, 23140 + s, { width: 5 });
        else { blob(ctx, fx + s * 32, fyy, 15, 18, t, 23140 + s, { fill: '#fff', width: 4 }); blob(ctx, fx + s * 32, fyy + 4, 6, 8, t, 23142 + s, { fill: INK, stroke: null }); inkLine(ctx, [[fx + s * 32 - 14, fyy - 26 + s * 5], [fx + s * 32 + 14, fyy - 26 - s * 5]], t, 23144 + s, { width: 4 }); }
    }
    if (damFace === 'happy') inkLine(ctx, [[fx - 26, fyy + 50], [fx, fyy + 66], [fx + 26, fyy + 50]], t, 23146, { width: 5 });
    else inkLine(ctx, [[fx - 24, fyy + 62], [fx - 8, fyy + 54], [fx + 8, fyy + 62], [fx + 24, fyy + 54]], t, 23146, { width: 5 });
    if (level > 0.94) for (let k = 0; k < 4; k++) { const p = (t * 1.3 + k * 0.25) % 1; blob(ctx, 805 + p * 150, VV2_BRIM + p * 520, 7, 10, t, 23147 + k, { fill: '#6AA3D8', width: 2.5 }); }
    // Sä relaxes in a deckchair on the dam crest, on a chart floor
    const crest = VV2_BRIM - 20, sx = 760;
    chartFloor(ctx, t, 640, 900, crest, { values: [3, 4, 0, 6, 2], barW: 30, gap: 24, skip: [2], ticks: [[650, '06'], [890, '18']], seed: 23150 });
    inkLine(ctx, [[905, crest], [905, 560]], t, 23160, { width: 8 });
    shape(ctx, [[790, 600], [905, 520], [1020, 610], [905, 580]], t, 23161, { fill: sun > 0.5 ? '#F2B42C' : '#4FA3D8', width: 5 });
    inkLine(ctx, [[sx - 70, crest], [sx - 40, crest - 70]], t, 23162, { width: 7, color: '#8A5A32' });
    inkLine(ctx, [[sx + 70, crest], [sx + 40, crest - 80]], t, 23163, { width: 7, color: '#8A5A32' });
    ctx.save(); ctx.translate(sx, crest - 44); ctx.rotate(-0.18 + Math.sin(t * 2.2) * 0.04);
    shape(ctx, [[-70, 0], [56, 0], [86, -140], [-16, -156]], t, 23164, { fill: '#F5F1E6', width: 5 });
    for (const yy of [-34, -84, -124]) inkLine(ctx, [[-62 + (-yy) * 0.33, yy], [60 + (-yy) * 0.18, yy]], t, 23165 + yy, { color: '#D9532B', width: 11, amp: 0.6 });
    drawSa(ctx, 0, -4, 100, 84 + saPrice * 6, t, { price: saPrice, face: saFace, sweat: saSweat, legs: false, armsUp: saFace === 'happy' ? 0.9 : 0.2, bob: beat.pulse(t) * 6, tagScale: 0.85 });
    ctx.restore();
}

// ---------- S1: "Meil oli leuto syksy ja vettä tekoaltaissa" (69.70–73.18) ----------
// Opens on the mild rain clouds, tilts down the dam into the deep reservoir as the water fills.
vscene({
    name: 'vv2_syksy', start: 69.70, end: 73.18,
    draw(ctx, t) {
        const vetta = word('vettä', 71.64).s, altaissa = word('tekoaltaissa', 72.18).s;
        const downs = vv2_downsIn(69.7, 73.2);
        const tilt = ease.inOut(span(t, 70.7, vetta + 0.1));
        ctx.save();
        vv2_cam(ctx, { zoom: (1 + 0.03 * punch(t, downs)) * lerp(1.05, 1.0, span(t, vetta, 73.18)), ax: 540, ay: 960, sy: 960 + lerp(520, 0, tilt) });
        const level = lerp(0.8, 1, ease.back(span(t, vetta, vetta + 0.4)));
        vv2_valley(ctx, t, { level, cloudSquash: beat.pulse(t) });
        // a fish leaps out of the brim-full reservoir on "tekoaltaissa"
        if (t >= altaissa && t < altaissa + 0.9) {
            const p = span(t, altaissa, altaissa + 0.9);
            v2_fish(ctx, lerp(300, 520, p), VV2_BRIM - Math.sin(p * Math.PI) * 300, 1.3, t, 23170, { wave: t * 14, color: '#E9C23A' });
        }
        // falling leaves through the whole tall sky
        for (let i = 0; i < 16; i++) {
            const p = (t * 0.3 + hash(23180 + i)) % 1;
            const x = hash(23200 + i) * W + Math.sin(t * 2 + i) * 60, y = -560 + p * 2100;
            ctx.save(); ctx.translate(x, y); ctx.rotate(t * 3 + i);
            blob(ctx, 0, 0, 18, 10, t, 23220 + i, { fill: ['#E07A2E', '#D9532B', '#F2B42C'][i % 3], width: 3 });
            ctx.restore();
        }
        ctx.restore();
        v2_rain(ctx, t, 1, 23240, { n: 110 });
        sfx(ctx, 'TIP TIP', 560, 520, 90, downs[0] ?? 69.96, t, { color: '#DCE6F0', rot: -0.08, dur: 0.7 });
        sfx(ctx, 'BLUB!', 380, 960, 130, vetta, t, { color: '#9FD3F5' });
        sfx(ctx, 'PLOP!', 330, 600, 120, altaissa + 0.15, t, { color: C.gold, rot: 0.1 });
    },
});

// ---------- S2: "mut hydrologinen tase kääntyi, ja nyt ollaan pulassa" (73.18–77.05) ----------
// A tall balance scale: the iron weight drops from above the frame, the beam tips (KLONK!), the drops
// fly off; on "nyt" back to the reservoir, whose level falls down the whole frame.
function vv2_scale(ctx, t, ang, { weightDrop = 0, dropsGone = 0, tipT = 1e9 } = {}) {
    ctx.drawImage(wash('vv2-tase', '#EFE0C4', ['#F3D7A6', '#E8CBA0', '#F6E8CE', '#DDBB92']), -40, -40, W + 80, H + 80);
    floorBand(ctx, t, 1400, '#B98656', '#946640', 23300);
    const px = 500, py = 600, L = 310, SL = 400;
    v2_poly(ctx, [[px - 180, 1420], [px + 180, 1420], [px + 60, 1340], [px - 60, 1340]], t, 23310, { fill: '#C9A24A' });
    box(ctx, px - 24, py, 48, 760, 10, t, 23311, { fill: '#D8B55A' });
    const ends = [-1, 1].map((s) => [px + s * Math.cos(ang) * L, py + s * Math.sin(ang) * L]);
    ctx.save(); ctx.translate(px, py); ctx.rotate(ang);
    box(ctx, -L - 20, -16, 2 * L + 40, 32, 14, t, 23312, { fill: '#E5C25E' });
    ctx.restore();
    blob(ctx, px, py, 62, 62, t, 23313, { fill: '#F2D27A' });
    const shocked = t >= tipT;
    for (const s of [-1, 1]) {
        if (shocked) { blob(ctx, px + s * 22, py - 6, 12, 14, t, 23314 + s, { fill: '#fff', width: 3 }); blob(ctx, px + s * 22, py - 4, 5, 6, t, 23316 + s, { fill: INK, stroke: null }); }
        else blob(ctx, px + s * 22, py - 6, 5, 7, t, 23314 + s, { fill: INK, stroke: null });
    }
    if (shocked) blob(ctx, px, py + 28, 11, 13, t, 23318, { fill: '#7A2E2E', width: 3 });
    else inkLine(ctx, [[px - 15, py + 22], [px, py + 31], [px + 15, py + 22]], t, 23318, { width: 4 });
    const pans = ends.map(([ex, ey], k) => {
        const by = ey + SL;
        inkLine(ctx, [[ex, ey], [ex - 105, by]], t, 23320 + k, { width: 4 });
        inkLine(ctx, [[ex, ey], [ex + 105, by]], t, 23322 + k, { width: 4 });
        v2_poly(ctx, [[ex - 125, by], [ex + 125, by], [ex + 90, by + 48], [ex - 90, by + 48]], t, 23324 + k, { fill: '#E5C25E' });
        return [ex, by];
    });
    // left pan: a heap of water drops with faces; they fly up and away when it flips
    const [lx, ly] = pans[0];
    for (let i = 0; i < 7; i++) {
        const row = i < 4 ? 0 : i < 6 ? 1 : 2, col = i < 4 ? i - 1.5 : i < 6 ? i - 4.5 : 0;
        let dx = lx + col * 58, dy = ly - 34 - row * 56;
        if (dropsGone > 0) { const p = clamp(dropsGone * 1.2 - i * 0.04); dx += (col * 90 - 60) * p; dy += -Math.sin(p * Math.PI) * 380 + p * p * 1100; }
        if (dy > H + 60) continue;
        const bob = Math.sin(t * 8 + i) * 4;
        shape(ctx, [[dx, dy - 40 + bob], [dx + 26, dy + bob], [dx + 22, dy + 18 + bob], [dx, dy + 28 + bob], [dx - 22, dy + 18 + bob], [dx - 26, dy + bob]], t, 23330 + i, { fill: '#4C9BE0', width: 4 });
        blob(ctx, dx - 8, dy + 6 + bob, 3, 4, t, 23340 + i, { fill: INK, stroke: null });
        blob(ctx, dx + 8, dy + 6 + bob, 3, 4, t, 23350 + i, { fill: INK, stroke: null });
    }
    // right pan: the iron weight falls from far above the frame
    const [rx, ry] = pans[1];
    if (weightDrop > 0) {
        const wy = lerp(-300, ry, Math.pow(clamp(weightDrop), 1.7));
        if (weightDrop < 1) for (let k = 0; k < 3; k++) inkLine(ctx, [[rx - 60 + k * 60, wy - 220 - k * 30], [rx - 60 + k * 60, wy - 380 - k * 30]], t, 23360 + k, { color: '#8C7A62', width: 4 });
        v2_poly(ctx, [[rx - 95, wy], [rx + 95, wy], [rx + 70, wy - 150], [rx - 70, wy - 150]], t, 23365, { fill: '#4A4F5A', width: 6 });
        box(ctx, rx - 36, wy - 196, 72, 56, 26, t, 23366, { fill: null, width: 14 });
        ctx.globalAlpha = 0.3; box(ctx, rx - 60, wy - 130, 26, 104, 10, t, 23367, { fill: '#fff', stroke: null }); ctx.globalAlpha = 1;
    }
}
vscene({
    name: 'vv2_tase', start: 73.18, end: 77.05,
    draw(ctx, t) {
        const tase = word('tase', 74.35).s, tip = 74.81, nyt = DOWNBEATS.find((d) => d > 75.0 && d < 75.5), pulassa = word('pulassa', 76.1).s;
        if (t < nyt) {
            const p = punch(t, [tip], 5);
            const sh = shake(t, p * 16, 3);
            ctx.save();
            vv2_cam(ctx, { zoom: lerp(1.0, 1.06, span(t, 73.18, nyt)) * (1 + 0.05 * p), ax: 540, ay: 1000, sx: 540 + sh.x, sy: 1000 + sh.y });
            const flip = ease.back(span(t, tip, tip + 0.32));
            const ang = t < tip ? -0.16 + Math.sin(t * 5) * 0.035 : lerp(-0.16, 0.36, flip);
            vv2_scale(ctx, t, ang, { weightDrop: span(t, tase, tip), dropsGone: span(t, tip, tip + 0.9), tipT: tip });
            ctx.restore();
            sfx(ctx, 'KLONK!', 520, 1250, 150, tip, t, { color: C.gold, dur: 0.6 });
            sfx(ctx, '?!', 500, 480, 90, tip + 0.1, t, { color: '#fff', dur: 0.5 });
            sfx(ctx, 'VIUU', 780, 520, 80, tase, t, { color: '#fff', rot: 0.12, dur: 0.45 });
            return;
        }
        // the reservoir drains down the tall frame; Sä grows orange and sweats
        const p = punch(t, [nyt, pulassa], 6);
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1.05, 1.0, ease.out(span(t, nyt, nyt + 0.5))) * (1 + 0.03 * p), ax: 540, ay: 1100, sy: 1000 + lerp(-30, 0, span(t, nyt, 77)) });
        const lv = lerp(0.97, 0.04, ease.inOut(span(t, nyt, 76.7)));
        const v = meterValue(t);
        vv2_valley(ctx, t, { level: lv, sun: span(t, nyt, nyt + 0.4), damFace: 'worried', saPrice: v, saFace: t >= pulassa ? 'worried' : 'dots', saSweat: t >= pulassa, drain: 1 - span(t, 76.5, 76.8) });
        ctx.restore();
        [0, 1, 2].forEach((k) => sfx(ctx, 'GLUG', 380 + (k % 2) * 90, 1240 - k * 170, 90, nyt + 0.1 + k * 0.44, t, { color: '#9FD3F5', rot: k % 2 ? 0.12 : -0.1, dur: 0.5 }));
        sfx(ctx, 'HUPS!', 520, 640, 120, pulassa, t, { color: C.mid });
    },
});

// ---------- S3: "Forsmark on huollossa ja Fenno-Skan on poikki" (77.05–80.26) ----------
// The plant sleeps under scaffolding at the top; on "Fenno-Skan" the sea cutaway rises from the floor
// and lifts Sä up like an elevator; the cable snaps on "poikki" and Sä turns red and crowned.
function vv2_plant(ctx, t) {
    box(ctx, -400, 870, W + 800, 1100, 0, t, 23400, { fill: '#7E8C6A' });
    // crane at the left, its hook swinging over the dome
    inkLine(ctx, [[60, 870], [60, 452]], t, 23401, { color: '#E9B62C', width: 18 });
    inkLine(ctx, [[20, 462], [600, 462]], t, 23402, { color: '#E9B62C', width: 14 });
    const sw = Math.sin(t * 2.6) * 0.3, hx = 520 + Math.sin(sw) * 90, hy = 462 + Math.cos(sw) * 90;
    inkLine(ctx, [[520, 462], [hx, hy]], t, 23403, { width: 3 });
    inkLine(ctx, [[hx, hy], [hx, hy + 22], [hx - 13, hy + 28]], t, 23404, { width: 5 });
    // turbine hall and the reactor building with a dome
    box(ctx, 420, 690, 320, 180, 8, t, 23405, { fill: '#D6DCE3' });
    for (let k = 0; k < 4; k++) box(ctx, 450 + k * 70, 730, 38, 48, 4, t, 23406 + k, { fill: '#9DB3C8', width: 3 });
    box(ctx, 100, 610, 340, 260, 12, t, 23410, { fill: '#F2F4F7' });
    blob(ctx, 270, 610, 170, 92, t, 23411, { fill: '#F2F4F7' });
    box(ctx, 102, 606, 336, 30, 0, t, 23412, { fill: '#F2F4F7', stroke: null });
    // the sleeping face, snoring
    for (const s of [-1, 1]) inkLine(ctx, [[270 + s * 52 - 17, 712], [270 + s * 52, 725], [270 + s * 52 + 17, 712]], t, 23413 + s, { width: 5 });
    const snore = 0.6 + 0.4 * Math.sin(t * 3.2);
    blob(ctx, 270, 790, 15 * snore + 6, 13 * snore + 6, t, 23416, { fill: '#7A2E2E', width: 4 });
    // scaffolding over everything
    for (let x = 80; x <= 760; x += 68) inkLine(ctx, [[x, 540], [x, 870]], t, 23420 + x, { color: '#A0703A', width: 6, amp: 0.8 });
    for (let y = 580; y <= 860; y += 80) {
        inkLine(ctx, [[70, y], [770, y]], t, 23430 + y, { color: '#A0703A', width: 6, amp: 0.8 });
        box(ctx, 70, y - 10, 700, 12, 3, t, 23440 + y, { fill: '#D9A24E', width: 3, amp: 0.5 });
    }
    // a maintenance cone
    v2_poly(ctx, [[560, 890], [660, 890], [628, 790], [592, 790]], t, 23450, { fill: '#F2742C' });
    inkLine(ctx, [[580, 845], [640, 845]], t, 23451, { color: '#fff', width: 10, amp: 0.5 });
    box(ctx, 540, 882, 140, 20, 6, t, 23452, { fill: '#F2742C' });
}
function vv2_sea(ctx, t, top, snapT) {
    ctx.drawImage(wash('vv2-sea', '#A9C6DE', ['#8FB4D6', '#C2D6E6', '#9EC0DC']), 0, 0);
    box(ctx, -40, top + 50, W + 80, 1000, 0, t, 23500, { fill: '#2F6FA6' });
    for (let k = 0; k < 5; k++) { const pts = []; for (let x = -20; x <= W + 20; x += 40) pts.push([x, top + 80 + k * 70 + Math.sin(x * 0.02 + t * 3 + k) * 6]); inkLine(ctx, pts, t, 23501 + k, { color: '#4C8BC0', width: 4, amp: 0.4 }); }
    box(ctx, -40, top + 420, W + 80, 700, 0, t, 23506, { fill: '#C9A46A' });
    v2_poly(ctx, [[-40, top + 20], [140, top + 30], [230, top + 430], [-40, top + 430]], t, 23507, { fill: '#7E8C6A' });
    v2_poly(ctx, [[W + 40, top + 30], [W - 150, top + 40], [W - 230, top + 430], [W + 40, top + 430]], t, 23508, { fill: '#8E9A6A' });
    // fish watching the cable
    v2_fish(ctx, 300 + Math.sin(t * 1.4) * 30, top + 200, 0.8, t, 23510, { wave: t * 8, sweat: t >= snapT, color: '#E9C23A' });
    v2_fish(ctx, 760 + Math.sin(t * 1.1 + 2) * 30, top + 290, 0.7, t, 23520, { dir: -1, wave: t * 8 + 1, sweat: t >= snapT, color: '#E9746A' });
    const L0 = [120, top + 60], L1 = [230, top + 410], R1 = [W - 230, top + 410], R0 = [W - 140, top + 70];
    const mid = W / 2, cy = top + 410;
    const snapped = t >= snapT, rec = snapped ? ease.out(span(t, snapT, snapT + 0.4)) : 0;
    const left = [L0, L1, [mid - 4 - rec * 60, cy - rec * 50]], right = [[mid + 4 + rec * 60, cy - rec * 50], R1, R0];
    for (const [pts, sd] of [[left, 23530], [right, 23531]]) {
        inkLine(ctx, pts, t, sd, { width: 30 });
        inkLine(ctx, pts, t, sd, { color: '#3A3A44', width: 20, amp: 0 });
        inkLine(ctx, pts, t, sd, { color: snapped ? '#55555F' : '#E9B62C', width: 6, amp: 0 });
    }
    if (!snapped) {
        for (let k = 0; k < 5; k++) { const p = (t * 0.6 + k / 5) % 1; blob(ctx, lerp(L1[0], R1[0], p), cy, 14, 14, t, 23540 + k, { fill: '#FFF3B0', width: 3 }); }
    } else {
        for (let k = 0; k < 16; k++) {
            const a = hash(23550 + k) * Math.PI * 2, r = ((t - snapT) * 300 + hash(23570 + k) * 80) % 130;
            const sx = mid + (k % 2 ? 1 : -1) * (4 + rec * 60), sy = cy - rec * 50;
            inkLine(ctx, [[sx + Math.cos(a) * r * 0.4, sy + Math.sin(a) * r * 0.4], [sx + Math.cos(a) * r, sy + Math.sin(a) * r]], t, 23590 + k, { color: k % 3 ? C.gold : '#fff', width: 5 });
        }
    }
}
vscene({
    name: 'vv2_forsmark', start: 77.05, end: 80.26,
    draw(ctx, t) {
        const huollossa = word('huollossa', 77.8).s, fenno = word('Fenno-Skan', 78.66).s, poikki = word('poikki', 79.6).s;
        const snap = BEATS.find((b) => b >= poikki - 0.02);
        const slide = ease.out(span(t, fenno, fenno + 0.35));
        const divY = lerp(1980, 930, slide);
        const p = punch(t, [77.05, huollossa], 6);
        const sh = shake(t, punch(t, [snap], 5) * 14, 7);
        ctx.save(); ctx.translate(sh.x, sh.y);
        // top: the sleeping plant, close at first, then pulled back to make room for the sea
        ctx.drawImage(wash('vv2-coast', '#C7CFD6', ['#B5C2CE', '#D7DDE2', '#AFC0CF']), -40, -40, W + 80, H + 80);
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1.45, 1.0, slide) * (1 + 0.03 * p), ax: 430, ay: 470, sx: lerp(540, 430, slide), sy: 470 });
        vv2_plant(ctx, t);
        ctx.restore();
        for (let k = 0; k < 3; k++) { const zp = ((t - 77.05) * 0.9 + k * 0.33) % 1; setFont(ctx, 50 + zp * 34, { weight: 800 }); ctx.globalAlpha = 1 - zp; ctx.fillStyle = '#5A6A80'; ctx.textAlign = 'center'; ctx.fillText('z', lerp(560, 400, slide) + zp * 110, lerp(840, 640, slide) - zp * 170); ctx.globalAlpha = 1; }
        // bottom: the sea cutaway rises from the floor
        if (divY < H) {
            ctx.save(); ctx.beginPath(); ctx.rect(-50, divY, W + 100, H - divY + 50); ctx.clip();
            vv2_sea(ctx, t, divY, snap);
            ctx.restore();
            inkLine(ctx, [[-20, divY], [W + 20, divY]], t, 23600, { width: 14 });
        }
        // Sä stands on the floor in front; the rising sea panel lifts it up, and the snap makes it boss
        const base = Math.min(1380, divY);
        const v = meterValue(t);
        const grow = t >= snap ? Math.exp(-(t - snap) * 7) : 0;
        const hs = lerp(1.3, 1, slide);
        chartFloor(ctx, t, 680, 920, base, { values: [12, 14, 0, 18, 16], barW: 34, gap: 20, skip: [2], ticks: [[700, '18'], [900, '21']], seed: 23610 });
        drawSa(ctx, 790, base, 120 * hs, (90 + v * 10) * hs, t, {
            price: v, face: t >= snap ? 'smug' : t >= huollossa ? 'dots' : 'happy', crown: t >= snap, squash: grow * 0.8 + beat.pulse(t) * 0.25 + (slide > 0 && slide < 1 ? 0.3 : 0),
            armsUp: t >= snap ? 1 : 0.3 + slide * 0.5, bob: beat.pulse(t) * 10, sweat: t >= fenno && t < snap,
        });
        ctx.restore();
        sfx(ctx, 'KOPS', 640, 560, 90, huollossa, t, { color: C.gold, rot: 0.1, dur: 0.5 });
        sfx(ctx, 'NAPS!', 520, 1150, 170, snap, t, { color: C.high, dur: 0.75 });
    },
});

// ---------- S4: "mä luen tuuliennustetta kuin horoskooppii" (80.26–83.82) ----------
// The star-sign wheel of wind arrows turns above the fortune teller like a halo; the crystal ball
// shows a turbine; the camera tilts down from the wheel and pushes into the ball.
vscene({
    name: 'vv2_horoskooppi', start: 80.26, end: 83.82,
    draw(ctx, t) {
        const ennuste = word('tuuliennustetta', 80.9).s, kuin = word('kuin', 82.4).s, horo = word('horoskooppii', 82.74).s;
        const bx = 540, by = 1250, BR = 120;
        const zoomIn = ease.inOut(span(t, kuin, horo + 0.3));
        const tilt = ease.inOut(span(t, 80.26, 81.7));
        const p = punch(t, [80.26, ennuste, horo], 6);
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1, 1.42, zoomIn) * (1 + 0.03 * p), ax: 540, ay: 1180, sx: 540, sy: lerp(1180 + lerp(170, 0, tilt), 1060, zoomIn) });
        ctx.drawImage(wash('vv2-mystic', '#3A2A5E', ['#5A3A8A', '#2A2050', '#7A4A9A', '#2E3A6A']), -200, -300, W + 400, H + 500);
        for (let i = 0; i < 90; i++) { const x = hash(23700 + i) * W, y = -200 + hash(23800 + i) * 1300; ctx.globalAlpha = 0.3 + 0.7 * Math.abs(Math.sin(t * 2.5 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, 3, 3); }
        ctx.globalAlpha = 1;
        // the star-sign wheel: twelve signs, each a wind arrow; it clicks on every beat
        const cx = 540, cy = 700, R = 270;
        const steps = beat.after(80.26, t) + ease.back(clamp(beat.phase(t) * 4));
        const rot = steps * (Math.PI / 6) * 0.5;
        blob(ctx, cx, cy, R + 22, R + 22, t, 23900, { fill: '#2A1E48', width: 6 });
        blob(ctx, cx, cy, R, R, t, 23901, { fill: '#4A3478', width: 4 });
        blob(ctx, cx, cy, R * 0.55, R * 0.55, t, 23902, { fill: '#3A2A66', width: 4 });
        for (let k = 0; k < 12; k++) {
            const a = rot + (k * Math.PI) / 6;
            inkLine(ctx, [[cx + Math.cos(a) * R * 0.55, cy + Math.sin(a) * R * 0.55], [cx + Math.cos(a) * R, cy + Math.sin(a) * R]], t, 23910 + k, { color: '#C9A6F0', width: 3 });
            const am = a + Math.PI / 12, rr = R * 0.78;
            v2_windArrow(ctx, t, cx + Math.cos(am) * rr, cy + Math.sin(am) * rr, k * 2.1 + rot * 0.5, 40 + (k % 4) * 12, 23930 + k * 5);
        }
        starShape(ctx, cx, cy, 58 + beat.pulse(t) * 12, t, 23995, C.gold);
        // Mä the fortune teller, hands hovering over the ball
        const mx = 540, feet = 1460, s = 1.3, bob = beat.pulse(t) * 6;
        const hover = Math.sin(t * 5) * 0.14;
        drawMa(ctx, mx, feet, s, t, { armL: [0.35 + hover, 0.9], armR: [0.35 - hover, 0.9], eyes: t >= horo ? 'star' : 'closed', mouth: t >= horo ? 'open' : 'o', blush: 0.8, bob });
        const [hx, hy] = v2_head(mx, feet, s, bob);
        shape(ctx, [[hx - 96, hy - 26], [hx - 78, hy - 86], [hx, hy - 110], [hx + 78, hy - 86], [hx + 96, hy - 26], [hx, hy - 56]], t, 23960, { fill: '#8E3AB0', width: 5 });
        blob(ctx, hx, hy - 68, 15, 18, t, 23961, { fill: '#2BD39A', width: 3 });
        // table with a starry cloth
        v2_poly(ctx, [[40, 1300], [1040, 1300], [1080, 1700], [0, 1700]], t, 23962, { fill: '#6A2E8E', width: 6 });
        for (let k = 0; k < 6; k++) starShape(ctx, 120 + k * 170, 1360 + (k % 2) * 50, 14, t, 23963 + k, C.gold);
        // the crystal ball shows a turbine
        blob(ctx, bx, by + 66, 120, 26, t, 23970, { fill: '#C9A24A' });
        blob(ctx, bx, by, BR, BR, t, 23971, { fill: '#BFE7F7', width: 6 });
        ctx.save(); ctx.beginPath(); ctx.arc(bx, by, BR - 7, 0, Math.PI * 2); ctx.clip();
        for (let k = 0; k < 3; k++) { ctx.globalAlpha = 0.35; blob(ctx, bx + Math.cos(t * 2 + k * 2) * 54, by + Math.sin(t * 1.7 + k) * 44, 76, 44, t, 23972 + k, { fill: '#E9D7FF', stroke: null }); }
        ctx.globalAlpha = 1;
        const appear = span(t, ennuste, ennuste + 0.5);
        if (appear > 0) { ctx.globalAlpha = appear; v2_turbine(ctx, t, bx, by + 120, by - 20, 68, t * 3, 23975, { face: 'happy', scale: 0.9 }); ctx.globalAlpha = 1; }
        ctx.restore();
        ctx.globalAlpha = 0.5; blob(ctx, bx - 54, by - 54, 28, 17, t, 23985, { fill: '#fff', stroke: null }); ctx.globalAlpha = 1;
        const bi = beat.index(t);
        for (let k = 0; k < 6; k++) {
            const a = k * 1.05 + bi * 0.7, r = 170 + beat.pulse(t) * 50 + (k % 2) * 30;
            ctx.globalAlpha = 0.4 + beat.pulse(t) * 0.6;
            starShape(ctx, bx + Math.cos(a) * r, by + Math.sin(a) * r * 0.7, 12 + beat.pulse(t) * 10, t, 23986 + k, '#FFF3B0');
            ctx.globalAlpha = 1;
        }
        ctx.restore();
        sfx(ctx, 'HMMM…', 330, 540, 90, ennuste, t, { color: '#E9D7FF', dur: 1.2 });
        sfx(ctx, 'PLING!', 760, 700, 120, horo, t, { color: C.gold });
    },
});

// ---------- S5: "Mä katson tuulivoiman tuotantoa Fingridin sivulta" (83.82–88.26) ----------
// A portrait monitor with the flat wind line, Mä tapping it; then the chart fills the tall frame and
// the camera tilts down 2000 px of empty chart to the line lying flat on the floor.
function vv2_tallChart(ctx, t, seed) {
    box(ctx, 30, -720, 1020, 2240, 30, t, seed, { fill: '#2E3440', width: 8 });
    box(ctx, 64, -680, 952, 2160, 12, t, seed + 1, { fill: '#FBF6EC', width: 5 });
    const px0 = 200, px1 = 980, py0 = -560, py1 = 1350;
    setFont(ctx, 30, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62';
    for (let k = 0; k <= 4; k++) {
        const yy = lerp(py1, py0, k / 4);
        if (k) { ctx.save(); ctx.setLineDash([10, 12]); inkLine(ctx, [[px0, yy], [px1, yy]], t, seed + 2 + k, { color: '#D8CBB4', width: 3, amp: 0.4 }); ctx.restore(); }
        ctx.textAlign = 'right'; ctx.textBaseline = 'middle'; ctx.fillText(String(k * 2000), px0 - 16, yy);
    }
    ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic'; ctx.fillText('MW', px0 - 100, py0 - 40);
    ctx.textAlign = 'center'; ['00', '06', '12', '18', '24'].forEach((s, k) => ctx.fillText(s, lerp(px0, px1, k / 4), py1 + 46));
    inkLine(ctx, [[px0, py1], [px1, py1]], t, seed + 10, { width: 5 });
    inkLine(ctx, [[px0, py0], [px0, py1]], t, seed + 11, { width: 5 });
    const pts = [];
    for (let i = 0; i < 48; i++) pts.push([lerp(px0, px1, i / 47), lerp(py1, py0, 0.025 + 0.01 * Math.sin(i * 0.9) + 0.006 * Math.sin(i * 2.3))]);
    glowLine(ctx, pts, { color: '#2B9FD3', width: 8, glow: 14 });
    return { px0, px1, py0, py1, lineY: py1 - 0.025 * (py1 - py0) };
}
vscene({
    name: 'vv2_tuulivoima', start: 83.82, end: 88.26,
    draw(ctx, t) {
        const tuotantoa = word('tuotantoa', 85.36).s, fingrid = word('Fingridin', 86.67).s;
        const taps = vv2_beatsIn(tuotantoa, 88.26);
        const tapPulse = punch(t, taps, 10);
        if (t < fingrid) {
            ctx.save();
            vv2_cam(ctx, { zoom: lerp(1.0, 1.07, span(t, 83.82, fingrid)) * (1 + 0.03 * punch(t, [83.82, tuotantoa])), ax: 420, ay: 900, sx: 420 + lerp(0, 20, span(t, 83.82, fingrid)) });
            ctx.drawImage(wash('vv2-office', '#E9DFC9', ['#DCCFB0', '#F2E8D2', '#D9C6A3']), -60, -60, W + 120, H + 120);
            nightWindow(ctx, t, 760, 540, 250, 250, 23700);
            floorBand(ctx, t, 1440, '#B98656', '#946640', 23710);
            // a portrait monitor with the wind production chart, the line flat on the floor
            box(ctx, 340, 1160, 80, 90, 6, t, 23720, { fill: '#B5BDC6' });
            box(ctx, 80, 550, 600, 620, 22, t, 23721, { fill: '#2E3440', width: 8 });
            const ch = v2_windChart(ctx, t, 104, 574, 552, 572, { seed: 23722 });
            // Mä behind the desk, tapping the screen on the beats
            const tap = t >= tuotantoa ? tapPulse : 0;
            drawMa(ctx, 840, 1400, 1.2, t, {
                armL: [-0.1 + tap * 0.22, 0.12 + tap * 0.15], armR: [1.3, 0.2], eyes: 'dot', mouth: t >= tuotantoa ? 'flat' : 'o', look: -1, lean: -0.06, blush: 0.2,
                bob: beat.pulse(t) * 4,
            });
            box(ctx, 20, 1236, 1040, 40, 8, t, 23730, { fill: '#A8703C' });
            box(ctx, 50, 1276, 980, 500, 6, t, 23731, { fill: '#8E5A34' });
            // a tumbleweed rolls along the desk
            const tw = span(t, 84.3, fingrid + 0.05);
            if (tw > 0 && tw < 1) v2_tumbleweed(ctx, t, lerp(W + 120, -160, tw), 1176 - Math.abs(Math.sin(tw * 16)) * 60, 62, 23740);
            ctx.restore();
            taps.forEach((b, i) => sfx(ctx, 'TAP', 560 + (i % 2) * 40, 980, 76, b, t, { color: '#fff', rot: i % 2 ? 0.12 : -0.1, dur: 0.35 }));
            return;
        }
        // the chart fills the frame; the camera tilts from the empty top down to the flat line
        const down = ease.inOut(span(t, fingrid, fingrid + 0.85));
        ctx.save();
        vv2_cam(ctx, { zoom: 1 + 0.025 * tapPulse, ax: 540, ay: 960, sy: 960 + lerp(1000, 0, down) });
        ctx.drawImage(wash('vv2-office', '#E9DFC9', ['#DCCFB0', '#F2E8D2', '#D9C6A3']), -60, -800, W + 120, H + 900);
        const ch = vv2_tallChart(ctx, t, 23750);
        const tw = span(t, fingrid + 0.6, 88.26);
        if (tw > 0) v2_tumbleweed(ctx, t, lerp(ch.px1 + 80, ch.px0 - 200, tw), ch.lineY - 62 - Math.abs(Math.sin(tw * 12)) * 60, 72, 23770);
        // her finger comes in from below once the camera reaches the line
        const fin = ease.out(span(t, fingrid + 0.6, fingrid + 0.85));
        if (fin > 0) {
            const fx = 620, fy = lerp(ch.lineY - 30, ch.lineY - 140, 1 - tapPulse) + (1 - fin) * 500;
            inkLine(ctx, [[fx + 40, fy + 10], [fx + 420, fy + 420]], t, 23780, { width: 70 + LINE * 2 });
            inkLine(ctx, [[fx + 40, fy + 10], [fx + 420, fy + 420]], t, 23780, { color: C.sweater, width: 70, amp: 0 });
            blob(ctx, fx + 40, fy + 10, 46, 40, t, 23781, { fill: C.skin });
            box(ctx, fx - 40, fy - 14, 80, 30, 14, t, 23782, { fill: C.skin });
        }
        ctx.restore();
        taps.filter((b) => b > fingrid + 0.6).forEach((b, i) => sfx(ctx, 'TAP', 440 + (i % 2) * 70, 1060, 84, b, t, { color: '#fff', rot: i % 2 ? 0.12 : -0.1, dur: 0.35 }));
    },
});

// ---------- S6: "Tuuli, puhalla mulle vielä" (88.26–91.28) ----------
// Mä at the foot of a tall turbine puffs her cheeks and blows up at the rotor; it starts on the beat,
// the little wind chart jumps, Sä shrinks. The camera rises with the wind.
vscene({
    name: 'vv2_puhalla', start: 88.26, end: 91.28,
    draw(ctx, t) {
        const puhalla = word('puhalla', 88.92).s, mulle = word('mulle', 89.7).s, viela = word('vielä', 90.21).s;
        const blow = BEATS.find((b) => b >= puhalla - 0.05);
        const pull = ease.inOut(span(t, mulle, 91.28));
        ctx.save();
        vv2_cam(ctx, { zoom: lerp(1.08, 0.98, pull) * (1 + 0.04 * punch(t, [88.26, blow, viela])), ax: 540, ay: 1050, sy: 1050 + lerp(-50, 20, ease.inOut(span(t, 88.26, blow))) });
        ctx.drawImage(wash('vv2-hill', '#BFD3E4', ['#A9C6DE', '#D9E4EC', '#9FC0DA']), -80, -80, W + 160, H + 160);
        const wind = t >= blow ? ease.in(span(t, blow, blow + 1.2)) : 0;
        for (let k = 0; k < 4; k++) { const x = ((k * 360 + (t - 88.26) * (40 + wind * 600)) % (W + 400)) - 200; blob(ctx, x, 470 + (k % 2) * 110 + k * 30, 110, 40, t, 23800 + k, { fill: '#F5F6F1', width: 4 }); }
        blob(ctx, 540, 1560, 900, 240, t, 23810, { fill: '#7FA05A' });
        box(ctx, -80, 1560, W + 160, 600, 0, t, 23811, { fill: '#7FA05A', stroke: null });
        // the tall turbine starts on the beat
        const dt = Math.max(0, t - blow);
        const rot = 0.4 + (dt < 1 ? 2.5 * dt * dt : 2.5 + 5 * (dt - 1)) + (t >= viela ? 2 * (t - viela) * (t - viela) : 0);
        v2_turbine(ctx, t, 720, 1460, 700, 240, rot, 23820, { face: t >= blow ? 'happy' : 'sleep' });
        // the wind chart on a sign: the line jumps up
        inkLine(ctx, [[110, 1440], [110, 650]], t, 23830, { width: 10, color: '#8A5A32' });
        v2_windChart(ctx, t, 40, 450, 380, 210, { level: span(t, blow + 0.3, blow + 1.4), labels: false, seed: 23840 });
        // Mä blows: inhale (cheeks puffed), then FUUH up at the rotor
        const inhale = t < blow, puff2 = t >= viela && t < viela + 0.5;
        const s = 1.25, mx = 290, feet = 1440, bob = beat.pulse(t) * 6;
        drawMa(ctx, mx, feet, s, t, {
            lean: inhale ? -0.05 : 0.06, tilt: inhale ? 0.05 : -0.18, armL: inhale ? [0.9, 2.0] : [-0.2, -0.3], armR: inhale ? [0.9, 2.0] : [-0.5, -0.2],
            eyes: inhale ? 'closed' : 'wide', mouth: inhale || puff2 ? 'flat' : 'o', blush: 1, bob,
        });
        if (inhale || puff2) { const [hx, hy] = v2_head(mx, feet, s, bob); for (const sd of [-1, 1]) blob(ctx, hx + sd * 56, hy + 38, 26, 23, t, 23860 + sd, { fill: '#F4A592', width: 4 }); }
        if (!inhale) for (let k = 0; k < 5; k++) {
            const ph = ((t - blow) * 1.6 + k * 0.2) % 1;
            const pts = []; for (let j = 0; j <= 10; j++) { const u = j / 10; pts.push([lerp(370, 690, u) + ph * 40 + (k - 2) * 26, lerp(1000, 720, u) - ph * 60 + Math.sin(u * 8 + t * 10 + k) * 12]); }
            ctx.globalAlpha = 0.85 * (1 - ph); inkLine(ctx, pts, t, 23870 + k, { color: '#FFFFFF', width: 6, amp: 0.5 }); ctx.globalAlpha = 1;
        }
        // Sä shrinks back towards orange on a chart floor between Mä and the tower
        const v = meterValue(t);
        chartFloor(ctx, t, 430, 640, 1430, { values: [20, 24, 0, 14], barW: 36, gap: 22, skip: [2], ticks: [[450, '18'], [620, '21']], seed: 23850 });
        drawSa(ctx, 545, 1430, 104, 100 + v * 9, t, { price: v, face: t >= mulle ? 'happy' : 'worried', squash: beat.pulse(t) * 0.3, bob: beat.pulse(t) * 8, armsUp: t >= mulle ? 1 : 0, tagScale: 0.85 });
        ctx.restore();
        sfx(ctx, 'FUUH!', 470, 860, 150, blow, t, { color: '#FFFFFF', dur: 0.8, rot: -0.2 });
        sfx(ctx, 'FUUH!', 500, 800, 110, viela, t, { color: '#BFE3FF', rot: -0.1, dur: 0.6 });
        sfx(ctx, 'VUUM', 780, 470, 90, mulle, t, { color: C.gold, rot: 0.1, dur: 0.5 });
    },
});
