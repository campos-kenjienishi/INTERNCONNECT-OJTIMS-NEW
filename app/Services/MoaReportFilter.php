<?php

namespace App\Services;

use Illuminate\Support\Collection;

class MoaReportFilter
{
    public function apply(Collection $companies, string $status = ''): Collection
    {
        $validity = app(MoaValidityService::class);
        $rank = ['active' => 0, 'expiring_soon' => 1, 'expired' => 2, 'unknown' => 3];

        return $companies->map(function ($company) use ($validity) {
            $company->setAttribute('moa_validity', $validity->describe($company));
            return $company;
        })->filter(fn ($company) => $status === '' || $company->moa_validity['status'] === $status)
            ->sort(function ($first, $second) use ($rank) {
                return ($rank[$first->moa_validity['status']] <=> $rank[$second->moa_validity['status']])
                    ?: ($this->schoolYearStart($second->school_year) <=> $this->schoolYearStart($first->school_year))
                    ?: ($second->id <=> $first->id);
            })->values();
    }

    private function schoolYearStart(?string $schoolYear): int
    {
        if (!preg_match('/^(\d{4})\s*[-–—\/]\s*(\d{4})$/u', trim((string) $schoolYear), $parts)) {
            return 0;
        }
        $start = (int) $parts[1];
        return $start >= 2000 && $start <= 2200 && (int) $parts[2] === $start + 1 ? $start : 0;
    }
}
