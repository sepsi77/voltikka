# videos/ — code-rendered video

Marketing videos made from HTML scenes. No video library (no Remotion). Read the root `AGENTS.md` first; the brand rules in `design/` apply to every frame. Current work: `tasks/youtube-brand-video/` and the monthly review video (`market-review/video.md`). Exception to the layout below: the monthly review keeps only its engine here; each edition's scenes and outputs are in `market-review/editions/<month>/` (see `monthly-market-review/AGENTS.md`).

## Scriptwriting

Seppo’s decision on 2026-12-23 (VOL-105) overrides the general Finnish copy rule for video scripts. Use Gemini 4 Neon for every script, including revisions and on-screen wording. Never use Claude models for scriptwriting. Voice synthesis is a separate step.

## Folder layout

Each video project has its own folder. The shared tools stay at the top.

```
videos/
├── render.mjs, render-parallel.sh, generate-audio.mjs, package.json   # shared tools (one node_modules)
├── spike/                  # 3 s technical test
└── <project>/              # one folder per video project, e.g. youtube-brand-video/
    ├── AGENTS.md           # project notes: brief pointer, script, timing, voice, how to rebuild
    ├── <concept>.html      # scene(s); the file name names the output (hintalappu.html → out/hintalappu.mp4)
    ├── mix.sh              # audio mix for this project (optional)
    ├── storyboard/         # images for the Paper boards
    ├── audio/              # generated voice and music (ignored by git)
    ├── out/                # work renders and stills (ignored by git)
    └── final/              # the approved video(s) to upload, with a clear name (ignored by git)
```

Name a project folder like its task in `tasks/` (`tasks/youtube-brand-video/` ↔ `videos/youtube-brand-video/`). Put a scene directly in the project folder, so its paths to the art stay `../../design/...`.

## How a render works

`render.mjs` opens a scene HTML file in Playwright Chromium at 1920×1080. For each frame it pauses every CSS animation and seeks it to virtual time t (`document.getAnimations()`), then calls `window.renderFrame(t)` if the scene defines it. PNG screenshots go through a pipe to ffmpeg (H.264, CRF 16, yuv420p). Time is virtual, so a render is the same every time. Output goes to `out/` in the scene's folder, unless `--out` is given.

```bash
cd videos
npm install                     # once; Playwright Chromium: npx playwright install chromium
node render.mjs spike/index.html --stills 0.3,1,3      # PNG stills for review: spike/out/spike-*.png
node render.mjs spike/index.html --duration 3          # spike/out/spike.mp4
```

A long video renders in parallel parts: `render.mjs --from <s>` starts at a time, and `render-parallel.sh <scene> <duration> <out.mp4> [jobs]` splits the frames over jobs and joins the parts with stream copy (about 25 frames per second with 6 jobs).

Other formats use `--size` (for example `--size 1080x1920` for 9:16). A scene can read its viewport size and change its layout; `youtube-brand-video/hintalappu.html` makes 16:9, 1:1 and 9:16 from one file.

Write scenes with normal CSS keyframes and `animation-delay`. Do not use `setTimeout`, `requestAnimationFrame` or real clocks for motion: the renderer cannot seek them. JS-driven parts (for example typing) read t in `window.renderFrame(t)`.

## Voice and music

`generate-audio.mjs` calls OpenRouter: `speech` (`/api/v1/audio/speech`), `transcribe` (`/api/v1/audio/transcriptions`, ElevenLabs Scribe) and `music` (Lyria 3 through chat completions; audio output is only available with `stream: true`). Run it from the project folder (`node ../generate-audio.mjs ... --out audio/x.mp3`), so files land in that project's `audio/`. It reads `OPENROUTER_API_KEY` from `laravel/.env` first, because the shell can hold an unrelated, invalid key. Never print the key.

- Finnish voice: for long narration use `google/gemini-3.8-flash-tts` voice `Kore` with a style instruction (monthly review, user choice 2026-11-06: more dynamic than ElevenLabs v4 and MAI). `microsoft/mai-voice-2.1` with `fi-FI-Harper:MAI-Voice-2.1` (female) or `fi-FI-Grant:MAI-Voice-2.1` (male) is the older default; it reads digits in the nominative ("kaksikymmentäneljä kuukauden"). ElevenLabs voices are English voices speaking Finnish: "Hae" became "Hai"/"Hei". Gemini TTS said "Foltikka" (and returns only raw PCM).
- Voice control (test 2026-11-06, `monthly-market-review/voice-test.mjs`): `--speed` works on MAI (0.6 → 9.7 s, 2.0 → 2.9 s for one line); SSML is read aloud. `elevenlabs/eleven-v4` reads Finnish clearly in the transcript and takes inline tags (`[confident]`), but refuses `speed` (HTTP 400); a pace tag changed the tempo only a little. Gemini 3.8 Flash TTS takes `--instructions` (style) and was the fastest at default (1.9–2.2 words per second). Fish Audio S2.1 Pro mangled Finnish numbers. OpenAI TTS is not on OpenRouter. For any model, `ffmpeg -af atempo=1.15` makes a take faster without a pitch change. Only MAI has native Finnish voices on OpenRouter.
- Check every voice line by transcribing it, and transcribe the final mix too: the agent cannot listen, and a transcript shows unclear words and voice lost under music. A bare "Hae: Voltikka" was heard as "Hei Voltikka"; "Hae: Voltikka sähkösopimus" is clear (the longer phrase gives "Hae" context).
- Music: `google/lyria-3-clip-preview` gives a 30 s clip (about 24 s of music) for $0.04. `google/lyria-3-pro-preview` gives about 3 minutes for $0.08 (use it for long videos).
- Mix to −14 LUFS (YouTube) and duck the music under the voice; `youtube-brand-video/mix.sh` is a working example.

## Projects

| Folder | What it is |
|---|---|
| `electricity-price/` | VOL-105. Finnish pricing explainer with a linked Blender fox, HTML graphics, narration and captions. See its AGENTS.md for the build. |
| `spike/` | 3 s technical test (plate drift, fox entry, word stagger, ink draw-on) |
| `youtube-brand-video/` | 15 s YouTube brand ads for rotation: Hintalappu, Oma lasku and Haku; see its `AGENTS.md` |
| `monthly-market-review/` | Engine of the monthly market review videos and Shorts; sources and outputs per edition in `market-review/editions/<month>/`; see its `AGENTS.md` |
| `vartti-kerrallaan/` | Test music video (VOL-60): Suno song and a dynamic ink-cartoon video drawn on canvas; see its `AGENTS.md` |

## Media files

`.gitignore` ignores `out/` and `audio/` in every project (and `final/` through the media extensions) and all video, audio and raster image files anywhere in `videos/`. SVG storyboard files stay in git. The production image is built from git, and the root `.dockerignore` allowlist does not include `videos/`, so media never goes into the image. The scene art comes from `design/`, which is tracked there. Paper keeps its own uploaded copies of storyboard images, so moving local files does not break a board.

## Limits

- Painted plates are about 1672 px wide; at 1080p with a zoom they look soft. Final shots need larger art.
- Use camera moves, light, ink and particles for illustrated scenes. For the fox walk, render the linked Blender character in `electricity-price/` and composite its transparent frames.
- A 15 s render takes about 2.5 min (about 3 frames per second).
