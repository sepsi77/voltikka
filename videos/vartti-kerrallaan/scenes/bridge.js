// Bridge 154.45–170.06 s: a love song on a snowy hill under the aurora. Slower: the camera drifts.
// Mä gives Sä her nights (the moon) and her sauna turns; Sä gives back zeros, minuses and a peak
// that pokes her; Kiinteä proposes with a ring and gets a no; the aurora draws the price chart,
// and its average glows below the flat fixed line.
// Seeds 15000–15999. Shared cast for sections D lives here (Kiinteä, Mä hand maths, gifts).

meterKey(154.45, 10); meterKey(155.6, 4.2); meterKey(158.9, 0); meterKey(159.6, -0.5);
meterKey(160.85, 38); meterKey(162.6, 12); meterKey(165.2, 6); meterKey(169.9, 6);

const BR_GREY = '#7C8794';

// ---------- shared maths ----------
// World position of one of Mä's hands (lean 0), side -1 = left, 1 = right.
function br_maHand(x, y, s, arm, side, bob = 0) {
    const sx = side * 52, sy = -262 - bob + 18;
    const a1 = side < 0 ? Math.PI - arm[0] : arm[0], a2 = side < 0 ? -arm[1] : arm[1];
    const ex = sx + Math.cos(a1) * 68, ey = sy + Math.sin(a1) * 68;
    return [x + s * (ex + Math.cos(a1 + a2) * 62), y + s * (ey + Math.sin(a1 + a2) * 62)];
}
const br_maHead = (x, y, s, bob = 0) => [x, y - s * (326 + bob)];
// A plaster on Mä's forehead (she got poked by the price peak).
function br_plaster(ctx, x, y, s, t, bob = 0, tilt = 0) {
    const [hx, hy] = br_maHead(x, y, s, bob);
    ctx.save(); ctx.translate(hx + s * 26, hy - s * 34); ctx.rotate(-0.5 + tilt); ctx.scale(s, s);
    for (const r of [0, Math.PI / 2]) {
        ctx.save(); ctx.rotate(r);
        box(ctx, -24, -8, 48, 16, 6, t, 15010 + r * 3, { fill: '#F2C79A', width: 3, amp: 0.4 });
        ctx.restore();
    }
    ctx.restore();
}
function br_blush(ctx, x, y, w, t, seed, a = 0.55) {
    ctx.save(); ctx.globalAlpha = a;
    for (const s of [-1, 1]) blob(ctx, x + s * w * 0.32, y, 11, 6, t, seed + s, { fill: C.cheek, stroke: null });
    ctx.restore();
}

