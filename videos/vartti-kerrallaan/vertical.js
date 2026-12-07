// Vertical 1080 × 1920 version for TikTok, YouTube Shorts and Instagram Reels (index.html?vertical).
//
// The scenes still draw the 16:9 picture into an offscreen 1920 × 1080 canvas. This file crops a
// window out of it per scene (V_FRAMES), shows it in the middle of the tall frame over a blurred
// copy of the same picture, and draws the meter, the lyrics and the watermark in the vertical
// layout, inside the platforms' safe zone (top ~150 px and bottom ~480 px are covered by their UI).
// A frame is still a pure function of t.

const VW = 1080, VH = 1920;
const V_CY = 730;                 // vertical centre of the picture window
const V_MIN_W = 1215;             // narrowest crop: window 1080 × 960 (top 250, bottom 1210)
const V_METER_Y = 168;            // meter row
const V_LYRICS_Y = 1252;          // top of the lyrics block
const V_LYRICS_END = Number(new URLSearchParams(location.search).get('lyricsEnd') ?? Infinity);

// Crop per scene: {cx, w} in 16:9 pixels (full height is always used), or a list of keys
// [{cx, w}, {at, cx, w, dur}] in scene-local seconds: the window moves to each key over dur
// (default 0.6 s) ending at at. Missing scenes use V_DEFAULT.
const V_DEFAULT = { cx: 960, w: 1440 };
const V_FRAMES = window.V_FRAMES || {};

function vCrop(s, t) {
    const f = (s && V_FRAMES[s.name]) || V_DEFAULT;
    let c = Array.isArray(f) ? f[0] : f;
    if (Array.isArray(f)) {
        const lt = t - s.start;
        for (const k of f.slice(1)) { // each key is reached at k.at after a move of k.dur s
            const p = ease.inOut(span(lt, k.at - (k.dur ?? 0.6), k.at));
            c = { cx: lerp(c.cx, k.cx, p), w: lerp(c.w, k.w ?? c.w, p) };
        }
    }
    const w = clamp(c.w, V_MIN_W, W);
    return { w, cx: clamp(c.cx, w / 2, W - w / 2) };
}

function vKaraoke(ctx, t, y0) {
    // ?lyricsEnd=<s>: lines that start after the cut's end are never shown (the 2:59 cut)
    const L = SONG.lines.filter((l) => l.start < V_LYRICS_END);
    const i = L.findIndex((l, k) => t >= l.start - 0.25 && (k === L.length - 1 || t < L[k + 1].start - 0.25));
    if (i < 0 || t > L[i].end + 1.2) return;
    const line = L[i];
    const text = line.text.replace(/[,.]$/, '');
    setFont(ctx, 58, { family: FONT.sans, weight: 800 });
    ctx.letterSpacing = '0.5px';
    // tokens with their word timings, wrapped to rows of at most 900 px
    const toks = [];
    let wi = 0;
    for (const tok of text.split(/\s+/)) {
        const core = tok.replace(/^[^\wäöÄÖ]+|[^\wäöÄÖ]+$/g, '');
        toks.push({ tok, wd: core ? line.words[wi++] : null, w: ctx.measureText(tok).width });
    }
    const space = ctx.measureText(' ').width, maxW = 900, rows = [[]];
    let rw = 0;
    for (const k of toks) {
        const add = (rows[rows.length - 1].length ? space : 0) + k.w;
        if (rw + add > maxW && rows[rows.length - 1].length) { rows.push([k]); rw = k.w; } else { rows[rows.length - 1].push(k); rw += add; }
    }
    const rowH = 72, padY = 22;
    const widths = rows.map((r) => r.reduce((a, k) => a + k.w, 0) + space * (r.length - 1));
    const pw = Math.max(...widths) + 80, ph = rows.length * rowH + padY * 2;
    ctx.save();
    ctx.globalAlpha = 0.9;
    shape(ctx, rrectPts(VW / 2 - pw / 2, y0, pw, ph, 22), 0, 900, { fill: '#2B2440', stroke: null });
    ctx.globalAlpha = 1;
    ctx.textBaseline = 'middle'; ctx.textAlign = 'left';
    rows.forEach((r, ri) => {
        let cx = VW / 2 - widths[ri] / 2;
        const cy = y0 + padY + rowH * ri + rowH / 2 + 2;
        for (const k of r) {
            const p = k.wd ? span(t, k.wd.s, Math.min(k.wd.e, k.wd.s + 0.6)) : (t >= line.start ? 1 : 0);
            ctx.fillStyle = '#FFFFFF'; ctx.fillText(k.tok, cx, cy);
            if (p > 0) {
                ctx.save(); ctx.beginPath(); ctx.rect(cx, cy - rowH / 2, k.w * p, rowH); ctx.clip();
                ctx.fillStyle = C.gold; ctx.fillText(k.tok, cx, cy); ctx.restore();
            }
            cx += k.w + space;
        }
    });
    ctx.restore();
    ctx.letterSpacing = '0px';
}

