// Vertical chorus 3, 138.69–154.45 s; the story is in scenes/chorus3.js (Kiinteä, the neighbour).
// stage (the bar drops in from the top and splits into quarters) -> Kiinteä stands tall on its end,
// the neighbour locks it, it yawns and topples into the hammock -> night: bunk hammocks stacked, the
// neighbour above, Kiinteä below -> a year riffles past, Mä rides her piggy bank as it swells ->
// a two-storey house in a blizzard: the neighbour laughs in the warm window upstairs, Mä shivers
// downstairs, Sä towers outside -> stage hook with Kiinteä napping on top of the quarter clock.
// Reuses c3_drawKiintea, c3_drawNeighbour, c3_padlock, c3_zzz, c3_hammock*, c3_piggy, c3_coin.

// ---------- stage (chorus lines 1 and 4) ----------
function vc3_stage(ctx, t, { t0, vartin, idx, times, warm, kiintea = false, endPose = null }) {
    const downs = DOWNBEATS.filter((d) => d >= t0 - 0.05 && d < t0 + 3);
    const big = endPose != null && t >= endPose ? Math.exp(-(t - endPose) * 3) : 0;
    const land = t0 + 0.24;
    camera(ctx, { zoom: (1 + 0.035 * punch(t, [land, vartin, ...downs], 5)) * (1 + 0.06 * big) });
    ctx.fillStyle = warm ? '#F7B9A8' : '#BFD9F0'; ctx.fillRect(-100, -100, W + 200, H + 200);
    ctx.drawImage(warm
        ? wash('vc3-stage-warm', '#F7B9A8', ['#F79A8B', '#F7D36B', '#F0A0C8', '#FBE3A8'], { rays: 18, blur: 30 })
        : wash('vc3-stage-ice', '#BFD9F0', ['#A7C8EC', '#E3EEF9', '#9FB8E6', '#D8C8F0'], { rays: 18, blur: 30 }), 0, 0);
    if (!warm) c3_snow(ctx, t, 15000, 50, { speed: 90, size: 6 });
    // the quarter-hour clock above the stage: one quarter lights per beat
    const cx = 540, cy = 720, R = 230, nb = beat.after(t0, t);
    blob(ctx, cx, cy, R + 16, R + 16, t, 15010, { fill: '#FBF3E2' });
    const cols = [C.low, C.mid, C.high, '#8E6BD6'];
    for (let k = 0; k < Math.min(4, nb); k++) {
        ctx.beginPath(); ctx.moveTo(cx, cy); ctx.arc(cx, cy, R, -Math.PI / 2 + k * Math.PI / 2, -Math.PI / 2 + (k + 1) * Math.PI / 2); ctx.closePath();
        ctx.fillStyle = cols[(k + Math.floor(nb / 4)) % 4]; ctx.globalAlpha = 0.75; ctx.fill(); ctx.globalAlpha = 1;
    }
    blob(ctx, cx, cy, R, R, t, 15011, { fill: null, width: 7 });
    for (let k = 0; k < 4; k++) inkLine(ctx, [[cx, cy], [cx + Math.cos(-Math.PI / 2 + k * Math.PI / 2) * R, cy + Math.sin(-Math.PI / 2 + k * Math.PI / 2) * R]], t, 15012 + k, { width: 5 });
    const handA = -Math.PI / 2 + nb * Math.PI / 2 + beat.pulse(t) * 0.15;
    inkLine(ctx, [[cx, cy], [cx + Math.cos(handA) * R * 0.85, cy + Math.sin(handA) * R * 0.85]], t, 15020, { width: 13 });
    blob(ctx, cx, cy, 18, 18, t, 15021, { fill: INK });
    if (kiintea) { // Kiinteä naps on top of the clock, unbothered
        c3_drawKiintea(ctx, cx + 20, cy - R - 16 - 30 + Math.sin(t * 3) * 2, 320, 62, t, { eyes: 'closed', mouth: 'snore', breathe: Math.sin(t * 3) * 0.5 + 0.5, tag: null, seed: 15030 });
        c3_zzz(ctx, cx + 170, cy - R - 70, t, 15040, { size: 44 });
    }
    floorBand(ctx, t, 1290, warm ? '#B8794A' : '#8A9BB8', warm ? '#8E5A34' : '#6A7A96', 15050);
    // Sä drops in from the top of the frame, lands on the beat, then splits into four quarters
    const floorY = 1370, qx = (k) => 240 + k * 140;
    const split = ease.back(span(t, vartin, vartin + 0.3));
    chartFloor(ctx, t, qx(0) - 60, qx(3) + 60, floorY, { ticks: t >= vartin ? [0, 1, 2, 3].map((k) => [qx(k), times[k]]) : [[qx(0), times[0]]], seed: 15060 });
    if (t < vartin) {
        const fall = ease.in(span(t, t0, land));
        const sq = t >= land ? Math.exp(-(t - land) * 8) : -0.2;
        drawSa(ctx, 450, floorY - (1 - fall) * 1500, 170, 120 + c3_Q[idx] * 16, t, { price: c3_Q[idx], face: t < land ? 'dots' : 'happy', bob: t >= land ? beat.pulse(t) * 24 : 0, squash: sq + beat.pulse(t) * 0.4, armsUp: t < land ? 1 : beat.index(t) % 2 ? 1 : 0.2 });
    } else for (let k = 0; k < 4; k++) {
        const v = c3_Q[idx + k];
        const x = lerp(450, qx(k), split);
        const hop = (beat.index(t) + k) % 2 === 0 ? beat.pulse(t, 6) * 60 : 0;
        drawSa(ctx, x, floorY, 108, 110 + v * 16, t, { price: v, tagScale: 0.75, face: big > 0.1 ? 'star' : k % 2 ? 'happy' : 'star', bob: hop + big * 50, squash: hop / 140, armsUp: big > 0.1 || hop > 10 ? 1 : 0.3 });
    }
    // Mä dances at the right
    const bi = beat.index(t);
    const pose = big > 0.1
        ? { armL: [-1.2, -0.2], armR: [-1.2, -0.2], eyes: 'star', mouth: 'open', bob: 40 * big, blush: 1 }
        : { bob: beat.pulse(t) * 28, eyes: 'closed', mouth: 'open', armL: bi % 2 ? [-1.1, -0.4] : [0.2, -1.4], armR: bi % 2 ? [0.2, -1.4] : [-1.1, -0.4], lean: bi % 2 ? 0.06 : -0.06, blush: 1 };
    drawMa(ctx, 820, 1430, 1.12, t, pose);
    sfx(ctx, t < vartin ? 'TÖMS!' : 'POKS!', 450, t < vartin ? 1080 : 940, 130, t < vartin ? land : vartin, t, { color: t < vartin ? C.gold : warm ? C.high : '#5BA8F0' });
    vp_curtains(ctx, t);
}

