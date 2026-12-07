// Vertical outro 195.42–203.2 s and credits 203.2–210.5 s (the story is in scenes/outro.js).
// O1 a tall snowy January room: the calendar and the window stacked above, Mä peering over a big
//    crystal ball that only swirls "?", question marks rising up the frame, Sä's tag spinning like a
//    slot machine; O2 the futures float DOWN from the top as a column of dashed ghost bars and whisper
//    into her ear; she shrugs, smiles at Sä, and the curtains close; O3 the credits stacked big on the
//    closed curtain, a small quarter bar still dancing under them, fade to black over 209–210 s.
// Seeds 29000–29999. Reuses ou_ball, ou_ghost, ou_curtain, OU_SLOT (scenes/outro.js) and br_ helpers.

function vou_room(ctx, t, { calendar = true } = {}) {
    ctx.drawImage(wash('vou-room', '#2E2A55', ['#3E3A72', '#2A2F5E', '#4A3466', '#26335A']), 0, 0);
    for (let x = 60; x < W; x += 140) inkLine(ctx, [[x, -300], [x, 1270]], t, 29000 + x, { color: '#3A3668', width: 10, amp: 0.6 });
    nightWindow(ctx, t, 560, 460, 400, 400, 29010, { moon: false, snow: 40 });
    // tear-off calendar: January, every day a question mark
    const cx = 110, cy = 480;
    if (calendar) {
    box(ctx, cx, cy, 280, 320, 10, t, 29020, { fill: '#FBF6EC' });
    box(ctx, cx, cy, 280, 82, 10, t, 29021, { fill: C.high });
    setFont(ctx, 46, { family: FONT.sans, weight: 900 }); ctx.fillStyle = '#FFFFFF'; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    ctx.fillText('TAMMIKUU', cx + 140, cy + 43);
    setFont(ctx, 170, { family: FONT.display, weight: 800 }); ctx.fillStyle = INK; ctx.fillText('?', cx + 140, cy + 210 + Math.sin(t * 5) * 5);
    for (const rx of [50, 140, 230]) blob(ctx, cx + rx, cy - 4, 10, 10, t, 29022 + rx, { fill: '#9AA4AE', width: 3 });
    }
    box(ctx, -40, 1270, W + 80, H, 0, t, 29030, { fill: '#5A3A5E' });
    inkLine(ctx, [[-20, 1270], [W + 20, 1270]], t, 29031, { width: 6 });
}

