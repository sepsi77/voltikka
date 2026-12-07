// Chorus 1b 51.10–69.70 s (section A). One shot per line:
//   c1_varaaja  the hot-water tank heats up while Sä sinks to 0,1 snt ("BLUB").
//   c1_robotti  Mä asleep; a little house robot flips switches as the quarter prices change colour.
//   c1_miinus   Sä dives below the chart axis (−0,5 snt); coins fly out of the ground into Mä's sock.
//   c1_siirto   SIIRTO (a pylon in a tie) and VERO (a stamp man) take the coins back.
//   c1_lava     the chorus stage: four quarter bars and Mä dance, big finish on the 68.17 downbeat.
// Night quarters are the real prices of 2.11.2026 (SONG.quarterDay), as in the proof scenes.

const c1_Q = SONG.quarterDay.prices;
const c1_punch = (t, times, k = 6) => times.reduce((a, s) => a + (t >= s ? Math.exp(-(t - s) * k) : 0), 0);
function c1_look(ctx, z, px, py, sh = { x: 0, y: 0 }, rot = 0) {
    ctx.translate(W / 2 + sh.x, H / 2 + sh.y); ctx.rotate(rot); ctx.scale(z, z); ctx.translate(-px, -py);
}
const c1_qTime = (i) => `${String(Math.floor(i / 4)).padStart(2, '0')}:${String((i % 4) * 15).padStart(2, '0')}`;

// meter: 3,0 at 51.1 (proof) -> 0,1 when Sä hits bottom -> −0,5 below the axis -> about 6 on the stage
meterKey(53.6, 0.1); meterKey(58.7, 0.1); meterKey(59.5, -0.5); meterKey(64.4, -0.5); meterKey(65.6, 5.7); meterKey(69.6, 5.7);

