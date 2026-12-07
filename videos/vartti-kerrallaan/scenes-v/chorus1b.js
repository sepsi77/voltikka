// Vertical chorus 1b, 51.10–69.70 s (the story is in scenes/chorus1b.js). One shot per line,
// composed for the tall frame (SAFE_V: key action y 420–1460, x < 940 below y 950):
//   vc1_varaaja  a tank as tall as the frame fills with heat from the bottom up while Sä sinks to 0,1 snt.
//   vc1_robotti  stacked: the price display on the wall, the house robot below it, Mä asleep in bed at the bottom.
//   vc1_miinus   the chart axis across the middle: Sä dives into the deep underground (−0,5 snt) and coins
//                shoot up out of the ground into the money sock beside Mä.
//   vc1_siirto   SIIRTO drops from the top of the frame, VERO rises up through the axis; the coins fly back
//                over Mä's head.
//   vc1_lava     the chorus stage: four quarter bars on a riser, Mä dancing in front, big finish on 68.17.
// Reuses the 16:9 section props (c1_tank, c1_coin, c1_moneySock, c1_tagBelow, c1_robot, c1_pylon,
// c1_taxman, c1_STEPS, c1_COINS, c1_TAKE, c1_FINISH, c1_Q, c1_qTime) and vp_curtains. Seeds 15000–15999.

// ---------- C1: "Varaaja kuumaksi, kun hinta painuu nollaan" (51.10–54.62) ----------
const VC1_TANK = { x: 640, y: 1430, s: 1.55 };
vscene({
    name: 'vc1_varaaja', start: 51.10, end: 54.62,
    draw(ctx, t) {
        const kuumaksi = word('kuumaksi', 51.7).s, painuu = word('painuu', 53.0).s, nollaan = word('nollaan', 53.6).s;
        // the camera starts low on Sä and the foot of the tank and tilts up with the heat
        const up = ease.inOut(span(t, 51.1, nollaan + 0.2));
        const z = lerp(1.16, 1.02, up) * (1 + 0.04 * punch(t, [52.22, nollaan, 54.01]));
        camera(ctx, { zoom: z, y: lerp(-150, 40, up) });
        ctx.drawImage(wash('vc1-utility', '#EFDCC0', ['#F3CFA0', '#E8D2B2', '#F6E2C6', '#E9C49A']), 0, 0);
        for (let x = 60; x < W; x += 120) inkLine(ctx, [[x, -200], [x, 1400]], t, 15000 + x, { color: '#E6CFAE', width: 10, amp: 0.6 });
        floorBand(ctx, t, 1400, '#A8835A', '#8A6A46', 15020);
        // Sä sinks towards zero on its chart floor: a tall bar shrinking to a stub
        const price = lerp(3.0, 0.1, ease.inOut(span(t, painuu - 0.05, nollaan + 0.05)));
        chartFloor(ctx, t, 90, 370, 1400, { values: c1_Q.slice(10, 16), barW: 36, gap: 10, skip: [2, 3], ticks: [[120, '02:30'], [350, '04:00']], seed: 15030 });
        const landed = t >= nollaan + 0.05;
        drawSa(ctx, 228, 1400, 150, 60 + price * 150, t, {
            price, face: landed ? 'star' : price < 1.5 ? 'happy' : 'dots', squash: landed ? Math.exp(-(t - nollaan - 0.05) * 8) * 0.8 + beat.pulse(t) * 0.2 : beat.pulse(t) * 0.15,
            armsUp: landed ? 1 : 0.3, bob: beat.pulse(t) * 8, tagScale: 1.1,
        });
        // a power cable from the chart up to the tank; sparks run faster as the price falls
        const cab = [[370, 1390], [410, 1390], [440, 1310], [470, 1240]];
        inkLine(ctx, cab, t, 15040, { width: 14 }); inkLine(ctx, cab, t, 15040, { color: '#3B4A6B', width: 6, amp: 0 });
        const flow = 1 - price / 3;
        for (let i = 0; i < 6; i++) {
            const u = ((t * (0.6 + flow * 2.4) + i / 6) % 1) * 3, s = Math.floor(u), f = u - s;
            const x = lerp(cab[s][0], cab[s + 1][0], f), y = lerp(cab[s][1], cab[s + 1][1], f);
            ctx.globalAlpha = 0.3 + flow * 0.7; starShape(ctx, x, y, 9 + flow * 6, t, 15041 + i, C.gold); ctx.globalAlpha = 1;
        }
        // the tank, tall as the frame, fills with heat from the bottom up
        const heat = ease.inOut(span(t, kuumaksi, nollaan + 0.3));
        const { x: tx, y: ty, s: ts } = VC1_TANK;
        ctx.save(); ctx.translate(tx, ty); ctx.scale(ts, ts);
        c1_tank(ctx, t, 0, 0, heat, 15050);
        if (heat > 0.01) { // the hot water level rising inside (a warm tint, wavy top)
            ctx.save(); smoothClosed(ctx, rrectPts(-150, -580, 300, 580, 120)); ctx.clip();
            const lvl = -20 - heat * 540;
            const pts = [[-160, 10], [160, 10]];
            for (let x = 160; x >= -160; x -= 20) pts.push([x, lvl + Math.sin(x * 0.05 + t * 7) * 7]);
            ctx.globalCompositeOperation = 'multiply'; ctx.globalAlpha = 0.5;
            shape(ctx, pts, t, 15060, { fill: '#FFB070', stroke: null, amp: 0.8 });
            ctx.restore();
        }
        ctx.restore();
        // steam puffs from the pipe on the beats
        const pipe = [tx + 130 * ts, ty - 630 * ts];
        for (const b of BEATS.filter((b) => b >= kuumaksi && b <= t)) {
            const p = (t - b) / 0.9; if (p >= 1) continue;
            ctx.globalAlpha = (1 - p) * heat; blob(ctx, pipe[0] + 20 + p * 80, pipe[1] + 20 - p * 60, 26 + p * 50, 22 + p * 40, t, 15080 + Math.round(b * 10) % 17, { fill: '#FFFFFF', width: 3 }); ctx.globalAlpha = 1;
        }
        // Mä warms her hands at the tank, then cheers when the price hits zero
        drawMa(ctx, 820, 1470, 1.12, t, landed ? {
            eyes: 'closed', mouth: 'open', blush: 1, bob: beat.pulse(t) * 18, armL: [-0.9, -0.6], armR: [-0.9, -0.6],
        } : {
            eyes: heat > 0.3 ? 'closed' : 'dot', mouth: 'smile', blush: 0.4 + heat * 0.6, look: -1, armL: [0.1, 0.5 + Math.sin(t * 10) * 0.1], armR: [1.2, 0.3], tilt: -0.05,
        });
        DOWNBEATS.filter((d) => d >= 52 && d < 54.6).forEach((d, i) => sfx(ctx, 'BLUB', i % 2 ? 300 : 230, i % 2 ? 700 : 600, 110, d, t, { color: '#BFE3FF', rot: i % 2 ? 0.12 : -0.1, dur: 0.6 }));
        sfx(ctx, 'BLUB!', 280, 820, 90, 53.13, t, { color: '#BFE3FF', rot: 0.08, dur: 0.5 });
        sfx(ctx, 'NOLLA!', 280, 1130, 120, nollaan + 0.05, t, { color: C.low, rot: -0.12 });
    },
});

