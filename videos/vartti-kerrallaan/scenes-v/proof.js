// Vertical proof segment 30.4–51.1 s (the story is in scenes/proof.js): floor heating off and
// wool socks -> "sä päätät" -> Olkiluoto -> chorus stage -> laundry at 3 am.
// Shared vertical helpers for every section: vp_curtains (stage curtains for the tall frame).
//
// These scenes were first laid out on an action band 170 px higher; each draw() shifts its content
// down by VP_SHIFT after the full-frame background. New scenes use SAFE_V coordinates directly.
const VP_SHIFT = 170;

// ---------- shared: stage curtains for the tall frame ----------
function vp_curtains(ctx, t, { open = 1 } = {}) {
    const cw = lerp(W / 2 + 40, 150, open); // open = 1: narrow drapes at the sides
    for (const side of [-1, 1]) {
        const x0 = side < 0 ? -30 : W - cw, x1 = side < 0 ? cw : W + 30;
        const pts = side < 0 ? [[x0, -20], [x1, -20], [x1 - 20, 520], [x1 - 60, 1200], [x1 - 20, H + 20], [x0, H + 20]]
            : [[x0, -20], [x1, -20], [x1, H + 20], [x0 + 20, H + 20], [x0 + 60, 1200], [x0 + 20, 520]];
        shape(ctx, pts, t, 600 + side, { fill: C.curtain, amp: 1 });
        for (let k = 1; k < 3; k++) { const fx = side < 0 ? x0 + k * 55 : x1 - k * 55; inkLine(ctx, [[fx, 0], [fx + side * 14, 900], [fx, H]], t, 610 + k * side, { color: '#9E2220', width: 6, amp: 1 }); }
        blob(ctx, side < 0 ? cw - 40 : W - cw + 40, 980, 22, 14, t, 620 + side, { fill: C.gold });
    }
    const pts = [[-20, -20], [W + 20, -20], [W + 20, 250]];
    for (let x = W; x >= 0; x -= 108) pts.push([x, 282], [x - 54, 250]);
    pts.push([-20, 250]);
    shape(ctx, pts, t, 630, { fill: C.curtain, amp: 1 });
}