// ---------- O1: "Mitä tammikuu maksaa? Sitä ei kukaan tiedä." (195.42–199.51) ----------
vscene({
    name: 'vou_kristallipallo', start: 195.42, end: 199.51,
    meterWobble: () => 16,
    draw(ctx, t) {
        const t0 = 195.42, tammikuu = word('tammikuu', 195.94).s, sita = word('Sitä', 197.75).s, tieda = word('tiedä', 198.57).s;
        const push = ease.inOut(span(t, t0, sita)), pull = ease.out(span(t, sita, sita + 0.5));
        const bx = 470, by = 1080, br = 125;
        const k = push * (1 - pull);
        vbr_look(ctx, lerp(1, 1.12, k) * (1 + 0.03 * beat.down(t)), lerp(540, 500, k), 960);
        vou_room(ctx, t);
        // Sä: the tag spins like a slot machine, then gives up: "? snt"
        const sx = 830, sy = 1350;
        chartFloor(ctx, t, 745, 905, sy, { ticks: [[760, '1.1.'], [890, '31.1.']], seed: 29200 });
        const gaveUp = t >= tieda;
        const v = OU_SLOT[Math.max(0, beat.index(t)) % OU_SLOT.length];
        if (!gaveUp && v < 0) vbr_saNeg(ctx, sx, sy, 140, 60, t, { price: v, face: 'dots', tagScale: 0.9, tagDx: 70 });
        else drawSa(ctx, sx, sy, 140, gaveUp ? 260 : 90 + clamp(v, 0, 48) * 6, t, {
            price: gaveUp ? 12 : v, label: gaveUp ? '? snt' : undefined, face: gaveUp ? 'worried' : 'dots',
            squash: beat.pulse(t, 8) * 0.4, armsUp: gaveUp ? 0.55 + 0.1 * Math.sin(t * 8) : 0.1, look: -5,
        });
        // Mä behind the table, peering into the ball
        const mx = bx, my = 1290, ms = 1.2;
        const shrug = t >= tieda;
        drawMa(ctx, mx, my, ms, t, shrug
            ? { armL: [0.6, -1.3], armR: [0.6, -1.3], eyes: 'dot', mouth: 'flat', look: 1, tilt: 0.1, bob: beat.pulse(t) * 6 }
            : { armL: [0.5, 0.4], armR: [0.5, 0.4], eyes: t >= tammikuu ? 'wide' : 'dot', mouth: 'o', tilt: Math.sin(t * 3) * 0.05 });
        br_plaster(ctx, mx, my, ms, t, shrug ? beat.pulse(t) * 6 : 0, shrug ? 0.1 : 0);
        // the table (in front of her)
        box(ctx, 170, 1200, 600, 260, 18, t, 29210, { fill: '#6B2D7A' });
        for (let i = 0; i < 10; i++) blob(ctx, 200 + i * 60, 1460, 32, 15, t, 29212 + i, { fill: '#6B2D7A' });
        for (let i = 0; i < 4; i++) starShape(ctx, 250 + i * 140, 1300 + (i % 2) * 60, 16, t, 29225 + i, C.gold);
        blob(ctx, 470, 1200, 320, 32, t, 29220, { fill: '#7E3A8F' });
        ou_ball(ctx, bx, by, br, t);
        if (!shrug) for (let i = 0; i < 4; i++) { const a = t * 2 + i * 1.57; ctx.save(); ctx.globalAlpha = 0.7; starShape(ctx, bx + Math.cos(a) * 190, by + Math.sin(a) * 70 - 30, 12, t, 29230 + i, '#FFF3B0'); ctx.restore(); }
        // question marks rise out of the ball up the frame on the beats of "Sitä ei kukaan tiedä"
        BEATS.filter((b) => b >= sita - 0.1 && b < 199.5).forEach((b, i) => {
            const p = span(t, b, b + 1.2); if (p <= 0 || p >= 1) return;
            const x = bx + (i % 2 ? 1 : -1) * (40 + p * (110 + i * 25)), y = by - 60 - p * 520;
            ctx.save(); ctx.globalAlpha = 1 - p * p; ctx.translate(x, y); ctx.rotate(Math.sin(t * 6 + i) * 0.3);
            setFont(ctx, 100 + i * 10, { family: FONT.display, weight: 800 }); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
            ctx.lineJoin = 'round'; ctx.lineWidth = 12; ctx.strokeStyle = INK; ctx.strokeText('?', 0, 0); ctx.fillStyle = ['#FFF3B0', '#B89CFF', '#7FD8F0'][i % 3]; ctx.fillText('?', 0, 0);
            ctx.restore();
        });
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        flash(ctx, (1 - span(t, t0, t0 + 0.35)));
    },
});