// ---------- C2: "Home Assistant valvoo, kun mä nukahdan" (54.62–58.16) ----------
// Stacked: the price display and the switch panel on the wall, the house robot on the floor below
// them, Mä asleep in bed at the bottom. The camera starts on the display and tilts down to the bed.
vscene({
    name: 'vc1_robotti', start: 54.62, end: 58.16,
    draw(ctx, t) {
        const valvoo = word('valvoo', 55.7).s, nukahdan = word('nukahdan', 56.6).s;
        let n = 0; while (n < c1_STEPS.length && c1_STEPS[n] <= t) n++;
        const idx = Math.min(15, n);
        const onA = (i) => c1_Q[i] <= 5, onB = (i) => c1_Q[i] <= 3.5;
        let lastA = -9, lastB = -9;
        for (let k = 1; k <= idx; k++) { if (onA(k) !== onA(k - 1)) lastA = c1_STEPS[k - 1]; if (onB(k) !== onB(k - 1)) lastB = c1_STEPS[k - 1]; }
        const wide = ease.inOut(span(t, 55.5, 56.3)), toBed = ease.inOut(span(t, nukahdan, nukahdan + 1.1));
        const z = lerp(lerp(1.22, 1.0, wide), 1.16, toBed) * (1 + 0.03 * punch(t, [55.77, 57.56]));
        const px = lerp(lerp(560, 540, wide), 470, toBed), py = lerp(lerp(760, 960, wide), 1110, toBed);
        ctx.drawImage(wash('vc1-bedroom', '#202B4E', ['#2A3866', '#33306A', '#1B2A50', '#3B4A80']), 0, 0);
        ctx.save();
        v1_look(ctx, z, px, py);
        for (let x = 40; x < W; x += 140) inkLine(ctx, [[x, -200], [x, 1180]], t, 15200 + x, { color: '#253258', width: 12, amp: 0.6 });
        floorBand(ctx, t, 1180, '#3B3F5E', '#2A2D47', 15205);
        // wall display: the quarter prices, one step per half beat
        const dx = 320, dy = 450, dw = 640, dh = 330;
        box(ctx, dx - 14, dy - 14, dw + 28, dh + 28, 16, t, 15210, { fill: '#3B4152' });
        box(ctx, dx, dy, dw, dh, 6, t, 15211, { fill: '#0E1A31', width: 3 });
        for (let k = 0; k < 4; k++) {
            const i = Math.min(15, idx + k), v = c1_Q[i], bx = dx + 36 + k * 152, hgt = 40 + v * 28;
            if (k === 0) { ctx.globalAlpha = 0.3; box(ctx, bx - 14, dy + 14, 140, dh - 28, 10, t, 15212, { fill: '#FFFFFF', stroke: null }); ctx.globalAlpha = 1; }
            box(ctx, bx, dy + dh - 52 - hgt, 112, hgt, 6, t, 15213 + k, { fill: priceColor(v), width: 3, amp: 0.6 });
            setFont(ctx, 26, { family: FONT.mono, weight: 700 }); ctx.fillStyle = '#C9D3E3'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.fillText(c1_qTime(i), bx + 56, dy + dh - 26);
        }
        // switch panel
        const sw = [[170, 560, onA(idx), lastA], [170, 710, onB(idx), lastB]];
        box(ctx, 100, 480, 150, 320, 12, t, 15220, { fill: '#E9DCC4' });
        sw.forEach(([x, y, on, last], k) => {
            const flip = Math.exp(-(t - last) * 10);
            box(ctx, x - 26, y - 44, 52, 88, 10, t, 15221 + k, { fill: '#FBF6EC', width: 4 });
            const ly = on ? -26 : 26;
            box(ctx, x - 14, y + ly - 14 - flip * 6, 28, 28, 8, t, 15223 + k, { fill: '#5A6270', width: 3 });
            blob(ctx, x + 50, y, 12, 12, t, 15225 + k, { fill: on ? C.low : '#6B2A2A', width: 3 });
            if (on) { ctx.globalAlpha = 0.4; blob(ctx, x + 50, y, 24, 24, t, 15227 + k, { fill: C.low, stroke: null }); ctx.globalAlpha = 1; }
            if (k === 0) box(ctx, x - 62, y - 22, 24, 44, 10, t, 15229, { fill: '#EEF0F2', width: 3 }); // a tiny tank
            else blob(ctx, x - 50, y, 13, 18, t, 15230, { fill: C.sock, width: 3 }); // a tiny sock
        });
        // the robot on the floor below, reaching up for whichever switch changed last
        const lastAny = Math.max(lastA, lastB), reach = Math.exp(-(t - lastAny) * 4);
        const target = lastA > lastB ? sw[0] : sw[1];
        const armTo = reach > 0.15 ? [lerp(330, target[0] + 10, reach), lerp(1000, target[1] + (target[2] ? -26 : 26), reach)] : null;
        const watch = t >= nukahdan ? -1 : Math.sin(t * 2.2); // after she falls asleep, the eye stays on her
        c1_robot(ctx, t, 500, 1180, { look: watch, armTo, bob: beat.pulse(t, 9) * 12, s: 1.45 }, 15300);
        // Mä asleep in bed, in front
        box(ctx, 50, 1060, 60, 420, 14, t, 15240, { fill: '#8A5A32' });
        box(ctx, 70, 1290, 860, 200, 14, t, 15241, { fill: '#9A6440' });
        box(ctx, 90, 1250, 820, 64, 20, t, 15242, { fill: '#F5F1E6' });
        blob(ctx, 220, 1240, 100, 44, t, 15243, { fill: '#FFFFFF' });
        ctx.save(); ctx.translate(680, 1240); ctx.rotate(-Math.PI / 2);
        drawMa(ctx, 0, 0, 1.15, t, { eyes: 'closed', mouth: t >= nukahdan ? 'o' : 'smile', blush: 0.8, armL: [1.45, 0], armR: [1.45, 0], bob: 0 });
        ctx.restore();
        const breathe = Math.sin(t * 3) * 7;
        box(ctx, 420, 1170 - breathe, 500, 140 + breathe, 44, t, 15244, { fill: C.sweater });
        for (let k = 0; k < 4; k++) starShape(ctx, 490 + k * 112, 1240 - breathe / 2, 15, t, 15245 + k, '#F5F1E6');
        // Zzz rise from her head
        for (let i = 0; i < 3; i++) {
            const zp = ((t - 54.6) * 0.7 + i / 3) % 1;
            setFont(ctx, 46 + zp * 46, { family: FONT.display, weight: 800 }); ctx.globalAlpha = Math.sin(zp * Math.PI); ctx.fillStyle = '#C9D3E3'; ctx.textAlign = 'center';
            ctx.lineWidth = 6; ctx.strokeStyle = INK; ctx.strokeText('Z', 300 - zp * 140, 1130 - zp * 240); ctx.fillText('Z', 300 - zp * 140, 1130 - zp * 240); ctx.globalAlpha = 1;
        }
        for (const last of [lastA, lastB]) if (last > 54) sfx(ctx, 'KLIK!', 330, 850, 96, last, t, { color: C.gold, rot: -0.12, dur: 0.5 });
        sfx(ctx, 'PIIP', 720, 880, 84, valvoo, t, { color: '#7FE3F0', rot: 0.1, dur: 0.6 });
        ctx.restore();
    },
});

