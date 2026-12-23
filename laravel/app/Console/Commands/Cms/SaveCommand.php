<?php

namespace App\Console\Commands\Cms;

use App\Models\Cms\CmsContent;
use App\Services\Cms\Actions\CreateContent;
use App\Services\Cms\Actions\SaveContent;
use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Field;

class SaveCommand extends CmsCommand
{
    public const ACCESS = self::WRITE;

    protected $signature = 'cms:save';

    protected $description = 'Create a CMS draft (with type) or save a new working revision (with id); never changes the public site';

    protected function fields(): array
    {
        return [
            'id' => Field::id()->optional()->note('Save this content. Leave it out to create a new one.'),
            'expected_version' => Field::integer(1, 4_294_967_295)->optional()->note('Required with id: the version that you read.'),
            'type' => Field::enum(CmsContent::TYPES)->optional()->note('Required without id.'),
            'request_id' => Field::pattern('[a-z0-9._:-]+', 64, 'lowercase a-z, digits and . _ : -')->optional()
                ->note('Only without id: the same request again, with the same value, returns the first result instead of a second draft.'),
            'document' => Field::document()->note('The complete document; see types and blocks in cms:schema.'),
        ];
    }

    protected function perform(array $request): array
    {
        $creates = ! isset($request['id']);
        $errors = [];
        foreach ($creates ? ['type'] : ['expected_version'] as $needed) {
            isset($request[$needed]) || $errors[$needed] = $creates ? 'Is required without id.' : 'Is required with id.';
        }
        foreach ($creates ? ['expected_version'] : ['type', 'request_id'] as $refused) {
            isset($request[$refused]) && $errors[$refused] = $creates ? 'Is allowed only with id.' : 'Is allowed only without id.';
        }
        if ($errors !== []) {
            throw CmsException::invalid($errors, 'The request is not valid.');
        }

        $actor = $this->actor($request);
        $result = $creates
            ? app(CreateContent::class)->handle($request['type'], $request['document'], $actor, $request['request_id'] ?? null)
            : app(SaveContent::class)->handle($request['id'], $request['document'], $request['expected_version'], $actor);

        return $result->toArray();
    }
}
