<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Str;

class MoaDuplicateCheck
{
    public function countMatches(string $companyName): int
    {
        $normalized = $this->normalize($companyName);
        if ($normalized === '') return 0;

        $count = 0;
        foreach (Company::select('company_name')->cursor() as $company) {
            if ($this->normalize((string) $company->company_name) === $normalized) $count++;
        }
        return $count;
    }

    private function normalize(string $name): string
    {
        $name = Str::lower(Str::ascii($name));
        $name = str_replace(['&', "'", '’'], [' and ', '', ''], $name);
        $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name);
        $aliases = ['corp' => 'corporation', 'inc' => 'incorporated', 'co' => 'company', 'ltd' => 'limited'];
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
        return implode(' ', array_map(fn ($word) => $aliases[$word] ?? $word, $words));
    }
}
