// Chorus 3, 138.69–154.45 s. Introduces Kiinteä (a fixed-price contract: a long, flat, grey bar
// lying down, calm and sleepy) and the neighbour (a calm man in an olive cardigan).
// stage -> the neighbour locks Kiinteä and both sleep in hammocks -> a year riffles past, Mä's
// piggy bank grows fatter -> frost night: the neighbour laughs in a warm window, Mä shivers next
// door, Sä towers outside -> stage hook.

meterKey(139.2, 8.5); meterKey(146.6, 8.5); meterKey(147.4, 6); meterKey(149.0, 6); meterKey(150.0, 45);
meterKey(152.4, 45); meterKey(153.0, 10.5); meterKey(154.4, 10.5);

const c3_Q = SONG.quarterDay.prices; // 2.11.2026 quarter prices (VAT incl.)
const c3_GREY = '#7C8794';

// ---------- Kiinteä: a long, flat, grey bar, calm sleepy face at its right end ----------
// (cx, cy) = centre; w × h (about 5:1); rot turns it about its centre (−π/2 = standing on its left end).
function c3_drawKiintea(ctx, cx, cy, w, h, t, o = {}) {
    const { rot = 0, eyes = 'sleepy', mouth = 'calm', lock = false, tag = 'kiinteä', tagScale = 0.8, squash = 0, breathe = 0, seed = 5100 } = o;
    ctx.save(); ctx.translate(cx, cy); ctx.rotate(rot); ctx.scale(1 + squash * 0.1, 1 - squash * 0.25);
    const bh = h * (1 + breathe * 0.07);
    box(ctx, -w / 2, -bh / 2, w, bh, Math.min(20, h * 0.28), t, seed, { fill: c3_GREY });
    ctx.globalAlpha = 0.22; box(ctx, -w / 2 + 18, -bh / 2 + 9, w - 36, bh * 0.15, 5, t, seed + 1, { fill: '#FFFFFF', stroke: null }); ctx.globalAlpha = 1;
    const fx = w / 2 - h * 0.85, ey = -h * 0.1, k = h / 92;
    for (const sd of [-1, 1]) {
        const ex = fx + sd * 24 * k;
        if (eyes === 'closed') inkLine(ctx, [[ex - 11 * k, ey - 2 * k], [ex, ey + 6 * k], [ex + 11 * k, ey - 2 * k]], t, seed + 3 + sd, { width: 4.5 * k });
        else if (eyes === 'sleepy') {
            blob(ctx, ex, ey + 4 * k, 5 * k, 4 * k, t, seed + 5 + sd, { fill: INK, stroke: null, amp: 0.3 });
            inkLine(ctx, [[ex - 12 * k, ey], [ex + 12 * k, ey - 1 * k]], t, seed + 3 + sd, { width: 4.5 * k });
        } else blob(ctx, ex, ey, 6 * k, 8 * k, t, seed + 5 + sd, { fill: INK, stroke: null, amp: 0.3 });
    }
    ctx.globalAlpha = 0.45; for (const sd of [-1, 1]) blob(ctx, fx + sd * 44 * k, ey + 16 * k, 10 * k, 6 * k, t, seed + 8 + sd, { fill: C.cheek, stroke: null, amp: 0.4 }); ctx.globalAlpha = 1;
    const my = ey + 24 * k;
    if (mouth === 'calm') inkLine(ctx, [[fx - 10 * k, my - 2 * k], [fx, my + 3 * k], [fx + 10 * k, my - 2 * k]], t, seed + 11, { width: 4 * k });
    else if (mouth === 'snore') blob(ctx, fx, my, 6 * k, 7 * k, t, seed + 11, { fill: '#5A2E2E', width: 3 * k });
    else if (mouth === 'yawn') blob(ctx, fx, my + 2 * k, 11 * k, 14 * k, t, seed + 11, { fill: '#5A2E2E', width: 3.5 * k });
    ctx.restore();
    if (lock) { // padlock hanging on the middle of the bar, always upright
        const lx = cx - Math.cos(rot) * w * 0.1, ly = cy - Math.sin(rot) * w * 0.1;
        c3_padlock(ctx, lx, ly + 8, h / 92, t, seed + 20, lock);
    }
    if (tag) {
        const ext = Math.abs(Math.sin(rot)) * w / 2 + Math.abs(Math.cos(rot)) * h / 2;
        priceTag(ctx, cx, cy - ext * (1 - squash * 0.25) - 14, tag, t, tagScale);
    }
}
function c3_padlock(ctx, x, y, s, t, seed, closed = 1) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    const lift = (1 - (closed === true ? 1 : closed)) * 18;
    ctx.beginPath(); ctx.arc(0, -16 - lift, 20, Math.PI, 0); ctx.lineWidth = 12 + LINE * 2; ctx.strokeStyle = INK; ctx.stroke();
    ctx.lineWidth = 12; ctx.strokeStyle = '#B9C2CC'; ctx.stroke();
    box(ctx, -32, -18, 64, 52, 9, t, seed, { fill: C.gold });
    blob(ctx, 0, 2, 6, 6, t, seed + 1, { fill: INK, stroke: null, amp: 0.3 });
    inkLine(ctx, [[0, 4], [0, 18]], t, seed + 2, { width: 5, amp: 0.3 });
    ctx.restore();
}
function c3_zzz(ctx, x, y, t, seed, { size = 40, color = '#FFFFFF' } = {}) {
    for (let i = 0; i < 3; i++) {
        const q = ((t * 0.7 + i / 3 + hash(seed) * 0.3) % 1);
        ctx.save(); ctx.globalAlpha = Math.sin(q * Math.PI);
        setFont(ctx, size * (0.6 + q * 0.7), { family: FONT.display, weight: 800 });
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.lineJoin = 'round';
        ctx.lineWidth = 6; ctx.strokeStyle = INK; ctx.strokeText('z', x + q * 50 + Math.sin(q * 6 + i) * 10, y - q * 120);
        ctx.fillStyle = color; ctx.fillText('z', x + q * 50 + Math.sin(q * 6 + i) * 10, y - q * 120);
        ctx.restore();
    }
}