// ---------- S1: floor heating off, wool socks on (30.40–34.10) ----------
vscene({
    name: 'vp_lattia', start: 30.4, end: 34.10,
    draw(ctx, t) {
        const pois = word('pois', 32).s, sukat = word('villasukat', 32.6).s, jalkaan = word('jalkaan', 33.5).s;
        const z = 1 + 0.05 * punch(t, [pois, jalkaan]);
        camera(ctx, { zoom: z * lerp(1.0, 1.07, span(t, 30.4, 34.1)), y: lerp(0, -30, span(t, 30.4, 34.1)) });
        ctx.drawImage(wash('room-warm', '#F3E2C7', ['#F7D9A8', '#EBC9A0', '#F2E6D0', '#E8C2A0']), 0, 0);
        ctx.translate(0, VP_SHIFT);
        for (let x = 60; x < W; x += 120) inkLine(ctx, [[x, -VP_SHIFT - 40], [x, 1160]], t, 700 + x, { color: '#E6CFAE', width: 10, amp: 0.6 });
        nightWindow(ctx, t, 640, 300, 330, 300, 710, { snow: t > pois ? 16 : 4 });
        floorBand(ctx, t, 1160);
        // the thermostat, big on the wall
        const tx = 220, ty = 600;
        ctx.save(); ctx.translate(tx, ty); ctx.scale(1.3, 1.3);
        box(ctx, -60, -80, 120, 160, 18, t, 720, { fill: '#FBF6EC' });
        const heat = 1 - span(t, pois, pois + 0.35);
        blob(ctx, 0, -10, 40, 40, t, 721, { fill: heat > 0.5 ? '#F7B267' : '#BFD8EE' });
        const da = lerp(-2.4, 0.9, 1 - heat);
        inkLine(ctx, [[0, -10], [Math.cos(da) * 30, -10 + Math.sin(da) * 30]], t, 722, { width: 6 });
        blob(ctx, 0, 50, 8, 8, t, 723, { fill: heat > 0.5 ? C.high : '#8C99A6', width: 3 });
        ctx.restore();
        // heat squiggles rise from the floor, tall in this frame
        if (heat > 0.01) for (let i = 0; i < 8; i++) {
            const x = 80 + i * 132, ph = (t * 0.8 + i * 0.37) % 1;
            const pts = []; for (let k = 0; k <= 10; k++) pts.push([x + Math.sin(k * 0.9 + t * 6 + i) * 16, 1210 - ph * 420 - k * 18]);
            ctx.globalAlpha = heat * (1 - ph) * 0.9; inkLine(ctx, pts, t, 730 + i, { color: '#F08A3C', width: 8, amp: 0.5 }); ctx.globalAlpha = 1;
        }
        // Mä, big in the middle
        const cold = span(t, pois + 0.1, pois + 0.3) * (1 - span(t, jalkaan, jalkaan + 0.2));
        const happy = t >= jalkaan;
        const pose = t < pois + 0.15
            ? { armL: [-0.3, 0.15], armR: [1.35, 0.2], mouth: 'flat', look: -1, tilt: -0.05 }
            : happy ? { armL: [-0.9, -0.6], armR: [-0.9, -0.6], mouth: 'open', eyes: 'closed', bob: beat.pulse(t) * 18, blush: 1 }
                : { armL: [0.9, 2.2], armR: [0.9, 2.2], mouth: 'grit', eyes: 'wide', shiver: 12 * cold + 4, blush: 0 };
        drawMa(ctx, 560, 1280, 1.5, t, { ...pose, socks: happy });
        if (cold > 0.2 && !happy) for (let i = 0; i < 3; i++) { const p = ((t * 1.3 + i * 0.33) % 1); ctx.globalAlpha = 1 - p; blob(ctx, 660 + i * 34, 640 - p * 70, 12 + p * 12, 10 + p * 10, t, 740 + i, { fill: '#DCEBFA', width: 3 }); ctx.globalAlpha = 1; }
        // the socks drop from the top of the frame straight onto the feet
        if (t >= sukat && t < jalkaan + 0.05) {
            for (const [k, side] of [[0, -1], [1, 1]]) {
                const p = ease.in(span(t, sukat + k * 0.14, jalkaan));
                const x = lerp(560 + side * 220, 560 + side * 40, p), y = lerp(-160, 1215, p);
                drawSock(ctx, x, y, (1 - p) * 7 * side + k, 1.6 - p * 0.6, t, 750 + k * 20);
            }
        }
        sfx(ctx, 'NAKS!', tx + 40, ty - 190, 120, pois, t, { color: C.gold });
        sfx(ctx, 'BRRR', 820, 860, 100, pois + 0.35, t, { color: '#BFD8EE', rot: 0.1, dur: 0.6 });
        sfx(ctx, 'HOP!', 820, 1060, 130, jalkaan, t, { color: C.low, rot: -0.15 });
    },
});

