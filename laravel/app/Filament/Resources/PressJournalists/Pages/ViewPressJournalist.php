<?php

namespace App\Filament\Resources\PressJournalists\Pages;

use App\Filament\Resources\PressJournalists\PressJournalistResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPressJournalist extends ViewRecord
{
    protected static string $resource = PressJournalistResource::class;

    /** ViewRecord resolves the record before its access check; without the press file that query would fail. */
    public function mount(int|string $record): void
    {
        abort_unless(static::getResource()::canAccess(), 403);

        parent::mount($record);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
