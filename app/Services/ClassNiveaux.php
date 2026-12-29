<?php

namespace App\Services;

use App\Models\Student;

class ClassNiveaux
{
    public static function all(): array
    {
        return Student::NIVEAUX_SCOLAIRES;
    }

    /** @return array<string, list<string>> */
    public static function groups(): array
    {
        $all = self::all();
        return [
            'Maternelle' => ['Maternelle'],
            'Primaire' => array_values(array_filter($all, fn ($n) => str_contains($n, 'primaire'))),
            'Collège' => array_values(array_filter($all, fn ($n) => str_contains($n, 'collège'))),
            'Lycée' => ['Tronc commun', '1ère bac', '2ème bac'],
            'Autre' => ['Non scolarisé'],
        ];
    }

    /** Level filter of a list: one level, a whole cycle (key of groups()), or "-" for students without a level. Null = no such level. */
    public static function filter(?string $value): ?array
    {
        if ($value === '-') return [null, ''];
        return self::groups()[$value] ?? (in_array($value, self::all(), true) ? [$value] : null);
    }

    public static function ordered(array $levels): array
    {
        $order = array_flip(self::all());
        $levels = array_values(array_unique(array_filter(array_map('strval', $levels), fn ($n) => $n !== '')));
        usort($levels, fn ($a, $b) => ($order[$a] ?? 999) <=> ($order[$b] ?? 999));

        return $levels;
    }

    /** Parse specific school years from classes.niveau; empty for broad categories. */
    public static function parseField(?string $niveau): array
    {
        $raw = trim((string) $niveau);
        if ($raw === '') {
            return [];
        }
        if (in_array($raw, self::all(), true)) {
            return [$raw];
        }
        if (self::isCategory($raw)) {
            return [];
        }

        $suffix = '';
        if (preg_match('/année primaire/u', $raw)) {
            $suffix = ' année primaire';
        } elseif (preg_match('/année collège/u', $raw)) {
            $suffix = ' année collège';
        }

        $out = [];
        foreach (preg_split('/\s*,\s*/u', $raw) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (in_array($part, self::all(), true)) {
                $out[] = $part;
                continue;
            }
            if ($suffix !== '' && in_array($part.$suffix, self::all(), true)) {
                $out[] = $part.$suffix;
                continue;
            }
            if ($suffix !== '' && preg_match('/^(1ère|2ème|3ème|4ème|5ème|6ème)(\s+année)?$/u', $part, $m)) {
                $cand = $m[1].$suffix;
                if (in_array($cand, self::all(), true)) {
                    $out[] = $cand;
                }
            }
        }

        return self::ordered($out);
    }

    public static function isCategory(?string $niveau): bool
    {
        return in_array(trim((string) $niveau), ['Maternelle', 'Primaire', 'Collège', 'Lycée', 'Formation'], true);
    }

    public static function categoryLevels(?string $niveau): array
    {
        return match (trim((string) $niveau)) {
            'Maternelle' => ['Maternelle'],
            'Primaire' => array_values(array_filter(self::all(), fn ($n) => str_contains($n, 'primaire'))),
            'Collège' => array_values(array_filter(self::all(), fn ($n) => str_contains($n, 'collège'))),
            'Lycée' => ['Tronc commun', '1ère bac', '2ème bac'],
            default => [],
        };
    }

    public static function summarize(array $levels): string
    {
        $levels = self::ordered($levels);
        if ($levels === []) {
            return '';
        }
        if (count($levels) === 1) {
            return $levels[0];
        }
        foreach ([' année primaire', ' année collège'] as $suffix) {
            if (count(array_filter($levels, fn ($n) => str_ends_with($n, ltrim($suffix)))) === count($levels)) {
                $shorts = array_map(fn ($n) => str_replace($suffix, '', $n), $levels);

                return implode(', ', $shorts).$suffix;
            }
        }

        return implode(', ', $levels);
    }

    /**
     * Prefill for an existing class: specific years from the niveau field,
     * union student levels; if the field is only a category, use student
     * levels when present, otherwise expand the category.
     */
    public static function suggested(?string $field, array $studentLevels): array
    {
        $fromField = self::parseField($field);
        $fromStudents = self::ordered($studentLevels);
        if ($fromField) {
            return self::ordered(array_merge($fromField, $fromStudents));
        }
        if ($fromStudents) {
            return $fromStudents;
        }

        return self::categoryLevels($field);
    }
}
