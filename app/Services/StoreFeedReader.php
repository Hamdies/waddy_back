<?php

namespace App\Services;

use App\Support\AppClock;
use Illuminate\Support\Carbon;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Turns a grocer's file into clean rows. Knows nothing about our products.
 *
 * Columns are found by header name, in any order. The first grocer's file:
 * Store No | Barcode | Product Description | Final Price | Stock Availability | Original Price
 */
class StoreFeedReader
{
    private const COLUMNS = [
        'store_no' => ['store no', 'store number', 'branch', 'branch no'],
        'barcode' => ['barcode', 'bar code', 'ean', 'gtin'],
        'name' => ['product description', 'description', 'product name', 'name', 'item name'],
        'final' => ['final price', 'price after', 'price'],
        'stock' => ['stock availability', 'stock', 'quantity', 'qty', 'availability'],
        'original' => ['original price', 'price before'],
    ];

    private const REQUIRED = ['barcode', 'final', 'stock'];

    private const YES = ['yes', 'y', 'true', 'available', 'in stock', 'متوفر', 'متاح', 'نعم'];

    private const NO = ['no', 'n', 'false', 'unavailable', 'not available', 'out of stock', 'غير متوفر', 'غير متاح', 'نفد', 'نفذ', 'لا'];

    /**
     * @return array{error: ?string, rows: array<int, array>, issues: array<int, array>, total: int}
     */
    public static function read(string $path, string $extension): array
    {
        $extension = strtolower($extension);
        if ($extension === 'xlsx') {
            $reader = new XlsxReader();
        } elseif ($extension === 'csv') {
            $options = new CsvOptions();
            $options->FIELD_DELIMITER = self::delimiter($path);
            $reader = new CsvReader($options);
        } else {
            return self::rejected('Only .xlsx and .csv files can be read.');
        }

        try {
            $reader->open($path);
            $raw = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $line => $row) {
                    /** @var Row $row */
                    $raw[$line] = $row->toArray();
                }
                break; // first sheet only
            }
            $reader->close();
        } catch (\Throwable $e) {
            return self::rejected('The file could not be opened: ' . $e->getMessage());
        }

        return self::parse($raw);
    }

    /** @param array<int, array> $raw spreadsheet line number => cells */
    public static function parse(array $raw): array
    {
        $columns = null;
        foreach (array_slice($raw, 0, 10, true) as $line => $cells) {
            $found = self::columns($cells);
            if (!array_diff(self::REQUIRED, array_keys($found))) {
                $columns = $found;
                break;
            }
        }
        if ($columns === null) {
            return self::rejected('Could not find the Barcode, Final Price and Stock Availability columns.');
        }

        $rows = $issues = $seen = [];
        $total = 0;
        foreach ($raw as $number => $cells) {
            if ($number <= $line || trim(implode('', array_map(fn ($c) => is_scalar($c) ? (string) $c : '', $cells))) === '') {
                continue;
            }
            $total++;
            $cell = fn (string $key) => isset($columns[$key]) ? ($cells[$columns[$key]] ?? null) : null;
            $name = self::text($cell('name'));
            $issue = function (string $reason) use (&$issues, $number, $cell, $name) {
                $issues[] = ['line' => $number, 'barcode' => self::text($cell('barcode')), 'name' => $name, 'reason' => $reason];
            };

            $barcode = self::barcode($cell('barcode'));
            if ($barcode === null) {
                $issue('Barcode is missing or damaged');
                continue;
            }
            $final = self::number($cell('final'));
            if ($final === null || $final <= 0) {
                $issue('Final price is missing or zero');
                continue;
            }
            $originalText = self::text($cell('original'));
            $original = self::number($cell('original'));
            if ($original === null && $originalText !== '') {
                $issue('Original price is not a number; sold at the final price');
            }
            [$stock, $flag] = self::stock($cell('stock'));
            if ($stock === null && $flag === null) {
                $issue('Stock is missing or unreadable; stock left as it is');
            }

            $row = [
                'line' => $number,
                'store_no' => self::text($cell('store_no')),
                'barcode' => $barcode,
                'name' => mb_substr($name, 0, 250),
                'final' => round($final, 3),
                // Not above the final price = no offer.
                'original' => $original !== null && $original > $final ? round($original, 3) : null,
                'stock' => $stock,
                'available' => $flag,
            ];
            $rows[] = $row;
        }

        // The same barcode twice for one branch with different numbers: no way to know which is right.
        foreach ($rows as $i => $row) {
            $key = $row['store_no'] . '|' . $row['barcode'];
            $facts = [$row['final'], $row['original'], $row['stock'], $row['available']];
            if (!isset($seen[$key])) {
                $seen[$key] = ['facts' => $facts, 'index' => $i, 'conflict' => false];
                continue;
            }
            if ($seen[$key]['facts'] !== $facts) {
                $seen[$key]['conflict'] = true;
            }
            unset($rows[$i]);
        }
        foreach ($seen as $entry) {
            if ($entry['conflict']) {
                $row = $rows[$entry['index']];
                $issues[] = ['line' => $row['line'], 'barcode' => $row['barcode'], 'name' => $row['name'],
                    'reason' => 'Barcode appears more than once with different numbers'];
                unset($rows[$entry['index']]);
            }
        }

        return ['error' => null, 'rows' => array_values($rows), 'issues' => $issues, 'total' => $total];
    }

    /**
     * One spelling per barcode. Leading zeros go, because Excel drops them;
     * both sides of every comparison pass through here.
     */
    public static function barcode($value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = number_format($value, 0, '', '');
        }
        $text = self::digits(self::text($value));
        // "6.22E+12": the real digits are gone.
        if (preg_match('/^\d+([.,]\d+)?E\+?\d+$/i', $text)) {
            return null;
        }
        $text = preg_replace('/\.0+$/', '', $text);
        $text = ltrim(preg_replace('/[^0-9A-Za-z]/', '', $text), '0');

        return $text === '' || strlen($text) > 32 ? null : strtoupper($text);
    }

    /** "1,234.50", "12,5" and Arabic digits all read as numbers. */
    public static function number($value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $text = preg_replace('/\s|EGP|LE|ج\.?م\.?/iu', '', self::digits(self::text($value)));
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $text)) {
            $text = str_replace(',', '', $text);
        } else {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    /** @return array{0: ?int, 1: ?bool} quantity, or yes/no when the file only says that */
    private static function stock($value): array
    {
        if (is_bool($value)) {
            return [null, $value];
        }
        $number = self::number($value);
        if ($number !== null) {
            // Stock is whole units here: 3.5 kg counts as 3.
            return [max(0, (int) floor($number)), null];
        }
        $text = mb_strtolower(self::text($value));
        if (in_array($text, self::YES, true)) {
            return [null, true];
        }

        return [null, in_array($text, self::NO, true) ? false : null];
    }

    /** "Maadi_103_2026-12-24_10_17_08.xlsx" → that Cairo time, in the zone the DB stores. */
    public static function snapshotTime(string $fileName, Carbon $received): Carbon
    {
        $received = $received->copy()->setTimezone(AppClock::storageTimezone());
        if (!preg_match('/(\d{4})-(\d{2})-(\d{2})[_ T-](\d{2})[_:.-](\d{2})[_:.-](\d{2})/', $fileName, $m)
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || $m[4] > 23 || $m[5] > 59 || $m[6] > 59) {
            return $received;
        }
        $time = Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) $m[6], AppClock::timezone())
            ->setTimezone(AppClock::storageTimezone());

        // A till clock running ahead must not make every later file look old.
        return $time->gt($received) ? $received : $time;
    }

    private static function columns(array $cells): array
    {
        $headers = [];
        foreach ($cells as $i => $cell) {
            $text = str_replace("\u{FEFF}", '', self::text($cell));
            $headers[$i] = trim(preg_replace('/[\s_.]+/u', ' ', mb_strtolower($text)));
        }
        $found = [];
        foreach (self::COLUMNS as $key => $names) {
            foreach ($names as $name) {
                if (($i = array_search($name, $headers, true)) !== false) {
                    $found[$key] = $i;
                    break;
                }
            }
        }

        return $found;
    }

    private static function delimiter(string $path): string
    {
        $handle = @fopen($path, 'r');
        $first = $handle ? (string) fgets($handle) : '';
        if ($handle) {
            fclose($handle);
        }
        $counts = array_map(fn ($d) => substr_count($first, $d), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private static function text($value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function digits(string $text): string
    {
        return strtr($text, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',']);
    }

    private static function rejected(string $error): array
    {
        return ['error' => $error, 'rows' => [], 'issues' => [], 'total' => 0];
    }
}
