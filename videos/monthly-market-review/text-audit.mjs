// Finds text that overlaps other text or leaves the frame, by stepping a scene through time.
//
//   node text-audit.mjs <scene.html> [--size 1920x1080] [--step 0.25] [--to <s>]
//
// For each time step it runs window.renderFrame(t) and collects the line boxes of every visible
// text (effective opacity > 0.5). It reports two blocks of text in the same scene (or a scene and
// the chrome/captions) whose line boxes overlap, and text outside the frame, each once with the
// first and last time seen. Line boxes include the font's ascent and descent, so a report is a
// place to look at, not a proof; check it with a still (render.mjs --stills).
import { chromium } from 'playwright';
import { resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

const args = process.argv.slice(2);
const opt = (n, d) => { const i = args.indexOf(`--${n}`); return i >= 0 ? args[i + 1] : d; };
const scene = args.find((a, i) => !a.startsWith('--') && !(i > 0 && args[i - 1].startsWith('--')));
const [width, height] = opt('size', '1920x1080').split('x').map(Number);
const step = Number(opt('step', 0.25));

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width, height } });
await page.goto(pathToFileURL(resolve(scene)).href, { waitUntil: 'networkidle' });
await page.evaluate(async () => { await document.fonts.ready; });
const total = Number(opt('to', await page.evaluate(() => window.TL?.total ?? 10)));

const found = new Map();
for (let t = 0; t <= total; t += step) {
    const hits = await page.evaluate(({ t, W, H }) => {
        window.renderFrame(t);
        const visible = (el) => {
            let o = 1;
            for (let e = el; e && e !== document.documentElement; e = e.parentElement) {
                const cs = getComputedStyle(e);
                if (cs.display === 'none' || cs.visibility === 'hidden') return 0;
                o *= Number(cs.opacity);
            }
            return o;
        };
        const blockOf = (el) => {
            let e = el;
            while (e.parentElement && /^inline(-block)?$/.test(getComputedStyle(e).display) && !(e instanceof SVGElement)) e = e.parentElement;
            return e;
        };
        const name = (e) => {
            const txt = e.textContent.trim().replace(/\s+/g, ' ').slice(0, 40);
            const id = e.id || e.closest('[id]')?.id || '';
            return `${id}: "${txt}"`;
        };
        const blocks = new Map();
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        for (let n; (n = walker.nextNode());) {
            if (!n.textContent.trim()) continue;
            const p = n.parentElement;
            if (!p || p.closest('script,style')) continue;
            if (visible(p) < 0.5) continue;
            const b = p.closest('text') ?? blockOf(p);
            const r = document.createRange(); r.selectNodeContents(n);
            const rects = [...r.getClientRects()].filter((q) => q.width > 2 && q.height > 2);
            if (!rects.length) continue;
            if (!blocks.has(b)) blocks.set(b, []);
            blocks.get(b).push(...rects);
        }
        const out = [];
        const list = [...blocks.entries()];
        const sceneOf = (e) => e.closest('.scene');
        for (const [b, rects] of list) {
            for (const q of rects) {
                if (q.left < -2 || q.top < -2 || q.right > W + 2 || q.bottom > H + 2) { out.push(['outside', name(b), `${Math.round(q.left)},${Math.round(q.top)}–${Math.round(q.right)},${Math.round(q.bottom)}`]); break; }
            }
        }
        for (let i = 0; i < list.length; i++) for (let j = i + 1; j < list.length; j++) {
            const [a, ra] = list[i], [b, rb] = list[j];
            if (a.contains(b) || b.contains(a)) continue;
            const sa = sceneOf(a), sb = sceneOf(b);
            if (sa && sb && sa !== sb) continue;
            let worst = 0;
            for (const p of ra) for (const q of rb) {
                const w = Math.min(p.right, q.right) - Math.max(p.left, q.left);
                const h = Math.min(p.bottom, q.bottom) - Math.max(p.top, q.top);
                if (w > 6 && h > 10) worst = Math.max(worst, Math.round(h));
            }
            if (worst) out.push(['overlap', `${name(a)}  ×  ${name(b)}`, `${worst}px`]);
        }
        return out;
    }, { t, W: width, H: height });
    for (const [kind, what, detail] of hits) {
        const k = `${kind} ${what}`;
        const f = found.get(k) ?? { kind, what, detail, from: t, to: t };
        f.to = t; f.detail = detail; found.set(k, f);
    }
}
await browser.close();
for (const f of [...found.values()].sort((a, b) => a.from - b.from)) {
    console.log(`${f.from.toFixed(2)}–${f.to.toFixed(2)}s  ${f.kind}  ${f.what}  (${f.detail})`);
}
console.log(`${found.size} findings`);
