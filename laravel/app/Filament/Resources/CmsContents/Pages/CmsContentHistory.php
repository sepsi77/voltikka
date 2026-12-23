<?php

namespace App\Filament\Resources\CmsContents\Pages;

use App\Filament\Cms\CmsLabels;
use App\Filament\Cms\CurrentAdmin;
use App\Filament\Resources\CmsContents\CmsContentResource;
use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsEvent;
use App\Services\Cms\Actions\RestoreRevision;
use App\Services\Cms\CmsError;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentHistory;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Publication\Impact;
use App\Services\Cms\RevisionComparison;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/** Saves and publication events of one content, a comparison of two revisions, and restore. */
class CmsContentHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $resource = CmsContentResource::class;

    #[Locked]
    public string $contentId = '';

    /** The version that this page shows; a restore compares it. */
    #[Locked]
    public int $version = 0;

    /** @var array{from: int|string|null, to: int|string|null} revision numbers */
    public array $compare = ['from' => null, 'to' => null];

    public function mount(string $record): void
    {
        $content = app(ContentRepository::class)->find($record);
        abort_if($content === null, 404);
        $this->contentId = $record;
        $this->version = $content->version;

        $working = $content->workingRevision->number;
        $to = request()->integer('to') ?: $working;
        $this->compareForm->fill([
            'from' => request()->integer('from') ?: ($content->publishedRevision !== null && $content->hasUnpublishedChanges()
                ? $content->publishedRevision->number
                : max(1, $working - 1)),
            'to' => $to,
        ]);
    }

    public function getTitle(): string
    {
        return 'Historia: '.$this->stored()->workingRevision->document['title'];
    }

    public function getBreadcrumb(): string
    {
        return 'Historia';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('edit')
                ->label('Muokkaa')
                ->icon(Heroicon::OutlinedPencilSquare)
                ->url(CmsContentResource::getUrl('edit', ['record' => $this->contentId])),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
            Section::make('Vertaa versioita')->schema([
                EmbeddedSchema::make('compareForm'),
                View::make('filament.cms.comparison')->viewData(fn () => ['comparison' => $this->comparison()]),
            ]),
        ]);
    }

    public function compareForm(Schema $schema): Schema
    {
        $revisions = fn () => $this->entries()->whereIn('is_save', [true])
            ->mapWithKeys(fn (array $entry) => [$entry['revision'] => "{$entry['revision']} · {$entry['label']} · {$entry['author']}"])->all();

        return $schema->statePath('compare')->columns(2)->components([
            Select::make('from')->label('Vanha versio')->options($revisions)->selectablePlaceholder(false)->live(),
            Select::make('to')->label('Uusi versio')->options($revisions)->selectablePlaceholder(false)->live(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (): Collection => $this->entries())
            ->paginated(false)
            ->columns([
                TextColumn::make('at')->label('Aika (Suomen aikaa)')->dateTime('j.n.Y H.i', 'Europe/Helsinki'),
                TextColumn::make('label')
                    ->label('Tapahtuma')
                    ->badge()
                    ->color(fn (array $record): string => $record['is_save'] ? 'gray' : 'success')
                    ->description(fn (array $record): ?string => $record['detail']),
                TextColumn::make('revision')->label('Versio'),
                TextColumn::make('author')
                    ->label('Tekijä')
                    ->description(fn (array $record): ?string => $record['actor']['assignment'] ?? null)
                    ->wrap(),
            ])
            ->recordActions([
                Action::make('preview')
                    ->label('Esikatsele')
                    ->url(fn (array $record): string => route('filament.admin.cms-preview', [$this->contentId, $record['revision']]), shouldOpenInNewTab: true),
                Action::make('restore')
                    ->label('Palauta')
                    ->visible(fn (array $record): bool => $record['is_save'] && $record['revision'] !== $this->stored()->workingRevision->number)
                    ->requiresConfirmation()
                    ->modalHeading(fn (array $record): string => "Palauta versio {$record['revision']}")
                    ->modalDescription('Versiosta tehdään uusi yksityinen luonnos. Julkinen sivu ei muutu.')
                    ->action(fn (array $record) => $this->restoreRevision($record['revision'])),
                Action::make('publish')
                    ->label('Julkaise…')
                    ->visible(fn (array $record): bool => $record['is_save'] && $record['revision'] !== $this->stored()->publishedRevision?->number)
                    ->url(fn (array $record): string => CmsContentResource::getUrl('publish', [
                        'record' => $this->contentId, 'operation' => Impact::PUBLISH, 'revision' => $record['revision'],
                    ])),
            ]);
    }

    private function restoreRevision(int $revision): void
    {
        try {
            $result = app(RestoreRevision::class)->handle($this->contentId, $revision, $this->version, CurrentAdmin::actor());
        } catch (CmsException $exception) {
            $isConflict = $exception->error === CmsError::VersionConflict;
            Notification::make()->danger()->persistent()
                ->title('Versiota ei palautettu')
                ->body($isConflict
                    ? 'Sisältö tai sen julkaisutila muuttui, kun tämä sivu oli auki. Historia on nyt ajan tasalla: tarkista se ja yritä uudelleen.'
                    : implode(' ', [$exception->getMessage(), ...array_map(
                        fn (string $field, string $message) => "{$field}: {$message}", array_keys($exception->fields), $exception->fields,
                    )]))
                ->send();
            $this->version = $this->stored()->version;

            return;
        }

        Notification::make()->success()->title("Versio {$revision} palautettu luonnokseksi {$result->revision->number}")->send();
        $this->redirect(CmsContentResource::getUrl('edit', ['record' => $this->contentId]));
    }

    /** @return Collection<string, array<string, mixed>> the newest first */
    private function entries(): Collection
    {
        return collect(app(ContentHistory::class)->entries($this->stored()))->reverse()->mapWithKeys(fn (array $entry) => [
            // Not the position: it changes when somebody saves while this page is open.
            "{$entry['version']}-{$entry['type']}" => $entry + [
                'label' => CmsLabels::history($entry['type']),
                'author' => $entry['actor']['name'],
                'is_save' => ! in_array($entry['type'], [CmsEvent::PUBLISHED, CmsEvent::UNPUBLISHED, CmsEvent::MOVED], true),
                'detail' => match (true) {
                    ($entry['restored_from'] ?? null) !== null => "Versiosta {$entry['restored_from']}",
                    ($entry['details']['old_path'] ?? null) !== null && $entry['details']['old_path'] !== $entry['details']['path'] => "{$entry['details']['old_path']} → {$entry['details']['path']}",
                    default => $entry['details']['path'] ?? null,
                },
            ],
        ]);
    }

    /** @return array<string, mixed>|null */
    private function comparison(): ?array
    {
        $contents = app(ContentRepository::class);
        $content = $this->stored();
        try {
            return app(RevisionComparison::class)->compare(
                $contents->revision($content, (int) $this->compare['from']),
                $contents->revision($content, (int) $this->compare['to']),
            );
        } catch (CmsException) {
            return null;
        }
    }

    private function stored(): CmsContent
    {
        return app(ContentRepository::class)->findOrFail($this->contentId);
    }
}
