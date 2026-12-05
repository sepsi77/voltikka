<?php

namespace App\Filament\Resources\PressJournalists;

use App\Filament\Resources\PressJournalists\Pages\ListPressJournalists;
use App\Filament\Resources\PressJournalists\Pages\ViewPressJournalist;
use App\Filament\Resources\PressJournalists\Schemas\PressJournalistInfolist;
use App\Filament\Resources\PressJournalists\Tables\PressJournalistsTable;
use App\Models\Press\Journalist;
use App\Models\Press\PressModel;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Read-only view of the press-db journalist database (VOL-51). press-db writes the SQLite file;
 * this resource only reads it. Suppressed people are never listed (see Journalist::scopeListed()).
 */
class PressJournalistResource extends Resource
{
    protected static ?string $model = Journalist::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $navigationLabel = 'Toimittajat';

    protected static ?string $modelLabel = 'toimittaja';

    protected static ?string $pluralModelLabel = 'toimittajat';

    protected static ?string $slug = 'press-journalists';

    protected static ?string $recordTitleAttribute = 'full_name';

    public static function table(Table $table): Table
    {
        return PressJournalistsTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PressJournalistInfolist::configure($schema);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->listed()
            ->withDirectoryColumns()
            ->with(['primaryOutlet', 'bestContact']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPressJournalists::route('/'),
            'view' => ViewPressJournalist::route('/{record}'),
        ];
    }

    /** Without the press-db file the resource is hidden from the navigation and its pages answer 403. */
    public static function canAccess(): bool
    {
        return PressModel::databaseExists() && parent::canAccess();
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
