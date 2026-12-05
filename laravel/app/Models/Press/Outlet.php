<?php

namespace App\Models\Press;

class Outlet extends PressModel
{
    protected $table = 'outlets';

    /** @var array<string, string> */
    public const TYPE_LABELS = [
        'national' => 'Valtakunnallinen',
        'regional' => 'Alueellinen',
        'trade' => 'Ammattilehti',
        'broadcast' => 'Radio ja tv',
        'other' => 'Muu',
    ];
}
