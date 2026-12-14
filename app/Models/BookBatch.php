<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookBatch extends Model
{
    protected $fillable = [
        'book_id',
        'batch_code',
        'procurement_date',
        'quantity',
        'supplier',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'procurement_date' => 'date',
            'quantity' => 'integer',
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BookItem::class);
    }
}
