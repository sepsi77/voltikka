# Default-supply data (VOL-77, `/postinumerolotto`)

`areas.php` holds the verified default-supply (toimitusvelvollinen) tariff of each network area, the release `reference_date` and the dated comparator snapshot. Its header comment states the units and formats. `App\Support\DefaultSupplyAreas` (singleton in `AppServiceProvider`) validates it on load, so a malformed row stops the app and the tests (`tests/Unit/DefaultSupplyAreasTest.php`).

- Only rows verified on the seller's own page go in, with `source_url` and `checked_on`.
- The headline tariff is the one in force on `reference_date`, else the latest earlier one (shown with its check date). Never Voltikka's own annualised estimate.
- Torkkumaksu = headline annual cost − comparator total at the same preset, before rounding; a null comparator `total_eur` means pending and gives no torkkumaksu. `has_torkkumaksu` needs a rounded torkkumaksu of at least 1 € (no "0 €" torkkumaksu). A set `total_eur` requires `comparator.checked_on`.
- Municipality lookup is by municipality code (`postcodes.municipal_code`), not by contract postcodes. Two rows claiming one municipality whole make it a split municipality (`forMunicipality()` docblock).

The update procedure (verify tariffs, refresh the comparator snapshot, bump `reference_date`) is added with the page release.