// ---------- C1: "Mä elän vartin kerrallaan" (138.69–141.27) ----------
vscene({
    name: 'vc3_stage1', start: 138.69, end: 141.27,
    draw(ctx, t) {
        vc3_stage(ctx, t, { t0: 138.69, vartin: word('vartin', 139.34).s, idx: 88, times: ['22:00', '22:15', '22:30', '22:45'], warm: false });
        sfx(ctx, 'HEP!', 800, 860, 110, 140.25, t, { color: C.gold, rot: 0.12, dur: 0.5 });
    },
});

// ---------- C2: "naapuri lukitsi kiinteän ja nukkuu rauhassaan" (141.27–146.07) ----------
// Kiinteä stands tall on its end next to the neighbour (a tall bar suits the tall frame); he clicks
// the padlock on, it yawns, and on "nukkuu" it topples like a felled tree into the hammock in front.
vscene({
    name: 'vc3_lukitsi', start: 141.27, end: 144.15,
    draw(ctx, t) {
        const luk = word('lukitsi', 141.88).s, kii = word('kiinteän', 142.63).s;
        const fall0 = 143.12, land = 143.73;
        const pan = ease.inOut(span(t, fall0 - 0.1, land + 0.2));
        const cz = lerp(lerp(1.18, 1.26, span(t, 141.27, fall0)), 1.1, pan) * (1 + 0.05 * punch(t, [luk, land], 6));
        const fx = lerp(520, 540, pan), fy = lerp(900, 1100, pan);
        ctx.fillStyle = '#F4C9A8'; ctx.fillRect(0, 0, W, H);
        camera(ctx, { zoom: cz, x: (540 - fx) * cz, y: (960 - fy) * cz });
        ctx.drawImage(wash('vc3-garden-dusk', '#F4C9A8', ['#F7B98F', '#E9A8B8', '#F7D9A8', '#C9B0D8']), 0, 0);
        blob(ctx, 860, 520, 80, 80, t, 15100, { fill: '#FBE3A8', width: 4 });
        for (let i = 0; i < 7; i++) blob(ctx, -40 + i * 190, 1140 - (i % 3) * 22, 130, 100, t, 15101 + i, { fill: i % 2 ? '#4E7A45' : '#5C8A50' });
        box(ctx, -60, 1180, W + 120, 900, 0, t, 15120, { fill: '#8DBF6A' });
        for (let i = 0; i < 34; i++) { const gx = (i * 137) % W, gy = 1210 + (i * 53) % 640; inkLine(ctx, [[gx, gy], [gx + 6, gy - 18]], t, 15121 + i, { color: '#5E8F45', width: 4, amp: 0.4 }); }
        // the hammock in front, waiting
        const hx1 = 80, hx2 = 1000, hy = 1230, sag = 140;
        c3_hammockBack(ctx, hx1, hx2, hy, t, 15160);
        // Kiinteä: stands on its end, gets locked, yawns, topples into the hammock
        const w = 600, h = 104;
        const fall = ease.in(span(t, fall0, land));
        const rot = lerp(-Math.PI / 2, 0, fall);
        const ccx = lerp(720, 540, fall), ccy = lerp(1190 - w / 2, hy + sag - 30 - h / 2, fall) - Math.sin(fall * Math.PI) * 80;
        const squash = t >= land ? Math.exp(-(t - land) * 7) : 0;
        const wob = t < fall0 && t >= kii ? Math.sin((t - kii) * 9) * 0.03 : 0; // sways as it yawns
        c3_drawKiintea(ctx, ccx, ccy, w, h, t, {
            rot: rot + wob, squash, lock: t >= luk ? 1 : false, tag: t >= kii ? 'kiinteä' : null, tagScale: lerp(0.1, 1.2, ease.back(span(t, kii, kii + 0.25))),
            eyes: t >= land + 0.1 ? 'closed' : t >= fall0 ? 'open' : 'sleepy', mouth: t >= kii + 0.15 && t < fall0 ? 'yawn' : t >= land + 0.1 ? 'snore' : 'calm', seed: 15170,
        });
        c3_hammockFront(ctx, hx1, hx2, hy, sag + squash * 24, t, 15180, Math.sin(t * 2) * 6);
        if (t >= land + 0.15) c3_zzz(ctx, 760, hy + 10, t, 15190, { size: 54 });
        // the neighbour: shows the padlock, clicks it on, then steps back content
        const reach = ease.out(span(t, luk - 0.25, luk)) * (1 - ease.inOut(span(t, luk + 0.4, luk + 0.8)));
        const bi = beat.index(t);
        c3_drawNeighbour(ctx, lerp(300, 360, reach), 1190, 1.05, t, {
            bob: beat.pulse(t) * 6, eyes: t >= land ? 'closed' : 'dot', mouth: 'smile', tilt: t >= fall0 && t < land ? 0.15 : 0,
            armR: t < luk ? c3_lerp2([-0.6, -0.6], [0.15, 0.1], reach) : [lerp(1.25, 0.15, reach), lerp(0.15, 0.1, reach)],
            armL: t >= land ? [0.2, -2.2 + (bi % 2) * 0.1] : [1.25, 0.15],
            hold: t < luk ? (c, [, r]) => c3_padlock(c, r[0], r[1] - 40, 0.9, t, 15195, 0) : null,
        });
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        sfx(ctx, 'KLIK!', 700, 720, 130, luk, t, { color: C.gold, rot: -0.12 });
        sfx(ctx, 'HAUK', 300, 560, 100, kii + 0.15, t, { color: '#FFFFFF', rot: 0.1, dur: 0.5 });
        sfx(ctx, 'PLUMPS!', 540, 980, 130, land, t, { color: '#E8C66A', rot: 0.1 });
    },
});

