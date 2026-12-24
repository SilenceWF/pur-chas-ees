<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class Document extends Model
{
    public const KINDS = ['quote', 'invoice', 'receipt', 'other'];

    protected $guarded = ['id'];

    protected $casts = ['doc_date' => 'date'];

    protected static function booted(): void
    {
        static::deleted(fn (Document $d) => Storage::disk('local')->delete($d->path));
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
