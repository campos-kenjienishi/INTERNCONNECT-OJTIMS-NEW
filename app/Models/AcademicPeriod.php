<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademicPeriod extends Model
{
    protected $fillable = ['year_start', 'year_end', 'semester', 'is_open', 'is_default'];

    protected $casts = ['year_start' => 'integer', 'year_end' => 'integer', 'is_open' => 'boolean', 'is_default' => 'boolean'];

    public function getLabelAttribute(): string
    {
        return $this->year_start . '–' . $this->year_end . ' / ' . $this->semester;
    }
}