// The price meter as a horizontal bar: label, fill by price, value bubble.
function vMeter(ctx, t, value, wobble = 0) {
    const y = V_METER_Y, x0 = 250, x1 = 900, bh = 40;
    ctx.save();
    setFont(ctx, 22, { family: FONT.sans, weight: 800 });
    box(ctx, 86, y - 2, 140, 44, 10, t, 801, { fill: '#F5E6C8' });
    ctx.fillStyle = INK; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('SNT/KWH', 156, y + 21);
    box(ctx, x0, y, x1 - x0, bh, bh / 2, t, 802, { fill: '#FBF6EC' });
    const f = clamp(value / 40, 0, 1.08);
    const col = priceColor(value);
    const fillR = x0 + 30 + (x1 - x0 - 50) * f + Math.sin(t * 20) * wobble;
    ctx.save(); ctx.beginPath(); ctx.rect(x0 + 6, y, Math.max(0, fillR - x0 - 6), bh); ctx.clip();
    box(ctx, x0 + 6, y + 7, x1 - x0 - 12, bh - 14, (bh - 14) / 2, t, 803, { fill: col, stroke: null });
    ctx.restore();
    blob(ctx, x1 + 44, y + bh / 2, 44, 40, t, 804, { fill: col });
    setFont(ctx, value >= 100 || value <= -10 ? 24 : 30, { family: FONT.sans, weight: 900 });
    ctx.fillStyle = '#fff'; ctx.textAlign = 'center'; ctx.fillText(formatPrice(value), x1 + 44, y + bh / 2 + 2);
    ctx.restore();
}

function vWatermark(ctx, x, y) {
    ctx.save();
    setFont(ctx, 26, { family: FONT.display, weight: 800 });
    ctx.textAlign = 'left'; ctx.textBaseline = 'alphabetic';
    ctx.globalAlpha = 0.75; ctx.lineWidth = 5; ctx.strokeStyle = 'rgba(42,34,51,0.6)'; ctx.lineJoin = 'round';
    ctx.strokeText('voltikka.fi', x, y); ctx.fillStyle = '#FFFFFF'; ctx.fillText('voltikka.fi', x, y);
    ctx.restore();
}

function vFinish(ctx, t, { grain = 0.06, vignette = 0.25 } = {}) {
    ctx.save();
    ctx.globalCompositeOperation = 'overlay'; ctx.globalAlpha = grain; ctx.imageSmoothingEnabled = false;
    ctx.drawImage(GRAIN[Math.floor(t * 24) % 4], 0, 0, VW, VH);
    ctx.restore();
    if (vignette > 0) {
        const g = ctx.createRadialGradient(VW / 2, VH / 2, VW * 0.45, VW / 2, VH / 2, VH * 0.75);
        g.addColorStop(0, 'rgba(0,0,0,0)'); g.addColorStop(1, `rgba(0,0,0,${vignette})`);
        ctx.fillStyle = g; ctx.fillRect(0, 0, VW, VH);
    }
}

