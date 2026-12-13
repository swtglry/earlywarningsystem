<?php

namespace Database\Seeders\Concerns;

trait ReadsCsv
{
    /** Baca CSV di database/seeders/data/ baris demi baris (hemat memori). */
    protected function csvRows(string $file): \Generator
    {
        $path = database_path('seeders/data/' . $file);
        if (! is_file($path)) {
            throw new \RuntimeException("File CSV tidak ditemukan: {$path}. Salin dari folder data Langkah 1.");
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, 0, ',', '"', '\\');
        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]); // buang BOM bila ada

        while (($row = fgetcsv($handle, 0, ',', '"', '\\')) !== false) {
            if ($row === [null]) {
                continue; // baris kosong
            }
            yield array_combine($header, $row);
        }
        fclose($handle);
    }

    protected function nullIfEmpty($value)
    {
        return ($value === '' || $value === null) ? null : $value;
    }
}
