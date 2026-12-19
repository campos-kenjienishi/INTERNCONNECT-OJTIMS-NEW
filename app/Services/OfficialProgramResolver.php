<?php

namespace App\Services;

use App\Models\Courses;

class OfficialProgramResolver
{
    public function resolve(array $profile): array
    {
        $values = [];
        foreach (['program', 'course'] as $field) {
            $value = $profile[$field] ?? null;
            if (is_string($value)) {
                $values[] = $value;
            } elseif (is_array($value)) {
                foreach (['code', 'acronym', 'name', 'program', 'course'] as $key) {
                    if (is_string($value[$key] ?? null)) {
                        $values[] = $value[$key];
                    }
                }
            }
        }
        $values = array_values(array_unique(array_filter(array_map([$this, 'normalize'], $values))));
        $aliases = [
            'bspsych' => 'bspsy',
            'domt' => 'domt-lom',
            'diploma in office management technology' => 'domt-lom',
            'bachelor of science in education - english' => 'bsed-english',
            'bachelor of science in education - mathematics' => 'bsed-math',
            'bachelor of science in electronics and communications engineering' => 'bsece',
            'bachelor of science in business administration - marketing management' => 'bsba-mm',
            'bachelor of science in business administration - human resource management' => 'bsba-hrm',
        ];
        $courses = Courses::all();
        $aliasKeys = [];
        foreach ($aliases as $alias => $code) {
            $aliasKeys[$this->comparisonKey($alias)] = $code;
        }
        $matched = [];
        foreach ($values as $value) {
            $key = $this->comparisonKey($value);
            if ($key === '') {
                continue;
            }
            foreach ($courses as $course) {
                if ($value === $this->normalize($course->course) || $value === $this->normalize($course->acronym)
                    || $key === $this->comparisonKey($course->course) || $key === $this->comparisonKey($course->acronym)
                    || isset($aliasKeys[$key]) && $aliasKeys[$key] === $this->normalize($course->acronym)) {
                    $matched[$course->id] = $course;
                }
            }
        }
        if (count($matched) === 1) {
            return ['status' => 'matched', 'course' => reset($matched), 'message' => 'Mapped to the official PUPTAS-backed program.'];
        }
        return ['status' => $matched ? 'ambiguous' : 'unmapped', 'course' => null,
            'message' => $matched ? 'GuiSIS program values conflict. Ask the coordinator to verify the official PUPTAS program.'
                : 'No matching official program was found. Ask the coordinator to refresh the PUPTAS program list.'];
    }

    public function normalize(?string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value ?? '')));
    }

    private function comparisonKey(?string $value): string
    {
        $value = str_replace(["'", '’'], '', $this->normalize($value));
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_map(fn ($token) => $token === 'bachelors' ? 'bachelor' : $token, $tokens);
        $tokens = array_values(array_diff($tokens, ['of', 'in', 'major', 'with', 'specialization', 'the']));
        sort($tokens);
        return implode(' ', $tokens);
    }
}