// ---------- S2: "sä päätät, milloin mä syön ja milloin meen saunaan" (34.10–37.76) ----------
vscene({
    name: 'vp_paattaa', start: 34.10, end: 37.76,
    draw(ctx, t) {
        const sa = word('sä', 34.1).s, paatat = word('päätät', 34.45).s, syon = word('syön', 35.3).s;
        const milloin2 = word('milloin', 36.0).s, saunaan = word('saunaan', 36.9).s;
        // the camera looks up at the boss, then tilts down when the price (and Sä) drops
        const dipCam = ease.inOut(span(t, milloin2, milloin2 + 0.5));
        camera(ctx, { zoom: 1 + 0.05 * punch(t, [sa + 0.22, syon, saunaan]), y: lerp(60, 0, dipCam) });
        ctx.drawImage(wash('boss-violet', '#CDBDEB', ['#B7A3E0', '#E3C7E8', '#A9C2EA', '#D9B8F0']), -60, -260, W + 120, H + 520); // past the frame: the camera tilts
        ctx.translate(0, VP_SHIFT);
        floorBand(ctx, t, 1180, '#7C5FA8', '#5E4486', 520);
        // sauna door at the right
        const dx = 700, dy = 600, dw = 270, dh = 580;
        box(ctx, dx - 14, dy - 14, dw + 28, dh + 28, 6, t, 800, { fill: '#8A5A32' });
        const open = span(t, saunaan + 0.1, saunaan + 0.35);
        box(ctx, dx, dy, dw, dh, 4, t, 801, { fill: '#3A2418' });
        if (open < 1) {
            ctx.save(); ctx.translate(dx, dy); ctx.scale(1 - open * 0.85, 1);
            box(ctx, 0, 0, dw, dh, 4, t, 802, { fill: '#C68A4C' });
            box(ctx, dw * 0.28, 70, dw * 0.44, 130, 8, t, 803, { fill: '#F7D49A' });
            ctx.restore();
        }
        if (open > 0) for (let i = 0; i < 8; i++) { const p = ((t - saunaan) * 0.9 + i * 0.13) % 1; ctx.globalAlpha = (1 - p) * open; blob(ctx, dx + 60 + i * 24 - p * 120, dy + 200 - p * 420, 50 + p * 70, 40 + p * 60, t, 810 + i, { fill: '#F4F1EA', width: 3 }); ctx.globalAlpha = 1; }
        // Sä: the boss, a towering price bar with a crown; drops from the top, then dips (sauna time)
        const drop = ease.out(span(t, sa, sa + 0.24));
        const land = t >= sa + 0.24 ? Math.exp(-(t - sa - 0.24) * 9) : 0;
        const dip = ease.back(span(t, milloin2, milloin2 + 0.35));
        const h = lerp(820, 260, dip);
        chartFloor(ctx, t, 60, 560, 1250, { values: Q.slice(60, 69), barW: 44, gap: 12, skip: [3, 4, 5], ticks: [[90, '15:00'], [520, '17:00']] });
        if (t >= sa) drawSa(ctx, 300, 1250 - (1 - drop) * 1700, 230, h, t, {
            price: lerp(38, 3, dip), face: dip > 0.5 ? 'happy' : 'smug', crown: true,
            squash: land, armsUp: t >= paatat ? 1 - 0.3 * beat.pulse(t) : 0, bob: beat.pulse(t) * 10,
        });
        sfx(ctx, 'TÖMS!', 330, 1120, 120, sa + 0.22, t, { color: C.high, rot: -0.08, dur: 0.5 });
        // Mä: attentive -> eats -> towel and runs into the sauna
        const run = ease.in(span(t, saunaan, saunaan + 0.7));
        const eating = t >= syon && t < saunaan;
        const chew = eating && beat.phase(t) < 0.5;
        ctx.save();
        if (run > 0) { ctx.globalAlpha = 1 - span(t, saunaan + 0.45, saunaan + 0.7); }
        drawMa(ctx, lerp(740, 840, run), lerp(1290, 1180, run), lerp(1.2, 1.0, run), t, {
            towel: t >= saunaan, lean: run * 0.3,
            eyes: t < syon ? 'wide' : t >= saunaan ? 'closed' : 'dot', mouth: eating ? (chew ? 'open' : 'smile') : t >= saunaan ? 'open' : 'flat',
            armL: eating ? [-1.0, -1.2] : t >= saunaan ? [-1.2, 0] : [1.3, 0.1], armR: eating ? [0.9, 0.4] : t >= saunaan ? [-1.2, 0] : [1.3, 0.1],
            bob: t >= saunaan ? Math.abs(Math.sin(t * 22)) * 20 : 0,
            hold: eating ? (c, [l, r]) => {
                box(c, r[0] - 70, r[1] - 8, 140, 20, 10, t, 820, { fill: '#FFFFFF' });
                blob(c, r[0], r[1] - 22, 46, 18, t, 821, { fill: '#E3A55A' }); // a karjalanpiirakka
                inkLine(c, [[l[0], l[1]], [l[0] + 40, l[1] - 50]], t, 822, { width: 6, color: '#9AA4AE' });
            } : null,
        });
        ctx.restore();
        sfx(ctx, 'NAM!', 760, 640, 120, syon, t, { color: C.gold, rot: 0.12 });
        sfx(ctx, 'PLING!', 330, 760, 110, milloin2, t, { color: C.low });
        sfx(ctx, 'SIH!', 830, 470, 130, saunaan + 0.2, t, { color: '#FFFFFF', rot: -0.1 });
    },
});

