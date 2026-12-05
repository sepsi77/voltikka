// Voice lines and the line order of each video variant.
//
// One line = one voice file (work/audio/vo/<voice>/<id>.wav). A line that two variants share is
// generated once per voice. The scenes read the start times from video/timeline/<variant>.js, which
// timeline.mjs makes from the measured voice durations. Figures: market-review/
// editions/2026-11/2026-11-katsaus.md (published 5.12.2026) and its JSON files.
//
// Write numbers so that the Finnish voice reads them well: digits are fine ("16", "1 150"),
// but no units in short form (c/kWh, €, %) and no ranges with a dash.
// A number in a case other than the nominative ("24 kuukauden") is written in words in the
// correct case ("kahdenkymmenenneljän kuukauden").
// Do not say a number with two decimals (user 2026-11-06): round it in the voice; the screen keeps
// the exact figure.

export const LINES = {
    // ---------- Katsaus (full review) ----------
    k_intro1: 'Tämä on Voltikan sähkömarkkinakatsaus marraskuulta 2026.',
    k_intro2: 'Sähkö kallistui marraskuussa. Kalleimmat kuukaudet ovat vielä edessä.',
    k_intro3: 'Kerromme, miksi talvesta tulee kallis ja mikä sähkösopimus kannattaa nyt valita.',

    k_win1: 'Talven kallein aika alkaa vasta tammikuussa.',
    k_win2: 'Sähköpörssissä tammi- ja helmikuun sähkö maksaa nyt noin 16 senttiä kilowattitunnilta. Se on puolitoista kertaa marraskuun hinta.',
    k_win3: 'Odotamme, että pörssisähkö maksaa joulukuusta maaliskuuhun yhdestätoista kuuteentoista senttiä.',
    k_win4: 'Syitä on kolme.',
    k_win5: 'Norjan vesialtaissa on 14 prosenttiyksikköä tavallista vähemmän vettä.',
    k_win6: 'Euroopan kaasuvarastot ovat selvästi vajaammat kuin vuosi sitten.',
    k_win7: 'Ja Olkiluoto 3 on venttiilivian vuoksi pois verkosta. Teollisuuden Voiman mukaan se palaa vasta 7. joulukuuta.',
    k_win9: 'Marraskuun lopussa näimme, mitä tämä tarkoittaa. Kun pakkanen kiristyi ja Olkiluoto 3 pysähtyi, pörssisähkö maksoi 26. marraskuuta keskimäärin lähes 33 senttiä kilowattitunnilta.',
    k_win10: 'Pahin riski on kylmä ja tyyni viikko, kuten tammikuussa 2024. Silloin pörssisähkö maksaa viikon ajan noin 34 senttiä.',
    k_win11: 'Syys- ja lokakuussa pörssisähkö jäi selvästi futuurien alle, marraskuussa enää vähän. Talvea ei kannata laskea lämpimän syksyn varaan.',

    k_adv1: 'Laskimme talven sähkölaskun kolmelle tavalliselle kodille.',
    k_adv2: 'Mukana ovat sähköenergia ja sähkövero. Siirtomaksut eivät ole mukana.',
    k_be02_1: 'Sähkölämmitteinen pientalo käyttää noin 11 000 kilowattituntia vuodessa.',
    k_be02_2: 'Joulukuusta maaliskuuhun pörssisähkö maksaa sille noin 155 euroa enemmän kuin tavallinen kiinteä hinta. Kylmänä talvena ero on noin 185 euroa.',
    k_be02_3: 'Kesällä tilanne kääntyy. Huhtikuusta marraskuuhun kiinteä hinta maksaa noin 265 euroa enemmän. Koko vuonna pörssisähkö on noin 105 euroa halvempi.',
    k_be02_4: 'Siksi neuvomme: pörssisähkö on pitkällä aikavälillä halvempi, mutta tuleva talvi on sille riski. Kiinteä hinta antaa varmuuden talven laskusta, mutta siitä maksat kesällä.',
    k_be02_5: 'Jos haluat kiinteän hinnan, valitse 24 kuukautta. Se on halvempi kuin kahdentoista kuukauden sopimus.',
    k_be02_6: 'Edullisin on Korpelan Energian Kesto Kiinteä. Ensimmäinen vuosi maksaa noin 1 440 euroa. Edullisin pörssisähkö, Herrforsin Spot plus, maksaa noin 1 540 euroa.',
    k_be02_7: 'Toisena vuonna pörssisähkö on noin 165 euroa halvempi, joten kahdessa vuodessa se on noin 70 euroa edullisempi. Kolmen vuoden sopimus maksaa kolmessa vuodessa noin 360 euroa enemmän kuin pörssisähkö.',
    k_be02_8: 'Jos siirrät kulutusta automatiikalla halvoille tunneille, säästät pörssisähköllä vielä noin 76 euroa vuodessa.',
    k_be03_1: 'Pientalo ilman sähkölämmitystä käyttää vajaat 7 000 kilowattituntia vuodessa.',
    k_be03_2: 'Talvella pörssisähkö maksaa sille noin 95 euroa enemmän kuin kiinteä hinta, mutta huhtikuusta marraskuuhun noin 175 euroa vähemmän. Vuodessa se on noin 85 euroa halvempi.',
    k_be03_3: 'Siksi neuvomme: pysy pörssisähkössä. Edullisin kahden vuoden kiinteä hinta on toisena vuonna noin 115 euroa pörssisähköä kalliimpi.',
    k_be01_1: 'Kerrostaloasunnossa sähköä kuluu noin 2 000 kilowattituntia vuodessa.',
    k_be01_2: 'Pysy pörssisähkössä. Se on vuodessa noin 45 euroa kiinteää halvempi, ja kalleinkin talviviikko maksaa vain noin 30 euroa. Edullisin on Herrforsin Spot plus.',
    k_q1: 'Kvartaalisopimusten hinta nousee vuodenvaihteessa lähes neljä senttiä kilowattitunnilta.',
    k_q2: 'Sähkölämmitteisessä pientalossa tammikuusta maaliskuuhun maksaa silloin noin 150 euroa enemmän kuin nyt. Vaihda ennen vuodenvaihdetta pörssisähköön tai kahdenkymmenenneljän kuukauden kiinteään hintaan.',

    k_mkt1: 'Sitten sopimusmarkkina.',
    k_mkt2: 'Kiinteät hinnat pysyivät paikallaan, vaikka pörssisähkö kallistui.',
    k_mkt3: 'Voltikan hintaindeksi, joka seuraa myyjien energiahintoja, nousi marraskuussa vajaat kaksi prosenttia. Selvin muutos oli Fortumin: se nosti toistaiseksi voimassa olevien Kesto-sopimustensa hintaa uusille asiakkaille viisi senttiä.',
    k_mkt4: 'Myyjät hinnoittelevat kiinteät sopimukset futuureista, eivätkä talven futuurit juuri muuttuneet marraskuussa.',
    k_mkt5: 'Pitkät sopimukset ovat yhä lyhyitä halvempia. Kahden vuoden sopimus maksaa keskimäärin alle 11 senttiä ja puolen vuoden sopimus noin 15 senttiä, koska se kattaa lähes pelkkää talvea.',

    k_nov0: 'Lopuksi lyhyesti marraskuusta.',
    k_nov1: 'Pörssisähkö maksoi marraskuussa keskimäärin vähän yli 10 senttiä kilowattitunnilta.',
    k_nov2: 'Se on yli kaksi kertaa lokakuun hinta ja noin 70 prosenttia enemmän kuin vuotta aiemmin.',
    k_nov3: 'Tuuli piti hinnan kurissa.',
    k_nov4: 'Tuulivoimaa tuotettiin 43 prosenttia enemmän kuin vuotta aiemmin, ja tuulisimpina päivinä sähkö maksoi alle kaksi senttiä.',
    k_nov5: 'Hintaa nostivat puuttuva ydinvoima ja kalliit naapurimaat.',
    k_nov6: 'Arkipäivinä pörssisähkö maksoi keskimäärin 13 senttiä, viikonloppuina alle neljä.',

    k_fc1: 'Joulukuu alkoi halpana, ja sen ensimmäinen viikko on tavallista lämpimämpi. Joulukuu jää futuuria halvemmaksi, mutta tammi- ja helmikuun riski ei pienene.',

    k_out1: 'Laske sopimusten hinnat omalla kulutuksellasi Voltikassa. Osoite on voltikka piste fi.',
    k_out2: 'Seuraava katsaus ilmestyy tammikuun alussa.',

    // ---------- Shorts: hook and end lines; the rest are Katsaus lines ----------
    sh_talvi_end: 'Mikä sopimus talveksi kannattaa? Katso koko katsaus.',
    sh_be02_0: 'Sähkölämmitteinen talo: pörssisähkö vai kiinteä hinta tälle talvelle?',
    sh_q0: 'Onko sinulla kvartaalisopimus? Hintasi nousee tammikuussa.',
};

