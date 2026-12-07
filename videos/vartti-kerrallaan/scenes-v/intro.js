// Vertical intro 0–16.56 s (the story is in scenes/intro.js): the 2.11.2026 quarter-price chart
// draws itself tall, the highest bar (13:45, 41,6 snt) wakes up and jumps to the front on the
// beat, the title stacks above it, and Mä walks in and falls for it.

const VI_CH = { x0: 104, x1: 1000, base: 1130, k: 17 }; // chart box; k = px per snt
const vi_barX = (i) => VI_CH.x0 + (i + 0.5) * ((VI_CH.x1 - VI_CH.x0) / 96);
const VI_BW = ((VI_CH.x1 - VI_CH.x0) / 96) * 0.8;

function vi_chart(ctx, t, { alpha = 1, heroGone = false } = {}) {
    ctx.save(); ctx.globalAlpha = alpha;
    setFont(ctx, 26, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
    for (const v of [10, 20, 30, 40]) {
        const y = VI_CH.base - v * VI_CH.k;
        ctx.save(); ctx.setLineDash([10, 12]); inkLine(ctx, [[VI_CH.x0, y], [VI_CH.x1, y]], t, 2000 + v, { color: '#D8CBB4', width: 3, amp: 0.5 }); ctx.restore();
        ctx.fillText(String(v), VI_CH.x0 - 14, y);
    }
    setFont(ctx, 62, { family: FONT.display, weight: 800 }); ctx.fillStyle = INK; ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.fillText('Pörssisähkö', VI_CH.x0, 300);
    ctx.fillText('2.11.2026', VI_CH.x0, 370);
    setFont(ctx, 30, { family: FONT.sans, weight: 800 }); ctx.fillStyle = '#7A6E62'; ctx.fillText('snt/kWh, 15 minuutin hinnat', VI_CH.x0, 418);
    for (let i = 0; i < 96; i++) {
        if (i === HERO && heroGone) {
            ctx.save(); ctx.setLineDash([6, 6]); box(ctx, vi_barX(i) - VI_BW / 2, VI_CH.base - IQ[i] * VI_CH.k, VI_BW, IQ[i] * VI_CH.k, 2, t, 2100 + i, { fill: null, stroke: '#B9A88E', width: 2, amp: 0.4 }); ctx.restore();
            continue;
        }
        const g = ease.back(span(t, 0.5 + i * 0.055, 0.75 + i * 0.055));
        if (g <= 0) continue;
        const hgt = Math.max(4, IQ[i] * VI_CH.k * g);
        box(ctx, vi_barX(i) - VI_BW / 2, VI_CH.base - hgt, VI_BW, hgt, 2, t, 2100 + i, { fill: priceColor(IQ[i]), width: 2, amp: 0.4 });
    }
    chartFloor(ctx, t, VI_CH.x0, VI_CH.x1, VI_CH.base, { ticks: [0, 6, 12, 18, 24].map((hh) => [VI_CH.x0 + (hh / 24) * (VI_CH.x1 - VI_CH.x0), String(hh).padStart(2, '0')]), seed: 2300 });
    ctx.restore();
}

vscene({
    name: 'vi_intro', start: 0, end: 16.56,
    noMeter: (t) => t < 7.57, noKaraoke: true,
    draw(ctx, t) {
        const kick = 7.57;
        const hx = vi_barX(HERO), hTop = VI_CH.base - IQ[HERO] * VI_CH.k;
        ctx.drawImage(wash('chart-paper', '#F8F1E2', ['#F3E6CC', '#F9F3E6', '#EFE2C8', '#F6E2C0']), 0, 0);
        ctx.translate(0, VP_SHIFT); // see scenes-v/proof.js
        const Z = 3.2; // push-in on the hero bar
        if (t < kick) {
            const z = ease.inOut(span(t, 5.6, 7.4));
            const cx = lerp(W / 2, hx, z), cy = lerp(H / 2, hTop + 170, z), zoom = lerp(1, Z, z);
            ctx.save();
            ctx.translate(W / 2, H / 2); ctx.scale(zoom, zoom); ctx.translate(-cx, -cy);
            vi_chart(ctx, t, { heroGone: t >= 6.3 });
            if (t >= 6.3) {
                const puff = ease.back(span(t, 6.3, 6.6));
                const face = t < 6.75 ? 'none' : t < 6.95 ? 'blink' : 'dots';
                const look = t > 7.05 ? Math.sin((t - 7.05) * 14) * 8 : 0;
                drawSa(ctx, hx, VI_CH.base, lerp(VI_BW, 40, puff), IQ[HERO] * VI_CH.k, t, { price: IQ[HERO], face, look, arms: false, legs: false, tagScale: 0.4 });
            }
            ctx.restore();
            sfx(ctx, '?', W / 2 + 230, H / 2 - 420, 170, 7.05, t, { color: C.gold, dur: 0.5 });
            return;
        }
        // the beat: the camera pulls back while Sä jumps out of the chart to the front
        const back = ease.out(span(t, kick, kick + 0.45));
        ctx.save();
        const zoom = lerp(Z, 1, back), cx = lerp(hx, W / 2, back), cy = lerp(hTop + 170, H / 2, back);
        ctx.translate(W / 2, H / 2); ctx.scale(zoom, zoom); ctx.translate(-cx, -cy);
        vi_chart(ctx, t, { alpha: lerp(1, 0.3, span(t, kick + 0.3, kick + 1)), heroGone: true });
        ctx.restore();
        const jp = span(t, kick, kick + 0.7);
        const land = kick + 0.7;
        const bi = beat.index(t);
        const sx = lerp(hx, 330, ease.inOut(jp)), sy = lerp(hTop + 300, 1250, ease.in(jp)) - Math.sin(jp * Math.PI) * 420;
        const squash = t >= land ? Math.exp(-(t - land) * 8) + beat.pulse(t) * 0.35 : -0.25;
        // Mä's arrival slides Sä a little to the left to share the frame
        const share = ease.inOut(span(t, 13.3, 13.9));
        drawSa(ctx, sx - share * 60, sy, lerp(50, 230, ease.out(jp)), lerp(260, 520, ease.out(jp)), t, {
            price: IQ[HERO], face: t < land ? 'dots' : t > 14.2 ? 'smug' : 'happy', squash, bob: t >= land ? beat.pulse(t) * 30 : 0,
            armsUp: t >= land ? (bi % 2 ? 1 : 0.2) : 1,
        });
        sfx(ctx, 'POING!', 640, 620, 140, kick, t, { color: C.gold, rot: 0.1 });
        // the title stacks on the sung hook, each word punching the frame
        const hit = punch(t, [8.25, 9.1], 7);
        ctx.save(); camera(ctx, { zoom: 1 + 0.03 * hit });
        slam(ctx, 'VARTTI', W / 2, 470, 230, 8.25, t, { stretch: 'condensed', color: C.high, stroke: INK, strokeWidth: 16, rot: -0.05 });
        slam(ctx, 'KERRALLAAN', W / 2, 640, 168, 9.1, t, { stretch: 'condensed', color: C.gold, stroke: INK, strokeWidth: 13, rot: 0.03 });
        ctx.restore();
        // Mä walks in from the right, sees the price, and falls for it
        if (t >= 13.3) {
            const enter = ease.out(span(t, 13.3, 13.9));
            drawMa(ctx, lerp(1300, 760, enter), 1270, 1.25, t, {
                eyes: t > 14.0 ? 'star' : 'dot', mouth: t > 14.0 ? 'open' : 'smile', blush: 1, bob: t > 14 ? beat.pulse(t) * 18 : Math.abs(Math.sin(t * 18)) * 14,
                armL: [0.3, -1.6], armR: t > 14.0 ? [-0.9, -0.5] : [1.3, 0.2],
                hold: (c, [l]) => { box(c, l[0] - 22, l[1] - 70, 44, 76, 8, t, 2400, { fill: '#2E3A55' }); box(c, l[0] - 16, l[1] - 62, 32, 54, 4, t, 2401, { fill: C.low, width: 2 }); },
            });
            for (let i = 0; i < 7; i++) { // hearts rise from Mä toward Sä's tag
                const s0 = 14.0 + i * 0.35; if (t < s0) continue;
                const p = span(t, s0, s0 + 1.5); ctx.globalAlpha = 1 - p;
                heart(ctx, lerp(720, 420 + (i % 3) * 110, p), lerp(800, 620, p), 28 + 10 * Math.sin(i), t, 2410 + i);
                ctx.globalAlpha = 1;
            }
        }
        flash(ctx, span(t, 16.35, 16.56) * 0.85);
    },
});
