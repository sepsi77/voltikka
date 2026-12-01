<?php

namespace App\Services\ContractInterpretation;

/**
 * Finds source price components that contradict each other: two or more rows with the
 * same component type, fuse size and payment unit but different non-zero prices.
 *
 * Such a source has no safe reading. Imatran Seudun Sähkö Huoleton (2026-11-20) published
 * its 4.90 €/kk fee as a second General c/kWh row beside the real 13.90 c/kWh, and a model
 * that picked one row ranked the contract first at 245 €/v instead of 753.80 €/v. The rule
 * is deterministic so the model cannot pick a row: the interpretation must say `conflicting`
 * and Voltikka publishes no price for it (user decision 2026-12-01: publish fewer contracts
 * we are sure of).
 *
 * Fuse-size variants (Fuse_1x25 and Fuse_3x25) are a fee table, not a conflict. `None`,
 * `Any` and a missing fuse size all mean "not fuse-specific" and count as one fuse size.
 * Zero rows are placeholders and never conflict with a real price.
 */
final class SourcePriceConflicts
{
    /**
     * @param  list<array<string, mixed>>  $components  interpretation input components
     *                                                  (price_component_type, fuse_size, price, payment_unit)
     * @return list<array{type: string, fuse_size: string, unit: string, prices: list<float>, component_indexes: list<int>}>
     */
    public static function inComponents(array $components): array
    {
        $groups = [];
        foreach (array_values($components) as $index => $component) {
            $price = $component['price'] ?? null;
            if (! is_int($price) && ! is_float($price)) {
                continue;
            }
            $price = (float) $price;
            if (! is_finite($price) || $price == 0.0) {
                continue;
            }

            $type = (string) ($component['price_component_type'] ?? '');
            $fuse = self::fuseSize($component['fuse_size'] ?? null);
            $unit = (string) ($component['payment_unit'] ?? '');
            $key = $type."\0".$fuse."\0".$unit;
            $groups[$key] ??= ['type' => $type, 'fuse_size' => $fuse, 'unit' => $unit, 'prices' => [], 'component_indexes' => []];
            $groups[$key]['prices'][] = $price;
            $groups[$key]['component_indexes'][] = $index;
        }

        $conflicts = [];
        foreach ($groups as $group) {
            if (count(array_unique(array_map(fn (float $price): string => (string) round($price, 6), $group['prices']))) > 1) {
                $conflicts[] = $group;
            }
        }

        return $conflicts;
    }

    /**
     * @param  array<string, mixed>  $sourcePayload  one raw upstream contract payload
     * @return list<array{type: string, fuse_size: string, unit: string, prices: list<float>, component_indexes: list<int>}>
     */
    public static function inSourcePayload(array $sourcePayload): array
    {
        $components = $sourcePayload['Details']['Pricing']['PriceComponents'] ?? [];

        return self::inComponents(array_map(fn (mixed $component): array => is_array($component) ? [
            'price_component_type' => $component['PriceComponentType'] ?? null,
            'fuse_size' => $component['FuseSize'] ?? null,
            'price' => $component['OriginalPayment']['Price'] ?? null,
            'payment_unit' => $component['OriginalPayment']['PaymentUnit'] ?? null,
        ] : [], is_array($components) ? array_values($components) : []));
    }

    /**
     * @param  array{type: string, fuse_size: string, unit: string, prices: list<float>, component_indexes: list<int>}  $conflict
     */
    public static function describe(array $conflict): string
    {
        $rows = implode(' and ', array_map(fn (int $index): string => "components[{$index}]", $conflict['component_indexes']));
        $prices = implode(', ', array_map(fn (float $price): string => (string) $price, $conflict['prices']));

        return "{$rows} are all {$conflict['type']} (fuse size {$conflict['fuse_size']}, {$conflict['unit']}) at different prices {$prices}";
    }

    private static function fuseSize(mixed $fuseSize): string
    {
        return is_string($fuseSize) && $fuseSize !== '' && ! in_array($fuseSize, ['None', 'Any'], true) ? $fuseSize : 'Any';
    }
}