// ---------- the neighbour: bald, grey fringe and moustache, olive cardigan over a white shirt ----------
// Feet centre at (x, y); scale 1 ≈ 440 px tall. Arm angles as drawMa (radians, mirrored for the left arm).
function c3_drawNeighbour(ctx, x, y, s, t, pose = {}) {
    const {
        bob = 0, lean = 0, armL = [1.25, 0.15], armR = [1.25, 0.15], legL = 0.05, legR = -0.05, tilt = 0,
        eyes = 'dot', mouth = 'smile', blush = 0.3, hold = null, cap = false, shake: shk = 0,
    } = pose;
    const sh = shk ? (hash(Math.floor(t * 12) * 17) - 0.5) * shk : 0;
    ctx.save(); ctx.translate(x + sh, y); ctx.scale(s, s); ctx.rotate(lean);
    const hipY = -140 - bob, shY = -292 - bob;
    for (const [side, a, seed] of [[-1, legL, 5011], [1, legR, 5012]]) {
        const hx = side * 32, ang = Math.PI / 2 + a;
        const fx = hx + Math.cos(ang) * (134 - bob * 0.4), fy = hipY + Math.sin(ang) * (134 - bob * 0.4);
        inkLine(ctx, [[hx, hipY], [fx, fy]], t, seed, { width: 40 + LINE * 2 });
        inkLine(ctx, [[hx, hipY], [fx, fy]], t, seed, { color: '#6B5A44', width: 40, amp: 0 });
        blob(ctx, fx + side * 10, fy + 2, 36, 16, t, seed + 20, { fill: '#8A3B2E' });
    }
    box(ctx, -74, shY - 8, 148, hipY - shY + 30, 46, t, 5013, { fill: '#7A8F4E' });
    shape(ctx, [[-28, shY - 6], [28, shY - 6], [0, shY + 74]], t, 5014, { fill: '#F5F1E6', width: 4 });
    inkLine(ctx, [[0, shY + 74], [0, hipY + 16]], t, 5015, { width: 4 });
    for (let k = 0; k < 3; k++) blob(ctx, 12, shY + 100 + k * 38, 6, 6, t, 5016 + k, { fill: C.gold, width: 2.5, amp: 0.3 });
    box(ctx, -60, hipY - 46, 36, 30, 6, t, 5019, { fill: '#6A7D42', width: 3 });
    const ends = [];
    for (const [side, a, seed] of [[-1, armL, 5020], [1, armR, 5021]]) {
        const e = limb(ctx, side * 62, shY + 22, side < 0 ? Math.PI - a[0] : a[0], 72, side < 0 ? -a[1] : a[1], 64, t, seed, '#7A8F4E', 28);
        blob(ctx, e[0], e[1], 17, 17, t, seed + 5, { fill: C.skin });
        ends.push(e);
    }
    if (hold) hold(ctx, ends);
    ctx.save(); ctx.translate(0, shY - 72); ctx.rotate(tilt);
    for (const sd of [-1, 1]) blob(ctx, sd * 64, 6, 14, 18, t, 5030 + sd, { fill: C.skin });
    blob(ctx, 0, 0, 64, 72, t, 5033, { fill: C.skin });
    for (const sd of [-1, 1]) blob(ctx, sd * 54, -10, 18, 30, t, 5034 + sd, { fill: '#B8B2A6', width: 3 });
    ctx.globalAlpha = 0.5; inkLine(ctx, [[-30, -54], [-12, -62]], t, 5037, { color: '#FFFFFF', width: 7, amp: 0.4 }); ctx.globalAlpha = 1;
    if (cap) { // knitted nightcap
        shape(ctx, [[-66, -22], [66, -22], [40, -80], [-10, -118], [-70, -110], [-60, -60]], t, 5038, { fill: '#3F6FA8' });
        blob(ctx, -78, -108, 18, 18, t, 5039, { fill: '#FFFFFF' });
        box(ctx, -70, -36, 140, 26, 12, t, 5040, { fill: '#F5F1E6' });
    }
    const ey = -2;
    for (const sd of [-1, 1]) {
        const cx = sd * 24;
        if (eyes === 'dot') blob(ctx, cx, ey, 6, 8, t, 5041 + sd, { fill: INK, stroke: null, amp: 0.4 });
        else if (eyes === 'closed') inkLine(ctx, [[cx - 11, ey - 2], [cx, ey + 6], [cx + 11, ey - 2]], t, 5041 + sd, { width: 4.5 });
        else if (eyes === 'laugh') inkLine(ctx, [[cx - 11, ey + 5], [cx, ey - 6], [cx + 11, ey + 5]], t, 5041 + sd, { width: 4.5 });
        else if (eyes === 'sleepy') { blob(ctx, cx, ey + 4, 5, 4, t, 5043 + sd, { fill: INK, stroke: null, amp: 0.3 }); inkLine(ctx, [[cx - 12, ey], [cx + 12, ey]], t, 5041 + sd, { width: 4.5 }); }
        if (!cap) inkLine(ctx, [[cx - 14, ey - 22], [cx + 14, ey - 24]], t, 5045 + sd, { color: '#8F897D', width: 7, amp: 0.5 });
    }
    if (blush) { ctx.globalAlpha = blush * 0.5; for (const sd of [-1, 1]) blob(ctx, sd * 42, 26, 13, 7, t, 5047 + sd, { fill: C.cheek, stroke: null }); ctx.globalAlpha = 1; }
    blob(ctx, 0, 18, 15, 13, t, 5049, { fill: '#E9A98A', width: 4 });
    if (mouth === 'laugh') { box(ctx, -22, 40, 44, 30, 14, t, 5050, { fill: '#7A2E2E', width: 4 }); blob(ctx, 0, 62, 12, 6, t, 5051, { fill: '#E07A7A', stroke: null }); }
    else if (mouth === 'smile') inkLine(ctx, [[-16, 48], [0, 56], [16, 48]], t, 5050, { width: 4 });
    else if (mouth === 'o') blob(ctx, 0, 52, 8, 9, t, 5050, { fill: '#7A2E2E', width: 3.5 });
    else inkLine(ctx, [[-12, 50], [12, 50]], t, 5050, { width: 4 });
    for (const sd of [-1, 1]) blob(ctx, sd * 15, 37, 19, 9, t, 5052 + sd, { fill: '#9E978A', width: 3.5 });
    ctx.restore();
    ctx.restore();
}

