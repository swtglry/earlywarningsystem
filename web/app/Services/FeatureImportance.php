<?php

namespace App\Services;

/**
 * Membaca feature_importance.csv hasil training (notebook 03_train_rf.ipynb).
 * Format: baris pertama header  ,gini,permutation_PR_AUC  (kolom pertama = nama fitur).
 */
class FeatureImportance
{
    public static function path(): string
    {
        return function_exists('config')
            ? (string) config('ews.importance_path', storage_path('app/ews/feature_importance.csv'))
            : '';
    }

    /** @return array<int,array{fitur:string,label:string,gini:float,permutasi:float}>|null */
    public static function read(?string $path = null): ?array
    {
        $path ??= self::path();
        if ($path === '' || ! is_file($path)) {
            return null;
        }
        $lines = preg_split('/\r\n|\n|\r/', trim((string) file_get_contents($path)));
        if (count($lines) < 2) {
            return null;
        }
        array_shift($lines);                                   // header
        $rows = [];
        foreach ($lines as $line) {
            $c = str_getcsv($line);
            if (count($c) < 3 || $c[0] === '' || ! is_numeric($c[1]) || ! is_numeric($c[2])) {
                continue;
            }
            $rows[] = [
                'fitur' => $c[0],
                'label' => RiskExplainer::label($c[0]),
                'gini' => (float) $c[1],
                'permutasi' => (float) $c[2],
            ];
        }
        usort($rows, fn ($a, $b) => $b['gini'] <=> $a['gini']);

        return $rows ?: null;
    }

    /** Bobot Gini ternormalisasi (maks = 1) untuk RiskExplainer. */
    public static function weights(?array $rows): array
    {
        if (! $rows) {
            return [];
        }
        $max = max(array_column($rows, 'gini')) ?: 1.0;
        $w = [];
        foreach ($rows as $r) {
            $w[$r['fitur']] = $r['gini'] / $max;
        }

        return $w;
    }
}
