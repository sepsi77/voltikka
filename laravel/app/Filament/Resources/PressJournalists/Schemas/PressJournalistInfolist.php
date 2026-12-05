<?php

namespace App\Filament\Resources\PressJournalists\Schemas;

use App\Models\Press\Article;
use App\Models\Press\Contact;
use App\Models\Press\Journalist;
use App\Models\Press\Outlet;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PressJournalistInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Toimittaja')
                    ->columns(3)
                    ->schema([
                        TextEntry::make('full_name')->label('Nimi'),
                        TextEntry::make('primaryOutlet.name')->label('Väline'),
                        TextEntry::make('primaryOutlet.type')
                            ->label('Välinetyyppi')
                            ->formatStateUsing(fn (?string $state): string => Outlet::TYPE_LABELS[$state] ?? (string) $state),
                        TextEntry::make('status')
                            ->label('Tila')
                            ->formatStateUsing(fn (?string $state): string => Journalist::STATUS_LABELS[$state] ?? (string) $state),
                        TextEntry::make('title')->label('Titteli')->placeholder('–'),
                        TextEntry::make('desk')->label('Desk')->placeholder('–'),
                        TextEntry::make('relevant_articles')->label('Relevantteja juttuja 365 päivässä'),
                        TextEntry::make('topic_score_365d')->label('Aihepisteet 365 pv')->numeric(decimalPlaces: 1),
                        TextEntry::make('topic_score_90d')->label('Aihepisteet 90 pv')->numeric(decimalPlaces: 1),
                        TextEntry::make('last_relevant_at')
                            ->label('Viimeisin relevantti juttu')
                            ->formatStateUsing(fn (?string $state): string => substr((string) $state, 0, 10))
                            ->placeholder('–'),
                        TextEntry::make('first_seen')->label('Ensimmäinen havainto')->placeholder('–'),
                        TextEntry::make('last_seen')->label('Viimeisin havainto')->placeholder('–'),
                    ]),
                Section::make('Yhteystiedot')
                    ->description('Arvattu osoite on muodostettu välineen osoitekaavasta, eikä sitä ole vahvistettu.')
                    ->schema([
                        RepeatableEntry::make('contacts')
                            ->hiddenLabel()
                            ->placeholder('Ei yhteystietoja.')
                            ->table([
                                TableColumn::make('Tyyppi'),
                                TableColumn::make('Arvo'),
                                TableColumn::make('Tila'),
                                TableColumn::make('Lähde'),
                                TableColumn::make('Kerätty'),
                            ])
                            ->schema([
                                TextEntry::make('type')
                                    ->formatStateUsing(fn (?string $state): string => Contact::TYPE_LABELS[$state] ?? (string) $state),
                                TextEntry::make('value')->copyable(),
                                TextEntry::make('status')
                                    ->formatStateUsing(fn (?string $state): string => Contact::STATUS_LABELS[$state] ?? (string) $state)
                                    ->badge()
                                    ->color(fn (?string $state): string => match ($state) {
                                        'verified', 'found_on_page' => 'success',
                                        'pattern_generated' => 'warning',
                                        default => 'gray',
                                    }),
                                TextEntry::make('source_url')
                                    ->url(fn (Contact $record): string => $record->source_url)
                                    ->openUrlInNewTab()
                                    ->limit(60),
                                TextEntry::make('collected_at')
                                    ->formatStateUsing(fn (?string $state): string => substr((string) $state, 0, 10)),
                            ]),
                    ]),
                Section::make('Relevantit jutut')
                    ->schema([
                        RepeatableEntry::make('relevantArticles')
                            ->hiddenLabel()
                            ->placeholder('Ei relevantteja juttuja.')
                            ->columns(4)
                            ->schema([
                                TextEntry::make('title')
                                    ->label('Otsikko')
                                    ->url(fn (Article $record): string => $record->canonical_url)
                                    ->openUrlInNewTab()
                                    ->columnSpan(2),
                                TextEntry::make('outlet.name')->label('Väline')->placeholder('–'),
                                TextEntry::make('published_at')
                                    ->label('Päivä')
                                    ->formatStateUsing(fn (?string $state): string => substr((string) $state, 0, 10))
                                    ->placeholder('–'),
                                TextEntry::make('angles')
                                    ->label('Näkökulmat')
                                    ->badge()
                                    ->placeholder('–')
                                    ->columnSpan(2),
                                TextEntry::make('summary_fi')
                                    ->label('Tiivistelmä')
                                    ->placeholder('–')
                                    ->columnSpan(2),
                            ]),
                    ]),
                Section::make('Tietosuoja')
                    ->schema([
                        TextEntry::make('gdpr')
                            ->hiddenLabel()
                            ->state(fn (Journalist $record): string => 'Tietoja ei voi muuttaa eikä poistaa hallintapaneelissa. '
                                .'Poisto tehdään press-db:ssä: press-db delete-journalist '.$record->getKey()
                                .' --reason "poistopyyntö PP.KK.VVVV". Komento poistaa henkilön, yhteystiedot ja kirjoittajalinkit, '
                                .'anonymisoi jutut, lisää sähköpostit estolistalle ja estää nimen palaamisen tietokantaan.'),
                    ]),
            ]);
    }
}
