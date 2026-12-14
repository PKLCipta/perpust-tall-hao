<?php

namespace App\Models;

use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'category_id',
        'title',
        'author',
        'publisher',
        'publication_year',
        'stock',
        'is_catalogued',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'is_catalogued' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function tapActivity(Activity $activity, string $eventName): void
    {
        $role = match (auth()->user()?->role) {
            'admin' => 'Admin',
            'petugas' => 'Petugas',
            'peminjam' => 'Peminjam',
            default => 'Sistem',
        };

        $action = match ($eventName) {
            'created' => 'menambahkan',
            'updated' => 'memperbarui data',
            'deleted' => 'menghapus',
            default => 'mengubah',
        };

        $activity->description = $role.' '.$action.' buku "'.$this->title.'"';
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<Loan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * @return HasMany<BookBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(BookBatch::class);
    }

    /**
     * @return HasMany<BookItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BookItem::class);
    }
}
