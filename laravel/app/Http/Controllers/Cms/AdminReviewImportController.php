<?php

namespace App\Http\Controllers\Cms;

use App\Filament\Cms\CurrentAdmin;
use App\Filament\Resources\CmsContents\CmsContentResource;
use App\Http\Controllers\Controller;
use App\Services\Cms\Actions\ImportReviewBundle;
use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Documents\FieldValidator;
use App\Services\Cms\Reviews\BundleValidator;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** The multipart form for the data of a market review, on an authenticated route of the Filament panel with CSRF. */
class AdminReviewImportController extends Controller
{
    public function __invoke(Request $request, FieldValidator $fields, ImportReviewBundle $import): RedirectResponse
    {
        [$valid, $errors] = $fields->validate(['month' => Field::month()], $request->only('month'));
        $files = [];
        foreach (BundleValidator::FILES as $number => $name) {
            $file = $request->file("files.{$number}");
            if ($file instanceof UploadedFile && $file->isValid()) {
                $files[$name] = $file->getContent();
            } else {
                $errors["files.{$name}"] = $file instanceof UploadedFile ? $file->getErrorMessage() : 'Valitse tiedosto.';
            }
        }
        if ($errors !== []) {
            return back()->withInput($request->only('month'))->withErrors($errors);
        }

        try {
            $result = $import->handle($valid['month'], $files, CurrentAdmin::actor());
        } catch (CmsException $exception) {
            return back()->withInput($request->only('month'))->withErrors($exception->fields);
        }

        Notification::make()->success()
            ->title($result['repeated'] ? 'Sama aineisto on jo tuotu' : 'Aineisto tuotu')
            ->body("Valitse se katsauksen kohdassa Aineisto. Tunnus: {$result['bundle']->id}")
            ->persistent()
            ->send();

        return redirect(CmsContentResource::getUrl());
    }
}
