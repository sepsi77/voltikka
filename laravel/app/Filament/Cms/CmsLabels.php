<?php

namespace App\Filament\Cms;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsEvent;
use App\Models\Cms\CmsRevision;
use Illuminate\Support\Str;

/**
 * Finnish names for what DocumentSchema defines. A name that is missing here only looks plain: the
 * field, block or value still works, with a readable form of its key.
 */
final class CmsLabels
{
    public const TYPES = [
        CmsContent::TYPE_ARTICLE => 'Artikkeli',
        CmsContent::TYPE_CATEGORY => 'Kategoria',
        CmsContent::TYPE_REVIEW => 'Katsaus',
    ];

    public const STATES = [
        CmsContent::STATE_DRAFT => 'Luonnos',
        CmsContent::STATE_PUBLISHED => 'Julkaistu',
        CmsContent::STATE_UNPUBLISHED => 'Poistettu julkaisusta',
    ];

    private const HISTORY = [
        CmsRevision::KIND_SAVE => 'Tallennus',
        CmsRevision::KIND_RESTORE => 'Palautus',
        CmsRevision::KIND_BUNDLED => 'Alkuperäinen sisältö',
        CmsEvent::PUBLISHED => 'Julkaisu',
        CmsEvent::UNPUBLISHED => 'Poisto julkaisusta',
        CmsEvent::MOVED => 'Osoite muuttui',
    ];

    private const BLOCKS = [
        'prose' => 'Teksti',
        'heading' => 'Väliotsikko',
        'table' => 'Taulukko',
        'image' => 'Kuva',
        'video' => 'YouTube-video',
        'lyrics' => 'Laulun sanat',
        'callout' => 'Nosto',
        'definitions' => 'Selitykset',
        'key_figures' => 'Avainluvut',
        'links' => 'Linkit',
        'interlude' => 'Kuvitusväli',
        'widget' => 'Ajantasainen osio',
        'review_figure' => 'Katsauksen kuvio',
        'comparison' => 'Vertailu',
        'steps' => 'Vaiheet',
    ];

    /** By field name, or by "block.field" where one word does not fit every use. */
    private const FIELDS = [
        'title' => 'Otsikko',
        'lead' => 'Ingressi',
        'lead_widget' => 'Ajantasainen lause ennen ingressiä',
        'kicker' => 'Yläotsikko',
        'breadcrumb' => 'Otsikko murupolussa',
        'slug' => 'Osoitteen osa',
        'seo_title' => 'Hakukoneotsikko',
        'seo_description' => 'Hakukonekuvaus',
        'social_image' => 'Jakokuva',
        'asset_id' => 'Kuva',
        'alt' => 'Vaihtoehtoinen teksti',
        'published_on' => 'Julkaisupäivä',
        'reviewed_on' => 'Tarkistuspäivä',
        'primary_category_id' => 'Pääkategoria',
        'secondary_category_ids' => 'Muut kategoriat',
        'parent_id' => 'Yläkategoria',
        'featured_article_ids' => 'Nostetut artikkelit',
        'month' => 'Kuukausi',
        'teaser' => 'Nostoteksti',
        'next_on' => 'Seuraava katsaus',
        'bundle_id' => 'Aineisto',
        'corrections' => 'Korjaukset',
        'date' => 'Päivä',
        'text' => 'Teksti',
        'blocks' => 'Sisältö',
        'markdown' => 'Teksti',
        'level' => 'Taso',
        'anchor' => 'Ankkuri',
        'toc_label' => 'Lyhyt nimi sisällysluettelossa',
        'home' => 'Kodin kuva ja kulutus',
        'art' => 'Kuvitus',
        'kwh' => 'Kulutus, kWh vuodessa',
        'caption' => 'Kuvateksti',
        'table.caption' => 'Taulukon otsikko',
        'headers' => 'Sarakeotsikot',
        'rows' => 'Rivit',
        'rows.value' => 'Solut',
        'style' => 'Tyyli',
        'decorative' => 'Koristekuva ilman tekstiä',
        'youtube_id' => 'YouTube-tunnus',
        'uploaded_on' => 'Lisätty YouTubeen',
        'duration' => 'Kesto (ISO 8601)',
        'duration_label' => 'Näkyvä kesto',
        'poster_asset_id' => 'Kansikuva',
        'player_label' => 'Soittimen teksti',
        'stanzas' => 'Säkeistöt',
        'label' => 'Nimi',
        'lines' => 'Säkeet',
        'recording' => 'Äänitteen tiedot hakukoneille',
        'name' => 'Nimi',
        'recording.published_on' => 'Julkaistu',
        'items' => 'Kohdat',
        'columns' => 'Sarakkeet',
        'bucket' => 'Hinnoittelu',
        'live' => 'Ajantasainen kohta',
        'term' => 'Termi',
        'value' => 'Arvo',
        'note' => 'Lisätieto',
        'tone' => 'Väri',
        'href' => 'Osoite',
        'widget' => 'Osio',
        'number' => 'Kuvion numero',
    ];

