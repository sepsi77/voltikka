<?php

namespace App\Filament\Resources\CmsContents\Pages;

use App\Filament\Cms\CmsLabels;
use App\Filament\Resources\CmsContents\CmsContentResource;
use App\Models\Cms\CmsContent;
use App\Services\Cms\ContentSearch;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;

class ListCmsContents extends ListRecords
{
    protected static string $resource = CmsContentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('review-import')
                ->label('Tuo katsauksen aineisto')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->url(CmsContentResource::getUrl('review-import')),
            ...array_map(
                fn (string $type) => Action::make("create-{$type}")
                    ->label('Uusi '.mb_strtolower(CmsLabels::TYPES[$type]))
                    ->icon(Heroicon::OutlinedPlus)
                    ->url(CmsContentResource::getUrl('create', ['type' => $type])),
                CmsContent::TYPES,
            ),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            // Not a query: content that ships with the code has no row.
            ->records(function (?string $search, ?array $filters, int|string $page, int|string $recordsPerPage): LengthAwarePaginator {
                $found = app(ContentSearch::class)->find(
                    $filters['type']['value'] ?? null, $filters['state']['value'] ?? null, filled($search) ? $search : null,
                );

                return new LengthAwarePaginator($found->forPage((int) $page, (int) $recordsPerPage), $found->count(), (int) $recordsPerPage, (int) $page);
            })
            ->searchable()
            ->columns([
                TextColumn::make('title')
                    ->label('Otsikko')
                    ->state(fn (CmsContent $record): string => $record->workingRevision->document['title'])
                    ->description(fn (CmsContent $record): ?string => $record->currentPath())
                    ->wrap(),
                TextColumn::make('type')
                    ->label('Tyyppi')
                    ->formatStateUsing(fn (string $state): string => CmsLabels::TYPES[$state]),
                TextColumn::make('state')
                    ->label('Tila')
                    ->badge()
                    ->state(fn (CmsContent $record): string => $record->state())
                    ->formatStateUsing(fn (string $state): string => CmsLabels::STATES[$state])
                    ->color(fn (string $state): string => $state === CmsContent::STATE_PUBLISHED ? 'success' : 'gray')
                    ->description(fn (CmsContent $record): ?string => $record->hasUnpublishedChanges() ? 'Julkaisemattomia muutoksia' : null),
                TextColumn::make('author')
                    ->label('Viimeksi muuttanut')
                    ->state(fn (CmsContent $record): string => $record->workingRevision->actor['name']),
                TextColumn::make('updated_at')
                    ->label('Muutettu (Suomen aikaa)')
                    ->dateTime('j.n.Y H.i', 'Europe/Helsinki'),
            ])
            ->filters([
                SelectFilter::make('type')->label('Tyyppi')->options(CmsLabels::TYPES),
                SelectFilter::make('state')->label('Tila')->options(CmsLabels::STATES),
            ])
            ->recordUrl(fn (CmsContent $record): string => CmsContentResource::getUrl('edit', ['record' => $record->id]))
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([25, 50, 100]);
    }
}
