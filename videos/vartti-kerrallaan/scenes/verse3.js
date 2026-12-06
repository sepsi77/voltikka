// Verse 3 (Estlink), 117.00–138.69 s. One shot per lyric line:
// a Christmas tanker drops its anchor -> underwater, the anchor drags along the seabed and snaps
// Estlink 2 -> split screen 27.12.2024: Tallinn 14,1 snt, Helsinki 0,3 snt (daily averages, VAT 0,
// SONG.fiee hours 72–95) -> Mä heats the sauna three times a day -> the tanker whistles innocently,
// Mä side-eyes the camera -> Mä hugs a power pylon, the town lights stay on.

meterKey(118.0, 1.0); meterKey(124.9, 0.3); meterKey(138.4, 0.3);

const v3_FI = SONG.fiee.FI.slice(72, 96); // 27.12.2024 00–23 Helsinki time, VAT 0
const v3_EE = SONG.fiee.EE.slice(72, 96);
const v3_IRON = '#5C636E', v3_RUST = '#8E4A32';

// ---------- props ----------
// A thick stroke with an ink outline (same jitter for both passes).
function v3_rod(ctx, pts, t, seed, color, width) {
    inkLine(ctx, pts, t, seed, { width: width + LINE * 2, amp: 1 });
    inkLine(ctx, pts, t, seed, { color, width, amp: 1 });
}
// Anchor hanging from its ring at (x, y); about 230 px tall at s = 1.
function v3_drawAnchor(ctx, x, y, s, rot, t, seed = 3100) {
    ctx.save(); ctx.translate(x, y); ctx.rotate(rot); ctx.scale(s, s);
    blob(ctx, 0, 0, 22, 22, t, seed, { fill: null, width: 20, amp: 1 });
    blob(ctx, 0, 0, 22, 22, t, seed, { fill: null, stroke: v3_IRON, width: 9, amp: 1 });
    v3_rod(ctx, [[0, 20], [0, 205]], t, seed + 1, v3_IRON, 22);
    v3_rod(ctx, [[-70, 62], [70, 62]], t, seed + 2, v3_IRON, 18);
    const arc = [];
    for (let i = 0; i <= 10; i++) { const a = Math.PI * (0.12 + 0.76 * i / 10); arc.push([Math.cos(a) * 110, 100 + Math.sin(a) * 110]); }
    v3_rod(ctx, arc, t, seed + 3, v3_IRON, 22);
    for (const sd of [-1, 1]) {
        const ex = sd * 102, ey = 140;
        shape(ctx, [[ex - sd * 10, ey + 22], [ex + sd * 34, ey - 52], [ex + sd * 38, ey + 6]], t, seed + 5 + sd, { fill: v3_IRON, width: 5, amp: 0.8 });
    }
    ctx.restore();
}
// Anchor chain from (x0, y0) to (x1, y1), alternating flat and edge-on links.
function v3_chain(ctx, x0, y0, x1, y1, t, seed, { sag = 0, link = 24, width = 6 } = {}) {
    const len = Math.hypot(x1 - x0, y1 - y0), n = Math.max(2, Math.floor(len / link));
    for (let i = 0; i < n; i++) {
        const u = (i + 0.5) / n;
        const px = lerp(x0, x1, u), py = lerp(y0, y1, u) + Math.sin(u * Math.PI) * sag;
        const a = Math.atan2((y1 - y0) + Math.cos(u * Math.PI) * Math.PI * sag, x1 - x0);
        ctx.save(); ctx.translate(px, py); ctx.rotate(a);
        if (i % 2) inkLine(ctx, [[-link * 0.7, 0], [link * 0.7, 0]], t, seed + i, { width: width + 1, amp: 0.5 });
        else blob(ctx, 0, 0, link * 0.75, link * 0.42, t, seed + i, { fill: null, width, amp: 0.5 });
        ctx.restore();
    }
}
// The tanker: rusty hull, bow to the right, Christmas lights, a Santa hat on the funnel. NO flag.
// (x, y) = waterline centre. Returns the hawse (anchor hole) in frame coordinates.
function v3_drawTanker(ctx, x, y, s, t, o = {}) {
    const { rock = 0, eyes = 'dot', look = 0, lookY = 0, mouth = 'smile', lit = 1, hat = 0, stowed = true, blush = 0 } = o;
    ctx.save(); ctx.translate(x, y); ctx.rotate(rock); ctx.scale(s, s);
    // bridge house at the stern
    box(ctx, -430, -340, 200, 250, 10, t, 3001, { fill: '#EDE6D8' });
    box(ctx, -458, -364, 256, 30, 6, t, 3002, { fill: '#CFC6B6' });
    for (let r = 0; r < 2; r++) for (let k = 0; k < 3; k++) box(ctx, -412 + k * 60, -312 + r * 82, 40, 36, 5, t, 3003 + r * 3 + k, { fill: '#F7D49A', width: 3, amp: 0.6 });
    box(ctx, -386, -478, 86, 116, 8, t, 3010, { fill: '#3A3F48' });
    // Santa hat on the funnel, flopping on the beat
    ctx.save(); ctx.translate(-343, -476); ctx.rotate(-0.12 + hat * 0.22);
    shape(ctx, [[-52, 4], [52, 4], [24, -52], [-26, -96], [-80, -74]], t, 3011, { fill: C.high });
    blob(ctx, -82, -74, 21, 21, t, 3012, { fill: '#FFFFFF' });
    box(ctx, -60, -14, 120, 32, 14, t, 3013, { fill: '#FFFFFF' });
    ctx.restore();
    // tank domes and the deck pipe (behind the hull edge)
    for (let k = 0; k < 4; k++) blob(ctx, -150 + k * 140, -104, 48, 24, t, 3040 + k, { fill: '#CFC6B6' });
    v3_rod(ctx, [[-225, -114], [390, -114]], t, 3045, '#B7AFA2', 8);
    v3_rod(ctx, [[430, -110], [430, -300]], t, 3046, '#CFC6B6', 9);
    // hull with rust streaks and dark bottom paint
    const hull = [[-475, -100], [390, -100], [505, -150], [462, 0], [405, 72], [-430, 72], [-485, 0]];
    shape(ctx, hull, t, 3020, { fill: v3_RUST });
    ctx.save(); smoothClosed(ctx, hull); ctx.clip();
    ctx.fillStyle = '#5B2B22'; ctx.fillRect(-520, 18, 1100, 120);
    for (let k = 0; k < 9; k++) { const sx = -410 + k * 96; inkLine(ctx, [[sx, -94], [sx + 5, -42 - (k % 3) * 16]], t, 3030 + k, { color: '#6A3020', width: 7, amp: 0.8 }); }
    ctx.restore();
    shape(ctx, hull, t, 3020, { fill: null });
    // face near the bow
    const er = eyes === 'wide' ? 40 : 33;
    for (const [ex, ey, k] of [[200, -46, 0], [298, -52, 1]]) {
        blob(ctx, ex, ey, er, er + 2, t, 3060 + k, { fill: '#FFFFFF', width: 5 });
        if (eyes === 'closed') inkLine(ctx, [[ex - 20, ey + 2], [ex, ey + 12], [ex + 20, ey + 2]], t, 3062 + k, { width: 5 });
        else blob(ctx, ex + look * 13, ey + lookY * 14, eyes === 'wide' ? 9 : 13, eyes === 'wide' ? 9 : 15, t, 3062 + k, { fill: INK, stroke: null, amp: 0.5 });
    }
    if (blush) { ctx.globalAlpha = 0.5 * blush; for (const bx of [150, 345]) blob(ctx, bx, -8, 22, 12, t, 3066 + bx, { fill: C.cheek, stroke: null }); ctx.globalAlpha = 1; }
    if (mouth === 'smile') inkLine(ctx, [[215, 2], [250, 20], [285, 0]], t, 3068, { width: 6 });
    else if (mouth === 'o') blob(ctx, 250, 14, 14, 17, t, 3068, { fill: '#5A1F1F', width: 5 });
    else if (mouth === 'whistle') blob(ctx, 262, 10, 9, 9, t, 3068, { fill: '#5A1F1F', width: 5 });
    // hawse and (stowed) anchor
    blob(ctx, 448, -76, 15, 13, t, 3070, { fill: INK, stroke: null });
    if (stowed) v3_drawAnchor(ctx, 448, -80, 0.4, 0.08, t, 3110);
    // Christmas lights on a sagging string from the bow mast to the bridge
    const a = [430, -296], b = [-232, -356], pts = [];
    for (let i = 0; i <= 24; i++) { const u = i / 24; pts.push([lerp(a[0], b[0], u), lerp(a[1], b[1], u) + Math.sin(u * Math.PI) * 92]); }
    inkLine(ctx, pts, t, 3080, { width: 3, amp: 0.6 });
    const cols = [C.high, C.gold, C.low, '#5BA8F0'];
    for (let i = 1; i < 24; i++) {
        const [bx, by] = pts[i];
        const on = lit * 24 > i && (i + beat.index(t)) % 3 !== 0;
        const col = cols[i % 4];
        if (on) { ctx.globalAlpha = 0.4; blob(ctx, bx, by + 14, 24, 24, t, 3090 + i, { fill: col, stroke: null }); ctx.globalAlpha = 1; }
        blob(ctx, bx, by + 13, 8, 11, t, 3090 + i, { fill: on ? col : '#5A5560', width: 3, amp: 0.5 });
    }
    ctx.restore();
    const c = Math.cos(rock), sn = Math.sin(rock);
    return [x + s * (448 * c + 76 * sn), y + s * (448 * sn - 76 * c)];
}
function v3_stars(ctx, t, seed, n = 70, maxY = 560) {
    const r = rng(seed);
    for (let i = 0; i < n; i++) { const x = r() * W, y = r() * maxY; ctx.globalAlpha = 0.35 + 0.65 * Math.abs(Math.sin(t * 2 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, 3, 3); }
    ctx.globalAlpha = 1;
}
function v3_snow(ctx, t, seed, n = 40, { speed = 70, size = 5, x0 = 0, x1 = W, y0 = 0, y1 = H } = {}) {
    const r = rng(seed), w = x1 - x0, h = y1 - y0;
    for (let i = 0; i < n; i++) {
        const sp = speed * (0.6 + r()), ph = r();
        const sx = x0 + ((r() * w + Math.sin(t * 1.3 + i) * 20 + t * sp * 0.3) % w + w) % w;
        const sy = y0 + ((ph * h + t * sp) % h);
        blob(ctx, sx, sy, size * (0.6 + r() * 0.6), size * (0.6 + r() * 0.6), t, seed + i, { fill: '#FFFFFF', stroke: null, amp: 0.3 });
    }
}
function v3_waves(ctx, t, y, n, seed, color = '#4C82B3', amp = 7) {
    for (let k = 0; k < n; k++) {
        const pts = [];
        for (let x = -60; x <= W + 60; x += 40) pts.push([x, y + k * 46 + Math.sin(x * 0.018 + t * 2.6 + k) * amp]);
        inkLine(ctx, pts, t, seed + k, { color, width: 4, amp: 0.4 });
    }
}
function v3_fish(ctx, x, y, s, dir, t, seed, color = '#F2A12C', { scared = false } = {}) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s * dir, s);
    const wag = Math.sin(t * 14 + seed) * 6;
    shape(ctx, [[30, 0], [62, -24 + wag], [58, 24 + wag]], t, seed, { fill: color, width: 4, amp: 0.6 });
    blob(ctx, 0, 0, 42, 26, t, seed + 1, { fill: color, width: 4, amp: 0.6 });
    blob(ctx, -20, -6, scared ? 10 : 7, scared ? 10 : 7, t, seed + 2, { fill: '#fff', width: 3, amp: 0.3 });
    blob(ctx, -22, -6, 3.5, 3.5, t, seed + 3, { fill: INK, stroke: null, amp: 0.2 });
    if (scared) blob(ctx, -36, 8, 5, 6, t, seed + 4, { fill: '#5A1F1F', width: 2.5, amp: 0.3 });
    ctx.restore();
}

