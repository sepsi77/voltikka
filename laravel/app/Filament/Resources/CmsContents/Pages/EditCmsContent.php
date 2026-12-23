<?php

namespace App\Filament\Resources\CmsContents\Pages;

use App\Filament\Cms\CmsLabels;
use App\Filament\Cms\CurrentAdmin;
use App\Filament\Cms\DocumentForm;
use App\Filament\Cms\DocumentState;
use App\Filament\Cms\SavesThroughCmsAction;
use App\Filament\Resources\CmsContents\CmsContentResource;
use App\Models\Cms\CmsContent;
use App\Services\Cms\Actions\SaveContent;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Documents\DocumentSchema;
use App\Services\Cms\Publication\Impact;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;

class EditCmsContent extends Page
{
    use SavesThroughCmsAction;

    protected static string $resource = CmsContentResource::class;

    #[Locked]
    public string $contentId = '';

    #[Locked]
    public string $type = '';

    /** The revision in the form, for the comparison in a conflict. */
    #[Locked]
    public int $revision = 0;

    /** The number of entries when the document has more than the form can show, otherwise 0. */
    #[Locked]
    public int $excessEntries = 0;

    public function mount(string $record): void
    {
        abort_if(app(ContentRepository::class)->find($record) === null, 404);
        $this->contentId = $record;
        $this->load();
    }

    public function getTitle(): string
    {
        return $this->stored()->workingRevision->document['title'];
    }

    public function getBreadcrumb(): string
    {
        return 'Muokkaa';
    }

    public function getSubheading(): string
    {
        $content = $this->stored();

        return implode(' · ', array_filter([
            CmsLabels::TYPES[$this->type],
            CmsLabels::STATES[$content->state()].($content->hasUnpublishedChanges() ? ', julkaisemattomia muutoksia' : ''),
            "versio {$content->workingRevision->number}",
            $content->currentPath(),
        ]));
    }

    protected function getHeaderActions(): array
    {
        $isPublic = $this->stored()->publishedRevision !== null;
        $path = $this->stored()->currentPath();

        return [
            Action::make('preview')
                ->label('Esikatsele tallennettu')
                ->icon(Heroicon::OutlinedEye)
                ->color('gray')
                ->url(route('filament.admin.cms-preview', [$this->contentId]), shouldOpenInNewTab: true),
            Action::make('history')
                ->label('Historia')
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->url(CmsContentResource::getUrl('history', ['record' => $this->contentId])),
            Action::make('open')
                ->label('Avaa julkinen sivu')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->visible($isPublic && $path !== null)
                ->url(url((string) $path), shouldOpenInNewTab: true),
            Action::make('unpublish')
                ->label('Poista julkaisusta…')
                ->color('danger')
                ->visible($isPublic)
                ->url(CmsContentResource::getUrl('publish', ['record' => $this->contentId, 'operation' => Impact::UNPUBLISH])),
            Action::make('publish')
                ->label('Julkaise tallennettu…')
                ->icon(Heroicon::OutlinedGlobeAlt)
                ->url(CmsContentResource::getUrl('publish', ['record' => $this->contentId, 'operation' => Impact::PUBLISH])),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $fields = $this->documentFields();
        $blocks = DocumentForm::components(['blocks' => $fields['blocks']], $this->type);
        unset($fields['blocks']);

        return $schema->statePath('data')->components([
            Section::make('Tiedot')
                ->schema(DocumentForm::components($fields, $this->type))
                ->columns(2)
                ->collapsible()
                ->columnSpanFull(),
            DocumentForm::closed($blocks[0]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Callout::make('Sisältö on liian suuri lomakkeelle')
                ->warning()
                ->visible(fn () => $this->excessEntries > 0)
                ->description(fn () => "Lohkoissa on {$this->excessEntries} kohtaa, ja lomakkeelle mahtuu ".DocumentForm::MAX_ENTRIES.'. '
                    .'Muokkaa sisältöä komennolla cms:save. Esikatselu, historia ja julkaisu toimivat täällä.'),
            Group::make($this->formContent('Tallenna'))->visible(fn () => $this->excessEntries === 0),
        ]);
    }

    public function save(): void
    {
        $this->attempt(function (array $document): void {
            $result = app(SaveContent::class)->handle($this->contentId, $document, $this->version, CurrentAdmin::actor());
            $this->version = $result->content->version;
            $this->revision = $result->revision->number;
            // The save can add the alt text of an asset. The blocks keep their open state otherwise.
            if ($result->revision->document != $document) {
                $this->load();
            }
            $this->notifySaved("Tallennettu versiona {$result->revision->number}");
        });
    }

    protected function load(): void
    {
        $content = $this->stored();
        $this->type = $content->type;
        $this->version = $content->version;
        $this->revision = $content->workingRevision->number;
        $state = DocumentState::fromValues($this->documentFields(), $content->workingRevision->document);
        $entries = count($state['blocks'], COUNT_RECURSIVE);
        $this->excessEntries = $entries > DocumentForm::MAX_ENTRIES ? $entries : 0;
        $this->form->fill($this->excessEntries === 0 ? $state : []);
    }

    protected function documentFields(): array
    {
        return DocumentSchema::fields($this->type);
    }

    protected function conflictUrl(): ?string
    {
        return CmsContentResource::getUrl('history', ['record' => $this->contentId, 'from' => $this->revision, 'to' => 'working']);
    }

    private function stored(): CmsContent
    {
        return app(ContentRepository::class)->findOrFail($this->contentId);
    }
}
