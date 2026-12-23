<?php

namespace App\Services\Cms;

/** The closed list of CMS error codes. */
enum CmsError: string
{
    case InvalidRequest = 'invalid_request';
    case ValidationFailed = 'validation_failed';
    case VersionConflict = 'version_conflict';
    case NotFound = 'not_found';
    case AuthorityRequired = 'authority_required';
    case EnvironmentMismatch = 'environment_mismatch';
    case PathConflict = 'path_conflict';
    case ImpactChanged = 'impact_changed';
    case InternalError = 'internal_error';
}