function setupVertical(canvas) {
    canvas.width = VW; canvas.height = VH;
    canvas.style.width = `${VW}px`; canvas.style.height = `${VH}px`;
    const out = canvas.getContext('2d');
    const off = document.createElement('canvas'); off.width = W; off.height = H;
    const sctx = off.getContext('2d');
    // backdrop: the picture shrunk, then blurred on a small canvas (cheap, and no blocky pixels)
    const small = document.createElement('canvas'); small.width = 135; small.height = 240;
    const smallCtx = small.getContext('2d');
    const soft = document.createElement('canvas'); soft.width = 135; soft.height = 240;
    const softCtx = soft.getContext('2d');

    window.renderFrame = (t) => {
        // 1. the 16:9 scene with paper, no overlays
        const ctx = sctx;
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.globalAlpha = 1; ctx.globalCompositeOperation = 'source-over'; ctx.shadowBlur = 0; ctx.letterSpacing = '0px'; ctx.filter = 'none';
        ctx.fillStyle = P.night; ctx.fillRect(0, 0, W, H);
        const s = window.SCENES.find((x) => t >= x.start && t < x.end);
        if (s) { ctx.save(); s.draw(ctx, t, t - s.start); ctx.restore(); }
        else { setFont(ctx, 40, { family: FONT.mono, weight: 400 }); ctx.fillStyle = P.ice; ctx.textAlign = 'center'; ctx.fillText(`(no scene) ${t.toFixed(2)} s`, W / 2, H / 2); }
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.globalAlpha = 1; ctx.shadowBlur = 0; ctx.filter = 'none';
        paper(ctx, 0.32);

        // 2. tall frame: blurred, darkened copy of the picture behind everything
        const { cx, w } = vCrop(s, t);
        const sw = H * (VW / VH); // source width that covers the tall frame at full height
        smallCtx.drawImage(off, clamp(cx - sw / 2, 0, W - sw), 0, sw, H, 0, 0, 135, 240);
        softCtx.filter = 'blur(6px)'; softCtx.drawImage(small, -12, -12, 159, 264); softCtx.filter = 'none';
        out.setTransform(1, 0, 0, 1, 0, 0);
        out.globalAlpha = 1; out.globalCompositeOperation = 'source-over'; out.filter = 'none'; out.shadowBlur = 0;
        out.imageSmoothingEnabled = true; out.imageSmoothingQuality = 'high';
        out.drawImage(soft, 0, 0, VW, VH);
        out.fillStyle = 'rgba(16,12,28,0.42)'; out.fillRect(0, 0, VW, VH);

        // 3. the picture window
        const k = VW / w, wh = H * k, top = V_CY - wh / 2;
        out.save();
        out.shadowColor = 'rgba(0,0,0,0.45)'; out.shadowBlur = 40; out.shadowOffsetY = 12;
        out.fillStyle = '#000'; out.fillRect(0, top, VW, wh);
        out.restore();
        out.drawImage(off, cx - w / 2, 0, w, H, 0, top, VW, wh);
        out.fillStyle = INK; out.fillRect(0, top - 6, VW, 6); out.fillRect(0, top + wh, VW, 6);

        // 4. overlays in the vertical layout
        const flag = (v) => (typeof v === 'function' ? v(t) : v);
        if (!flag(s?.noMeter)) vMeter(out, t, meterValue(t), s?.meterWobble?.(t) ?? 0);
        if (!flag(s?.noKaraoke)) vKaraoke(out, t, V_LYRICS_Y);
        if (!flag(s?.noWatermark)) vWatermark(out, 34, top + wh - 24);
        vFinish(out, t, s?.finish ?? { grain: 0.06, vignette: 0.25 });
    };
}
