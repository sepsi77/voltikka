#!/usr/bin/env bash
# Use the market-review sidechain and two-pass loudness settings.
set -euo pipefail
total=$(cat out/duration)
fade=$(python3 -c "print($total-3)")
inputs=(-i out/narration.wav -stream_loop -1 -i audio/bed.mp3 -f lavfi -i "anoisesrc=color=pink:d=6:seed=105")
graph="
  [1:a]atrim=0:${total},asetpts=PTS-STARTPTS,aresample=48000,aformat=channel_layouts=stereo,afade=t=in:d=1.5,afade=t=out:st=${fade}:d=3,volume=-17dB[m];
  [0:a]aresample=48000,aformat=channel_layouts=stereo,highpass=f=90,acompressor=threshold=-20dB:ratio=3:attack=5:release=80,volume=1.8,asplit=2[vo][key];
  [m][key]sidechaincompress=threshold=0.03:ratio=6:attack=20:release=500[ducked];
  [2:a]highpass=f=160,lowpass=f=850,volume=-27dB,afade=in:d=1,afade=out:st=3:d=3[wind];
  [ducked][vo][wind]amix=inputs=3:normalize=0,atrim=0:${total}"
stats=$(ffmpeg -hide_banner -nostats "${inputs[@]}" -filter_complex "${graph},loudnorm=I=-14:TP=-1.5:LRA=11:print_format=json[a]" -map "[a]" -f null - 2>&1 | sed -n '/^{/,/^}/p')
get() { echo "$stats" | sed -n "s/.*\"$1\" : \"\(.*\)\".*/\1/p"; }
ln="loudnorm=I=-14:TP=-1.5:LRA=11:measured_I=$(get input_i):measured_TP=$(get input_tp):measured_LRA=$(get input_lra):measured_thresh=$(get input_thresh):offset=$(get target_offset):linear=true"
ffmpeg -v error -y "${inputs[@]}" -filter_complex "${graph},${ln},aresample=48000[a]" -map "[a]" -c:a aac -b:a 192k out/mix.m4a
ffmpeg -v error -y -i out/picture.mp4 -i out/mix.m4a -map 0:v -map 1:a -c copy -metadata:s:a:0 language=fin -metadata title='Miten sähkön hinta muodostuu Suomessa?' -movflags +faststart out/voltikka.mp4
