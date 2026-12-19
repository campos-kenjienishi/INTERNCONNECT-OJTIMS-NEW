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
                    ?: ($second->id <=> $first->id);
            })->values();
    }
}
