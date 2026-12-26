<?php

namespace App\Services;

use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Reads the first sheet of an .xlsx or .csv file row by row, so a file of any
 * size needs the same memory. Rows are keyed by column name in small letters
 * without spaces: "Category Id" and "CategoryId" are the same column.
 */
class SheetRows
{
    public const EXTENSIONS = ['xlsx', 'csv'];

    public function __construct(private string $path, private string $extension)
    {
    }

    /** @return string[] */
    public function columns(): array
    {
        foreach ($this->lines() as $cells) {
            return array_values(array_filter(array_map([self::class, 'key'], $cells), fn ($key) => $key !== ''));
        }

        return [];
    }

    /** @return \Generator<int, array<string, mixed>> line number in the file => row; empty lines are left out */
    public function rows(): \Generator
    {
        $columns = null;
        foreach ($this->lines() as $line => $cells) {
            if ($columns === null) {
                $columns = array_filter(array_map([self::class, 'key'], $cells), fn ($key) => $key !== '');
                continue;
            }
            $row = [];
            foreach ($columns as $i => $key) {
                $row[$key] = $cells[$i] ?? null;
            }
            if (array_filter($row, fn ($value) => $value !== null && $value !== '') !== []) {
                yield $line => $row;
            }
        }
    }

    public function count(): int
    {
        $count = 0;
        foreach ($this->rows() as $row) {
            $count++;
        }

        return $count;
    }

    private function lines(): \Generator
    {
        if ($this->extension === 'csv') {
            $options = new CsvOptions();
            $options->FIELD_DELIMITER = StoreFeedReader::delimiter($this->path);
            // Excel on an Arabic Windows saves "CSV" in its own alphabet, not in UTF-8.
            if (!$this->isUtf8()) {
                $options->ENCODING = 'Windows-1256';
            }
            $reader = new CsvReader($options);
        } else {
            $reader = new XlsxReader();
        }
        $reader->open($this->path);
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $number = 0;
                foreach ($sheet->getRowIterator() as $line => $row) {
                    $number = is_int($line) ? $line : $number + 1;
                    yield $number => self::values($row);
                }
                break;
            }
        } finally {
            $reader->close();
        }
    }

    private static function values(Row $row): array
    {
        $values = [];
        foreach ($row->getCells() as $i => $cell) {
            $value = $cell instanceof FormulaCell ? $cell->getComputedValue() : $cell->getValue();
            $values[$i] = is_string($value) ? trim($value) : $value;
        }

        return $values;
    }

    private static function key($name): string
    {
        $name = is_scalar($name) ? str_replace("\u{FEFF}", '', (string) $name) : '';

        return preg_replace('/[\s_.]+/u', '', mb_strtolower($name)) ?? '';
    }

    private function isUtf8(): bool
    {
        $handle = fopen($this->path, 'r');
        try {
            while (($line = fgets($handle)) !== false) {
                if (!mb_check_encoding($line, 'UTF-8')) {
                    return false;
                }
            }

            return true;
        } finally {
            fclose($handle);
        }
    }
}
