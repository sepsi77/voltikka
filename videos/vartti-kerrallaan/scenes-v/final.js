// Vertical final chorus 170.06–195.42 s (the story is in scenes/final.js): the full party, stacked up
// for the tall frame. A wall of tall price-chart stage lights, light cones and a disco ball above,
// and every callback built on top of something: the night quarters dance on the washing machine,
// Mä dances on top of the varaaja, Mä dances on the speaker tower and falls asleep on it, coins fly
// from below the chart axis up into the sock she holds high, SIIRTO drops in from the top, and the
// last pose is a three-tier pyramid of the whole cast.
// Seeds 27000–28999. Reuses the 16:9 props of scenes/final.js (fc_washer, fc_varaaja, fc_robot,
// fc_deck, fc_coin, fc_pylon, fc_vero, fc_disco, fc_confetti, fc_dancePose, FC_QK) and br_ helpers.

const VFC_FLOOR = 1340;

function vfc_stage(ctx, t, { seed = 27000, wall = null, floorY = VFC_FLOOR, dim = 0 } = {}) {
    ctx.drawImage(wash('vfc-party', '#2E1A52', ['#6E2C8E', '#2B4A9A', '#B8407E', '#45307A']), 0, 0);
    // light cones sweeping down from the rig
    ctx.save(); ctx.globalCompositeOperation = 'lighter';
    const cols = ['242,180,44', '43,211,154', '240,96,122', '120,180,255'];
    const bi = Math.max(0, beat.index(t));
    for (let k = 0; k < 4; k++) {
        const ox = 150 + k * 260, a = Math.PI / 2 + Math.sin(t * 1.3 + k * 1.7) * 0.42;
        const g = ctx.createLinearGradient(ox, 0, ox + Math.cos(a) * 1700, Math.sin(a) * 1700);
        g.addColorStop(0, `rgba(${cols[(k + bi) % 4]},${0.3 * (1 - dim)})`); g.addColorStop(1, `rgba(${cols[(k + bi) % 4]},0)`);
        ctx.fillStyle = g; ctx.beginPath(); ctx.moveTo(ox, -10);
        ctx.lineTo(ox + Math.cos(a - 0.1) * 2200, Math.sin(a - 0.1) * 2200); ctx.lineTo(ox + Math.cos(a + 0.1) * 2200, Math.sin(a + 0.1) * 2200); ctx.closePath(); ctx.fill();
    }
    ctx.restore();
    // the back wall: a tall price chart of stage lights, bouncing like an equalizer
    const wv = wall ?? SONG.quarterDay.prices.slice(26, 40);
    const n = wv.length, x0 = 160, x1 = 920;
    for (let i = 0; i < n; i++) {
        const bx = x0 + i * ((x1 - x0) / n), bw = ((x1 - x0) / n) * 0.72;
        const hgt = 120 + clamp(wv[i], -2, 40) * 13 + beat.pulse(t, 5) * 70 * ((i + bi) % 3 === 0 ? 1 : 0.3);
        ctx.save(); ctx.globalAlpha = 0.5; ctx.shadowColor = priceColor(wv[i]); ctx.shadowBlur = 24;
        box(ctx, bx, floorY - 10 - hgt, bw, hgt, 6, t, seed + i, { fill: priceColor(wv[i]), stroke: null });
        ctx.restore();
    }
    box(ctx, -40, floorY, W + 80, H - floorY + 600, 0, t, seed + 50, { fill: '#4A2F6E' });
    for (let k = 0; k < 10; k++) {
        const fx = -100 + k * 140;
        inkLine(ctx, [[fx, floorY], [(fx - 540) * 2.2 + 540, H + 10]], t, seed + 60 + k, { color: '#3A2358', width: 3, amp: 0.6 });
    }
    inkLine(ctx, [[-20, floorY], [W + 20, floorY]], t, seed + 80, { width: 6 });
    for (let k = 0; k < 3; k++) {
        const fx = 540 + Math.sin(t * 1.3 + k * 1.7) * 330;
        ctx.save(); ctx.globalAlpha = 0.2 * (1 - dim); blob(ctx, fx, floorY + 90, 150, 34, t, seed + 90 + k, { fill: `rgb(${cols[(k + bi) % 4]})`, stroke: null }); ctx.restore();
    }
    if (dim > 0) { ctx.save(); ctx.globalAlpha = 0.4 * dim; ctx.fillStyle = '#1A1630'; ctx.fillRect(-200, -800, W + 400, H + 1600); ctx.restore(); }
}
// Stage curtains in screen space (they frame the picture while the camera moves inside).
function vfc_frame(ctx, t) { ctx.setTransform(1, 0, 0, 1, 0, 0); vp_curtains(ctx, t); }
const vfc_qTime = (q) => `${String(Math.floor(q / 4)).padStart(2, '0')}:${String((q % 4) * 15).padStart(2, '0')}`;
function vfc_zzz(ctx, t, x, y, t0, size = 40, a = 1) {
    for (let i = 0; i < 3; i++) {
        const zp = (((t - t0) * 0.8 + i / 3) % 1 + 1) % 1;
        setFont(ctx, size + zp * 26, { weight: 800 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.globalAlpha = Math.sin(zp * Math.PI) * a;
        ctx.lineWidth = 6; ctx.strokeStyle = INK; ctx.strokeText('Z', x + zp * 50, y - zp * 110); ctx.fillStyle = '#E9EEF5'; ctx.fillText('Z', x + zp * 50, y - zp * 110);
        ctx.globalAlpha = 1;
    }
}

// ---------- F1: "Mä elän vartin kerrallaan" party (170.06–173.15) ----------
vscene({
    name: 'vfc_bileet', start: 170.06, end: 173.15,
    draw(ctx, t) {
        const t0 = 170.06, vartin = word('vartin', 170.7).s;
        const downs = DOWNBEATS.filter((d) => d >= 170 && d < 173.2);
        const p = punch(t, [vartin, ...downs], 6);
        const back = ease.out(span(t, t0, t0 + 0.8));
        vbr_look(ctx, lerp(1.14, 1.0, back) * (1 + 0.035 * p), 540, lerp(1080, 960, back));
        ctx.translate(W / 2, H / 2); ctx.rotate(Math.sin(t * 2.1) * 0.012); ctx.translate(-W / 2, -H / 2);
        vfc_stage(ctx, t);
        // the disco ball drops in from the top on the first word
        fc_disco(ctx, t, 540, lerp(-200, 520, ease.back(span(t, t0, t0 + 0.4))), 72, 27010);
        // one big bar drops from the top, then splits into the four quarters as a staircase
        const split = ease.back(span(t, vartin, vartin + 0.3));
        const xs = [235, 395, 690, 850];
        if (t >= vartin) chartFloor(ctx, t, 200, 885, VFC_FLOOR, { ticks: FC_QK.map((q, i) => [xs[i], vfc_qTime(q)]), seed: 27020 });
        if (t < vartin) {
            const fall = ease.in(span(t, t0, t0 + 0.22));
            const land = t >= t0 + 0.22 ? Math.exp(-(t - t0 - 0.22) * 8) : 0;
            drawSa(ctx, 540, lerp(-700, VFC_FLOOR, fall), 230, 560, t, { price: 22.2, face: 'star', bob: beat.pulse(t) * 24, squash: land * 0.8 + beat.pulse(t) * 0.3, armsUp: 1, crown: true });
        } else FC_QK.forEach((q, i) => {
            const v = SONG.quarterDay.prices[q];
            const x = lerp(540, xs[i], split);
            const kick = (beat.index(t) + i) % 2 === 0;
            const hop = kick ? beat.pulse(t, 6) * 70 : 0;
            ctx.save(); ctx.translate(x, VFC_FLOOR); ctx.rotate(kick ? -0.07 * beat.pulse(t) : 0.05 * beat.pulse(t)); ctx.translate(-x, -VFC_FLOOR);
            drawSa(ctx, x, VFC_FLOOR, 124, 120 + v * 15, t, { price: v, tagScale: 0.85, face: i % 2 ? 'happy' : 'star', bob: hop, squash: hop / 150, armsUp: hop > 10 ? 1 : 0.2 });
            ctx.restore();
        });
        // Mä in front, disco point
        const bi = beat.index(t);
        drawMa(ctx, 540, 1420, 1.2, t, {
            bob: beat.pulse(t) * 26, eyes: 'closed', mouth: 'open', blush: 1, lean: bi % 2 ? 0.07 : -0.07,
            armR: bi % 2 ? [-1.25, -0.2] : [1.3, 0.2], armL: bi % 2 ? [1.3, 0.2] : [-1.25, -0.2],
        });
        // confetti cannons on the floor shoot up the whole height of the frame on "vartin"
        for (const side of [-1, 1]) { const x = side < 0 ? 200 : 880; box(ctx, x - 40, 1290, 80, 80, 10, t, 27030 + side, { fill: '#3E3460' }); blob(ctx, x, 1290, 30, 16, t, 27032 + side, { fill: '#16202E' }); }
        if (t >= vartin) for (let i = 0; i < 46; i++) {
            const r = rng(27040 + i), side = i % 2 ? 1 : -1, tt = t - vartin - r() * 0.2;
            if (tt < 0) continue;
            const vx = side * -(80 + r() * 380), vy = -(1500 + r() * 800);
            const x = (side < 0 ? 200 : 880) + vx * tt, y = 1290 + vy * tt + 800 * tt * tt;
            if (y > H + 40) continue;
            ctx.save(); ctx.translate(x, y); ctx.rotate(tt * 8 + i); ctx.fillStyle = [C.gold, C.low, '#F0607A', '#7FD8F0'][i % 4]; ctx.fillRect(-11, -6, 22, 12); ctx.restore();
        }
        fc_confetti(ctx, t, 36, 27100);
        sfx(ctx, 'POKS!', 540, 700, 140, vartin, t, { color: C.high });
        sfx(ctx, 'PAM!', 260, 900, 110, vartin + 0.05, t, { color: C.gold, rot: 0.15 });
        sfx(ctx, 'PAM!', 800, 860, 110, vartin + 0.12, t, { color: C.gold, rot: -0.15 });
        vfc_frame(ctx, t);
        flash(ctx, (1 - span(t, t0, t0 + 0.3)) * 0.7);
    },
});

// ---------- F2: "pyykit pyörii kolmelta, kun muut nukkuu vaan" (173.15–177.48) ----------
vscene({
    name: 'vfc_pyykit', start: 173.15, end: 177.48,
    draw(ctx, t) {
        const t0 = 173.15, kolmelta = word('kolmelta', 174.2).s, muut = word('muut', 175.1).s, vaan = word('vaan', 176.5).s;
        const downs = DOWNBEATS.filter((d) => d >= 173 && d < 177.5);
        // close on the washer, tilt up to the moon on "muut", back down for the spin
        const up = ease.inOut(span(t, muut - 0.45, muut + 0.1)) * (1 - ease.inOut(span(t, vaan - 0.5, vaan)));
        const z = lerp(1.14, 1.04, ease.out(span(t, t0, t0 + 1.0))) + 0.03 * punch(t, downs, 6);
        vbr_look(ctx, z, lerp(500, 560, up), lerp(1020, 860, up));
        vfc_stage(ctx, t, { wall: SONG.quarterDay.prices.slice(6, 20) });
        fc_disco(ctx, t, 300, 470, 60, 27200);
        // a cardboard moon in a nightcap comes down on a rope: everybody else is asleep
        if (t >= muut - 0.25) {
            const dn = ease.back(span(t, muut - 0.25, muut + 0.35));
            const my = lerp(-200, 560, dn);
            inkLine(ctx, [[760, -400], [760, my - 70]], t, 27210, { width: 4, color: '#D8CBB4' });
            br_moon(ctx, 760 + Math.sin(t * 2) * 12, my, 70, t, 27211);
            vfc_zzz(ctx, t, 860, my - 40, muut, 34, dn);
        }
        const wx = 360, wy = 1380, ws = 1.0;
        const bi = beat.index(t);
        const spinMode = t >= vaan;
        const whole = spinMode ? ease.inOut(span(t, vaan, vaan + 0.8)) * Math.PI * 2 : 0;
        const hop = beat.pulse(t, 6) * 28;
        fc_washer(ctx, wx, wy, ws, t, {
            bob: hop, squash: beat.pulse(t, 6) * 0.6, rot: whole + (spinMode ? 0 : (bi % 2 ? 0.06 : -0.06)),
            spin: (t - t0) * (spinMode ? 16 : 6), display: '03:00', lit: t >= kolmelta ? Math.floor(t * 3) % 2 === 0 : true,
            armL: bi % 2 ? [-1.0, -0.5] : [0.4, -1.0], armR: [0.1, 0.1], seed: 27300,
        });
        // the night quarters dance on top of the washer (they fly off during the spin)
        const fly = ease.in(span(t, vaan, vaan + 0.5));
        for (let k = 0; k < 4; k++) {
            const v = SONG.quarterDay.prices[12 + k];
            const h2 = (bi + k) % 2 ? beat.pulse(t, 6) * 34 : 0;
            const x = wx - 114 + k * 76 + fly * (k - 1.5) * 160, y = wy - hop - 440 * ws - 6 - fly * 160 + (1 - Math.abs(1 - 2 * fly)) * -60;
            drawSa(ctx, x, y, 58, 64 + v * 9, t, { price: v, tagScale: 0.5, face: 'happy', bob: h2, legs: false, armsUp: h2 > 5 || fly > 0 ? 1 : 0, label: fly > 0.1 ? null : undefined });
        }
        // Mä dances with the washer, holding its hand
        drawMa(ctx, 730, 1410, 1.18, t, {
            ...fc_dancePose(t), armL: [2.75, 0.2], look: -1, eyes: spinMode ? 'star' : 'closed',
            lean: spinMode ? Math.sin((t - vaan) * 10) * 0.12 : (bi % 2 ? -0.05 : 0.05),
        });
        fc_confetti(ctx, t, 30, 27220, -99, 0.8);
        sfx(ctx, 'DING!', 640, 1060, 96, kolmelta, t, { color: '#7CF2B6', rot: 0.12 });
        downs.forEach((d, i) => sfx(ctx, 'SURR', 250 + (i % 2) * 80, 1200, 84, d, t, { color: '#BFE3FF', rot: i % 2 ? 0.1 : -0.1, dur: 0.5 }));
        sfx(ctx, 'LINKOUS!', 520, 760, 118, vaan + 0.1, t, { color: C.gold, rot: -0.1, dur: 0.9 });
        vfc_frame(ctx, t);
    },
});

// ---------- F3: "Varaaja kuumaksi, kun hinta painuu nollaan" (177.48–180.93) ----------
// Mä dances on top of the varaaja; the camera comes down to Sä sinking to zero at its side.
vscene({
    name: 'vfc_varaaja', start: 177.48, end: 180.93,
    draw(ctx, t) {
        const t0 = 177.48, kuum = word('kuumaksi', 178.07).s, painuu = word('painuu', 179.36).s, nollaan = word('nollaan', 179.89).s;
        const beats = BEATS.filter((b) => b >= t0 && b < 180.93);
        const dn = ease.inOut(span(t, painuu - 0.5, painuu + 0.2));
        vbr_look(ctx, lerp(1.1, 1.0, dn) * (1 + 0.03 * punch(t, DOWNBEATS.filter((d) => d >= 177 && d < 181), 6)), lerp(500, 540, dn), lerp(890, 965, dn));
        vfc_stage(ctx, t, { wall: SONG.quarterDay.prices.slice(84, 96).concat(SONG.quarterDay.prices.slice(0, 2)) });
        fc_disco(ctx, t, 820, 470, 58, 27400);
        const heat = ease.inOut(span(t, t0 + 0.1, nollaan + 0.4));
        const thumb = ease.back(span(t, kuum, kuum + 0.25));
        const vx = 400, vy = 1390, vs = 1.04, bob = beat.pulse(t, 6) * 16;
        fc_varaaja(ctx, vx, vy, vs, t, { heat: lerp(0.15, 1, heat), thumb, bob, squash: beat.pulse(t, 6) * 0.5, mouth: t >= kuum ? 'open' : 'smile', steam: 0.3 + heat * 0.5, seed: 27410 });
        // Mä on top of the tank, warming her socks, then cheering at zero
        const cheer = t >= nollaan;
        const topY = vy - bob - 548 * vs;
        drawMa(ctx, vx - 10, topY, 0.8, t, cheer ? { ...fc_dancePose(t), eyes: 'star', armL: [-1.2, -0.3], armR: [-1.2, -0.3] }
            : t >= kuum ? { ...fc_dancePose(t), eyes: 'closed', mouth: 'smile' } : { ...fc_dancePose(t), look: 1 });
        // Sä sinks to almost nothing on "painuu nollaan"
        const sx = 800, sy = VFC_FLOOR;
        chartFloor(ctx, t, 690, 910, sy, { ticks: [[705, '02:45'], [895, '03:15']], values: [3.3, 3.1, 3.4, 3.5], barW: 44, gap: 12, skip: [2], seed: 27450 });
        const sink = ease.inOut(span(t, painuu, nollaan + 0.1));
        drawSa(ctx, sx, sy, 150, lerp(320, 36, sink), t, {
            price: lerp(6, 0.1, sink), face: sink > 0.9 ? 'happy' : 'dots', bob: sink < 0.05 ? beat.pulse(t) * 12 : 0,
            squash: t >= nollaan + 0.1 ? Math.exp(-(t - nollaan - 0.1) * 6) * 0.7 : 0, armsUp: sink > 0.9 ? 1 : 0.2,
        });
        beats.forEach((b, i) => { if (i % 2 === 0) sfx(ctx, 'BLUB', i % 4 ? 660 : 290, i % 4 ? 640 : 690, 76, b, t, { color: '#F4F1EA', rot: i % 4 ? 0.1 : -0.1, dur: 0.45 }); });
        sfx(ctx, 'SIH!', 640, 800, 90, kuum + 0.1, t, { color: '#FFFFFF', rot: 0.1, dur: 0.6 });
        sfx(ctx, 'PLUMPS!', 690, 1060, 100, nollaan + 0.1, t, { color: C.low, rot: -0.1 });
        fc_confetti(ctx, t, 30, 27460, -99, 0.8);
        vfc_frame(ctx, t);
    },
});

// ---------- F4: "Home Assistant valvoo, kun mä nukahdan" (180.93–184.34) ----------
// Mä dances on top of a speaker tower while the house robot DJs; she yawns and flops asleep on it.
function vfc_speaker(ctx, x, y, w, h, t, seed) {
    box(ctx, x, y, w, h, 12, t, seed, { fill: '#2B2440' });
    const p = beat.pulse(t, 6);
    for (const [cy, r] of [[y + h * 0.3, Math.min(w, h) * 0.2], [y + h * 0.68, Math.min(w, h) * 0.3]]) {
        blob(ctx, x + w / 2, cy, r * (1 + p * 0.12), r * (1 + p * 0.12), t, seed + Math.round(cy), { fill: '#4A3F70' });
        blob(ctx, x + w / 2, cy, r * 0.35, r * 0.35, t, seed + Math.round(cy) + 1, { fill: '#16202E' });
    }
}
vscene({
    name: 'vfc_dj', start: 180.93, end: 184.34,
    draw(ctx, t) {
        const t0 = 180.93, valvoo = word('valvoo', 182.03).s, nukahdan = word('nukahdan', 182.87).s;
        const downs = DOWNBEATS.filter((d) => d >= 180.8 && d < 184.4);
        const asleep = t >= nukahdan;
        const settle = ease.inOut(span(t, nukahdan, nukahdan + 0.9));
        vbr_look(ctx, lerp(1.14, 1.03, ease.out(span(t, t0, t0 + 0.7))) * (1 + 0.03 * punch(t, downs, 6)), lerp(560, 520, settle), lerp(950, 990, settle));
        const bi = Math.max(0, beat.index(t));
        const qs = SONG.quarterDay.prices;
        const qv = qs[(bi * 7) % 96];
        vfc_stage(ctx, t, { wall: Array.from({ length: 14 }, (_, i) => qs[(bi * 7 + i * 3) % 96]) });
        fc_disco(ctx, t, 740, 480, 60, 27500);
        // the speaker tower
        vfc_speaker(ctx, 180, 1080, 260, 270, t, 27510);
        vfc_speaker(ctx, 200, 870, 220, 210, t, 27520);
        // the robot DJ behind its deck, eye in the colour of the current quarter
        const scratch = beat.phase(t) < 0.5;
        fc_robot(ctx, 690, 1180, 1.2, t, {
            phones: true, eye: priceColor(qv), bob: beat.pulse(t) * 14,
            armL: scratch ? [0.9, -0.9] : [0.6, -0.5], armR: bi % 2 ? [0.6, -0.6] : [-0.9, -0.4], mouth: t >= valvoo && t < valvoo + 0.6 ? 'open' : 'smile', seed: 27530,
        });
        ctx.save(); ctx.translate(690, 1215); ctx.scale(0.86, 0.86); fc_deck(ctx, 0, 0, t, 27560); ctx.restore();
        // Mä on top of the tower: dancing -> yawning -> flops down asleep
        const tx = 310, ty = 870;
        if (!asleep) {
            const yawn = t >= valvoo;
            drawMa(ctx, tx, ty, 0.92, t, yawn ? { armL: [-1.2, -0.3], armR: [-1.2, -0.3], eyes: 'closed', mouth: 'o', look: 1, tilt: 0.1 } : { ...fc_dancePose(t), look: 1 });
        } else {
            const drop = ease.out(span(t, nukahdan, nukahdan + 0.3));
            ctx.save(); ctx.translate(lerp(tx, 215, drop), lerp(ty, ty - 50, drop)); ctx.rotate(Math.PI / 2 * drop);
            drawMa(ctx, 0, 0, 0.8, t, { armL: [1.4, 0.4], armR: [1.0, -1.9], eyes: 'closed', mouth: 'smile', blush: 1 });
            ctx.restore();
            vfc_zzz(ctx, t, 440, 740, nukahdan, 40);
        }
        downs.forEach((d, i) => sfx(ctx, i % 2 ? "WIKI!" : "WAKA!", 720, 600 + (i % 2) * 70, 96, d, t, { color: '#7FD8F0', rot: i % 2 ? 0.12 : -0.12, dur: 0.5 }));
        sfx(ctx, 'HAUK…', 470, 480, 84, valvoo + 0.1, t, { color: '#FFFFFF', rot: 0.1, dur: 0.7 });
        sfx(ctx, 'PLUMPS', 400, 640, 84, nukahdan + 0.15, t, { color: C.gold, rot: -0.1, dur: 0.5 });
        fc_confetti(ctx, t, 30, 27570, -99, 0.8);
        vfc_frame(ctx, t);
    },
});

// ---------- F5: "Kun hinta menee miinukselle, mulle maksetaan" (184.34–188.58) ----------
// The stage floor is the chart axis: Sä flips below it, and coins shoot up from under the floor
// into the wool sock that Mä holds high; then it rains coins from the top.
vscene({
    name: 'vfc_kolikot', start: 184.34, end: 188.58,
    draw(ctx, t) {
        const t0 = 184.34, miinus = word('miinukselle', 185.48).s, mulle = word('mulle', 186.36).s, maks = word('maksetaan', 187.12).s;
        const zoomIn = ease.out(span(t, miinus - 0.05, miinus + 0.3)) * (1 - ease.inOut(span(t, mulle - 0.1, mulle + 0.5)));
        const fy = 1160;
        vbr_look(ctx, 1.02 + 0.2 * zoomIn + 0.03 * punch(t, DOWNBEATS.filter((d) => d >= 184 && d < 188.6), 6), lerp(540, 680, zoomIn), lerp(960, 1130, zoomIn));
        vfc_stage(ctx, t, { wall: SONG.quarterDay.prices.slice(0, 14), floorY: fy });
        fc_disco(ctx, t, 540, 470, 58, 27600);
        // a cutaway under the floor: where the coins come from
        ctx.save(); ctx.globalAlpha = 0.5; box(ctx, 560, fy + 6, 300, 300, 18, t, 27610, { fill: '#2A1A44', stroke: null }); ctx.restore();
        const sx = 710;
        chartFloor(ctx, t, 570, 860, fy, { ticks: [[595, '13:00'], [835, '14:00']], values: [0.8, 0.4, 0.1, -0.2, 0.3, 0.6], barW: 40, gap: 9, skip: [3], seed: 27620 });
        const flip = ease.back(span(t, miinus, miinus + 0.3));
        if (t < miinus) drawSa(ctx, sx, fy, 140, 200, t, { price: lerp(1.5, 0.3, span(t, t0, miinus)), face: 'happy', bob: beat.pulse(t) * 14, armsUp: 0.4 });
        else vbr_saNeg(ctx, sx, fy, 160, lerp(40, 190, flip), t, { price: -0.5, face: 'star', armsUp: 1, tagScale: 0.95, tagDx: 70 });
        // Mä holds the sock high above her head
        const mx = 300, my = 1190, ms = 1.18, bob = beat.pulse(t) * 10;
        const arms = { armL: [-0.9, -0.5], armR: [-0.6, -0.9] };
        const rh = br_maHand(mx, my, ms, arms.armR, 1, bob);
        const coinsIn = BEATS.filter((b) => b >= mulle && b <= t).length;
        const sockS = 1.4 + Math.min(coinsIn, 8) * 0.06;
        const sockX = rh[0] + 22, sockY = rh[1] + 4; // held up like a cup: the heel in her hand, the opening on top
        drawMa(ctx, mx, my, ms, t, { ...arms, bob, eyes: t >= mulle ? 'star' : 'wide', mouth: t >= mulle ? 'open' : 'o', blush: 1, look: 1 });
        drawSock(ctx, sockX, sockY, 0, sockS, t, 27630);
        blob(ctx, rh[0], rh[1], 17 * ms, 17 * ms, t, 27631, { fill: C.skin });
        // coins burst out from under the floor below the negative bar and arc up into the sock
        const target = [sockX - 10, sockY - 92 * sockS];
        if (t >= mulle - 0.2) for (let i = 0; i < 24; i++) {
            const st = mulle - 0.2 + i * 0.09, dur = 0.8;
            if (t < st || t > st + dur) continue;
            const q = span(t, st, st + dur), r = rng(27640 + i);
            const x0 = sx + (r() - 0.5) * 100, y0 = fy + 230;
            const x = lerp(x0, target[0] + (r() - 0.5) * 40, q), y = lerp(y0, target[1], ease.out(q)) - Math.sin(q * Math.PI) * (160 + r() * 120);
            fc_coin(ctx, x, y, 24, t * 9 + i, t, 27670 + i);
        }
        if (t >= maks) for (let i = 0; i < 18; i++) {
            const r = rng(27700 + i), tt = t - maks - r() * 0.6; if (tt < 0) continue;
            fc_coin(ctx, 170 + r() * 740, -100 + tt * (700 + r() * 400), 20, t * 8 + i, t, 27720 + i);
        }
        BEATS.filter((b) => b >= mulle && b < 188.6).forEach((b, i) => sfx(ctx, 'KLING!', target[0] + (i % 2 ? 230 : 180), target[1] + 90 + (i % 2) * 90, 84, b, t, { color: C.gold, rot: i % 2 ? 0.14 : -0.14, dur: 0.45 }));
        sfx(ctx, 'FLIP!', sx, 900, 110, miinus, t, { color: C.low, rot: 0.1 });
        fc_confetti(ctx, t, 26, 27740, -99, 0.7);
        vfc_frame(ctx, t);
    },
});

// ---------- F6a: "(paitsi siirto ja vero) – mä elän…" (188.58–191.55) ----------
// SIIRTO drops in from the top, VERO marches in; party hats drop onto them and they join the dance.
vscene({
    name: 'vfc_byrokraatit', start: 188.58, end: 191.55,
    draw(ctx, t) {
        const siirto = word('siirto', 188.95).s, vero = word('vero', 189.86).s, ma = word('mä', 190.86).s;
        const party = t >= ma;
        const land = siirto + 0.25;
        const thud = t >= land ? Math.exp(-(t - land) * 9) : 0;
        const sh = shake(t, thud * 14, 27800);
        vbr_look(ctx, 1.03 + 0.04 * punch(t, [vero, ma], 6) + (party ? 0.02 * beat.pulse(t) : 0), 540 - sh.x, 970 - sh.y);
        vfc_stage(ctx, t, { wall: party ? undefined : Array(14).fill(25), dim: party ? 0 : 1 });
        fc_disco(ctx, t, 300, 480, 58, 27810);
        const bi = beat.index(t);
        const hat = ease.out(span(t, ma, ma + 0.35));
        const drop = ease.in(span(t, siirto - 0.1, land));
        fc_pylon(ctx, 720, lerp(-300, 1400, drop), 1.28, t, {
            mood: party ? 'party' : 'stern', hat, bob: party ? beat.pulse(t) * 20 : thud * -20,
            armL: party ? (bi % 2 ? [-1.1, -0.3] : [0.3, -1.3]) : [2.6, 0.4], armR: party ? (bi % 2 ? [0.3, -1.3] : [-1.1, -0.3]) : [1.3, 0.2], lean: party ? (bi % 2 ? 0.05 : -0.05) : 0, seed: 27820,
        });
        const vIn = ease.out(span(t, vero - 0.15, vero + 0.35));
        fc_vero(ctx, lerp(-250, 230, vIn), 1400, 1.12, t, {
            mood: party ? 'party' : 'stern', hat, bob: party ? beat.pulse(t) * 18 : 0,
            armL: party ? (bi % 2 ? [-1.0, -0.4] : [0.3, -1.3]) : [1.3, 0.1], armR: party ? (bi % 2 ? [-1.2, -0.2] : [-0.6, -0.8]) : (t >= vero + 0.3 ? [0.1, -0.2] : [0.6, -1.4]),
            lean: party ? (bi % 2 ? -0.05 : 0.05) : 0, seed: 27850,
        });
        // Mä hugs her fat sock: worried, then relieved and dancing
        const mx = 470, my = 1430, ms = 1.12;
        drawMa(ctx, mx, my, ms, t, party ? { ...fc_dancePose(t), eyes: 'star' } : { armL: [2.0, 0.9], armR: [1.0, 0.9], eyes: 'wide', mouth: 'wavy', shiver: 6, look: t >= vero ? -1 : 1 });
        if (!party) drawSock(ctx, mx + 34, my - 45 * ms, 0.1, 1.7, t, 27880);
        else drawSock(ctx, 560, 1440, 0.3, 1.5, t, 27880);
        if (party) for (let i = 0; i < 6; i++) fc_coin(ctx, 560 + Math.sin(t * 4 + i) * 110, 1100 - ((t - ma) * 300 + i * 50) % 300, 18, t * 7 + i, t, 27890 + i);
        sfx(ctx, 'TÖMPS', 680, 560, 110, land, t, { color: '#C9D1DA', rot: 0.1, dur: 0.55 });
        sfx(ctx, 'LEIMA!', 340, 780, 110, vero + 0.35, t, { color: C.high, rot: -0.12, dur: 0.6 });
        sfx(ctx, 'JEE!', 540, 640, 150, ma + 0.05, t, { color: C.gold, rot: -0.08, dur: 0.8 });
        if (party) fc_confetti(ctx, t, 50, 27900, ma);
        vfc_frame(ctx, t);
    },
});

// ---------- F6b: "…vartin kerrallaan" group pose (191.55–195.42) ----------
// The whole cast on a three-tier riser, stacked up the tall frame: Kiinteä asleep, the robot DJ
// and the varaaja at the top; VERO, the washer and SIIRTO in the middle; Mä, the sock and the four
// quarters in front. The camera starts close on Mä and pulls back and up to reveal the pyramid.
vscene({
    name: 'vfc_loppukuva', start: 191.55, end: 195.42,
    draw(ctx, t) {
        const t0 = 191.55, kerr = word('kerrallaan', 192.0).s;
        const downs = DOWNBEATS.filter((d) => d >= 191.5 && d < 195.5);
        const back = ease.inOut(span(t, t0, t0 + 1.1));
        const push = ease.inOut(span(t, kerr + 0.8, 195.42));
        vbr_look(ctx, lerp(1.6, 1.0, back) * lerp(1, 1.05, push) * (1 + 0.03 * punch(t, downs, 5)), lerp(380, 540, back), lerp(1180, 950, back) + lerp(0, 20, push));
        vfc_stage(ctx, t, { floorY: 1340 });
        fc_disco(ctx, t, 540, 470, 56, 28000);
        const bi = beat.index(t), pose = fc_dancePose(t);
        const up = t >= kerr;
        const hb = beat.pulse(t) * 10;
        // top tier
        box(ctx, 130, 800, 820, 600, 10, t, 28010, { fill: '#5B3A7A' });
        inkLine(ctx, [[130, 830], [950, 830]], t, 28011, { color: '#4A2F6E', width: 4 });
        br_kiintea(ctx, 155, 800, 300, 58, t, { face: 'sleep', zzz: true, tagScale: 0.62, seed: 28020 });
        fc_robot(ctx, 600, 800, 0.62, t, { phones: true, eye: priceColor(SONG.quarterDay.prices[(bi * 7) % 96]), bob: hb, armL: bi % 2 ? [-1, -0.4] : [0.6, -0.6], armR: bi % 2 ? [0.6, -0.6] : [-1, -0.4], seed: 28040 });
        ctx.save(); ctx.translate(600, 820); ctx.scale(0.5, 0.5); fc_deck(ctx, 0, 0, t, 28060); ctx.restore();
        fc_varaaja(ctx, 850, 800, 0.44, t, { heat: 1, thumb: 1, bob: hb, mouth: 'open', steam: 0.7, seed: 28070 });
        // middle tier
        box(ctx, 110, 1100, 860, 300, 10, t, 28100, { fill: '#6A4690' });
        inkLine(ctx, [[110, 1130], [970, 1130]], t, 28101, { color: '#5B3A7A', width: 4 });
        fc_vero(ctx, 225, 1100, 0.7, t, { mood: 'party', hat: 1, bob: beat.pulse(t) * 14, armL: up ? [-1.1, -0.3] : [0.3, -1.3], armR: bi % 2 ? [-1.2, -0.2] : [-0.6, -0.8], lean: bi % 2 ? -0.05 : 0.05, seed: 28110 });
        fc_washer(ctx, 500, 1100, 0.56, t, { bob: beat.pulse(t, 6) * 16, squash: beat.pulse(t, 6) * 0.5, spin: t * 8, rot: bi % 2 ? 0.07 : -0.07, armL: [-1.1, -0.3], armR: up ? [-1.1, -0.3] : [0.4, -1.0], seed: 28140 });
        fc_pylon(ctx, 790, 1102, 0.62, t, { mood: 'party', hat: 1, bob: beat.pulse(t) * 14, armL: up ? [-1.1, -0.3] : [0.3, -1.3], armR: bi % 2 ? [-1.1, -0.3] : [0.3, -1.3], lean: bi % 2 ? 0.04 : -0.04, seed: 28180 });
        // front row
        chartFloor(ctx, t, 520, 880, 1395, { seed: 28220 });
        FC_QK.forEach((q, i) => {
            const v = SONG.quarterDay.prices[q];
            const hop = (bi + i) % 2 === 0 ? beat.pulse(t, 6) * 44 : 0;
            drawSa(ctx, 545 + i * 105, 1395, 84, (100 + v * 9) * 0.82, t, { price: v, tagScale: 0.62, face: i % 2 ? 'happy' : 'star', bob: hop, squash: hop / 130, armsUp: up || hop > 8 ? 1 : 0.3 });
        });
        drawSock(ctx, 165, 1420, -0.3, 1.1, t, 28240);
        drawMa(ctx, 330, 1430, 1.08, t, { ...pose, eyes: 'star', armL: up ? [-1.25, -0.3] : pose.armL, armR: up ? [-1.25, -0.3] : pose.armR });
        fc_confetti(ctx, t, 90, 28260);
        downs.forEach((d, i) => sfx(ctx, ['JEE!', 'HEI!', 'JEE!', 'HEI!'][i % 4], [300, 760, 420, 640][i % 4], [560, 600, 660, 520][i % 4], 104, d, t, { color: [C.gold, C.low, '#F0607A', '#7FD8F0'][i % 4], rot: i % 2 ? 0.12 : -0.12, dur: 0.5 }));
        vfc_frame(ctx, t);
        flash(ctx, span(t, 195.1, 195.42));
    },
});