// ---------- S3: "Olkiluoto kolme, älä laukea nyt" + nyt nyt nyt (37.76–43.33) ----------
// The camera starts on the stars and tilts down to the plant on its island, Mä praying on the
// shore in front; on the "nyt" ad-libs the frame shakes and NYT! stacks up the screen.
function vp_plant(ctx, t, p, strain) {
    blob(ctx, 540, 860, 560, 80, t, 910, { fill: '#6B7480' });
    box(ctx, 560, 640, 400, 220, 8, t, 911, { fill: '#D6DCE3' });
    for (let k = 0; k < 5; k++) box(ctx, 590 + k * 72, 690, 40, 54, 4, t, 912 + k, { fill: '#F7D49A', width: 3 });
    box(ctx, 160, 520, 340, 340, 12, t, 920, { fill: '#F2F4F7' });
    blob(ctx, 330, 520, 170, 86, t, 921, { fill: '#F2F4F7' });
    box(ctx, 162, 516, 336, 30, 0, t, 922, { fill: '#F2F4F7', stroke: null });
    inkLine(ctx, [[860, 640], [860, 420]], t, 923, { width: 28 }); inkLine(ctx, [[860, 640], [860, 424]], t, 924, { color: '#D6DCE3', width: 18, amp: 0 });
    const lamp = p > 0.3;
    blob(ctx, 330, 426, 24, 24, t, 925, { fill: lamp ? C.high : '#7A3030', width: 4 });
    if (lamp) { ctx.globalAlpha = 0.35 * p; blob(ctx, 330, 426, 96, 96, t, 926, { fill: C.high, stroke: null }); ctx.globalAlpha = 1; }
    for (const s of [-1, 1]) {
        blob(ctx, 330 + s * 60, 650, 24, 28, t, 930 + s, { fill: '#fff', width: 4 });
        blob(ctx, 330 + s * 60 + (strain ? 0 : -7), 655, 9, 12, t, 932 + s, { fill: INK, stroke: null });
        inkLine(ctx, [[330 + s * 86, 606 - (strain ? s * 9 : 0)], [330 + s * 34, 615 + (strain ? s * 9 : 0)]], t, 934 + s, { width: 5 });
    }
    if (strain) { box(ctx, 282, 720, 96, 36, 8, t, 936, { fill: '#fff', width: 4 }); inkLine(ctx, [[284, 738], [376, 738]], t, 937, { width: 3 }); for (const xx of [306, 330, 354]) inkLine(ctx, [[xx, 722], [xx, 754]], t, 938 + xx, { width: 3 }); }
    else inkLine(ctx, [[300, 736], [316, 726], [332, 736], [348, 726], [362, 736]], t, 936, { width: 5 });
    for (let i = 0; i < 2; i++) { const q = ((t * 0.8 + i * 0.5) % 1); blob(ctx, 470 + i * 20, 590 + q * 90, 10, 14, t, 940 + i, { fill: '#9FD3F5', width: 3 }); }
}
vscene({
    name: 'vp_olkiluoto', start: 37.76, end: 43.33,
    meterWobble: (t) => (t > 41.4 ? 6 : 0),
    draw(ctx, t) {
        const ala = word('älä', 40.3).s;
        const nyts = BEATS.filter((b) => b >= 41.5 && b < 43.2);
        const p = punch(t, nyts, 7);
        const sh = shake(t, p * 16);
        const tilt = ease.inOut(span(t, 37.76, 39.6)); // stars -> plant
        const push = ease.inOut(span(t, 39.6, 41.4));
        camera(ctx, { zoom: lerp(1.0, 1.12, push) * (1 + 0.05 * p), y: lerp(620, 0, tilt) + lerp(0, -40, push) + sh.y, x: sh.x });
        ctx.drawImage(wash('night-coast', '#1E2A4A', ['#2B3A66', '#3A2F5E', '#1A2540', '#33507A']), 0, 0);
        ctx.save(); ctx.scale(1, -1); // the tilt starts above the frame: a mirrored wash continues the sky seamlessly
        ctx.drawImage(wash('night-coast', '#1E2A4A', ['#2B3A66', '#3A2F5E', '#1A2540', '#33507A']), 0, 0);
        ctx.restore();
        ctx.translate(0, VP_SHIFT);
        // a tall sky: stars above the frame top too, for the tilt
        const r = rng(901);
        for (let i = 0; i < 140; i++) { const x = r() * W, y = -640 + r() * 1400; ctx.globalAlpha = 0.4 + 0.6 * Math.abs(Math.sin(t * 2 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, 4, 4); }
        ctx.globalAlpha = 1;
        blob(ctx, 300, -300, 70, 70, t, 905, { fill: '#F7EBC0', width: 4 });
        for (let i = 0; i < 90; i++) { const x = r() * W, y = -H + r() * H; ctx.globalAlpha = 0.4 + 0.6 * Math.abs(Math.sin(t * 2.3 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, 4, 4); }
        ctx.globalAlpha = 1;
        // the sea
        box(ctx, -60, 840, W + 120, 1200, 0, t, 902, { fill: '#2B5F8C' });
        for (let k = 0; k < 7; k++) { const pts = []; for (let x = -20; x <= W + 20; x += 40) pts.push([x, 890 + k * 70 + Math.sin(x * 0.02 + t * 3 + k) * 7]); inkLine(ctx, pts, t, 903 + k, { color: '#4C82B3', width: 4, amp: 0.4 }); }
        const shk = shake(t, p * 9, 5);
        ctx.save(); ctx.translate(shk.x, shk.y);
        vp_plant(ctx, t, p, t >= ala);
        ctx.restore();
        // the shore in front: Mä praying, Sä worried and growing with the price
        blob(ctx, 420, 1300, 640, 150, t, 950, { fill: '#4E5763' });
        drawSa(ctx, 790, 1230, 140, lerp(260, 470, span(t, 38, 42)), t, { price: meterValue(t), tagScale: 0.9, face: 'worried', sweat: true, bob: beat.pulse(t) * 6 + p * 10 });
        drawMa(ctx, 380, 1290, 1.3, t, { armL: [2.2, -2.3], armR: [2.2, -2.3], eyes: 'closed', mouth: t >= ala ? 'o' : 'wavy', tilt: 0.08, shiver: p * 6 });
        // NYT! climbs the frame on each beat of the ad-lib
        nyts.forEach((b, i) => sfx(ctx, 'NYT!', [300, 760, 360, 720][i % 4], [1080, 880, 640, 420][i % 4], 130 + i * 20, b, t, { color: i % 2 ? C.gold : C.high, rot: i % 2 ? 0.14 : -0.14, dur: 0.42 }));
        flash(ctx, span(t, 43.15, 43.33) * 0.9);
    },
});

// ---------- S4: chorus stage "Mä elän vartin kerrallaan" (43.33–46.69) ----------
vscene({
    name: 'vp_kertosae1', start: 43.33, end: 46.69,
    draw(ctx, t) {
        const vartin = word('vartin', 44.2).s;
        const downs = DOWNBEATS.filter((d) => d >= 43.3 && d < 46.7);
        camera(ctx, { zoom: 1 + 0.035 * punch(t, downs, 5) });
        ctx.drawImage(wash('stage-sunburst', '#F6C38A', ['#F9A86B', '#F7D36B', '#F08FA0', '#FBE3A8'], { rays: 18, blur: 30 }), 0, 0);
        ctx.translate(0, VP_SHIFT);
        // the quarter clock above the stage: one quarter lights up per beat
        const cx = W / 2, cy = 590, R = 250;
        blob(ctx, cx, cy, R + 18, R + 18, t, 1000, { fill: '#FBF3E2' });
        const nb = beat.after(43.33, t);
        const cols = [C.low, C.mid, C.high, '#8E6BD6'];
        for (let k = 0; k < Math.min(4, nb); k++) {
            ctx.beginPath(); ctx.moveTo(cx, cy); ctx.arc(cx, cy, R, -Math.PI / 2 + k * Math.PI / 2, -Math.PI / 2 + (k + 1) * Math.PI / 2); ctx.closePath();
            ctx.fillStyle = cols[(k + Math.floor(nb / 4)) % 4]; ctx.globalAlpha = 0.85; ctx.fill(); ctx.globalAlpha = 1;
        }
        blob(ctx, cx, cy, R, R, t, 1001, { fill: null, width: 7 });
        for (let k = 0; k < 4; k++) inkLine(ctx, [[cx, cy], [cx + Math.cos(-Math.PI / 2 + k * Math.PI / 2) * R, cy + Math.sin(-Math.PI / 2 + k * Math.PI / 2) * R]], t, 1002 + k, { width: 5 });
        const handA = -Math.PI / 2 + (nb + ease.back(beat.phase(t) < 0.25 ? beat.phase(t) * 4 : 1) - 1) * Math.PI / 2;
        inkLine(ctx, [[cx, cy], [cx + Math.cos(handA) * R * 0.85, cy + Math.sin(handA) * R * 0.85]], t, 1010, { width: 14 });
        blob(ctx, cx, cy, 20, 20, t, 1011, { fill: INK });
        floorBand(ctx, t, 1180, '#B8794A', '#8E5A34', 1020);
        // Sä: one bar, then four quarter bars (the real 06:00–07:00 quarters of 2.11.2026)
        const split = ease.back(span(t, vartin, vartin + 0.3));
        const qx = (k) => 230 + k * 140;
        if (t >= vartin) chartFloor(ctx, t, qx(0) - 50, qx(3) + 50, 1250, { ticks: [0, 3].map((k) => [qx(k), `06:${String(k * 15).padStart(2, '0')}`]) });
        if (t < vartin) drawSa(ctx, 420, 1250, 190, 380, t, { price: 10.6, face: 'happy', bob: beat.pulse(t) * 28, squash: beat.pulse(t) * 0.6 });
        else for (let k = 0; k < 4; k++) {
            const v = Q[24 + k];
            const x = lerp(420, qx(k), split);
            const hop = (beat.index(t) + k) % 2 === 0 ? beat.pulse(t, 6) * 60 : 0;
            drawSa(ctx, x, 1250, 104, 110 + v * 11, t, { price: v, tagScale: 0.72, face: k % 2 ? 'happy' : 'star', bob: hop, squash: hop / 140, armsUp: hop > 10 ? 1 : 0.3 });
        }
        // Mä dances at the right
        const bi = beat.index(t);
        drawMa(ctx, 800, 1280, 1.05, t, { bob: beat.pulse(t) * 28, eyes: 'closed', mouth: 'open', armL: bi % 2 ? [-1.1, -0.4] : [0.2, -1.4], armR: bi % 2 ? [0.2, -1.4] : [-1.1, -0.4], lean: bi % 2 ? 0.06 : -0.06, blush: 1 });
        sfx(ctx, 'POKS!', 420, 870, 130, vartin, t, { color: C.high });
        ctx.translate(0, -VP_SHIFT);
        vp_curtains(ctx, t);
    },
});

// ---------- S5: "pyykit pyörii kolmelta, kun muut nukkuu vaan" (46.69–51.10) ----------
// Top half: the neighbours' block through the window, lights going out on the beat.
// Bottom half: the washing machine at 03:00 and proud Mä.
vscene({
    name: 'vp_pyykit', start: 46.69, end: 51.10,
    draw(ctx, t) {
        const kolmelta = word('kolmelta', 47.8).s, muut = word('muut', 48.7).s, nukkuu = word('nukkuu', 49.1).s;
        // start close on the machine, tilt up to the neighbours on "muut", back down on "nukkuu"
        const up = ease.inOut(span(t, muut - 0.5, muut)) * (1 - ease.inOut(span(t, nukkuu + 0.6, nukkuu + 1.2)));
        camera(ctx, { zoom: lerp(1.12, 1.0, ease.out(span(t, 46.69, 47.6))) * (1 + 0.04 * punch(t, [46.69, kolmelta])), y: lerp(-80, 140, up) });
        ctx.drawImage(wash('night-room', '#2E3A63', ['#3A4A7A', '#26335A', '#45406E']), -60, -260, W + 120, H + 520); // past the frame: the camera tilts
        ctx.translate(0, VP_SHIFT);
        // the big window with the neighbours' block
        box(ctx, 60, 250, 960, 600, 10, t, 1101, { fill: '#E9DCC4' });
        box(ctx, 80, 270, 920, 560, 6, t, 1102, { fill: '#1B2547' });
        const off = BEATS.filter((b) => b >= muut - 0.05 && b <= t).length;
        box(ctx, 150, 330, 780, 520, 6, t, 1103, { fill: '#5A6488' });
        for (let k = 0; k < 6; k++) {
            const wx = 190 + (k % 3) * 250, wy = 370 + Math.floor(k / 3) * 220;
            const dark = k < off;
            box(ctx, wx, wy, 200, 170, 8, t, 1180 + k, { fill: dark ? '#1B2340' : '#F7D49A' });
            blob(ctx, wx + 100, wy + 120, 40, 34, t, 1190 + k, { fill: dark ? '#56628A' : '#E8B98F', width: 4 });
            if (dark) { inkLine(ctx, [[wx + 84, wy + 116], [wx + 96, wy + 118]], t, 1200 + k, { width: 3 }); inkLine(ctx, [[wx + 106, wy + 118], [wx + 118, wy + 116]], t, 1210 + k, { width: 3 }); }
            if (dark) { const zp = ((t - muut) * 1.2 + k * 0.3) % 1; setFont(ctx, 34 + zp * 20, { weight: 800 }); ctx.globalAlpha = 1 - zp; ctx.fillStyle = '#C9D3E3'; ctx.fillText('z', wx + 150 + zp * 20, wy + 70 - zp * 50); ctx.globalAlpha = 1; }
        }
        inkLine(ctx, [[540, 270], [540, 830]], t, 1104, { width: 12, color: '#E9DCC4' });
        floorBand(ctx, t, 1230, '#3B3F5E', '#2A2D47', 1100);
        // the washing machine
        const mx = 60, my = 870, mw = 430, mh = 420;
        box(ctx, mx, my, mw, mh, 26, t, 1110, { fill: '#F4F6F8' });
        box(ctx, mx + 22, my + 18, mw - 44, 64, 12, t, 1111, { fill: '#DDE3EA' });
        box(ctx, mx + 230, my + 28, 160, 44, 8, t, 1112, { fill: '#1D2B24' });
        setFont(ctx, 36, { family: FONT.mono, weight: 700 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillStyle = t >= kolmelta ? (Math.floor(t * 2) % 2 ? '#7CF2B6' : '#3FA878') : '#3FA878'; ctx.fillText('03:00', mx + 310, my + 51);
        const pcx = mx + mw / 2, pcy = my + 250, pr = 130;
        blob(ctx, pcx, pcy, pr + 24, pr + 24, t, 1113, { fill: '#C9D1DA', width: 6 });
        blob(ctx, pcx, pcy, pr, pr, t, 1114, { fill: '#2D6E9E' });
        ctx.save(); ctx.beginPath(); ctx.arc(pcx, pcy, pr - 4, 0, Math.PI * 2); ctx.clip();
        const spin = (t - 46.69) * 7 + beat.pulse(t) * 0.6;
        for (let k = 0; k < 5; k++) { const a = spin + k * 1.26, rr = 50 + (k % 2) * 36; drawSock(ctx, pcx + Math.cos(a) * rr, pcy + Math.sin(a) * rr, a * 2, 0.5, t, 1120 + k * 7); }
        for (let k = 0; k < 10; k++) { const a = spin * 1.4 + k, rr = 26 + (k * 13) % 96; blob(ctx, pcx + Math.cos(a) * rr, pcy + Math.sin(a) * rr, 7, 7, t, 1160 + k, { fill: '#BFE3FF', width: 2 }); }
        ctx.restore();
        // tiny green quarter bars dance on the machine (the low night price)
        for (let k = 0; k < 4; k++) { const v = Q[12 + k]; const hop = (beat.index(t) + k) % 2 ? beat.pulse(t, 6) * 34 : 0; drawSa(ctx, mx + 70 + k * 98, my - 4, 64, 66 + v * 10, t, { color: C.low, face: 'happy', bob: hop, legs: false, armsUp: hop > 5 ? 1 : 0 }); }
        // Mä, proud, with an alarm clock
        drawMa(ctx, 740, 1290, 1.12, t, {
            eyes: t >= nukkuu ? 'closed' : 'dot', mouth: t >= nukkuu ? 'o' : 'smile', bob: beat.pulse(t) * 14,
            armL: [-1.1, -0.2], armR: [0.4, -1.5],
            hold: (c, [l]) => { blob(c, l[0], l[1] - 34, 36, 36, t, 1170, { fill: C.high }); blob(c, l[0], l[1] - 34, 26, 26, t, 1171, { fill: '#fff', width: 3 }); inkLine(c, [[l[0], l[1] - 34], [l[0], l[1] - 54]], t, 1172, { width: 3 }); inkLine(c, [[l[0], l[1] - 34], [l[0] + 12, l[1] - 34]], t, 1173, { width: 3 }); },
        });
        DOWNBEATS.filter((d) => d >= 46.6 && d < 51).forEach((d, i) => sfx(ctx, 'SURR', 300 + (i % 2) * 50, 820, 96, d, t, { color: '#BFE3FF', rot: i % 2 ? 0.1 : -0.1, dur: 0.6 }));
    },
});