    /** What to write in a field, by the same keys as FIELDS. Without one the note of the schema is shown. */
    private const HINTS = [
        'slug' => 'Pienet kirjaimet a–z, numerot ja yksittäiset viivat.',
        'anchor' => 'Pienet kirjaimet a–z, numerot ja yksittäiset viivat. Yksilöllinen tällä sivulla.',
        'seo_title' => 'Koko <title> juuri näin.',
        'category.seo_description' => 'Näkyy myös kategorian alla listauksissa.',
        'category.blocks' => 'Johdanto. Ensimmäisen tekstilohkon ensimmäinen kappale näkyy sivun yläosassa.',
        'social_image.asset_id' => 'Vain kuvat, joiden alkuperäinen koko on vähintään 1200 × 630.',
        'primary_category_id' => 'Määrää osoitteen. Ilman sitä osoite on /artikkeli/ ja osoitteen osa. Oppaiden kiinteä osoite ei muutu.',
        'toc_label' => 'Lyhyempi teksti sisällysluetteloon.',
        'home' => 'Näkyvät väliotsikon yläpuolella. Ne voi lisätä vain tason 2 väliotsikkoon.',
        'headers' => 'Yksi sarakeotsikko riviä kohti.',
        'breadcrumb' => 'Lyhyempi otsikko murupolkuun.',
        'columns.items' => 'Yksi kohta riviä kohti.',
        'bucket' => 'Määrää sarakkeen kuvan ja värin.',
        'comparison.anchor' => 'Lohkon osoite. Sen kanssa lohko näkyy sisällysluettelossa.',
        'comparison.toc_label' => 'Nimi sisällysluettelossa. Ilman sitä käytetään ensimmäisen sarakkeen otsikkoa.',
        'live' => 'Kohta hakee otsikon ja tekstin ajantasaisesta tiedosta. Jätä silloin otsikko ja teksti tyhjiksi.',
        'rows.value' => 'Yksi solu riviä kohti, yhtä monta kuin sarakeotsikoita. Tyhjä rivi on tyhjä solu.',
        'lines' => 'Yksi säe riviä kohti.',
        'style' => 'Ulkoasu määräytyy tekstistä. Vertailu: sarakkeet ”Pörssisähkö” ja ”Kiinteä” saavat sopimustyypin värin, *teksti* solun lopussa on pieni toinen rivi ja kokonaan **lihavoitu** ensimmäinen solu tekee rivistä summan. Tekijät: tekijä, vaikutus (↓ tai ↑) ja selitys.',
        'callout.style' => '',
        'definitions.style' => 'Tyhjä on sama kuin selitykset. Rivit sopii tarkistuslistaan.',
        'links.style' => 'Tyhjä on sama kuin linkkirivi. Toimintolinkeillä ei ole otsikkoa.',
        'image.alt' => 'Tyhjänä tallennus kopioi tähän kuvakirjaston tekstin, ellei kuva ole koristekuva.',
        'recording' => 'Kun lohkossa on nämä tiedot ja sivulla on video, sivu on hakukoneille äänite.',
        'duration' => 'Esimerkiksi PT5M33S.',
        'duration_label' => 'Esimerkiksi 5:33.',
        'review.blocks' => 'Ensimmäinen video näkyy tekstin yläpuolella ja etusivulla. Avainluvut ensimmäisenä tai heti videon jälkeen on tulostaulu. Seuraava otsikoitu avainlukujen lohko saa CSV-linkin.',
        'bundle_id' => 'Kuvioiden tiedot ja CSV. Tarvitaan julkaisuun, ja kuukauden on oltava sama kuin katsauksen. Uusi aineisto tuodaan sisältöjen listalta.',
        'corrections' => 'Päivätyt huomautukset, jotka näkyvät sivulla. Jos aineisto muuttuu julkaisun jälkeen, tarvitaan uusi huomautus. Julkaistua huomautusta ei voi poistaa.',
        'review_figure.alt' => 'Mitä kuvio näyttää, lukijalle, joka ei näe sitä.',
        'media.title' => 'Nimi kuvakirjastossa. Ei näy sivuilla.',
        'media.alt' => 'Oletusteksti. Tallennus kopioi sen kuvalohkoon, jolla ei ole omaa tekstiä.',
        'media.caption' => 'Ehdotus kuvatekstiksi tai kuvaajan nimeksi. Ei näy sivuilla itsestään.',
    ];

