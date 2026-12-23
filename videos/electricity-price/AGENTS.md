# Miten sähkön hinta muodostuu Suomessa?

VOL-105 follows one load of laundry from two winter days to the Finnish auction and back to the bill. See the [18-frame Paper storyboard](https://app.paper.design/file/01M50B1D4JDT66PK35AAW7BSE4/PaG), [spoken script and labels](script.json) and [evidence and example calculations](SOURCES.md). Gemini 4 Neon wrote and revised the Finnish script. The voice is Gemini Flash TTS, Kore. Keep the fox separate from prices, sellers and advice.

## Rebuild

Run in this directory with Blender 5.3.1, Python 3.11+, Node, Chromium and ffmpeg. All generated media stays local. The production archive includes the reviewed takes, existing Lyria music bed and three editable Blender files. Back up manual Blender changes before running the generators. They overwrite those files.

```sh
(cd .. && npm ci && npx playwright install chromium)
mkdir -p out audio
npm install --prefix out --no-audit --no-fund @fontsource-variable/figtree@5.3.1 @fontsource-variable/bricolage-grotesque@5.3.2
# If missing, get audio/bed.mp3 from the existing local monthly-market-review/music/explainer.mp3.
# Only for new or changed spoken lines, using the project's existing metered OpenRouter account
python3 voice.py
python3 timing.py
blender -b --python-exit-code 1 -P fox.py
blender -b --python-exit-code 1 -P shot.py -a
blender -b --python-exit-code 1 -P shot.py -- closing
blender -b out/closing.blend -a
python3 render.py
bash mix.sh
```

The master collection in `out/fox-v1.blend` has mesh parts, materials and animated parent controls. The walk uses two-link leg motion, a moving root, a flexible scarf end, a head turn and a blink. Both shot files link that collection by relative path. Keep all three together. The closing shot uses a second camera and different studio light. The illustrated background, contact shadow and snow are composited in HTML. Blender alone renders a transparent foreground.

`timing.py` derives sentence breaks from pauses and divides longer captions by phrase length. Check the transcript logs in audio, then the final mix. If the script structure changes, recheck sentence and label indices in scenes.js and the corresponding timing in Paper. Use `node ../render.mjs index.html --stills 38,83,92` to check graphic layouts. Pass `--query opening` or `--query closing` for the first or last five seconds. Add the board parameter to hide captions for Paper.

`out/voltikka.mp4` is H.264 at 1920 × 1080, 24 fps with stereo AAC, Finnish captions burned in and fast start. `out/fi.srt` is the matching separate transcript. Keep external subtitles disabled by default when playing this cut.

## Production notes

The first full composite took 177 seconds on the production Mac. Blender rendered 120 frames in about seven seconds per shot. The film uses existing Voltikka art and music, local rendering and the existing metered speech service. There were no commissioned assets or new subscriptions. The audio helper does not expose actual itemized charges.

The fox has a smoother finish than the illustrated original. The body uses articulated forms and the scarf is keyframed. The only performance built so far is the one used here. Keep future work shot-driven. The auction and household graphics use independent illustrations of pricing. Never treat the example prices as observations.
