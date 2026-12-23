<?php

namespace App\Filament\Resources\CmsContents\Pages;

use App\Filament\Cms\CmsLabels;
use App\Filament\Cms\CurrentAdmin;
use App\Filament\Cms\DocumentState;
use App\Filament\Resources\CmsContents\CmsContentResource;
use App\Services\Cms\Actions\CreateContent;
use Filament\Notifications\Notification;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/** The empty form of one content type. The first save makes the draft and opens its edit page. */
class CreateCmsContent extends EditCmsContent
{
    /** A second click on "save" returns the draft of the first one. */
    #[Locked]
    public string $requestId = '';

    public function mount(string $record = '', string $type = ''): void
    {
        abort_unless(isset(CmsLabels::TYPES[$type]), 404);
        $this->type = $type;
        $this->requestId = 'admin-'.Str::ulid();
        $this->form->fill(DocumentState::fromValues($this->documentFields(), []));
    }

    public function getTitle(): string
    {
        return 'Uusi '.mb_strtolower(CmsLabels::TYPES[$this->type]);
    }

    public function getBreadcrumb(): string
    {
        return 'Uusi';
    }

    public function getSubheading(): string
    {
        return 'Tallennus tekee yksityisen luonnoksen.';
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function save(): void
    {
        $this->attempt(function (array $document): void {
            $result = app(CreateContent::class)->handle($this->type, $document, CurrentAdmin::actor(), $this->requestId);
            Notification::make()->success()->title('Luonnos tallennettu')->send();
            $this->redirect(CmsContentResource::getUrl('edit', ['record' => $result->content->id]));
        });
    }
}