    /** By value; the values of one field do not clash with those of another. */
    private const OPTIONS = [
        'plain' => 'Tavallinen',
        'compare' => 'Vertailu',
        'factors' => 'Tekijät',
        'note' => 'Huomautus',
        'advice' => 'Neuvo',
        'warning' => 'Varoitus',
        'stance' => 'Kanta',
        'notes' => 'Selitykset',
        'rows' => 'Rivit',
        'row' => 'Linkkirivi',
        'actions' => 'Toimintolinkit',
        'porssisahko' => 'Pörssisähkö',
        'paivittyva' => 'Jaksoittain vaihtuva hinta',
        'kulutusvaikutus' => 'Kulutusvaikutus',
        'kiintea' => 'Kiinteä hinta',
        'high' => 'Kallis',
        'saving' => 'Säästö',
        'spot' => 'Pörssisähkö',
        'fixed' => 'Kiinteä hinta',
        'home-house' => 'Omakotitalo',
        'home-rowhouse' => 'Rivitalo',
        'home-apartment' => 'Kerrostalo',
        'home-studio' => 'Yksiö',
        'interlude-walk' => 'Kävely',
        'interlude-kyykka' => 'Kyykkä',
        'interlude-icefishing' => 'Pilkkiminen',
        'interlude-seaswim' => 'Uinti meressä',
        'interlude-skitrip' => 'Hiihtoretki',
        'spot-market-scoreboard' => 'Pörssisähkö ja kiinteä nyt: mediaanit rinnakkain',
        'spot-market-conclusion' => 'Lyhyt vastaus: kumpi on nyt halvempi',
        'spot-market-summary' => 'Kumpi on nyt halvempi, pörssisähkö vai kiinteä',
        'contract-price-comparison' => 'Vuosikustannus ajan mittaan (kaavio)',
        'spot-seasonality' => 'Pörssihinta kuukausittain (kaavio)',
        'spot-win-rate' => 'Kuinka usein pörssisähkö oli halvempi (kaavio)',
        'spot-volatility' => 'Pörssihinnan vaihtelu (kaavio)',
        'fixed-term-verdict' => '12 kk:n määräaikainen: johtopäätös',
        'fixed-term-annual' => 'Vuosikustannus sopimustyypeittäin (kaavio ja taulukko)',
        'fixed-term-risk' => 'Hinta ja hintariski',
        'fixed-term-vs-spot' => 'Määräaikainen ja pörssisähkö',
        'fixed-term-vs-open-ended' => 'Määräaikainen ja toistaiseksi voimassa oleva',
        'fixed-term-vs-reset' => 'Määräaikainen ja jaksoittain vaihtuva hinta',
        'fixed-term-vs-quarterly' => 'Määräaikainen ja kvartaalisopimus',
        'fixed-term-vs-hybrid' => 'Määräaikainen ja kulutusvaikutus',
        'fixed-term-current' => 'Määräaikaisten hinnat nyt',
        'fixed-term-duration' => 'Mitä 6, 12 ja 24 kuukautta tarkoittavat nyt',
        'fixed-term-history' => 'Määräaikaisten hinnat ajan mittaan (kaavio ja taulukko)',
        'fixed-term-forecast' => 'Hintanäkymä sopimuspituuksittain',
    ];

    public static function history(string $type): string
    {
        return self::HISTORY[$type] ?? self::plain($type);
    }

    public static function block(string $type): string
    {
        return self::BLOCKS[$type] ?? self::plain($type);
    }

    /** @param  string|null  $parent  the block type, or the field that holds this one */
    public static function field(string $name, ?string $parent = null): string
    {
        return self::FIELDS["{$parent}.{$name}"] ?? self::FIELDS[$name] ?? self::plain($name);
    }

    public static function hint(string $name, ?string $parent, ?string $schemaNote): ?string
    {
        return (self::HINTS["{$parent}.{$name}"] ?? self::HINTS[$name] ?? $schemaNote) ?: null;
    }

    public static function option(string $value): string
    {
        return self::OPTIONS[$value] ?? self::plain($value);
    }

    private static function plain(string $key): string
    {
        return Str::ucfirst(str_replace(['_', '-'], ' ', $key));
    }
}