// ---------- S1: "Joulupäivänä yks tankkeri hukkas ankkurin" (117.00–120.26) ----------
scene({
    name: 'v3_tanker', start: 117.0, end: 120.26,
    draw(ctx, t) {
        const tank = word('tankkeri', 118.33).s, huk = word('hukkas', 119.15).s;
        const dive = ease.in(span(t, 119.8, 120.26));
        ctx.save();
        camera(ctx, { zoom: (1 + 0.05 * punch(t, [117.47, tank, huk])) * lerp(1, 1.12, dive), y: -dive * 600 });
        ctx.drawImage(wash('v3-xmas-night', '#1B2747', ['#2B3A66', '#3A2F5E', '#22325A', '#41507F']), 0, 0);
        v3_stars(ctx, t, 3200);
        blob(ctx, 300, 170, 60, 60, t, 3201, { fill: '#F7EBC0', width: 4 });
        blob(ctx, 330, 150, 52, 52, t, 3202, { fill: '#26335A', stroke: null }); // crescent
        const seaY = 700;
        ctx.fillStyle = '#1E4B6E'; ctx.fillRect(-300, seaY, W + 600, 1600);
        const g = ctx.createLinearGradient(0, seaY, 0, seaY + 1100); g.addColorStop(0, 'rgba(10,30,50,0)'); g.addColorStop(1, 'rgba(6,18,32,0.85)');
        ctx.fillStyle = g; ctx.fillRect(-300, seaY, W + 600, 1600);
        v3_waves(ctx, t, seaY - 6, 1, 3210, '#5A8FC0', 8);
        // tanker sails in from the left, sways on the beat
        const tx = lerp(620, 880, span(t, 117, 120.26));
        const ty = seaY + 28 + Math.sin(t * 2.2) * 6 + beat.pulse(t) * 5;
        const rock = Math.sin(t * 1.6) * 0.015 + (t > huk ? Math.exp(-(t - huk) * 4) * 0.035 : 0);
        const scared = t >= huk + 0.12;
        const hawse = v3_drawTanker(ctx, tx, ty, 0.86, t, {
            rock, lit: span(t, 117.0, 117.45), hat: beat.pulse(t),
            eyes: scared ? 'wide' : 'dot', look: scared ? 0.3 : 0.6, lookY: scared ? 1 : -0.2, mouth: scared ? 'o' : 'smile', stowed: t < huk,
        });
        // the anchor drops: free fall, splash, then it sinks with the chain running out
        let splashT = null;
        if (t >= huk) {
            const d = t - huk, fallH = seaY + 10 - hawse[1], tHit = Math.sqrt(Math.max(0, 2 * fallH / 2600));
            const ay = d < tHit ? hawse[1] + 1300 * d * d : seaY + 10 + 620 * (d - tHit);
            const ax = hawse[0] - d * 60;
            splashT = huk + tHit;
            v3_chain(ctx, hawse[0], hawse[1], ax, ay, t, 3120, { link: 18, width: 5 });
            v3_drawAnchor(ctx, ax, ay, 0.5, Math.sin(d * 5) * 0.12, t, 3130);
        }
        // the sea in front: tints the hull and the sunk anchor
        ctx.save(); ctx.globalAlpha = 0.42; ctx.fillStyle = '#1E4B6E'; ctx.fillRect(-300, seaY + 18, W + 600, 1600); ctx.restore();
        v3_waves(ctx, t, seaY + 40, 5, 3220, '#4C82B3', 6);
        if (splashT && t >= splashT) {
            const p = span(t, splashT, splashT + 0.6);
            for (let i = 0; i < 9; i++) {
                const a = -Math.PI / 2 + (i - 4) * 0.22, r = p * (140 + (i % 3) * 40);
                ctx.globalAlpha = 1 - p;
                blob(ctx, hawse[0] - 20 + Math.cos(a) * r, seaY - Math.sin(-a) * r * 0.9 + p * p * 160, 12, 16, t, 3230 + i, { fill: '#DCEBFA', width: 3 });
            }
            ctx.globalAlpha = 1;
        }
        v3_snow(ctx, t, 3300, 45, { speed: 90, y1: 1700 });
        ctx.restore();
        if (splashT) sfx(ctx, 'PLOINK!', hawse[0] + 40, seaY - 190 - dive * 300, 120, splashT, t, { color: '#9FD3F5', rot: 0.1 });
        BEATS.filter((b) => b > huk + 0.3 && b < 120.3).forEach((b, i) => sfx(ctx, 'KALK!', hawse[0] + 230 + (i % 2) * 70, 300 + (i % 2) * 90 - dive * 200, 80, b, t, { color: '#C9D1DA', rot: i % 2 ? 0.14 : -0.1, dur: 0.4 }));
        flash(ctx, (1 - span(t, 117.0, 117.25)) * 0.8);
    },
});

