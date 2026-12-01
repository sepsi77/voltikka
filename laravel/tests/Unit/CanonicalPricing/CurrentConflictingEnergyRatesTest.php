<?php

namespace Tests\Unit\CanonicalPricing;

use App\Services\CanonicalPricing\CanonicalContractPriceCalculator;
use App\Services\CanonicalPricing\CanonicalPricingParser;
use App\Services\CanonicalPricing\DTO\CanonicalPeriodPricingRequest;
use App\Services\CanonicalPricing\DTO\ContractContext;
use App\Services\CanonicalPricing\DTO\SpotAssumptions;
use App\Services\CanonicalPricing\Enums\ComparisonPolicy;
use App\Services\CanonicalPricing\Enums\PeriodPricingUnavailableReason;
use App\Services\CanonicalPricing\MarketReset\MarketReferenceCurveProvider;
use App\Services\CanonicalPricing\MarketReset\MarketResetPriceEstimator;
use App\Services\CanonicalPricing\SupplierAdjusted\SupplierAdjustedPriceEstimator;
use App\Services\DTO\EnergyUsage;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Imatran Seudun Sähkö Huoleton, published 2026-11-28: the source listed its 4.90 €/kk fee
 * as a second General c/kWh row, and the interpretation kept both rates in one phase.
 */
class CurrentConflictingEnergyRatesTest extends TestCase
{
    private function calculator(): CanonicalContractPriceCalculator
    {
        $curve = $this->createMock(MarketReferenceCurveProvider::class);

        return new CanonicalContractPriceCalculator(new MarketResetPriceEstimator($curve), new SupplierAdjustedPriceEstimator($curve));
    }

    private function data(array $energyAmounts): mixed
    {
        $components = array_map(fn (float $amount): array => [
            'component_type' => 'energy_general', 'amount' => $amount, 'unit' => 'cents_per_kwh', 'price_role' => 'current',
        ], $energyAmounts);

        return (new CanonicalPricingParser)->parse([
            'phases' => [[
                'phase_kind' => 'current_structured',
                'starts' => ['kind' => 'contract_start', 'value' => null],
                'ends' => ['kind' => 'none', 'value' => null],
                'components' => $components,
            ]],
        ], ['status' => 'exact'], ['structured_pricing_status' => 'complete']);
    }

    private function context(): ContractContext
    {
        return new ContractContext('FixedPrice', 'FixedTerm', 'General', 'Fixed24', 'Household');
    }

    public function test_two_different_rates_of_one_energy_type_are_excluded_not_priced_from_the_first(): void
    {
        $calculator = $this->calculator();
        $start = CarbonImmutable::parse('2026-12-01', 'Europe/Helsinki');
        $data = $this->data([4.9, 13.9]);

        $annual = $calculator->calculate($data, $this->context(), new EnergyUsage(total: 5000, basicLiving: 5000), new SpotAssumptions(null, null), $start);

        $this->assertSame('excluded_incomplete', $annual->comparability->value);
        $this->assertContains('conflicting_energy_rates', $annual->assumptions);
        $this->assertNull($annual->totalCost);

        // Historical v1/v2 replay keeps its old first-rate behaviour (245 €/v) by design, but
        // even that priced annual result cannot authorize an exact-period bill price.
        $historical = $calculator->calculate($data, $this->context(), new EnergyUsage(total: 5000, basicLiving: 5000), new SpotAssumptions(null, null), $start, policy: ComparisonPolicy::Historical);
        $this->assertEqualsWithDelta(245.0, $historical->totalCost, 0.000001);
        $period = $calculator->calculatePeriod($data, $this->context(), new CanonicalPeriodPricingRequest($start, $start->addDays(30), 400, 5000, []), new SpotAssumptions(null, null), $historical);
        $this->assertNull($period->periodTotal);
        $this->assertSame(PeriodPricingUnavailableReason::NoPricing, $period->unavailableReason);

        $this->assertNull($calculator->directGeneralRate($data, $this->context(), $start));
    }

