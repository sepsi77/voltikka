// Vertical bridge 154.45–170.06 s (the story is in scenes/bridge.js): a love song on a snowy hill
// under a tall aurora sky. The camera drifts and tilts instead of punching.
// B1 the moon comes down from the sky into Mä's hands and goes to Sä, a sauna pops out;
// B2 Sä throws three gifts up out of the frame, they drop back and stack: 0, −, and a peak that
//    shoots up tall and pokes Mä; B3 Kiinteä slides in along the floor and rises like a drawbridge
//    to lift the ring to Mä's face, gets a no and drops back to sleep; B4 the aurora draws a tall
//    price chart with Kiinteä as the flat line and the average glowing below it, then the camera
//    comes down to the couple hugging.
// Seeds 25000–25999. Reuses the 16:9 bridge props (br_moon, br_sauna, br_gift, br_ring,
// br_kiintea, br_plaster, br_blush, br_aurora, BR_SERIES/BR_MEAN/BR_FIXED) and heart().

// Look at world point (px, py) with zoom z (the point lands in the frame centre).
function vbr_look(ctx, z, px, py) { ctx.translate(W / 2, H / 2); ctx.scale(z, z); ctx.translate(-px, -py); }

function vbr_stars(ctx, t, y0, y1, seed = 25001, n = 160) {
    const r = rng(seed);
    for (let i = 0; i < n; i++) {
        const x = r() * W, y = y0 + r() * (y1 - y0), s = 1.5 + r() * 3;
        ctx.globalAlpha = 0.35 + 0.65 * Math.abs(Math.sin(t * (0.8 + r()) + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(x, y, s, s);
    }
    ctx.globalAlpha = 1;
}
// The night hill for the tall frame: far hills with spruces, then our snowy hill from y down.
function vbr_hill(ctx, t, y, seed = 25020) {
    shape(ctx, [[-60, H + 700], [-60, y - 100], [180, y - 180], [430, y - 115], [700, y - 200], [900, y - 125], [W + 60, y - 170], [W + 60, H + 700]], t, seed, { fill: '#2B3F6E', amp: 1 });
    for (const [x, s] of [[70, 1.1], [160, 0.8], [600, 0.65], [940, 0.9], [1020, 1.15]]) {
        const by = y - 115 + (x % 40);
        for (let k = 0; k < 3; k++) shape(ctx, [[x - 46 * s + k * 9 * s, by - k * 44 * s], [x, by - (k + 1.6) * 52 * s], [x + 46 * s - k * 9 * s, by - k * 44 * s]], t, seed + x + k, { fill: '#1F4A45', width: 4, amp: 0.8 });
    }
    shape(ctx, [[-60, H + 700], [-60, y + 40], [200, y + 6], [540, y - 10], [860, y], [W + 60, y + 36], [W + 60, H + 700]], t, seed + 1, { fill: '#E7EEF7', amp: 1 });
    ctx.save(); ctx.globalAlpha = 0.5;
    blob(ctx, 300, y + 170, 300, 50, t, seed + 2, { fill: '#C9D6EA', stroke: null });
    blob(ctx, 820, y + 260, 330, 60, t, seed + 3, { fill: '#C9D6EA', stroke: null });
    ctx.restore();
}
function vbr_backdrop(ctx, t) { ctx.drawImage(wash('vbr-night', '#121C3A', ['#1D3366', '#2B2A63', '#14284A', '#3A2C6A']), 0, 0); }
// Sä below the chart axis, its tag at the left of the bar (the right column is the platform's buttons).
function vbr_saNeg(ctx, x, y, w, h, t, o = {}) {
    ctx.save(); ctx.translate(x, y); ctx.scale(1, -1);
    drawSa(ctx, 0, 0, w, h, t, { ...o, price: null, color: o.color ?? priceColor(o.price), label: null, legs: false });
    ctx.restore();
    priceTag(ctx, x - w / 2 - (o.tagDx ?? 90), y + Math.min(h, 120) * 0.5 + 34, o.label ?? `${formatPrice(o.price)} snt`, t, o.tagScale ?? 1);
}
function vbr_hearts(ctx, t, s0, n, x, y0, y1, seed, { every = 0.3, dur = 1.8, spread = 80 } = {}) {
    for (let i = 0; i < n; i++) {
        const st = s0 + i * every; if (t < st) continue;
        const p = span(t, st, st + dur); if (p >= 1) continue;
        ctx.save(); ctx.globalAlpha = 1 - p;
        heart(ctx, x + Math.sin(i * 2.3) * spread + Math.sin(t * 3 + i) * 18, lerp(y0, y1, p), 20 + (i % 3) * 7, t, seed + i);
        ctx.restore();
    }
}

// ---------- B1: "Mä annoin sulle mun yöt ja mun saunavuorot" (154.45–157.81) ----------
vscene({
    name: 'vbr_lahjat', start: 154.45, end: 157.81,
    draw(ctx, t) {
        const t0 = 154.45, annoin = word('annoin', 154.6).s, yot = word('yöt', 155.9).s, sauna = word('saunavuorot', 156.7).s;
        // start up in the sky with the moon, tilt down to the hill as Mä reaches for it
        const down = ease.inOut(span(t, t0, annoin + 0.9));
        const drift = span(t, t0, 157.81);
        vbr_backdrop(ctx, t);
        vbr_look(ctx, lerp(1.0, 1.06, ease.inOut(drift)), 540 + lerp(-20, 20, drift), lerp(700, 1000, down));
        vbr_stars(ctx, t, -400, 1150);
        br_aurora(ctx, t, 1, 240);
        br_aurora(ctx, t + 3, 0.6, 520);
        vbr_hill(ctx, t, 1340);
        const mx = 280, my = 1370, ms = 1.3, sx = 790, sy = 1350;
        chartFloor(ctx, t, 700, 880, sy, { ticks: [[715, '22:00'], [865, '02:00']], seed: 25040 });
        // the moon: in the sky -> down into Mä's hands on "yöt" -> over to Sä
        const handsMid = [mx, my - ms * 432];
        const toMa = ease.inOut(span(t, annoin + 0.1, yot));
        const toSa = ease.inOut(span(t, yot + 0.25, sauna - 0.05));
        const sky = [740, 520], above = [700, 930 + Math.sin(t * 2.2) * 12];
        const mp = toSa > 0
            ? [lerp(handsMid[0], above[0], toSa), lerp(handsMid[1], above[1], toSa) - Math.sin(toSa * Math.PI) * 160]
            : [lerp(sky[0], handsMid[0], toMa), lerp(sky[1], handsMid[1], ease.in(toMa))];
        const moonR = lerp(84, 58, Math.max(toMa, toSa));
        // Sä: a low night price, delighted
        const got = t >= sauna - 0.05;
        const saBob = beat.pulse(t, 4) * 8 + (got ? Math.sin(t * 6) * 4 : 0);
        drawSa(ctx, sx, sy, 170, 240, t, {
            price: 4.2, face: t >= yot + 0.6 ? 'star' : 'happy', bob: saBob, armsUp: toSa > 0.7 ? 1 : 0.3, look: -4,
            squash: got ? Math.exp(-(t - sauna + 0.05) * 6) * 0.4 : 0,
        });
        if (t >= yot + 0.6) br_blush(ctx, sx, sy - saBob - 240 + 75, 170, t, 25050, 0.7);
        br_moon(ctx, mp[0], mp[1], moonR, t, 25060, { sleepy: toMa < 0.95 || toSa > 0.95 });
        // the sauna pops out from behind her back on "saunavuorot", then hops down between them
        if (t >= sauna - 0.1) {
            const pop = ease.back(span(t, sauna - 0.1, sauna + 0.2));
            const give = ease.inOut(span(t, sauna + 0.45, sauna + 0.95));
            const hx = lerp(mx + 170, 545, give), hy = lerp(my - 260, 1395, give) - Math.sin(give * Math.PI) * 260;
            br_sauna(ctx, hx, hy, lerp(0.25, lerp(0.95, 1.05, give), pop), t, 25070, give);
        }
        const giving = t >= sauna - 0.1 && t < sauna + 0.6;
        const reach = t >= annoin && t < sauna;
        const armUp = [-1.3, -0.4];
        const pose = giving ? { armL: [2.5, 0.4], armR: [0.25, -0.5] }
            : reach && toSa < 0.5 ? { armL: armUp, armR: armUp } : { armL: [1.0, -1.7], armR: [1.0, -1.7] };
        drawMa(ctx, mx, my, ms, t, {
            ...pose, look: 1, blush: 1, eyes: t >= yot + 0.3 && !giving ? 'closed' : t < annoin + 0.3 ? 'wide' : 'dot',
            mouth: giving ? 'open' : 'smile', bob: beat.pulse(t, 4) * 6, tilt: 0.06 * Math.sin(t * 2.2),
        });
        vbr_hearts(ctx, t, yot + 0.5, 7, sx - 40, 1000, 560, 25080, { every: 0.3, spread: 90 });
        sfx(ctx, 'PLING!', 470, 640, 100, yot, t, { color: '#F7EBC0', rot: -0.1, dur: 0.8 });
        sfx(ctx, 'SIH!', 640, 1060, 100, sauna + 0.95, t, { color: '#FFFFFF', rot: 0.12, dur: 0.8 });
    },
});

// ---------- B2: "sä annoit mulle nollat, miinukset ja huiput" (157.81–161.62) ----------
vscene({
    name: 'vbr_paketit', start: 157.81, end: 161.62,
    draw(ctx, t) {
        const t0 = 157.81, sa = word('sä', 157.8).s, nollat = word('nollat', 158.9).s, miinus = word('miinukset', 159.45).s, huiput = word('huiput', 160.7).s;
        const poke = t >= huiput ? Math.exp(-(t - huiput) * 6) : 0;
        const sh = shake(t, poke * 12, 25100);
        // the camera follows the gifts: up when Sä throws them out of the frame, down when they drop back
        const up = ease.inOut(span(t, sa + 0.05, sa + 0.45)) * (1 - ease.inOut(span(t, sa + 0.6, nollat - 0.1)));
        const drift = span(t, t0, 161.62);
        vbr_backdrop(ctx, t);
        vbr_look(ctx, lerp(1.06, 1.02, drift), 540 + lerp(-15, 15, drift) - sh.x, lerp(1010, 880, up) - sh.y);
        vbr_stars(ctx, t, -300, 1150, 25101);
        br_aurora(ctx, t, 0.85, 300);
        vbr_hill(ctx, t, 1340);
        br_moon(ctx, 220, 560, 54, t, 25060);
        const mx = 250, my = 1370, ms = 1.3, sx = 790, sy = 1340, gx = 525;
        chartFloor(ctx, t, 700, 880, sy, { ticks: [[715, '00'], [865, '04']], seed: 25110 });
        // Sä follows its own gifts: 0, then below the axis, then a towering crowned peak
        const grow = ease.back(span(t, huiput, huiput + 0.35));
        const throwing = t >= sa && t < nollat;
        if (t >= miinus && t < huiput) {
            const dip = ease.back(span(t, miinus, miinus + 0.3));
            vbr_saNeg(ctx, sx, sy, 160, lerp(30, 110, dip), t, { price: -0.5, face: 'happy', tagScale: 0.85 });
        } else {
            const price = t < nollat ? 4.2 : t < huiput ? 0 : 38;
            const hgt = t < nollat ? 240 : t < huiput ? 34 : lerp(40, 740, grow);
            drawSa(ctx, sx, sy, 160, hgt, t, {
                price, face: t >= huiput + 0.45 ? 'worried' : t >= huiput ? 'smug' : 'happy', crown: t >= huiput, sweat: t >= huiput + 0.45,
                armsUp: throwing ? (beat.phase(t) < 0.5 ? 1 : 0.4) : 0.4, bob: beat.pulse(t, 4) * 6, look: -4,
                squash: t >= nollat && t < miinus ? Math.exp(-(t - nollat) * 6) * 0.5 : 0,
            });
        }
        // three gifts: thrown up out of the frame, dropped back from the top, stacked, opened on the words
        const cols = ['#F0607A', '#3B7FC4', '#F2B42C'];
        const throws = [sa + 0.08, sa + 0.28, sa + 0.48];
        const lands = [nollat - 0.04, miinus - 0.04, huiput - 0.32];
        const opens = [nollat, miinus, huiput];
        const gw = 150, gh = 104;
        for (let k = 0; k < 3; k++) {
            const by0 = 1380 - k * gh; // bottom of this box in the stack
            if (t >= throws[k] && t < throws[k] + 0.4) { // up and out of the top
                const p = ease.out(span(t, throws[k], throws[k] + 0.4));
                const bx = lerp(sx - 70, 620 - k * 60, p), by = lerp(sy - 200, -500, p);
                ctx.save(); ctx.translate(bx, by); ctx.rotate(p * 4 * (k % 2 ? -1 : 1)); ctx.translate(-bx, -by);
                br_gift(ctx, bx, by, gw * 0.8, gh * 0.8, cols[k], 0, t, 25120 + k * 10);
                ctx.restore();
            }
            if (t < lands[k] - 0.42) continue;
            const fall = ease.in(span(t, lands[k] - 0.42, lands[k]));
            const land = t >= lands[k] ? Math.exp(-(t - lands[k]) * 10) : 0;
            const by = lerp(-500, by0, fall);
            const open = ease.out(span(t, opens[k], opens[k] + 0.35));
            ctx.save(); ctx.translate(gx, by); ctx.scale(1 + land * 0.15, 1 - land * 0.15); ctx.translate(-gx, -by);
            br_gift(ctx, gx, by, gw, gh, cols[k], open, t, 25120 + k * 10);
            ctx.restore();
            if (open <= 0) continue;
            if (k < 2) {
                // the glyph springs out and floats up into the sky above the couple
                const rise = ease.back(span(t, opens[k], opens[k] + 0.5));
                const [fx, fy] = k === 0 ? [400, 610] : [640, 700];
                const x = lerp(gx, fx, rise), y = lerp(by0 - gh - 40, fy, rise) + Math.sin(t * 2.5 + k) * 12;
                const wob = Math.sin((t - opens[k]) * 9) * 0.1 * Math.exp(-(t - opens[k]) * 2);
                ctx.save(); ctx.translate(x, y); ctx.rotate(wob); ctx.scale(lerp(0.3, 1, Math.min(1, rise)), lerp(0.3, 1, Math.min(1, rise)));
                if (k === 0) {
                    setFont(ctx, 170, { family: FONT.display, weight: 800 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
                    ctx.lineJoin = 'round'; ctx.lineWidth = 18; ctx.strokeStyle = INK;
                    ctx.strokeText('0', 0, 0); ctx.fillStyle = C.low; ctx.fillText('0', 0, 0);
                } else box(ctx, -70, -20, 140, 40, 18, t, 25140, { fill: '#7FD8F0', width: 7 }); // a fat minus sign
                ctx.restore();
            } else {
                // the peak: a price spike that shoots up tall, then bends over and pokes Mä
                const [hx, hy] = br_maHead(mx, my, ms);
                const baseX = gx, baseY = by0 - gh + 2;
                const cheek = [hx + 66 * ms, hy + 10];
                const dist = Math.hypot(cheek[0] - baseX, cheek[1] - baseY), aim = Math.atan2(cheek[1] - baseY, cheek[0] - baseX);
                const upP = ease.back(span(t, huiput - 0.05, huiput + 0.15));
                const tip = ease.in(span(t, huiput + 0.2, huiput + 0.36)) * (1 - 0.25 * ease.inOut(span(t, huiput + 0.7, huiput + 1.1)));
                const ang = lerp(-Math.PI / 2, aim, tip), len = lerp(520 * upP, dist, tip);
                ctx.save(); ctx.translate(baseX, baseY); ctx.rotate(ang + Math.PI / 2);
                shape(ctx, [[-56, 0], [-32, -len * 0.45], [-12, -len * 0.4], [0, -len], [14, -len * 0.55], [32, -len * 0.6], [56, 0]], t, 25160, { fill: C.high, width: 5, amp: 0.6 });
                ctx.restore();
            }
        }
        // Mä: expectant -> thrilled (0) -> puzzled (−) -> poked (peak) -> plaster, still in love
        const poked = huiput + 0.34;
        let pose;
        if (t < nollat) pose = { armL: [1.0, -1.7], armR: [1.0, -1.7], eyes: t >= sa + 0.1 ? 'wide' : 'dot', mouth: 'o', tilt: -0.05 };
        else if (t < miinus) pose = { armL: [-1.1, -0.4], armR: [-1.1, -0.4], eyes: 'star', mouth: 'open', bob: beat.pulse(t) * 14 };
        else if (t < poked) pose = { armL: [1.2, 0.2], armR: [0.4, -2.0], eyes: 'dot', mouth: 'wavy', tilt: 0.12 };
        else if (t < poked + 0.5) pose = { armL: [-0.6, -0.8], armR: [-0.6, -0.8], eyes: 'wide', mouth: 'grit', shiver: 12 };
        else pose = { armL: [1.2, 0.2], armR: [0.2, -2.3], eyes: 'closed', mouth: 'smile', tilt: -0.08 };
        drawMa(ctx, mx, my, ms, t, { look: 1, blush: 1, ...pose });
        if (t >= poked + 0.5) br_plaster(ctx, mx, my, ms, t, 0, -0.08);
        sfx(ctx, 'PLOP', 420, 790, 90, nollat, t, { color: C.low, rot: -0.1, dur: 0.55 });
        sfx(ctx, 'PLOP', 660, 860, 90, miinus, t, { color: '#7FD8F0', rot: 0.1, dur: 0.55 });
        sfx(ctx, 'AUTS!', 300, 700, 140, poked, t, { color: C.high, rot: -0.15, dur: 0.75 });
        sfx(ctx, 'PLÄTS', 480, 760, 80, poked + 0.5, t, { color: '#F2C79A', rot: 0.1, dur: 0.5 });
    },
});

// ---------- B3: "Mä en vaihda kiinteään, vaikka sä satutat" (161.62–164.64) ----------
vscene({
    name: 'vbr_kosinta', start: 161.62, end: 164.64,
    draw(ctx, t) {
        const t0 = 161.62, vaihda = word('vaihda', 162).s, kiinteaan = word('kiinteään', 162.5).s, vaikka = word('vaikka', 163.1).s, satutat = word('satutat', 163.7).s;
        const drift = ease.inOut(span(t, t0, 164.64));
        // Kiinteä slides in along the floor and rises like a drawbridge to lift the ring up to Mä's face
        const inP = ease.out(span(t, t0 - 0.1, t0 + 0.45));
        const kneel = ease.back(span(t, t0 + 0.3, vaihda + 0.15)) * (1 - ease.in(span(t, vaikka + 0.15, vaikka + 0.45)));
        const thud = t >= vaikka + 0.45 ? Math.exp(-(t - vaikka - 0.45) * 8) : 0;
        const sh = shake(t, thud * 10, 25200);
        vbr_backdrop(ctx, t);
        vbr_look(ctx, 1.08 + 0.02 * kneel, lerp(520, 580, drift) - sh.x, lerp(1060, 990, drift) - kneel * 30 - sh.y);
        vbr_stars(ctx, t, 0, 1150, 25201);
        br_aurora(ctx, t, 0.9, 470);
        br_moon(ctx, 230, 600, 52, t, 25060, { sleepy: false });
        vbr_hill(ctx, t, 1350);
        // Sä waits at the right, a bit sore
        const sx = 860, sy = 1350;
        chartFloor(ctx, t, 790, 930, sy, { ticks: [[800, '17'], [920, '19']], seed: 25210 });
        const hugged = t >= satutat + 0.15;
        drawSa(ctx, sx, sy, 130, 300, t, { price: 12, face: hugged ? 'happy' : t >= vaikka ? 'worried' : 'dots', bob: beat.pulse(t, 4) * 6, armsUp: hugged ? 0.8 : 0.1, look: -5 });
        if (hugged) br_blush(ctx, sx, sy - 300 + 75, 130, t, 25220, 0.7);
        // Mä: no to Kiinteä (hand up, head shake), then over to Sä
        const turn = ease.inOut(span(t, vaikka, vaikka + 0.5));
        const mx = lerp(640, 735, ease.inOut(span(t, vaikka + 0.2, satutat + 0.3))), my = 1370, ms = 1.22;
        const shakeHead = t >= kiinteaan - 0.1 && t < vaikka ? Math.sin((t - kiinteaan) * 18) * 0.16 : 0;
        const no = t >= vaihda - 0.05 && t < vaikka + 0.1;
        drawMa(ctx, mx, my, ms, t, {
            look: turn > 0.5 ? 1 : -1, tilt: shakeHead + (turn > 0.5 ? 0.06 : 0), blush: turn > 0.5 ? 1 : 0.3,
            armL: no ? [0.05, -1.4] : turn > 0.5 ? [1.2, 0.1] : [1.25, 0.15],
            armR: turn > 0.5 ? [0.15, 0.35] : [1.25, 0.15],
            eyes: turn > 0.5 ? 'closed' : t >= t0 + 0.35 ? 'wide' : 'dot', mouth: no ? 'flat' : turn > 0.5 ? 'smile' : 'o',
            bob: turn > 0.5 ? Math.abs(Math.sin((t - vaikka) * 9)) * 10 : 0,
        });
        br_plaster(ctx, mx, my, ms, t, 0, shakeHead);
        // Kiinteä in the foreground (drawn after Mä: it is closer to the camera)
        const kx = lerp(-720, 20, inP), ky = 1440, lift = 0.4 * kneel;
        const open = ease.back(span(t, vaihda, vaihda + 0.3)) * (1 - span(t, satutat - 0.1, satutat + 0.1));
        const sad = t >= vaikka + 0.2;
        ctx.save(); ctx.translate(kx, ky); ctx.rotate(-lift);
        const hand = br_kiintea(ctx, 0, 0, 580, 104, t, {
            prop: kneel, armOut: kneel, face: sad ? (t >= satutat + 0.45 ? 'sleep' : 'sad') : 'hopeful', zzz: t >= satutat + 0.45, seed: 25300,
        });
        ctx.restore();
        if (hand) {
            const c = Math.cos(-lift), s = Math.sin(-lift);
            br_ring(ctx, kx + hand[0] * c - hand[1] * s + 10, ky + hand[0] * s + hand[1] * c + 6, 1.25, open, t, 25320);
        }
        vbr_hearts(ctx, t, satutat + 0.2, 6, 800, 940, 560, 25230, { every: 0.2, dur: 1.3, spread: 70 });
        sfx(ctx, 'KLING!', 400, 820, 100, vaihda + 0.1, t, { color: '#FFF3B0', rot: -0.1, dur: 0.7 });
        sfx(ctx, 'EI.', 760, 680, 120, kiinteaan, t, { color: '#FFFFFF', rot: 0.08, dur: 0.6 });
        sfx(ctx, 'TÖMP', 330, 1180, 80, vaikka + 0.45, t, { color: '#9AA4AE', rot: -0.08, dur: 0.5 });
        sfx(ctx, 'naps', 470, 1080, 66, satutat - 0.05, t, { color: '#C9D1DA', rot: 0.1, dur: 0.5 });
    },
});

// ---------- B4: "koska keskimäärin, kulta, sä oot halvempi" (164.64–170.06) ----------
// The aurora draws Sä's price line tall across the sky and keeps it scrolling like a live chart;
// Kiinteä lies along it as the flat fixed line and the average glows below. The camera starts on the
// sky chart and comes down to the couple hugging. Illustrative series, no numeric axis.
const VBR_CH = { x0: 110, x1: 980, top: 470, bot: 870, lo: -2, hi: 27 };
const vbr_cy = (v) => lerp(VBR_CH.bot, VBR_CH.top, (v - VBR_CH.lo) / (VBR_CH.hi - VBR_CH.lo));
function vbr_series(f) { // cyclic, linearly interpolated BR_SERIES
    const n = BR_SERIES.length, i = Math.floor(f), fr = f - i;
    return lerp(BR_SERIES[((i % n) + n) % n], BR_SERIES[(((i + 1) % n) + n) % n], fr);
}
vscene({
    name: 'vbr_keskiarvo', start: 164.64, end: 170.06,
    draw(ctx, t) {
        const t0 = 164.64, kesk = word('keskimäärin', 165.06).s, kulta = word('kulta', 165.93).s, halv = word('halvempi', 167.22).s;
        const down = ease.inOut(span(t, kulta, kulta + 1.2));
        const push = ease.inOut(span(t, halv, 170.06));
        vbr_backdrop(ctx, t);
        vbr_look(ctx, lerp(1.25, 1.0, down) * lerp(1, 1.06, push), lerp(550, 540, down), lerp(820, 990, down));
        vbr_stars(ctx, t, 100, 1150, 25301);
        br_aurora(ctx, t, 0.35, 380);
        // the chart in the sky: one full cycle is always in view, so its average is exactly BR_MEAN
        const n = BR_SERIES.length;
        const off = Math.max(0, t - (t0 + 1.0)) * 2.4;
        const px = (i) => lerp(VBR_CH.x0, VBR_CH.x1, i / (n - 1));
        ctx.save(); ctx.globalAlpha = 0.5; ctx.setLineDash([6, 10]);
        inkLine(ctx, [[VBR_CH.x0 - 20, vbr_cy(0)], [VBR_CH.x1 + 20, vbr_cy(0)]], t, 25302, { color: '#B7C6D9', width: 3, amp: 0.4 });
        ctx.restore();
        const upTo = span(t, t0 - 0.1, t0 + 1.0) * (n - 1);
        for (let i = 0; i < n - 1 && i < upTo; i++) {
            const f = Math.min(1, upTo - i);
            const va = vbr_series(i + off), vb = vbr_series(i + 1 + off);
            const a = [px(i), vbr_cy(va)], b = [lerp(px(i), px(i + 1), f), lerp(vbr_cy(va), vbr_cy(vb), f)];
            glowLine(ctx, [a, b], { color: priceColor((va + vb) / 2), width: 8, glow: 22 });
        }
        // Kiinteä = the flat fixed line, asleep across the sky
        const fixedIn = ease.out(span(t, t0 + 0.1, t0 + 0.6));
        const fy = vbr_cy(BR_FIXED);
        ctx.save(); ctx.globalAlpha = fixedIn;
        br_kiintea(ctx, VBR_CH.x0 - 30, fy + 30, (VBR_CH.x1 - VBR_CH.x0 + 60) * fixedIn, 32, t, { face: 'sleep', zzz: t > t0 + 0.8, tagScale: 0.75, seed: 25310 });
        ctx.restore();
        // the average: a glowing dashed line, BELOW the fixed line
        const avIn = ease.out(span(t, kesk, kesk + 0.7));
        if (avIn > 0) {
            const ay = vbr_cy(BR_MEAN), pulse = beat.pulse(t, 3);
            ctx.save(); ctx.setLineDash([28, 18]); ctx.lineDashOffset = -t * 40;
            glowLine(ctx, [[VBR_CH.x0, ay], [lerp(VBR_CH.x0, VBR_CH.x1, avIn), ay]], { color: P.aurora, width: 10 + pulse * 4, glow: 30 + pulse * 20 });
            ctx.restore();
            ctx.save(); ctx.globalAlpha = clamp(avIn * 2);
            setFont(ctx, 44, { family: FONT.sans, weight: 900 }); ctx.textAlign = 'left'; ctx.textBaseline = 'middle';
            ctx.lineJoin = 'round'; ctx.lineWidth = 9; ctx.strokeStyle = '#14213A'; ctx.strokeText('keskiarvo', VBR_CH.x0, ay + 50);
            ctx.fillStyle = P.aurora; ctx.fillText('keskiarvo', VBR_CH.x0, ay + 50);
            ctx.restore();
            // a little arrow between the two lines: the average sits lower
            if (t > kesk + 0.5) {
                const ax = 900, bounce = Math.sin((t - kesk) * 6) * 6;
                inkLine(ctx, [[ax, fy + 34 + bounce], [ax, ay - 16 + bounce]], t, 25320, { color: '#FFF3B0', width: 7 });
                shape(ctx, [[ax - 18, ay - 28 + bounce], [ax + 18, ay - 28 + bounce], [ax, ay - 6 + bounce]], t, 25321, { fill: '#FFF3B0', width: 4, amp: 0.4 });
            }
        }
        // the hill and the couple
        vbr_hill(ctx, t, 1340, 25330);
        const sx = 650, sy = 1350, mx = 450, my = 1365, ms = 1.12;
        const hug = ease.inOut(span(t, kulta - 0.2, kulta + 0.5));
        chartFloor(ctx, t, 570, 730, sy, { seed: 25340 });
        const sway = Math.sin((t - t0) * 2.4) * 0.05;
        ctx.save(); ctx.translate(sx, sy); ctx.rotate(-sway * hug); ctx.translate(-sx, -sy);
        drawSa(ctx, sx - hug * 22, sy, 150, 270, t, { price: 3.0, face: t >= halv ? 'star' : 'happy', armsUp: lerp(0.2, 0.75, hug), look: -5, bob: beat.pulse(t, 4) * 4, tagScale: 0.9 });
        if (hug > 0.5) br_blush(ctx, sx - hug * 22, sy - 270 + 75, 150, t, 25350, 0.8);
        ctx.restore();
        ctx.save(); ctx.translate(mx, my); ctx.rotate(sway * hug); ctx.translate(-mx, -my);
        drawMa(ctx, mx + hug * 34, my, ms, t, {
            look: 1, blush: 1, tilt: lerp(0, 0.16, hug), eyes: hug > 0.5 ? 'closed' : 'dot', mouth: 'smile',
            armL: hug > 0.3 ? [2.4, 0.6] : [1.2, 0.2], armR: hug > 0.3 ? [0.1, 0.5] : [1.2, 0.2], bob: beat.pulse(t, 4) * 4,
        });
        br_plaster(ctx, mx + hug * 34, my, ms, t, 0, lerp(0, 0.16, hug));
        ctx.restore();
        // hearts rise from the couple up through the sky chart
        vbr_hearts(ctx, t, kulta + 0.3, 11, 560, 1000, 520, 25360, { every: 0.36, dur: 2.3, spread: 140 });
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        flash(ctx, span(t, 169.85, 170.06) * 0.9);
    },
});
