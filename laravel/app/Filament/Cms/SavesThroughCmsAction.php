<?php

namespace App\Filament\Cms;

use App\Services\Cms\CmsError;
use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Field;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Locked;

/**
 * A page whose form is saved by one CMS action with the version that the person read. A refused save
 * changes nothing in the form: it shows each error at its field, or a choice between the two versions in a conflict.
 */
trait SavesThroughCmsAction
{
    use HasUnsavedDataChangesAlert;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** The version of the lock that the form was read from; the action compares it. It is no revision number. */
    #[Locked]
    public int $version = 0;

    /** The version after a save, publication or move that came later. */
    #[Locked]
    public ?int $conflictVersion = null;

    /** @var list<string> every error of the last save with its place */
    #[Locked]
    public array $problems = [];

    abstract public function save(): void;

    /** Fills the form from what is stored now, and sets the version. */
    abstract protected function load(): void;

    /** @return array<string, Field> */
    abstract protected function documentFields(): array;

    /** Where the other changes can be read. */
    protected function conflictUrl(): ?string
    {
        return null;
    }

    /** Livewire refuses a request above livewire.payload.max_size; bootstrap/app.php answers it with 413. */
    protected function setUpErrorNotifications(): void
    {
        $this->registerErrorNotification(
            'Ei tallennettu: lomake on liian suuri',
            'Tekstisi on edelleen lomakkeessa. Kopioi muutokset talteen ja tallenna ne osissa, tai käytä komentoa cms:save.',
            413,
        );
    }

    protected function hasUnsavedDataChangesAlert(): bool
    {
        return true;
    }

    /** @param  Closure(array<string, mixed>): void  $write  gets the values of the form */
    protected function attempt(Closure $write): void
    {
        $this->resetErrorBag();
        $this->problems = [];
        $this->conflictVersion = null;
        try {
            $write(DocumentState::toValues($this->documentFields(), $this->data ?? []));
        } catch (CmsException $exception) {
            $this->showFailure($exception);
        }
    }

    protected function notifySaved(string $title): void
    {
        $this->rememberData();
        Notification::make()->success()->title($title)->send();
    }

    /** @return list<Component> */
    protected function formContent(string $saveLabel): array
    {
        return [
            Callout::make('Sisältö muuttui, kun lomake oli auki')
                ->warning()
                ->visible(fn () => $this->conflictVersion !== null)
                ->description('Tallessa oleva sisältö tai sen julkaisutila on muuttunut sen jälkeen, kun avasit lomakkeen. '
                    .'Tekstisi on edelleen lomakkeessa, mutta sitä ei ole tallennettu.')
                ->actions([
                    Action::make('showConflict')
                        ->label('Katso, mitä muuttui')
                        ->color('gray')
                        ->visible(fn () => $this->conflictUrl() !== null)
                        ->url(fn () => $this->conflictUrl(), shouldOpenInNewTab: true),
                    Action::make('keepMine')
                        ->label('Jatka omalla tekstilläni')
                        ->requiresConfirmation()
                        ->modalDescription('Seuraava tallennus korvaa tallessa olevan sisällön lomakkeen tekstillä.')
                        ->action(fn () => $this->keepMine()),
                    Action::make('takeLatest')
                        ->label('Hylkää tekstini ja lataa uusin')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Lomakkeen tallentamattomat muutokset häviävät.')
                        ->action(fn () => $this->takeLatest()),
                ]),
            Callout::make('Tallennus ei onnistunut')
                ->danger()
                ->visible(fn () => $this->problems !== [])
                ->description(fn () => new HtmlString('<ul><li>'.implode('</li><li>', array_map(e(...), $this->problems)).'</li></ul>')),
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label($saveLabel)->icon(Heroicon::OutlinedCheck)->submit('save')->keyBindings(['mod+s']),
                    ])->sticky(),
                ]),
        ];
    }

    public function keepMine(): void
    {
        $this->version = $this->conflictVersion ?? $this->version;
        $this->conflictVersion = null;
    }

    public function takeLatest(): void
    {
        $this->resetErrorBag();
        $this->conflictVersion = null;
        $this->load();
        $this->rememberData();
    }

    private function showFailure(CmsException $exception): void
    {
        if ($exception->error === CmsError::VersionConflict) {
            $this->conflictVersion = $exception->details['current_version'];
            Notification::make()->warning()->title('Ei tallennettu: sisältö muuttui sillä välin')->send();

            return;
        }

        $messages = [];
        foreach ($exception->fields as $errorPath => $message) {
            $place = DocumentState::place($this->documentFields(), $this->data ?? [], $errorPath);
            $messages[$place['path']][] = ($place['item'] === null ? '' : ucfirst($place['item']).': ').$message;
            $this->problems[] = "{$place['where']}: {$message}";
        }
        foreach ($messages as $path => $texts) {
            $this->addError("data.{$path}", implode(' ', $texts));
        }
        if ($this->problems === []) {
            $this->problems[] = $exception->getMessage();
        }
        // Opens a collapsed block with an error and scrolls to it.
        $this->dispatch('form-validation-error', livewireId: $this->getId());
        Notification::make()->danger()->title('Ei tallennettu: korjaa merkityt kohdat')->send();
    }
}
