// Intro 0–16.56 s: the origin of Sä. A real 15-minute price chart (2.11.2026) draws itself;
// its highest bar (13:45, 41,6 snt) opens its eyes and jumps out when the beat starts (7.57 s),
// the title lands with the sung hook, and Mä walks in and falls for it.

const IQ = SONG.quarterDay.prices;
meterKey(7.6, 41.6); meterKey(16.5, 41.6);
const HERO = 55; // 13:45, the day's highest quarter
const CH = { x0: 160, x1: 1760, base: 860, k: 13 }; // chart box; k = px per snt
const barX = (i) => CH.x0 + (i + 0.5) * ((CH.x1 - CH.x0) / 96);
const BW = ((CH.x1 - CH.x0) / 96) * 0.78;

function introChart(ctx, t, { alpha = 1, heroGone = false } = {}) {
    ctx.save(); ctx.globalAlpha = alpha;
    // grid + labels
    setFont(ctx, 26, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
    for (const v of [10, 20, 30, 40]) {
        const y = CH.base - v * CH.k;
        ctx.save(); ctx.setLineDash([10, 12]); inkLine(ctx, [[CH.x0, y], [CH.x1, y]], t, 2000 + v, { color: '#D8CBB4', width: 3, amp: 0.5 }); ctx.restore();
        ctx.fillText(String(v), CH.x0 - 18, y);
    }
    setFont(ctx, 54, { family: FONT.display, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.fillText('Pörssisähkö 2.11.2026', CH.x0, 150);
    setFont(ctx, 28, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.fillText('snt/kWh, 15 minuutin hinnat', CH.x0, 196);
    // bars grow in, one quarter after another
    for (let i = 0; i < 96; i++) {
        if (i === HERO && heroGone) {
            ctx.save(); ctx.setLineDash([8, 8]); box(ctx, barX(i) - BW / 2, CH.base - IQ[i] * CH.k, BW, IQ[i] * CH.k, 3, t, 2100 + i, { fill: null, stroke: '#B9A88E', width: 3, amp: 0.5 }); ctx.restore();
            continue;
        }
        const g = ease.back(span(t, 0.5 + i * 0.055, 0.75 + i * 0.055));
        if (g <= 0) continue;
        const hgt = Math.max(4, IQ[i] * CH.k * g);
        box(ctx, barX(i) - BW / 2, CH.base - hgt, BW, hgt, 3, t, 2100 + i, { fill: priceColor(IQ[i]), width: 3, amp: 0.5 });
    }
    chartFloor(ctx, t, CH.x0, CH.x1, CH.base, { ticks: [0, 6, 12, 18, 24].map((hh) => [CH.x0 + (hh / 24) * (CH.x1 - CH.x0), String(hh).padStart(2, '0')]), seed: 2300 });
    ctx.restore();
}

scene({
    name: 'intro', start: 0, end: 16.56,
    noMeter: (t) => t < 7.57, noKaraoke: true,
    draw(ctx, t) {
        const kick = 7.57;
        const hx = barX(HERO), hTop = CH.base - IQ[HERO] * CH.k;
        ctx.drawImage(wash('chart-paper', '#F8F1E2', ['#F3E6CC', '#F9F3E6', '#EFE2C8', '#F6E2C0']), 0, 0);
        if (t < kick) {
            // slow push toward the highest bar, which wakes up
            const z = ease.inOut(span(t, 5.6, 7.4));
            const cx = lerp(W / 2, hx, z), cy = lerp(H / 2, hTop + 140, z), zoom = lerp(1, 2.6, z);
            ctx.save();
            ctx.translate(W / 2, H / 2); ctx.scale(zoom, zoom); ctx.translate(-cx, -cy);
            introChart(ctx, t, { heroGone: t >= 6.3 });
            if (t >= 6.3) {
                const puff = ease.back(span(t, 6.3, 6.6));
                const face = t < 6.75 ? 'none' : t < 6.95 ? 'blink' : 'dots';
                const look = t > 7.05 ? Math.sin((t - 7.05) * 14) * 8 : 0;
                drawSa(ctx, hx, CH.base, lerp(BW, 46, puff), IQ[HERO] * CH.k, t, { price: IQ[HERO], face, look, arms: false, legs: false, tagScale: 0.45 });
            }
            ctx.restore();
            sfx(ctx, '?', W / 2 + 160, H / 2 - 120, 140, 7.05, t, { color: C.gold, dur: 0.5 });
            return;
        }
        // the beat: Sä jumps out of the chart to the front
        const back = ease.out(span(t, kick, kick + 0.45));
        ctx.save();
        const zoom = lerp(2.6, 1, back), cx = lerp(hx, W / 2, back), cy = lerp(hTop + 140, H / 2, back);
        ctx.translate(W / 2, H / 2); ctx.scale(zoom, zoom); ctx.translate(-cx, -cy);
        introChart(ctx, t, { alpha: lerp(1, 0.32, span(t, kick + 0.3, kick + 1)), heroGone: true });
        ctx.restore();
        const jp = span(t, kick, kick + 0.7);
        const land = kick + 0.7;
        const sx = lerp(hx, 760, ease.inOut(jp)), sy = lerp(hTop + 200, 930, ease.in(jp)) - Math.sin(jp * Math.PI) * 360;
        const bi = beat.index(t);
        const squash = t >= land ? Math.exp(-(t - land) * 8) + beat.pulse(t) * 0.35 : -0.25;
        drawSa(ctx, sx, sy, lerp(60, 190, ease.out(jp)), lerp(240, 420, ease.out(jp)), t, {
            price: IQ[HERO], face: t < land ? 'dots' : 'happy', squash, bob: t >= land ? beat.pulse(t) * 26 : 0,
            armsUp: t >= land ? (bi % 2 ? 1 : 0.2) : 1,
        });
        sfx(ctx, 'POING!', hx > 960 ? 1250 : 700, 300, 130, kick, t, { color: C.gold });
        // title with the sung hook
        slam(ctx, 'VARTTI', W / 2, 250, 200, 8.25, t, { stretch: 'condensed', color: C.high, stroke: INK, strokeWidth: 14, rot: -0.04 });
        slam(ctx, 'KERRALLAAN', W / 2, 410, 150, 9.1, t, { stretch: 'condensed', color: C.gold, stroke: INK, strokeWidth: 12, rot: 0.03 });
        // Mä walks in and falls for it
        const enter = ease.out(span(t, 13.3, 13.9));
        if (t >= 13.3) {
            drawMa(ctx, lerp(2150, 1380, enter), 960, 1.1, t, {
                eyes: t > 14.0 ? 'star' : 'dot', mouth: t > 14.0 ? 'open' : 'smile', blush: 1, bob: t > 14 ? beat.pulse(t) * 16 : Math.abs(Math.sin(t * 18)) * 14,
                armL: [0.3, -1.6], armR: t > 14.0 ? [-0.9, -0.5] : [1.3, 0.2],
                hold: (c, [l]) => { box(c, l[0] - 22, l[1] - 70, 44, 76, 8, t, 2400, { fill: '#2E3A55' }); box(c, l[0] - 16, l[1] - 62, 32, 54, 4, t, 2401, { fill: C.low, width: 2 }); },
            });
            for (let i = 0; i < 6; i++) {
                const s0 = 14.0 + i * 0.4; if (t < s0) continue;
                const p = span(t, s0, s0 + 1.6); ctx.globalAlpha = 1 - p;
                heart(ctx, lerp(1080, 980 + (i % 3) * 120, p), lerp(520, 180, p), 26 + 10 * Math.sin(i), t, 2410 + i);
                ctx.globalAlpha = 1;
            }
        }
        flash(ctx, span(t, 16.35, 16.56) * 0.85);
    },
});

function heart(ctx, x, y, r, t, seed) {
    const pts = [];
    for (let i = 0; i < 20; i++) { const a = (i / 20) * Math.PI * 2; pts.push([x + r * 16 * Math.pow(Math.sin(a), 3) / 16, y - r * (13 * Math.cos(a) - 5 * Math.cos(2 * a) - 2 * Math.cos(3 * a) - Math.cos(4 * a)) / 16]); }
    shape(ctx, pts, t, seed, { fill: '#F0607A', width: 4, amp: 0.6 });
}