// ---------- S2: "se raahas Suomenlahden pohjaa, ja Estlink kakkonen katkes" (120.26–124.42) ----------
// Underwater cutaway. The cable runs into the depth; the dragged anchor hooks it and it snaps.
const v3_CAB = { a: [-40, 1010], b: [1480, 600] }; // cable: foreground -> far end
const v3_cableAt = (u) => [lerp(v3_CAB.a[0], v3_CAB.b[0], u), lerp(v3_CAB.a[1], v3_CAB.b[1], u)];
scene({
    name: 'v3_cable', start: 120.26, end: 124.42,
    draw(ctx, t) {
        const raa = word('raahas', 120.49).s, poh = word('pohjaa', 121.85).s, est = word('Estlink', 122.33).s;
        const kak = word('kakkonen', 122.78).s, kat = word('katkes', 123.66).s;
        const snapped = t >= kat;
        const p = punch(t, [raa, poh, est, kat], 6);
        const strainP = span(t, est, kat);
        const sh = shake(t, (snapped ? Math.exp(-(t - kat) * 3) * 20 : 0) + (t > est && !snapped ? 2 + strainP * 5 : 0), 31);
        ctx.save();
        camera(ctx, { zoom: 1.02 + 0.04 * p + 0.1 * ease.inOut(strainP) * (snapped ? 1 - span(t, kat, kat + 0.5) : 1), x: sh.x - 60 * ease.inOut(strainP), y: sh.y });
        ctx.drawImage(wash('v3-undersea', '#0F3C50', ['#155C70', '#0B2C40', '#1D6B7A', '#103F5A', '#2A7A88']), 0, 0);
        // light rays from the surface
        for (let i = 0; i < 6; i++) {
            const x = 180 + i * 330 + Math.sin(t * 0.7 + i) * 40;
            ctx.globalAlpha = 0.07 + 0.03 * Math.sin(t * 1.3 + i);
            ctx.fillStyle = '#CFF3FF'; ctx.beginPath(); ctx.moveTo(x - 40, -10); ctx.lineTo(x + 50, -10); ctx.lineTo(x + 230, 900); ctx.lineTo(x + 60, 900); ctx.fill();
        }
        ctx.globalAlpha = 1;
        // surface and the tanker's keel moving away to the right
        ctx.fillStyle = '#3F8FB0'; ctx.globalAlpha = 0.6; ctx.fillRect(-100, -100, W + 200, 140); ctx.globalAlpha = 1;
        v3_waves(ctx, t, 38, 1, 3400, '#8CC8E0', 6);
        const kx = lerp(1050, 1350, span(t, 120.26, 124.42)) + (snapped ? 160 * ease.out(span(t, kat, kat + 0.8)) : 0);
        shape(ctx, [[kx - 420, -40], [kx + 230, -40], [kx + 300, 10], [kx + 200, 70], [kx - 380, 70], [kx - 440, 20]], t, 3401, { fill: '#5B2B22' });
        // background seaweed + fish
        for (let i = 0; i < 8; i++) {
            const bx = 80 + i * 250, sw = Math.sin(t * 1.8 + i) * 18, pts = [];
            for (let k = 0; k <= 6; k++) pts.push([bx + Math.sin(k * 0.9 + t * 2 + i) * 10 + sw * k / 6, 760 - k * 40 - (i % 3) * 20]);
            inkLine(ctx, pts, t, 3410 + i, { color: '#2F7A55', width: 12, amp: 0.6 });
        }
        for (let i = 0; i < 5; i++) {
            const fx = ((1900 - (t - 120.26) * (120 + i * 30) + i * 420) % 2200 + 2200) % 2200 - 140;
            const fy = 300 + i * 90 + Math.sin(t * 2 + i) * 20;
            const flee = snapped ? ease.out(span(t, kat, kat + 0.6)) : 0;
            v3_fish(ctx, fx - flee * 300 * (i % 2 ? -1 : 1), fy - flee * 120, 0.8 + (i % 2) * 0.3, -1, t, 3420 + i * 10, ['#F2A12C', '#F08A7E', '#F2D16B'][i % 3], { scared: snapped || (t > est && i % 2 === 0) });
        }
        // seabed
        const bedY = 740;
        const bed = [[-120, bedY]];
        for (let x = -100; x <= W + 120; x += 80) bed.push([x, bedY + Math.sin(x * 0.011) * 14]);
        bed.push([W + 140, H + 200], [-140, H + 200]);
        shape(ctx, bed, t, 3450, { fill: '#C9B48A' });
        const rr = rng(3451);
        for (let i = 0; i < 26; i++) blob(ctx, rr() * W, bedY + 40 + rr() * 200, 6 + rr() * 10, 4 + rr() * 6, t, 3452 + i, { fill: '#A8936A', stroke: null, amp: 0.4 });
        for (let i = 0; i < 4; i++) blob(ctx, 200 + i * 470, bedY + 18 + (i % 2) * 30, 50, 30, t, 3480 + i, { fill: '#8C8A86' });
        // the anchor's crown point: drags right, hooks the cable, strains, then lurches free
        const hookX = 895;
        let cx;
        if (t < est) cx = lerp(120, hookX, ease.inOut(span(t, raa, est))) + beat.pulse(t) * 12;
        else if (!snapped) cx = hookX + 120 * ease.out(strainP) + Math.sin(t * 60) * 3;
        else cx = hookX + 120 + 520 * ease.out(span(t, kat, kat + 0.7));
        const drop = ease.in(span(t, 120.26, raa));
        const cy = lerp(420, bedY + 20, drop);
        // furrow + dust behind the anchor
        if (t > raa) {
            inkLine(ctx, [[120, bedY + 26], [Math.min(cx, hookX + 120), bedY + 26]], t, 3490, { color: '#9C845B', width: 10, amp: 1.5 });
            for (let k = 0; k < 6; k++) {
                const q = ((t * 2.2 + k / 6) % 1);
                ctx.globalAlpha = (1 - q) * 0.7;
                blob(ctx, cx - 60 - q * 140 - k * 10, bedY - q * 90, 26 + q * 40, 20 + q * 30, t, 3495 + k, { fill: '#D9C79E', width: 3 });
            }
            ctx.globalAlpha = 1;
        }
        // the cable (perspective: thick in front, thin far away), bent by the anchor, then cut
        const uh = (bedY + 18 - v3_CAB.a[1]) / (v3_CAB.b[1] - v3_CAB.a[1]);
        const bend = snapped ? 0 : (t >= est ? 120 * ease.out(strainP) : 0);
        const segs = snapped ? [[0, uh - 0.02], [uh + 0.02, 1]] : [[0, 1]];
        segs.forEach(([u0, u1], si) => {
            const pts = [], widths = [];
            for (let k = 0; k <= 40; k++) {
                const u = lerp(u0, u1, k / 40);
                let [x, y] = v3_cableAt(u);
                x += bend * Math.exp(-Math.pow((u - uh) / 0.07, 2));
                if (snapped) { // cut ends whip and dangle
                    const near = si === 0 ? span(u, uh - 0.25, uh - 0.02) : 1 - span(u, uh + 0.02, uh + 0.25);
                    const wob = Math.exp(-(t - kat) * 2.5) * Math.sin((t - kat) * 16 + si * 2);
                    x += near * near * (si === 0 ? -90 : 110) * (0.5 + 0.5 * wob);
                    y += near * near * (si === 0 ? 40 : -50) * wob;
                }
                pts.push([x, y]); widths.push(lerp(78, 16, u));
            }
            for (let k = 0; k < pts.length - 1; k++) inkLine(ctx, [pts[k], pts[k + 1]], t, 3500 + k, { width: (widths[k] + widths[k + 1]) / 2 + LINE * 2, amp: 0.5 });
            for (let k = 0; k < pts.length - 1; k++) inkLine(ctx, [pts[k], pts[k + 1]], t, 3500 + k, { color: '#2F3440', width: (widths[k] + widths[k + 1]) / 2, amp: 0.5 });
            for (let k = 0; k < pts.length - 1; k++) inkLine(ctx, [[pts[k][0], pts[k][1] - widths[k] * 0.22], [pts[k + 1][0], pts[k + 1][1] - widths[k + 1] * 0.22]], t, 3550 + k, { color: '#5A6272', width: widths[k] * 0.16, amp: 0.3 });
            if (snapped) { // copper core at the cut end
                const e = si === 0 ? pts[pts.length - 1] : pts[0];
                blob(ctx, e[0], e[1], 16, 14, t, 3590 + si, { fill: '#D8843A', width: 4 });
            }
        });
        // the cable's tag (chart-label style text): ESTLINK 2
        const [lx, ly] = v3_cableAt(0.3);
        inkLine(ctx, [[lx, ly - 10], [lx + 40, ly - 120]], t, 3600, { width: 4 });
        ctx.save(); ctx.translate(lx + 40, ly - 150); ctx.rotate(-0.06 + Math.sin(t * 3) * 0.04 + (snapped ? Math.sin((t - kat) * 18) * 0.2 * Math.exp(-(t - kat) * 2) : 0));
        box(ctx, -130, -36, 260, 70, 10, t, 3601, { fill: '#F5E6C8' });
        setFont(ctx, 40, { family: FONT.mono, weight: 700 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('ESTLINK 2', 0, 2);
        ctx.restore();
        // anchor (crown in the sand, ring up toward the chain) and the chain up to the keel
        const s = 1.15, rot = 0.75;
        const ringX = cx + Math.sin(rot) * 205 * s, ringY = cy - Math.cos(rot) * 205 * s;
        v3_chain(ctx, ringX, ringY, kx + 150, 60, t, 3610, { link: 30, width: 7, sag: snapped ? 0 : 30 * (1 - strainP) });
        v3_drawAnchor(ctx, ringX, ringY, s, rot + (t < raa ? Math.sin(t * 8) * 0.1 : 0), t, 3640);
        // sparks: crackle while straining, burst at the snap
        if (t >= kak && !snapped) for (let i = 0; i < 4; i++) {
            if (hash(Math.floor(t * 24) * 5 + i) < 0.4) continue;
            const a = hash(Math.floor(t * 24) * 3 + i) * Math.PI * 2;
            const [bx, by] = v3_cableAt(uh);
            inkLine(ctx, [[bx + bend, by], [bx + bend + Math.cos(a) * 40, by + Math.sin(a) * 40], [bx + bend + Math.cos(a + 0.6) * 80, by + Math.sin(a + 0.6) * 80]], t, 3660 + i, { color: '#FFF3B0', width: 6, amp: 2 });
        }
        if (snapped) {
            const q = span(t, kat, kat + 0.7), [bx, by] = v3_cableAt(uh);
            for (let i = 0; i < 14; i++) {
                const a = (i / 14) * Math.PI * 2 + i, r = 40 + q * (180 + (i % 4) * 50);
                ctx.globalAlpha = 1 - q;
                starShape(ctx, bx + Math.cos(a) * r, by + Math.sin(a) * r * 0.8, 16 + (i % 3) * 6, t, 3670 + i, i % 2 ? '#FFF3B0' : C.gold);
            }
            ctx.globalAlpha = 1;
            for (let i = 0; i < 3; i++) {
                if (hash(Math.floor(t * 20) + i * 7) < 0.5 || t > kat + 0.75) continue;
                const a = -1.2 + i * 1.1;
                inkLine(ctx, [[bx - 30, by], [bx - 30 + Math.cos(a) * 50, by + Math.sin(a) * 50], [bx - 30 + Math.cos(a + 0.7) * 90, by + Math.sin(a + 0.7) * 90]], t, 3690 + i, { color: '#BFF0FF', width: 6, amp: 2 });
            }
        }
        // bubbles
        for (let i = 0; i < 12; i++) { const q = ((t * 0.5 + i / 12) % 1); blob(ctx, 100 + i * 160 + Math.sin(t * 3 + i) * 10, 900 - q * 900, 6 + (i % 3) * 3, 6 + (i % 3) * 3, t, 3700 + i, { fill: null, stroke: '#BFE8F5', width: 3, amp: 0.3 }); }
        ctx.restore();
        BEATS.filter((b) => b > raa + 0.1 && b < est - 0.1).forEach((b, i) => sfx(ctx, 'KRRR', 300 + i * 120, 640 - (i % 2) * 50, 64, b, t, { color: '#E8D6A8', rot: -0.08, dur: 0.38 }));
        sfx(ctx, 'KLANK!', 900, 430, 110, est, t, { color: '#C9D1DA', rot: -0.12 });
        sfx(ctx, 'NNNNG', 1060, 380, 90, kak, t, { color: C.gold, rot: 0.06, dur: 0.8 });
        sfx(ctx, 'POKS!', 900, 420, 190, kat, t, { color: C.high, rot: -0.08, dur: 0.75 });
        flash(ctx, snapped ? Math.exp(-(t - kat) * 9) * 0.75 : 0, '#FFF6C0');
    },
});

// ---------- S3: "Tallinnassa neljätoista senttiä, Helsingissä nolla" (124.42–128.61) ----------
// Split screen, 27.12.2024: left Helsinki 0,3 snt, right Tallinn 14,1 snt (daily averages, VAT 0).
// Faint bars behind each hero are the real 24 hours of that day.
function v3_cityHalf(ctx, t, x0, o) {
    const { values, avg, label, tagText, face, grow, tagP, sweat, bob, armsUp, squash, tint, skyline } = o;
    const floorY = 780, cx = x0 + 480, k = 21;
    const ext = x0 ? 0 : 260; // the left half reaches past the frame for the camera
    ctx.save(); ctx.beginPath(); ctx.rect(x0 - ext, -200, 960 + ext, H + 400); ctx.clip();
    ctx.drawImage(wash(`v3-split-${label}`, tint[0], tint.slice(1)), x0 ? 0 : -ext, 0);
    // generic skyline, faint
    ctx.globalAlpha = 0.22; skyline(ctx, t, x0, floorY); ctx.globalAlpha = 1;
    box(ctx, x0 - 20 - ext, floorY, 1000 + ext, H - floorY + 40, 0, t, 3800 + x0, { fill: '#F5EEDC' });
    // title: city + date, chart style
    setFont(ctx, 58, { family: FONT.display, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'alphabetic';
    ctx.fillText(label, cx, 130);
    setFont(ctx, 28, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#5E5468'; ctx.fillText('27.12.2024 · snt/kWh, alv 0', cx, 172);
    // the day's 24 hourly bars, faint
    const bw = 26, gap = 6.5, bx0 = cx - (24 * (bw + gap)) / 2;
    ctx.save(); ctx.globalAlpha = 0.33;
    values.forEach((v, i) => {
        const g = ease.out(span(grow, i / 40, i / 40 + 0.4));
        const h = Math.max(6, 6 + v * k) * g;
        if (h > 1) box(ctx, bx0 + i * (bw + gap), floorY - h, bw, h, 4, t, 3810 + i + x0, { fill: priceColor(v), width: 3, amp: 0.5 });
    });
    ctx.restore();
    inkLine(ctx, [[bx0 - 20, floorY], [bx0 + 24 * (bw + gap) + 14, floorY]], t, 3840 + x0, { width: 6 });
    setFont(ctx, 24, { family: FONT.sans, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'top';
    for (const [hh, lab] of [[0, '00'], [12, '12'], [24, '24']]) {
        const tx = bx0 + hh * (bw + gap) - (hh === 24 ? gap : 0);
        inkLine(ctx, [[tx, floorY], [tx, floorY + 14]], t, 3850 + hh + x0, { width: 4 });
        ctx.fillText(lab, tx, floorY + 20);
    }
    // the hero: the day's average as a Sä-like bar
    const hh = (60 + avg * k) * ease.back(grow);
    if (hh > 24) drawSa(ctx, cx, floorY, 190, hh, t, {
        price: avg, label: tagP > 0 ? tagText : null, tagScale: lerp(0.2, 1.15, ease.back(tagP)), face, sweat, bob, armsUp, squash,
    });
    ctx.restore();
}
function v3_skylineHel(ctx, t, x0, y) {
    const pts = [[x0 - 20, y]];
    const r = rng(3870);
    for (let x = x0; x < x0 + 980; x += 70) { const h = 80 + r() * 140; pts.push([x, y - h], [x + 60, y - h]); }
    pts.push([x0 + 1000, y]);
    shape(ctx, pts, t, 3871, { fill: '#5B7FA6', stroke: null, amp: 1 });
    blob(ctx, x0 + 300, y - 230, 70, 60, t, 3872, { fill: '#5B7FA6', stroke: null });
    box(ctx, x0 + 240, y - 230, 120, 230, 0, t, 3873, { fill: '#5B7FA6', stroke: null });
}
function v3_skylineTal(ctx, t, x0, y) {
    const r = rng(3880);
    for (let k = 0; k < 7; k++) {
        const x = x0 + 60 + k * 140, h = 120 + r() * 160, w = 60 + r() * 30;
        box(ctx, x, y - h, w, h, 2, t, 3881 + k, { fill: '#9C4A3A', stroke: null });
        shape(ctx, [[x - 6, y - h], [x + w + 6, y - h], [x + w / 2, y - h - 90 - r() * 60]], t, 3890 + k, { fill: '#9C4A3A', stroke: null });
    }
}
scene({
    name: 'v3_split', start: 124.42, end: 128.61,
    draw(ctx, t) {
        const tal = word('Tallinnassa', 124.42).s, nel = word('neljätoista', 125.3).s, sen = word('senttiä', 126.19).s;
        const hel = word('Helsingissä', 126.97).s, nol = word('nolla', 127.98).s;
        const fT = 1 - ease.inOut(span(t, hel - 0.3, hel + 0.05)); // 1 = on Tallinn, 0 = on Helsinki
        const out = ease.inOut(span(t, nol - 0.05, nol + 0.4));
        const z = lerp(1.2, 1, out) * (1 + 0.04 * punch(t, [nel, sen, nol], 6));
        const camX = lerp((960 - lerp(640, 1120, fT)) * z, 0, out);
        const whip = Math.exp(-Math.pow((t - (hel - 0.12)) / 0.12, 2));
        ctx.save();
        camera(ctx, { zoom: z, x: camX, y: lerp(40, 0, out) });
        if (whip > 0.05) ctx.filter = `blur(${(whip * 10).toFixed(1)}px)`;
        const bp = beat.pulse(t);
        v3_cityHalf(ctx, t, 0, {
            values: v3_FI, avg: 0.3, label: 'Helsinki', tagText: '0,3 snt', skyline: v3_skylineHel,
            tint: ['#D5E8F2', '#BFDCEB', '#E3F1F5', '#C8E6DA'],
            grow: span(t, hel - 0.1, hel + 0.35), tagP: span(t, hel + 0.1, hel + 0.4),
            face: 'happy', bob: t >= nol ? Math.abs(Math.sin((t - nol) * 9)) * 50 * Math.exp(-(t - nol) * 1.5) : bp * 10,
            armsUp: t >= nol ? 1 : bp, squash: bp * 0.4,
        });
        v3_cityHalf(ctx, t, 960, {
            values: v3_EE, avg: 14.1, label: 'Tallinna', tagText: '14,1 snt', skyline: v3_skylineTal,
            tint: ['#F6D2B8', '#F2B996', '#F7DDC0', '#EFA98E'],
            grow: span(t, tal - 0.12, tal + 0.4), tagP: fT > 0.3 || out > 0.2 ? span(t, nel, nel + 0.3) : 0, // tag hidden while it would sit under the meter
            face: 'worried', sweat: true, bob: bp * 6, armsUp: 0, squash: t >= sen ? Math.sin((t - sen) * 40) * 0.08 * Math.exp(-(t - sen) * 2) : 0,
        });
        ctx.filter = 'none';
        // sweat drops fly off the Tallinn bar on the beats
        const tx = 1440, ty = 780 - (60 + 14.1 * 21);
        BEATS.filter((b) => b >= sen - 0.05 && b <= t).forEach((b, i) => {
            const q = span(t, b, b + 0.5); if (q >= 1) return;
            const sd = i % 2 ? 1 : -1;
            ctx.globalAlpha = 1 - q;
            blob(ctx, tx + sd * (110 + q * 120), ty + 30 - Math.sin(q * Math.PI) * 80 + q * 60, 9, 13, t, 3900 + i, { fill: '#9FD3F5', width: 3 });
            ctx.globalAlpha = 1;
        });
        // the cut cable runs between the halves: a sparking gap in the middle
        for (const sd of [-1, 1]) {
            const pts = [[sd < 0 ? -40 : W + 40, 236], [960 + sd * 120, 256], [960 + sd * 34, 266 + sd * 10]];
            inkLine(ctx, pts, t, 3910 + sd, { width: 30 + LINE * 2, amp: 1 });
            inkLine(ctx, pts, t, 3910 + sd, { color: '#2F3440', width: 30, amp: 1 });
            blob(ctx, 960 + sd * 34, 266 + sd * 10, 12, 12, t, 3914 + sd, { fill: '#D8843A', width: 3 });
        }
        if (hash(Math.floor(t * 16)) > 0.35) for (let i = 0; i < 3; i++) {
            const a = hash(Math.floor(t * 16) * 3 + i) * Math.PI * 2;
            inkLine(ctx, [[960, 266], [960 + Math.cos(a) * 30, 266 + Math.sin(a) * 30], [960 + Math.cos(a + 0.7) * 60, 266 + Math.sin(a + 0.7) * 60]], t, 3920 + i, { color: C.gold, width: 5, amp: 1.5 });
        }
        inkLine(ctx, [[960, 300], [960, H + 20]], t, 3930, { width: 8 });
        ctx.restore();
        sfx(ctx, 'HUHH', 1180, 330, 90, sen, t, { color: '#9FD3F5', rot: 0.1 });
        sfx(ctx, 'PLIM!', 640, 520, 120, nol, t, { color: C.low, rot: -0.12 });
    },
});

// ---------- S4: "mä lämmitin saunan kolme kertaa päivässä" (128.61–131.97) ----------
// Mä in a towel runs in and out of the sauna three times; the sun crosses the sky (morning, noon, evening).
scene({
    name: 'v3_sauna', start: 128.61, end: 131.97,
    draw(ctx, t) {
        const lam = word('lämmitin', 128.78).s;
        const IN = [129.31, 130.19, 131.07], OUT = [129.75, 130.63, 131.52];
        const outs = OUT.filter((o) => t >= o).length;
        camera(ctx, { zoom: 1.02 + 0.05 * punch(t, [lam, ...OUT], 6) });
        // sky colour follows the sun: morning pink, noon blue, evening orange
        const skies = [['#F7C9B8', '#F4B6A6', '#FBD9C2'], ['#A9D4F0', '#C3E2F5', '#94C6EA'], ['#F5A86B', '#F08A5B', '#F7C07A']];
        const si = Math.min(2, outs);
        ctx.drawImage(wash(`v3-sky-${si}`, skies[si][0], skies[si].slice(1)), 0, 0);
        // sun on an arc: one position per sauna round
        const arcP = lerp(Math.max(0, outs - 1) / 2, outs / 2, ease.inOut(span(t, OUT[Math.max(0, outs - 1)], OUT[Math.max(0, outs - 1)] + 0.35)));
        const sa = Math.PI * (1 - (outs === 0 ? 0 : arcP)), sx = 760 + Math.cos(sa) * 560, sy = 560 - Math.sin(sa) * 380;
        blob(ctx, sx, sy, 60, 60, t, 4001, { fill: si === 2 ? '#F28B3A' : '#F7D36B', width: 5 });
        for (let k = 0; k < 8; k++) { const a = k * Math.PI / 4 + t; inkLine(ctx, [[sx + Math.cos(a) * 78, sy + Math.sin(a) * 78], [sx + Math.cos(a) * 104, sy + Math.sin(a) * 104]], t, 4002 + k, { width: 5, color: '#E8A030' }); }
        // snowy ground
        box(ctx, -40, 900, W + 80, 220, 0, t, 4010, { fill: '#F2F5F8' });
        // the sauna cabin (logs), roof with snow, chimney smoking after "lämmitin"
        const shakeIn = IN.some((a, i) => t > a + 0.35 && t < OUT[i]) ? shake(t, 3, 40) : { x: 0, y: 0 };
        ctx.save(); ctx.translate(shakeIn.x, shakeIn.y);
        const cx0 = 1060, cx1 = 1880, top = 400;
        shape(ctx, [[cx0 - 60, top], [(cx0 + cx1) / 2, top - 200], [cx1 + 60, top]], t, 4020, { fill: '#6B4A3A' });
        shape(ctx, [[cx0 - 70, top + 4], [cx0 - 40, top - 22], [(cx0 + cx1) / 2, top - 214], [cx1 + 40, top - 22], [cx1 + 70, top + 4], [(cx0 + cx1) / 2, top - 180]], t, 4021, { fill: '#FFFFFF' });
        box(ctx, 1240, top - 230, 70, 120, 4, t, 4022, { fill: '#7A7A80' });
        box(ctx, cx0, top, cx1 - cx0, 520, 6, t, 4023, { fill: '#A8703C' });
        for (let k = 1; k < 9; k++) inkLine(ctx, [[cx0, top + k * 58], [cx1, top + k * 58]], t, 4024 + k, { color: '#7E5028', width: 5, amp: 1 });
        if (t >= lam) for (let i = 0; i < 6; i++) {
            const q = ((t - lam) * 0.8 + i / 6) % 1;
            ctx.globalAlpha = (1 - q) * 0.9;
            blob(ctx, 1275 + q * 90 + Math.sin(q * 6 + i) * 20, top - 250 - q * 260, 26 + q * 40, 22 + q * 34, t, 4040 + i, { fill: '#E9EEF2', width: 3 });
        }
        ctx.globalAlpha = 1;
        // door (opens while Mä passes), steam bursts out on each exit
        const dx = 1290, dy = 480, dw = 240, dh = 430;
        box(ctx, dx - 14, dy - 14, dw + 28, dh + 28, 6, t, 4050, { fill: '#6B4A3A' });
        box(ctx, dx, dy, dw, dh, 4, t, 4051, { fill: '#3A2418' });
        ctx.globalAlpha = 0.6; box(ctx, dx + 20, dy + 30, dw - 40, dh - 60, 4, t, 4052, { fill: '#F28B3A', stroke: null }); ctx.globalAlpha = 1;
        let open = 0;
        IN.forEach((a) => { open = Math.max(open, span(t, a, a + 0.1) * (1 - span(t, a + 0.3, a + 0.42))); });
        OUT.forEach((o) => { open = Math.max(open, span(t, o - 0.04, o + 0.04) * (1 - span(t, o + 0.3, o + 0.45))); });
        ctx.save(); ctx.translate(dx, dy); ctx.scale(1 - open * 0.85, 1);
        box(ctx, 0, 0, dw, dh, 4, t, 4053, { fill: '#C68A4C' });
        box(ctx, dw * 0.28, 60, dw * 0.44, 110, 8, t, 4054, { fill: '#F7D49A' });
        blob(ctx, dw - 34, dh / 2, 12, 12, t, 4055, { fill: C.gold, width: 3 });
        ctx.restore();
        // tally on the logs, one chalk mark per round
        for (let k = 0; k < outs; k++) {
            const q = ease.back(span(t, OUT[k], OUT[k] + 0.2));
            inkLine(ctx, [[1600 + k * 40, 560], [1600 + k * 40 + 6, lerp(560, 690, q)]], t, 4060 + k, { color: '#FFFFFF', width: 12, amp: 1.2 });
        }
        ctx.restore();
        OUT.forEach((o) => {
            if (t < o) return;
            for (let i = 0; i < 7; i++) {
                const q = span(t, o, o + 0.9); if (q >= 1) return;
                ctx.globalAlpha = 1 - q;
                blob(ctx, dx + 40 + (hash(i * 7 + 3) - 0.5) * 180 - q * (140 + i * 40), dy + 60 + i * 50 - q * (180 + hash(i) * 120), 50 + q * 70, 40 + q * 55, t, 4070 + i, { fill: '#F4F1EA', width: 3 });
            }
            ctx.globalAlpha = 1;
        });
        // the cheap price cheering on a chart floor at the left
        chartFloor(ctx, t, 270, 640, 930, { values: [0.2, 0.3, 0.3, 0.3, 0.4, 0.3, 0.4], barW: 40, gap: 12, skip: [3], ticks: [[300, '06'], [610, '18']], seed: 4100 });
        drawSa(ctx, 446, 930, 120, 150, t, { price: 0.3, label: '0,3 snt', face: 'happy', tagScale: 0.85, bob: beat.pulse(t) * 22, armsUp: beat.index(t) % 2 ? 1 : 0.2, squash: beat.pulse(t) * 0.5 });
        // Mä: heats up the sauna, then runs in and out
        const inside = IN.some((a, i) => t >= a + 0.3 && t < OUT[i]);
        if (!inside) {
            let x = 840, run = 0, red = 0;
            const k = IN.findIndex((a) => t >= a && t < a + 0.3);
            const ko = OUT.findIndex((o) => t >= o && t < o + 0.35);
            if (k >= 0) { run = span(t, IN[k], IN[k] + 0.3); x = lerp(840, 1410, ease.in(run)); }
            else if (ko >= 0) { run = span(t, OUT[ko], OUT[ko] + 0.35); x = lerp(1410, 840, ease.out(run)); red = 1; }
            else if (outs > 0) red = 1 - span(t, OUT[outs - 1] + 0.35, OUT[outs - 1] + 1.2) * 0.5;
            const running = k >= 0 || ko >= 0;
            const flop = outs === 3 ? ease.back(span(t, OUT[2] + 0.35, OUT[2] + 0.6)) : 0;
            drawMa(ctx, x, 950, 0.95, t, {
                towel: t >= lam, lean: running ? (k >= 0 ? 0.3 : -0.3) : -flop * 0.12,
                bob: running ? Math.abs(Math.sin(t * 24)) * 24 : beat.pulse(t) * 10,
                eyes: red > 0.3 ? 'closed' : 'dot', mouth: red > 0.3 ? 'open' : t >= lam ? 'smile' : 'flat', blush: 0.6 + red * 1.6,
                armL: running ? [-0.9, -0.3] : flop ? [-1.3, -0.3] : [1.2, 0.2], armR: running ? [-0.9, -0.3] : flop ? [-1.3, -0.3] : t < lam ? [-0.4, -1.2] : [1.2, 0.2],
                legL: running ? Math.sin(t * 24) * 0.4 : 0.08, legR: running ? -Math.sin(t * 24) * 0.4 : -0.08,
            });
            if (red > 0.3) for (let i = 0; i < 3; i++) { const q = ((t * 1.2 + i / 3) % 1); ctx.globalAlpha = (1 - q) * 0.8; blob(ctx, x - 40 + i * 40, 500 - q * 120, 14 + q * 14, 12 + q * 10, t, 4110 + i, { fill: '#FFFFFF', width: 3 }); ctx.globalAlpha = 1; }
        }
        OUT.forEach((o, i) => sfx(ctx, 'SIH!', 1180 - i * 40, 390 + i * 30, 120 + i * 14, o, t, { color: '#FFFFFF', rot: [-0.14, 0.1, -0.06][i], dur: 0.55 }));
    },
});

// ---------- S5: "Ihan vahingossa, tietty – niinhän ne aina sanoo" (131.97–136.51) ----------
// The tanker whistles innocently, the anchor (with a bit of cable on it) tucked behind its stern;
// then Mä side-eyes the camera, deadpan, and the camera snap-zooms on "sanoo".
function v3_musicNote(ctx, x, y, s, t, seed) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    blob(ctx, 0, 0, 16, 12, t, seed, { fill: INK, stroke: null, amp: 0.5 });
    inkLine(ctx, [[14, -2], [14, -60], [36, -48]], t, seed + 1, { width: 6 });
    ctx.restore();
}
scene({
    name: 'v3_innocent', start: 131.97, end: 136.51,
    draw(ctx, t) {
        const niin = word('niinhän', 134.3).s, sanoo = word('sanoo', 135.78).s, tietty = word('tietty', 133.29).s;
        if (t < niin) {
            camera(ctx, { zoom: lerp(1, 1.12, ease.inOut(span(t, 131.97, niin))) * (1 + 0.04 * punch(t, [132.38, tietty])), x: -60 });
            ctx.drawImage(wash('v3-dusk-sea', '#E9B8C8', ['#F2C6A8', '#C9A6D6', '#F7D9C0', '#D9B0C9']), 0, 0);
            const seaY = 720;
            ctx.fillStyle = '#5E7FB0'; ctx.fillRect(-200, seaY, W + 400, 600);
            v3_waves(ctx, t, seaY - 4, 1, 4200, '#8FA9D3', 7);
            const sway = Math.sin((t - 131.97) * Math.PI / (BEATS[1] - BEATS[0]) / 2) * 0.035;
            // anchor hidden behind the stern, a snapped cable end still hanging from a fluke
            const ax = 600, ay = 560 + Math.sin(t * 2) * 4;
            v3_drawAnchor(ctx, ax, ay, 0.75, 0.45 + sway, t, 4210);
            const cab = [[ax - 150, ay + 80], [ax - 205, ay + 120], [ax - 200, ay + 190]];
            inkLine(ctx, cab, t, 4220, { width: 22 + LINE * 2 });
            inkLine(ctx, cab, t, 4220, { color: '#2F3440', width: 22 });
            blob(ctx, ax - 200, ay + 194, 10, 10, t, 4221, { fill: '#D8843A', width: 3 });
            if (hash(Math.floor(t * 12)) > 0.5) for (let i = 0; i < 2; i++) { const a = hash(Math.floor(t * 12) * 3 + i) * 6.28; inkLine(ctx, [[ax - 200, ay + 198], [ax - 200 + Math.cos(a) * 26, ay + 198 + Math.sin(a) * 26]], t, 4222 + i, { color: C.gold, width: 4, amp: 1 }); }
            v3_drawTanker(ctx, 980, seaY + 30 + Math.sin(t * 2.2) * 6, 0.92, t, {
                rock: sway, eyes: 'dot', look: -0.3, lookY: -1, mouth: 'whistle', lit: 1, hat: beat.pulse(t), stowed: false, blush: 0.6,
            });
            ctx.save(); ctx.globalAlpha = 0.4; ctx.fillStyle = '#5E7FB0'; ctx.fillRect(-200, seaY + 22, W + 400, 600); ctx.restore();
            v3_waves(ctx, t, seaY + 50, 4, 4230, '#8FA9D3', 6);
            // whistled notes on the beats
            BEATS.filter((b) => b >= 131.9 && b <= t).forEach((b, i) => {
                const q = span(t, b, b + 1.3); if (q >= 1) return;
                ctx.globalAlpha = 1 - q;
                v3_musicNote(ctx, 1240 + q * 160 + Math.sin(q * 8 + i) * 24, 690 - q * 340, 0.9 + (i % 2) * 0.3, t, 4240 + i * 3);
                ctx.globalAlpha = 1;
            });
            sfx(ctx, 'FIIU~', 1380, 400, 80, 132.38, t, { color: '#FFFFFF', rot: -0.08, dur: 0.8 });
            return;
        }
        // Mä close-up, deadpan side-eye to the camera; the tanker still whistling out of the window
        const snap = ease.out(span(t, sanoo, sanoo + 0.12));
        const z = lerp(1.0, 1.06, span(t, niin, sanoo)) * lerp(1, 1.4, snap);
        camera(ctx, { zoom: z, x: -snap * 150, y: snap * 170 });
        ctx.drawImage(wash('v3-livingroom', '#EAD7BC', ['#F2E2C8', '#E5C9A6', '#F3E6D2', '#DCC0A0']), 0, 0);
        // window with the sea and the small tanker
        const wx = 1150, wy = 170, ww = 560, wh = 400;
        box(ctx, wx - 16, wy - 16, ww + 32, wh + 32, 6, t, 4300, { fill: '#E9DCC4' });
        ctx.save(); ctx.beginPath(); ctx.rect(wx, wy, ww, wh); ctx.clip();
        ctx.drawImage(wash('v3-dusk-sea', '#E9B8C8', ['#F2C6A8', '#C9A6D6', '#F7D9C0', '#D9B0C9']), wx - 300, wy - 200);
        ctx.fillStyle = '#5E7FB0'; ctx.fillRect(wx, wy + 270, ww, 200);
        v3_drawTanker(ctx, wx + 300, wy + 290 + Math.sin(t * 2.2) * 3, 0.32, t, { eyes: 'dot', look: -0.3, lookY: -1, mouth: 'whistle', hat: beat.pulse(t), stowed: false, rock: Math.sin(t * 3.5) * 0.04 });
        BEATS.filter((b) => b >= niin - 1 && b <= t).forEach((b, i) => { const q = span(t, b, b + 1.2); if (q >= 1) return; ctx.globalAlpha = 1 - q; v3_musicNote(ctx, wx + 400 + q * 60, wy + 220 - q * 160, 0.5, t, 4310 + i * 3); ctx.globalAlpha = 1; });
        ctx.restore();
        box(ctx, wx, wy, ww, wh, 4, t, 4301, { fill: null });
        inkLine(ctx, [[wx + ww / 2, wy], [wx + ww / 2, wy + wh]], t, 4302, { width: 10, color: '#E9DCC4' });
        // a plant to make it a room
        box(ctx, 1540, 760, 120, 120, 12, t, 4320, { fill: '#C4683A' });
        for (let k = 0; k < 5; k++) blob(ctx, 1600 + (k - 2) * 34, 700 - (k % 2) * 40, 26, 50, t, 4321 + k, { fill: '#3F8A5A' });
        // Mä, big, head turned a little away; eyes slide to the camera
        const x = 760, feet = 1180, s = 2.05, bob = beat.pulse(t) * 4;
        const slide = ease.inOut(span(t, niin, niin + 0.35));
        drawMa(ctx, x, feet, s, t, { eyes: 'dot', look: lerp(-0.6, 1.0, slide), mouth: 'flat', tilt: -0.08, blush: 0.3, bob, armL: [1.3, 0.1], armR: [1.3, 0.1] });
        // heavy half-closed lids for the deadpan look, one brow up on "sanoo"
        const hx = x, hy = feet - s * (326 + bob);
        ctx.save(); ctx.translate(hx, hy); ctx.rotate(-0.08); ctx.scale(s, s);
        for (const sd of [-1, 1]) {
            const ex = sd * 22 + lerp(-0.6, 1.0, slide) * 8, ey = 6;
            ctx.save(); ctx.beginPath(); ctx.arc(ex, ey, 17, 0, Math.PI * 2); ctx.clip();
            ctx.fillStyle = C.skin; ctx.fillRect(ex - 20, ey - 20, 40, 19);
            ctx.restore();
            inkLine(ctx, [[ex - 16, ey - 1], [ex + 16, ey - 1]], t, 4330 + sd, { width: 3.5, amp: 0.3 });
            const up = sd > 0 ? ease.back(span(t, sanoo, sanoo + 0.2)) * 12 : 0;
            inkLine(ctx, [[ex - 16, ey - 28 - up], [ex + 14, ey - 30 - up * 1.3]], t, 4334 + sd, { width: 4.5, amp: 0.3 });
        }
        ctx.restore();
        sfx(ctx, '...', 1010, 330, 120, niin + 0.4, t, { color: '#FFFFFF', rot: 0, dur: 1.2 });
        sfx(ctx, 'TSING!', 1120, 300, 110, sanoo, t, { color: C.gold, rot: 0.1, dur: 0.6 });
    },
});

// ---------- S6: "Fingrid, pidä valot päällä" (136.51–138.69) ----------
// Mä hugs a (generic) power pylon, hearts float, the pylon blushes; the town lights blink and stay on.
scene({
    name: 'v3_pylon', start: 136.51, end: 138.69,
    draw(ctx, t) {
        const pida = word('pidä', 137.22).s, valot = word('valot', 137.59).s, paalla = word('päällä', 138.04).s;
        camera(ctx, { zoom: lerp(1.12, 1.0, ease.out(span(t, 136.51, 137.5))) * (1 + 0.04 * punch(t, [pida, valot, paalla])), x: lerp(80, 0, ease.out(span(t, 136.51, 137.5))) });
        ctx.drawImage(wash('v3-town-night', '#22305A', ['#2B3A66', '#33507A', '#1E2A4A', '#3A2F5E']), 0, 0);
        v3_stars(ctx, t, 4400, 60, 420);
        blob(ctx, 1560, 150, 50, 50, t, 4399, { fill: '#F7EBC0', width: 4 });
        box(ctx, -40, 820, W + 80, 300, 0, t, 4401, { fill: '#E8EEF5' });
        // the town: the lights blink out just before "valot", come back on it, glow on "päällä"
        const black = t >= valot - 0.22 && t < valot ? (Math.floor(t * 28) % 2 ? 0.25 : 0) : 1;
        const glow = (t >= valot ? Math.exp(-(t - valot) * 4) : 0) + (t >= paalla ? Math.exp(-(t - paalla) * 3) : 0);
        const r = rng(4402);
        const houses = [];
        for (let k = 0; k < 7; k++) {
            const hx = 1200 + k * 108, hh = 120 + r() * 90, hw = 92, base = 830 - (k % 2) * 12;
            houses.push([hx + hw / 2, base - hh - 40]);
            box(ctx, hx, base - hh, hw, hh, 4, t, 4410 + k, { fill: '#3B4466', width: 4, amp: 0.8 });
            shape(ctx, [[hx - 10, base - hh + 2], [hx + hw / 2, base - hh - 48], [hx + hw + 10, base - hh + 2]], t, 4420 + k, { fill: '#2A2F48', width: 4, amp: 0.6 });
            for (let j = 0; j < 2; j++) {
                const on = black >= 1 || (black > 0 && (k + j) % 3 === 0);
                const wx = hx + 14 + j * 40, wy = base - hh + 30;
                if (on && glow > 0.05) { ctx.globalAlpha = clamp(glow) * 0.55; blob(ctx, wx + 12, wy + 16, 34, 34, t, 4430 + k * 2 + j, { fill: '#FFE08A', stroke: null }); ctx.globalAlpha = 1; }
                box(ctx, wx, wy, 26, 32, 3, t, 4450 + k * 2 + j, { fill: on ? '#FFD66B' : '#1B2340', width: 3, amp: 0.5 });
            }
        }
        // the pylon: lattice legs, two cross-arms, insulators, a blushing face
        const px = 980, base = 1000, topY = 130;
        const sq = beat.pulse(t) * 0.02;
        ctx.save(); ctx.translate(px, base); ctx.scale(1 + sq, 1 - sq); ctx.translate(-px, -base);
        const wAt = (y) => lerp(210, 48, (base - y) / (base - topY));
        for (const yy of [240, 350]) for (const sd of [-1, 1]) {
            const ex = px + sd * 370;
            const to = sd > 0 ? houses[(yy === 240 ? 1 : 4)] : [-80, yy + 160];
            inkLine(ctx, [[ex, yy + 46], [lerp(ex, to[0], 0.5), lerp(yy + 46, to[1], 0.5) + 50], to], t, 4470 + yy + sd, { width: 4, amp: 0.6 });
        }
        for (const sd of [-1, 1]) inkLine(ctx, [[px + sd * 210, base], [px + sd * 48, topY]], t, 4500 + sd, { color: '#8C96A3', width: 18, amp: 0.8 });
        for (let k = 0; k < 9; k++) {
            const y0 = base - k * 100, y1 = Math.max(topY, base - (k + 1) * 100);
            if (y0 <= topY) break;
            inkLine(ctx, [[px - wAt(y0), y0], [px + wAt(y1), y1]], t, 4510 + k, { color: '#8C96A3', width: 7, amp: 0.6 });
            inkLine(ctx, [[px + wAt(y0), y0], [px - wAt(y1), y1]], t, 4520 + k, { color: '#8C96A3', width: 7, amp: 0.6 });
        }
        for (const yy of [240, 350]) {
            inkLine(ctx, [[px - 380, yy], [px + 380, yy]], t, 4530 + yy, { color: '#8C96A3', width: 16, amp: 0.6 });
            for (const sd of [-1, 1]) box(ctx, px + sd * 370 - 9, yy, 18, 46, 6, t, 4540 + yy + sd, { fill: '#D8E2EC', width: 3 });
        }
        const fy = 520;
        blob(ctx, px, fy, 105, 82, t, 4560, { fill: '#C9D2DC', width: 5 });
        const look = -14;
        for (const sd of [-1, 1]) {
            inkLine(ctx, [[px + sd * 38 - 13 + look, fy - 10], [px + sd * 38 + look, fy - 20], [px + sd * 38 + 13 + look, fy - 10]], t, 4562 + sd, { width: 5.5 });
            ctx.globalAlpha = 0.65 + 0.3 * beat.pulse(t); blob(ctx, px + sd * 64 + look, fy + 18, 24, 13, t, 4564 + sd, { fill: C.cheek, stroke: null }); ctx.globalAlpha = 1;
        }
        inkLine(ctx, [[px - 24 + look, fy + 32], [px - 10 + look, fy + 40], [px + 4 + look, fy + 32], [px + 18 + look, fy + 40]], t, 4566, { width: 5 });
        ctx.restore();
        // Mä hugs the pylon's leg, cheek pressed to it, squeezing on the beat
        const squeeze = beat.pulse(t);
        drawMa(ctx, 770, 1010, 1.3, t, {
            eyes: 'closed', mouth: 'smile', blush: 1.5, lean: 0.1 + squeeze * 0.03, tilt: 0.16,
            armL: [2.95, 0.25 - squeeze * 0.15], armR: [0.2, 0.55 + squeeze * 0.2], bob: squeeze * 6,
        });
        for (let i = 0; i < 7; i++) {
            const s0 = 136.55 + i * 0.28; if (t < s0) continue;
            const q = span(t, s0, s0 + 1.3); if (q >= 1) continue;
            ctx.globalAlpha = 1 - q;
            heart(ctx, lerp(820, 640 + (i % 3) * 170, q), lerp(360, 90, q), 24 + 8 * Math.sin(i), t, 4600 + i);
            ctx.globalAlpha = 1;
        }
        sfx(ctx, 'RUTIS', 520, 330, 90, pida, t, { color: C.cheek, rot: -0.15, dur: 0.5 });
        sfx(ctx, 'PLIM!', 1500, 420, 120, valot, t, { color: '#FFD66B', rot: -0.1, dur: 0.45 });
        sfx(ctx, 'PLIM!', 1600, 520, 130, paalla, t, { color: '#FFD66B', rot: 0.1, dur: 0.6 });
    },
});