// Night: bunk hammocks stacked on the same posts, the neighbour in his nightcap above, Kiinteä
// (locked, tagged) below; the camera drifts down from the moon to Kiinteä.
vscene({
    name: 'vc3_nukkuu', start: 144.15, end: 146.07,
    draw(ctx, t) {
        const rau = word('rauhassaan', 144.48).s;
        const d = ease.inOut(span(t, 144.15, 146.07));
        const z = lerp(1.04, 1.12, d) * (1 + 0.03 * punch(t, [rau], 5));
        ctx.fillStyle = '#2E3A63'; ctx.fillRect(0, 0, W, H);
        camera(ctx, { zoom: z, y: lerp(70, -70, d) });
        ctx.drawImage(wash('vc3-garden-night', '#2E3A63', ['#3A4A7A', '#45406E', '#26335A', '#4A5A8A']), 0, 0);
        const r = rng(15200);
        for (let i = 0; i < 80; i++) { ctx.globalAlpha = 0.35 + 0.65 * Math.abs(Math.sin(t * 2 + i)); ctx.fillStyle = '#F7EBC0'; ctx.fillRect(r() * W, r() * 1200, 3, 3); }
        ctx.globalAlpha = 1;
        blob(ctx, 830, 470, 64, 64, t, 15201, { fill: '#F7EBC0', width: 4 });
        for (let i = 0; i < 7; i++) blob(ctx, -40 + i * 190, 1390 - (i % 3) * 20, 130, 100, t, 15202 + i, { fill: '#26402E' });
        box(ctx, -60, 1420, W + 120, 700, 0, t, 15220, { fill: '#3E5A3A' });
        for (let i = 0; i < 10; i++) { const fxx = 80 + i * 100 + Math.sin(t * 1.5 + i) * 40, fyy = 560 + (i % 5) * 180 + Math.cos(t * 1.2 + i * 2) * 50; ctx.globalAlpha = 0.5 + 0.5 * Math.sin(t * 4 + i); blob(ctx, fxx, fyy, 6, 6, t, 15230 + i, { fill: '#F7E07A', stroke: null }); ctx.globalAlpha = 1; }
        const sway = Math.sin(t * Math.PI / 0.88) * 10, sway2 = Math.sin(t * Math.PI / 0.88 + 1.2) * 10;
        const U = [90, 990, 640, 170], L = [90, 990, 1110, 170];
        c3_hammockBack(ctx, L[0], L[1], L[2], t, 15245);
        c3_hammockBack(ctx, U[0], U[1], U[2], t, 15240);
        // upper: the neighbour in a nightcap
        ctx.save(); ctx.translate((U[0] + U[1]) / 2 + sway, U[2] + U[3] - 72 + 25); ctx.rotate(-Math.PI / 2);
        c3_drawNeighbour(ctx, 0, 209, 0.95, t, { eyes: 'closed', mouth: 'o', cap: true, armL: [2.3, 0.6], armR: [2.3, 0.6], blush: 0.5, bob: Math.sin(t * 3) * 3 });
        ctx.restore();
        c3_hammockFront(ctx, U[0], U[1], U[2], U[3], t, 15250, sway);
        // lower: Kiinteä, locked and snoring
        const br = Math.sin(t * 3 + 1) * 0.5 + 0.5;
        c3_drawKiintea(ctx, (L[0] + L[1]) / 2 + sway2, L[2] + L[3] - 30 - 48, 520, 96, t, { eyes: 'closed', mouth: 'snore', lock: 1, breathe: br, tagScale: 0.9, seed: 15260 });
        c3_hammockFront(ctx, L[0], L[1], L[2], L[3], t, 15270, sway2);
        c3_zzz(ctx, 230, U[2] + 30, t, 15280, { size: 58 });
        c3_zzz(ctx, 800, L[2] + 40, t, 15290, { size: 52 });
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        sfx(ctx, 'KUORS', 330, 560, 96, 144.59, t, { color: '#C9D3E3', rot: -0.1, dur: 0.6 });
        sfx(ctx, 'KUORS', 700, 1000, 96, 145.49, t, { color: '#C9D3E3', rot: 0.1, dur: 0.6 });
    },
});