// ---------- props ----------
function c1_tank(ctx, t, x, y, heat, seed) {
    const jig = heat * beat.pulse(t, 8);
    const shiv = heat < 0.25 ? (hash(boilFrame(t) * 7 + 3) - 0.5) * 8 : 0;
    ctx.save(); ctx.translate(x + shiv, y); ctx.scale(1 + jig * 0.05, 1 - jig * 0.04);
    if (heat > 0.05) { ctx.save(); ctx.globalAlpha = heat * 0.45; blob(ctx, 0, -300, 280, 340, t, seed, { fill: '#FFB36B', stroke: null }); ctx.restore(); }
    inkLine(ctx, [[60, -560], [60, -630], [130, -630]], t, seed + 1, { width: 26 });
    inkLine(ctx, [[60, -560], [60, -630], [130, -630]], t, seed + 1, { color: '#C77C3E', width: 14, amp: 0 });
    for (const s of [-1, 1]) inkLine(ctx, [[s * 90, -10], [s * 100, 10]], t, seed + 2 + s, { width: 14 });
    const body = heat > 0.5 ? '#F7E1CF' : '#EEF0F2';
    box(ctx, -150, -580, 300, 580, 120, t, seed + 4, { fill: body });
    for (const yy of [-470, -110]) inkLine(ctx, [[-148, yy], [148, yy]], t, seed + 5 + yy, { color: '#B9BEC6', width: 6, amp: 0.8 });
    // thermometer on the front
    box(ctx, -118, -440, 40, 300, 20, t, seed + 6, { fill: '#FFFFFF', width: 4 });
    const lv = 30 + heat * 250;
    box(ctx, -108, -120 - lv, 20, lv, 10, t, seed + 7, { fill: heat > 0.3 ? C.high : '#6FA8DC', stroke: null });
    blob(ctx, -98, -120, 30, 30, t, seed + 8, { fill: heat > 0.3 ? C.high : '#6FA8DC', width: 4 });
    // face: chilly -> blissfully hot
    const fx = 30, fy = -340;
    for (const s of [-1, 1]) {
        if (heat > 0.5) inkLine(ctx, [[fx + s * 44 - 13, fy + 4], [fx + s * 44, fy - 9], [fx + s * 44 + 13, fy + 4]], t, seed + 10 + s, { width: 6 });
        else blob(ctx, fx + s * 44, fy, 9, 12, t, seed + 10 + s, { fill: INK, stroke: null });
        if (heat > 0.3) { ctx.globalAlpha = heat * 0.7; blob(ctx, fx + s * 70, fy + 40, 18, 11, t, seed + 13 + s, { fill: C.cheek, stroke: null }); ctx.globalAlpha = 1; }
    }
    if (heat > 0.5) box(ctx, fx - 28, fy + 36, 56, 34, 16, t, seed + 16, { fill: '#7A2E2E', width: 4 });
    else inkLine(ctx, [[fx - 22, fy + 52], [fx - 8, fy + 46], [fx + 6, fy + 52], [fx + 20, fy + 46]], t, seed + 16, { width: 5 });
    ctx.restore();
}
function c1_coin(ctx, x, y, r, t, seed, spin = 0) {
    const sx = Math.max(0.15, Math.abs(Math.cos(spin)));
    ctx.save(); ctx.translate(x, y); ctx.scale(sx, 1);
    blob(ctx, 0, 0, r, r, t, seed, { fill: C.gold, width: 4, amp: 0.4 });
    blob(ctx, 0, 0, r * 0.62, r * 0.62, t, seed + 1, { fill: null, stroke: '#C98A1C', width: 3, amp: 0.3 });
    ctx.restore();
}
// The money sock: a wool sock standing up, bulging with coins (fill 0..1).
function c1_moneySock(ctx, t, x, y, fill, seed) {
    const k = 1 + fill * 0.55;
    ctx.save(); ctx.translate(x, y);
    blob(ctx, 34 * k, -34, 70 * k, 40, t, seed, { fill: C.sock });
    box(ctx, -52 * k, -250, 104 * k, 230, 40, t, seed + 1, { fill: C.sock });
    blob(ctx, 0, -40, 60 * k, 46, t, seed + 2, { fill: C.sock, stroke: null });
    for (const yy of [-215, -185]) inkLine(ctx, [[-48 * k, yy], [48 * k, yy]], t, seed + 3 + yy, { color: C.sockRed, width: 10, amp: 0.6 });
    for (let j = -1; j <= 1; j++) starShape(ctx, j * 26 * k, -120, 10, t, seed + 6 + j, C.sockGreen);
    blob(ctx, 0, -250, 52 * k, 14, t, seed + 9, { fill: '#5A4636', width: 4 });
    for (let j = 0; j < Math.round(fill * 5); j++) c1_coin(ctx, (j - 2) * 18 * k, -258 - (j % 2) * 10, 14, t, seed + 20 + j);
    ctx.restore();
}
function c1_tagBelow(ctx, x, y, text, t) { // a price tag whose pointer points up (for a bar below the axis)
    ctx.save(); ctx.translate(x, y);
    setFont(ctx, 30, { family: FONT.sans, weight: 900 });
    const tw = ctx.measureText(text).width + 30;
    shape(ctx, [[-tw / 2, 50], [tw / 2, 50], [tw / 2, 8], [10, 8], [0, -4], [-10, 8], [-tw / 2, 8]], t, 5085, { fill: '#FFFFFF', width: 4, amp: 0.8 });
    ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText(text, 0, 29);
    ctx.restore();
}
// The smart-home helper: a generic little house on wheels with one glowing eye. No logo.
function c1_robot(ctx, t, x, y, { look = 0, armTo = null, bob = 0, s = 1.3 } = {}, seed = 5300) {
    ctx.save(); ctx.translate(x, y - bob); ctx.scale(s, s);
    for (const s of [-1, 1]) blob(ctx, s * 50, -6, 22, 22, t, seed + s, { fill: '#4A5568' });
    box(ctx, 64, -230, 26, 56, 4, t, seed + 2, { fill: '#B5655A' });
    shape(ctx, [[-90, -20], [90, -20], [90, -150], [0, -235], [-90, -150]], t, seed + 3, { fill: '#E8EEF4' });
    shape(ctx, [[-108, -140], [0, -242], [108, -140], [92, -128], [0, -214], [-92, -128]], t, seed + 4, { fill: '#5B8FD0', width: 4 });
    box(ctx, -26, -76, 52, 56, 6, t, seed + 5, { fill: '#C9D3DE', width: 4 });
    // the eye
    ctx.save(); ctx.globalAlpha = 0.5 + 0.2 * Math.sin(t * 9); blob(ctx, 0, -126, 46, 46, t, seed + 6, { fill: '#7FE3F0', stroke: null }); ctx.restore();
    blob(ctx, 0, -126, 30, 30, t, seed + 7, { fill: '#DFFBFF', width: 4 });
    blob(ctx, look * 12, -126, 13, 13, t, seed + 8, { fill: '#1597A8', stroke: null });
    ctx.restore();
    if (armTo) {
        const sx = x - 88 * s, sy = y - bob - 90 * s;
        inkLine(ctx, [[sx, sy], [(sx + armTo[0]) / 2, (sy + armTo[1]) / 2 + 20], armTo], t, seed + 9, { width: 10 });
        blob(ctx, armTo[0], armTo[1], 10, 10, t, seed + 10, { fill: '#5B8FD0', width: 3 });
    } else inkLine(ctx, [[x - 88 * s, y - bob - 90 * s], [x - 124 * s, y - bob - 50 * s]], t, seed + 9, { width: 10 });
    inkLine(ctx, [[x + 88 * s, y - bob - 90 * s], [x + 122 * s, y - bob - 54 * s]], t, seed + 11, { width: 10 });
}
function c1_pylon(ctx, t, x, y, { grab = 0, s = 1 } = {}, seed = 5600) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    const steel = '#8C96A0';
    const L = [[-80, 0], [-22, -400]], R = [[80, 0], [22, -400]];
    for (const leg of [L, R]) { inkLine(ctx, leg, t, seed + leg[0][0], { width: 16 }); inkLine(ctx, leg, t, seed + leg[0][0], { color: steel, width: 8, amp: 0 }); }
    for (let k = 0; k < 4; k++) {
        const y0 = -k * 95, y1 = -(k + 1) * 95, w0 = 80 - k * 14.5, w1 = 80 - (k + 1) * 14.5;
        inkLine(ctx, [[-w0, y0], [w1, y1]], t, seed + 10 + k, { color: '#5E6670', width: 5 });
        inkLine(ctx, [[w0, y0], [-w1, y1]], t, seed + 20 + k, { color: '#5E6670', width: 5 });
    }
    inkLine(ctx, [[-130, -360], [130, -360]], t, seed + 30, { width: 16 }); inkLine(ctx, [[-130, -360], [130, -360]], t, seed + 30, { color: steel, width: 8, amp: 0 });
    for (const s2 of [-1, 1]) { inkLine(ctx, [[s2 * 118, -360], [s2 * 118, -320]], t, seed + 31 + s2, { width: 5 }); blob(ctx, s2 * 118, -316, 9, 9, t, seed + 33 + s2, { fill: '#C9D3DE', width: 3 }); }
    // face, tie, badge
    for (const s2 of [-1, 1]) { blob(ctx, s2 * 34, -306, 13, 15, t, seed + 40 + s2, { fill: '#fff', width: 3 }); blob(ctx, s2 * 34 - 4, -304, 5, 6, t, seed + 42 + s2, { fill: INK, stroke: null }); inkLine(ctx, [[s2 * 50, -330], [s2 * 22, -324]], t, seed + 44 + s2, { width: 4 }); }
    inkLine(ctx, [[-30, -226], [-18, -230], [-6, -226]], t, seed + 46, { width: 4 });
    shape(ctx, [[-10, -352], [10, -352], [6, -336], [16, -260], [0, -240], [-16, -260], [-6, -336]], t, seed + 47, { fill: C.high, width: 4, amp: 0.6 });
    box(ctx, -58, -210, 116, 40, 6, t, seed + 48, { fill: '#FFFFFF', width: 4 });
    setFont(ctx, 26, { family: FONT.sans, weight: 900 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('SIIRTO', 0, -189);
    // grabbing arm toward the left
    const a = lerp(2.2, 3.0, grab);
    inkLine(ctx, [[-40, -240], [-40 + Math.cos(a) * 80, -240 + Math.sin(a) * 80], [-40 + Math.cos(a) * 80 - 50 * grab - 10, -240 + Math.sin(a) * 80 - 30 + 20 * (1 - grab)]], t, seed + 50, { width: 8 });
    ctx.restore();
}
function c1_taxman(ctx, t, x, y, { stamp = 0, s = 1 } = {}, seed = 5700) {
    ctx.save(); ctx.translate(x, y); ctx.scale(s, s);
    for (const s2 of [-1, 1]) { inkLine(ctx, [[s2 * 22, -120], [s2 * 24, -8]], t, seed + s2, { width: 30 + LINE * 2 }); inkLine(ctx, [[s2 * 22, -120], [s2 * 24, -8]], t, seed + s2, { color: '#4E5560', width: 30, amp: 0 }); blob(ctx, s2 * 30, -2, 26, 12, t, seed + 2 + s2, { fill: INK, stroke: null }); }
    box(ctx, -60, -290, 120, 180, 30, t, seed + 4, { fill: '#7C8794' });
    shape(ctx, [[-16, -290], [16, -290], [0, -230]], t, seed + 5, { fill: '#FFFFFF', width: 3, amp: 0.5 });
    inkLine(ctx, [[0, -282], [0, -236]], t, seed + 6, { color: '#3B4A6B', width: 7, amp: 0.4 });
    box(ctx, -50, -215, 100, 38, 6, t, seed + 7, { fill: '#FFFFFF', width: 4 });
    setFont(ctx, 26, { family: FONT.sans, weight: 900 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('VERO', 0, -195);
    // head: bald, square glasses, moustache
    blob(ctx, 0, -350, 56, 58, t, seed + 8, { fill: '#E9C3A0' });
    for (const s2 of [-1, 1]) { box(ctx, s2 * 22 - 15, -366, 30, 22, 4, t, seed + 9 + s2, { fill: '#F4F6F8', width: 3.5 }); blob(ctx, s2 * 22, -355, 4, 5, t, seed + 11 + s2, { fill: INK, stroke: null }); }
    shape(ctx, [[-24, -322], [24, -322], [14, -310], [-14, -310]], t, seed + 13, { fill: '#6B4E3A', width: 3, amp: 0.5 });
    inkLine(ctx, [[-10, -300], [10, -300]], t, seed + 14, { width: 3.5 });
    // the big stamp in the right hand
    const up = 1 - stamp;
    const hx = 88, hy = -250 - up * 70;
    inkLine(ctx, [[52, -270], [hx, hy]], t, seed + 15, { width: 22 + LINE * 2 }); inkLine(ctx, [[52, -270], [hx, hy]], t, seed + 15, { color: '#7C8794', width: 22, amp: 0 });
    box(ctx, hx - 12, hy - 54, 24, 54, 8, t, seed + 16, { fill: '#8A5A32' });
    box(ctx, hx - 34, hy, 68, 26, 6, t, seed + 17, { fill: '#C8302F' });
    // left hand open to take coins
    inkLine(ctx, [[-52, -270], [-100, -230], [-120, -260]], t, seed + 18, { width: 22 + LINE * 2 }); inkLine(ctx, [[-52, -270], [-100, -230], [-120, -260]], t, seed + 18, { color: '#7C8794', width: 22, amp: 0 });
    blob(ctx, -122, -266, 14, 14, t, seed + 19, { fill: '#E9C3A0' });
    ctx.restore();
}

// ---------- C1: "Varaaja kuumaksi, kun hinta painuu nollaan" (51.10–54.62) ----------
scene({
    name: 'c1_varaaja', start: 51.10, end: 54.62,
    draw(ctx, t) {
        const kuumaksi = word('kuumaksi', 51.7).s, painuu = word('painuu', 53.0).s, nollaan = word('nollaan', 53.6).s;
        const z = lerp(1.0, 1.1, ease.inOut(span(t, 51.1, 54.62))) * (1 + 0.04 * c1_punch(t, [52.22, nollaan, 54.01]));
        ctx.drawImage(wash('c1-utility', '#EFDCC0', ['#F3CFA0', '#E8D2B2', '#F6E2C6', '#E9C49A']), 0, 0);
        ctx.save();
        c1_look(ctx, z, lerp(900, 960, span(t, 51.1, 54.6)), lerp(540, 520, span(t, 51.1, 54.6)));
        for (let x = 60; x < W; x += 120) inkLine(ctx, [[x, 0], [x, 860]], t, 5000 + x, { color: '#E6CFAE', width: 10, amp: 0.6 });
        floorBand(ctx, t, 860, '#A8835A', '#8A6A46', 5020);
        // Sä sinks towards zero on its chart floor
        const price = lerp(3.0, 0.1, ease.inOut(span(t, painuu - 0.05, nollaan + 0.05)));
        chartFloor(ctx, t, 300, 650, 880, { values: c1_Q.slice(10, 16), barW: 46, gap: 14, skip: [2, 3], ticks: [[300, '02:30'], [650, '04:00']], seed: 5030 });
        const landed = t >= nollaan + 0.05;
        drawSa(ctx, 470, 880, 140, 50 + price * 45, t, {
            price, face: landed ? 'star' : price < 1.5 ? 'happy' : 'dots', squash: landed ? Math.exp(-(t - nollaan - 0.05) * 8) * 0.8 + beat.pulse(t) * 0.2 : beat.pulse(t) * 0.15,
            armsUp: landed ? 1 : 0.3, bob: beat.pulse(t) * 8,
        });
        // a power cable from the chart to the tank, sparks run faster as the price falls
        const cab = [[650, 860], [760, 860], [800, 760], [840, 600]];
        inkLine(ctx, cab, t, 5040, { width: 14 }); inkLine(ctx, cab, t, 5040, { color: '#3B4A6B', width: 6, amp: 0 });
        const flow = 1 - price / 3;
        for (let i = 0; i < 6; i++) {
            const u = ((t * (0.6 + flow * 2.4) + i / 6) % 1) * 3, s = Math.floor(u), f = u - s;
            const x = lerp(cab[s][0], cab[s + 1][0], f), y = lerp(cab[s][1], cab[s + 1][1], f);
            ctx.globalAlpha = 0.3 + flow * 0.7; starShape(ctx, x, y, 9 + flow * 6, t, 5041 + i, C.gold); ctx.globalAlpha = 1;
        }
        // the tank heats up
        const heat = ease.inOut(span(t, kuumaksi, nollaan + 0.3));
        c1_tank(ctx, t, 1000, 860, heat, 5050);
        // steam puffs on the beats
        for (const b of BEATS.filter((b) => b >= kuumaksi && b <= t)) {
            const p = (t - b) / 1.0; if (p >= 1) continue;
            ctx.globalAlpha = (1 - p) * heat; blob(ctx, 1150 + p * 50, 225 - p * 180, 26 + p * 50, 22 + p * 40, t, 5080 + Math.round(b * 10) % 17, { fill: '#FFFFFF', width: 3 }); ctx.globalAlpha = 1;
        }
        // Mä warms her hands, then cheers when it hits zero
        drawMa(ctx, 1460, 960, 1.05, t, landed ? {
            eyes: 'closed', mouth: 'open', blush: 1, bob: beat.pulse(t) * 18, armL: [-0.9, -0.6], armR: [-0.9, -0.6],
        } : {
            eyes: heat > 0.3 ? 'closed' : 'dot', mouth: 'smile', blush: 0.4 + heat * 0.6, look: -1, armL: [0.1, 0.5 + Math.sin(t * 10) * 0.1], armR: [1.2, 0.3], tilt: -0.05,
        });
        ctx.restore();
        DOWNBEATS.filter((d) => d >= 52 && d < 54.6).forEach((d, i) => sfx(ctx, 'BLUB', i % 2 ? 1290 : 1210, i % 2 ? 330 : 240, 96, d, t, { color: '#BFE3FF', rot: i % 2 ? 0.12 : -0.1, dur: 0.6 }));
        sfx(ctx, 'BLUB!', 1260, 420, 80, 53.13, t, { color: '#BFE3FF', rot: 0.08, dur: 0.5 });
        sfx(ctx, 'NOLLA!', 470, 560, 110, nollaan + 0.05, t, { color: C.low, rot: -0.12 });
    },
});

// ---------- C2: "Home Assistant valvoo, kun mä nukahdan" (54.62–58.16) ----------
const c1_STEPS = (() => { const o = []; for (const b of BEATS) { if (b < 54.8 || b > 58.2) continue; o.push(b); const nb = BEATS[BEATS.indexOf(b) + 1]; if (nb) o.push((b + nb) / 2); } return o.filter((x) => x < 58.16); })();
scene({
    name: 'c1_robotti', start: 54.62, end: 58.16,
    draw(ctx, t) {
        const valvoo = word('valvoo', 55.7).s, nukahdan = word('nukahdan', 56.6).s;
        let n = 0; while (n < c1_STEPS.length && c1_STEPS[n] <= t) n++;
        const idx = Math.min(15, n);
        const onA = (i) => c1_Q[i] <= 5, onB = (i) => c1_Q[i] <= 3.5;
        // when did each switch last change?
        let lastA = -9, lastB = -9;
        for (let k = 1; k <= idx; k++) { if (onA(k) !== onA(k - 1)) lastA = c1_STEPS[k - 1]; if (onB(k) !== onB(k - 1)) lastB = c1_STEPS[k - 1]; }
        const wide = ease.inOut(span(t, 55.7, 56.4)), toBed = ease.inOut(span(t, nukahdan, nukahdan + 1.2));
        const z = lerp(lerp(1.18, 1.0, wide), 1.14, toBed);
        const px = lerp(lerp(640, 960, wide), 1180, toBed), py = lerp(lerp(560, 560, wide), 580, toBed);
        ctx.drawImage(wash('c1-bedroom', '#202B4E', ['#2A3866', '#33306A', '#1B2A50', '#3B4A80']), 0, 0);
        ctx.save();
        c1_look(ctx, z, px, py);
        floorBand(ctx, t, 880, '#3B3F5E', '#2A2D47', 5200);
        nightWindow(ctx, t, 1260, 120, 300, 240, 5205, { snow: 6 });
        // wall display: the quarter prices, one step per half beat
        const dx = 300, dy = 130, dw = 600, dh = 300;
        box(ctx, dx - 14, dy - 14, dw + 28, dh + 28, 16, t, 5210, { fill: '#3B4152' });
        box(ctx, dx, dy, dw, dh, 6, t, 5211, { fill: '#0E1A31', width: 3 });
        for (let k = 0; k < 4; k++) {
            const i = Math.min(15, idx + k), v = c1_Q[i], bx = dx + 40 + k * 140, hgt = 40 + v * 26;
            if (k === 0) { ctx.globalAlpha = 0.3; box(ctx, bx - 16, dy + 14, 132, dh - 28, 10, t, 5212, { fill: '#FFFFFF', stroke: null }); ctx.globalAlpha = 1; }
            box(ctx, bx, dy + dh - 50 - hgt, 100, hgt, 6, t, 5213 + k, { fill: priceColor(v), width: 3, amp: 0.6 });
            setFont(ctx, 24, { family: FONT.mono, weight: 700 }); ctx.fillStyle = '#C9D3E3'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.fillText(c1_qTime(i), bx + 50, dy + dh - 26);
        }
        // switch panel
        const sw = [[220, 560, onA(idx), lastA], [220, 700, onB(idx), lastB]];
        box(ctx, 160, 500, 130, 290, 12, t, 5220, { fill: '#E9DCC4' });
        sw.forEach(([x, y, on, last], k) => {
            const flip = Math.exp(-(t - last) * 10);
            box(ctx, x - 26, y - 44, 52, 88, 10, t, 5221 + k, { fill: '#FBF6EC', width: 4 });
            const ly = on ? -26 : 26;
            box(ctx, x - 14, y + ly - 14 - flip * 6, 28, 28, 8, t, 5223 + k, { fill: '#5A6270', width: 3 });
            blob(ctx, x + 46, y, 11, 11, t, 5225 + k, { fill: on ? C.low : '#6B2A2A', width: 3 });
            if (on) { ctx.globalAlpha = 0.4; blob(ctx, x + 46, y, 22, 22, t, 5227 + k, { fill: C.low, stroke: null }); ctx.globalAlpha = 1; }
            // tiny device icons: a tank, a sock
            if (k === 0) box(ctx, x - 70 - 12, y - 22, 24, 44, 10, t, 5229, { fill: '#EEF0F2', width: 3 });
            else blob(ctx, x - 72, y, 14, 18, t, 5230, { fill: C.sock, width: 3 });
        });
        // the robot reaches for whichever switch changed last
        const lastAny = Math.max(lastA, lastB), reach = Math.exp(-(t - lastAny) * 4);
        const target = lastA > lastB ? sw[0] : sw[1];
        const armTo = reach > 0.15 ? [lerp(440, target[0] + 10, reach), lerp(740, target[1] + (target[2] ? -26 : 26), reach)] : null;
        c1_robot(ctx, t, 600, 880, { look: Math.sin(t * 2.2), armTo, bob: beat.pulse(t, 9) * 10 });
        // Mä asleep in bed
        box(ctx, 940, 440, 50, 440, 14, t, 5240, { fill: '#8A5A32' });
        box(ctx, 960, 640, 740, 200, 14, t, 5241, { fill: '#9A6440' });
        box(ctx, 980, 600, 700, 60, 20, t, 5242, { fill: '#F5F1E6' });
        blob(ctx, 1070, 590, 80, 36, t, 5243, { fill: '#FFFFFF' });
        ctx.save(); ctx.translate(1380, 600); ctx.rotate(-Math.PI / 2);
        drawMa(ctx, 0, 0, 0.95, t, { eyes: 'closed', mouth: t >= nukahdan ? 'o' : 'smile', blush: 0.8, armL: [1.45, 0], armR: [1.45, 0], bob: 0 });
        ctx.restore();
        const breathe = Math.sin(t * 3) * 6;
        box(ctx, 1150, 540 - breathe, 540, 120 + breathe, 40, t, 5244, { fill: C.sweater });
        for (let k = 0; k < 4; k++) starShape(ctx, 1230 + k * 120, 600 - breathe / 2, 14, t, 5245 + k, '#F5F1E6');
        // Zzz
        for (let i = 0; i < 3; i++) {
            const zp = ((t - 54.6) * 0.7 + i / 3) % 1;
            setFont(ctx, 40 + zp * 40, { family: FONT.display, weight: 800 }); ctx.globalAlpha = Math.sin(zp * Math.PI); ctx.fillStyle = '#C9D3E3'; ctx.textAlign = 'center';
            ctx.lineWidth = 6; ctx.strokeStyle = INK; ctx.strokeText('Z', 1040 + zp * 120, 470 - zp * 230); ctx.fillText('Z', 1040 + zp * 120, 470 - zp * 230); ctx.globalAlpha = 1;
        }
        ctx.restore();
        for (const last of [lastA, lastB]) if (last > 54) sfx(ctx, 'KLIK!', 420, 520, 90, last, t, { color: C.gold, rot: -0.12, dur: 0.5 });
        sfx(ctx, 'PIIP', 740, 600, 70, valvoo, t, { color: '#7FE3F0', rot: 0.1, dur: 0.6 });
    },
});

// ---------- C3: "Kun hinta menee miinukselle, mulle maksetaan" (58.16–62.44) ----------
const c1_AX = 560;
const c1_COINS = (() => { const o = []; for (const b of BEATS) { if (b < 60.1 || b > 62.3) continue; o.push(b); const nb = BEATS[BEATS.indexOf(b) + 1]; if (nb && (b + nb) / 2 < 62.3) o.push((b + nb) / 2); } return o; })();
function c1_minusSet(ctx, t, seed) {
    ctx.drawImage(wash('c1-chart-day', '#F6EBD6', ['#F3E0BC', '#F8F0DF', '#EAD8B6', '#F5E4C4']), 0, 0);
    for (const y of [c1_AX - 160, c1_AX - 320]) { ctx.save(); ctx.setLineDash([12, 14]); inkLine(ctx, [[-200, y], [W + 200, y]], t, seed + y, { color: '#D8CBB4', width: 3, amp: 0.5 }); ctx.restore(); }
    box(ctx, -300, c1_AX, W + 600, 700, 0, t, seed + 1, { fill: '#4B3F63' });
    const r = rng(seed + 2);
    for (let i = 0; i < 40; i++) { const x = -200 + r() * 2300, y = c1_AX + 40 + r() * 460; blob(ctx, x, y, 6 + r() * 10, 4 + r() * 6, t, seed + 10 + i, { fill: i % 4 ? '#5E5078' : C.gold, stroke: null, amp: 0.5 }); }
    chartFloor(ctx, t, 120, 1780, c1_AX, { seed: seed + 60 });
    setFont(ctx, 34, { family: FONT.sans, weight: 900 }); ctx.fillStyle = INK; ctx.textAlign = 'right'; ctx.textBaseline = 'middle'; ctx.fillText('0', 96, c1_AX);
    setFont(ctx, 26, { family: FONT.mono, weight: 700 }); ctx.fillStyle = '#E9DCC4'; ctx.textAlign = 'center';
    for (const [x, l] of [[360, '13:00'], [560, '13:15'], [760, '13:30']]) { inkLine(ctx, [[x, c1_AX], [x, c1_AX + 14]], t, seed + 70 + x, { width: 4 }); ctx.fillText(l, x, c1_AX + 40); }
}
function c1_saBelow(ctx, t, x, h, o = {}) { // Sä upside down under the axis, legs kicking in the air
    ctx.save(); ctx.translate(x, c1_AX); ctx.rotate(Math.PI);
    drawSa(ctx, 0, 0, 160, h, t, { price: -0.5, label: '', ...o });
    ctx.restore();
    c1_tagBelow(ctx, x, c1_AX + h + 12, '−0,5 snt', t);
}
scene({
    name: 'c1_miinus', start: 58.16, end: 62.44,
    draw(ctx, t) {
        const menee = word('menee', 58.9).s, miinus = word('miinukselle', 59.2).s, mulle = word('mulle', 60.2).s;
        const wide = ease.inOut(span(t, 59.85, 60.4));
        const z = lerp(1.35, 1.12, wide) * lerp(1, 1.05, span(t, 60.4, 62.44)) * (1 + 0.04 * c1_punch(t, [miinus, 61.09]));
        const sh = shake(t, t >= miinus ? 12 * Math.exp(-(t - miinus) * 6) : 0, 5401);
        c1_minusSet(ctx, t, 5400);
        ctx.save();
        c1_look(ctx, z, lerp(620, 940, wide), lerp(lerp(450, 600, span(t, miinus, miinus + 0.4)), 565, wide), sh);
        c1_minusSet(ctx, t, 5400);
        const sx = 560;
        if (t < miinus) {
            // small green bar on the axis; hops up on "menee", flips in the air
            const jp = span(t, menee, miinus);
            const hop = Math.sin(jp * Math.PI) * 200;
            const rot = ease.in(jp) * Math.PI;
            ctx.save(); ctx.translate(sx, c1_AX - hop - (jp > 0 ? 35 : 0)); ctx.rotate(rot); ctx.translate(0, jp > 0 ? 35 : 0);
            drawSa(ctx, 0, 0, 150, 80, t, { price: 0.1, label: '', face: jp > 0 ? 'star' : 'happy', squash: jp > 0 ? 0 : beat.pulse(t) * 0.4, armsUp: jp > 0 ? 1 : 0.4 });
            ctx.restore();
            if (jp < 0.5) priceTag(ctx, sx, c1_AX - hop - 102, '0,1 snt', t);
        } else {
            const dive = ease.back(span(t, miinus, miinus + 0.35));
            c1_saBelow(ctx, t, sx, lerp(30, 230, dive), { face: 'happy', armsUp: beat.index(t) % 2 ? 1 : 0.3, squash: beat.pulse(t) * 0.2 });
            for (let i = 0; i < 8; i++) { // splash of axis dust
                const r = rng(5450 + i), p = span(t, miinus, miinus + 0.6); if (p >= 1) continue;
                ctx.globalAlpha = 1 - p; blob(ctx, sx + (r() - 0.5) * 2 * p * 260, c1_AX - Math.sin(p * Math.PI) * (80 + r() * 120), 10, 10, t, 5460 + i, { fill: '#E9DCC4', width: 3 }); ctx.globalAlpha = 1;
            }
        }
        // the sock and Mä
        const landed = c1_COINS.filter((c) => t >= c + 0.55).length;
        const fill = landed / c1_COINS.length;
        c1_moneySock(ctx, t, 1180, c1_AX, fill, 5500);
        drawMa(ctx, 1430, c1_AX, 1.0, t, t >= mulle ? {
            eyes: 'star', mouth: 'open', blush: 1, bob: beat.pulse(t) * 16, armL: [0.25, 0.5], armR: [-1.0, -0.4],
        } : {
            eyes: t >= miinus ? 'wide' : 'dot', mouth: t >= miinus ? 'o' : 'smile', look: -1, armL: [0.9, 0.2], armR: [1.3, 0.1],
        });
        // coins burst out of the ground into the sock
        c1_COINS.forEach((c, i) => {
            if (t < c) return;
            const p = span(t, c, c + 0.55); if (p >= 1) return;
            const r = rng(5600 + i), x0 = sx + (r() - 0.5) * 260, y0 = c1_AX + 120 + r() * 200;
            const x = lerp(x0, 1180, ease.inOut(p)), y = lerp(y0, c1_AX - 250, p) - Math.sin(p * Math.PI) * (260 + r() * 120);
            c1_coin(ctx, x, y, 28, t, 5620 + i, (t - c) * 14);
            if (p < 0.3) for (let k = 0; k < 4; k++) { ctx.globalAlpha = 1 - p / 0.3; blob(ctx, x0 + (k - 1.5) * 20 * (1 + p * 4), y0 - p * 80, 6, 6, t, 5640 + i * 4 + k, { fill: '#7A6A90', stroke: null }); ctx.globalAlpha = 1; }
        });
        ctx.restore();
        sfx(ctx, 'PLUMS!', 560, 300, 120, miinus, t, { color: '#BFE3FF', rot: -0.12 });
        BEATS.filter((b) => b >= mulle + 0.5 && b < 62.4).forEach((b, i) => sfx(ctx, 'KLING!', i % 2 ? 1300 : 1040, i % 2 ? 220 : 270, 96, b, t, { color: C.gold, rot: i % 2 ? 0.12 : -0.1, dur: 0.45 }));
    },
});

// ---------- C4: "(paitsi siirto ja vero)" (62.44–64.80) ----------
const c1_TAKE = [[62.88, 0], [63.32, 0], [63.76, 0], [64.03, 1], [64.2, 1], [64.42, 0], [64.64, 1]];
scene({
    name: 'c1_siirto', start: 62.44, end: 64.80,
    draw(ctx, t) {
        const siirto = word('siirto', 62.85).s, vero = word('vero', 63.8).s;
        const z = lerp(1.0, 1.1, ease.inOut(span(t, 62.44, 64.8))) * (1 + 0.04 * c1_punch(t, [siirto, vero]));
        c1_minusSet(ctx, t, 5400);
        ctx.save();
        c1_look(ctx, z, 1080, 470);
        c1_minusSet(ctx, t, 5400);
        c1_saBelow(ctx, t, 560, 230, { face: 'worried', sweat: true });
        const taken = c1_TAKE.filter(([c]) => t >= c).length;
        c1_moneySock(ctx, t, 1060, c1_AX, Math.max(0, 1 - taken * 0.14), 5500);
        // Mä's face drops
        const sad = span(t, siirto, vero + 0.4);
        drawMa(ctx, 1290, c1_AX, 1.0, t, {
            eyes: 'dot', mouth: sad > 0.5 ? 'wavy' : 'flat', blush: 0, tilt: 0.12 * sad, lean: -0.04 * sad,
            armL: [lerp(0.25, 1.3, sad), lerp(0.5, 0.1, sad)], armR: [lerp(-1.0, 1.3, sad), lerp(-0.4, 0.1, sad)], bob: -sad * 10,
        });
        if (sad > 0.6) blob(ctx, 1336, 270 + ((t * 0.9) % 1) * 30, 8, 12, t, 5690, { fill: '#9FD3F5', width: 3 });
        // SIIRTO slides in from the right, VERO from the left
        const pin = ease.out(span(t, siirto - 0.05, siirto + 0.3));
        const grabs = c1_TAKE.filter(([, w]) => w === 0).map(([c]) => c);
        const grab = grabs.reduce((a, c) => Math.max(a, t >= c - 0.2 && t < c + 0.25 ? 1 - Math.abs(t - c) / 0.25 : 0), 0);
        c1_pylon(ctx, t, lerp(2000, 1560, pin), c1_AX, { grab, s: 1.0 });
        const vin = ease.out(span(t, vero - 0.25, vero + 0.05));
        const stamp = t >= vero ? Math.max(0, 1 - Math.abs(t - vero - 0.05) / 0.12) : 0;
        if (t >= vero - 0.25) c1_taxman(ctx, t, lerp(500, 820, vin), c1_AX, { stamp });
        // coins leave the sock
        c1_TAKE.forEach(([c, who], i) => {
            const p = span(t, c - 0.3, c); if (t < c - 0.3 || p >= 1) return;
            const tx = who === 0 ? lerp(2000, 1560, pin) - 120 : lerp(500, 820, vin) - 120, ty = who === 0 ? c1_AX - 300 : c1_AX - 270;
            c1_coin(ctx, lerp(1060, tx, ease.inOut(p)), lerp(c1_AX - 270, ty, p) - Math.sin(p * Math.PI) * 140, 22, t, 5700 + i, (t - c) * 14);
        });
        ctx.restore();
        c1_TAKE.forEach(([c, who], i) => sfx(ctx, 'NAPS!', who === 0 ? 1660 : 330, who === 0 ? 560 : 520, 80, c, t, { color: '#E9DCC4', rot: who ? -0.1 : 0.1, dur: 0.3 }));
        sfx(ctx, 'TSAK!', 450, 330, 120, vero + 0.05, t, { color: C.high, rot: -0.14, dur: 0.6 });
    },
});

// ---------- C5: "mä elän vartin kerrallaan" stage (64.80–69.70) ----------
const c1_FINISH = 68.17;
scene({
    name: 'c1_lava', start: 64.80, end: 69.70,
    draw(ctx, t) {
        const vartin = word('vartin', 65.5).s;
        const downs = DOWNBEATS.filter((d) => d >= 64.6 && d < 69.7);
        const close = t >= 66.41 && t < c1_FINISH;
        const fin = t >= c1_FINISH;
        const z = (close ? 1.22 : fin ? lerp(1.0, 1.07, span(t, c1_FINISH, 69.7)) : 1.0) * (1 + 0.04 * c1_punch(t, downs, 5) + 0.03 * c1_punch(t, BEATS.filter((b) => b > 64.6 && b < 69.7), 9));
        ctx.drawImage(wash('c1-stage-pink', '#F3B8D6', ['#F08FC0', '#B79BF0', '#F7D36B', '#8FD3F0'], { rays: 22, blur: 30 }), 0, 0);
        ctx.save();
        c1_look(ctx, z, 960, close ? 620 : 540, { x: 0, y: 0 }, close ? -0.03 : 0);
        // swinging spotlights
        for (const s of [-1, 1]) {
            const a = Math.PI / 2 + s * (0.35 + 0.25 * Math.sin(t * 3 + s));
            const ox = 960 + s * 520, oy = -40;
            ctx.save(); ctx.globalAlpha = 0.22; ctx.fillStyle = '#FFF6C8';
            ctx.beginPath(); ctx.moveTo(ox, oy); ctx.lineTo(ox + Math.cos(a - 0.16) * 1300, oy + Math.sin(a - 0.16) * 1300); ctx.lineTo(ox + Math.cos(a + 0.16) * 1300, oy + Math.sin(a + 0.16) * 1300); ctx.closePath(); ctx.fill(); ctx.restore();
        }
        floorBand(ctx, t, 800, '#7C5FA8', '#5E4486', 5800);
        // one bar -> four quarter bars (01:00–01:45, 2.11.2026)
        const split = ease.back(span(t, vartin, vartin + 0.3));
        const qx = (k) => 500 + k * 180;
        if (t >= vartin) chartFloor(ctx, t, qx(0) - 70, qx(3) + 70, 880, { ticks: [0, 1, 2, 3].map((k) => [qx(k), c1_qTime(4 + k)]), seed: 5810 });
        const bi = beat.index(t);
        if (t < vartin) drawSa(ctx, 770, 880, 170, 280, t, { price: 5.7, face: 'happy', bob: beat.pulse(t) * 26, squash: beat.pulse(t) * 0.5, armsUp: bi % 2 ? 1 : 0.2 });
        else for (let k = 0; k < 4; k++) {
            const v = c1_Q[4 + k];
            const x = lerp(770, qx(k), split);
            const hop = fin ? Math.exp(-(t - c1_FINISH) * 5) * 60 + beat.pulse(t, 6) * 12 : (bi + k) % 2 === 0 ? beat.pulse(t, 6) * 56 : 0;
            drawSa(ctx, x, 880, 116, 90 + v * 28, t, {
                price: v, tagScale: 0.8, face: fin ? 'star' : k % 2 ? 'happy' : 'dots', bob: hop, squash: hop / 130,
                armsUp: fin ? 1 : hop > 10 ? 1 : 0.3,
            });
        }
        // Mä dances, then the big finish pose
        drawMa(ctx, 1390, 930, 1.12, t, fin ? {
            eyes: 'star', mouth: 'open', blush: 1, bob: Math.exp(-(t - c1_FINISH) * 5) * 50 + beat.pulse(t) * 8, armL: [-1.25, -0.2], armR: [-1.25, -0.2], legL: 0.3, legR: -0.3,
        } : {
            eyes: 'closed', mouth: 'open', blush: 1, bob: beat.pulse(t) * 24,
            armL: bi % 2 ? [-1.3, -0.2] : [0.6, 0.3], armR: bi % 2 ? [0.6, 0.3] : [-1.3, -0.2], lean: bi % 2 ? 0.07 : -0.07, legL: bi % 2 ? 0.25 : 0.05, legR: bi % 2 ? -0.05 : -0.25,
        });
        // confetti from the finish
        if (fin) for (let i = 0; i < 60; i++) {
            const r = rng(5900 + i), u = t - c1_FINISH;
            const x = 960 + (r() - 0.5) * 300 + (r() - 0.5) * 1700 * ease.out(clamp(u / 0.6)) + Math.sin(u * 4 + i) * 20;
            const y = 300 - 260 * ease.out(clamp(u / 0.4)) + u * u * 180 + r() * 120 + u * 120;
            ctx.save(); ctx.translate(x, y); ctx.rotate(u * 6 + i);
            ctx.fillStyle = ['#E5332A', '#F2B42C', '#2BB37F', '#8E6BD6', '#3B7FC4'][i % 5]; ctx.fillRect(-9, -5, 18, 10); ctx.restore();
        }
        ctx.restore();
        sfx(ctx, 'POKS!', 770, 380, 120, vartin, t, { color: C.high });
        sfx(ctx, 'TADAA!', 960, 250, 150, c1_FINISH, t, { color: C.gold, rot: -0.06, dur: 1.3 });
        curtains(ctx, t);
        flash(ctx, (fin ? Math.exp(-(t - c1_FINISH) * 8) * 0.5 : 0) + span(t, 69.5, 69.7) * 0.5);
    },
});
