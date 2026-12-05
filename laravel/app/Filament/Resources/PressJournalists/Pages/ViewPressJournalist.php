<?php

namespace App\Filament\Resources\PressJournalists\Pages;

use App\Filament\Resources\PressJournalists\PressJournalistResource;
use Filament\Resources\Pages\ViewRecord;

class ViewPressJournalist extends ViewRecord
{
    protected static string $resource = PressJournalistResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