// ---------- C3/C4 set: the chart axis across the middle of the tall frame, a deep underground below ----------
const VC1_AX = 1060;
function vc1_minusSet(ctx, t, seed) {
    for (const y of [VC1_AX - 200, VC1_AX - 400]) { ctx.save(); ctx.setLineDash([12, 14]); inkLine(ctx, [[-200, y], [W + 200, y]], t, seed + y, { color: '#D8CBB4', width: 3, amp: 0.5 }); ctx.restore(); }
    box(ctx, -300, VC1_AX, W + 600, 1500, 0, t, seed + 1, { fill: '#4B3F63' });
    const r = rng(seed + 2);
    for (let i = 0; i < 70; i++) { const x = -100 + r() * 1300, y = VC1_AX + 40 + r() * 1100; blob(ctx, x, y, 6 + r() * 10, 4 + r() * 6, t, seed + 10 + i, { fill: i % 4 ? '#5E5078' : C.gold, stroke: null, amp: 0.5 }); }
    chartFloor(ctx, t, 40, 1040, VC1_AX, { seed: seed + 90 });
    setFont(ctx, 34, { family: FONT.sans, weight: 900 }); ctx.fillStyle = INK; ctx.textAlign = 'left'; ctx.textBaseline = 'bottom'; ctx.fillText('0', 14, VC1_AX - 8);
    setFont(ctx, 26, { family: FONT.mono, weight: 700 }); ctx.fillStyle = '#E9DCC4'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    for (const [x, l] of [[100, '13:00'], [260, '13:15'], [420, '13:30']]) { inkLine(ctx, [[x, VC1_AX], [x, VC1_AX + 14]], t, seed + 70 + x, { width: 4 }); ctx.fillText(l, x, VC1_AX + 40); }
}
function vc1_saBelow(ctx, t, x, h, o = {}) { // Sä upside down under the axis, legs kicking in the air
    ctx.save(); ctx.translate(x, VC1_AX); ctx.rotate(Math.PI);
    drawSa(ctx, 0, 0, 180, h, t, { price: -0.5, label: '', ...o });
    ctx.restore();
    c1_tagBelow(ctx, x, VC1_AX + h + 12, '−0,5 snt', t);
}
function vc1_sock(ctx, t, x, fill) { // the money sock on the axis, a bit bigger for the tall frame
    ctx.save(); ctx.translate(x, VC1_AX); ctx.scale(1.2, 1.2); c1_moneySock(ctx, t, 0, 0, fill, 15500); ctx.restore();
}
const VC1_SOCK = { x: 440, top: VC1_AX - 300 };

