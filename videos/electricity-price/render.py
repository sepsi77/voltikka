"""Render the composited movie at the Blender frame rate via Voltikka's HTML renderer."""

import subprocess
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from time import monotonic

start = monotonic()
fps = 24
n = round(float(Path("out/duration").read_text()) * fps)
span = 5 * fps
segments = [(0, span, "opening")]
segments.extend((k, min(k + 600, n - span), "") for k in range(span, n - span, 600))
segments.append((n - span, n, "closing"))


def render(segment):
    first, stop, shot = segment
    output = f"out/part-{first}.mp4"
    subprocess.run(
        [
            "node",
            "../render.mjs",
            "index.html",
            "--from",
            str(first / fps),
            "--duration",
            str((stop - first) / fps),
            "--fps",
            str(fps),
            "--out",
            output,
            "--query",
            shot,
        ],
        check=True,
    )
    return f"file 'part-{first}.mp4'\n"


with ThreadPoolExecutor(6) as pool:
    Path("out/parts.txt").write_text("".join(pool.map(render, segments)))
subprocess.run(
    [
        "ffmpeg",
        "-v",
        "error",
        "-y",
        "-f",
        "concat",
        "-safe",
        "0",
        "-i",
        "out/parts.txt",
        "-c",
        "copy",
        "out/picture.mp4",
    ],
    check=True,
)
print("Rendering seconds", round(monotonic() - start, 1))
