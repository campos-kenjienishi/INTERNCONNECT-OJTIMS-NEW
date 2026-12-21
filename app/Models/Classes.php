<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

class Classes extends Model
{
    use HasFactory;

    public function scopeNotArchived(Builder $query): Builder
    {
        return Schema::hasColumn($this->getTable(), 'archived_at')
            ? $query->whereNull('archived_at') : $query;
    }

    public function schedule()
    {
        return $this->belongsTo(Schedule::class, 'course', 'course');
    }
}