// ---------- props ----------
function c3_hammockBack(ctx, x1, x2, y, t, seed) {
    for (const px of [x1, x2]) { box(ctx, px - 14, y - 60, 28, 1000, 6, t, seed + px, { fill: '#8A5A32' }); blob(ctx, px, y - 62, 18, 10, t, seed + px + 1, { fill: '#6B4A2A' }); }
}
function c3_hammockFront(ctx, x1, x2, y, sag, t, seed, sway = 0) {
    const a = x1 + 70, b = x2 - 70, lower = [], upper = [];
    // a heavy, rigid sleeper stretches the middle flat
    const f = (u) => Math.min(1, Math.sin(u * Math.PI) * 1.5);
    for (let i = 0; i <= 16; i++) { const u = i / 16, x = lerp(a, b, u) + sway * Math.sin(u * Math.PI); lower.push([x, y + f(u) * sag]); upper.push([x, y + f(u) * (sag - 40) - 4]); }
    for (const [px, e] of [[x1, lower[0]], [x2, lower[16]]]) { inkLine(ctx, [[px, y - 40], e], t, seed + px, { width: 4 }); inkLine(ctx, [[px, y - 40], [e[0], e[1] - 18]], t, seed + px + 1, { width: 3 }); }
    const pts = [...lower, ...upper.reverse()];
    shape(ctx, pts, t, seed + 2, { fill: '#E8C66A', amp: 1 });
    ctx.save(); smoothClosed(ctx, pts); ctx.clip();
    for (let x = a; x < b; x += 70) { ctx.fillStyle = '#C8362B'; ctx.globalAlpha = 0.55; ctx.fillRect(x, y - 100, 22, sag + 200); }
    ctx.restore();
    shape(ctx, pts, t, seed + 2, { fill: null, amp: 1 });
}
function c3_piggy(ctx, x, y, s, t, seed, { color = '#F4A6B8', eye = 'dot' } = {}) {
    // (x, y) = where the legs touch the ground
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    for (const lx of [-60, -24, 28, 64]) box(ctx, lx - 13, -50, 26, 50, 8, t, seed + lx, { fill: color });
    inkLine(ctx, [[-108, -120], [-128, -132], [-120, -146], [-136, -150]], t, seed + 1, { width: 5 });
    blob(ctx, 0, -120, 112, 84, t, seed + 2, { fill: color });
    shape(ctx, [[48, -188], [80, -230], [92, -180]], t, seed + 3, { fill: color, width: 4 });
    box(ctx, 96, -148, 40, 50, 16, t, seed + 4, { fill: '#F7BDCB' });
    for (const ny of [-132, -114]) blob(ctx, 118, ny, 4, 5, t, seed + 5 + ny, { fill: INK, stroke: null, amp: 0.2 });
    if (eye === 'closed') inkLine(ctx, [[54, -150], [66, -144], [78, -150]], t, seed + 6, { width: 4 });
    else blob(ctx, 66, -150, 7, 9, t, seed + 6, { fill: INK, stroke: null, amp: 0.3 });
    inkLine(ctx, [[-30, -200], [24, -200]], t, seed + 7, { width: 8 });
    ctx.globalAlpha = 0.25; blob(ctx, -40, -150, 40, 22, t, seed + 8, { fill: '#FFFFFF', stroke: null }); ctx.globalAlpha = 1;
    ctx.restore();
}
function c3_coin(ctx, x, y, r, t, seed) {
    blob(ctx, x, y, r, r, t, seed, { fill: C.gold, width: 4, amp: 0.5 });
    setFont(ctx, r * 1.2, { family: FONT.sans, weight: 900 }); ctx.fillStyle = '#B07A10'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('€', x, y + 1);
}
function c3_snow(ctx, t, seed, n, { speed = 120, wind = 0, size = 5 } = {}) {
    const r = rng(seed);
    for (let i = 0; i < n; i++) {
        const sp = speed * (0.6 + r()), ox = r() * (W + 400), oy = r() * H;
        const sx = ((ox + t * (wind + Math.sin(i) * 20)) % (W + 400) + (W + 400)) % (W + 400) - 200;
        const sy = (oy + t * sp) % (H + 40) - 20;
        blob(ctx, sx, sy, size * (0.6 + r() * 0.7), size * (0.6 + r() * 0.7), t, seed + i, { fill: '#FFFFFF', stroke: null, amp: 0.3 });
    }
}

