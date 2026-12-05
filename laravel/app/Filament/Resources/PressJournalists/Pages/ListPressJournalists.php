<?php

namespace App\Filament\Resources\PressJournalists\Pages;

use App\Filament\Resources\PressJournalists\PressJournalistResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListPressJournalists extends ListRecords
{
    protected static string $resource = PressJournalistResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Vie suodatettu lista CSV-tiedostoon')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('filament.admin.press-journalists.export', $this->exportParameters())),
        ];
    }

    /**
     * The applied table filters and search as flat query parameters for the CSV route, which
     * applies them with the same model scopes (PressJournalistCsvExport::applyFilters()).
     *
     * @return array<string, string>
     */
    public function exportParameters(): array
    {
        $filters = $this->tableFilters ?? [];

        return array_map(strval(...), array_filter([
            'outlet' => $filters['primary_outlet_id']['value'] ?? null,
            'outlet_type' => $filters['outlet_type']['value'] ?? null,
            'status' => $filters['status']['value'] ?? null,
            'angle' => $filters['angle']['value'] ?? null,
            'has_email' => ($filters['has_email']['isActive'] ?? false) ? '1' : null,
            'min_articles' => $filters['min_articles']['min'] ?? null,
            'active_within_days' => $filters['active_within_days']['days'] ?? null,
            'search' => $this->tableSearch,
        ], fn ($value): bool => filled($value)));
    }
}
