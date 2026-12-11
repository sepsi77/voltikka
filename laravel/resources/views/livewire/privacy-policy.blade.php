<div>
    {{-- Hero (Paper 38P-0 "Quiet hero"): the night sky and the fox asleep under a lamp. --}}
    <x-site.longread-hero variant="legal" :tone="\App\Support\Season::heroTone('legal-hero')" plate="night-sky-plate" figure="legal-fox-asleep" figure-width="480" figure-height="184">
        <h1 class="vk-hero-h1">Tietosuoja ja evästeet</h1>
        <p class="vk-hero-lead !mt-0">
            Tällä sivulla kerromme, miten Voltikka käsittelee kävijöiden ja toimittajien tietoja sekä käyttää evästeitä.
        </p>
    </x-site.longread-hero>

    <x-page-action-strip />

    <div class="vk-wrap vk-lr-page">

        <nav class="vk-crumbs" aria-label="Breadcrumb">
            <ol>
                <li><a href="/" class="vk-focus">Etusivu</a></li>
                <li aria-hidden="true">/</li>
                <li aria-current="page">Tietosuoja ja evästeet</li>
            </ol>
        </nav>

        <div class="vk-lr-layout">
            <x-site.longread-toc :items="[
                ['rekisterinpitaja', 'Rekisterinpitäjä'],
                ['tiedot', 'Mitä tietoja keräämme'],
                ['analytiikka', 'Analytiikka'],
                ['evasteet', 'Evästeet'],
                ['kaytto', 'Mihin tietoja käytetään'],
                ['sailytys', 'Tietojen säilytys'],
                ['luovuttaminen', 'Tietojen luovuttaminen'],
                ['oikeudet', 'Käyttäjän oikeudet'],
                ['toimittajat', 'Toimittajien tiedot'],
                ['yhteys', 'Yhteydenotot'],
            ]" />

            <div class="vk-lr-article">

                <p class="vk-lr-intro">
                    Voltikka on sähkösopimusten vertailupalvelu. Palvelua voi käyttää ilman rekisteröitymistä,
            emmekä pyydä käyttäjiltä nimeä, sähköpostiosoitetta, puhelinnumeroa tai muita yhteystietoja.
                    </p>

                {{-- Rekisterinpitäjä --}}
                <section id="rekisterinpitaja" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Rekisterinpitäjä</x-site.section-heading>
                    <p class="vk-lr-text">
                        Voltikkaa ylläpitää ja tässä kuvattujen tietojen rekisterinpitäjä on:
                    </p>
                    <x-site.company-details />
                    <p class="vk-lr-text">
                        Yhteyshenkilö on {{ \App\Livewire\AboutPage::MAINTAINER_NAME }}. Yhteystiedot ovat kohdassa
                        <a href="#yhteys" class="vk-text-link vk-focus">yhteydenotot</a>.
                    </p>
                </section>

                {{-- Mitä tietoja keräämme --}}
                <section id="tiedot" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Mitä tietoja keräämme?</x-site.section-heading>
                    <p class="vk-lr-text">
                        Voltikka ei pyydä käyttäjiltä henkilötietoja palvelun normaalia käyttöä varten. Sivustolla ei ole
                        käyttäjätilejä, kirjautumista, yhteydenottolomakkeita tai ostotapahtumia.
                    </p>
                    <p class="vk-lr-text">
                        Käytämme sivuston käytön mittaamiseen Plausible Analytics -palvelua ja Voltikan mainonnan mittaamiseen
                        ja kohdentamiseen Google Adsia, ellet hylkää evästeitä (katso <a href="#evasteet" class="vk-text-link vk-focus">evästeet</a>).
                        Lisäksi tallennamme tiedon siitä,
                        kun kävijä siirtyy sopimussivulta sähköyhtiön tilaussivulle. Mittaus ei vahvista, että tilaussivu avautui
                        tai että kävijä teki sopimuksen.
                    </p>
                    <p class="vk-lr-text">
                        Tilaussivulle siirtymisestä tallennamme sopimuksen ja yhtiön, sivulla näytetyn vuosihinnan ja kulutuksen,
                        sopimuksen sijoituksen vertailussa, painikkeen sijainnin sekä liikenteen lähteen, median, kampanjan ja
                        ensimmäisen laskeutumissivun polun. Emme tallenna tähän analytiikkatietoon IP-osoitetta, selaimen
                        käyttäjätunnistetta, koko viittaavaa osoitetta, sivun kyselyä, kävijätunnistetta tai istuntotunnistetta.
                    </p>
                    <p class="vk-lr-text">
                        Sivuilla voi vastata kysymykseen ”Löysitkö etsimäsi?”. Vastauksesta tallennamme sivun, vastauksen,
                        valitun syyn ja tavoitteen, vapaaehtoisen tekstin, laitetyypin (puhelin tai tietokone) ja liikenteen
                        lähteen tiedot. Vertailusivulla tallennamme lisäksi valitun kulutuksen, hinnoittelurajauksen, tulosten
                        määrän sekä tiedon siitä, oliko postinumero tai laskuvertailu käytössä. Itse postinumeroa emme tallenna.
                        Emme tallenna vastaukseen IP-osoitetta, kävijätunnistetta tai istuntotunnistetta. Älä kirjoita
                        vapaaseen tekstiin nimeäsi, puhelinnumeroasi, sähköpostiosoitettasi tai muita henkilötietoja.
                    </p>
                    <p class="vk-lr-text">
                        Sivuston teknisestä toiminnasta voi lisäksi syntyä tavanomaisia palvelin- ja lokitietoja. Näitä voivat
                        olla esimerkiksi IP-osoite, ajankohta, pyydetty sivu, selaimen teknisiä tietoja ja virhetilanteisiin
                        liittyviä tietoja. Näitä tietoja käytetään sivuston toiminnan, tietoturvan, virheiden selvittämisen ja
                        väärinkäytösten estämisen vuoksi.
                    </p>
                </section>

                {{-- Analytics --}}
                <section id="analytiikka" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Analytiikka</x-site.section-heading>
                    <p class="vk-lr-text">
                        Voltikka käyttää evästeetöntä Plausible Analyticsia sivuston yleisen käytön mittaamiseen. Plausible ei
                        luo yksittäisistä kävijöistä profiileja.
                    </p>
                    <p class="vk-lr-text">
                        Plausible ladataan sivulle Googlen Tag Manager -työkalun avulla. Tag Manager ei aseta evästeitä eikä
                        kerää kävijöistä käyttötilastoja. Selain hakee Tag Managerin skriptin kuitenkin Googlen palvelimelta,
                        joten Google saa latauspyynnön tavanomaiset tekniset tiedot, kuten IP-osoitteen ja selaimen tyypin.
                    </p>
                    <p class="vk-lr-text">
                        Tag Manager lataa lisäksi Google Adsin, ellet ole hylännyt evästeitä. Google Ads mittaa, mitä Voltikan
                        omista Google-mainoksista seuraa, ja Google voi näyttää Voltikan mainoksia sivustolla käyneille. Kun
                        valitset Hylkää, Google Ads ei lataudu seuraavilla avaamillasi sivuilla. Sivulla, jolla teit valinnan,
                        se on voinut jo latautua ja tallentaa evästeitä.
                    </p>
                    <p class="vk-lr-text">
                        Voltikan oma analytiikka mittaa sopimussivujen tilaussivulinkkien käyttöä. Selain säilyttää liikenteen
                        ensimmäisen lähteen paikallisesti 30 minuutin aktiivisuusjakson ajan. Uusi ulkoinen UTM-kampanja aloittaa
                        uuden jakson. Tieto ei sisällä kävijä- tai istuntotunnistetta. Kun kävijä käyttää tilaussivulinkkiä,
                        lähdetiedot kopioidaan tapahtumariville yhdessä sivulla näytettyjen sopimustietojen kanssa.
                    </p>
                    <p class="vk-lr-text">Analytiikan avulla näemme esimerkiksi:</p>
                    <ul class="vk-lr-list vk-lr-text">
                        <li>kuinka paljon sivustolla on käyntejä</li>
                        <li>mitkä sivut ovat suosituimpia</li>
                        <li>mistä lähteistä kävijöitä tulee</li>
                        <li>miltä sopimussivuilta kävijät siirtyvät sähköyhtiöiden tilaussivuille</li>
                        <li>kuinka hyvin sivut vastaavat sitä, mitä kävijät etsivät (”Löysitkö etsimäsi?” -kysymys)</li>
                        <li>millaisilla laitteilla ja selaimilla sivustoa käytetään yleisellä tasolla</li>
                    </ul>
                    <p class="vk-lr-text">
                        Näitä tietoja käytetään Voltikan kehittämiseen. Plausible ja Voltikan oma analytiikka eivät tunnista
                        yksittäisiä käyttäjiä eivätkä kohdenna mainontaa. Google Ads kohdentaa Voltikan mainoksia, ellet ole
                        hylännyt evästeitä.
                    </p>
                </section>

                {{-- Evästeet --}}
                <section id="evasteet" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Evästeet</x-site.section-heading>
                    <p class="vk-lr-text">
                        Voltikka kertoo evästeistä ensimmäisellä käynnillä. Google Adsin evästeet ovat käytössä, ellet valitse
                        Hylkää. Molemmat valinnat ovat yhtä helppoja, ja sivusto toimii samoin kummallakin valinnalla. Jos et
                        tee valintaa, ilmoitus sulkeutuu 20 sekunnin kuluttua ja pysyy sen jälkeen piilossa saman välilehden istunnon ajan. Se ei
                        sulkeudu, kun hiiren osoitin tai näppäimistön kohdistus on ilmoituksessa. Evästeasetuksista avattu
                        ilmoitus ei sulkeudu itsestään.
                    </p>
                    <p class="vk-lr-text">
                        Osa sivuista käyttää välttämättömiä istunto- ja tietoturvaevästeitä, joita sivujen toiminta
                        edellyttää. Ne eivät vaadi suostumusta.
                    </p>
                    <p class="vk-lr-text">Ellet hylkää evästeitä, Google tallentaa selaimeesi Voltikan verkkotunnukselle nämä evästeet:</p>
                    <ul class="vk-lr-list vk-lr-text">
                        <li><code>_gcl_au</code>: Google Ads mittaa sillä, johtaako käynti mainoksen tavoitteeseen, säilyy 90 päivää</li>
                        <li><code>_gcl_aw</code>: Google Ads liittää sillä mainoksen klikkauksen käyntiin, kun tulet sivulle Voltikan mainoksesta, säilyy 90 päivää</li>
                    </ul>
                    <p class="vk-lr-text">
                        Mainosten kohdentamiseen Google käyttää lisäksi omien verkkotunnustensa evästeitä. Kun valitset Hylkää,
                        Google Ads ei enää lataudu seuraavilla sivuilla. Aiemmin tallennetut evästeet jäävät kuitenkin selaimeen,
                        kunnes ne vanhenevat tai poistat ne selaimen asetuksista.
                    </p>
                    <p class="vk-lr-text">
                        Valintasi tallennetaan selaimen paikalliseen tallennustilaan avaimella <code>voltikka_consent_v1</code>,
                        ja se on voimassa 365 päivää. Kun avaat sivun sen jälkeen, Google Adsin evästeet ovat taas oletuksena
                        käytössä, ellet valitse uudelleen Hylkää.
                        @if (config('services.google_tag_manager.container_id'))
                            <button type="button" data-consent-open class="vk-text-link vk-focus">Muuta evästevalintaa</button>
                        @endif
                    </p>
                    <p class="vk-lr-text">
                        Ensimmäisen liikenteen lähteen tiedot tallennetaan paikallisesti avaimella
                        <code>voltikka_attribution_v1</code>. Tieto vanhenee 30 minuutin käyttämättömyyden jälkeen, vaikka vanha
                        tieto voi säilyä selaimessa seuraavaan Voltikka-sivun avaukseen.
                    </p>
                    <p class="vk-lr-text">
                        Kun vastaat kysymykseen ”Löysitkö etsimäsi?” tai suljet sen, selain tallentaa avaimella
                        <code>voltikka_feedback_v1</code> vain päivän, johon asti kysymystä ei näytetä uudelleen.
                    </p>
                    <p class="vk-lr-text">
                        Nämä paikalliset tiedot eivät sisällä kävijä- tai istuntotunnistetta. Voltikka ei käytä
                        kumppanuusmarkkinoinnin seurantatunnisteita.
                    </p>
                </section>

                {{-- Mihin tietoja käytetään --}}
                <section id="kaytto" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Mihin tietoja käytetään?</x-site.section-heading>
                    <p class="vk-lr-text">
                        Teknisiä tietoja ja analytiikkaa käytetään vain seuraaviin tarkoituksiin:
                    </p>
                    <ul class="vk-lr-list vk-lr-text">
                        <li>sivuston toiminnan varmistamiseen</li>
                        <li>tietoturvan ylläpitämiseen</li>
                        <li>virheiden ja teknisten ongelmien selvittämiseen</li>
                        <li>palvelun käytön yleiseen mittaamiseen</li>
                        <li>Voltikan sisällön ja käytettävyyden parantamiseen</li>
                        <li>Voltikan omien mainosten tulosten mittaamiseen ja kohdentamiseen, ellet ole hylännyt evästeitä</li>
                    </ul>
                    <p class="vk-lr-text">
                        Tietoja ei myydä ulkopuolisille. Google Adsia lukuun ottamatta tietoja ei käytetä mainontaan, käyttäjien
                        profilointiin tai yksittäisten kävijöiden seurantaan.
                    </p>
                </section>

                {{-- Tietojen säilytys --}}
                <section id="sailytys" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Tietojen säilytys</x-site.section-heading>
                    <p class="vk-lr-text">
                        Plausible Analyticsin kautta saatavia sivuston käyttötilastoja säilytetään palvelun kehittämistä ja
                        pidemmän aikavälin seurantaa varten.
                    </p>
                    <p class="vk-lr-text">
                        Sähköyhtiön tilaussivulle siirtymisen tapahtumariveillä on aluksi toistaiseksi voimassa oleva säilytys.
                        Automaattista poistopäivää ei ole. Säilytystarve arvioidaan uudelleen, jos analytiikan käyttötarkoitus tai
                        kerättävät tiedot muuttuvat.
                    </p>
                    <p class="vk-lr-text">
                        ”Löysitkö etsimäsi?” -vastausten vapaaehtoiset tekstit poistetaan automaattisesti 12 kuukauden
                        kuluttua. Vastausvalinnat säilytetään palvelun kehittämistä varten.
                    </p>
                    <p class="vk-lr-text">
                        Teknisiä palvelin- ja lokitietoja säilytetään vain niin kauan kuin se on tarpeen sivuston toiminnan,
                        tietoturvan ja virheiden selvittämisen kannalta.
                    </p>
                </section>

                {{-- Tietojen luovuttaminen --}}
                <section id="luovuttaminen" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Tietojen luovuttaminen</x-site.section-heading>
                    <p class="vk-lr-text">
                        Voltikka ei luovuta käyttäjien tietoja sähköyhtiöille, mainostajille tai muille kaupallisille osapuolille.
                        Ellet ole hylännyt evästeitä, Google saa Google Adsin kautta tiedot käynnistäsi.
                    </p>
                    <p class="vk-lr-text">
                        Sivuston teknisessä ylläpidossa voidaan käyttää palveluntarjoajia, kuten analytiikka-, hosting- tai muita
                        teknisiä palveluita. Näitä palveluita käytetään vain sivuston toiminnan ja kehittämisen kannalta
                        tarpeellisiin tarkoituksiin.
                    </p>
                </section>

                {{-- Käyttäjän oikeudet --}}
                <section id="oikeudet" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Käyttäjän oikeudet</x-site.section-heading>
                    <p class="vk-lr-text">
                        Koska Voltikka ei normaalissa käytössä pyydä tai tallenna käyttäjän antamia henkilötietoja, meillä ei
                        yleensä ole tietoja, joiden perusteella yksittäinen kävijä voitaisiin tunnistaa. Ellet ole hylännyt
                        evästeitä, Google Ads käsittelee selaimesi evästetunnisteita.
                    </p>
                    <p class="vk-lr-text">
                        Jos kuitenkin epäilet, että olemme käsitelleet sinua koskevia henkilötietoja, voit ottaa yhteyttä ja
                        pyytää lisätietoja. Sinulla voi tilanteesta riippuen olla oikeus saada pääsy tietoihin, pyytää tietojen
                        korjaamista tai poistamista sekä vastustaa tietojen käsittelyä.
                    </p>
                </section>

                {{-- Toimittajien tiedot (VOL-58): press-db and journalist outreach. Facts: press-db/README.md, press-db/AGENTS.md. --}}
                <section id="toimittajat" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Toimittajien tiedot</x-site.section-heading>
                    <p class="vk-lr-text">
                        Tämä kohta koskee sinua, jos olet toimittaja ja kirjoitat sähkön hinnasta. Keräämme sinusta työhösi
                        liittyviä tietoja, jotta voimme kertoa Voltikan aineistosta, kun se liittyy aiheisiisi.
                    </p>

                    <div class="flex flex-col gap-4">
                        <div class="vk-lr-subsection">
                            <h3 class="vk-lr-h3">Mitä tietoja ja mistä</h3>
                            <ul class="vk-lr-list vk-lr-text">
                                <li>nimesi, media, jolle kirjoitat, sekä työnimikkeesi ja osastosi, jos media on julkaissut ne</li>
                                <li>sähkön hintaa käsittelevät juttusi: otsikko, osoite, julkaisupäivä, aiheet ja lyhyt tiivistelmä</li>
                                <li>arvio siitä, kuinka paljon olet kirjoittanut aiheesta viime kuukausina</li>
                                <li>työsähköpostiosoitteesi, julkaistu työpuhelinnumerosi, median kirjoittajasivusi ja sosiaalisen
                                    median profiilisi, johon kirjoittajasivu linkittää</li>
                                <li>sähköpostiosoitteesi tarkistuksen tulos</li>
                                <li>lähettämiemme viestien päivät, tyyppi ja aihe sekä se, vastasitko tai pyysitkö, ettemme lähetä
                                    enempää</li>
                            </ul>
                            <p class="vk-lr-text">
                                Tiedot saamme julkaistuista jutuista ja niiden kirjoittajatiedoista sekä medioiden omilta
                                yhteystieto- ja kirjoittajasivuilta. Jutut löydämme Googlen hakutuloksista ja medioiden
                                uutissyötteistä. Jos media kertoo sähköpostiosoitteidensa muodon, voimme muodostaa osoitteesi sen
                                mukaan. Jokaisen yhteystiedon lähde ja keruupäivä tallennetaan. Emme hae tietoja LinkedInistä tai
                                kirjautumisen takaa. Juttujen koko tekstiä emme tallenna.
                            </p>
                        </div>

                        <div class="vk-lr-subsection">
                            <h3 class="vk-lr-h3">Mihin käytämme tietoja</h3>
                            <p class="vk-lr-text">
                                Lähetämme sinulle henkilökohtaisen sähköpostin, kun julkaisemme kuukausittaisen
                                markkinakatsauksen tai kun aineistomme täydentää juttua, jonka olet kirjoittanut. Viestin lähettää
                                {{ \App\Livewire\AboutPage::MAINTAINER_NAME }} voltikka.fi-osoitteesta. Ihminen lukee ja hyväksyy
                                jokaisen viestin ennen lähettämistä. Jos et vastaa, voit saada samaan viestiketjuun yhden
                                jatkoviestin. Uuden viestiketjun aloitamme enintään kerran 30 päivässä ja vain osoitteeseen, jonka
                                olemassaolo on tarkistettu.
                            </p>
                            <p class="vk-lr-text">
                                Käsittelyn peruste on oikeutettu etu (EU:n yleisen tietosuoja-asetuksen 6 artiklan 1 kohdan
                                f alakohta): lähetämme aineistoa, joka liittyy aiheeseen, josta kirjoitat työksesi. Käsittelemme
                                vain työhösi liittyviä tietoja.
                            </p>
                        </div>

                        <div class="vk-lr-subsection">
                            <h3 class="vk-lr-h3">Palveluntarjoajat</h3>
                            <ul class="vk-lr-list vk-lr-text">
                                <li>Google (Google Workspace): viestit lähetetään ja vastaukset luetaan Voltikan
                                    sähköpostilaatikossa.</li>
                                <li>DataForSEO hakee puolestamme Googlen hakutuloksia, joista löydämme jutut ja niiden
                                    kirjoittajat.</li>
                                <li>Firecrawl hakee julkisen sivun, kuten jutun tai median kirjoittajasivun, kun sivu ei aukea
                                    meille suoraan.</li>
                                <li>Bouncer tarkistaa, onko työsähköpostiosoite olemassa. Se kysyy asiaa vastaanottavalta
                                    postipalvelimelta eikä lähetä sinulle viestiä.</li>
                                <li>OpenRouter välittää jutun ja toimituksen yhteystietosivun tekstin kielimallille, joka poimii
                                    kirjoittajan, aiheet ja tiivistelmän. Emme tallenna koko tekstiä.</li>
                                <li>Task Buddy on Breezilyn oma tehtävienhallintatyökalu. Jokainen viestiketju on siinä tehtävä,
                                    jossa ovat nimesi, sähköpostiosoitteesi, mediasi, juttujesi tiedot ja aiempien viestiemme
                                    päivät ja aiheet, viestiluonnokset sekä vastaustesi oma teksti ilman lainattua viestiä,
                                    enintään 4 000 merkkiä vastausta kohden. Task Buddy tallentaa myös kielimallin
                                    työistunnot, ja niihin jää kopio tehtävän tiedoista.</li>
                                <li>Anthropic: kielimalli lukee Task Buddyn tehtävän ja kirjoittaa sen pohjalta viestiluonnoksen
                                    tai vastausluonnoksen. Ihminen tarkistaa jokaisen luonnoksen.</li>
                            </ul>
                        </div>

                        <div class="vk-lr-subsection">
                            <h3 class="vk-lr-h3">Säilytys</h3>
                            <p class="vk-lr-text">
                                Säilytämme tietojasi, kunnes pyydät niiden poistamista. Tarkistamme säännöllisesti, kirjoitatko
                                yhä sähkön hinnasta. Jos et ole kirjoittanut siitä moneen kuukauteen, emme aloita kanssasi uusia
                                viestiketjuja. Jo aloitetussa ketjussa voimme silti lähettää yhden jatkoviestin tai vastata
                                viestiisi. Viestit, viestiluonnokset ja vastauksesi säilyvät sähköpostilaatikossamme ja
                                Task Buddyssa, kunnes pyydät poistamista.
                            </p>
                        </div>

                        <div class="vk-lr-subsection">
                            <h3 class="vk-lr-h3">Kielto ja poisto</h3>
                            <p class="vk-lr-text">
                                Voit vastustaa käsittelyä milloin tahansa. Kun vastaat mihin tahansa viestiimme ”ei kiitos”,
                                lisäämme osoitteesi estolistalle emmekä lähetä siihen enää mitään.
                            </p>
                            <p class="vk-lr-text">
                                Voit myös pyytää tietojesi poistamista kohdassa
                                <a href="#yhteys" class="vk-text-link vk-focus">yhteydenotot</a> mainitusta osoitteesta.
                                Poistamme silloin nimesi, yhteystietosi sekä viestiketjusi sähköpostista ja Task Buddyn
                                tehtävistä. Sähköpostiketjut siirtyvät ensin roskakoriin, josta Gmail poistaa ne 30 päivän
                                kuluttua. Kielimallin työistuntojen tallenteisiin Task Buddyssa jää kopio tehtävän tiedoista ja
                                vastauksistasi.
                                Juttujesi tiedot jäävät tietokantaan ilman nimeäsi, ja viestien määrät jäävät tilastoon ilman
                                tunnistetietoja. Jotta nimesi ei palaisi uusista jutuista, sähköpostiosoitteesi jää estolistalle ja
                                nimestäsi tallennetaan tiiviste, josta nimeä ei voi lukea. Poisto ei ulotu varmuuskopioihin. Ne
                                poistuvat viimeistään noin kolmen vuoden kuluessa. Jos palautamme varmuuskopion, teemme poiston
                                uudelleen.
                            </p>
                            <p class="vk-lr-text">
                                Sinulla on oikeus saada pääsy tietoihisi ja pyytää niiden korjaamista. Voit myös tehdä valituksen
                                tietosuojaviranomaiselle, Suomessa tietosuojavaltuutetun toimistolle.
                            </p>
                        </div>
                    </div>
                </section>

                {{-- Yhteydenotot --}}
                <section id="yhteys" class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="150">Yhteydenotot</x-site.section-heading>
                    <p class="vk-lr-text">
                        Tietosuojaa koskevissa kysymyksissä voit ottaa yhteyttä:
                        <x-obfuscated-email
                            :email="\App\Livewire\AboutPage::CONTACT_EMAIL"
                            label="Näytä sähköpostiosoite"
                            link-class="vk-lr-email"
                            class="mt-2.5 block"
                        />
                    </p>
                </section>

                {{-- Sivun päivitykset --}}
                <section class="vk-lr-section">
                    <x-site.section-heading size="compact" wave="170">Sivun päivitykset</x-site.section-heading>
                    <p class="vk-lr-text">
                        Tätä sivua päivitetään, jos Voltikan tietojen käsittely, analytiikka tai evästeiden käyttö muuttuu.
                    </p>
                    <p class="vk-lr-updated">Päivitetty viimeksi: {{ $lastUpdated }}</p>
                </section>

            </div>
        </div>
    </div>
</div>