// ---------- stage (chorus lines 1 and 4) ----------
function c3_stage(ctx, t, { t0, vartin, idx, times, warm, kiintea = false, endPose = null }) {
    const downs = DOWNBEATS.filter((d) => d >= t0 - 0.05 && d < t0 + 3);
    const big = endPose != null && t >= endPose ? Math.exp(-(t - endPose) * 3) : 0;
    camera(ctx, { zoom: (1 + 0.035 * punch(t, [t0, vartin, ...downs], 5)) * (1 + 0.06 * big) });
    ctx.drawImage(warm
        ? wash('c3-stage-warm', '#F7B9A8', ['#F79A8B', '#F7D36B', '#F0A0C8', '#FBE3A8'], { rays: 18, blur: 30 })
        : wash('c3-stage-ice', '#BFD9F0', ['#A7C8EC', '#E3EEF9', '#9FB8E6', '#D8C8F0'], { rays: 18, blur: 30 }), 0, 0);
    if (!warm) c3_snow(ctx, t, 5200, 40, { speed: 80, size: 6 });
    // a big quarter-hour clock face behind the bars: one quarter lights per beat
    const cx = 760, cy = 380, R = 210, nb = beat.after(t0, t);
    blob(ctx, cx, cy, R + 16, R + 16, t, 5210, { fill: '#FBF3E2' });
    const cols = [C.low, C.mid, C.high, '#8E6BD6'];
    for (let k = 0; k < Math.min(4, nb); k++) {
        ctx.beginPath(); ctx.moveTo(cx, cy); ctx.arc(cx, cy, R, -Math.PI / 2 + k * Math.PI / 2, -Math.PI / 2 + (k + 1) * Math.PI / 2); ctx.closePath();
        ctx.fillStyle = cols[(k + Math.floor(nb / 4)) % 4]; ctx.globalAlpha = 0.7; ctx.fill(); ctx.globalAlpha = 1;
    }
    blob(ctx, cx, cy, R, R, t, 5211, { fill: null, width: 7 });
    const handA = -Math.PI / 2 + nb * Math.PI / 2 + beat.pulse(t) * 0.15;
    inkLine(ctx, [[cx, cy], [cx + Math.cos(handA) * R * 0.85, cy + Math.sin(handA) * R * 0.85]], t, 5212, { width: 13 });
    blob(ctx, cx, cy, 18, 18, t, 5213, { fill: INK });
    floorBand(ctx, t, 790, warm ? '#B8794A' : '#8A9BB8', warm ? '#8E5A34' : '#6A7A96', 5220);
    const split = ease.back(span(t, vartin, vartin + 0.3));
    const qx = (k) => 470 + k * 175;
    chartFloor(ctx, t, qx(0) - 60, qx(3) + 60, 880, { ticks: t >= vartin ? [0, 1, 2, 3].map((k) => [qx(k), times[k]]) : [[qx(0), times[0]]], seed: 5230 });
    if (t < vartin) drawSa(ctx, 730, 880, 170, 100 + c3_Q[idx] * 14, t, { price: c3_Q[idx], face: 'happy', bob: beat.pulse(t) * 24, squash: beat.pulse(t) * 0.6, armsUp: beat.index(t) % 2 ? 1 : 0.2 });
    else for (let k = 0; k < 4; k++) {
        const v = c3_Q[idx + k];
        const x = lerp(730, qx(k), split);
        const hop = (beat.index(t) + k) % 2 === 0 ? beat.pulse(t, 6) * 50 : 0;
        drawSa(ctx, x, 880, 110, 100 + v * 14, t, { price: v, tagScale: 0.75, face: big > 0.1 ? 'star' : k % 2 ? 'happy' : 'star', bob: hop + big * 40, squash: hop / 120, armsUp: big > 0.1 || hop > 10 ? 1 : 0.3 });
    }
    const bi = beat.index(t);
    const pose = big > 0.1
        ? { armL: [-1.2, -0.2], armR: [-1.2, -0.2], eyes: 'star', mouth: 'open', bob: 30 * big, blush: 1 }
        : { bob: beat.pulse(t) * 26, eyes: 'closed', mouth: 'open', armL: bi % 2 ? [-1.1, -0.4] : [0.2, -1.4], armR: bi % 2 ? [0.2, -1.4] : [-1.1, -0.4], lean: bi % 2 ? 0.06 : -0.06, blush: 1 };
    drawMa(ctx, 1380, 930, 1.1, t, pose);
    sfx(ctx, 'POKS!', 730, 330, 120, vartin, t, { color: warm ? C.high : '#5BA8F0' });
    curtains(ctx, t);
    if (kiintea) { // Kiinteä snoozes at the edge of the stage, unbothered
        c3_drawKiintea(ctx, 265, 895, 300, 62, t, { eyes: 'closed', mouth: 'snore', breathe: Math.sin(t * 3) * 0.5 + 0.5, tag: null, seed: 5240 });
        c3_zzz(ctx, 360, 830, t, 5250, { size: 40 });
    }
}

// ---------- C1: "Mä elän vartin kerrallaan" (138.69–141.27) ----------
scene({
    name: 'c3_stage1', start: 138.69, end: 141.27,
    draw(ctx, t) {
        c3_stage(ctx, t, { t0: 138.69, vartin: word('vartin', 139.34).s, idx: 88, times: ['22:00', '22:15', '22:30', '22:45'], warm: false });
        sfx(ctx, 'HEP!', 1500, 380, 100, 140.25, t, { color: C.gold, rot: 0.12, dur: 0.5 });
    },
});

