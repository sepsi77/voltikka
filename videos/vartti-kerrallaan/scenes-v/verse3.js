// Vertical verse 3 (Estlink), 117.00–138.69 s; the story and the facts are in scenes/verse3.js.
// The tanker sits low in a tall night sky; its anchor drops and the camera dives after it down the
// chain to the seabed, where the anchor drags, hooks ESTLINK 2 and lifts it up until it snaps ->
// Tallinna stacked over Helsinki with the cut cable as the divider, the camera tilting from the tall
// orange bar (14,1 snt) down to the tiny green one (0,3 snt), 27.12.2024 daily averages, VAT 0 ->
// Mä runs into the sauna door (into depth) and back out three times, the sun crossing the sky ->
// the tanker whistles above the waterline while the camera tilts down to the anchor with a piece of
// cable hidden under its hull; Mä side-eyes the camera -> a tall pylon: Mä hugs its leg, the camera
// climbs to its blushing face and pulls back to the town lights.
// Reuses the 16:9 props of scenes/verse3.js (v3_drawTanker, v3_drawAnchor, v3_chain, v3_fish, ...).

// ---------- V1: "Joulupäivänä yks tankkeri hukkas ankkurin" (117.00–120.26) ----------
// Starts close on the Santa-hat funnel as the lights switch on, pulls back to the whole ship on
// "tankkeri"; on "hukkas" the anchor drops and the camera dives after it under the surface.
const VV3_SEA = 1100; // waterline in the tanker shot
vscene({
    name: 'vv3_tanker', start: 117.0, end: 120.26,
    draw(ctx, t) {
        const tank = word('tankkeri', 118.33).s, huk = word('hukkas', 119.15).s;
        const pull = ease.inOut(span(t, 117.3, tank));
        const dive = ease.in(span(t, 119.72, 120.26));
        const z = lerp(1.6, 1.12, pull);
        const fx = lerp(300, 470, pull), fy = lerp(760, 1000, pull);
        const DIVE = 980;
        ctx.fillStyle = '#1B2747'; ctx.fillRect(0, 0, W, H);
        ctx.save();
        camera(ctx, { zoom: z * (1 + 0.05 * punch(t, [117.47, tank, huk])), x: (540 - fx) * z, y: (960 - fy) * z - dive * DIVE });
        ctx.drawImage(wash('vv3-xmas-night', '#1B2747', ['#2B3A66', '#3A2F5E', '#22325A', '#41507F']), 0, 0);
        v3_stars(ctx, t, 13000, 90, VV3_SEA - 60);
        blob(ctx, 820, 560, 62, 62, t, 13001, { fill: '#F7EBC0', width: 4 });
        blob(ctx, 852, 538, 54, 54, t, 13002, { fill: '#26335A', stroke: null }); // crescent
        // the sea, deep enough for the dive
        const seaY = VV3_SEA;
        ctx.fillStyle = '#1E4B6E'; ctx.fillRect(-300, seaY, W + 600, 2600);
        const g = ctx.createLinearGradient(0, seaY, 0, seaY + 1400); g.addColorStop(0, 'rgba(10,30,50,0)'); g.addColorStop(1, 'rgba(6,18,32,0.85)');
        ctx.fillStyle = g; ctx.fillRect(-300, seaY, W + 600, 2600);
        for (let i = 0; i < 5; i++) { // light rays under the surface, seen on the dive
            const x = 60 + i * 230 + Math.sin(t * 0.7 + i) * 30;
            ctx.globalAlpha = 0.06 + 0.03 * Math.sin(t * 1.3 + i); ctx.fillStyle = '#CFF3FF';
            ctx.beginPath(); ctx.moveTo(x - 30, seaY); ctx.lineTo(x + 40, seaY); ctx.lineTo(x + 180, seaY + 1300); ctx.lineTo(x + 40, seaY + 1300); ctx.fill();
        }
        ctx.globalAlpha = 1;
        for (let i = 0; i < 4; i++) { // fish deeper down, met on the dive
            const fxx = ((900 - (t - 117) * (90 + i * 25) + i * 330) % 1300 + 1300) % 1300 - 110;
            v3_fish(ctx, fxx, seaY + 520 + i * 170 + Math.sin(t * 2 + i) * 16, 0.9 + (i % 2) * 0.3, -1, t, 13010 + i * 10, ['#F2A12C', '#F08A7E', '#F2D16B'][i % 3], { scared: t > huk + 0.6 && i % 2 === 0 });
        }
        v3_waves(ctx, t, seaY - 6, 1, 13050, '#5A8FC0', 8);
        // the tanker drifts right, sways on the beat
        const tx = lerp(360, 390, span(t, 117, 120.26));
        const ty = seaY + 28 + Math.sin(t * 2.2) * 6 + beat.pulse(t) * 6;
        const rock = Math.sin(t * 1.6) * 0.015 + (t > huk ? Math.exp(-(t - huk) * 4) * 0.035 : 0);
        const scared = t >= huk + 0.12;
        const hawse = v3_drawTanker(ctx, tx, ty, 0.92, t, {
            rock, lit: span(t, 117.0, 117.45), hat: beat.pulse(t),
            eyes: scared ? 'wide' : 'dot', look: scared ? 0.3 : 0.6, lookY: scared ? 1 : -0.2, mouth: scared ? 'o' : 'smile', stowed: t < huk,
        });
        // the Christmas lights reflected in the water
        for (let i = 0; i < 9; i++) {
            const rx = tx - 230 + i * 80, on = (i + beat.index(t)) % 3 !== 0 && t > 117.2;
            if (!on) continue;
            ctx.globalAlpha = 0.45;
            inkLine(ctx, [[rx, seaY + 130 + (i % 3) * 18], [rx + 10 + Math.sin(t * 5 + i) * 6, seaY + 160 + (i % 3) * 18]], t, 13060 + i, { color: [C.high, C.gold, C.low][i % 3], width: 6, amp: 1 });
            ctx.globalAlpha = 1;
        }
        // the anchor drops: free fall, splash, then it sinks with the chain running out
        let splashT = null;
        if (t >= huk) {
            const d = t - huk, fallH = seaY + 10 - hawse[1], tHit = Math.sqrt(Math.max(0, 2 * fallH / 2600));
            const ay = d < tHit ? hawse[1] + 1300 * d * d : seaY + 10 + 640 * (d - tHit);
            const ax = hawse[0] - d * 70;
            splashT = huk + tHit;
            v3_chain(ctx, hawse[0], hawse[1], ax, ay, t, 13070, { link: 20, width: 6 });
            v3_drawAnchor(ctx, ax, ay, 0.62, Math.sin(d * 5) * 0.12, t, 13100);
        }
        // the sea in front: tints the hull and the sunk anchor
        ctx.save(); ctx.globalAlpha = 0.4; ctx.fillStyle = '#1E4B6E'; ctx.fillRect(-300, seaY + 18, W + 600, 2600); ctx.restore();
        v3_waves(ctx, t, seaY + 40, 5, 13110, '#4C82B3', 6);
        if (splashT && t >= splashT) {
            const p = span(t, splashT, splashT + 0.6);
            for (let i = 0; i < 9; i++) {
                const a = -Math.PI / 2 + (i - 4) * 0.22, r = p * (150 + (i % 3) * 40);
                ctx.globalAlpha = 1 - p;
                blob(ctx, hawse[0] - 20 + Math.cos(a) * r, seaY - Math.sin(-a) * r * 0.9 + p * p * 170, 13, 17, t, 13120 + i, { fill: '#DCEBFA', width: 3 });
            }
            ctx.globalAlpha = 1;
        }
        // bubbles trail the sinking anchor
        if (t >= huk + 0.3) for (let i = 0; i < 10; i++) {
            const q = ((t * 0.9 + i / 10) % 1);
            blob(ctx, hawse[0] - 60 + Math.sin(t * 3 + i) * 18 - (i % 3) * 30, seaY + 900 - q * 800, 6 + (i % 3) * 4, 6 + (i % 3) * 4, t, 13130 + i, { fill: null, stroke: '#BFE8F5', width: 3, amp: 0.3 });
        }
        v3_snow(ctx, t, 13200, 55, { speed: 90, y1: seaY });
        ctx.restore();
        const lift = dive * DIVE; // sound words ride with the dive
        if (splashT) sfx(ctx, 'PLOINK!', 690, 880 - lift, 130, splashT, t, { color: '#9FD3F5', rot: 0.1 });
        BEATS.filter((b) => b > huk + 0.3 && b < 120.3).forEach((b, i) => sfx(ctx, 'KALK!', i % 2 ? 300 : 620, (i % 2 ? 620 : 520) - lift * 0.4, 96, b, t, { color: '#C9D1DA', rot: i % 2 ? 0.14 : -0.1, dur: 0.4 }));
        flash(ctx, (1 - span(t, 117.0, 117.25)) * 0.8);
    },
});

