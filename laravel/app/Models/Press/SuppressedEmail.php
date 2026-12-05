<?php

namespace App\Models\Press;

/** An address that must never be used: the person asked not to be contacted, or was erased. */
class SuppressedEmail extends PressModel
{
    protected $table = 'suppression_list';

    protected $primaryKey = 'email';

    protected $keyType = 'string';

    public $incrementing = false;
}
