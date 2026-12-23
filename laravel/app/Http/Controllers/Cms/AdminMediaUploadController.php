<?php

namespace App\Http\Controllers\Cms;

use App\Filament\Cms\CurrentAdmin;
use App\Filament\Resources\CmsMedia\CmsMediaResource;
use App\Http\Controllers\Controller;
use App\Services\Cms\Actions\UploadAsset;
use App\Services\Cms\CmsException;
use App\Services\Cms\Media\AssetMetadata;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** The multipart form of the media library, on an authenticated route of the Filament panel with CSRF. */
class AdminMediaUploadController extends Controller
{
    public function __invoke(Request $request, UploadAsset $upload): RedirectResponse
    {
        $names = array_keys(AssetMetadata::fields());
        $file = $request->file('file');
        if (! $file instanceof UploadedFile || ! $file->isValid()) {
            return back()->withInput($request->only($names))->withErrors([
                'file' => match (true) {
                    ! $file instanceof UploadedFile => 'Valitse tiedosto.',
                    $file->getError() === UPLOAD_ERR_INI_SIZE => 'Tiedosto on suurempi kuin palvelin ottaa vastaan ('.ini_get('upload_max_filesize').').',
                    default => $file->getErrorMessage(),
                },
            ]);
        }

        try {
            $result = $upload->handle($file->getContent(), array_filter($request->only($names), filled(...)), CurrentAdmin::actor());
        } catch (CmsException $exception) {
            return back()->withInput($request->only($names))->withErrors($exception->fields ?: ['file' => $exception->getMessage()]);
        }

        Notification::make()->success()
            ->title($result['repeated'] ? 'Sama kuva on jo kirjastossa' : 'Kuva lisätty')
            ->body($result['repeated'] ? 'Kirjoittamiasi tekstejä ei tallennettu. Voit muuttaa kuvan tekstejä tällä sivulla.' : null)
            ->send();

        return redirect(CmsMediaResource::getUrl('edit', ['record' => $result['asset']->id]));
    }
}
