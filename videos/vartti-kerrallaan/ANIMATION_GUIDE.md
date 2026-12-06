# Animation guide: "Vartti kerrallaan"

Read this file, then `STORYBOARD.md` for your section, then the existing scenes
(`scenes/intro.js`, `scenes/proof.js`) as worked examples. The proof scenes (30.8–51.1 s) are
the approved quality bar.

## The look (user-approved 2026-12-07)

The model is the "Claude Pop – I'm Upping My P(doom)" music video: a flat cartoon on thick,
slightly wobbly ink outlines over watercolour paper, with bold colours and a visual joke on every
lyric line. Constant motion: characters bob, squash and swing on the beat; comic sound words
("NAKS!", "POKS!", "SIH!") pop in; the camera punches on downbeats. It must never feel like a
slideshow: the user rejected a slideshow of still art because "nobody would watch that".

Rules:

- **Something happens in every shot, all the time.** Nothing holds still for more than about
  1 s. A shot that keeps one composition longer than about 3 s needs a cut, a camera move or a
  new action inside it.
- **Show what each line means.** Each lyric line gets its own picture and joke. Prefer a visual
  pun over a literal illustration (the "hydrologinen tase" is a balance scale tipping).
- **Hits on the beat.** Land actions, squashes, sound words and cuts on beats and downbeats
  (`BEATS`, `DOWNBEATS`, `beat.pulse`, `beat.down`). Cut scenes on line changes
  (`word('...', near).s`).
- **Text in the scene is rare.** Lyrics live only in the karaoke pill (drawn by the engine).
  Text inside a scene is allowed for sound words, price tags, clock or calendar numbers,
  chart labels and the "kWh ≠ kW" chalkboard joke. Never a sign that says what a character
  feels.
- **Facts stay exact.** Use the real numbers given in `STORYBOARD.md` and `data.js`.
- **No logos, flags or real brands.** Draw generic things (a smart-home "house" helper, not
  the Home Assistant logo; a rusty tanker without a flag). No fox, and no Voltikka character.

## Frame and safe areas (1920 × 1080)

- **Karaoke pill**: the engine draws it at the bottom centre, about y 968–1042. Keep faces
  and key action above y 950.
- **Price meter**: the engine draws it at the top right (x > 1730, y < 380). Keep that corner
  free of important things.
- **Watermark** "voltikka.fi": bottom left (x < 220, y > 1010). The engine draws it.
- Each scene draws a full-frame background. The engine then adds the paper texture, the meter,
  the karaoke pill, the watermark, grain and vignette.

## The cast

- **Mä**: the pörssisähköilijä, a woman with a hair bun, round glasses, a red Nordic sweater,
  blue trousers and wool socks. `drawMa(ctx, x, feetY, scale, t, pose)`; scale 1 ≈ 420 px tall.
  Pose fields: `bob, lean, armL:[a1,a2], armR:[a1,a2], legL, legR, tilt, mouth
  ('smile'|'o'|'open'|'grit'|'flat'|'wavy'), eyes ('dot'|'closed'|'wide'|'star'), blush, shiver,
  socks, towel, hold(ctx,[leftHand,rightHand])`. Arm angles are radians from the shoulder
  (mirrored for the left arm); render stills to check a pose.
- **Sä**: the spot price, a bar from a price chart that came alive. `drawSa(ctx, x, baseY, w,
  h, t, o)` with `price` (sets colour and the "41,6 snt" tag above its head), `face
  ('happy'|'dots'|'star'|'smug'|'worried'|'blink'|'none')`, `crown`, `squash`, `bob`,
  `armsUp` 0–1, `legs`, `arms`, `sweat`, `tagScale`, `label` (own tag text, or `null` for no
  tag). **Sä must always read as a chart bar**: give it its price tag, and when it stands on a
  floor, put `chartFloor(...)` under it (axis, time ticks and faint neighbour bars). Its height
  and colour follow the price: green ≤ 5, orange ≤ 20, red above (`priceColor`). Expensive and
  bossy: crown and smug face. In choruses it splits into four quarter-hour bars.
