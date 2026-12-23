"""Lay out takes, match sentence boundaries to pauses and split captions at phrase breaks."""

import json
import re
import wave
from pathlib import Path

script = json.loads(Path("script.json").read_text())
out = Path("out")
out.mkdir(exist_ok=True)
rate = 24000
timeline = []
cues = []
mix = bytearray()


def stamp(t):
    sec, ms = divmod(round(t * 1000), 1000)
    mins, sec = divmod(sec, 60)
    return f"00:{mins:02}:{sec:02},{ms:03}"


def lines(words):
    if len(words) <= 36:
        return [words]
    cut = min(
        (i for i, c in enumerate(words) if c == " "),
        key=lambda i: abs(len(words) / 2 - i),
    )
    return [words[:cut], words[cut + 1 :]]


def caption(text, start, end):
    if len(text) > 67 or end - start > 6:
        cuts = [i for i, c in enumerate(text) if c == " "]

        def penalty(i):
            pair = (text[:i].split()[-1], text[i + 1 :].split()[0].strip(".,"))
            split = pair in {
                ("neljä", "senttiä"),
                ("tuulisena", "tiistaina"),
                ("viidenkymmenen", "kilowattitunnin"),
                ("sähköä", "vievät"),
            }
            return abs(len(text) / 2 - i) - 8 * (text[i - 1] == ",") + 20 * split

        k = min(cuts, key=penalty)
        middle = start + (end - start) * k / len(text)
        caption(text[:k], start, middle)
        caption(text[k + 1 :], middle, end)
        return
    cues.append(dict(start=start, end=end, lines=lines(text)))


for i, beat in enumerate(script):
    with wave.open(f"audio/{i}.wav") as take:
        assert (take.getframerate(), take.getsampwidth(), take.getnchannels()) == (
            rate,
            2,
            1,
        )
        data = take.readframes(take.getnframes())
    assert json.loads(Path(f"audio/{i}.json").read_text())["text"] == beat["voice"]
    # Silence gaps, in centiseconds.
    samples = memoryview(data).cast("h")
    loud = [
        k
        for k in range(len(samples) // 240)
        if max(map(abs, samples[k * 240 : k * 240 + 240])) > 260
    ]
    first = max(0, loud[0] - 6)
    last = loud[-1] + 10
    data = data[first * 480 : last * 480]
    pauses = [
        ((a + b) / 2 - first) / 100 for a, b in zip(loud, loud[1:]) if b - a >= 12
    ]
    before = len(mix) / (rate * 2)
    mix.extend(bytes(2 * int(rate * (5.6 if i == 0 else 0.95))))
    start = len(mix) / (rate * 2)
    mix.extend(data)
    end = len(mix) / (rate * 2)
    parts = re.split(r"(?<=[.?!]) ", beat["voice"])
    elapsed = 0
    points = [start]
    for part in parts[:-1]:
        elapsed += len(part) + 1
        estimate = (end - start) * elapsed / len(beat["voice"])
        near = [
            p
            for p in pauses
            if abs(p - estimate) < 1.35 and start + p > points[-1] + 0.75
        ]
        points.append(
            start + min(near, key=lambda p: abs(p - estimate), default=estimate)
        )
    points.append(end)
    for sentence, a, b in zip(parts, points, points[1:]):
        assert a < b
        caption(sentence, a, b)
    timeline.append(dict(**beat, scene=before, start=start, end=end, marks=points))
    print(i, [round(n, 2) for n in points])
mix.extend(bytes(2 * rate * 5))
with wave.open("out/narration.wav", "wb") as dst:
    dst.setparams((1, 2, rate, 0, "NONE", "NONE"))
    dst.writeframes(mix)
duration = len(mix) / (rate * 2)
(out / "timeline.js").write_text(
    "const film = "
    + json.dumps(dict(beats=timeline, cues=cues, duration=duration), ensure_ascii=False)
)
(out / "duration").write_text(str(duration))
(out / "fi.srt").write_text(
    "".join(
        f"{n}\n{stamp(c['start'])} --> {stamp(c['end'])}\n"
        + "\n".join(c["lines"])
        + "\n\n"
        for n, c in enumerate(cues, 1)
    )
)
print("Duration", duration)
