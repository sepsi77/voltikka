# vartti-kerrallaan — music video (VOL-60)

A test of a Voltikka music video in the spirit of "I'm Upping My P(doom)": a Finnish electropop
song full of spot-electricity insider jokes, with a dense, dynamic cartoon video. Task: Task Buddy
VOL-60.

## Song

- Lyrics: `lyrics.txt` (user-approved 2026-12-07; verse 3 is the Estlink 2 anchor-drag gag).
- Audio: Suno v6 electropop, clip `188267a9-dcbf-4472-97d0-712e48c703fd` (user's choice),
  downloaded to `audio/vartti-kerrallaan.mp3` (git-ignored; 48 kHz, 204.76 s, 136 BPM, E major).
  The download used one of Suno's monthly download credits; ask before spending another.
- Timing: `data/words.json` is Suno's word alignment; `data/lines.json` is per-line start/end/words
  built by joining the fragments by character offset (the fragments concatenate to the lyrics).
  `data/beats.json` is from the video-production skill's `listen.py`; downbeats are every 4th beat
  from index 2 (`downbeatOffset`), shifted −0.025 s, which matches Suno's analysis within 0.03 s.
- The transcript in `data/transcript.txt` misheard "Olkiluoto kolme" and "pakkasyönä"; both are
  sung correctly (user, 2026-12-07).

## Video

- One HTML page (`index.html`) renders a frame as a pure function of song time:
  `engine.js` (beats, lyrics lookup, meter story, scene list, finish), `cartoon.js` (ink-cartoon
  drawing kit, the cast `drawMa` and `drawSa`, karaoke pill, sound words, meter, watermark) and one
  file per section in `scenes/`. `ANIMATION_GUIDE.md` is the rule book and API;
  `STORYBOARD.md` the line-by-line plan with the checked facts.
- Look (user decision 2026-12-07): dynamic cartoon like the P(doom) video, not a slideshow of
  still art. Sä (the spot price) must always read as a bar from a price chart: price tag, chart
  floor, colour by price. No fox and no Voltikka character; the brand is only a small
  "voltikka.fi" corner watermark and the end credits "Tehty rakkaudesta pörssisähköön".
- Price facts come from the local database: 2.11.2026 quarter prices (`data/q-2026-11-02.json`),
  the 5.1.2024 record hour 19:00 (189,6 snt VAT 0 = 235 snt with the 24 % VAT of that time),
  and FI/EE hourly prices 24.–31.12.2024 (27.12.2024 averages: EE 14,1, FI 0,3 snt VAT 0).
- Preview with sound: open `index.html?preview&t=30` in a browser (Space, arrows, click to seek).

## Vertical version (TikTok, YouTube Shorts, Instagram Reels)

- User decision 2026-12-07: a full-length 3:30 vertical for TikTok, and a 2:59 cut for Shorts
  (hard limit 3:00) and Reels (Instagram stops recommending Reels over 3:00 to non-followers).
- `index.html?vertical` renders 1080 × 1920 from the same scenes (`vertical.js`): the 16:9 picture
  is drawn offscreen, a full-height window is cropped from it per scene and shown over a blurred
  copy, and the meter (horizontal), the lyrics (wrapped, 58 px) and the watermark are drawn in
  the vertical layout. Platform UI covers about the top 150 px and the bottom 480 px, so the
  meter sits at y 168, the picture between y 250 and 1210 at most, and the lyrics from y 1252.
- `vertical-frames.js` holds the crop per scene (`cx`, `w` in 16:9 px; a list of keys for a
  move). It was generated from where Mä, Sä and sound words are drawn, then fixed by eye where
  a prop carried the joke (chalkboard, split screen, tanker, neighbour, calendar). A new or
  changed scene needs its crop checked on a vertical contact sheet.
- The 2:59 cut is song time 16.16–195.30 s: it starts one beat before the first sung bar and ends
  on the final chorus's last "kerrallaan", before "Mitä tammikuu maksaa"; 0.4 s audio fade out.

## Rebuild

```bash
cd videos
node render.mjs vartti-kerrallaan/index.html --stills 17,30,52 --out vartti-kerrallaan/out/s.mp4
# full video: render 0–210 s in parallel parts with --from/--duration, concat, then mux the song
# padded with silence to 210 s (apad=whole_dur=210). 6 jobs take about 12 minutes.
# vertical: the same with --query vertical --size 1080x1920. The 2:59 cut takes frames 485–5834
# of that render plus 194.5–195.3 s rendered again with --query "vertical&lyricsEnd=195.3", so
# the unsung "Mitä tammikuu maksaa" line does not appear in its last frames.
```

Scene files are classic scripts in one page: every top-level name in a section file carries
that section's prefix (`v1_`, `c1_`, `v2_`, `c2_`, `v3_`, `c3_`, `br_`, `fc_`, `ou_`).