// ---------- C3: "Kun hinta menee miinukselle, mulle maksetaan" (58.16–62.44) ----------
vscene({
    name: 'vc1_miinus', start: 58.16, end: 62.44,
    draw(ctx, t) {
        const menee = word('menee', 58.9).s, miinus = word('miinukselle', 59.2).s, mulle = word('mulle', 60.2).s;
        const sx = 260;
        // close on the little bar; follow it down into the ground; then wide for the coin fountain
        const dive = ease.inOut(span(t, miinus, miinus + 0.45));
        const wide = ease.inOut(span(t, 59.85, 60.45));
        const z = lerp(1.32, 1.0, wide) * lerp(1, 1.05, span(t, 60.45, 62.44)) * (1 + 0.04 * punch(t, [miinus, 61.09]));
        const sh = shake(t, t >= miinus ? 14 * Math.exp(-(t - miinus) * 6) : 0, 15401);
        ctx.drawImage(wash('vc1-chart-day', '#F6EBD6', ['#F3E0BC', '#F8F0DF', '#EAD8B6', '#F5E4C4']), 0, 0);
        ctx.save();
        v1_look(ctx, z, lerp(lerp(420, 340, dive), 540, wide), lerp(lerp(VC1_AX - 50, VC1_AX + 120, dive), lerp(1000, 985, span(t, 60.45, 62.44)), wide), sh);
        vc1_minusSet(ctx, t, 15400);
        if (t < miinus) {
            // small green bar on the axis; hops up on "menee", flips in the air
            const jp = span(t, menee, miinus);
            const hop = Math.sin(jp * Math.PI) * 220;
            const rot = ease.in(jp) * Math.PI;
            ctx.save(); ctx.translate(sx, VC1_AX - hop - (jp > 0 ? 40 : 0)); ctx.rotate(rot); ctx.translate(0, jp > 0 ? 40 : 0);
            drawSa(ctx, 0, 0, 170, 90, t, { price: 0.1, label: '', face: jp > 0 ? 'star' : 'happy', squash: jp > 0 ? 0 : beat.pulse(t) * 0.4, armsUp: jp > 0 ? 1 : 0.4 });
            ctx.restore();
            if (jp < 0.5) priceTag(ctx, sx, VC1_AX - hop - 112, '0,1 snt', t, 1.1);
        } else {
            const d = ease.back(span(t, miinus, miinus + 0.35));
            vc1_saBelow(ctx, t, sx, lerp(30, 330, d), { face: 'happy', armsUp: beat.index(t) % 2 ? 1 : 0.3, squash: beat.pulse(t) * 0.2 });
            for (let i = 0; i < 10; i++) { // splash of axis dust
                const r = rng(15450 + i), p = span(t, miinus, miinus + 0.6); if (p >= 1) continue;
                ctx.globalAlpha = 1 - p; blob(ctx, sx + (r() - 0.5) * 2 * p * 280, VC1_AX - Math.sin(p * Math.PI) * (90 + r() * 140), 11, 11, t, 15460 + i, { fill: '#E9DCC4', width: 3 }); ctx.globalAlpha = 1;
            }
            sfx(ctx, 'PLUMS!', sx + 300, VC1_AX + 170, 130, miinus, t, { color: '#BFE3FF', rot: -0.12 });
        }
        // the sock and Mä on the axis
        const landed = c1_COINS.filter((c) => t >= c + 0.6).length;
        vc1_sock(ctx, t, VC1_SOCK.x, landed / c1_COINS.length);
        drawMa(ctx, 740, VC1_AX, 1.2, t, t >= mulle ? {
            eyes: 'star', mouth: 'open', blush: 1, bob: beat.pulse(t) * 16, armL: [0.25, 0.5], armR: [-1.0, -0.4],
        } : {
            eyes: t >= miinus ? 'wide' : 'dot', mouth: t >= miinus ? 'o' : 'smile', look: -1, armL: [0.9, 0.2], armR: [1.3, 0.1],
        });
        // coins shoot up out of the deep ground into the sock
        c1_COINS.forEach((c, i) => {
            if (t < c) return;
            const p = span(t, c, c + 0.6); if (p >= 1) return;
            const r = rng(15600 + i), x0 = sx + 60 + (r() - 0.5) * 440, y0 = VC1_AX + 160 + r() * 300;
            const x = lerp(x0, VC1_SOCK.x, ease.inOut(p)), y = lerp(y0, VC1_SOCK.top, p) - Math.sin(p * Math.PI) * (240 + r() * 140);
            c1_coin(ctx, x, y, 30, t, 15620 + i, (t - c) * 14);
            if (p < 0.3) for (let k = 0; k < 4; k++) { ctx.globalAlpha = 1 - p / 0.3; blob(ctx, x0 + (k - 1.5) * 22 * (1 + p * 4), y0 - p * 90, 7, 7, t, 15640 + i * 4 + k, { fill: '#7A6A90', stroke: null }); ctx.globalAlpha = 1; }
        });
        BEATS.filter((b) => b >= mulle + 0.5 && b < 62.4).forEach((b, i) => sfx(ctx, 'KLING!', i % 2 ? 850 : 300, i % 2 ? 560 : 620, 100, b, t, { color: C.gold, rot: i % 2 ? 0.12 : -0.1, dur: 0.45 }));
        ctx.restore();
    },
});