// ---------- C3: "Vuoden yli mä maksan vähemmän kuin se" (146.07–149.13) ----------
// The calendar at the top riffles through the year, torn sheets fly up and away; each month a coin
// falls the whole height of the frame into each piggy bank. Mä stands on hers and rides it up as it
// swells; the neighbour's stays small.
vscene({
    name: 'vc3_vuosi', start: 146.07, end: 149.13,
    draw(ctx, t) {
        const vah = word('vähemmän', 148.07).s, se = word('se', 148.89).s;
        const y0 = 146.07, y1 = 147.95, dt = (y1 - y0) / 12;
        const m = clamp(Math.floor((t - y0) / dt), 0, 11);
        const season = [0, 0, 1, 1, 1, 2, 2, 2, 3, 3, 3, 0][m];
        const washes = [['vc3-yr-winter', '#D5E6F5', ['#BFD8EE', '#E8F1F9', '#C9D3EE']], ['vc3-yr-spring', '#DDF0C8', ['#C8E6A8', '#F2F7D8', '#F7D9E6']],
            ['vc3-yr-summer', '#FBE7A8', ['#F7D36B', '#FBEFC8', '#BFE3C8']], ['vc3-yr-autumn', '#F5CFA0', ['#F2A86B', '#F7DDB8', '#D99A6B']]][season];
        camera(ctx, { zoom: 1 + 0.03 * punch(t, [vah, se], 6) + 0.015 * beat.pulse(t), y: lerp(-30, 30, span(t, y0, 149.13)) });
        ctx.fillStyle = washes[1]; ctx.fillRect(-100, -100, W + 200, H + 200);
        ctx.drawImage(wash(washes[0], washes[1], washes[2]), 0, 0);
        box(ctx, -60, 1390, W + 120, 700, 0, t, 15300, { fill: ['#F2F5F8', '#9FCF7A', '#8DBF6A', '#C98A4E'][season] });
        // the calendar
        const kx = 620, ky = 440;
        box(ctx, kx - 170, ky, 340, 270, 14, t, 15310, { fill: '#FFFFFF' });
        box(ctx, kx - 170, ky, 340, 66, 14, t, 15311, { fill: C.sockRed });
        for (const rx of [-90, 0, 90]) blob(ctx, kx + rx, ky + 6, 12, 12, t, 15312 + rx, { fill: '#C9D1DA', width: 4 });
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        setFont(ctx, 68, { family: FONT.display, weight: 800, stretch: 'condensed' }); ctx.fillStyle = INK;
        ctx.fillText(c3_MONTHS[m], kx, ky + 148);
        setFont(ctx, 40, { family: FONT.mono, weight: 700 }); ctx.fillStyle = '#7A6E62'; ctx.fillText(`${m + 1}/12`, kx, ky + 222);
        // torn sheets fly up and away
        for (let k = Math.max(0, m - 2); k < m; k++) {
            const q = span(t, y0 + (k + 1) * dt, y0 + (k + 1) * dt + 0.45); if (q >= 1) continue;
            ctx.save(); ctx.translate(kx + (k % 2 ? 1 : -1) * q * 260, ky + 140 - q * 520); ctx.rotate((k % 2 ? 1 : -1) * q * 2.2); ctx.globalAlpha = 1 - q;
            box(ctx, -150, -90, 300, 200, 8, t, 15320 + k, { fill: '#FFFFFF' });
            setFont(ctx, 56, { family: FONT.display, weight: 800, stretch: 'condensed' }); ctx.fillStyle = INK; ctx.fillText(c3_MONTHS[k], 0, 0);
            ctx.restore();
        }
        // coins drop each month; the piggies grow (Mä's faster)
        const groundY = 1420;
        const fills = clamp(Math.floor((t - y0 - dt * 0.6) / dt) + 1, 0, 12);
        const lastIn = y0 + (fills - 1) * dt + dt * 0.6;
        const bounce = fills > 0 ? Math.exp(-(t - lastIn) * 9) : 0;
        const kling = t >= vah ? Math.exp(-(t - vah) * 4) : 0;
        const pigs = [{ x: 300, grow: 0.055, seed: 15340, who: 'ma' }, { x: 680, grow: 0.022, seed: 15360, who: 'nb' }];
        const sc = {};
        for (const pg of pigs) {
            const s = (0.85 + pg.grow * fills) * (1 + 0.08 * bounce + (pg.who === 'ma' ? 0.15 * kling : 0));
            sc[pg.who] = s;
            if (fills < 12 && t < y1 + 0.3) {
                const q = ((t - y0 - dt * 0.6) / dt) - Math.floor((t - y0 - dt * 0.6) / dt);
                const e = ease.in(q);
                c3_coin(ctx, lerp(kx, pg.x - 3 * s, e), lerp(ky + 280, groundY - 200 * s, e), 24, t, pg.seed + 9);
            }
        }
        // the neighbour shrugs, calm; Kiinteä naps in front of him
        const shrug = t >= se ? ease.back(span(t, se, se + 0.25)) : 0;
        c3_drawNeighbour(ctx, 868, groundY + 10, 1.05, t, {
            bob: beat.pulse(t) * 5, eyes: 'sleepy', mouth: shrug > 0.5 ? 'flat' : 'smile',
            armL: shrug > 0 ? [lerp(1.25, 0.1, shrug), lerp(0.15, -1.6, shrug)] : [1.25, 0.15], armR: shrug > 0 ? [lerp(1.25, 0.1, shrug), lerp(0.15, -1.6, shrug)] : [1.25, 0.15],
            tilt: shrug * 0.12,
        });
        c3_piggy(ctx, 680, groundY, sc.nb, t, 15360);
        c3_drawKiintea(ctx, 830, groundY + 40, 340, 66, t, { eyes: 'closed', mouth: 'calm', lock: 1, tag: null, breathe: Math.sin(t * 3) * 0.5 + 0.5, seed: 15380 });
        // Mä stands on her piggy bank and rides it up; proud, hands on hips, then points at the neighbour
        c3_piggy(ctx, 300, groundY, sc.ma, t, 15340, { eye: t >= vah ? 'closed' : 'dot' });
        drawMa(ctx, 300 - 10 * sc.ma, groundY - 196 * sc.ma, 1.1, t, {
            bob: beat.pulse(t) * 10, eyes: t >= vah ? 'closed' : 'dot', mouth: 'smile', tilt: t >= vah ? -0.1 : 0, blush: 0.8,
            armL: [0.9, 2.0], armR: t >= se ? [-0.15, 0] : [0.9, 2.0], legL: 0.15, legR: -0.15,
        });
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        BEATS.filter((b) => b >= y0 && b < y1).forEach((b, i) => sfx(ctx, 'FLIP', i % 2 ? 880 : 330, 500 + (i % 3) * 50, 70, b, t, { color: '#FFFFFF', rot: i % 2 ? 0.12 : -0.12, dur: 0.3 }));
        sfx(ctx, 'KLING!', 560, 900, 140, vah, t, { color: C.gold, rot: -0.1 });
    },
});

