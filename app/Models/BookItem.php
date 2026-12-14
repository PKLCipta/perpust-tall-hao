<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookItem extends Model
{
    public const CONDITION_NEW = 'new';

    public const CONDITION_GOOD = 'good';

    public const CONDITION_LIGHTLY_DAMAGED = 'lightly_damaged';

    public const CONDITION_HEAVILY_DAMAGED = 'heavily_damaged';

    public const STATUS_AVAILABLE = 'available';

    public const STATUS_BORROWED = 'borrowed';

    public const STATUS_DAMAGED = 'damaged';

    public const STATUS_LOST = 'lost';

    protected $fillable = [
        'book_id',
        'book_batch_id',
        'barcode',
        'condition',
        'status',
        'notes',
    ];

    /**
     * @return BelongsTo<Book, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * @return BelongsTo<BookBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(BookBatch::class, 'book_batch_id');
    }

    /**
     * @return HasMany<LoanItem, $this>
     */
    public function loanItems(): HasMany
    {
        return $this->hasMany(LoanItem::class);
    }
}