// ---------- O2: "Futuurit kuiskaa jotain… mä elän vartin kerrallaan." (199.51–203.2) ----------
vscene({
    name: 'vou_futuurit', start: 199.51, end: 203.2,
    meterWobble: () => 5,
    draw(ctx, t) {
        const t0 = 199.51, kuiskaa = word('kuiskaa', 200.24).s, jotain = word('jotain', 200.69).s, ma = word('mä', 201.32).s, vartin = word('vartin', 201.96).s, kerr = word('kerrallaan', 202.28).s;
        const drift = ease.inOut(span(t, t0, 203.2));
        // look up at the futures coming down, then settle on Mä and Sä
        vbr_look(ctx, lerp(1.12, 1.04, drift), lerp(500, 560, drift), lerp(860, 1000, drift));
        vou_room(ctx, t, { calendar: false });
        const mx = 520, my = 1360, ms = 1.25;
        const [hx, hy] = br_maHead(mx, my, ms);
        // three futures float down from the top as a column of dashed ghost bars and whisper into her ear
        const gone = ease.in(span(t, ma, ma + 0.5));
        const ghosts = [['TAMMI', 150, kuiskaa], ['HELMI', 190, jotain], ['MAALIS', 130, jotain + 0.3]];
        ghosts.forEach(([label, h, wt], i) => {
            const inP = ease.out(span(t, t0 + i * 0.22, t0 + 0.8 + i * 0.22));
            const lean = ease.inOut(span(t, wt - 0.15, wt + 0.15)) * (1 - ease.inOut(span(t, wt + 0.45, wt + 0.7)));
            const gh = h * 1.25, gs = 1.35; // drawn 1.35× for the phone screen
            const homeX = 225 + Math.sin(t * 2 + i) * 14, homeY = [760, 1010, 1250][i];
            const earX = hx - 170, earY = hy + (gh - 78) * gs;
            const x = lerp(homeX, earX, lean) + gone * (i - 1) * 180, y = lerp(lerp(-400, homeY, inP), earY, lean) - gone * 300;
            ctx.save(); ctx.translate(x, y); ctx.scale(gs, gs);
            ou_ghost(ctx, 0, 0, 130, gh, t, 29300 + i * 10, { label, alpha: 1 - gone, whisper: lean > 0.5 });
            ctx.restore();
        });
        sfx(ctx, 'psst…', hx - 190, hy - 190, 70, kuiskaa, t, { color: '#E9EEF5', rot: -0.08, dur: 0.6 });
        sfx(ctx, 'psst…', hx - 150, hy - 130, 70, jotain, t, { color: '#E9EEF5', rot: 0.08, dur: 0.6 });
        sfx(ctx, 'PUF', 260, 760, 110, ma + 0.15, t, { color: '#E9EEF5', rot: -0.1, dur: 0.5 });
        // Sä hops to her side
        const hop = ease.inOut(span(t, vartin - 0.2, vartin + 0.3));
        const sx = lerp(860, 730, hop), sy = 1340;
        chartFloor(ctx, t, 650, 900, sy, { ticks: [[670, '00:00'], [880, '00:15']], seed: 29400 });
        drawSa(ctx, sx, sy - Math.sin(hop * Math.PI) * 120, 140, 260, t, { price: 2.8, face: t >= ma ? 'happy' : 'dots', look: -5, armsUp: t >= vartin ? 0.8 : 0.2, bob: beat.pulse(t, 5) * 8 });
        if (t >= vartin) br_blush(ctx, sx, sy - 260 + 75, 140, t, 29410, 0.7);
        // Mä listens, then shrugs and smiles at Sä
        const shrug = t >= ma;
        drawMa(ctx, mx, my, ms, t, shrug
            ? { armL: [0.6, -1.3], armR: t >= vartin ? [0.1, 0.4] : [0.6, -1.3], eyes: t >= vartin ? 'closed' : 'dot', mouth: 'smile', look: 1, blush: 1, tilt: 0.08, bob: beat.pulse(t, 5) * 8 }
            : { armL: [1.25, 0.15], armR: [1.25, 0.15], eyes: 'wide', mouth: 'o', look: -1, tilt: -0.12 });
        br_plaster(ctx, mx, my, ms, t, shrug ? beat.pulse(t, 5) * 8 : 0, shrug ? 0.08 : -0.12);
        vbr_hearts(ctx, t, vartin, 6, 640, 900, 560, 29420, { every: 0.2, dur: 1.3, spread: 80 });
        // the curtains close (in screen space, so they meet exactly where the credits curtain hangs)
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ou_curtain(ctx, t, ease.inOut(span(t, kerr, 203.2)));
    },
});