// ---------- C4: "mut pakkasyönä naapuri nauraa, ja mä palelen" (149.13–152.68) ----------
// A two-storey house in a blizzard: the neighbour's warm window upstairs, Mä's frosty one downstairs,
// Sä (red, crowned) rising outside as tall as the house. Wide -> push into the upstairs window on
// "naapuri" -> whip down to Mä's window on "mä", Sä looming at the right.
vscene({
    name: 'vc3_pakkasyo', start: 149.13, end: 152.68,
    draw(ctx, t) {
        const pak = word('pakkasyönä', 149.42).s, naa = word('naapuri', 150.24).s, nau = word('nauraa', 150.8).s;
        const ma = word('mä', 151.33).s, pal = word('palelen', 151.62).s;
        const toN = ease.inOut(span(t, naa - 0.1, naa + 0.3)), toM = ease.inOut(span(t, ma - 0.12, ma + 0.18));
        const zoom = lerp(lerp(1.0, 1.32, toN), 1.15, toM);
        const fx = lerp(lerp(540, 380, toN), 520, toM), fy = lerp(lerp(960, 785, toN), 1100, toM);
        const sh = shake(t, 2 + 6 * (t >= pak ? Math.exp(-(t - pak) * 4) : 0), 15400);
        ctx.fillStyle = '#18233F'; ctx.fillRect(0, 0, W, H);
        ctx.save();
        camera(ctx, { zoom: zoom * (1 + 0.03 * punch(t, [nau, pal], 6)), x: (540 - fx) * zoom + sh.x, y: (960 - fy) * zoom + sh.y });
        const whip = Math.exp(-Math.pow((t - ma) / 0.1, 2));
        if (whip > 0.05) ctx.filter = `blur(${(whip * 8).toFixed(1)}px)`;
        ctx.drawImage(wash('vc3-frost-night', '#18233F', ['#22305A', '#1B2747', '#2B3A66', '#30285A']), 0, 0);
        // the house: two storeys
        const hx0 = 40, hx1 = 740, roofY = 560;
        shape(ctx, [[hx0 - 30, roofY + 10], [(hx0 + hx1) / 2, 440], [hx1 + 30, roofY + 10]], t, 15410, { fill: '#5A2E2A' });
        shape(ctx, [[hx0 - 50, roofY + 16], [(hx0 + hx1) / 2, 424], [hx1 + 50, roofY + 16], [hx1 + 10, roofY + 26], [(hx0 + hx1) / 2, 460], [hx0 - 10, roofY + 26]], t, 15411, { fill: '#FFFFFF' });
        box(ctx, hx0, roofY, hx1 - hx0, 1000, 6, t, 15412, { fill: '#9C3B2E' });
        for (let k = 1; k < 7; k++) inkLine(ctx, [[hx0 + k * 100, roofY + 10], [hx0 + k * 100, 1560]], t, 15413 + k, { color: '#7E2E24', width: 4, amp: 0.8 });
        box(ctx, hx0 - 10, 1002, hx1 - hx0 + 20, 20, 4, t, 15420, { fill: '#F3EEE2' }); // the floor between the storeys
        // upstairs: the neighbour's warm window, he laughs with a mug, Kiinteä asleep on the sill
        const W1 = [140, 620, 460, 330], W2 = [140, 1070, 460, 330];
        box(ctx, W1[0] - 18, W1[1] - 18, W1[2] + 36, W1[3] + 36, 6, t, 15430, { fill: '#F3EEE2' });
        ctx.save(); ctx.beginPath(); ctx.rect(W1[0], W1[1], W1[2], W1[3]); ctx.clip();
        ctx.drawImage(wash('vc3-warm-room', '#F7C873', ['#F7B25B', '#FBE0A0', '#F2A85B']), W1[0] - 300, W1[1] - 300);
        blob(ctx, W1[0] + 340, W1[1] + 40, 34, 26, t, 15431, { fill: '#FFF3B0', width: 4 });
        ctx.globalAlpha = 0.3; blob(ctx, W1[0] + 340, W1[1] + 60, 120, 90, t, 15432, { fill: '#FFF3B0', stroke: null }); ctx.globalAlpha = 1;
        const laugh = t >= nau;
        c3_drawNeighbour(ctx, W1[0] + 280, W1[1] + W1[3] + 90, 0.82, t, {
            eyes: laugh ? 'laugh' : 'closed', mouth: laugh ? 'laugh' : 'smile', tilt: laugh ? -0.12 + beat.pulse(t) * 0.1 : 0, bob: laugh ? beat.pulse(t) * 14 : 0, blush: 0.9,
            armL: [1.0, 1.9], armR: [0.6, -1.9],
            hold: (c, [, r]) => { box(c, r[0] - 22, r[1] - 46, 44, 48, 8, t, 15433, { fill: '#FFFFFF' }); for (let i = 0; i < 2; i++) { const q = ((t * 0.9 + i / 2) % 1); c.globalAlpha = 1 - q; inkLine(c, [[r[0] - 6 + i * 12, r[1] - 52 - q * 50], [r[0] + 4 + i * 12, r[1] - 70 - q * 50]], t, 15434 + i, { color: '#FFFFFF', width: 4 }); c.globalAlpha = 1; } },
        });
        c3_drawKiintea(ctx, W1[0] + 110, W1[1] + W1[3] - 26, 190, 40, t, { eyes: 'closed', mouth: 'calm', tag: null, breathe: Math.sin(t * 3) * 0.5 + 0.5, seed: 15440 });
        ctx.restore();
        box(ctx, W1[0], W1[1], W1[2], W1[3], 4, t, 15441, { fill: null });
        inkLine(ctx, [[W1[0] + W1[2] / 2, W1[1]], [W1[0] + W1[2] / 2, W1[1] + 110]], t, 15442, { width: 8, color: '#F3EEE2' });
        // downstairs: Mä's dark, frosty window, she shivers under a blanket
        box(ctx, W2[0] - 18, W2[1] - 18, W2[2] + 36, W2[3] + 36, 6, t, 15450, { fill: '#F3EEE2' });
        ctx.save(); ctx.beginPath(); ctx.rect(W2[0], W2[1], W2[2], W2[3]); ctx.clip();
        ctx.fillStyle = '#25345C'; ctx.fillRect(W2[0], W2[1], W2[2], W2[3]);
        const mx = W2[0] + 230, my = W2[1] + W2[3] + 90, ms = 0.82, bk = ms / 0.66;
        drawMa(ctx, mx, my, ms, t, { eyes: 'wide', mouth: 'grit', shiver: 14, blush: 0, armL: [0.9, 2.2], armR: [0.9, 2.2], socks: true });
        const bx = mx, by = my - ms * 235;
        const blanket = [[bx - 110 * bk, by - 10], [bx, by - 30 * bk], [bx + 110 * bk, by - 10], [bx + 120 * bk, by + 220 * bk], [bx - 120 * bk, by + 220 * bk]];
        const shiverX = (hash(Math.floor(t * 12) * 13) - 0.5) * 14;
        ctx.save(); ctx.translate(shiverX, 0);
        shape(ctx, blanket, t, 15451, { fill: '#3F7A5A' });
        ctx.save(); smoothClosed(ctx, blanket); ctx.clip();
        for (let k = -3; k <= 3; k++) { ctx.fillStyle = '#C8362B'; ctx.globalAlpha = 0.6; ctx.fillRect(bx + k * 50 - 6, by - 40, 12, 340); ctx.fillRect(bx - 160, by + 10 + (k + 3) * 42, 320, 9); }
        ctx.restore(); ctx.globalAlpha = 1;
        ctx.restore();
        for (let i = 0; i < 2; i++) { const q = ((t * 1.1 + i / 2) % 1); ctx.globalAlpha = 1 - q; blob(ctx, mx + 40 + q * 50, by - 170 - q * 40, 12 + q * 12, 10 + q * 8, t, 15452 + i, { fill: '#DCEBFA', width: 3 }); ctx.globalAlpha = 1; }
        for (let i = 0; i < 10; i++) { const fxx = W2[0] + (i % 2 ? W2[2] : 0) + (i % 2 ? -1 : 1) * (i * 9), fyy = W2[1] + (i < 5 ? 0 : W2[3]) + (i < 5 ? 1 : -1) * ((i * 23) % 60); blob(ctx, fxx, fyy, 30 - i, 24 - i, t, 15460 + i, { fill: '#DCEBFA', stroke: null }); }
        ctx.restore();
        box(ctx, W2[0], W2[1], W2[2], W2[3], 4, t, 15470, { fill: null });
        inkLine(ctx, [[W2[0] + W2[2] / 2, W2[1]], [W2[0] + W2[2] / 2, W2[1] + 110]], t, 15471, { width: 8, color: '#F3EEE2' });
        // snow drift
        shape(ctx, [[-60, 1450], [300, 1420], [700, 1445], [1100, 1415], [1180, 2100], [-60, 2100]], t, 15480, { fill: '#EEF3F8' });
        // Sä outside: crowned, red, rising as tall as the house next to Mä's window
        const rise = ease.back(span(t, pak, pak + 0.35));
        chartFloor(ctx, t, 790, 1060, 1450, { values: [30, 38, 0, 41, 36], barW: 44, gap: 10, skip: [2], ticks: [[810, '18'], [1030, '22']], seed: 15490 });
        drawSa(ctx, 880, 1450, 190, lerp(120, 710, rise), t, {
            price: lerp(6, 45, rise), crown: rise > 0.5, face: rise > 0.5 ? 'smug' : 'dots', look: -8, armsUp: t >= pal ? 1 : 0.2,
            bob: beat.pulse(t) * 8, squash: t >= pak + 0.35 ? Math.exp(-(t - pak - 0.35) * 8) : 0,
        });
        c3_snow(ctx, t, 15500, 140, { speed: 300, wind: -300, size: 6 });
        ctx.filter = 'none';
        ctx.restore();
        sfx(ctx, 'TÖMPS!', 700, 640, 120, pak + 0.35, t, { color: C.high, rot: 0.1 });
        sfx(ctx, 'HÖH HÖH!', 520, 640, 110, nau, t, { color: C.gold, rot: -0.1, dur: 0.6 });
        sfx(ctx, 'BRRR', 480, 860, 130, pal, t, { color: '#BFD8EE', rot: 0.08, dur: 0.8 });
    },
});

// ---------- C5: "Mä elän vartin kerrallaan" (152.68–154.45), Kiinteä napping on the clock ----------
vscene({
    name: 'vc3_stage2', start: 152.68, end: 154.45,
    draw(ctx, t) {
        vc3_stage(ctx, t, { t0: 152.68, vartin: word('vartin', 153.26).s, idx: 83, times: ['20:45', '21:00', '21:15', '21:30'], warm: true, kiintea: true, endPose: 154.2 });
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        flash(ctx, span(t, 154.25, 154.45) * 0.5, '#14213A');
    },
});
