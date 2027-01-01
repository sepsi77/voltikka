<?php

namespace App\Filament\Resources\PressArticles;

use App\Filament\Resources\PressArticles\Pages\ListPressArticles;
use App\Models\Press\Article;
use App\Models\Press\Outlet;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\SQLiteDatabaseDoesNotExistException;
use Illuminate\Support\Facades\Schema;
use PDOException;

class PressArticleResource extends Resource
{
    protected static ?string $model = Article::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $pluralModelLabel = 'Uutiset';

    protected static ?string $modelLabel = 'uutinen';

    protected static ?string $slug = 'uutiset';

    private const TOPICS = [
        'consumer_advice' => 'Kuluttajaneuvonta',
        'spot_market' => 'Pörssisähkö',
        'retail_contracts' => 'Sähkösopimukset',
        'grid_transfer_fees' => 'Siirtohinnat',
        'policy_regulation' => 'Energiapolitiikka ja sääntely',
        'energy_companies' => 'Energiayhtiöt',
        'weather_supply' => 'Sää ja sähkön saatavuus',
        'household_cost_of_living' => 'Kotitalouksien menot',
        'electricity_production' => 'Sähköntuotanto',
        'nuclear_power' => 'Ydinvoima',
        'renewables' => 'Uusiutuva energia',
        'electricity_consumption' => 'Sähkönkulutus',
        'electricity_grid' => 'Sähköverkko',
        'other' => 'Muu',
    ];

    public static function getPages(): array
    {
        return ['index' => ListPressArticles::route('/')];
    }

    public static function canAccess(): bool
    {
        if (! Article::databaseExists() || ! parent::canAccess()) {
            return false;
        }

        return once(fn (): bool => self::archiveReadable());
    }

    private static function archiveReadable(): bool
    {
        try {
            if (! Schema::connection('press')->hasColumn('articles', 'in_archive')) {
                return false;
            }

            // SQLite metadata can survive damage to the article data. Check the paginator's
            // count once per request, including when a healthy archive has no rows.
            self::getEloquentQuery()->count();

            return true;
        } catch (QueryException|PDOException|SQLiteDatabaseDoesNotExistException $exception) {
            report($exception);

            return false;
        }
    }

    public static function getEloquentQuery(): Builder
    {
        // Same archive membership as press-db news, including price stories from a rollback.
        return parent::getEloquentQuery()
            ->select(['id', 'title', 'canonical_url', 'published_at', 'outlet_id', 'summary_fi', 'angles', 'is_relevant'])
            ->with('outlet:id,name')
            ->where('status', 'enriched')
            ->where('anonymised', 0)
            ->where(fn (Builder $query) => $query->where('in_archive', 1)->orWhere('is_relevant', 1));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('published_at')
                    ->label('Päivä')
                    ->date('d.m.Y', timezone: 'Europe/Helsinki')
                    ->placeholder('–')
                    ->sortable(query: fn (Builder $query, string $direction) => self::sortByPublication($query, $direction)),
                TextColumn::make('title')
                    ->label('Otsikko')
                    ->state(fn (Article $record) => $record->title ?: $record->canonical_url)
                    ->description(fn (Article $record) => $record->summary_fi)
                    ->url(fn (Article $record) => in_array(parse_url($record->canonical_url, PHP_URL_SCHEME), ['https', 'http'], true)
                        ? $record->canonical_url : null)
                    ->openUrlInNewTab()
                    // SQLite lower() folds ASCII only. Fold Finnish and Swedish capitals too.
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereRaw(
                        "instr(lower(replace(replace(replace(coalesce(title, '') || ' ' || coalesce(summary_fi, ''), 'Ä', 'ä'), 'Ö', 'ö'), 'Å', 'å')), ?) > 0",
                        [mb_strtolower($search)],
                    ))
                    ->wrap(),
                TextColumn::make('outlet.name')->label('Väline')->placeholder('–')->wrap(),
                TextColumn::make('angles')
                    ->label('Aihe')
                    ->formatStateUsing(fn (string $state) => self::TOPICS[$state] ?? $state)
                    ->badge()->wrap(),
            ])
            ->filters([
                Filter::make('published_at')
                    ->schema([DatePicker::make('from')->label('Alkaen'), DatePicker::make('until')->label('Päättyen')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $day) => $q->where('published_at', '>=', self::boundary($day)))
                        ->when($data['until'] ?? null, fn (Builder $q, string $day) => $q->where('published_at', '<', self::boundary($day, true))))
                    ->indicateUsing(fn (array $data) => array_filter([
                        'from' => filled($data['from'] ?? null) ? Indicator::make('Alkaen '.self::day($data['from'])) : null,
                        'until' => filled($data['until'] ?? null) ? Indicator::make('Päättyen '.self::day($data['until'])) : null,
                    ])),
                SelectFilter::make('outlet_id')->label('Väline')
                    ->options(fn () => Outlet::query()->orderBy('name')->pluck('name', 'id')->all())->searchable(),
                SelectFilter::make('angle')->label('Aihe')->options(self::TOPICS)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['value'] ?? null, fn (Builder $q, string $topic) => $q->whereJsonContains('angles', $topic))),
                Filter::make('price')->label('Vain sähkön hintaan liittyvät uutiset')
                    ->query(fn (Builder $query) => $query->where('is_relevant', 1)),
            ])
            ->defaultSort(fn (Builder $query) => self::sortByPublication($query, 'desc'))
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([25, 50, 100])
            ->emptyStateHeading('Ei uutisia')
            ->recordActions([])
            ->toolbarActions([]);
    }

    /** Undated stories stay last in both directions (SQLite puts NULL first in ascending order). */
    private static function sortByPublication(Builder $query, string $direction): Builder
    {
        return $query->orderByRaw('published_at IS NULL')->orderBy('published_at', $direction)->orderBy('id', $direction);
    }

    private static function day(string $day): string
    {
        return CarbonImmutable::parse($day)->format('d.m.Y');
    }

    private static function boundary(string $day, bool $nextDay = false): string
    {
        $date = CarbonImmutable::parse($day, 'Europe/Helsinki')->startOfDay();

        return ($nextDay ? $date->addDay() : $date)->utc()->format('Y-m-d\\TH:i:s\\Z');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function canForceDelete(Model $record): bool
    {
        return false;
    }

    public static function canForceDeleteAny(): bool
    {
        return false;
    }

    public static function canRestore(Model $record): bool
    {
        return false;
    }

    public static function canRestoreAny(): bool
    {
        return false;
    }

    public static function canReplicate(Model $record): bool
    {
        return false;
    }

    public static function canReorder(): bool
    {
        return false;
    }
}
