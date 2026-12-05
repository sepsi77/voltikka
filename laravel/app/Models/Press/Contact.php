<?php

namespace App\Models\Press;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contact extends PressModel
{
    protected $table = 'contacts';

    /** @var array<string, string> */
    public const TYPE_LABELS = [
        'email' => 'Sähköposti',
        'author_page' => 'Kirjoittajasivu',
        'social' => 'Some-profiili',
        'phone' => 'Puhelin',
    ];

    /** A pattern-generated address is a guess and must never read as confirmed. */
    public const STATUS_LABELS = [
        'verified' => 'Vahvistettu',
        'found_on_page' => 'Löydetty sivulta',
        'pattern_generated' => 'Arvattu kaavasta, ei vahvistettu',
        'linked_from_outlet' => 'Linkitetty välineen sivulta',
    ];

    public function journalist(): BelongsTo
    {
        return $this->belongsTo(Journalist::class);
    }
}
