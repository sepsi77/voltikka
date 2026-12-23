<?php

namespace App\Filament\Resources\CmsMedia\Pages;

use App\Filament\Cms\ReferenceOptions;
use App\Filament\Resources\CmsMedia\CmsMediaResource;
use App\Models\Cms\CmsAsset;
use App\Services\Cms\Media\AssetRepository;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;

class ListCmsMedia extends ListRecords
{
    protected static string $resource = CmsMediaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')
                ->label('Lisää kuva')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->url(CmsMediaResource::getUrl('upload')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            // Not a query: images that ship with the code have no row.
            ->records(function (?string $search, int|string $page, int|string $recordsPerPage): LengthAwarePaginator {
                $found = app(AssetRepository::class)->search(filled($search) ? $search : null);

                return new LengthAwarePaginator($found->forPage((int) $page, (int) $recordsPerPage), $found->count(), (int) $recordsPerPage, (int) $page);
            })
            ->searchable()
            ->columns([
                ImageColumn::make('picture')
                    ->label('Kuva')
                    ->state(fn (CmsAsset $record): string => ReferenceOptions::thumbnail($record))
                    ->checkFileExistence(false)
                    ->imageHeight('4rem'),
                TextColumn::make('title')
                    ->label('Nimi')
                    ->description(fn (CmsAsset $record): string => $record->alt)
                    ->wrap(),
                TextColumn::make('width')
                    ->label('Alkuperäinen koko')
                    ->formatStateUsing(fn (CmsAsset $record): string => "{$record->width} × {$record->height}"),
                TextColumn::make('created_at')
                    ->label('Lisätty (Suomen aikaa)')
                    ->dateTime('j.n.Y H.i', 'Europe/Helsinki'),
            ])
            ->recordUrl(fn (CmsAsset $record): string => CmsMediaResource::getUrl('edit', ['record' => $record->id]))
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([25, 50, 100]);
    }
}