// Each segment: [line id, pause after in seconds]. A pause also gives the picture time to change.
const VOICE = {
    // Voice: Gemini 3.8 Flash TTS Kore (user 2026-11-06), the October settings.
    model: 'google/gemini-3.8-flash-tts',
    voice: 'Kore',
    vo: 'gemini-kore',
    format: 'pcm',
    instructions: 'Speak Finnish like an energetic, confident news presenter on a consumer finance show: brisk tempo, clear and lively, friendly but authoritative. Not sleepy, not monotone.',
    music: 'music/explainer.mp3',
    musicDb: -4,
};

// Settings shared by the Shorts: the Katsaus voice (same takes), portrait size, voice from the first frame.
const SHORT = { ...VOICE, lead: 0.25, size: '1080x1920', final: 'shorts' };

export const VARIANTS = {
    katsaus: {
        title: 'Sähkömarkkinakatsaus · marraskuu 2026',
        final: true,
        ...VOICE,
        lead: 0.8,
        // Pauses: about 0.7–0.9 s between points on one slide, 1.2–1.6 s at a slide or chapter change.
        segments: [
            ['k_intro1', 0.8], ['k_intro2', 0.9], ['k_intro3', 1.6],
            ['k_win1', 0.9], ['k_win2', 0.9], ['k_win3', 1.2], ['k_win4', 0.5], ['k_win5', 0.7], ['k_win6', 0.7], ['k_win7', 1.3],
            ['k_win9', 1.2], ['k_win10', 1.6],
            ['k_adv1', 0.7], ['k_adv2', 1.3],
            ['k_be02_1', 0.7], ['k_be02_2', 0.9], ['k_be02_3', 0.9], ['k_be02_4', 1.3], ['k_be02_5', 0.7], ['k_be02_6', 0.9], ['k_be02_7', 0.9], ['k_be02_8', 1.6],
            ['k_be03_1', 0.7], ['k_be03_2', 0.9], ['k_be03_3', 1.6],
            ['k_be01_1', 0.7], ['k_be01_2', 1.6],
            ['k_q1', 0.7], ['k_q2', 1.6],
            ['k_mkt1', 0.7], ['k_mkt2', 0.9], ['k_mkt3', 1.2], ['k_mkt5', 1.6],
            ['k_nov0', 0.8], ['k_nov1', 0.8], ['k_nov2', 1.2], ['k_nov3', 0.5], ['k_nov4', 0.8], ['k_nov5', 0.9], ['k_nov6', 1.3],
            ['k_fc1', 0.9], ['k_win11', 1.6],
            ['k_out1', 0.9], ['k_out2', 3.5],
        ],
    },
    // Shorts (1080×1920): Katsaus lines, short pauses, a hook in the first seconds. Outputs: final/shorts/.
    // Scenes use full-height 9:16 plates (user 2026-11-08: explore portrait plates instead of the band).
    'short-talvi': {
        ...SHORT,
        segments: [
            ['k_intro2', 0.5], ['k_win2', 0.5], ['k_win3', 0.7], ['k_win4', 0.3], ['k_win5', 0.4], ['k_win6', 0.4], ['k_win7', 0.7],
            ['sh_talvi_end', 2.6],
        ],
    },
    'short-sahkolammitys': {
        ...SHORT,
        segments: [
            ['sh_be02_0', 0.6], ['k_be02_2', 0.6], ['k_be02_3', 0.7], ['k_be02_4', 0.7], ['k_be02_5', 0.5], ['k_be02_6', 0.7],
            ['k_out1', 2.4],
        ],
    },
    'short-kvartaali': {
        ...SHORT,
        segments: [
            ['sh_q0', 0.5], ['k_q1', 0.6], ['k_q2', 0.7],
            ['k_out1', 2.4],
        ],
    },
};

