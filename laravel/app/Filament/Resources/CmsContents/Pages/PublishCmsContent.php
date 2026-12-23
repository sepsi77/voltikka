<?php

namespace App\Filament\Resources\CmsContents\Pages;

use App\Filament\Cms\CurrentAdmin;
use App\Filament\Resources\CmsContents\CmsContentResource;
use App\Models\Cms\CmsContent;
use App\Services\Cms\Actions\PublishContent;
use App\Services\Cms\Actions\UnpublishContent;
use App\Services\Cms\CmsError;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Publication\Impact;
use App\Services\Cms\Publication\ImpactCalculator;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

/**
 * Shows what one publish or unpublish changes in public and asks for the confirmation. The button
 * sends the digest of the impact on the screen, so the action refuses anything that is not shown.
 */
class PublishCmsContent extends Page
{
    protected static string $resource = CmsContentResource::class;

    #[Locked]
    public string $contentId = '';

    #[Locked]
    public string $operation = '';

    /** @var array<string, mixed> Impact::toArray() */
    #[Locked]
    public array $impact = [];

    /** Why the last confirmation was refused. */
    #[Locked]
    public ?string $refusal = null;

    public function mount(string $record, string $operation): void
    {
        abort_unless(in_array($operation, Impact::OPERATIONS, true), 404);
        $this->contentId = $record;
        $this->operation = $operation;
        $revision = (string) request()->query('revision', 'working');
        try {
            $this->readImpact(ctype_digit($revision) ? (int) $revision : 'working');
        } catch (CmsException) {
            abort(404);
        }
    }

    public function getTitle(): string
    {
        return $this->isPublish() ? 'Julkaise' : 'Poista julkaisusta';
    }

    public function getBreadcrumb(): string
    {
        return $this->getTitle();
    }

    /** The title of the revision that is published or removed: the newest one can have another. */
    public function getSubheading(): string
    {
        $number = $this->impact['revision'];
        $revision = app(ContentRepository::class)->revision($this->stored(), $number ?? 'working');

        return $revision->document['title'].($number === null ? '' : " · versio {$number}");
    }

    public function content(Schema $schema): Schema
    {
        $isBlocked = $this->impact['blockers'] !== [];

        return $schema->components([
            Callout::make('Mitään ei muutettu')
                ->warning()
                ->visible(fn () => $this->refusal !== null)
                ->description(fn () => $this->refusal),
            Section::make($isBlocked ? 'Julkista sivustoa ei voi muuttaa näin' : 'Tämä muuttuu julkisella sivustolla')
                ->schema([View::make('filament.cms.impact')->viewData(['impact' => $this->impact])])
                ->footer([
                    Actions::make([
                        Action::make('confirm')
                            ->label($this->isPublish() ? 'Julkaise nämä muutokset' : 'Poista julkaisusta')
                            ->color($this->isPublish() ? 'primary' : 'danger')
                            ->disabled($isBlocked)
                            ->action(fn () => $this->confirm()),
                        Action::make('preview')
                            ->label('Esikatsele tämä versio')
                            ->color('gray')
                            ->visible($this->isPublish())
                            ->url(route('filament.admin.cms-preview', [$this->contentId, $this->impact['revision'] ?? 'working']), shouldOpenInNewTab: true),
                        Action::make('cancel')
                            ->label('Takaisin')
                            ->color('gray')
                            ->url(CmsContentResource::getUrl('edit', ['record' => $this->contentId])),
                    ]),
                ]),
        ]);
    }

    public function confirm(): void
    {
        ['id' => $id, 'version' => $version, 'digest' => $digest, 'revision' => $revision] = $this->impact;
        $actor = CurrentAdmin::actor();
        try {
            $result = $this->isPublish()
                ? app(PublishContent::class)->handle($id, $version, $digest, $actor, $revision)
                : app(UnpublishContent::class)->handle($id, $version, $digest, $actor);
        } catch (CmsException $exception) {
            $this->readImpact($revision ?? 'working');
            $this->refusal = in_array($exception->error, [CmsError::VersionConflict, CmsError::ImpactChanged], true)
                ? 'Sisältö tai sen vaikutukset muuttuivat, kun tämä sivu oli auki. Alla on nykyinen tilanne: lue se ja vahvista uudelleen.'
                : $exception->getMessage();

            return;
        }

        $notification = Notification::make()->success()->title($this->isPublish() ? 'Julkaistu' : 'Poistettu julkaisusta');
        if ($result->path !== null) {
            $notification->body($result->path)->actions([
                Action::make('open')->label('Avaa sivu')->url(url($result->path), shouldOpenInNewTab: true),
            ]);
        }
        $notification->send();
        $this->redirect(CmsContentResource::getUrl('edit', ['record' => $id]));
    }

    private function readImpact(int|string $revision): void
    {
        $impacts = app(ImpactCalculator::class);
        $this->impact = ($this->isPublish() ? $impacts->publish($this->contentId, $revision) : $impacts->unpublish($this->contentId))->toArray();
    }

    private function isPublish(): bool
    {
        return $this->operation === Impact::PUBLISH;
    }

    private function stored(): CmsContent
    {
        return app(ContentRepository::class)->findOrFail($this->contentId);
    }
}
