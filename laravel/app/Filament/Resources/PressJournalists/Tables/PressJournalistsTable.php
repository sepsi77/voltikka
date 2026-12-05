<?php

namespace App\Filament\Resources\PressJournalists\Tables;

use App\Models\Press\Contact;
use App\Models\Press\Journalist;
use App\Models\Press\Outlet;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PressJournalistsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_name')
                    ->label('Nimi')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('primaryOutlet.name')
                    ->label('Väline'),
                TextColumn::make('primaryOutlet.type')
                    ->label('Välinetyyppi')
                    ->formatStateUsing(fn (?string $state): string => Outlet::TYPE_LABELS[$state] ?? (string) $state),
                TextColumn::make('status')
                    ->label('Tila')
                    ->formatStateUsing(fn (?string $state): string => Journalist::STATUS_LABELS[$state] ?? (string) $state)
                    ->badge()
                    ->color(fn (?string $state): string => $state === 'active' ? 'success' : 'warning'),
                TextColumn::make('title')
                    ->label('Titteli / desk')
                    ->placeholder('–')
                    ->description(fn (Journalist $record): ?string => $record->desk)
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('relevant_articles')
                    ->label('Juttuja 365 pv')
                    ->numeric()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => self::sortByRelevantArticles($query, $direction)),
                TextColumn::make('topic_score_365d')
                    ->label('Aihepisteet')
                    ->numeric(decimalPlaces: 1)
                    ->sortable(),
                TextColumn::make('bestContact.value')
                    ->label('Paras yhteystieto')
                    ->placeholder('–')
                    ->description(fn (Journalist $record): ?string => self::contactDescription($record->bestContact))
                    ->copyable()
                    ->wrap(),
                TextColumn::make('last_relevant_at')
                    ->label('Viimeisin juttu')
                    ->formatStateUsing(fn (?string $state): string => substr((string) $state, 0, 10))
                    ->placeholder('–')
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('last_relevant_at', $direction)),
            ])
            ->filters([
                SelectFilter::make('primary_outlet_id')
                    ->label('Väline')
                    ->options(fn (): array => Outlet::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable(),
                SelectFilter::make('outlet_type')
                    ->label('Välinetyyppi')
                    ->options(Outlet::TYPE_LABELS)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->outletType($data['value'])
                        : $query),
                SelectFilter::make('status')
                    ->label('Tila')
                    ->options(Journalist::STATUS_LABELS),
                SelectFilter::make('angle')
                    ->label('Näkökulma')
                    ->options(fn (): array => Journalist::angleOptions())
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->withAngle($data['value'])
                        : $query),
                Filter::make('has_email')
                    ->label('Vain ne, joilla on sähköpostiosoite')
                    ->query(fn (Builder $query): Builder => $query->withEmailContact()),
                Filter::make('min_articles')
                    ->label('Juttuja vähintään')
                    ->schema([
                        TextInput::make('min')
                            ->label('Relevantteja juttuja 365 päivässä vähintään')
                            ->integer()
                            ->minValue(0)
                            ->default(1),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::wholeNumber($data['min'] ?? null) !== null
                        ? $query->relevantArticlesAtLeast(self::wholeNumber($data['min']))
                        : $query)
                    ->indicateUsing(fn (array $data): ?string => self::wholeNumber($data['min'] ?? null) !== null
                        ? 'Juttuja vähintään '.self::wholeNumber($data['min'])
                        : null),
                Filter::make('active_within_days')
                    ->label('Aktiivinen')
                    ->schema([
                        TextInput::make('days')
                            ->label('Relevantti juttu viimeisen N päivän aikana')
                            ->integer()
                            ->minValue(1),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::wholeNumber($data['days'] ?? null) !== null
                        ? $query->activeWithinDays(self::wholeNumber($data['days']))
                        : $query)
                    ->indicateUsing(fn (array $data): ?string => self::wholeNumber($data['days'] ?? null) !== null
                        ? 'Aktiivinen '.self::wholeNumber($data['days']).' päivän aikana'
                        : null),
            ])
            ->defaultSort('relevant_articles', 'desc')
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([25, 50, 100])
            ->emptyStateHeading('Ei toimittajia')
            ->emptyStateDescription('Yksikään toimittaja ei täytä valittuja ehtoja.')
            ->recordActions([])
            ->toolbarActions([]);
    }

    public static function sortByRelevantArticles(Builder $query, string $direction = 'desc'): Builder
    {
        return $query
            ->orderBy('relevant_articles', $direction)
            ->orderByDesc('journalists.topic_score_365d')
            ->orderBy('journalists.full_name')
            ->orderBy('journalists.id');
    }

    /** Status in words; a pattern-generated address is labelled unverified. */
    public static function contactDescription(?Contact $contact): ?string
    {
        if ($contact === null) {
            return null;
        }

        $type = Contact::TYPE_LABELS[$contact->type] ?? $contact->type;
        $status = Contact::STATUS_LABELS[$contact->status] ?? $contact->status;

        return $type.' · '.$status;
    }

    /** A non-negative whole number from a filter input, or null when the input is empty or invalid. */
    public static function wholeNumber(mixed $value): ?int
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return max(0, (int) $value);
    }
}
