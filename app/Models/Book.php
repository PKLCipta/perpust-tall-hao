<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Traits\LogsActivity;

class Book extends Model
{
    use LogsActivity;

    protected $fillable = [
        'category_id',
        'title',
        'author',
        'publisher',
        'publication_year',
        'stock',
        'description',
    ];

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

        $activity->description = $role . ' ' . $action .
            ' buku "' . $this->title . '"';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }
}
