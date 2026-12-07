// Crop window per scene for the vertical version (see vertical.js): cx = window centre and w = width
// in 16:9 pixels; the window always shows the full height. First generated from where the characters
// and sound words are drawn, then adjusted by eye on contact sheets.
window.V_FRAMES = {
    intro: [{ cx: 960, w: 1920 }, { at: 7.0, cx: 1050, w: 1440, dur: 1.5 }], // by eye
    lattia: { cx: 900, w: 1235 },
    paattaa: { cx: 1065, w: 1445 },
    olkiluoto: { cx: 895, w: 1915 },
    kertosae1: { cx: 930, w: 1310 },
    pyykit: { cx: 735, w: 1215 },
    v1_kayra: { cx: 970, w: 1580 },
    v1_pakkanen: { cx: 1150, w: 1660 },
    v1_kello: { cx: 885, w: 1505 },
    v1_f5: { cx: 975, w: 1920 },
    c1_varaaja: { cx: 965, w: 1550 },
    c1_robotti: { cx: 1055, w: 1680 },
    c1_miinus: { cx: 1120, w: 1720 },
    c1_siirto: { cx: 995, w: 1715 },
    c1_lava: { cx: 960, w: 1590 },
    v2_syksy: { cx: 1025, w: 1770 },
    v2_tase: { cx: 1080, w: 1545 },
    v2_forsmark: { cx: 1050, w: 1390 },
    v2_horoskooppi: { cx: 995, w: 1365 },
    v2_tuulivoima: { cx: 1160, w: 1215 },
    v2_puhalla: { cx: 935, w: 1415 },
    c2_halytys: { cx: 920, w: 1415 },
    c2_sahkoauto: { cx: 1330, w: 1215 },
    c2_ennatys: { cx: 1150, w: 1215 },
    c2_235: { cx: 1100, w: 1640 }, // by eye
    c2_kwh: { cx: 760, w: 1500 }, // by eye
    c2_tanssi: { cx: 960, w: 1920 },
    c2_koukku: { cx: 890, w: 1710 },
    v3_tanker: { cx: 760, w: 1440 }, // by eye
    v3_cable: { cx: 715, w: 1215 },
    v3_split: { cx: 960, w: 1920 }, // by eye
    v3_sauna: { cx: 905, w: 1335 },
    v3_innocent: { cx: 815, w: 1450 },
    v3_pylon: { cx: 1100, w: 1615 },
    c3_stage1: { cx: 990, w: 1440 },
    c3_lukitsi: { cx: 900, w: 1500 }, // by eye
    c3_nukkuu: { cx: 960, w: 1920 }, // by eye
    c3_vuosi: { cx: 960, w: 1720 }, // by eye
    c3_pakkasyo: { cx: 850, w: 1700 }, // by eye
    c3_stage2: { cx: 935, w: 1365 },
    br_lahjat: { cx: 1030, w: 1490 },
    br_paketit: { cx: 880, w: 1580 },
    br_kosinta: { cx: 1075, w: 1310 },
    br_keskiarvo: { cx: 985, w: 1215 },
    fc_bileet: { cx: 955, w: 1630 },
    fc_pyykit: { cx: 760, w: 1275 },
    fc_varaaja: { cx: 965, w: 1540 },
    fc_dj: { cx: 915, w: 1630 },
    fc_kolikot: { cx: 730, w: 1450 },
    fc_byrokraatit: { cx: 1000, w: 1500 },
    fc_loppukuva: { cx: 980, w: 1535 },
    ou_kristallipallo: { cx: 900, w: 1700 }, // by eye
    ou_futuurit: { cx: 880, w: 1700 }, // by eye
    ou_lopputekstit: { cx: 960, w: 1215 },
};