// ---------- C4: "(paitsi siirto ja vero)" (62.44–64.80) ----------
// SIIRTO drops in from the top of the frame, VERO rises up through the axis; the coins fly back out of
// the sock, right over Mä's head.
const VC1_PY = { x: 900, s: 1.35 }, VC1_TX = { x: 180, s: 1.3 };
vscene({
    name: 'vc1_siirto', start: 62.44, end: 64.80,
    draw(ctx, t) {
        const siirto = word('siirto', 62.85).s, vero = word('vero', 63.8).s;
        const z = lerp(1.04, 1.1, ease.inOut(span(t, 62.44, 64.8))) * (1 + 0.04 * punch(t, [siirto, vero + 0.05]));
        const pin = ease.in(span(t, siirto - 0.3, siirto)); // the pylon falls, lands on "siirto"
        const thud = t >= siirto ? Math.exp(-(t - siirto) * 7) : 0;
        const vin = ease.back(span(t, vero - 0.3, vero + 0.02)); // VERO rises through the axis
        ctx.drawImage(wash('vc1-chart-day', '#F6EBD6', ['#F3E0BC', '#F8F0DF', '#EAD8B6', '#F5E4C4']), 0, 0);
        ctx.save();
        v1_look(ctx, z, 540, 1000, shake(t, thud * 16, 15701));
        vc1_minusSet(ctx, t, 15400);
        vc1_saBelow(ctx, t, 260, 330, { face: 'worried', sweat: true, bob: beat.pulse(t) * 6 });
        const taken = c1_TAKE.filter(([c]) => t >= c).length;
        vc1_sock(ctx, t, VC1_SOCK.x, Math.max(0, 1 - taken * 0.14));
        // Mä's face drops
        const sad = span(t, siirto, vero + 0.4);
        drawMa(ctx, 640, VC1_AX, 1.2, t, {
            eyes: sad > 0.3 ? 'wide' : 'dot', mouth: sad > 0.5 ? 'wavy' : 'flat', blush: 0, tilt: 0.12 * sad, lean: -0.04 * sad, look: -1,
            armL: [lerp(0.25, 1.3, sad), lerp(0.5, 0.1, sad)], armR: [lerp(-1.0, 1.3, sad), lerp(-0.4, 0.1, sad)], bob: -sad * 10,
        });
        if (sad > 0.6) blob(ctx, 676, 700 + ((t * 0.9) % 1) * 40, 10, 14, t, 15690, { fill: '#9FD3F5', width: 3 });
        // SIIRTO: a pylon in a tie, dropped from the top of the frame
        const grabs = c1_TAKE.filter(([, w]) => w === 0).map(([c]) => c);
        const grab = grabs.reduce((a, c) => Math.max(a, t >= c - 0.2 && t < c + 0.25 ? 1 - Math.abs(t - c) / 0.25 : 0), 0);
        if (t >= siirto - 0.3) {
            ctx.save(); ctx.translate(VC1_PY.x, lerp(VC1_AX - 1500, VC1_AX, pin)); ctx.scale(1 + thud * 0.08, 1 - thud * 0.08);
            c1_pylon(ctx, t, 0, 0, { grab, s: VC1_PY.s }, 15720);
            ctx.restore();
        }
        // VERO: the stamp man, rising up out of the ground through the axis
        const stamp = t >= vero ? Math.max(0, 1 - Math.abs(t - vero - 0.05) / 0.12) : 0;
        if (t >= vero - 0.3) {
            ctx.save(); ctx.beginPath(); ctx.rect(-200, -400, W + 400, VC1_AX + 400 + 4); ctx.clip();
            c1_taxman(ctx, t, VC1_TX.x, lerp(VC1_AX + 520, VC1_AX, vin), { stamp, s: VC1_TX.s }, 15760);
            ctx.restore();
            if (vin < 1) for (let i = 0; i < 8; i++) { const r = rng(15800 + i), p = span(t, vero - 0.3, vero + 0.3); ctx.globalAlpha = 1 - p; blob(ctx, VC1_TX.x + (r() - 0.5) * 2 * p * 220, VC1_AX - Math.sin(p * Math.PI) * (60 + r() * 90), 10, 10, t, 15810 + i, { fill: '#E9DCC4', width: 3 }); ctx.globalAlpha = 1; }
        }
        // coins leave the sock: to SIIRTO's hand (right) or VERO's hand (left), arcing over Mä's head
        const pyHand = [VC1_PY.x - 140 * VC1_PY.s, VC1_AX - 300 * VC1_PY.s], txHand = [VC1_TX.x - 122 * VC1_TX.s, VC1_AX - 266 * VC1_TX.s];
        c1_TAKE.forEach(([c, who], i) => {
            const p = span(t, c - 0.3, c); if (t < c - 0.3 || p >= 1) return;
            const [hx, hy] = who === 0 ? pyHand : txHand;
            c1_coin(ctx, lerp(VC1_SOCK.x, hx, ease.inOut(p)), lerp(VC1_SOCK.top, hy, p) - Math.sin(p * Math.PI) * (who === 0 ? 320 : 220), 26, t, 15700 + i, (t - c) * 14);
        });
        c1_TAKE.forEach(([c, who]) => sfx(ctx, 'NAPS!', who === 0 ? 790 : 330, who === 0 ? 570 : 560, 90, c, t, { color: '#E9DCC4', rot: who ? -0.1 : 0.1, dur: 0.3 }));
        sfx(ctx, 'TSAK!', 400, 620, 130, vero + 0.05, t, { color: C.high, rot: -0.14, dur: 0.6 });
        ctx.restore();
    },
});

