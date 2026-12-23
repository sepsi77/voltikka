<?php

namespace App\Filament\Resources\CmsMedia\Pages;

use App\Filament\Cms\CurrentAdmin;
use App\Filament\Cms\DocumentForm;
use App\Filament\Cms\DocumentState;
use App\Filament\Cms\SavesThroughCmsAction;
use App\Filament\Resources\CmsMedia\CmsMediaResource;
use App\Models\Cms\CmsAsset;
use App\Services\Cms\Actions\UpdateAsset;
use App\Services\Cms\Media\AssetMetadata;
use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\Media\AssetView;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

/** One image: its texts, its files and where it is used. A bundled image is read-only. */
class EditCmsMedia extends Page
{
    use SavesThroughCmsAction;

    protected static string $resource = CmsMediaResource::class;

    #[Locked]
    public string $assetId = '';

    public function mount(string $record): void
    {
        abort_if(app(AssetRepository::class)->find($record) === null, 404);
        $this->assetId = $record;
        $this->load();
    }

    public function getTitle(): string
    {
        return $this->stored()->title;
    }

    public function getBreadcrumb(): string
    {
        return 'Kuva';
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->disabled(! $this->stored()->exists)
            ->components([
                Section::make('Tekstit')
                    ->description($this->stored()->exists ? 'Muutos ei vaikuta sivuihin: jokaisella sivulla on omat tekstinsä.' : null)
                    ->schema(DocumentForm::components($this->documentFields(), 'media')),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        $asset = $this->stored();
        $assets = app(AssetRepository::class);

        return $schema->components([
            ...($asset->exists ? $this->formContent('Tallenna') : [View::make('filament.cms.media-bundled')->viewData(['asset' => $asset])]),
            Section::make('Tiedostot ja käyttö')->schema([
                View::make('filament.cms.media-files')->viewData([
                    'asset' => AssetView::asset($asset),
                    'isPublic' => ! $asset->exists || $assets->isPublished($asset->id),
                    'uses' => $assets->usage($asset->id),
                    'createdBy' => $asset->created_by['name'] ?? null,
                    'updatedBy' => $asset->updated_by['name'] ?? null,
                ]),
            ]),
        ]);
    }

    public function save(): void
    {
        $this->attempt(function (array $metadata): void {
            $this->version = app(UpdateAsset::class)
                ->handle($this->assetId, $metadata, $this->version, CurrentAdmin::actor())->version;
            $this->notifySaved('Tallennettu');
        });
    }

    protected function load(): void
    {
        $asset = $this->stored();
        $this->version = $asset->version;
        $this->form->fill(DocumentState::fromValues($this->documentFields(), $asset->only(array_keys($this->documentFields()))));
    }

    protected function documentFields(): array
    {
        return AssetMetadata::fields();
    }

    private function stored(): CmsAsset
    {
        return app(AssetRepository::class)->findOrFail($this->assetId);
    }
}