// ---------- C2: "naapuri lukitsi kiinteän ja nukkuu rauhassaan" (141.27–146.07) ----------
scene({
    name: 'c3_lukitsi', start: 141.27, end: 144.15,
    draw(ctx, t) {
        const luk = word('lukitsi', 141.88).s, kii = word('kiinteän', 142.63).s, nuk = word('nukkuu', 143.72).s;
        const fall0 = 143.12, land = 143.73;
        const pan = ease.inOut(span(t, fall0 - 0.1, land + 0.2));
        const cz = lerp(1.22, 1.12, pan) * (1 + 0.05 * punch(t, [luk, land], 6));
        camera(ctx, { zoom: cz, x: (960 - lerp(800, 1060, pan)) * cz, y: (540 - lerp(600, 640, pan)) * cz });
        ctx.drawImage(wash('c3-garden-dusk', '#F4C9A8', ['#F7B98F', '#E9A8B8', '#F7D9A8', '#C9B0D8']), 0, 0);
        blob(ctx, 1280, 220, 80, 80, t, 5300, { fill: '#FBE3A8', width: 4 });
        for (let i = 0; i < 10; i++) blob(ctx, 60 + i * 200, 720 - (i % 3) * 18, 130, 90, t, 5301 + i, { fill: i % 2 ? '#4E7A45' : '#5C8A50' });
        box(ctx, -40, 800, W + 80, 320, 0, t, 5320, { fill: '#8DBF6A' });
        for (let i = 0; i < 30; i++) { const gx = (i * 137) % W, gy = 830 + (i * 53) % 200; inkLine(ctx, [[gx, gy], [gx + 6, gy - 18]], t, 5321 + i, { color: '#5E8F45', width: 4, amp: 0.4 }); }
        // hammock on the right, waiting
        const hx1 = 980, hx2 = 1800, hy = 600, sag = 160;
        c3_hammockBack(ctx, hx1, hx2, hy, t, 5340);
        // Kiinteä: stands on its end, gets locked, yawns, tips over into the hammock
        const w = 440, h = 88;
        const fall = ease.in(span(t, fall0, land));
        const rot = lerp(-Math.PI / 2, 0, fall);
        const ccx = lerp(790, (hx1 + hx2) / 2, fall), ccy = lerp(830 - w / 2, hy + sag - 30 - h / 2, fall) - Math.sin(fall * Math.PI) * 60;
        const squash = t >= land ? Math.exp(-(t - land) * 7) : 0;
        const locked = t >= luk;
        c3_drawKiintea(ctx, ccx, ccy, w, h, t, {
            rot, squash, lock: locked ? 1 : false, tag: t >= kii ? 'kiinteä' : null, tagScale: lerp(0.1, 1.15, ease.back(span(t, kii, kii + 0.25))),
            eyes: t >= land + 0.1 ? 'closed' : t >= fall0 ? 'open' : 'sleepy', mouth: t >= kii + 0.15 && t < fall0 ? 'yawn' : t >= land + 0.1 ? 'snore' : 'calm',
        });
        c3_hammockFront(ctx, hx1, hx2, hy, sag + squash * 20, t, 5350, Math.sin(t * 2) * 6);
        if (t >= land + 0.15) c3_zzz(ctx, (hx1 + hx2) / 2 + 230, hy + 20, t, 5360, { size: 50 });
        // the neighbour: shows the padlock, clicks it on, then steps back content
        const reach = ease.out(span(t, luk - 0.25, luk)) * (1 - ease.inOut(span(t, luk + 0.4, luk + 0.8)));
        const bi = beat.index(t);
        c3_drawNeighbour(ctx, lerp(420, 470, reach), 930, 1.08, t, {
            bob: beat.pulse(t) * 6, eyes: t >= land ? 'closed' : 'dot', mouth: 'smile', tilt: t >= fall0 && t < land ? 0.15 : 0,
            armR: t < luk ? c3_lerp2([-0.6, -0.6], [0.15, 0.1], reach) : [lerp(1.25, 0.15, reach), lerp(0.15, 0.1, reach)],
            armL: t >= land ? [0.2, -2.2 + (bi % 2) * 0.1] : [1.25, 0.15],
            hold: t < luk ? (c, [, r]) => c3_padlock(c, r[0], r[1] - 40, 0.9, t, 5370, 0) : null,
        });
        sfx(ctx, 'KLIK!', 860, 330, 120, luk, t, { color: C.gold, rot: -0.12 });
        sfx(ctx, 'HAUK', 960, 220, 80, kii + 0.15, t, { color: '#FFFFFF', rot: 0.1, dur: 0.5 });
        sfx(ctx, 'PLUMPS!', 1390, 470, 110, land, t, { color: '#E8C66A', rot: 0.1 });
    },
});
function c3_lerp2(a, b, x) { return [lerp(a[0], b[0], x), lerp(a[1], b[1], x)]; }

