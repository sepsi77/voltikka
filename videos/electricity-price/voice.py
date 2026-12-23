"""Generate one take per beat with Voltikka's shared voice tool, then check the transcript."""

import json
import os
import subprocess
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

generator = os.getenv("AUDIO_TOOL", "../generate-audio.mjs")
script = json.loads(Path("script.json").read_text())
Path("audio").mkdir(exist_ok=True)


def make(pair):
    index, beat = pair
    path = Path(f"audio/{index}.wav")
    words = beat["voice"]
    log = path.with_suffix(".json")
    if log.exists() and path.exists() and json.loads(log.read_text())["text"] == words:
        return
    subprocess.run(
        [
            "node",
            generator,
            "speech",
            "--model",
            "google/gemini-3.8-flash-tts",
            "--voice",
            "Kore",
            "--format",
            "pcm",
            "--text",
            words,
            "--instructions",
            "Narrate in natural Finnish like a friendly Finnish radio presenter. "
            "Clear, conversational, lively, confident, steady pace. Let each sentence breathe. "
            "Read only the supplied text.",
            "--out",
            str(path),
        ],
        check=True,
    )
    heard = subprocess.check_output(
        ["node", generator, "transcribe", "--file", str(path)], text=True
    ).strip()
    log.write_text(
        json.dumps(dict(text=words, heard=heard), ensure_ascii=False, indent=2)
    )
    print(index, heard, flush=True)


if __name__ == "__main__":
    make((0, script[0]))
    with ThreadPoolExecutor(3) as pool:
        list(pool.map(make, enumerate(script[1:], 1)))