// ---------- V2: "se raahas Suomenlahden pohjaa, ja Estlink kakkonen katkes" (120.26–124.42) ----------
// The dive ends on the seabed (the camera tilts down the long chain from the keel). The anchor drags
// toward the camera's side of the cable, hooks ESTLINK 2 and the ship's pull lifts the cable up in a
// tall arch, straining, until it snaps on "katkes" and the anchor flies off upward.
const VV3_SURF = -640, VV3_BED = 1150;
const VV3_CA = [-90, 1640], VV3_CB = [1170, 1150]; // cable on the seabed: foreground -> far end
const VV3_UH = 0.5; // the hook point on the cable
const vv3_cab = (u) => [lerp(VV3_CA[0], VV3_CB[0], u), lerp(VV3_CA[1], VV3_CB[1], u)];
vscene({
    name: 'vv3_cable', start: 120.26, end: 124.42,
    draw(ctx, t) {
        const raa = word('raahas', 120.49).s, poh = word('pohjaa', 121.85).s, est = word('Estlink', 122.33).s;
        const kak = word('kakkonen', 122.78).s, kat = word('katkes', 123.66).s;
        const landT = 120.9;
        const snapped = t >= kat;
        const strainP = span(t, est, kat);
        const p = punch(t, [raa, poh, est, kat], 6);
        const tilt = 1 - ease.inOut(span(t, 120.26, 121.0)); // 1 = looking up the chain toward the keel
        const follow = snapped ? lerp(1, 0.55, ease.out(span(t, kat, kat + 0.8))) : ease.inOut(strainP);
        const sh = shake(t, (snapped ? Math.exp(-(t - kat) * 3) * 22 : 0) + (t > est && !snapped ? 2 + strainP * 6 : 0), 13301);
        ctx.fillStyle = '#0F3C50'; ctx.fillRect(0, 0, W, H);
        ctx.save();
        camera(ctx, { zoom: 1 + 0.06 * follow + 0.04 * p, x: sh.x, y: tilt * 760 + follow * 260 + sh.y });
        const bg = wash('vv3-undersea', '#0F3C50', ['#155C70', '#0B2C40', '#1D6B7A', '#103F5A', '#2A7A88']);
        ctx.drawImage(bg, 0, 0);
        ctx.save(); ctx.scale(1, -1); ctx.drawImage(bg, 0, 0); ctx.restore(); // the water continues above for the tilt
        // light rays from the surface
        for (let i = 0; i < 5; i++) {
            const x = 40 + i * 240 + Math.sin(t * 0.7 + i) * 30;
            ctx.globalAlpha = 0.07 + 0.03 * Math.sin(t * 1.3 + i); ctx.fillStyle = '#CFF3FF';
            ctx.beginPath(); ctx.moveTo(x - 30, VV3_SURF); ctx.lineTo(x + 40, VV3_SURF); ctx.lineTo(x + 260, VV3_BED); ctx.lineTo(x + 90, VV3_BED); ctx.fill();
        }
        ctx.globalAlpha = 1;
        // the surface and the tanker's keel, moving away to the right
        ctx.fillStyle = '#3F8FB0'; ctx.globalAlpha = 0.6; ctx.fillRect(-100, VV3_SURF - 400, W + 200, 440); ctx.globalAlpha = 1;
        v3_waves(ctx, t, VV3_SURF + 38, 1, 13310, '#8CC8E0', 6);
        const kx = lerp(560, 760, span(t, 120.26, 124.42)) + (snapped ? 220 * ease.out(span(t, kat, kat + 0.8)) : 0);
        shape(ctx, [[kx - 420, VV3_SURF - 40], [kx + 230, VV3_SURF - 40], [kx + 300, VV3_SURF + 10], [kx + 200, VV3_SURF + 70], [kx - 380, VV3_SURF + 70], [kx - 440, VV3_SURF + 20]], t, 13311, { fill: '#5B2B22' });
        // fish in the water column; they flee at the snap
        const flee = snapped ? ease.out(span(t, kat, kat + 0.6)) : 0;
        for (let i = 0; i < 6; i++) {
            const fxx = ((1300 - (t - 120.26) * (110 + i * 30) + i * 260) % 1500 + 1500) % 1500 - 120;
            const fyy = -300 + i * 210 + Math.sin(t * 2 + i) * 20;
            v3_fish(ctx, fxx - flee * 300 * (i % 2 ? -1 : 1), fyy - flee * 160, 0.9 + (i % 2) * 0.3, -1, t, 13320 + i * 10, ['#F2A12C', '#F08A7E', '#F2D16B'][i % 3], { scared: snapped || (t > est && i % 2 === 0) });
        }
        // seaweed along the back of the seabed
        for (let i = 0; i < 7; i++) {
            const bx = 40 + i * 165, sw = Math.sin(t * 1.8 + i) * 16, pts = [];
            for (let k = 0; k <= 7; k++) pts.push([bx + Math.sin(k * 0.9 + t * 2 + i) * 10 + sw * k / 7, VV3_BED + 10 - k * 42 - (i % 3) * 20]);
            inkLine(ctx, pts, t, 13400 + i, { color: '#2F7A55', width: 12, amp: 0.6 });
        }
        // the seabed
        const bed = [[-140, VV3_BED]];
        for (let x = -120; x <= W + 140; x += 80) bed.push([x, VV3_BED + Math.sin(x * 0.011) * 14]);
        bed.push([W + 160, H + 400], [-160, H + 400]);
        shape(ctx, bed, t, 13410, { fill: '#C9B48A' });
        const rr = rng(13411);
        for (let i = 0; i < 30; i++) blob(ctx, rr() * W, VV3_BED + 40 + rr() * 640, 6 + rr() * 10, 4 + rr() * 6, t, 13412 + i, { fill: '#A8936A', stroke: null, amp: 0.4 });
        for (let i = 0; i < 4; i++) blob(ctx, 120 + i * 300, VV3_BED + 60 + (i % 2) * 260, 46, 28, t, 13450 + i, { fill: '#8C8A86' });
        // the anchor's crown: falls, drags along the seabed to the cable, lifts it, then flies off
        const lift = snapped ? 0 : 520 * ease.out(strainP);
        const [hx, hy] = vv3_cab(VV3_UH);
        let cx, cy, rot;
        if (t < landT) { cx = 40; cy = lerp(-90, hy - 20, ease.in(span(t, 120.26, landT))); rot = 0.55 + Math.sin(t * 8) * 0.1; }
        else if (t < est) { cx = lerp(40, hx, ease.inOut(span(t, landT, est))) + beat.pulse(t) * 12; cy = hy - 20 - beat.pulse(t) * 8; rot = 0.55; }
        else if (!snapped) { cx = hx + 30 * strainP + Math.sin(t * 60) * 3; cy = hy - 20 - lift; rot = lerp(0.55, 0.25, strainP); }
        else { const q = ease.out(span(t, kat, kat + 0.7)); cx = hx + 30 + 520 * q; cy = hy - 20 - 520 - 1300 * q; rot = 0.25 + q * 1.4; }
        // furrow and dust behind the dragged anchor
        if (t > landT) {
            inkLine(ctx, [[40, hy + 6], [Math.min(cx, hx), hy + 6]], t, 13460, { color: '#9C845B', width: 12, amp: 1.5 });
            if (t < est + 0.3) for (let k = 0; k < 6; k++) {
                const q = ((t * 2.2 + k / 6) % 1);
                ctx.globalAlpha = (1 - q) * 0.7 * (1 - span(t, est, est + 0.3));
                blob(ctx, cx - 60 - q * 140 - k * 10, hy - 10 - q * 110, 26 + q * 40, 20 + q * 30, t, 13465 + k, { fill: '#D9C79E', width: 3 });
            }
            ctx.globalAlpha = 1;
        }
        if (t >= landT) for (let k = 0; k < 7; k++) { // the landing puff
            const q = span(t, landT, landT + 0.6); if (q >= 1) break;
            ctx.globalAlpha = 1 - q;
            blob(ctx, 40 + Math.cos(k) * q * 160, hy - q * 80 - (k % 3) * 20, 30 + q * 40, 22 + q * 30, t, 13475 + k, { fill: '#D9C79E', width: 3 });
            ctx.globalAlpha = 1;
        }
        // the cable (perspective: thick in front, thin far away), lifted into an arch, then cut
        const segs = snapped ? [[0, VV3_UH - 0.02], [VV3_UH + 0.02, 1]] : [[0, 1]];
        const endLift = snapped ? 520 * Math.exp(-(t - kat) * 3.2) * Math.cos((t - kat) * 9) : 0;
        segs.forEach(([u0, u1], si) => {
            const pts = [], widths = [];
            for (let k = 0; k <= 44; k++) {
                const u = lerp(u0, u1, k / 44);
                let [x, y] = vv3_cab(u);
                const bell = Math.exp(-Math.pow((u - VV3_UH) / 0.1, 2));
                y -= (snapped ? Math.max(0, endLift) : lift) * bell;
                if (!snapped) x += 30 * strainP * bell;
                else { // cut ends whip and settle
                    const near = si === 0 ? span(u, VV3_UH - 0.25, VV3_UH - 0.02) : 1 - span(u, VV3_UH + 0.02, VV3_UH + 0.25);
                    const wob = Math.exp(-(t - kat) * 2.5) * Math.sin((t - kat) * 16 + si * 2);
                    x += near * near * (si === 0 ? -80 : 100) * (0.5 + 0.5 * wob);
                }
                pts.push([x, y]); widths.push(lerp(92, 18, u));
            }
            for (let k = 0; k < pts.length - 1; k++) inkLine(ctx, [pts[k], pts[k + 1]], t, 13500 + k, { width: (widths[k] + widths[k + 1]) / 2 + LINE * 2, amp: 0.5 });
            for (let k = 0; k < pts.length - 1; k++) inkLine(ctx, [pts[k], pts[k + 1]], t, 13500 + k, { color: '#2F3440', width: (widths[k] + widths[k + 1]) / 2, amp: 0.5 });
            for (let k = 0; k < pts.length - 1; k++) inkLine(ctx, [[pts[k][0], pts[k][1] - widths[k] * 0.22], [pts[k + 1][0], pts[k + 1][1] - widths[k + 1] * 0.22]], t, 13550 + k, { color: '#5A6272', width: widths[k] * 0.16, amp: 0.3 });
            if (snapped) { // copper core at the cut end
                const e = si === 0 ? pts[pts.length - 1] : pts[0];
                blob(ctx, e[0], e[1], 18, 16, t, 13600 + si, { fill: '#D8843A', width: 4 });
            }
        });
        // the cable's tag: ESTLINK 2, on a stick in the foreground
        const [lx, ly] = vv3_cab(0.76);
        inkLine(ctx, [[lx, ly - 12], [lx - 50, ly - 170]], t, 13610, { width: 5 });
        ctx.save(); ctx.translate(lx - 70, ly - 205); ctx.rotate(-0.06 + Math.sin(t * 3) * 0.04 + (snapped ? Math.sin((t - kat) * 18) * 0.2 * Math.exp(-(t - kat) * 2) : 0));
        box(ctx, -140, -40, 280, 78, 10, t, 13611, { fill: '#F5E6C8' });
        setFont(ctx, 44, { family: FONT.mono, weight: 700 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('ESTLINK 2', 0, 2);
        ctx.restore();
        // the anchor and its long chain up to the keel
        const s = 1.0;
        const ringX = cx + Math.sin(rot) * 205 * s, ringY = cy - Math.cos(rot) * 205 * s;
        v3_chain(ctx, ringX, ringY, kx + 150, VV3_SURF + 60, t, 13620, { link: 30, width: 7, sag: snapped || t >= est ? 0 : 40 });
        v3_drawAnchor(ctx, ringX, ringY, s, rot, t, 13700);
        // sparks: crackle while straining, burst at the snap
        if (t >= kak && !snapped) for (let i = 0; i < 5; i++) {
            if (hash(Math.floor(t * 24) * 5 + i) < 0.4) continue;
            const a = hash(Math.floor(t * 24) * 3 + i) * Math.PI * 2;
            const bx = hx + 30 * strainP, by = hy - lift;
            inkLine(ctx, [[bx, by], [bx + Math.cos(a) * 44, by + Math.sin(a) * 44], [bx + Math.cos(a + 0.6) * 90, by + Math.sin(a + 0.6) * 90]], t, 13720 + i, { color: '#FFF3B0', width: 6, amp: 2 });
        }
        if (snapped) {
            const q = span(t, kat, kat + 0.7), bx = hx + 30, by = hy - 520;
            for (let i = 0; i < 16; i++) {
                const a = (i / 16) * Math.PI * 2 + i, r = 40 + q * (200 + (i % 4) * 60);
                ctx.globalAlpha = 1 - q;
                starShape(ctx, bx + Math.cos(a) * r, by + Math.sin(a) * r, 18 + (i % 3) * 6, t, 13730 + i, i % 2 ? '#FFF3B0' : C.gold);
            }
            ctx.globalAlpha = 1;
        }
        // bubbles rise the whole water column
        for (let i = 0; i < 12; i++) { const q = ((t * 0.45 + i / 12) % 1); blob(ctx, 60 + i * 86 + Math.sin(t * 3 + i) * 10, VV3_BED - q * 1800, 6 + (i % 3) * 3, 6 + (i % 3) * 3, t, 13760 + i, { fill: null, stroke: '#BFE8F5', width: 3, amp: 0.3 }); }
        ctx.restore();
        BEATS.filter((b) => b > landT + 0.05 && b < est - 0.1).forEach((b, i) => sfx(ctx, 'KRRR', 200 + i * 130, 1180 - (i % 2) * 70, 78, b, t, { color: '#E8D6A8', rot: -0.08, dur: 0.38 }));
        sfx(ctx, 'KLANK!', 400, 1060, 120, est, t, { color: '#C9D1DA', rot: -0.12 });
        sfx(ctx, 'NNNNG', 600, 760, 110, kak, t, { color: C.gold, rot: 0.06, dur: 0.85 });
        sfx(ctx, 'POKS!', 540, 820, 210, kat, t, { color: C.high, rot: -0.08, dur: 0.75 });
        flash(ctx, snapped ? Math.exp(-(t - kat) * 9) * 0.75 : 0, '#FFF6C0');
    },
});

// ---------- V3: "Tallinnassa neljätoista senttiä, Helsingissä nolla" (124.42–128.61) ----------
// Stacked split: Tallinna on top, Helsinki below, the cut cable lying in a strip of sea between them.
// Both heroes stand at the same x and on the same scale (px per snt), so the height gap is the fact.
const VV3_K = 24; // px per snt in both halves
function vv3_city(ctx, t, o) {
    const { y0, y1, floorY, values, avg, label, tagText, face, grow, tagP, sweat, bob, armsUp, squash, tint, skyline, titleY } = o;
    const heroX = 700;
    ctx.save(); ctx.beginPath(); ctx.rect(-300, y0, W + 600, y1 - y0); ctx.clip();
    ctx.fillStyle = tint[0]; ctx.fillRect(-300, y0, W + 600, y1 - y0);
    ctx.drawImage(wash(`vv3-split-${label}`, tint[0], tint.slice(1)), 0, Math.max(y0, floorY - 1500));
    ctx.globalAlpha = 0.22; skyline(ctx, t, floorY); ctx.globalAlpha = 1;
    box(ctx, -300, floorY, W + 600, y1 - floorY + 40, 0, t, 13800 + floorY, { fill: '#F5EEDC' });
    for (let gy = floorY + 70; gy < y1; gy += 64) inkLine(ctx, [[-40, gy], [W + 40, gy]], t, 13801 + gy, { color: '#E6DAC2', width: 3, amp: 0.8 }); // chart-paper floor
    // title: city + date, chart style
    setFont(ctx, 64, { family: FONT.display, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.fillText(label, 150, titleY);
    setFont(ctx, 28, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#5E5468'; ctx.fillText('27.12.2024 · snt/kWh, alv 0', 150, titleY + 44);
    // the day's 24 hourly bars, faint
    const bw = 24, gap = 8.5, bx0 = 110;
    ctx.save(); ctx.globalAlpha = 0.33;
    values.forEach((v, i) => {
        const g = ease.out(span(grow, i / 40, i / 40 + 0.4));
        const h = Math.max(6, 6 + v * VV3_K) * g;
        if (h > 1) box(ctx, bx0 + i * (bw + gap), floorY - h, bw, h, 4, t, 13810 + i + floorY, { fill: priceColor(v), width: 3, amp: 0.5 });
    });
    ctx.restore();
    const x1 = bx0 + 24 * (bw + gap) - gap;
    inkLine(ctx, [[bx0 - 20, floorY], [x1 + 20, floorY]], t, 13840 + floorY, { width: 6 });
    setFont(ctx, 24, { family: FONT.sans, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'top';
    for (const [hh, lab] of [[0, '00'], [12, '12'], [24, '24']]) {
        const tx = hh === 24 ? x1 : bx0 + hh * (bw + gap);
        inkLine(ctx, [[tx, floorY], [tx, floorY + 14]], t, 13850 + hh + floorY, { width: 4 });
        ctx.fillText(lab, tx, floorY + 20);
    }
    // the hero: the day's average as a Sä-like bar
    const hh = (60 + avg * VV3_K) * ease.back(grow);
    if (hh > 24) drawSa(ctx, heroX, floorY, 200, hh, t, {
        price: avg, label: tagP > 0 ? tagText : null, tagScale: lerp(0.2, 1.25, ease.back(tagP)), face, sweat, bob, armsUp, squash,
    });
    ctx.restore();
}
function vv3_skylineTal(ctx, t, y) {
    const r = rng(13880);
    for (let k = 0; k < 7; k++) {
        const x = -20 + k * 160, h = 160 + r() * 200, w = 70 + r() * 30;
        box(ctx, x, y - h, w, h, 2, t, 13881 + k, { fill: '#9C4A3A', stroke: null });
        shape(ctx, [[x - 6, y - h], [x + w + 6, y - h], [x + w / 2, y - h - 110 - r() * 80]], t, 13890 + k, { fill: '#9C4A3A', stroke: null });
    }
}
function vv3_skylineHel(ctx, t, y) {
    const pts = [[-40, y]];
    const r = rng(13870);
    for (let x = -20; x < W + 40; x += 70) { const h = 80 + r() * 120; pts.push([x, y - h], [x + 60, y - h]); }
    pts.push([W + 60, y]);
    shape(ctx, pts, t, 13871, { fill: '#5B7FA6', stroke: null, amp: 1 });
    blob(ctx, 330, y - 250, 70, 60, t, 13872, { fill: '#5B7FA6', stroke: null });
    box(ctx, 270, y - 250, 120, 250, 0, t, 13873, { fill: '#5B7FA6', stroke: null });
}
vscene({
    name: 'vv3_split', start: 124.42, end: 128.61,
    draw(ctx, t) {
        const tal = word('Tallinnassa', 124.42).s, nel = word('neljätoista', 125.3).s, sen = word('senttiä', 126.19).s;
        const hel = word('Helsingissä', 126.97).s, nol = word('nolla', 127.98).s;
        const toH = ease.inOut(span(t, hel - 0.3, hel + 0.05)); // whip-tilt from Tallinna down to Helsinki
        const out = ease.inOut(span(t, nol - 0.05, nol + 0.4)); // pull back: both stacked
        const zIn = lerp(1.14, 1.26, span(t, tal, hel - 0.3)) * lerp(1, 1.04, toH);
        const z = lerp(zIn, 1, out) * (1 + 0.04 * punch(t, [nel, sen, nol], 6));
        const fy = lerp(lerp(700, 1180, toH), 960, out);
        const whip = Math.exp(-Math.pow((t - (hel - 0.12)) / 0.12, 2));
        ctx.fillStyle = '#F5EEDC'; ctx.fillRect(0, 0, W, H);
        ctx.save();
        camera(ctx, { zoom: z, y: (960 - fy) * z });
        if (whip > 0.05) ctx.filter = `blur(${(whip * 10).toFixed(1)}px)`;
        const bp = beat.pulse(t);
        vv3_city(ctx, t, {
            y0: -600, y1: 990, floorY: 960, titleY: 480, values: v3_EE, avg: 14.1, label: 'Tallinna', tagText: '14,1 snt', skyline: vv3_skylineTal,
            tint: ['#F6D2B8', '#F2B996', '#F7DDC0', '#EFA98E'],
            grow: span(t, tal - 0.12, tal + 0.45), tagP: span(t, nel, nel + 0.3),
            face: 'worried', sweat: true, bob: bp * 6, armsUp: 0, squash: t >= sen ? Math.sin((t - sen) * 40) * 0.08 * Math.exp(-(t - sen) * 2) : 0,
        });
        vv3_city(ctx, t, {
            y0: 1010, y1: 2600, floorY: 1400, titleY: 1100, values: v3_FI, avg: 0.3, label: 'Helsinki', tagText: '0,3 snt', skyline: vv3_skylineHel,
            tint: ['#D5E8F2', '#BFDCEB', '#E3F1F5', '#C8E6DA'],
            grow: span(t, hel - 0.1, hel + 0.35), tagP: span(t, hel + 0.1, hel + 0.4),
            face: 'happy', bob: t >= nol ? Math.abs(Math.sin((t - nol) * 9)) * 60 * Math.exp(-(t - nol) * 1.5) : bp * 10,
            armsUp: t >= nol ? 1 : bp, squash: bp * 0.4,
        });
        // the Gulf between them: a strip of sea with the cut cable lying in it, sparking in the gap
        box(ctx, -300, 986, W + 600, 30, 0, t, 13900, { fill: '#3F7FB0' });
        for (const sd of [-1, 1]) {
            const pts = [[sd < 0 ? -60 : W + 60, 1000 + sd * 4], [540 + sd * 150, 1004], [540 + sd * 40, 1000 + sd * 6]];
            inkLine(ctx, pts, t, 13910 + sd, { width: 30 + LINE * 2, amp: 1 });
            inkLine(ctx, pts, t, 13910 + sd, { color: '#2F3440', width: 30, amp: 1 });
            blob(ctx, 540 + sd * 40, 1000 + sd * 6, 13, 13, t, 13914 + sd, { fill: '#D8843A', width: 3 });
        }
        if (hash(Math.floor(t * 16)) > 0.35) for (let i = 0; i < 3; i++) {
            const a = hash(Math.floor(t * 16) * 3 + i) * Math.PI * 2;
            inkLine(ctx, [[540, 1000], [540 + Math.cos(a) * 32, 1000 + Math.sin(a) * 32], [540 + Math.cos(a + 0.7) * 64, 1000 + Math.sin(a + 0.7) * 64]], t, 13920 + i, { color: C.gold, width: 5, amp: 1.5 });
        }
        // sweat drops fly off the Tallinn bar on the beats
        const ty = 960 - (60 + 14.1 * VV3_K);
        BEATS.filter((b) => b >= sen - 0.05 && b <= t).forEach((b, i) => {
            const q = span(t, b, b + 0.5); if (q >= 1) return;
            const sd = i % 2 ? 1 : -1;
            ctx.globalAlpha = 1 - q;
            blob(ctx, 700 + sd * (115 + q * 110), ty + 40 - Math.sin(q * Math.PI) * 80 + q * 70, 10, 14, t, 13930 + i, { fill: '#9FD3F5', width: 3 });
            ctx.globalAlpha = 1;
        });
        ctx.filter = 'none';
        ctx.restore();
        sfx(ctx, 'HUHH', 900, 700, 100, sen, t, { color: '#9FD3F5', rot: 0.1 });
        sfx(ctx, 'PLIM!', 420, 1250, 130, nol, t, { color: C.low, rot: -0.12 });
    },
});

// ---------- V4: "mä lämmitin saunan kolme kertaa päivässä" (128.61–131.97) ----------
// The sauna faces the camera: Mä runs into the door (shrinking into depth) and bursts back out to the
// front, red and steaming, three times; the sun climbs and sets over the roof, SIH! stacks up the frame.
vscene({
    name: 'vv3_sauna', start: 128.61, end: 131.97,
    draw(ctx, t) {
        const lam = word('lämmitin', 128.78).s;
        const IN = [129.31, 130.19, 131.07], OUT = [129.75, 130.63, 131.52];
        const outs = OUT.filter((o) => t >= o).length;
        camera(ctx, { zoom: lerp(1.0, 1.06, span(t, 128.61, 131.97)) * (1 + 0.05 * punch(t, [lam, ...OUT], 6)), y: lerp(40, -20, span(t, 128.61, 131.97)) });
        const skies = [['#F7C9B8', '#F4B6A6', '#FBD9C2'], ['#A9D4F0', '#C3E2F5', '#94C6EA'], ['#F5A86B', '#F08A5B', '#F7C07A']];
        const si = Math.min(2, outs);
        ctx.fillStyle = skies[si][0]; ctx.fillRect(-100, -100, W + 200, H + 200);
        ctx.drawImage(wash(`vv3-sky-${si}`, skies[si][0], skies[si].slice(1)), 0, 0);
        // the sun on an arc: low left (morning) -> top (noon) -> down behind the roof (evening)
        const k0 = Math.max(0, outs - 1);
        const arcP = outs === 0 ? 0 : lerp(k0 / 2, outs / 2, ease.inOut(span(t, OUT[k0], OUT[k0] + 0.35)));
        const sa = Math.PI * (1 - arcP), sx = 540 + Math.cos(sa) * 400, sy = 860 - Math.sin(sa) * 360;
        blob(ctx, sx, sy, 64, 64, t, 14001, { fill: si === 2 ? '#F28B3A' : '#F7D36B', width: 5 });
        for (let k = 0; k < 8; k++) { const a = k * Math.PI / 4 + t; inkLine(ctx, [[sx + Math.cos(a) * 82, sy + Math.sin(a) * 82], [sx + Math.cos(a) * 110, sy + Math.sin(a) * 110]], t, 14002 + k, { width: 5, color: '#E8A030' }); }
        // snowy ground
        box(ctx, -60, 1330, W + 120, 700, 0, t, 14010, { fill: '#F2F5F8' });
        // the chimney smokes after "lämmitin": a tall column of smoke up the frame
        const chx = 880;
        if (t >= lam) for (let i = 0; i < 8; i++) {
            const q = ((t - lam) * 0.7 + i / 8) % 1;
            ctx.globalAlpha = (1 - q) * 0.9;
            blob(ctx, chx + 10 + Math.sin(q * 6 + i) * 30 - q * 120, 590 - q * 560, 28 + q * 50, 24 + q * 40, t, 14020 + i, { fill: '#E9EEF2', width: 3 });
        }
        ctx.globalAlpha = 1;
        // the cabin (logs), roof with snow; it shakes while Mä is inside
        const shakeIn = IN.some((a, i) => t > a + 0.35 && t < OUT[i]) ? shake(t, 3, 14030) : { x: 0, y: 0 };
        ctx.save(); ctx.translate(shakeIn.x, shakeIn.y);
        const x0 = 330, x1 = 1140, top = 860, peak = (x0 + x1) / 2;
        box(ctx, chx - 36, 600, 72, 150, 4, t, 14031, { fill: '#7A7A80' });
        shape(ctx, [[x0 - 60, top], [peak, top - 230], [x1 + 60, top]], t, 14032, { fill: '#6B4A3A' });
        shape(ctx, [[x0 - 70, top + 4], [x0 - 40, top - 22], [peak, top - 246], [x1 + 40, top - 22], [x1 + 70, top + 4], [peak, top - 210]], t, 14033, { fill: '#FFFFFF' });
        box(ctx, x0, top, x1 - x0, 520, 6, t, 14034, { fill: '#A8703C' });
        for (let k = 1; k < 9; k++) inkLine(ctx, [[x0, top + k * 58], [x1, top + k * 58]], t, 14035 + k, { color: '#7E5028', width: 5, amp: 1 });
        // the door; opens while Mä passes
        const dx = 480, dy = 950, dw = 240, dh = 430;
        box(ctx, dx - 14, dy - 14, dw + 28, dh + 28, 6, t, 14050, { fill: '#6B4A3A' });
        box(ctx, dx, dy, dw, dh, 4, t, 14051, { fill: '#3A2418' });
        ctx.globalAlpha = 0.6; box(ctx, dx + 20, dy + 30, dw - 40, dh - 60, 4, t, 14052, { fill: '#F28B3A', stroke: null }); ctx.globalAlpha = 1;
        let open = 0;
        IN.forEach((a) => { open = Math.max(open, span(t, a + 0.12, a + 0.2) * (1 - span(t, a + 0.34, a + 0.46))); });
        OUT.forEach((o) => { open = Math.max(open, span(t, o - 0.06, o + 0.02) * (1 - span(t, o + 0.3, o + 0.45))); });
        ctx.save(); ctx.translate(dx, dy); ctx.scale(1 - open * 0.85, 1);
        box(ctx, 0, 0, dw, dh, 4, t, 14053, { fill: '#C68A4C' });
        box(ctx, dw * 0.28, 60, dw * 0.44, 110, 8, t, 14054, { fill: '#F7D49A' });
        blob(ctx, dw - 34, dh / 2, 12, 12, t, 14055, { fill: C.gold, width: 3 });
        ctx.restore();
        // tally on the logs, one chalk mark per round
        for (let k = 0; k < outs; k++) {
            const q = ease.back(span(t, OUT[k], OUT[k] + 0.2));
            inkLine(ctx, [[800 + k * 42, 1000], [800 + k * 42 + 6, lerp(1000, 1140, q)]], t, 14060 + k, { color: '#FFFFFF', width: 13, amp: 1.2 });
        }
        ctx.restore();
        // the cheap price cheers on a chart floor at the left
        chartFloor(ctx, t, 40, 290, 1400, { values: [0.2, 0.3, 0.3, 0.3, 0.4, 0.3, 0.4], barW: 28, gap: 8, skip: [3], ticks: [[60, '06'], [270, '18']], seed: 14100 });
        drawSa(ctx, 165, 1400, 110, 150, t, { price: 0.3, label: '0,3 snt', face: 'happy', tagScale: 0.85, bob: beat.pulse(t) * 24, armsUp: beat.index(t) % 2 ? 1 : 0.2, squash: beat.pulse(t) * 0.5 });
        // Mä: heats the sauna, then runs in (into depth) and out (to the front) three times
        const FRONT = { x: 600, y: 1500, s: 1.42 }, DOOR = { x: 600, y: 1388, s: 0.74 };
        const inside = IN.some((a, i) => t >= a + 0.3 && t < OUT[i] - 0.02);
        if (!inside) {
            let q = 0, red = 0;
            const k = IN.findIndex((a) => t >= a && t < a + 0.3);
            const ko = OUT.findIndex((o) => t >= o - 0.02 && t < o + 0.35);
            if (k >= 0) q = ease.in(span(t, IN[k], IN[k] + 0.3));
            else if (ko >= 0) { q = 1 - ease.out(span(t, OUT[ko] - 0.02, OUT[ko] + 0.35)); red = 1; }
            else if (outs > 0) red = 1 - span(t, OUT[outs - 1] + 0.35, OUT[outs - 1] + 1.2) * 0.5;
            const running = k >= 0 || ko >= 0;
            const flop = outs === 3 ? ease.back(span(t, OUT[2] + 0.35, OUT[2] + 0.6)) : 0;
            const mx = lerp(FRONT.x, DOOR.x, q), my = lerp(FRONT.y, DOOR.y, q), ms = lerp(FRONT.s, DOOR.s, q);
            drawMa(ctx, mx, my, ms, t, {
                towel: t >= lam, lean: running ? (k >= 0 ? 0.05 : -0.05) : -flop * 0.1,
                bob: running ? Math.abs(Math.sin(t * 24)) * 24 : beat.pulse(t) * 12,
                eyes: red > 0.3 ? 'closed' : 'dot', mouth: red > 0.3 ? 'open' : t >= lam ? 'smile' : 'flat', blush: 0.6 + red * 1.6,
                armL: running ? [-0.9, -0.3] : flop ? [-1.3, -0.3] : [1.2, 0.2], armR: running ? [-0.9, -0.3] : flop ? [-1.3, -0.3] : t < lam ? [-0.4, -1.2] : [1.2, 0.2],
                legL: running ? Math.sin(t * 24) * 0.4 : 0.08, legR: running ? -Math.sin(t * 24) * 0.4 : -0.08,
            });
            if (red > 0.3) for (let i = 0; i < 3; i++) { const qq = ((t * 1.2 + i / 3) % 1); ctx.globalAlpha = (1 - qq) * 0.8; blob(ctx, mx - 50 + i * 50, my - ms * 440 - qq * 150, 16 + qq * 16, 14 + qq * 12, t, 14110 + i, { fill: '#FFFFFF', width: 3 }); ctx.globalAlpha = 1; }
        }
        // steam bursts out of the door on each exit and rolls up the frame
        OUT.forEach((o) => {
            if (t < o) return;
            for (let i = 0; i < 8; i++) {
                const q = span(t, o, o + 1.0); if (q >= 1) return;
                ctx.globalAlpha = 1 - q;
                blob(ctx, dx + dw / 2 + (hash(i * 7 + 3) - 0.5) * 260 + Math.sin(q * 4 + i) * 40, dy + 300 - i * 40 - q * (420 + hash(i) * 200), 50 + q * 70, 40 + q * 55, t, 14120 + i, { fill: '#F4F1EA', width: 3 });
            }
            ctx.globalAlpha = 1;
        });
        OUT.forEach((o, i) => sfx(ctx, 'SIH!', [760, 400, 720][i], [860, 690, 520][i], 120 + i * 20, o, t, { color: '#FFFFFF', rot: [-0.14, 0.1, -0.06][i], dur: 0.55 }));
    },
});

// ---------- V5: "Ihan vahingossa, tietty – niinhän ne aina sanoo" (131.97–136.51) ----------
// Above the waterline the tanker whistles innocently; on "tietty" the camera tilts down under the hull,
// where the anchor dangles with a sparking piece of the cable. Then Mä, huge in close-up, side-eyes
// the camera (the tanker still whistling in the window) and the camera snap-zooms on "sanoo".
vscene({
    name: 'vv3_innocent', start: 131.97, end: 136.51,
    draw(ctx, t) {
        const niin = word('niinhän', 134.3).s, sanoo = word('sanoo', 135.78).s, tietty = word('tietty', 133.29).s;
        if (t < niin) {
            const down = ease.inOut(span(t, tietty - 0.15, tietty + 0.4));
            const z = lerp(1.25, 1.16, down) * lerp(1, 1.05, span(t, 131.97, niin)) * (1 + 0.04 * punch(t, [132.38, tietty]));
            const fx = lerp(600, 540, down), fy = lerp(850, 1100, down);
            ctx.fillStyle = '#5E7FB0'; ctx.fillRect(0, 0, W, H);
            ctx.save();
            camera(ctx, { zoom: z, x: (540 - fx) * z, y: (960 - fy) * z });
            ctx.drawImage(wash('vv3-dusk-sea', '#E9B8C8', ['#F2C6A8', '#C9A6D6', '#F7D9C0', '#D9B0C9']), 0, 0);
            const seaY = 900;
            ctx.fillStyle = '#5E7FB0'; ctx.fillRect(-300, seaY, W + 600, 1400);
            const g = ctx.createLinearGradient(0, seaY, 0, seaY + 900); g.addColorStop(0, 'rgba(20,40,80,0)'); g.addColorStop(1, 'rgba(20,32,70,0.7)');
            ctx.fillStyle = g; ctx.fillRect(-300, seaY, W + 600, 1400);
            v3_waves(ctx, t, seaY - 4, 1, 14200, '#8FA9D3', 7);
            const sway = Math.sin((t - 131.97) * Math.PI / 0.88) * 0.035;
            const tx = 470, ty = seaY + 30 + Math.sin(t * 2.2) * 6;
            // under the hull: the anchor hangs on its chain, a snapped cable end on a fluke
            const hawse = [tx + 0.82 * 448, ty - 0.82 * 76];
            const ax = 420 + Math.sin(t * 1.7) * 14, ay = 1060 + Math.sin(t * 2) * 6, as = 0.95, arot = 0.35 + sway * 3;
            v3_chain(ctx, hawse[0], hawse[1], ax, ay, t, 14210, { link: 24, width: 6, sag: 60 });
            v3_drawAnchor(ctx, ax, ay, as, arot, t, 14220);
            const c = Math.cos(arot), sn = Math.sin(arot), lx = -102 * as, ly = 150 * as;
            const fl = [ax + lx * c - ly * sn, ay + lx * sn + ly * c];
            const cab = [[fl[0], fl[1]], [fl[0] - 60, fl[1] + 50], [fl[0] - 46, fl[1] + 150]];
            inkLine(ctx, cab, t, 14230, { width: 28 + LINE * 2 });
            inkLine(ctx, cab, t, 14230, { color: '#2F3440', width: 28 });
            blob(ctx, fl[0] - 46, fl[1] + 154, 13, 13, t, 14231, { fill: '#D8843A', width: 3 });
            if (hash(Math.floor(t * 12)) > 0.45) for (let i = 0; i < 3; i++) { const a = hash(Math.floor(t * 12) * 3 + i) * 6.28; inkLine(ctx, [[fl[0] - 46, fl[1] + 158], [fl[0] - 46 + Math.cos(a) * 34, fl[1] + 158 + Math.sin(a) * 34]], t, 14232 + i, { color: C.gold, width: 5, amp: 1 }); }
            // a fish finds the evidence
            const fishIn = ease.out(span(t, tietty + 0.1, tietty + 0.6));
            v3_fish(ctx, lerp(1200, 760, fishIn), 1250 + Math.sin(t * 3) * 8, 1.1, 1, t, 14240, '#F2D16B', { scared: fishIn > 0.8 });
            v3_drawTanker(ctx, tx, ty, 0.82, t, {
                rock: sway, eyes: 'dot', look: -0.3, lookY: -1, mouth: 'whistle', lit: 1, hat: beat.pulse(t), stowed: false, blush: 0.6,
            });
            ctx.save(); ctx.globalAlpha = 0.35; ctx.fillStyle = '#5E7FB0'; ctx.fillRect(-300, seaY + 22, W + 600, 1400); ctx.restore();
            v3_waves(ctx, t, seaY + 50, 3, 14250, '#8FA9D3', 6);
            // whistled notes rise up the frame on the beats
            BEATS.filter((b) => b >= 131.9 && b <= t).forEach((b, i) => {
                const q = span(t, b, b + 1.4); if (q >= 1) return;
                ctx.globalAlpha = 1 - q;
                v3_musicNote(ctx, 690 + q * 90 + Math.sin(q * 8 + i) * 30, 860 - q * 420, 1.0 + (i % 2) * 0.3, t, 14260 + i * 3);
                ctx.globalAlpha = 1;
            });
            ctx.restore();
            sfx(ctx, 'FIIU~', 700, 560, 96, 132.38, t, { color: '#FFFFFF', rot: -0.08, dur: 0.8 });
            sfx(ctx, '!', 820, 1110, 120, tietty + 0.55, t, { color: C.gold, rot: 0.1, dur: 0.6 });
            return;
        }
        // Mä in close-up, deadpan side-eye to the camera; the tanker still whistling in the window
        const snap = ease.out(span(t, sanoo, sanoo + 0.12));
        const x = 430, feet = 2100, s = 3.2, bob = beat.pulse(t) * 4;
        const headY = feet - s * (326 + bob);
        const z = lerp(1.0, 1.06, span(t, niin, sanoo)) * lerp(1, 1.38, snap);
        const fx = lerp(540, x + 20, snap), fy = lerp(lerp(990, 960, span(t, niin, sanoo)), headY, snap);
        ctx.fillStyle = '#EAD7BC'; ctx.fillRect(0, 0, W, H);
        camera(ctx, { zoom: z, x: (540 - fx) * z, y: (960 - fy) * z });
        ctx.drawImage(wash('vv3-livingroom', '#EAD7BC', ['#F2E2C8', '#E5C9A6', '#F3E6D2', '#DCC0A0']), 0, 0);
        // the window with the sea and the small tanker, high on the right
        const wx = 600, wy = 450, ww = 420, wh = 320;
        box(ctx, wx - 16, wy - 16, ww + 32, wh + 32, 6, t, 14300, { fill: '#E9DCC4' });
        ctx.save(); ctx.beginPath(); ctx.rect(wx, wy, ww, wh); ctx.clip();
        ctx.drawImage(wash('vv3-dusk-sea', '#E9B8C8', ['#F2C6A8', '#C9A6D6', '#F7D9C0', '#D9B0C9']), wx - 300, wy - 300);
        ctx.fillStyle = '#5E7FB0'; ctx.fillRect(wx, wy + 210, ww, 200);
        v3_drawTanker(ctx, wx + 220, wy + 228 + Math.sin(t * 2.2) * 3, 0.3, t, { eyes: 'dot', look: -0.3, lookY: -1, mouth: 'whistle', hat: beat.pulse(t), stowed: false, rock: Math.sin(t * 3.5) * 0.04 });
        BEATS.filter((b) => b >= niin - 1 && b <= t).forEach((b, i) => { const q = span(t, b, b + 1.2); if (q >= 1) return; ctx.globalAlpha = 1 - q; v3_musicNote(ctx, wx + 320 + q * 50, wy + 170 - q * 140, 0.5, t, 14310 + i * 3); ctx.globalAlpha = 1; });
        ctx.restore();
        box(ctx, wx, wy, ww, wh, 4, t, 14301, { fill: null });
        inkLine(ctx, [[wx + ww / 2, wy], [wx + ww / 2, wy + wh]], t, 14302, { width: 10, color: '#E9DCC4' });
        // a plant to make it a room
        box(ctx, 760, 1300, 130, 130, 12, t, 14320, { fill: '#C4683A' });
        for (let k = 0; k < 5; k++) blob(ctx, 825 + (k - 2) * 36, 1236 - (k % 2) * 44 + Math.sin(t * 2 + k) * 4, 28, 54, t, 14321 + k, { fill: '#3F8A5A' });
        // Mä, huge, head turned a little away; eyes slide to the camera
        const slide = ease.inOut(span(t, niin, niin + 0.35));
        drawMa(ctx, x, feet, s, t, { eyes: 'dot', look: lerp(-0.6, 1.0, slide), mouth: 'flat', tilt: -0.08, blush: 0.3, bob, armL: [1.3, 0.1], armR: [1.3, 0.1] });
        // heavy half-closed lids for the deadpan look, one brow up on "sanoo"
        ctx.save(); ctx.translate(x, headY); ctx.rotate(-0.08); ctx.scale(s, s);
        for (const sd of [-1, 1]) {
            const ex = sd * 22 + lerp(-0.6, 1.0, slide) * 8, ey = 6;
            ctx.save(); ctx.beginPath(); ctx.arc(ex, ey, 17, 0, Math.PI * 2); ctx.clip();
            ctx.fillStyle = C.skin; ctx.fillRect(ex - 20, ey - 20, 40, 19);
            ctx.restore();
            inkLine(ctx, [[ex - 16, ey - 1], [ex + 16, ey - 1]], t, 14330 + sd, { width: 3.5, amp: 0.3 });
            const up = sd > 0 ? ease.back(span(t, sanoo, sanoo + 0.2)) * 12 : 0;
            inkLine(ctx, [[ex - 16, ey - 28 - up], [ex + 14, ey - 30 - up * 1.3]], t, 14334 + sd, { width: 4.5, amp: 0.3 });
        }
        ctx.restore();
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        sfx(ctx, '...', 230, 640, 140, niin + 0.4, t, { color: '#FFFFFF', rot: 0, dur: 1.1 });
        sfx(ctx, 'TSING!', 760, 560, 130, sanoo, t, { color: C.gold, rot: 0.1, dur: 0.6 });
    },
});

// ---------- V6: "Fingrid, pidä valot päällä" (136.51–138.69) ----------
// A tall pylon fills the frame. Close on Mä hugging its leg; the camera climbs the tower to its
// blushing face as the hearts rise, then pulls back: the town lights blink and stay on.
vscene({
    name: 'vv3_pylon', start: 136.51, end: 138.69,
    draw(ctx, t) {
        const pida = word('pidä', 137.22).s, valot = word('valot', 137.59).s, paalla = word('päällä', 138.04).s;
        const up = ease.inOut(span(t, pida - 0.1, valot + 0.05)), back = ease.inOut(span(t, paalla - 0.15, paalla + 0.3));
        const z0 = lerp(lerp(1.3, 1.24, up), 1.0, back);
        const fx = lerp(lerp(520, 660, up), 540, back), fy = lerp(lerp(1140, 800, up), 960, back);
        const z = z0 * (1 + 0.04 * punch(t, [pida, valot, paalla]));
        ctx.fillStyle = '#22305A'; ctx.fillRect(0, 0, W, H);
        ctx.save();
        camera(ctx, { zoom: z, x: (540 - fx) * z, y: (960 - fy) * z });
        ctx.drawImage(wash('vv3-town-night', '#22305A', ['#2B3A66', '#33507A', '#1E2A4A', '#3A2F5E']), 0, 0);
        v3_stars(ctx, t, 14400, 90, 1000);
        blob(ctx, 200, 560, 54, 54, t, 14399, { fill: '#F7EBC0', width: 4 });
        // the town behind, lights: out just before "valot", back on it, glowing on "päällä"
        const black = t >= valot - 0.22 && t < valot ? (Math.floor(t * 28) % 2 ? 0.25 : 0) : 1;
        const glow = (t >= valot ? Math.exp(-(t - valot) * 4) : 0) + (t >= paalla ? Math.exp(-(t - paalla) * 3) : 0);
        const r = rng(14402);
        const houses = [];
        for (let k = 0; k < 9; k++) {
            const hx = -30 + k * 122, hh = 120 + r() * 100, hw = 100, base = 1150 - (k % 2) * 14;
            houses.push([hx + hw / 2, base - hh - 44]);
            box(ctx, hx, base - hh, hw, hh, 4, t, 14410 + k, { fill: '#3B4466', width: 4, amp: 0.8 });
            shape(ctx, [[hx - 10, base - hh + 2], [hx + hw / 2, base - hh - 52], [hx + hw + 10, base - hh + 2]], t, 14420 + k, { fill: '#2A2F48', width: 4, amp: 0.6 });
            for (let j = 0; j < 4; j++) {
                const on = black >= 1 || (black > 0 && (k + j) % 3 === 0);
                const wx = hx + 16 + (j % 2) * 42, wy = base - hh + 26 + Math.floor(j / 2) * 48;
                if (wy + 32 > base - 4) continue;
                if (on && glow > 0.05) { ctx.globalAlpha = clamp(glow) * 0.55; blob(ctx, wx + 13, wy + 16, 36, 36, t, 14440 + k * 4 + j, { fill: '#FFE08A', stroke: null }); ctx.globalAlpha = 1; }
                box(ctx, wx, wy, 26, 32, 3, t, 14480 + k * 4 + j, { fill: on ? '#FFD66B' : '#1B2340', width: 3, amp: 0.5 });
            }
        }
        box(ctx, -60, 1140, W + 120, 900, 0, t, 14401, { fill: '#E8EEF5' });
        // the pylon: lattice legs, two cross-arms with insulators, wires down to the houses, a blushing face
        const px = 700, base = 1440, topY = 470;
        const sq = beat.pulse(t) * 0.02;
        ctx.save(); ctx.translate(px, base); ctx.scale(1 + sq, 1 - sq); ctx.translate(-px, -base);
        const wAt = (y) => lerp(230, 44, (base - y) / (base - topY));
        for (const yy of [560, 680]) for (const sd of [-1, 1]) {
            const ex = px + sd * 330;
            const to = sd < 0 ? houses[yy === 560 ? 1 : 3] : [W + 80, yy + 300];
            inkLine(ctx, [[ex, yy + 46], [lerp(ex, to[0], 0.5), lerp(yy + 46, to[1], 0.5) + 50], to], t, 14520 + yy + sd, { width: 4, amp: 0.6 });
        }
        for (const sd of [-1, 1]) inkLine(ctx, [[px + sd * 230, base], [px + sd * 44, topY]], t, 14530 + sd, { color: '#8C96A3', width: 18, amp: 0.8 });
        for (let k = 0; k < 10; k++) {
            const y0 = base - k * 100, y1 = Math.max(topY, base - (k + 1) * 100);
            if (y0 <= topY) break;
            inkLine(ctx, [[px - wAt(y0), y0], [px + wAt(y1), y1]], t, 14540 + k, { color: '#8C96A3', width: 7, amp: 0.6 });
            inkLine(ctx, [[px + wAt(y0), y0], [px - wAt(y1), y1]], t, 14560 + k, { color: '#8C96A3', width: 7, amp: 0.6 });
        }
        for (const yy of [560, 680]) {
            inkLine(ctx, [[px - 340, yy], [px + 340, yy]], t, 14580 + yy, { color: '#8C96A3', width: 16, amp: 0.6 });
            for (const sd of [-1, 1]) box(ctx, px + sd * 330 - 9, yy, 18, 46, 6, t, 14590 + yy + sd, { fill: '#D8E2EC', width: 3 });
        }
        const fy0 = 840;
        blob(ctx, px, fy0, 110, 86, t, 14600, { fill: '#C9D2DC', width: 5 });
        const look = -16;
        for (const sd of [-1, 1]) {
            inkLine(ctx, [[px + sd * 40 - 13 + look, fy0 - 10], [px + sd * 40 + look, fy0 - 20], [px + sd * 40 + 13 + look, fy0 - 10]], t, 14602 + sd, { width: 5.5 });
            ctx.globalAlpha = 0.65 + 0.3 * beat.pulse(t); blob(ctx, px + sd * 66 + look, fy0 + 18, 25, 14, t, 14604 + sd, { fill: C.cheek, stroke: null }); ctx.globalAlpha = 1;
        }
        inkLine(ctx, [[px - 24 + look, fy0 + 32], [px - 10 + look, fy0 + 40], [px + 4 + look, fy0 + 32], [px + 18 + look, fy0 + 40]], t, 14606, { width: 5 });
        ctx.restore();
        // Mä hugs the pylon's left leg, cheek pressed to it, squeezing on the beat
        const squeeze = beat.pulse(t);
        drawMa(ctx, 470, 1450, 1.3, t, {
            eyes: 'closed', mouth: 'smile', blush: 1.5, lean: 0.1 + squeeze * 0.03, tilt: 0.16,
            armL: [2.95, 0.25 - squeeze * 0.15], armR: [0.2, 0.55 + squeeze * 0.2], bob: squeeze * 6,
        });
        // hearts rise from Mä up the tower to its face
        for (let i = 0; i < 8; i++) {
            const s0 = 136.55 + i * 0.25; if (t < s0) continue;
            const q = span(t, s0, s0 + 1.3); if (q >= 1) continue;
            ctx.globalAlpha = 1 - q;
            heart(ctx, lerp(520, 520 + (i % 3) * 110, q) + Math.sin(q * 6 + i) * 20, lerp(980, 640, q), 26 + 8 * Math.sin(i), t, 14610 + i);
            ctx.globalAlpha = 1;
        }
        ctx.restore();
        sfx(ctx, 'RUTIS', 280, 900, 110, pida, t, { color: C.cheek, rot: -0.15, dur: 0.5 });
        sfx(ctx, 'PLIM!', 220, 800, 120, valot, t, { color: '#FFD66B', rot: -0.1, dur: 0.45 });
        sfx(ctx, 'PLIM!', 300, 900, 140, paalla, t, { color: '#FFD66B', rot: 0.1, dur: 0.6 });
    },
});