scene({
    name: 'c3_nukkuu', start: 144.15, end: 146.07,
    draw(ctx, t) {
        const rau = word('rauhassaan', 144.48).s;
        camera(ctx, { zoom: lerp(1.0, 1.1, ease.inOut(span(t, 144.15, 146.07))) * (1 + 0.03 * punch(t, [rau], 5)), y: lerp(0, 30, span(t, 144.15, 146.07)) });
        ctx.drawImage(wash('c3-garden-night', '#2E3A63', ['#3A4A7A', '#45406E', '#26335A', '#4A5A8A']), 0, 0);
        const r = rng(5400);
        for (let i = 0; i < 60; i++) { ctx.globalAlpha = 0.35 + 0.65 * Math.abs(Math.sin(t * 2 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(r() * W, r() * 520, 3, 3); }
        ctx.globalAlpha = 1;
        blob(ctx, 1500, 200, 70, 70, t, 5401, { fill: '#F7EBC0', width: 4 });
        for (let i = 0; i < 10; i++) blob(ctx, 60 + i * 200, 700 - (i % 3) * 18, 130, 90, t, 5402 + i, { fill: '#26402E' });
        box(ctx, -40, 790, W + 80, 330, 0, t, 5420, { fill: '#3E5A3A' });
        // fireflies
        for (let i = 0; i < 8; i++) { const fx = 200 + i * 210 + Math.sin(t * 1.5 + i) * 40, fy = 500 + Math.cos(t * 1.2 + i * 2) * 60; ctx.globalAlpha = 0.5 + 0.5 * Math.sin(t * 4 + i); blob(ctx, fx, fy, 6, 6, t, 5430 + i, { fill: '#F7E07A', stroke: null }); ctx.globalAlpha = 1; }
        const sway = Math.sin(t * Math.PI / 0.88) * 10;
        // left hammock: the neighbour in a nightcap, sleeping; right hammock: Kiinteä
        const L = [60, 940, 520, 170], R = [980, 1860, 520, 170];
        c3_hammockBack(ctx, L[0], L[1], L[2], t, 5440);
        c3_hammockBack(ctx, R[0], R[1], R[2], t, 5445);
        ctx.save(); ctx.translate((L[0] + L[1]) / 2 + sway, L[2] + L[3] - 72 + 25); ctx.rotate(-Math.PI / 2);
        c3_drawNeighbour(ctx, 0, 209, 0.95, t, { eyes: 'closed', mouth: 'o', cap: true, armL: [2.3, 0.6], armR: [2.3, 0.6], blush: 0.5, bob: Math.sin(t * 3) * 3 });
        ctx.restore();
        c3_hammockFront(ctx, L[0], L[1], L[2], L[3], t, 5450, sway);
        const br = Math.sin(t * 3 + 1) * 0.5 + 0.5;
        c3_drawKiintea(ctx, (R[0] + R[1]) / 2 + sway, R[2] + R[3] - 30 - 48, 480, 96, t, { eyes: 'closed', mouth: 'snore', lock: 1, breathe: br, tagScale: 0.85 });
        c3_hammockFront(ctx, R[0], R[1], R[2], R[3], t, 5455, sway);
        c3_zzz(ctx, (L[0] + L[1]) / 2 - 300, L[2] + 20, t, 5460, { size: 56 });
        c3_zzz(ctx, (R[0] + R[1]) / 2 + 270, R[2] + 30, t, 5470, { size: 50 });
        sfx(ctx, 'KUORS', 520, 330, 80, 144.59, t, { color: '#C9D3E3', rot: -0.1, dur: 0.6 });
        sfx(ctx, 'KUORS', 1420, 330, 80, 145.49, t, { color: '#C9D3E3', rot: 0.1, dur: 0.6 });
    },
});

// ---------- C3: "Vuoden yli mä maksan vähemmän kuin se" (146.07–149.13) ----------
// A calendar riffles through the year; a coin drops into each piggy bank every month, Mä's grows fatter.
const c3_MONTHS = ['TAMMI', 'HELMI', 'MAALIS', 'HUHTI', 'TOUKO', 'KESÄ', 'HEINÄ', 'ELO', 'SYYS', 'LOKA', 'MARRAS', 'JOULU'];
scene({
    name: 'c3_vuosi', start: 146.07, end: 149.13,
    draw(ctx, t) {
        const vah = word('vähemmän', 148.07).s, se = word('se', 148.89).s;
        const y0 = 146.07, y1 = 147.95, dt = (y1 - y0) / 12;
        const m = clamp(Math.floor((t - y0) / dt), 0, 11);
        const season = [0, 0, 1, 1, 1, 2, 2, 2, 3, 3, 3, 0][m];
        const washes = [['c3-yr-winter', '#D5E6F5', ['#BFD8EE', '#E8F1F9', '#C9D3EE']], ['c3-yr-spring', '#DDF0C8', ['#C8E6A8', '#F2F7D8', '#F7D9E6']],
            ['c3-yr-summer', '#FBE7A8', ['#F7D36B', '#FBEFC8', '#BFE3C8']], ['c3-yr-autumn', '#F5CFA0', ['#F2A86B', '#F7DDB8', '#D99A6B']]][season];
        camera(ctx, { zoom: 1 + 0.03 * punch(t, [vah, se], 6) + 0.015 * beat.pulse(t) });
        ctx.drawImage(wash(washes[0], washes[1], washes[2]), 0, 0);
        box(ctx, -40, 860, W + 80, 260, 0, t, 5500, { fill: ['#F2F5F8', '#9FCF7A', '#8DBF6A', '#C98A4E'][season] });
        // calendar
        const kx = 960, ky = 90;
        box(ctx, kx - 170, ky, 340, 290, 14, t, 5510, { fill: '#FFFFFF' });
        box(ctx, kx - 170, ky, 340, 70, 14, t, 5511, { fill: C.sockRed });
        for (const rx of [-90, 0, 90]) blob(ctx, kx + rx, ky + 6, 12, 12, t, 5512 + rx, { fill: '#C9D1DA', width: 4 });
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        setFont(ctx, 68, { family: FONT.display, weight: 800, stretch: 'condensed' }); ctx.fillStyle = INK;
        ctx.fillText(c3_MONTHS[m], kx, ky + 160);
        setFont(ctx, 40, { family: FONT.mono, weight: 700 }); ctx.fillStyle = '#7A6E62'; ctx.fillText(`${m + 1}/12`, kx, ky + 240);
        // torn sheets flying off
        for (let k = Math.max(0, m - 2); k < m; k++) {
            const q = span(t, y0 + (k + 1) * dt, y0 + (k + 1) * dt + 0.45); if (q >= 1) continue;
            ctx.save(); ctx.translate(kx + q * 420, ky + 160 - q * 200 + q * q * 260); ctx.rotate(q * 2.4); ctx.globalAlpha = 1 - q;
            box(ctx, -150, -90, 300, 200, 8, t, 5520 + k, { fill: '#FFFFFF' });
            setFont(ctx, 56, { family: FONT.display, weight: 800, stretch: 'condensed' }); ctx.fillStyle = INK; ctx.fillText(c3_MONTHS[k], 0, 0);
            ctx.restore();
        }
        // coins drop each month; the piggies grow (Mä's faster)
        const fills = clamp(Math.floor((t - y0 - dt * 0.6) / dt) + 1, 0, 12);
        const pigs = [{ x: 640, grow: 0.055, seed: 5540, who: 'ma' }, { x: 1290, grow: 0.022, seed: 5560, who: 'nb' }];
        for (const pg of pigs) {
            const lastIn = y0 + (fills - 1) * dt + dt * 0.6;
            const bounce = fills > 0 ? Math.exp(-(t - lastIn) * 9) : 0;
            const kling = pg.who === 'ma' && t >= vah ? Math.exp(-(t - vah) * 4) : 0;
            const s = (0.75 + pg.grow * fills) * (1 + 0.08 * bounce + 0.2 * kling);
            c3_piggy(ctx, pg.x, 880, s, t, pg.seed, { eye: pg.who === 'ma' && t >= vah ? 'closed' : 'dot' });
            if (fills < 12 && t < y1 + 0.3) {
                const q = ((t - y0 - dt * 0.6) / dt) - Math.floor((t - y0 - dt * 0.6) / dt);
                c3_coin(ctx, pg.x - 3 * s, lerp(420, 880 - 200 * s, ease.in(q)), 22, t, pg.seed + 9);
            }
        }
        // Mä: proud, hands on hips, then points at the neighbour
        const pointing = t >= se;
        drawMa(ctx, 300, 940, 1.0, t, {
            bob: beat.pulse(t) * 10, eyes: t >= vah ? 'closed' : 'dot', mouth: 'smile', tilt: t >= vah ? -0.1 : 0, blush: 0.8,
            armL: [0.9, 2.0], armR: pointing ? [-0.15, 0] : [0.9, 2.0],
        });
        // the neighbour shrugs, calm; Kiinteä naps behind his piggy bank
        c3_drawKiintea(ctx, 1560, 905, 330, 66, t, { eyes: 'closed', mouth: 'calm', lock: 1, tag: null, breathe: Math.sin(t * 3) * 0.5 + 0.5, seed: 5580 });
        const shrug = t >= se ? ease.back(span(t, se, se + 0.25)) : 0;
        c3_drawNeighbour(ctx, 1640, 940, 0.98, t, {
            bob: beat.pulse(t) * 5, eyes: 'sleepy', mouth: shrug > 0.5 ? 'flat' : 'smile',
            armL: shrug > 0 ? [lerp(1.25, 0.1, shrug), lerp(0.15, -1.6, shrug)] : [1.25, 0.15], armR: shrug > 0 ? [lerp(1.25, 0.1, shrug), lerp(0.15, -1.6, shrug)] : [1.25, 0.15],
            tilt: shrug * 0.12,
        });
        BEATS.filter((b) => b >= y0 && b < y1).forEach((b, i) => sfx(ctx, 'FLIP', kx + 240, ky + 60 + (i % 2) * 60, 60, b, t, { color: '#FFFFFF', rot: i % 2 ? 0.12 : -0.12, dur: 0.3 }));
        sfx(ctx, 'KLING!', 640, 450, 120, vah, t, { color: C.gold, rot: -0.1 });
    },
});

// ---------- C4: "mut pakkasyönä naapuri nauraa, ja mä palelen" (149.13–152.68) ----------
scene({
    name: 'c3_pakkasyo', start: 149.13, end: 152.68,
    draw(ctx, t) {
        const pak = word('pakkasyönä', 149.42).s, naa = word('naapuri', 150.24).s, nau = word('nauraa', 150.8).s;
        const ma = word('mä', 151.33).s, pal = word('palelen', 151.62).s;
        // camera: wide -> neighbour's window -> whip to Mä's window with Sä looming
        const toN = ease.inOut(span(t, naa - 0.1, naa + 0.3)), toM = ease.inOut(span(t, ma - 0.12, ma + 0.18));
        const zoom = lerp(lerp(1, 1.5, toN), 1.35, toM);
        const fx = lerp(lerp(960, 640, toN), 1150, toM), fy = lerp(lerp(540, 500, toN), 520, toM);
        const sh = shake(t, 2 + 6 * (t >= pak ? Math.exp(-(t - pak) * 4) : 0), 77);
        ctx.save();
        camera(ctx, { zoom: zoom * (1 + 0.03 * punch(t, [nau, pal], 6)), x: (960 - fx) * zoom + sh.x, y: (540 - fy) * zoom + sh.y });
        const whip = Math.exp(-Math.pow((t - ma) / 0.1, 2));
        if (whip > 0.05) ctx.filter = `blur(${(whip * 8).toFixed(1)}px)`;
        ctx.drawImage(wash('c3-frost-night', '#18233F', ['#22305A', '#1B2747', '#2B3A66', '#30285A']), 0, 0);
        // the house: two homes side by side
        shape(ctx, [[60, 220], [700, 70], [1340, 220]], t, 5600, { fill: '#5A2E2A' });
        shape(ctx, [[40, 226], [700, 56], [1360, 226], [1300, 236], [700, 96], [100, 236]], t, 5601, { fill: '#FFFFFF' });
        box(ctx, 100, 220, 1200, 760, 6, t, 5602, { fill: '#9C3B2E' });
        for (let k = 1; k < 12; k++) inkLine(ctx, [[100 + k * 100, 230], [100 + k * 100, 970]], t, 5603 + k, { color: '#7E2E24', width: 4, amp: 0.8 });
        inkLine(ctx, [[700, 120], [700, 980]], t, 5620, { width: 8 });
        // neighbour's window: warm, he laughs with a mug, Kiinteä asleep on the sill
        const W1 = [210, 330, 400, 360], W2 = [790, 330, 400, 360];
        box(ctx, W1[0] - 18, W1[1] - 18, W1[2] + 36, W1[3] + 36, 6, t, 5630, { fill: '#F3EEE2' });
        ctx.save(); ctx.beginPath(); ctx.rect(W1[0], W1[1], W1[2], W1[3]); ctx.clip();
        ctx.drawImage(wash('c3-warm-room', '#F7C873', ['#F7B25B', '#FBE0A0', '#F2A85B']), W1[0] - 200, W1[1] - 200);
        blob(ctx, W1[0] + 300, W1[1] + 40, 34, 26, t, 5631, { fill: '#FFF3B0', width: 4 });
        ctx.globalAlpha = 0.3; blob(ctx, W1[0] + 300, W1[1] + 60, 120, 90, t, 5632, { fill: '#FFF3B0', stroke: null }); ctx.globalAlpha = 1;
        const laugh = t >= nau;
        c3_drawNeighbour(ctx, W1[0] + 250, W1[1] + W1[3] + 90, 0.82, t, {
            eyes: laugh ? 'laugh' : 'closed', mouth: laugh ? 'laugh' : 'smile', tilt: laugh ? -0.12 + beat.pulse(t) * 0.1 : 0, bob: laugh ? beat.pulse(t) * 14 : 0, blush: 0.9,
            armL: [1.0, 1.9], armR: [0.6, -1.9],
            hold: (c, [, r]) => { box(c, r[0] - 22, r[1] - 46, 44, 48, 8, t, 5633, { fill: '#FFFFFF' }); for (let i = 0; i < 2; i++) { const q = ((t * 0.9 + i / 2) % 1); c.globalAlpha = 1 - q; inkLine(c, [[r[0] - 6 + i * 12, r[1] - 52 - q * 50], [r[0] + 4 + i * 12, r[1] - 70 - q * 50]], t, 5634 + i, { color: '#FFFFFF', width: 4 }); c.globalAlpha = 1; } },
        });
        c3_drawKiintea(ctx, W1[0] + 105, W1[1] + W1[3] - 26, 190, 40, t, { eyes: 'closed', mouth: 'calm', tag: null, breathe: Math.sin(t * 3) * 0.5 + 0.5, seed: 5640 });
        ctx.restore();
        box(ctx, W1[0], W1[1], W1[2], W1[3], 4, t, 5641, { fill: null });
        inkLine(ctx, [[W1[0] + W1[2] / 2, W1[1]], [W1[0] + W1[2] / 2, W1[1] + 120]], t, 5642, { width: 8, color: '#F3EEE2' });
        // Mä's window: dark and frosty, she shivers under a blanket
        box(ctx, W2[0] - 18, W2[1] - 18, W2[2] + 36, W2[3] + 36, 6, t, 5650, { fill: '#F3EEE2' });
        ctx.save(); ctx.beginPath(); ctx.rect(W2[0], W2[1], W2[2], W2[3]); ctx.clip();
        ctx.fillStyle = '#25345C'; ctx.fillRect(W2[0], W2[1], W2[2], W2[3]);
        const mx = W2[0] + 200, my = W2[1] + W2[3] + 90, ms = 0.82, bk = ms / 0.66;
        drawMa(ctx, mx, my, ms, t, { eyes: 'wide', mouth: 'grit', shiver: 14, blush: 0, armL: [0.9, 2.2], armR: [0.9, 2.2], socks: true });
        // plaid blanket around her
        const bx = mx, by = my - ms * 235;
        const blanket = [[bx - 110 * bk, by - 10], [bx, by - 30 * bk], [bx + 110 * bk, by - 10], [bx + 120 * bk, by + 220 * bk], [bx - 120 * bk, by + 220 * bk]];
        const shiverX = (hash(Math.floor(t * 12) * 13) - 0.5) * 14;
        ctx.save(); ctx.translate(shiverX, 0);
        shape(ctx, blanket, t, 5651, { fill: '#3F7A5A' });
        ctx.save(); smoothClosed(ctx, blanket); ctx.clip();
        for (let k = -3; k <= 3; k++) { ctx.fillStyle = '#C8362B'; ctx.globalAlpha = 0.6; ctx.fillRect(bx + k * 50 - 6, by - 40, 12, 340); ctx.fillRect(bx - 160, by + 10 + (k + 3) * 42, 320, 9); }
        ctx.restore(); ctx.globalAlpha = 1;
        ctx.restore();
        for (let i = 0; i < 2; i++) { const q = ((t * 1.1 + i / 2) % 1); ctx.globalAlpha = 1 - q; blob(ctx, mx + 40 + q * 50, by - 170 - q * 40, 12 + q * 12, 10 + q * 8, t, 5652 + i, { fill: '#DCEBFA', width: 3 }); ctx.globalAlpha = 1; }
        // frost in the corners
        for (let i = 0; i < 10; i++) { const fxx = W2[0] + (i % 2 ? W2[2] : 0) + (i % 2 ? -1 : 1) * (i * 9), fyy = W2[1] + (i < 5 ? 0 : W2[3]) + (i < 5 ? 1 : -1) * ((i * 23) % 60); blob(ctx, fxx, fyy, 30 - i, 24 - i, t, 5660 + i, { fill: '#DCEBFA', stroke: null }); }
        ctx.restore();
        box(ctx, W2[0], W2[1], W2[2], W2[3], 4, t, 5670, { fill: null });
        inkLine(ctx, [[W2[0] + W2[2] / 2, W2[1]], [W2[0] + W2[2] / 2, W2[1] + 120]], t, 5671, { width: 8, color: '#F3EEE2' });
        // snow drift
        shape(ctx, [[-60, 960], [300, 930], [700, 950], [1100, 925], [1500, 945], [1980, 930], [1980, 1140], [-60, 1140]], t, 5680, { fill: '#EEF3F8' });
        // Sä outside: crowned, red, towering over Mä's window
        const rise = ease.back(span(t, pak, pak + 0.35));
        chartFloor(ctx, t, 1420, 1720, 940, { values: [30, 38, 0, 41, 36], barW: 46, gap: 12, skip: [2], ticks: [[1440, '18'], [1700, '22']], seed: 5690 });
        drawSa(ctx, 1560, 940, 180, lerp(120, 620, rise), t, {
            price: lerp(6, 45, rise), crown: rise > 0.5, face: rise > 0.5 ? 'smug' : 'dots', look: -8, armsUp: t >= pal ? 1 : 0.2,
            bob: beat.pulse(t) * 8, squash: t >= pak ? Math.exp(-(t - pak - 0.35) * 8) * (t > pak + 0.35 ? 1 : 0) : 0,
        });
        c3_snow(ctx, t, 5700, 110, { speed: 260, wind: -340, size: 6 });
        ctx.filter = 'none';
        ctx.restore();
        sfx(ctx, 'TÖMPS!', 1400, 300, 110, pak + 0.35, t, { color: C.high, rot: 0.1 });
        sfx(ctx, 'HÖH HÖH!', 760, 300, 110, nau, t, { color: C.gold, rot: -0.1, dur: 0.6 });
        sfx(ctx, 'BRRR', 800, 330, 120, pal, t, { color: '#BFD8EE', rot: 0.08, dur: 0.8 });
    },
});

// ---------- C5: "Mä elän vartin kerrallaan" (152.68–154.45), Kiinteä snoozing at the stage edge ----------
scene({
    name: 'c3_stage2', start: 152.68, end: 154.45,
    draw(ctx, t) {
        c3_stage(ctx, t, { t0: 152.68, vartin: word('vartin', 153.26).s, idx: 83, times: ['20:45', '21:00', '21:15', '21:30'], warm: true, kiintea: true, endPose: 154.2 });
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        flash(ctx, span(t, 154.25, 154.45) * 0.5, '#14213A');
    },
});
