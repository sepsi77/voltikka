// Outro 195.42–203.2 s and credits 203.2–210 s.
// January's price is anyone's guess: the crystal ball only swirls "?", Sä's tag spins like a slot
// machine, futures float in as dashed ghost bars and whisper; Mä shrugs and smiles at Sä, and the
// curtains close for the credits. The song ends at 204.76 s; the credits fade to black at 210.
// Seeds 19000–19999.

meterKey(195.9, 25); meterKey(196.5, 3); meterKey(197.1, 38); meterKey(197.7, 1); meterKey(198.3, 22);
meterKey(198.9, -1); meterKey(199.5, 14); meterKey(200.6, 9); meterKey(203.1, 9);

const OU_SLOT = [3.1, 48, -0.4, 12, 0.9, 27, 6.5, 19, 1.8, 35, 0.2, 9.4];

function ou_room(ctx, t) {
    ctx.drawImage(wash('ou-room', '#2E2A55', ['#3E3A72', '#2A2F5E', '#4A3466', '#26335A']), 0, 0);
    for (let x = 60; x < W; x += 140) inkLine(ctx, [[x, 0], [x, 800]], t, 19000 + x, { color: '#3A3668', width: 10, amp: 0.6 });
    nightWindow(ctx, t, 1250, 150, 380, 330, 19010, { moon: false, snow: 34 });
    // tear-off calendar: January, every day a question mark
    const cx = 250, cy = 150;
    box(ctx, cx, cy, 230, 270, 10, t, 19020, { fill: '#FBF6EC' });
    box(ctx, cx, cy, 230, 70, 10, t, 19021, { fill: C.high });
    setFont(ctx, 40, { family: FONT.sans, weight: 900 }); ctx.fillStyle = '#FFFFFF'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText('TAMMIKUU', cx + 115, cy + 37);
    setFont(ctx, 140, { family: FONT.display, weight: 800 }); ctx.fillStyle = INK; ctx.fillText('?', cx + 115, cy + 175 + Math.sin(t * 5) * 4);
    for (const rx of [40, 115, 190]) blob(ctx, cx + rx, cy - 4, 9, 9, t, 19022 + rx, { fill: '#9AA4AE', width: 3 });
    box(ctx, -40, 800, W + 80, 320, 0, t, 19030, { fill: '#5A3A5E' });
    inkLine(ctx, [[-20, 800], [W + 20, 800]], t, 19031, { width: 6 });
}
function ou_ball(ctx, x, y, r, t, { q = 1 } = {}) {
    box(ctx, x - r * 0.7, y + r * 0.78, r * 1.4, r * 0.4, 10, t, 19040, { fill: '#8A5A32' });
    ctx.save(); ctx.shadowColor = '#B89CFF'; ctx.shadowBlur = 60;
    const g = ctx.createRadialGradient(x - r * 0.3, y - r * 0.3, r * 0.1, x, y, r);
    g.addColorStop(0, '#E9E0FF'); g.addColorStop(0.5, '#9B83E6'); g.addColorStop(1, '#4B3A8C');
    ctx.fillStyle = g; ctx.beginPath(); ctx.arc(x, y, r, 0, Math.PI * 2); ctx.fill();
    ctx.restore();
    ctx.save(); ctx.beginPath(); ctx.arc(x, y, r - 4, 0, Math.PI * 2); ctx.clip();
    for (let k = 0; k < 3; k++) {
        const pts = []; for (let i = 0; i < 40; i++) { const a = i * 0.25 + t * 2.4 + k * 2.1, rr = 8 + i * (r / 44); pts.push([x + Math.cos(a) * rr, y + Math.sin(a) * rr]); }
        ctx.globalAlpha = 0.45; inkLine(ctx, pts, t, 19041 + k, { color: '#F4EEFF', width: 4, amp: 0.3 }); ctx.globalAlpha = 1;
    }
    ctx.save(); ctx.translate(x, y); ctx.rotate(Math.sin(t * 3) * 0.4); const sc = 0.8 + 0.2 * Math.sin(t * 5); ctx.scale(sc, sc);
    ctx.globalAlpha = q; setFont(ctx, r * 1.2, { family: FONT.display, weight: 800 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.lineJoin = 'round'; ctx.lineWidth = 10; ctx.strokeStyle = '#2B2440'; ctx.strokeText('?', 0, 4); ctx.fillStyle = '#FFF3B0'; ctx.fillText('?', 0, 4);
    ctx.restore();
    ctx.restore();
    blob(ctx, x, y, r, r, t, 19045, { fill: null });
    ctx.save(); ctx.globalAlpha = 0.6; blob(ctx, x - r * 0.4, y - r * 0.45, r * 0.18, r * 0.1, t, 19046, { fill: '#FFFFFF', stroke: null }); ctx.restore();
}
// A future: a dashed ghost of a price bar, whispering. (x, y) = bottom centre.
function ou_ghost(ctx, x, y, w, h, t, seed, { label = '', alpha = 1, whisper = false } = {}) {
    ctx.save(); ctx.globalAlpha = alpha;
    const pts = [[-w / 2, -h + 18], [-w / 2 + 18, -h], [w / 2 - 18, -h], [w / 2, -h + 18]];
    for (let i = 0; i <= 6; i++) { const xx = w / 2 - (i / 6) * w; pts.push([xx, (i % 2 ? -14 : 0) + Math.sin(t * 6 + i) * 4]); }
    ctx.translate(x, y);
    smoothClosed(ctx, jitter(pts, t, seed, 1));
    ctx.fillStyle = 'rgba(233,238,245,0.45)'; ctx.fill();
    ctx.setLineDash([14, 10]); ctx.lineDashOffset = -t * 30; ctx.lineWidth = 5; ctx.strokeStyle = '#E9EEF5'; ctx.stroke(); ctx.setLineDash([]);
    for (const s of [-1, 1]) blob(ctx, s * w * 0.2, -h + 46, 7, 10, t, seed + 1 + s, { fill: '#2B2440', stroke: null });
    if (whisper) blob(ctx, w * 0.1, -h + 78, 6, 7, t, seed + 4, { fill: '#2B2440', stroke: null });
    else inkLine(ctx, [[-8, -h + 78], [8, -h + 78]], t, seed + 4, { color: '#2B2440', width: 4 });
    setFont(ctx, 26, { family: FONT.sans, weight: 900 }); ctx.textAlign = 'center'; ctx.textBaseline = 'top';
    ctx.fillStyle = '#E9EEF5'; ctx.fillText(label, 0, 14);
    ctx.restore();
}
function ou_curtain(ctx, t, close, sway = 0) {
    for (const side of [-1, 1]) {
        const outer = side < 0 ? -400 : W + 400;
        const edge = side < 0 ? lerp(-60, W / 2 + 14, close) : lerp(W + 60, W / 2 - 14, close);
        const pts = [[outer, -300], [edge, -300], [edge, -100]];
        for (let y = 40; y < H + 100; y += 120) pts.push([edge + Math.sin(y * 0.01 + t * 1.5 + side) * (8 + sway), y]);
        pts.push([edge, H + 200], [edge, H + 300], [outer, H + 300]);
        shape(ctx, pts, t, 19100 + side, { fill: C.curtain, amp: 1 });
        for (let k = 1; k < 8; k++) {
            const fx = lerp(side < 0 ? -60 : W + 60, edge, k / 8);
            const fold = [[fx, 0], [fx + Math.sin(t * 1.2 + k) * (6 + sway), 420], [fx, 760], [fx + Math.sin(t + k) * 5, H]];
            inkLine(ctx, fold, t, 19110 + k * side, { color: '#9E2220', width: 9, amp: 1 });
            ctx.save(); ctx.globalAlpha = 0.35; inkLine(ctx, fold.map(([a, b]) => [a + 18, b]), t, 19130 + k * side, { color: '#F06A60', width: 5, amp: 1 }); ctx.restore();
        }
    }
    const pts = [[-20, -20], [W + 20, -20], [W + 20, 70]];
    for (let x = W; x >= 0; x -= 120) pts.push([x, 104], [x - 60, 72]);
    pts.push([-20, 70]);
    shape(ctx, pts, t, 19150, { fill: C.curtain, amp: 1 });
    const fr = []; for (let x = -20; x <= W + 20; x += 60) fr.push([x, 106 + (Math.floor(x / 60) % 2 ? 6 : 0)]);
    inkLine(ctx, fr, t, 19151, { color: C.gold, width: 8, amp: 0.6 });
}

// ---------- O1: "Mitä tammikuu maksaa? Sitä ei kukaan tiedä." (195.42–199.51) ----------
scene({
    name: 'ou_kristallipallo', start: 195.42, end: 199.51,
    meterWobble: () => 16,
    draw(ctx, t) {
        const t0 = 195.42, tammikuu = word('tammikuu', 195.94).s, sita = word('Sitä', 197.75).s, tieda = word('tiedä', 198.57).s;
        const push = ease.inOut(span(t, t0, sita)), pull = ease.out(span(t, sita, sita + 0.5));
        const bx = 860, by = 650;
        const z = lerp(1, 1.15, push) * lerp(1, 1 / 1.15, pull) * (1 + 0.03 * beat.down(t));
        camera(ctx, { zoom: z, x: lerp(0, 115, push) * (1 - pull), y: lerp(0, -40, push) * (1 - pull) });
        ou_room(ctx, t);
        // Sä: the tag spins like a slot machine, then gives up: "? snt"
        const sx = 1330, sy = 880;
        chartFloor(ctx, t, 1200, 1460, sy, { ticks: [[1240, '1.1.'], [1430, '31.1.']], seed: 19200 });
        const gaveUp = t >= tieda;
        const v = OU_SLOT[Math.max(0, beat.index(t)) % OU_SLOT.length];
        if (!gaveUp && v < 0) br_saNeg(ctx, sx, sy, 150, 60, t, { price: v, face: 'dots', tagScale: 0.9 });
        else drawSa(ctx, sx, sy, 150, gaveUp ? 230 : 90 + clamp(v, 0, 40) * 6, t, {
            price: gaveUp ? 12 : v, label: gaveUp ? '? snt' : undefined, face: gaveUp ? 'worried' : 'dots',
            squash: beat.pulse(t, 8) * 0.4, armsUp: gaveUp ? 0.55 + 0.1 * Math.sin(t * 8) : 0.1, look: -5,
        });
        // the table, the ball and Mä reading it
        box(ctx, 600, 760, 520, 230, 18, t, 19210, { fill: '#6B2D7A' });
        for (let i = 0; i < 9; i++) blob(ctx, 625 + i * 59, 990, 30, 14, t, 19212 + i, { fill: '#6B2D7A' });
        for (let i = 0; i < 4; i++) starShape(ctx, 680 + i * 120, 840 + (i % 2) * 50, 14, t, 19225 + i, C.gold);
        blob(ctx, 860, 760, 280, 30, t, 19220, { fill: '#7E3A8F' });
        const mx = 560, my = 960;
        const shrug = t >= tieda;
        drawMa(ctx, mx, my, 1.0, t, shrug
            ? { armL: [0.6, -1.3], armR: [0.6, -1.3], eyes: 'dot', mouth: 'flat', look: 1, tilt: 0.1, bob: beat.pulse(t) * 6 }
            : { armL: [2.6, 0.5], armR: [0.25, -0.25], eyes: t >= tammikuu ? 'wide' : 'dot', mouth: 'o', look: 1, tilt: Math.sin(t * 3) * 0.05 });
        br_plaster(ctx, mx, my, 1.0, t, shrug ? beat.pulse(t) * 6 : 0, shrug ? 0.1 : 0);
        ou_ball(ctx, bx, by, 110, t);
        if (!shrug) for (let i = 0; i < 4; i++) { const a = t * 2 + i * 1.57; ctx.save(); ctx.globalAlpha = 0.7; starShape(ctx, bx + Math.cos(a) * 160, by + Math.sin(a) * 60 - 40, 10, t, 19230 + i, '#FFF3B0'); ctx.restore(); }
        // question marks pop out of the ball on the beats of "Sitä ei kukaan tiedä"
        BEATS.filter((b) => b >= sita - 0.1 && b < 199.5).forEach((b, i) => {
            const p = span(t, b, b + 1.1); if (p <= 0 || p >= 1) return;
            const ang = -Math.PI / 2 + (i % 2 ? 0.5 : -0.5) * (1 + i * 0.2);
            const x = bx + Math.cos(ang) * (60 + p * 300), y = by + Math.sin(ang) * (60 + p * 260);
            ctx.save(); ctx.globalAlpha = 1 - p * p; ctx.translate(x, y); ctx.rotate(Math.sin(t * 6 + i) * 0.3);
            setFont(ctx, 90 + i * 8, { family: FONT.display, weight: 800 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.lineJoin = 'round'; ctx.lineWidth = 12; ctx.strokeStyle = INK; ctx.strokeText('?', 0, 0); ctx.fillStyle = ['#FFF3B0', '#B89CFF', '#7FD8F0'][i % 3]; ctx.fillText('?', 0, 0);
            ctx.restore();
        });
        flash(ctx, (1 - span(t, t0, t0 + 0.35)));
    },
});

// ---------- O2: "Futuurit kuiskaa jotain… mä elän vartin kerrallaan." (199.51–203.2) ----------
scene({
    name: 'ou_futuurit', start: 199.51, end: 203.2,
    meterWobble: () => 5,
    draw(ctx, t) {
        const t0 = 199.51, kuiskaa = word('kuiskaa', 200.24).s, jotain = word('jotain', 200.69).s, ma = word('mä', 201.32).s, vartin = word('vartin', 201.96).s, kerr = word('kerrallaan', 202.28).s;
        const drift = ease.inOut(span(t, t0, 203.2));
        camera(ctx, { zoom: lerp(1.14, 1.04, drift), x: lerp(-60, 40, drift), y: 20 });
        ou_room(ctx, t);
        const mx = 840, my = 960;
        const [hx, hy] = br_maHead(mx, my, 1.0);
        // three futures float in as dashed ghost bars and whisper into her ear
        const gone = ease.in(span(t, ma, ma + 0.5));
        const ghosts = [['TAMMI', 160, kuiskaa], ['HELMI', 200, jotain], ['MAALIS', 130, jotain + 0.3]];
        ghosts.forEach(([label, h, wt], i) => {
            const inP = ease.out(span(t, t0 + i * 0.2, t0 + 0.7 + i * 0.2));
            const lean = ease.inOut(span(t, wt - 0.15, wt + 0.15)) * (1 - ease.inOut(span(t, wt + 0.45, wt + 0.7)));
            const homeX = 330 + i * 150, homeY = 680 + Math.sin(t * 2 + i) * 18;
            const earX = hx - 100, earY = hy + h * 1.25 - 50;
            const x = lerp(lerp(-200, homeX, inP), earX, lean) + gone * (i - 1) * 200, y = lerp(homeY, earY, lean) - gone * 200;
            ou_ghost(ctx, x, y, 124, h * 1.25, t, 19300 + i * 10, { label, alpha: 1 - gone, whisper: lean > 0.5 });
        });
        sfx(ctx, 'psst…', hx - 230, hy - 110, 60, kuiskaa, t, { color: '#E9EEF5', rot: -0.08, dur: 0.6 });
        sfx(ctx, 'psst…', hx - 260, hy - 50, 60, jotain, t, { color: '#E9EEF5', rot: 0.08, dur: 0.6 });
        sfx(ctx, 'PUF', 520, 420, 80, ma + 0.15, t, { color: '#E9EEF5', rot: -0.1, dur: 0.5 });
        // Sä hops to her side
        const hop = ease.inOut(span(t, vartin - 0.2, vartin + 0.3));
        const sx = lerp(1420, 1080, hop), sy = 900;
        chartFloor(ctx, t, 980, 1500, sy, { ticks: [[1020, '00:00'], [1460, '00:15']], seed: 19400 });
        drawSa(ctx, sx, sy - Math.sin(hop * Math.PI) * 80, 140, 240, t, { price: 2.8, face: t >= ma ? 'happy' : 'dots', look: -5, armsUp: t >= vartin ? 0.8 : 0.2, bob: beat.pulse(t, 5) * 8 });
        if (t >= vartin) br_blush(ctx, sx, sy - 240 + 75, 140, t, 19410, 0.7);
        // Mä listens, then shrugs and smiles at Sä
        const shrug = t >= ma;
        drawMa(ctx, mx, my, 1.0, t, shrug
            ? { armL: [0.6, -1.3], armR: t >= vartin ? [0.1, 0.4] : [0.6, -1.3], eyes: t >= vartin ? 'closed' : 'dot', mouth: 'smile', look: 1, blush: 1, tilt: 0.08, bob: beat.pulse(t, 5) * 8 }
            : { armL: [1.25, 0.15], armR: [1.25, 0.15], eyes: 'wide', mouth: 'o', look: -1, tilt: -0.12 });
        br_plaster(ctx, mx, my, 1.0, t, shrug ? beat.pulse(t, 5) * 8 : 0, shrug ? 0.08 : -0.12);
        for (let i = 0; i < 5; i++) {
            const s0 = vartin + i * 0.2; if (t < s0) continue;
            const p = span(t, s0, s0 + 1.3); ctx.save(); ctx.globalAlpha = 1 - p;
            heart(ctx, 960 + Math.sin(i * 2.3) * 90, lerp(520, 300, p), 18 + (i % 2) * 8, t, 19420 + i);
            ctx.restore();
        }
        // the curtains close (in screen space, so they meet exactly where the credits curtain hangs)
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ou_curtain(ctx, t, ease.inOut(span(t, kerr, 203.2)));
    },
});

// ---------- O3: credits on the closed curtain (203.2–210) ----------
scene({
    name: 'ou_lopputekstit', start: 203.2, end: 210.5,
    noKaraoke: true, noMeter: true, noWatermark: true,
    draw(ctx, t) {
        const t0 = 203.2;
        ctx.fillStyle = '#2A1020'; ctx.fillRect(0, 0, W, H);
        ou_curtain(ctx, t, 1, 4 * Math.exp(-(t - t0) * 1.5));
        // a soft spotlight on the curtain
        const g = ctx.createRadialGradient(W / 2, 470, 60, W / 2, 470, 760);
        g.addColorStop(0, 'rgba(255,236,200,0.34)'); g.addColorStop(1, 'rgba(255,236,200,0)');
        ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
        // sparkles
        for (let i = 0; i < 16; i++) {
            const r = rng(19500 + i), x = 280 + r() * 1360, y = 180 + r() * 560;
            const tw = Math.sin(t * (2 + r() * 2) + i * 1.7);
            if (tw < 0.1) continue;
            ctx.save(); ctx.globalAlpha = tw; starShape(ctx, x, y, 8 + tw * 10, t, 19520 + i, '#FFF3B0'); ctx.restore();
        }
        slam(ctx, 'Vartti kerrallaan', W / 2, 410, 150, t0 + 0.35, t, { stretch: 'condensed', color: C.gold, stroke: INK, strokeWidth: 16, rot: -0.02, dur: 0.2 });
        slam(ctx, 'Tehty rakkaudesta pörssisähköön', W / 2, 530, 58, t0 + 1.0, t, { family: FONT.sans, weight: 900, color: '#FFFFFF', stroke: INK, strokeWidth: 10, dur: 0.2 });
        slam(ctx, 'voltikka.fi', W / 2, 650, 76, t0 + 1.6, t, { color: '#FFFFFF', stroke: INK, strokeWidth: 12, rot: 0.02, dur: 0.2 });
        // a small quarter bar keeps dancing (136 bpm continues after the music)
        const bt = 0.441, ph = ((t - 202.455) / bt) % 1, n = Math.floor((t - 202.455) / bt);
        const pulse = Math.exp(-ph * bt * 7);
        if (t > t0 + 2.0) {
            const inP = ease.back(span(t, t0 + 2.0, t0 + 2.4));
            chartFloor(ctx, t, 880, 1040, 930, { ticks: [[960, '00:00']], seed: 19600 });
            ctx.save(); ctx.translate(960, 930); ctx.rotate((n % 2 ? 0.08 : -0.08) * pulse); ctx.translate(-960, -930);
            drawSa(ctx, 960, 930, 96, 150 * inP, t, { price: 2.8, face: n % 2 ? 'happy' : 'star', bob: pulse * 26, squash: pulse * 0.35, armsUp: n % 2 ? 1 : 0.2, tagScale: 0.8 });
            ctx.restore();
            for (let i = 0; i < 3; i++) {
                const s0 = t0 + 2.6 + i * 1.6, p = span(t, s0, s0 + 1.6);
                if (p <= 0 || p >= 1) continue;
                ctx.save(); ctx.globalAlpha = Math.sin(p * Math.PI); heart(ctx, 1020 + Math.sin(i * 2) * 40, lerp(780, 660, p), 14, t, 19610 + i); ctx.restore();
            }
        }
        flash(ctx, (1 - span(t, t0, t0 + 0.25)) * 0.5, '#000');
        flash(ctx, span(t, 209.0, 210.0), '#000');
    },
});
