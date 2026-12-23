<section class="vk-lr-section" aria-labelledby="duration-heading">
    <x-site.section-heading id="duration-heading" wave="280">Mitä sopimusajan pituus merkitsee?</x-site.section-heading>
    <p class="vk-lr-text">6 kuukauden sopimus sitoo hinnan lyhimmäksi ja 24 kuukauden sopimus pisimmäksi ajaksi. 12 kuukauden sopimus vastaa tämän sivun vuosivertailua.</p>
    @if ($currentRows->isEmpty())
        <p class="vk-lr-empty">Sopimuspituuksia ei voi asettaa hintajärjestykseen ilman saman päivän tietoja.</p>
    @else
        <div class="vk-lr-rows max-w-[760px]">
            <div class="grid gap-2 py-5 md:grid-cols-[10rem_minmax(0,1fr)]"><h3 class="vk-lr-h3 !pt-0 !text-[20px]">6 kuukautta</h3><p class="vk-lr-text vk-lr-text--small">Sopimus kattaa puoli vuotta. Vuosivertailussa sen hinta on muutettu 12 kuukauden vertailuluvuksi.</p></div>
            <div class="grid gap-2 py-5 md:grid-cols-[10rem_minmax(0,1fr)]"><h3 class="vk-lr-h3 !pt-0 !text-[20px]">12 kuukautta</h3><p class="vk-lr-text vk-lr-text--small">Sopimuskausi ja vuosivertailu kattavat saman 12 kuukauden jakson.</p></div>
            <div class="grid gap-2 py-5 md:grid-cols-[10rem_minmax(0,1fr)]"><h3 class="vk-lr-h3 !pt-0 !text-[20px]">24 kuukautta</h3><p class="vk-lr-text vk-lr-text--small">Sopimus kestää kaksi vuotta, mutta vuosikustannus koskee vain seuraavia 12 kuukautta.</p></div>
        </div>
    @endif
</section>