    public function test_a_fee_only_phase_that_inherits_two_rates_is_a_conflict(): void
    {
        $component = fn (string $type, float $amount, string $unit): array => [
            'component_type' => $type, 'amount' => $amount, 'unit' => $unit, 'price_role' => 'current',
        ];
        // Six months without a fee, then the base phase that holds both General rates. The first
        // phase states only its fee, so it inherits the base energy rows (resolvePhaseRates).
        $data = (new CanonicalPricingParser)->parse([
            'phases' => [[
                'phase_kind' => 'introductory',
                'starts' => ['kind' => 'contract_start', 'value' => null],
                'ends' => ['kind' => 'after_months', 'value' => 6],
                'components' => [$component('monthly_fee', 0.0, 'eur_per_month')],
            ], [
                'phase_kind' => 'normal',
                'starts' => ['kind' => 'after_months', 'value' => 6],
                'ends' => ['kind' => 'none', 'value' => null],
                'components' => [
                    $component('monthly_fee', 4.9, 'eur_per_month'),
                    $component('energy_general', 4.9, 'cents_per_kwh'),
                    $component('energy_general', 13.9, 'cents_per_kwh'),
                ],
            ]],
        ], ['status' => 'exact'], ['structured_pricing_status' => 'complete']);
        $calculator = $this->calculator();
        $start = CarbonImmutable::parse('2026-12-01', 'Europe/Helsinki');

        $annual = $calculator->calculate($data, $this->context(), new EnergyUsage(total: 5000, basicLiving: 5000), new SpotAssumptions(null, null), $start);

        $this->assertSame('excluded_incomplete', $annual->comparability->value);
        $this->assertContains('conflicting_energy_rates', $annual->assumptions);
        $this->assertNull($calculator->directGeneralRate($data, $this->context(), $start));
    }

    public function test_a_conflicting_verdict_has_no_period_price_either(): void
    {
        // Vattenfall Optimi Kiinnitysturva: the output keeps one of two conflicting fees.
        $data = (new CanonicalPricingParser)->parse([
            'phases' => [[
                'phase_kind' => 'current_structured',
                'starts' => ['kind' => 'contract_start', 'value' => null],
                'ends' => ['kind' => 'none', 'value' => null],
                'components' => [
                    ['component_type' => 'monthly_fee', 'amount' => 5.95, 'unit' => 'eur_per_month', 'price_role' => 'current'],
                    ['component_type' => 'energy_general', 'amount' => 13.9, 'unit' => 'cents_per_kwh', 'price_role' => 'current'],
                ],
            ]],
        ], ['status' => 'exact'], ['structured_pricing_status' => 'conflicting']);
        $calculator = $this->calculator();
        $start = CarbonImmutable::parse('2026-12-01', 'Europe/Helsinki');
        $annual = $calculator->calculate($data, $this->context(), new EnergyUsage(total: 5000, basicLiving: 5000), new SpotAssumptions(null, null), $start);
        $this->assertSame('excluded_incomplete', $annual->comparability->value);

        $period = $calculator->calculatePeriod($data, $this->context(), new CanonicalPeriodPricingRequest($start, $start->addDays(30), 400, 5000, []), new SpotAssumptions(null, null), $annual);

        $this->assertNull($period->periodTotal);
        $this->assertSame(PeriodPricingUnavailableReason::NoPricing, $period->unavailableReason);
    }

    public function test_a_zero_placeholder_or_an_equal_duplicate_is_not_a_conflict(): void
    {
        $calculator = $this->calculator();
        $start = CarbonImmutable::parse('2026-12-01', 'Europe/Helsinki');

        foreach ([[13.9, 0.0], [13.9, 13.9]] as $amounts) {
            $data = $this->data($amounts);
            $annual = $calculator->calculate($data, $this->context(), new EnergyUsage(total: 5000, basicLiving: 5000), new SpotAssumptions(null, null), $start);

            $this->assertEqualsWithDelta(695.0, $annual->totalCost, 0.000001);
            $this->assertNotContains('conflicting_energy_rates', $annual->assumptions);
            $this->assertEqualsWithDelta(13.9, $calculator->directGeneralRate($data, $this->context(), $start), 0.000001);
        }
    }
}
