<?php

namespace App\Services;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Sends rows as an .xlsx file one by one, so its size does not matter for the memory. */
class SheetDownload
{
    /** @param iterable<array<string, mixed>> $rows keyed by column title */
    public static function make(string $name, array $titles, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(fn () => self::write('php://output', $titles, $rows), $name,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function write(string $path, array $titles, iterable $rows): void
    {
        set_time_limit(300);
        $writer = new Writer();
        $writer->openToFile($path);
        $writer->addRow(self::row($titles));
        foreach ($rows as $row) {
            $writer->addRow(self::row($row));
        }
        $writer->close();
    }

    private static function row(array $values): Row
    {
        // Text stays text: a product called "=…" must not turn into a formula.
        return new Row(array_map(fn ($value) => is_string($value) ? new Cell\StringCell($value, null) : Cell::fromValue($value), array_values($values)));
    }
}