// ---------- the night hill under the aurora ----------
function br_aurora(ctx, t, amt = 1, y0 = 170) {
    ctx.save();
    ctx.globalCompositeOperation = 'lighter';
    const bands = [['43,211,154', 0], ['142,107,214', 1.9], ['43,211,154', 3.4]];
    bands.forEach(([rgb, ph], k) => {
        const f = (x) => y0 + k * 60 + Math.sin(x * 0.0031 + t * 0.35 + ph) * 70 + Math.sin(x * 0.011 - t * 0.6 + k) * 16;
        for (let x = -20; x <= W + 20; x += 12) {
            const y = f(x), len = 150 + 60 * Math.sin(x * 0.02 + t + k);
            const g = ctx.createLinearGradient(0, y, 0, y + len);
            g.addColorStop(0, `rgba(${rgb},${0.34 * amt})`); g.addColorStop(1, `rgba(${rgb},0)`);
            ctx.strokeStyle = g; ctx.lineWidth = 12; ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x, y + len); ctx.stroke();
        }
        const pts = []; for (let x = -20; x <= W + 20; x += 30) pts.push([x, f(x)]);
        ctx.globalAlpha = 0.5 * amt; ctx.strokeStyle = `rgb(${rgb})`; ctx.lineWidth = 4; ctx.shadowColor = `rgb(${rgb})`; ctx.shadowBlur = 20;
        ctx.beginPath(); pts.forEach(([x, y], i) => (i ? ctx.lineTo(x, y) : ctx.moveTo(x, y))); ctx.stroke();
        ctx.shadowBlur = 0; ctx.globalAlpha = 1;
    });
    ctx.restore();
}
function br_sky(ctx, t, { aurora = 1 } = {}) {
    ctx.drawImage(wash('br-night', '#121C3A', ['#1D3366', '#2B2A63', '#14284A', '#3A2C6A']), 0, 0);
    const r = rng(15001);
    for (let i = 0; i < 120; i++) {
        const x = r() * W, y = r() * 640, s = 1.5 + r() * 2.5;
        ctx.globalAlpha = 0.35 + 0.65 * Math.abs(Math.sin(t * (0.8 + r()) + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, s, s);
    }
    ctx.globalAlpha = 1;
    if (aurora) br_aurora(ctx, t, aurora);
}
function br_hill(ctx, t, y, seed = 15020) {
    // far hills
    shape(ctx, [[-60, H + 60], [-60, y - 70], [300, y - 140], [620, y - 90], [980, y - 160], [1380, y - 100], [1700, y - 150], [W + 60, y - 90], [W + 60, H + 60]], t, seed, { fill: '#2B3F6E', amp: 1 });
    // spruces on the far hills
    for (const [x, s] of [[120, 1], [210, 0.8], [1560, 0.9], [1650, 1.1], [1780, 0.75], [420, 0.7]]) {
        const by = y - 100 + (x % 50);
        for (let k = 0; k < 3; k++) shape(ctx, [[x - 46 * s + k * 9 * s, by - k * 44 * s], [x, by - (k + 1.6) * 52 * s], [x + 46 * s - k * 9 * s, by - k * 44 * s]], t, seed + x + k, { fill: '#1F4A45', width: 4, amp: 0.8 });
    }
    // our snowy hill
    shape(ctx, [[-60, H + 60], [-60, y + 50], [260, y + 10], [700, y - 8], [1200, y - 4], [1600, y + 18], [W + 60, y + 60], [W + 60, H + 60]], t, seed + 1, { fill: '#E7EEF7', amp: 1 });
    ctx.save(); ctx.globalAlpha = 0.5;
    blob(ctx, 500, y + 150, 380, 60, t, seed + 2, { fill: '#C9D6EA', stroke: null });
    blob(ctx, 1500, y + 170, 420, 70, t, seed + 3, { fill: '#C9D6EA', stroke: null });
    ctx.restore();
}

// ---------- props ----------
function br_moon(ctx, x, y, r, t, seed, { sleepy = true } = {}) {
    ctx.save(); ctx.globalAlpha = 0.25; blob(ctx, x, y, r * 1.6, r * 1.6, t, seed + 9, { fill: '#F7EBC0', stroke: null }); ctx.restore();
    blob(ctx, x, y, r, r, t, seed, { fill: '#F7EBC0' });
    blob(ctx, x - r * 0.35, y + r * 0.35, r * 0.16, r * 0.12, t, seed + 1, { fill: '#E6D39A', stroke: null });
    blob(ctx, x + r * 0.42, y - r * 0.1, r * 0.1, r * 0.1, t, seed + 2, { fill: '#E6D39A', stroke: null });
    for (const s of [-1, 1]) {
        if (sleepy) inkLine(ctx, [[x + s * r * 0.32 - 9, y - 2], [x + s * r * 0.32, y + 5], [x + s * r * 0.32 + 9, y - 2]], t, seed + 3 + s, { width: 4 });
        else blob(ctx, x + s * r * 0.32, y, 5, 7, t, seed + 3 + s, { fill: INK, stroke: null });
    }
    inkLine(ctx, [[x - 8, y + r * 0.38], [x, y + r * 0.44], [x + 8, y + r * 0.38]], t, seed + 6, { width: 3.5 });
    // nightcap
    shape(ctx, [[x - r * 0.85, y - r * 0.5], [x + r * 0.7, y - r * 0.72], [x + r * 1.35, y - r * 0.05]], t, seed + 7, { fill: '#3B7FC4', width: 4 });
    blob(ctx, x + r * 1.35, y - r * 0.05, r * 0.18, r * 0.18, t, seed + 8, { fill: '#FFFFFF', width: 3 });
}
function br_sauna(ctx, x, y, s, t, seed, steam = 1) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    box(ctx, -70, -86, 140, 86, 6, t, seed, { fill: '#B5703A' });
    for (let k = 1; k < 4; k++) inkLine(ctx, [[-66, -k * 21.5], [66, -k * 21.5]], t, seed + k, { color: '#7E4A22', width: 3, amp: 0.6 });
    box(ctx, 40, -150, 22, 50, 3, t, seed + 4, { fill: '#8C8C8C' });
    shape(ctx, [[-90, -82], [0, -146], [90, -82]], t, seed + 5, { fill: '#7A3E22' });
    box(ctx, -52, -66, 38, 66, 4, t, seed + 6, { fill: '#5A3016' });
    box(ctx, 8, -64, 40, 30, 4, t, seed + 7, { fill: '#F7C76B', width: 4 });
    ctx.restore();
    if (steam > 0) for (let i = 0; i < 4; i++) {
        const p = ((t * 0.7 + i * 0.25) % 1);
        ctx.save(); ctx.globalAlpha = (1 - p) * 0.9 * steam;
        blob(ctx, x + s * (51 + p * 30 + Math.sin(t * 3 + i) * 8), y - s * (160 + p * 110), s * (12 + p * 18), s * (10 + p * 14), t, seed + 10 + i, { fill: '#F4F1EA', width: 3 });
        ctx.restore();
    }
}
function br_gift(ctx, x, y, w, h, color, open, t, seed) {
    // x centre, y floor; open 0..1 throws the lid up and away
    box(ctx, x - w / 2, y - h, w, h, 6, t, seed, { fill: color });
    inkLine(ctx, [[x, y - h], [x, y]], t, seed + 1, { color: C.gold, width: 12, amp: 0.4 });
    if (open < 1) {
        const ly = y - h - open * 160, rot = open * 1.4;
        ctx.save(); ctx.translate(x + open * 60, ly); ctx.rotate(rot);
        box(ctx, -w / 2 - 8, -22, w + 16, 24, 6, t, seed + 2, { fill: color });
        inkLine(ctx, [[0, -22], [0, 2]], t, seed + 3, { color: C.gold, width: 12, amp: 0.4 });
        for (const s of [-1, 1]) blob(ctx, s * 16, -32, 16, 10, t, seed + 4 + s, { fill: C.gold, width: 3 });
        ctx.restore();
    }
}
function br_ring(ctx, x, y, s, open, t, seed = 15200) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    box(ctx, -34, -34, 68, 38, 8, t, seed, { fill: '#6B2D7A' });
    if (open > 0.05) {
        // ring standing in the cushion
        ctx.beginPath(); ctx.ellipse(0, -48, 16, 18, 0, 0, Math.PI * 2); ctx.lineWidth = 9; ctx.strokeStyle = INK; ctx.stroke();
        ctx.lineWidth = 5; ctx.strokeStyle = C.gold; ctx.stroke();
        shape(ctx, [[-11, -72], [11, -72], [0, -56]], t, seed + 1, { fill: '#BFE8FF', width: 3, amp: 0.3 });
        ctx.save(); ctx.globalAlpha = open;
        for (let k = 0; k < 4; k++) { const a = k * Math.PI / 2 + t * 2; inkLine(ctx, [[Math.cos(a) * 28, -76 + Math.sin(a) * 28], [Math.cos(a) * 44, -76 + Math.sin(a) * 44]], t, seed + 2 + k, { color: '#FFF3B0', width: 4, amp: 0.3 }); }
        ctx.restore();
    }
    ctx.save(); ctx.translate(-34, -34); ctx.rotate(-open * 1.9);
    box(ctx, 0, -22, 68, 22, 8, t, seed + 8, { fill: '#7E3A8F' });
    ctx.restore();
    ctx.restore();
}