// ---------- O3: credits on the closed curtain (203.2–210.5) ----------
vscene({
    name: 'vou_lopputekstit', start: 203.2, end: 210.5,
    noKaraoke: true, noMeter: true, noWatermark: true,
    draw(ctx, t) {
        const t0 = 203.2;
        ctx.fillStyle = '#2A1020'; ctx.fillRect(0, 0, W, H);
        vbr_look(ctx, lerp(1.0, 1.06, ease.inOut(span(t, t0 + 1, 209.5))), 540, 960); // a slow push in
        ou_curtain(ctx, t, 1, 4 * Math.exp(-(t - t0) * 1.5));
        // a soft spotlight that drifts slowly down the stacked credits
        const ly = lerp(760, 900, ease.inOut(span(t, t0, 209)));
        const g = ctx.createRadialGradient(W / 2, ly, 60, W / 2, ly, 820);
        g.addColorStop(0, 'rgba(255,236,200,0.36)'); g.addColorStop(1, 'rgba(255,236,200,0)');
        ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
        for (let i = 0; i < 18; i++) {
            const r = rng(29500 + i), x = 90 + r() * 900, y = 300 + r() * 1100;
            const tw = Math.sin(t * (2 + r() * 2) + i * 1.7);
            if (tw < 0.1) continue;
            ctx.save(); ctx.globalAlpha = tw; starShape(ctx, x, y, 8 + tw * 10, t, 29520 + i, '#FFF3B0'); ctx.restore();
        }
        // the credits, stacked big; each line slams in, then the block breathes on the old tempo
        const bt = 0.441, ph = (((t - 202.455) / bt) % 1 + 1) % 1, n = Math.floor((t - 202.455) / bt);
        const pulse = Math.exp(-ph * bt * 7);
        ctx.save(); ctx.translate(W / 2, 800); const zs = 1 + 0.012 * pulse * (t > t0 + 2 ? 1 : 0); ctx.scale(zs, zs); ctx.translate(-W / 2, -800);
        slam(ctx, 'Vartti', W / 2, 540, 250, t0 + 0.35, t, { stretch: 'condensed', color: C.gold, stroke: INK, strokeWidth: 20, rot: -0.03, dur: 0.2 });
        slam(ctx, 'kerrallaan', W / 2, 730, 190, t0 + 0.6, t, { stretch: 'condensed', color: C.gold, stroke: INK, strokeWidth: 17, rot: 0.02, dur: 0.2 });
        slam(ctx, 'Tehty rakkaudesta', W / 2, 900, 74, t0 + 1.1, t, { family: FONT.sans, weight: 900, color: '#FFFFFF', stroke: INK, strokeWidth: 11, dur: 0.2 });
        slam(ctx, 'pörssisähköön', W / 2, 990, 74, t0 + 1.3, t, { family: FONT.sans, weight: 900, color: '#FFFFFF', stroke: INK, strokeWidth: 11, dur: 0.2 });
        slam(ctx, 'voltikka.fi', W / 2, 1130, 104, t0 + 1.8, t, { color: '#FFFFFF', stroke: INK, strokeWidth: 15, rot: 0.02, dur: 0.2 });
        ctx.restore();
        // a small quarter bar keeps dancing under the credits (136 bpm continues after the music)
        if (t > t0 + 2.2) {
            const inP = ease.back(span(t, t0 + 2.2, t0 + 2.6));
            chartFloor(ctx, t, 470, 610, 1440, { seed: 29600 });
            ctx.save(); ctx.translate(540, 1440); ctx.rotate((n % 2 ? 0.08 : -0.08) * pulse); ctx.translate(-540, -1440);
            drawSa(ctx, 540, 1440, 120, 180 * inP, t, { price: 2.8, face: n % 2 ? 'happy' : 'star', bob: pulse * 26, squash: pulse * 0.35, armsUp: n % 2 ? 1 : 0.2, tagScale: 0.9 });
            ctx.restore();
            for (let i = 0; i < 3; i++) {
                const s0 = t0 + 2.8 + i * 1.6, p = span(t, s0, s0 + 1.6);
                if (p <= 0 || p >= 1) continue;
                ctx.save(); ctx.globalAlpha = Math.sin(p * Math.PI); heart(ctx, 660 + Math.sin(i * 2) * 30, lerp(1380, 1250, p), 18, t, 29610 + i); ctx.restore();
            }
        }
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        flash(ctx, (1 - span(t, t0, t0 + 0.25)) * 0.5, '#000');
        flash(ctx, span(t, 209.0, 210.0), '#000');
    },
});