- **Kiinteä** (from verse 3 on): a fixed-price contract, a long, flat, grey bar
  (`#7C8794`) lying down, with a calm, sleepy face. Define it in your own file if you need it
  (see "Shared code" below).

## Engine API (read-only; do not edit the shared files)

`engine.js`: `W`, `H`, `P` (palette), `clamp`, `lerp`, `span(t,a,b)`, `ease.{out,in,inOut,back,expo}`,
`rng(seed)`, `hash(n)`, `BEATS`, `DOWNBEATS`, `beat.{index,pulse,down,bar,phase,after}`,
`word(text, near)` → `{w,s,e}`, `setFont`, `slam`, `camera(ctx,{zoom,rot,x,y})`,
`shake(t, amount, seed)`, `seriesPoints`, `glowLine`, `flash(ctx, amount, color)`,
`scene({name,start,end,draw(ctx,t,lt), noMeter, noKaraoke, noWatermark, meterWobble})`,
`meterKey(t, value)` (the meter reaches `value` at `t`), `meterValue(t)`, `FONT.{display,sans,mono}`.

`cartoon.js`: `INK`, `LINE`, `C` (colours), `shape`, `blob`, `box`, `inkLine`, `limb`,
`ellipsePts`, `rrectPts`, `smoothClosed`, `jitter`, `starShape`, `wash(key, base, colors,
{rays, blur})` (cached watercolour backdrop), `paper`, `karaoke`, `sfx(ctx, text, x, y, size,
t0, t, {color, rot, dur})`, `meter`, `priceColor`, `formatPrice`, `drawMa`, `drawSa`,
`priceTag`, `chartFloor(ctx, t, x0, x1, y, {values, barW, gap, skip, ticks})`, `watermark`.

`scenes/proof.js` (reuse, do not edit): `punch(t, times, k)` (camera punch envelope),
`floorBand(ctx, t, y0, color, dark, seed)`, `nightWindow(...)`, `drawSock(...)`,
`curtains(ctx, t)` (the chorus stage curtains), `Q` (96 quarter prices of 2.11.2026).
`scenes/intro.js`: `heart(ctx, x, y, r, t, seed)`.

Every shape takes a `seed`: use a unique range per scene (for example 3000–3999 for your
first scene) so the ink boil differs between shapes.

## Shared code and name clashes

All scene files are classic scripts in one page, so **every top-level name you add must start
with your section prefix** (for example `v2_drawDam`, `const v2_TASE = ...`). A duplicate
`const` breaks the page; a duplicate `function` silently replaces another scene's helper.
Do not edit `engine.js`, `cartoon.js`, `index.html`, `data.js` or another section's file. If
you need a shared helper changed, say so in your report instead.

## Determinism

A frame is a pure function of `t`. No `Date`, `performance.now`, `setTimeout`,
`requestAnimationFrame` or `Math.random`. Use `rng(seed)` or `hash(n)`. Cached offscreen
canvases (`wash`, or your own cache) may depend only on their key.

## Checking your work

Render stills into your own folder, then look at them:

```bash
cd videos   # in the worktree /Users/seppo/code/voltikka-vartti-music-video
node render.mjs vartti-kerrallaan/index.html --stills 17.0,18.2,19.6 --out vartti-kerrallaan/out/<section>/s.mp4
ffmpeg -v error -y -pattern_type glob -i 'vartti-kerrallaan/out/<section>/s-*.png' -vf "scale=640:-1,tile=4x4" -frames:v 1 vartti-kerrallaan/out/<section>/sheet.png
```

- Make a contact sheet with one still about every 0.5 s across your whole section, and look at
  it with the Read tool. Check: each line's joke reads from the sheet; nothing collides with
  the karaoke pill, the meter or the watermark; no shot holds one composition too long.
- Make a dense sheet (every 0.1 s) around each hit and each cut.
- A missing scene shows "(no scene) t s" in mono text: there must be none in your range.
- Open the page in a browser console only if you need to debug a JS error; a quick check is
  `node render.mjs ... --stills <t>` and reading the still.
