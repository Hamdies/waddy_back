<?php

namespace App\Services;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sends rows as an .xlsx or .csv file one by one, so its size does not matter for the memory. */
class SheetDownload
{
    /** @param iterable<array<string, mixed>> $rows keyed by column title */
    public static function make(string $name, array $titles, iterable $rows): StreamedResponse
    {
        $csv = str_ends_with($name, '.csv');

        return response()->streamDownload(fn () => self::write('php://output', $titles, $rows, $csv), $name,
            ['Content-Type' => $csv ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function write(string $path, array $titles, iterable $rows, bool $csv = false): void
    {
        set_time_limit(300);
        $writer = $csv ? new CsvWriter() : new Writer();
        $writer->openToFile($path);
        $writer->addRow(self::row($titles, $csv));
        foreach ($rows as $row) {
            $writer->addRow(self::row($row, $csv));
        }
        $writer->close();
    }

    private static function row(array $values, bool $csv): Row
    {
        // Text stays text: a product called "=…" must not turn into a formula.
        if ($csv) {
            $values = array_map(fn ($value) => is_string($value) && preg_match('/^[=@\t\r]/', $value) ? "'$value" : $value, $values);
        }
        return new Row(array_map(fn ($value) => is_string($value) ? new Cell\StringCell($value, null) : Cell::fromValue($value), array_values($values)));
    }
}