// Subtitle text where the spoken form differs from the written form (timeline.mjs uses it for the .srt).
export const SUBS = {
    k_win3: 'Odotamme, että pörssisähkö maksaa joulukuusta maaliskuuhun 11–16 senttiä.',
    k_win7: 'Ja Olkiluoto 3 on venttiilivian vuoksi pois verkosta. TVO:n mukaan se palaa vasta 7. joulukuuta.',
    k_be02_5: 'Jos haluat kiinteän hinnan, valitse 24 kuukautta. Se on halvempi kuin 12 kuukauden sopimus.',
    k_be02_6: 'Edullisin on Korpelan Energian Kesto Kiinteä. Ensimmäinen vuosi maksaa noin 1 440 euroa. Edullisin pörssisähkö, Herrforsin Spot+, maksaa noin 1 540 euroa.',
    k_be01_2: 'Pysy pörssisähkössä. Se on vuodessa noin 45 euroa kiinteää halvempi, ja kalleinkin talviviikko maksaa vain noin 30 euroa. Edullisin on Herrforsin Spot+.',
    k_q2: 'Sähkölämmitteisessä pientalossa tammikuusta maaliskuuhun maksaa silloin noin 150 euroa enemmän kuin nyt. Vaihda ennen vuodenvaihdetta pörssisähköön tai 24 kuukauden kiinteään hintaan.',
    k_out1: 'Laske sopimusten hinnat omalla kulutuksellasi Voltikassa: voltikka.fi.',
};

