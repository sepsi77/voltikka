<?php

namespace App\Models\Press;

/** SHA-256 of an erased person's name key (press-db people.name_hash). */
class SuppressedName extends PressModel
{
    protected $table = 'suppressed_names';

    protected $primaryKey = 'name_hash';

    protected $keyType = 'string';

    public $incrementing = false;
}