// ---------- Kiinteä: the fixed-price contract, a long flat grey bar lying down ----------
// (x, y): rear end on the ground. Returns the world position of its hand when armOut > 0.
function br_kiintea(ctx, x, y, len, h, t, o = {}) {
    const { prop = 0, face = 'sleep', bob = 0, armOut = 0, tag = true, zzz = false, seed = 15300, tagScale = 0.8 } = o;
    const a = -prop * 0.2;
    const W2 = (px, py) => [x + px * Math.cos(a) - py * Math.sin(a), y - bob + px * Math.sin(a) + py * Math.cos(a)];
    ctx.save(); ctx.translate(x, y - bob); ctx.rotate(a);
    const legY = -14;
    for (const fx of [0.12, 0.32, 0.68, 0.88]) {
        const lx = fx * len, bend = prop > 0.2 && fx > 0.6 ? 10 : 0;
        inkLine(ctx, [[lx, legY], [lx + bend, 6]], t, seed + fx * 100, { width: 9 });
        blob(ctx, lx + bend + 6, 8, 12, 7, t, seed + 1 + fx * 100, { fill: INK, stroke: null });
    }
    box(ctx, 0, legY - h, len, h, Math.min(20, h * 0.3), t, seed + 2, { fill: BR_GREY });
    ctx.save(); ctx.globalAlpha = 0.25; box(ctx, 14, legY - h + 10, len - 28, h * 0.18, 5, t, seed + 3, { fill: '#fff', stroke: null }); ctx.restore();
    // face at the front (right) end
    const fx = len - Math.min(80, len * 0.2), fy = legY - h * 0.5, ex = 22;
    for (const s of [-1, 1]) {
        const cx = fx + s * ex;
        if (face === 'sleep') inkLine(ctx, [[cx - 10, fy], [cx, fy + 6], [cx + 10, fy]], t, seed + 10 + s, { width: 4.5 });
        else {
            blob(ctx, cx, fy, 6, 8, t, seed + 10 + s, { fill: INK, stroke: null });
            // heavy sleepy lids
            inkLine(ctx, [[cx - 11, fy - 4], [cx + 11, fy - 4]], t, seed + 12 + s, { width: 4.5 });
            if (face === 'sad') inkLine(ctx, [[cx - 12, fy - 16 - s * 5], [cx + 12, fy - 16 + s * 5]], t, seed + 14 + s, { width: 4 });
        }
    }
    const my = fy + Math.min(24, h * 0.3);
    if (face === 'sad') inkLine(ctx, [[fx - 10, my + 4], [fx, my - 2], [fx + 10, my + 4]], t, seed + 16, { width: 4 });
    else if (face === 'hopeful') blob(ctx, fx, my, 7, 8, t, seed + 16, { fill: '#7A2E2E', width: 3.5 });
    else inkLine(ctx, [[fx - 9, my - 2], [fx, my + 3], [fx + 9, my - 2]], t, seed + 16, { width: 4 });
    if (face === 'hopeful') br_blush(ctx, fx, my - 8, 120, t, seed + 18);
    let hand = null;
    if (armOut > 0) {
        const sx = len - 30, sy = legY - h * 0.35, hx = sx + 40 + 50 * armOut, hy = sy - 20 - 40 * armOut;
        inkLine(ctx, [[sx, sy], [hx, hy]], t, seed + 20, { width: 9 });
        blob(ctx, hx, hy, 9, 9, t, seed + 21, { fill: INK, stroke: null });
        hand = W2(hx, hy);
    }
    ctx.restore();
    if (tag) { const [tx, ty] = W2(len * 0.45, legY - h); priceTag(ctx, tx, ty - 18, 'kiinteä', t, tagScale); }
    if (zzz) {
        const [zx, zy] = W2(fx + 30, legY - h - 10);
        for (let i = 0; i < 3; i++) {
            const p = ((t * 0.6 + i / 3) % 1);
            setFont(ctx, 30 + p * 26, { weight: 800 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.globalAlpha = Math.sin(p * Math.PI); ctx.lineWidth = 6; ctx.strokeStyle = INK; ctx.strokeText('z', zx + p * 60, zy - p * 110);
            ctx.fillStyle = '#E9EEF5'; ctx.fillText('z', zx + p * 60, zy - p * 110); ctx.globalAlpha = 1;
        }
    }
    return hand;
}

// Sä below the chart axis (a negative price): the bar hangs down, its tag under it.
function br_saNeg(ctx, x, y, w, h, t, o = {}) {
    ctx.save(); ctx.translate(x, y); ctx.scale(1, -1);
    // price: null + explicit colour: drawSa treats label: null as "use the default tag"
    drawSa(ctx, 0, 0, w, h, t, { ...o, price: null, color: o.color ?? priceColor(o.price), label: null, legs: false });
    ctx.restore();
    priceTag(ctx, x + w / 2 + 80, y + h * 0.5 + 30, o.label ?? `${formatPrice(o.price)} snt`, t, o.tagScale ?? 1);
}

// ---------- B1: "Mä annoin sulle mun yöt ja mun saunavuorot" (154.45–157.81) ----------
scene({
    name: 'br_lahjat', start: 154.45, end: 157.81,
    draw(ctx, t) {
        const annoin = word('annoin', 154.6).s, yot = word('yöt', 155.9).s, sauna = word('saunavuorot', 156.7).s;
        const drift = span(t, 154.45, 157.81);
        camera(ctx, { zoom: lerp(1.0, 1.07, ease.inOut(drift)), x: lerp(30, -30, drift), y: lerp(-10, 10, drift) });
        br_sky(ctx, t);
        br_hill(ctx, t, 880);
        const mx = 720, my = 890, ms = 1.0;
        const sx = 1250, sy = 880;
        chartFloor(ctx, t, 1120, 1380, sy, { ticks: [[1150, '22:00'], [1350, '02:00']], seed: 15040 });
        // the moon: in the sky -> Mä's hands on "yöt" -> over to Sä
        const reach = t >= annoin && t < sauna;
        const armUp = [-1.3, -0.4];
        const handsMid = [mx, my - ms * 432];
        const toMa = ease.inOut(span(t, annoin + 0.1, yot));
        const toSa = ease.inOut(span(t, yot + 0.25, sauna - 0.05));
        let mp;
        const sky = [1460, 210];
        const saHold = [sx, sy - 230 - 70];
        if (toSa > 0) mp = [lerp(handsMid[0], saHold[0], toSa), lerp(handsMid[1], saHold[1], toSa) - Math.sin(toSa * Math.PI) * 120];
        else mp = [lerp(sky[0], handsMid[0], toMa), lerp(sky[1], handsMid[1], toMa) - Math.sin(toMa * Math.PI) * 140];
        const moonR = lerp(64, 50, Math.max(toMa, toSa));
        // Sä: a low night price, delighted
        const got = t >= sauna - 0.05;
        const saBob = beat.pulse(t, 4) * 8 + (got ? Math.sin(t * 6) * 4 : 0);
        drawSa(ctx, sx, sy, 150, 230, t, {
            price: 4.2, face: t >= yot + 0.6 ? 'star' : 'happy', bob: saBob, armsUp: toSa > 0.7 ? 1 : 0.3, look: -4,
            squash: t >= sauna - 0.05 ? Math.exp(-(t - sauna + 0.05) * 6) * 0.4 : 0,
        });
        if (t >= yot + 0.6) br_blush(ctx, sx, sy - saBob - 230 + 75, 150, t, 15050, 0.7);
        br_moon(ctx, mp[0], mp[1], moonR, t, 15060, { sleepy: toMa < 0.95 || toSa > 0.95 });
        // the sauna: out from behind her back on "saunavuorot", then set down next to Sä
        if (t >= sauna - 0.1) {
            const pop = ease.back(span(t, sauna - 0.1, sauna + 0.2));
            const give = ease.inOut(span(t, sauna + 0.45, sauna + 0.95));
            const hx = lerp(mx + 150, 1470, give), hy = lerp(my - 190, sy, give) - Math.sin(give * Math.PI) * 90;
            br_sauna(ctx, hx, hy, lerp(0.2, lerp(0.75, 0.95, give), pop), t, 15070, give);
        }
        // Mä
        const giving = t >= sauna - 0.1 && t < sauna + 0.6;
        const pose = giving ? { armL: [2.5, 0.4], armR: [0.25, -0.5] }
            : reach && toSa < 0.5 ? { armL: armUp, armR: armUp } : { armL: [1.0, -1.7], armR: [1.0, -1.7] };
        drawMa(ctx, mx, my, ms, t, {
            ...pose, look: 1, blush: 1, eyes: t >= yot + 0.3 && !giving ? 'closed' : 'dot',
            mouth: giving ? 'open' : 'smile', bob: beat.pulse(t, 4) * 6, tilt: 0.06 * Math.sin(t * 2.2),
        });
        // hearts drift up from Sä when the gifts arrive
        for (let i = 0; i < 6; i++) {
            const s0 = yot + 0.5 + i * 0.32; if (t < s0) continue;
            const p = span(t, s0, s0 + 1.8); ctx.save(); ctx.globalAlpha = 1 - p;
            heart(ctx, sx + (i % 2 ? 70 : -60) + Math.sin(t * 3 + i) * 20, lerp(560, 300, p), 20 + (i % 3) * 6, t, 15080 + i);
            ctx.restore();
        }
        sfx(ctx, 'PLING!', 560, 300, 90, yot, t, { color: '#F7EBC0', rot: -0.1, dur: 0.8 });
        sfx(ctx, 'SIH!', 1560, 520, 100, sauna + 0.95, t, { color: '#FFFFFF', rot: 0.12, dur: 0.8 });
    },
});

// ---------- B2: "sä annoit mulle nollat, miinukset ja huiput" (157.81–161.62) ----------
scene({
    name: 'br_paketit', start: 157.81, end: 161.62,
    draw(ctx, t) {
        const sa = word('sä', 157.8).s, nollat = word('nollat', 158.9).s, miinus = word('miinukset', 159.45).s, huiput = word('huiput', 160.7).s;
        const drift = span(t, 157.81, 161.62);
        const poke = t >= huiput ? Math.exp(-(t - huiput) * 6) : 0;
        const sh = shake(t, poke * 10, 15100);
        camera(ctx, { zoom: lerp(1.16, 1.1, drift), x: lerp(-40, 30, drift) + sh.x, y: -60 + sh.y });
        br_sky(ctx, t, { aurora: 0.8 });
        br_hill(ctx, t, 880);
        const mx = 640, my = 890, ms = 1.0, sx = 1400, sy = 880;
        chartFloor(ctx, t, 1260, 1540, sy, { ticks: [[1290, '00'], [1510, '04']], seed: 15110 });
        br_sauna(ctx, 1640, 880, 0.85, t, 15070, 1);
        // Sä follows its own gifts: 0, then below the axis, then a crowned peak
        const opens = [nollat, miinus, huiput];
        const grow = ease.back(span(t, huiput, huiput + 0.3));
        if (t >= miinus && t < huiput) {
            const dip = ease.back(span(t, miinus, miinus + 0.3));
            br_saNeg(ctx, sx, sy, 150, lerp(30, 120, dip), t, { price: -0.5, face: 'happy', tagScale: 0.85 });
        } else {
            const price = t < nollat ? 4.2 : t < huiput ? 0 : 38;
            const hgt = t < nollat ? 230 : t < huiput ? 34 : lerp(40, 420, grow);
            drawSa(ctx, sx, sy, 150, hgt, t, {
                price, face: t >= huiput + 0.4 ? 'worried' : t >= huiput ? 'smug' : 'happy', crown: t >= huiput, sweat: t >= huiput + 0.4,
                armsUp: t < nollat ? (t >= sa ? 1 - span(t, sa + 0.3, sa + 0.6) : 0.2) : 0.5, bob: beat.pulse(t, 4) * 6, look: -4,
                squash: t >= nollat && t < huiput ? Math.exp(-(t - nollat) * 6) * 0.5 : 0,
            });
        }
        // three gift boxes, tossed over by Sä, opening on the words
        const cols = ['#F0607A', '#3B7FC4', '#F2B42C'];
        for (let k = 0; k < 3; k++) {
            const land = sa + 0.25 + k * 0.18;
            if (t < sa + k * 0.18) continue;
            const fly = ease.out(span(t, sa + k * 0.18, land));
            const bx = lerp(sx - 80, 830 + k * 135, fly), by = lerp(sy - 200, 890, fly) - Math.sin(fly * Math.PI) * 140;
            const open = ease.out(span(t, opens[k], opens[k] + 0.35));
            br_gift(ctx, bx, by, 110, 90, cols[k], open, t, 15120 + k * 10);
            if (open <= 0) continue;
            const rise = ease.back(span(t, opens[k], opens[k] + 0.4));
            const wob = Math.sin((t - opens[k]) * 9) * 0.08 * Math.exp(-(t - opens[k]) * 2);
            if (k < 2) {
                ctx.save(); ctx.translate(bx, by - 90 - rise * 110); ctx.rotate(wob); ctx.scale(rise, rise);
                // a spring under the glyph
                const pts = []; for (let i = 0; i <= 10; i++) pts.push([(i % 2 ? 1 : -1) * 16, 100 - i * 9]);
                inkLine(ctx, pts, t, 15150 + k, { color: '#9AA4AE', width: 6, amp: 0.4 });
                setFont(ctx, 150, { family: FONT.display, weight: 800 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
                ctx.lineJoin = 'round'; ctx.lineWidth = 16; ctx.strokeStyle = INK;
                const g = k === 0 ? '0' : '−';
                ctx.strokeText(g, 0, -20); ctx.fillStyle = k === 0 ? C.low : '#7FD8F0'; ctx.fillText(g, 0, -20);
                ctx.restore();
            } else {
                // the peak: a price spike that shoots out and pokes Mä on the nose
                const [hx, hy] = br_maHead(mx, my, ms);
                const baseX = bx, baseY = by - 88;
                const nose = [hx + 72, hy + 12];
                const dist = Math.hypot(nose[0] - baseX, nose[1] - baseY), aim = Math.atan2(nose[1] - baseY, nose[0] - baseX);
                const up = ease.back(span(t, huiput - 0.05, huiput + 0.15));
                const tip = ease.in(span(t, huiput + 0.12, huiput + 0.3)) * (1 - 0.25 * ease.inOut(span(t, huiput + 0.6, huiput + 1.0)));
                const ang = lerp(-Math.PI / 2, aim, tip), len = lerp(260 * up, dist, tip);
                ctx.save(); ctx.translate(baseX, baseY); ctx.rotate(ang + Math.PI / 2);
                shape(ctx, [[-52, 0], [-30, -len * 0.45], [-12, -len * 0.4], [0, -len], [14, -len * 0.55], [30, -len * 0.6], [52, 0]], t, 15160, { fill: C.high, width: 5, amp: 0.6 });
                ctx.restore();
            }
        }
        // Mä: expectant -> thrilled (0) -> puzzled (−) -> poked (peak) -> plaster, still in love
        let pose;
        if (t < nollat) pose = { armL: [1.0, -1.7], armR: [1.0, -1.7], eyes: 'dot', mouth: 'smile' };
        else if (t < miinus) pose = { armL: [-1.1, -0.4], armR: [-1.1, -0.4], eyes: 'star', mouth: 'open', bob: beat.pulse(t) * 14 };
        else if (t < huiput) pose = { armL: [1.2, 0.2], armR: [0.4, -2.0], eyes: 'dot', mouth: 'wavy', tilt: 0.12 };
        else if (t < huiput + 0.55) pose = { armL: [-0.6, -0.8], armR: [-0.6, -0.8], eyes: 'wide', mouth: 'grit', lean: -0.1, shiver: 10 };
        else pose = { armL: [1.2, 0.2], armR: [0.2, -2.3], eyes: 'closed', mouth: 'smile', tilt: -0.08 };
        drawMa(ctx, mx, my, ms, t, { look: 1, blush: 1, ...pose });
        if (t >= huiput + 0.55) br_plaster(ctx, mx, my, ms, t, 0, -0.08);
        sfx(ctx, 'PLOP', 980, 560, 80, nollat, t, { color: C.low, rot: -0.1, dur: 0.55 });
        sfx(ctx, 'PLOP', 1140, 560, 80, miinus, t, { color: '#7FD8F0', rot: 0.1, dur: 0.55 });
        sfx(ctx, 'AUTS!', 420, 360, 120, huiput + 0.08, t, { color: C.high, rot: -0.15, dur: 0.7 });
        sfx(ctx, 'PLÄTS', 820, 330, 70, huiput + 0.55, t, { color: '#F2C79A', rot: 0.1, dur: 0.5 });
    },
});

// ---------- B3: "Mä en vaihda kiinteään, vaikka sä satutat" (161.62–164.64) ----------
scene({
    name: 'br_kosinta', start: 161.62, end: 164.64,
    draw(ctx, t) {
        const t0 = 161.62, vaihda = word('vaihda', 162).s, kiinteaan = word('kiinteään', 162.5).s, vaikka = word('vaikka', 163.1).s, satutat = word('satutat', 163.7).s;
        const drift = span(t, t0, 164.64);
        camera(ctx, { zoom: lerp(1.04, 1.1, ease.inOut(drift)), x: lerp(60, -50, ease.inOut(drift)) });
        br_sky(ctx, t, { aurora: 0.9 });
        br_moon(ctx, 1320, 200, 50, t, 15060);
        br_hill(ctx, t, 880);
        // Kiinteä slides in and kneels with a ring
        const inP = ease.out(span(t, t0 - 0.1, t0 + 0.4));
        const kneel = ease.back(span(t, t0 + 0.3, vaihda + 0.1)) * (1 - ease.inOut(span(t, vaikka + 0.2, vaikka + 0.7)));
        const open = ease.back(span(t, vaihda, vaihda + 0.3)) * (1 - span(t, satutat - 0.1, satutat + 0.1));
        const sad = t >= vaikka + 0.2;
        const kx = lerp(-620, 150, inP);
        const hand = br_kiintea(ctx, kx, 890, 500, 96, t, {
            prop: kneel, armOut: kneel, face: sad ? (t >= satutat + 0.5 ? 'sleep' : 'sad') : 'hopeful', zzz: t >= satutat + 0.5,
        });
        if (hand) br_ring(ctx, hand[0] + 10, hand[1] + 6, 1.1, open, t);
        // Sä waits on the right, a bit sore-looking
        const sx = 1460, sy = 880;
        chartFloor(ctx, t, 1330, 1590, sy, { ticks: [[1360, '17'], [1560, '19']], seed: 15210 });
        const hugged = t >= satutat + 0.15;
        drawSa(ctx, sx, sy, 150, 300, t, { price: 12, face: hugged ? 'happy' : t >= vaikka ? 'worried' : 'dots', bob: beat.pulse(t, 4) * 6, armsUp: hugged ? 0.8 : 0.1, look: -5 });
        if (hugged) br_blush(ctx, sx, sy - 300 + 75, 150, t, 15220, 0.7);
        // Mä: no to Kiinteä (hand up, head shake), then back to Sä
        const turn = ease.inOut(span(t, vaikka, vaikka + 0.5));
        const mx = lerp(900, 1180, ease.inOut(span(t, vaikka + 0.2, satutat + 0.3))), my = 890, ms = 1.0;
        const shakeHead = t >= kiinteaan - 0.1 && t < vaikka ? Math.sin((t - kiinteaan) * 18) * 0.16 : 0;
        const no = t >= vaihda - 0.05 && t < vaikka + 0.1;
        drawMa(ctx, mx, my, ms, t, {
            look: turn > 0.5 ? 1 : -1, tilt: shakeHead + (turn > 0.5 ? 0.06 : 0), blush: turn > 0.5 ? 1 : 0.3,
            armL: no ? [0.05, -1.4] : turn > 0.5 ? [1.2, 0.1] : [1.25, 0.15],
            armR: turn > 0.5 ? [0.15, 0.35] : [1.25, 0.15],
            eyes: turn > 0.5 ? 'closed' : 'dot', mouth: no ? 'flat' : turn > 0.5 ? 'smile' : 'o',
            bob: turn > 0.5 ? Math.abs(Math.sin((t - vaikka) * 9)) * 10 : 0,
        });
        br_plaster(ctx, mx, my, ms, t, 0, shakeHead);
        for (let i = 0; i < 5; i++) {
            const s0 = satutat + 0.2 + i * 0.22; if (t < s0) continue;
            const p = span(t, s0, s0 + 1.4); ctx.save(); ctx.globalAlpha = 1 - p;
            heart(ctx, 1320 + (i % 3) * 60 + Math.sin(t * 3 + i) * 16, lerp(520, 260, p), 18 + (i % 2) * 8, t, 15230 + i);
            ctx.restore();
        }
        sfx(ctx, 'KLING!', 640, 560, 90, vaihda + 0.1, t, { color: '#FFF3B0', rot: -0.1, dur: 0.7 });
        sfx(ctx, 'EI.', 1060, 380, 96, kiinteaan, t, { color: '#FFFFFF', rot: 0.08, dur: 0.6 });
        sfx(ctx, 'naps', 760, 640, 60, satutat - 0.05, t, { color: BR_GREY, rot: 0.1, dur: 0.5 });
    },
});

// ---------- B4: "koska keskimäärin, kulta, sä oot halvempi" (164.64–170.06) ----------
// The aurora draws Sä's price line across the sky; Kiinteä lies along it as the flat fixed line,
// and the average (keskiarvo) glows below it. Illustrative series, no numeric axis.
const BR_SERIES = [3, 2, 1, 0, -1, 0, 2, 5, 9, 6, 4, 3, 2, 1, 0, 0, 1, 3, 8, 18, 26, 14, 6, 3, 2, 1, 0, -1, -1, 0, 2, 4, 7, 12, 5, 3, 2, 1, 0, 1];
const BR_MEAN = BR_SERIES.reduce((a, b) => a + b, 0) / BR_SERIES.length;
const BR_FIXED = 9;
const BR_CH = { x0: 380, x1: 1560, top: 110, bot: 470, lo: -2, hi: 27 };
const br_cy = (v) => lerp(BR_CH.bot, BR_CH.top, (v - BR_CH.lo) / (BR_CH.hi - BR_CH.lo));
scene({
    name: 'br_keskiarvo', start: 164.64, end: 170.06,
    draw(ctx, t) {
        const t0 = 164.64, kesk = word('keskimäärin', 165.06).s, kulta = word('kulta', 165.93).s, halv = word('halvempi', 167.22).s;
        // look up at the sky chart, then tilt down to the couple, then a slow push in
        const down = ease.inOut(span(t, kulta, kulta + 1.2));
        const push = ease.inOut(span(t, halv, 170.06));
        br_sky(ctx, t, { aurora: 0.45 }); // screen space: the sky stays put while the camera tilts
        camera(ctx, { zoom: lerp(1.2, 1.0, down) * lerp(1, 1.1, push), y: lerp(330, 0, down) + lerp(0, -50, push), x: lerp(90, 0, down) + lerp(0, -40, push) });
        // the chart in the sky
        const n = BR_SERIES.length;
        const px = (i) => lerp(BR_CH.x0, BR_CH.x1, i / (n - 1));
        ctx.save(); ctx.globalAlpha = 0.5; ctx.setLineDash([6, 10]);
        inkLine(ctx, [[BR_CH.x0 - 20, br_cy(0)], [BR_CH.x1 + 20, br_cy(0)]], t, 15300, { color: '#B7C6D9', width: 3, amp: 0.4 });
        ctx.restore();
        const draw = span(t, t0 - 0.1, t0 + 1.0);
        const upTo = draw * (n - 1);
        for (let i = 0; i < n - 1 && i < upTo; i++) {
            const f = Math.min(1, upTo - i);
            const a = [px(i), br_cy(BR_SERIES[i])], b = [lerp(px(i), px(i + 1), f), lerp(br_cy(BR_SERIES[i]), br_cy(BR_SERIES[i + 1]), f)];
            glowLine(ctx, [a, b], { color: priceColor((BR_SERIES[i] + BR_SERIES[i + 1]) / 2), width: 7, glow: 22 });
        }
        // Kiinteä = the flat fixed line, asleep across the sky
        const fixedIn = ease.out(span(t, t0 + 0.1, t0 + 0.6));
        const fy = br_cy(BR_FIXED);
        ctx.save(); ctx.globalAlpha = fixedIn;
        br_kiintea(ctx, BR_CH.x0 - 30, fy + 28, (BR_CH.x1 - BR_CH.x0 + 60) * fixedIn, 30, t, { face: 'sleep', zzz: t > t0 + 0.8, tagScale: 0.7, seed: 15310 });
        ctx.restore();
        // the average: a glowing dashed line, BELOW the fixed line
        const avIn = ease.out(span(t, kesk, kesk + 0.7));
        if (avIn > 0) {
            const ay = br_cy(BR_MEAN), pulse = beat.pulse(t, 3);
            ctx.save(); ctx.setLineDash([28, 18]); ctx.lineDashOffset = -t * 40;
            glowLine(ctx, [[BR_CH.x0, ay], [lerp(BR_CH.x0, BR_CH.x1, avIn), ay]], { color: P.aurora, width: 9 + pulse * 3, glow: 30 + pulse * 20 });
            ctx.restore();
            ctx.save(); ctx.globalAlpha = clamp(avIn * 2);
            setFont(ctx, 40, { family: FONT.sans, weight: 900 }); ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
            ctx.lineJoin = 'round'; ctx.lineWidth = 8; ctx.strokeStyle = '#14213A'; ctx.strokeText('keskiarvo', BR_CH.x0 - 24, ay);
            ctx.fillStyle = P.aurora; ctx.fillText('keskiarvo', BR_CH.x0 - 24, ay);
            ctx.restore();
            // a little arrow between the two lines: the average sits lower
            if (t > kesk + 0.5) {
                const ax = 1440, bounce = Math.sin((t - kesk) * 6) * 6;
                inkLine(ctx, [[ax, fy + 30 + bounce], [ax, ay - 16 + bounce]], t, 15320, { color: '#FFF3B0', width: 6 });
                shape(ctx, [[ax - 16, ay - 26 + bounce], [ax + 16, ay - 26 + bounce], [ax, ay - 6 + bounce]], t, 15321, { fill: '#FFF3B0', width: 4, amp: 0.4 });
            }
        }
        // the hill and the couple rise into view as the camera tilts down
        ctx.save(); ctx.translate(0, (1 - down) * 420);
        br_hill(ctx, t, 900);
        // Mä and Sä hug on the hill
        const sx = 1060, sy = 900, mx = 880, my = 905, ms = 0.95;
        const hug = ease.inOut(span(t, kulta - 0.2, kulta + 0.5));
        chartFloor(ctx, t, 990, 1150, sy, { seed: 15330 });
        const sway = Math.sin((t - t0) * 2.4) * 0.04;
        ctx.save(); ctx.translate(sx, sy); ctx.rotate(-sway * hug); ctx.translate(-sx, -sy);
        drawSa(ctx, sx - hug * 20, sy, 130, 250, t, { price: 3.0, face: t >= halv ? 'star' : 'happy', armsUp: lerp(0.2, 0.75, hug), look: -5, bob: beat.pulse(t, 4) * 4, tagScale: 0.85 });
        if (hug > 0.5) br_blush(ctx, sx - hug * 20, sy - 250 + 75, 130, t, 15340, 0.8);
        ctx.restore();
        ctx.save(); ctx.translate(mx, my); ctx.rotate(sway * hug); ctx.translate(-mx, -my);
        drawMa(ctx, mx + hug * 30, my, ms, t, {
            look: 1, blush: 1, tilt: lerp(0, 0.16, hug), eyes: hug > 0.5 ? 'closed' : 'dot', mouth: 'smile',
            armL: hug > 0.3 ? [2.4, 0.6] : [1.2, 0.2], armR: hug > 0.3 ? [0.1, 0.5] : [1.2, 0.2],
        });
        br_plaster(ctx, mx + hug * 30, my, ms, t, 0, lerp(0, 0.16, hug));
        ctx.restore();
        ctx.restore();
        for (let i = 0; i < 9; i++) {
            const s0 = kulta + 0.3 + i * 0.4; if (t < s0) continue;
            const p = span(t, s0, s0 + 2.2); ctx.save(); ctx.globalAlpha = (1 - p) * 0.95;
            heart(ctx, 970 + Math.sin(i * 2.1) * 120 + Math.sin(t * 2 + i) * 18, lerp(560, 220, p), 18 + (i % 3) * 7, t, 15350 + i);
            ctx.restore();
        }
        flash(ctx, span(t, 169.85, 170.06) * 0.9);
    },
});