// ---------- C5: "mä elän vartin kerrallaan" stage (64.80–69.70) ----------
// Four quarter bars dance on a riser across the upper half, Mä dances in front of it. Cuts on beats:
// close on the bars (66.41), close on Mä (67.29), the big wide finish on the 68.17 downbeat.
const VC1_RISER = 860;
const vc1_qx = (k) => 250 + k * 195;
vscene({
    name: 'vc1_lava', start: 64.80, end: 69.70,
    draw(ctx, t) {
        const vartin = word('vartin', 65.5).s;
        const downs = DOWNBEATS.filter((d) => d >= 64.6 && d < 69.7);
        const closeBars = t >= 66.41 && t < 67.29, closeMa = t >= 67.29 && t < c1_FINISH;
        const fin = t >= c1_FINISH;
        const hit = 1 + 0.04 * punch(t, downs, 5) + 0.025 * punch(t, BEATS.filter((b) => b > 64.6 && b < 69.7), 9);
        const z = (closeBars ? lerp(1.32, 1.4, span(t, 66.41, 67.29)) : closeMa ? lerp(1.3, 1.38, span(t, 67.29, c1_FINISH)) : fin ? lerp(1.0, 1.06, span(t, c1_FINISH, 69.7)) : 1.0) * hit;
        const py = closeBars ? 700 : closeMa ? 1130 : fin ? lerp(960, 930, span(t, c1_FINISH, 69.7)) : 960;
        ctx.drawImage(wash('vc1-stage-pink', '#F3B8D6', ['#F08FC0', '#B79BF0', '#F7D36B', '#8FD3F0'], { rays: 22, blur: 30 }), 0, 0);
        ctx.save();
        v1_look(ctx, z, 540, py, { x: 0, y: 0 }, closeBars ? -0.025 : closeMa ? 0.025 : 0);
        // swinging spotlights from the top
        for (const s of [-1, 1]) {
            const a = Math.PI / 2 + s * (0.25 + 0.2 * Math.sin(t * 3 + s));
            const ox = 540 + s * 360, oy = 160;
            ctx.save(); ctx.globalAlpha = 0.22; ctx.fillStyle = '#FFF6C8';
            ctx.beginPath(); ctx.moveTo(ox, oy); ctx.lineTo(ox + Math.cos(a - 0.15) * 1900, oy + Math.sin(a - 0.15) * 1900); ctx.lineTo(ox + Math.cos(a + 0.15) * 1900, oy + Math.sin(a + 0.15) * 1900); ctx.closePath(); ctx.fill(); ctx.restore();
        }
        // the riser for the bars and the stage floor in front
        floorBand(ctx, t, 1300, '#7C5FA8', '#5E4486', 15900);
        box(ctx, 110, VC1_RISER, 860, 440, 10, t, 15905, { fill: '#9A7CC4' });
        for (let k = 0; k < 4; k++) inkLine(ctx, [[130 + k * 220, VC1_RISER + 40], [130 + k * 220 + 160, VC1_RISER + 40]], t, 15906 + k, { color: '#B79BE0', width: 6 });
        // one bar drops from the top on "mä", then splits into four quarter bars (01:00–01:45, 2.11.2026)
        const split = ease.back(span(t, vartin, vartin + 0.3));
        const bi = beat.index(t);
        if (t >= vartin) chartFloor(ctx, t, vc1_qx(0) - 80, vc1_qx(3) + 80, VC1_RISER, { ticks: [0, 1, 2, 3].map((k) => [vc1_qx(k), c1_qTime(4 + k)]), seed: 15910 });
        if (t < vartin) {
            const drop = ease.in(span(t, 64.8, 65.08));
            const land = t >= 65.08 ? Math.exp(-(t - 65.08) * 8) : 0;
            drawSa(ctx, 540, VC1_RISER - (1 - drop) * 1500, 220, 340, t, { price: 5.7, face: 'happy', bob: t >= 65.08 ? beat.pulse(t) * 26 : 0, squash: land * 0.8 + beat.pulse(t) * 0.3, armsUp: t < 65.08 ? 1 : bi % 2 ? 1 : 0.2, tagScale: 1.1 });
        } else for (let k = 0; k < 4; k++) {
            const v = c1_Q[4 + k];
            const x = lerp(540, vc1_qx(k), split);
            const hop = fin ? Math.exp(-(t - c1_FINISH) * 5) * 70 + beat.pulse(t, 6) * 14 : (bi + k) % 2 === 0 ? beat.pulse(t, 6) * 64 : 0;
            drawSa(ctx, x, VC1_RISER, 130, 100 + v * 34, t, {
                price: v, tagScale: 0.92, face: fin ? 'star' : k % 2 ? 'happy' : 'dots', bob: hop, squash: hop / 140,
                armsUp: fin ? 1 : hop > 10 ? 1 : 0.3,
            });
        }
        // Mä dances in front, then the big finish pose
        drawMa(ctx, 540, 1460, 1.2, t, fin ? {
            eyes: 'star', mouth: 'open', blush: 1, bob: Math.exp(-(t - c1_FINISH) * 5) * 60 + beat.pulse(t) * 8, armL: [-1.25, -0.2], armR: [-1.25, -0.2], legL: 0.3, legR: -0.3,
        } : {
            eyes: 'closed', mouth: 'open', blush: 1, bob: beat.pulse(t) * 26,
            armL: bi % 2 ? [-1.3, -0.2] : [0.6, 0.3], armR: bi % 2 ? [0.6, 0.3] : [-1.3, -0.2], lean: bi % 2 ? 0.07 : -0.07, legL: bi % 2 ? 0.25 : 0.05, legR: bi % 2 ? -0.05 : -0.25,
        });
        // confetti rains down the whole tall frame from the finish
        if (fin) for (let i = 0; i < 90; i++) {
            const r = rng(15950 + i), u = t - c1_FINISH;
            const x = 540 + (r() - 0.5) * 1000 + Math.sin(u * 4 + i) * 24;
            const y = 300 + r() * 300 - 500 * ease.out(clamp(u / 0.35)) + u * (260 + r() * 260) + u * u * 120;
            ctx.save(); ctx.translate(x, y); ctx.rotate(u * 6 + i);
            ctx.fillStyle = ['#E5332A', '#F2B42C', '#2BB37F', '#8E6BD6', '#3B7FC4'][i % 5]; ctx.fillRect(-10, -6, 20, 12); ctx.restore();
        }
        ctx.restore();
        sfx(ctx, 'POKS!', 540, 560, 140, vartin, t, { color: C.high });
        sfx(ctx, 'TADAA!', 520, 820, 170, c1_FINISH, t, { color: C.gold, rot: -0.06, dur: 1.3 });
        vp_curtains(ctx, t);
        flash(ctx, (fin ? Math.exp(-(t - c1_FINISH) * 8) * 0.5 : 0) + span(t, 69.5, 69.7) * 0.5);
    },
});