// ---------- YouTube title and description (chapters.mjs) ----------
// Chapter starts: the first voice line of each part (YouTube needs 0:00 first and parts of at least 10 s).
export const CHAPTERS = {
    katsaus: [['Marraskuu kallistui', null], ['Miksi talvesta tulee kallis', 'k_win1'], ['Mikä sopimus nyt kannattaa', 'k_adv1'],
        ['Sähkölämmitteinen pientalo', 'k_be02_1'], ['Pientalo ilman sähkölämmitystä', 'k_be03_1'], ['Kerrostaloasunto', 'k_be01_1'], ['Kvartaalisähkö', 'k_q1'], ['Sopimusmarkkina', 'k_mkt1'],
        ['Marraskuu lyhyesti', 'k_nov0']],
};
// YouTube title and the text above the chapters, per variant.
export const TITLE = {
    katsaus: 'Sähkön hinta talvella: pörssisähkö vai kiinteä? Sähkömarkkinakatsaus marraskuu 2026',
    'short-talvi': 'Sähkö kallistui marraskuussa, ja kalleimmat kuukaudet ovat vielä edessä',
    'short-sahkolammitys': 'Sähkölämmitteinen talo: pörssisähkö vai kiinteä hinta tälle talvelle?',
    'short-kvartaali': 'Kvartaalisopimus kallistuu tammikuussa: vaihda ennen vuodenvaihdetta',
};
export const DEFAULT_INTRO = 'Voltikan sähkömarkkinakatsaus: marraskuu 2026 ja näkymät talveen.';
export const INTRO = {
    katsaus: `Pörssisähkö maksoi marraskuussa keskimäärin 10,33 c/kWh, yli kaksi kertaa lokakuun verran. Kalleimmat kuukaudet ovat vielä edessä: tammi- ja helmikuun futuurit ovat 15,8 ja 16,3 c/kWh. Kerromme, miksi talvesta tulee kallis ja mikä sähkösopimus nyt kannattaa kolmessa tavallisessa kodissa.

Neuvomme lyhyesti:
• Sähkölämmitteinen pientalo: pörssisähkö on pitkällä aikavälillä halvempi, mutta tuleva talvi on sille riski. Jos haluat kiinteän hinnan, valitse 24 kuukautta.
• Pientalo ilman sähkölämmitystä: pysy pörssisähkössä.
• Kerrostaloasunto: pysy pörssisähkössä.
• Kvartaalisähkö: hinta nousee 1.1. noin 3,7 c/kWh. Vaihda ennen vuodenvaihdetta pörssisähköön tai 24 kuukauden kiinteään hintaan.

Kiinteät hinnat pysyivät marraskuussa paikallaan, vaikka pörssisähkö kallistui.`,
    'short-talvi': `Pörssisähkö maksoi marraskuussa keskimäärin 10,33 c/kWh. Tammi- ja helmikuun futuurit ovat 15,8 ja 16,3 c/kWh, ja odotamme joulu–maaliskuulle 11–16 c/kWh. Syyt: Norjan vesialtaissa on 14 prosenttiyksikköä tavallista vähemmän vettä, Euroopan kaasuvarastot ovat selvästi vajaammat kuin vuosi sitten, ja Olkiluoto 3 on venttiilivian vuoksi pois verkosta (TVO:n mukaan 7.12. asti).`,
    'short-sahkolammitys': `Sähkölämmitteinen pientalo (noin 11 100 kWh vuodessa): joulu–maaliskuussa pörssisähkö maksaa noin 155 € enemmän kuin tavallinen kiinteä hinta, kylmänä talvena noin 185 €. Huhti–marraskuussa kiinteä hinta maksaa noin 265 € enemmän, joten koko vuonna pörssisähkö on noin 105 € halvempi. Jos haluat kiinteän hinnan, valitse 24 kuukautta: edullisin on Korpelan Energian Korpela Kesto Kiinteä 24 kk (noin 1 440 € ensimmäisenä vuonna, edullisin pörssisähkö Herrfors Spot+ noin 1 540 €).`,
    'short-kvartaali': `Kvartaalisopimusten hinta nousee 1.1.2027 noin 3,7 c/kWh (mediaani, futuurien muutoksesta). Sähkölämmitteisessä pientalossa tammi–maaliskuu maksaa silloin noin 150 € enemmän kuin nyt. Vaihda ennen vuodenvaihdetta pörssisähköön tai 24 kuukauden kiinteään hintaan.`,
};
// Text below the chapters of a YouTube description. v: variant name.
export const FOOTER = (v) => v.startsWith('short-') ? `Koko katsaus lukuineen ja kuvineen: https://voltikka.fi/markkinakatsaus/2026-11
Laske sopimusten hinnat omalla kulutuksellasi: https://voltikka.fi/sahkosopimus

Laskelmat: sähköenergia ja sähkövero, ei siirtomaksuja. Tulevat hinnat: Suomen sähköfutuurit (EEX) 30.11.2026. Sopimukset: Voltikan päivittäin keräämät hinnat 1.12.2026.

#shorts #sähkö #pörssisähkö #sähkösopimus
` : `Laske sopimusten hinnat omalla kulutuksellasi: https://voltikka.fi/sahkosopimus
Koko katsaus lukuineen ja kuvineen: https://voltikka.fi/markkinakatsaus/2026-11

Laskelmat: sähköenergia ja sähkövero (2,918 c/kWh alv mukaan lukien), ei siirtomaksuja. Kodit: Fingrid Datahub (keskimääräinen kerrostaloasunto, pientalo ilman sähkölämmitystä ja sähkölämmitteinen pientalo). Tulevat hinnat: Suomen sähköfutuurit (EEX) 30.11.2026 ja kolmen menneen talven tuntivaihtelu. Sopimukset: Voltikan päivittäin keräämät hinnat 1.12.2026.
Lähteet: ENTSO-E, Fingrid (CC BY 4.0), Open-Meteo.com (ERA5, ECMWF), NVE, GIE AGSI, EEX, TVO, Voltikka.

#sähkö #pörssisähkö #sähkösopimus
`;
