<?php

namespace App\Services;

use App\CentralLogics\Helpers;
use App\Jobs\ProcessItemImport;
use App\Models\Item;
use App\Models\ItemImport;
use App\Models\Store;
use App\Models\TempProduct;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Adds or changes many products from one file (VD-2).
 *
 * The file is read row by row and saved in small groups, each in its own short
 * transaction, so nothing stays locked and a run that stopped goes on where it
 * was. A row that cannot be saved is noted with its line and reason; the others
 * are saved.
 */
class ItemImportService
{
    public const MAX_KB = 20480;

    private const MAX_ROWS = 100000;

    private const GROUP = 250;

    /** Column in the file => column of the product. */
    private const COLUMNS = [
        'name' => 'name', 'description' => 'description', 'image' => 'image', 'images' => 'images', 'unitid' => 'unit_id',
        'stock' => 'stock', 'price' => 'price', 'discount' => 'discount', 'discounttype' => 'discount_type',
        'availabletimestarts' => 'available_time_starts', 'availabletimeends' => 'available_time_ends',
        'choiceoptions' => 'choice_options', 'addons' => 'add_ons', 'attributes' => 'attributes',
        'status' => 'status', 'veg' => 'veg', 'recommended' => 'recommended',
    ];

    public const EXPORT_TITLES = ['Id', 'Name', 'Description', 'Image', 'Images', 'CategoryId', 'SubCategoryId', 'UnitId', 'Stock', 'Price', 'Discount',
        'DiscountType', 'AvailableTimeStarts', 'AvailableTimeEnds', 'Variations', 'ChoiceOptions', 'AddOns', 'Attributes', 'StoreId', 'ModuleId', 'Status', 'Veg', 'Recommended'];

    private const JSON = ['images', 'variations', 'food_variations', 'choice_options', 'add_ons', 'attributes'];

    /** A store changes these without an approval everywhere else too. */
    private const NEVER_APPROVED = ['stock', 'status', 'recommended', 'unavailable_since', 'available_again_at'];

    /** Copied to the waiting copy, because approving it replaces all of them on the product. */
    private const TEMP_COLUMNS = ['name', 'description', 'image', 'images', 'store_id', 'module_id', 'unit_id', 'category_id', 'category_ids',
        'slug', 'variations', 'food_variations', 'add_ons', 'attributes', 'choice_options', 'price', 'tax', 'tax_type', 'discount', 'discount_type',
        'veg', 'recommended', 'organic', 'is_halal', 'status', 'stock', 'maximum_cart_quantity', 'available_time_starts', 'available_time_ends'];

    private const TEMP_LISTS = ['tag_ids' => ['item_tag', 'tag_id'], 'nutrition_ids' => ['item_nutrition', 'nutrition_id'],
        'allergy_ids' => ['allergy_item', 'allergy_id'], 'generic_ids' => ['item_generic_names', 'generic_name_id']];

    private Store $store;

    private string $variationsColumn;

    private bool $usesStock;

    private array $approval;

    /** @var array<int, int> category => its parent, 0 for a main category */
    private array $categories;

    private array $units;

    private array $addOns;

    /** How many more products the plan allows, and how many more may be on; null = no limit. */
    private ?int $roomToAdd;

    private ?int $roomToSwitchOn;

    // ------------------------------------------------------------------ start

    /** @return ?string why the file cannot be taken, as a message key; null when it can */
    public static function refusal(string $path, string $extension, string $action): ?string
    {
        try {
            $columns = (new SheetRows($path, $extension))->columns();
        } catch (\Throwable $e) {
            return 'import_wrong_format';
        }
        $needed = $action === 'import' ? ['name', 'categoryid', 'price'] : ['id'];
        if (array_diff($needed, $columns)) {
            return $action === 'import' ? 'import_needs_name_category_price' : 'import_needs_id';
        }

        return null;
    }

    public static function start(Store $store, UploadedFile $file, string $action): ItemImport
    {
        $folder = storage_path('app/item-imports');
        File::ensureDirectoryExists($folder, 0775);
        // The background run may be another user of the server, so tidying up is done here.
        foreach (File::files($folder) as $old) {
            if ($old->getMTime() < now()->subDays(7)->getTimestamp()) {
                @unlink($old->getPathname());
            }
        }
        $name = $store->id . '-' . Str::random(24) . '.' . strtolower($file->getClientOriginalExtension());
        $original = Str::limit($file->getClientOriginalName(), 200, '');
        $file->move($folder, $name);
        @chmod("$folder/$name", 0664);

        $import = ItemImport::create(['store_id' => $store->id, 'action' => $action, 'original_name' => $original, 'path' => $name, 'status' => 'queued']);
        ProcessItemImport::dispatch($import->id);

        return $import;
    }

    // -------------------------------------------------------------------- run

    public function process(ItemImport $import): void
    {
        $sheet = new SheetRows(storage_path('app/item-imports/' . $import->path), pathinfo($import->path, PATHINFO_EXTENSION));
        $this->prepare(Store::withoutGlobalScopes()->findOrFail($import->store_id));

        $total = $import->total ?? $sheet->count();
        if ($total > self::MAX_ROWS) {
            $import->update(['status' => 'failed', 'message' => 'import_too_many_rows', 'total' => $total, 'finished_at' => now()]);
            return;
        }
        $import->update(['status' => 'running', 'total' => $total]);

        $seen = 0;
        $group = [];
        foreach ($sheet->rows() as $line => $row) {
            if (++$seen <= $import->handled) {
                continue;
            }
            $group[$line] = $row;
            if (count($group) === self::GROUP) {
                $this->save($import, $group);
                $group = [];
            }
        }
        if ($group) {
            $this->save($import, $group);
        }

        if ($import->action === 'import' && $this->roomToAdd === 0) {
            // As after adding the last product the plan allows by hand.
            Store::withoutGlobalScopes()->where('id', $this->store->id)->update(['item_section' => 0]);
        }
        $import->update(['status' => 'done', 'finished_at' => now()]);
    }

    private function prepare(Store $store): void
    {
        $this->store = $store;
        $module = $store->module;
        $this->variationsColumn = $module->module_type === 'food' ? 'food_variations' : 'variations';
        $this->usesStock = (bool) config("module.{$module->module_type}.stock");
        $this->categories = DB::table('categories')->where('module_id', $store->module_id)
            ->where(fn ($q) => $q->whereNull('store_id')->orWhere('store_id', $store->id))
            ->pluck('parent_id', 'id')->map(fn ($parent) => (int) $parent)->all();
        $this->units = array_flip(DB::table('units')->pluck('id')->all());
        $this->addOns = array_flip(DB::table('add_ons')->where('store_id', $store->id)->pluck('id')->all());

        $rules = json_decode(DB::table('business_settings')->where('key', 'product_approval_datas')->value('value') ?? '', true) ?: [];
        $on = (bool) Helpers::get_mail_status('product_approval');
        $rule = fn (string $key) => $on && (int) ($rules[$key] ?? 0) === 1;
        $this->approval = ['new' => $rule('Add_new_product'), 'anything' => $rule('Update_anything_in_product_details'),
            'price' => $rule('Update_product_price'), 'variation' => $rule('Update_product_variation')];

        $this->roomToAdd = $this->roomToSwitchOn = null;
        $limit = $store->store_business_model === 'subscription' ? $store->store_sub?->max_product : null;
        if (is_numeric($limit) && $limit > 0) {
            $this->roomToAdd = max(0, (int) $limit - DB::table('items')->where('store_id', $store->id)->count());
            $this->roomToSwitchOn = max(0, (int) $limit - DB::table('items')->where('store_id', $store->id)->where('status', 1)->count());
        }
    }

    /** One group: everything in it is saved together with the progress, or nothing is. */
    private function save(ItemImport $import, array $rows): void
    {
        $room = [$this->roomToAdd, $this->roomToSwitchOn];
        $result = DB::transaction(function () use ($import, $rows, $room) {
            [$this->roomToAdd, $this->roomToSwitchOn] = $room; // the database may ask for a second try
            $result = $import->action === 'import' ? $this->add($rows) : $this->change($rows);
            $problems = $result['problems'];
            foreach ($problems as $i => $problem) {
                $problems[$i]['item_import_id'] = $import->id;
            }
            DB::table('item_import_problems')->insert($problems);
            $counts = ['handled' => count($rows), 'skipped' => count(array_unique(array_column(array_filter($problems, fn ($p) => $p['reason'] !== 'row_plan_limit_on'), 'line')))]
                + $result['counts'];
            DB::table('item_imports')->where('id', $import->id)->update(
                array_map(fn ($column) => DB::raw("`$column` + " . (int) $counts[$column]), array_combine(array_keys($counts), array_keys($counts)))
                + ['updated_at' => now()]
            );

            return $counts;
        }, 3);
        $import->forceFill(['handled' => $import->handled + $result['handled']])->syncOriginal();
    }

    // -------------------------------------------------------------------- add

    private function add(array $rows): array
    {
        $names = array_filter(array_map(fn ($row) => self::text($row['name'] ?? null), $rows), fn ($name) => $name !== '');
        // Same name, category and unit = the same product: sending a file twice must not add it twice.
        $known = [];
        foreach (DB::table('items')->where('store_id', $this->store->id)->whereIn('name', array_values(array_unique($names)))->get(['name', 'category_id', 'unit_id']) as $item) {
            $known[self::sameProduct($item->name, $item->category_id, $item->unit_id)] = true;
        }

        $problems = $images = [];
        $added = $waiting = 0;
        foreach ($rows as $line => $row) {
            $note = function (string $reason, $value = null) use (&$problems, $line, $row) {
                $problems[] = self::problem($line, $row['name'] ?? null, $reason, $value);
            };
            if ($this->roomToAdd === 0) {
                $note('row_plan_limit');
                continue;
            }
            try {
                $values = $this->read($row, null);
                foreach (['name', 'category_id', 'price'] as $needed) {
                    if (!isset($values[$needed])) {
                        throw new RowProblem('row_missing', ['name' => 'Name', 'category_id' => 'CategoryId', 'price' => 'Price'][$needed]);
                    }
                }
                $same = self::sameProduct($values['name'], $values['category_id'], $values['unit_id'] ?? null);
                if (isset($known[$same])) {
                    throw new RowProblem('row_already_exists');
                }
                $values += ['description' => '', 'image' => '', 'images' => '[]', 'unit_id' => null, 'stock' => 0, 'discount' => 0, 'discount_type' => 'percent',
                    'available_time_starts' => '00:00:00', 'available_time_ends' => '23:59:59', 'variations' => '[]', 'food_variations' => '[]',
                    'choice_options' => '[]', 'add_ons' => '[]', 'attributes' => '[]', 'status' => 1, 'veg' => 0, 'recommended' => 0];
                $values += ['store_id' => $this->store->id, 'module_id' => $this->store->module_id, 'is_approved' => $this->approval['new'] ? 0 : 1,
                    'slug' => (Str::limit(Str::slug($values['name']), 200, '') ?: 'item') . '-' . Str::lower(Str::random(8)),
                    'created_at' => now(), 'updated_at' => now()];
                $id = DB::table('items')->insertGetId($values);
            } catch (RowProblem $e) {
                $note($e->reason, $e->value);
                continue;
            } catch (QueryException $e) {
                $this->rethrowUnlessDataError($e);
                $note('row_not_accepted');
                continue;
            }
            $known[$same] = true;
            $added++;
            $this->roomToAdd = $this->roomToAdd === null ? null : $this->roomToAdd - 1;
            if ($values['image'] !== '') {
                $images[] = self::storageRow(Item::class, $id);
            }
            if ($this->approval['new']) {
                $waiting++;
                $copy = DB::table('temp_products')->insertGetId(['item_id' => $id, 'tag_ids' => '[]', 'nutrition_ids' => '[]', 'allergy_ids' => '[]', 'generic_ids' => '[]',
                    'created_at' => now(), 'updated_at' => now()] + array_intersect_key($values, array_flip(self::TEMP_COLUMNS)));
                if ($values['image'] !== '') {
                    $images[] = self::storageRow(TempProduct::class, $copy);
                }
            }
        }
        DB::table('storages')->insert($images);

        return ['counts' => ['added' => $added, 'for_approval' => $waiting], 'problems' => $problems];
    }

    // ----------------------------------------------------------------- change

    private function change(array $rows): array
    {
        $ids = array_filter(array_map(fn ($row) => self::id($row['id'] ?? null), $rows));
        $items = DB::table('items')->where('store_id', $this->store->id)->whereIn('id', array_values(array_unique($ids)))->get()->keyBy('id');

        $problems = $images = $forApproval = [];
        $updated = $unchanged = 0;
        foreach ($rows as $line => $row) {
            $item = $items->get($ids[$line] ?? 0);
            $note = function (string $reason, $value = null) use (&$problems, $line, $row, $item) {
                $problems[] = self::problem($line, self::text($row['name'] ?? null) ?: ($item->name ?? null), $reason, $value);
            };
            if (!$item) {
                $note('row_not_your_product', $row['id'] ?? null);
                continue;
            }
            try {
                $new = $this->read($row, $item);
            } catch (RowProblem $e) {
                $note($e->reason, $e->value);
                continue;
            }
            // A linked listing's name, photos and category are the catalogue's.
            $new = app(CatalogService::class)->withoutManagedContent($new, $item->catalog_product_id ?? null);
            $change = array_filter($new, fn ($value, $column) => !self::same($column, $value, $item->$column), ARRAY_FILTER_USE_BOTH);
            $change = $this->withStatus($change, $item, array_key_exists('status', $new), $note);
            if (!$change) {
                $unchanged++;
                continue;
            }

            $now = $change;
            $waits = array_diff_key($change, array_flip(self::NEVER_APPROVED));
            if ($waits && ($this->approval['anything'] || ($this->approval['price'] && isset($waits['price']))
                || ($this->approval['variation'] && isset($waits[$this->variationsColumn])))) {
                $now = array_diff_key($change, $waits);
            } else {
                $waits = [];
            }
            try {
                if ($now) {
                    DB::table('items')->where('id', $item->id)->where('store_id', $this->store->id)->update($now + ['updated_at' => now()]);
                }
                if ($waits) {
                    $forApproval[$item->id] = $this->waitingCopy((object) array_merge((array) $item, $change));
                }
            } catch (QueryException $e) {
                $this->rethrowUnlessDataError($e);
                $note('row_not_accepted');
                continue;
            }
            foreach (array_intersect_key($now, ['name' => 1, 'description' => 1]) as $key => $value) {
                // The same text saved again under a language would hide the change from customers.
                DB::table('translations')->whereIn('translationable_type', [Item::class, 'Item'])->where('translationable_id', $item->id)
                    ->where('key', $key)->where('value', $item->$key)->update(['value' => $value]);
            }
            if (!empty($now['image'])) {
                $images[$item->id] = self::storageRow(Item::class, $item->id);
            }
            $updated++;
            // A second row for the same product is compared with what this one saved.
            foreach ($now as $column => $value) {
                $item->$column = $value;
            }
        }
        if ($images) {
            DB::table('storages')->where('data_type', Item::class)->where('key', 'image')->whereIn('data_id', array_map('strval', array_keys($images)))->delete();
            DB::table('storages')->insert(array_values($images));
        }

        return ['counts' => ['updated' => $updated, 'unchanged' => $unchanged, 'for_approval' => count($forApproval)], 'problems' => $problems];
    }

    /** Keeps "on the menu" in step, with the rules of the app's stock count. */
    private function withStatus(array $change, object $item, bool $statusInFile, \Closure $note): array
    {
        if (!$statusInFile && $this->usesStock && isset($change['stock']) && json_decode($item->variations ?? '[]') == []) {
            if ($change['stock'] === 0 && (int) $item->status === 1) {
                $change['status'] = 0;
            } elseif ($change['stock'] > 0 && (int) $item->status === 0 && (int) $item->stock <= 0) {
                $change['status'] = 1;
            }
        }
        if (!isset($change['status'])) {
            return $change;
        }
        if ($change['status'] === 1) {
            if ($this->roomToSwitchOn === 0) {
                $note('row_plan_limit_on');
                unset($change['status']);

                return $change;
            }
            $this->roomToSwitchOn = $this->roomToSwitchOn === null ? null : $this->roomToSwitchOn - 1;
        } elseif ($this->roomToSwitchOn !== null) {
            $this->roomToSwitchOn++;
        }

        return $change + ['unavailable_since' => $change['status'] ? null : now(), 'available_again_at' => null];
    }

    /** Puts the product as the file wants it in the list the admin approves. */
    private function waitingCopy(object $wanted): int
    {
        $values = ['is_rejected' => 0, 'updated_at' => now()];
        foreach (self::TEMP_COLUMNS as $column) {
            $values[$column] = $wanted->$column ?? null;
        }
        foreach (self::TEMP_LISTS as $column => [$table, $key]) {
            $values[$column] = DB::table($table)->where('item_id', $wanted->id)->pluck($key)->toJson();
        }
        $copy = DB::table('temp_products')->where('item_id', $wanted->id)->where('store_id', $this->store->id)->value('id');
        if ($copy) {
            DB::table('temp_products')->where('id', $copy)->update($values);

            return $copy;
        }
        $copy = DB::table('temp_products')->insertGetId($values + ['item_id' => $wanted->id, 'created_at' => now()]);
        $again = function (string $table, array $where, array $as) {
            $rows = DB::table($table)->where($where)->get()->map(fn ($row) => array_merge(array_diff_key((array) $row, ['id' => 1]), $as));
            DB::table($table)->insert($rows->all());
        };
        $again('translations', ['translationable_type' => Item::class, 'translationable_id' => $wanted->id], ['translationable_type' => TempProduct::class, 'translationable_id' => $copy]);
        $again('taxables', ['taxable_type' => Item::class, 'taxable_id' => $wanted->id], ['taxable_type' => TempProduct::class, 'taxable_id' => $copy]);
        $again('pharmacy_item_details', ['item_id' => $wanted->id], ['item_id' => null, 'temp_product_id' => $copy]);
        $again('ecommerce_item_details', ['item_id' => $wanted->id], ['item_id' => null, 'temp_product_id' => $copy]);
        if ($wanted->image) {
            $again('storages', ['data_type' => Item::class, 'data_id' => (string) $wanted->id, 'key' => 'image'], ['data_type' => TempProduct::class, 'data_id' => (string) $copy]);
        }

        return $copy;
    }

    // ---------------------------------------------------------------- reading

    /**
     * The row as product columns. An empty cell is left out: a new product gets
     * the usual value, an existing one keeps what it has. Checks only what
     * differs from the product, so a store's own export always goes back in.
     *
     * @throws RowProblem
     */
    private function read(array $row, ?object $item): array
    {
        $new = [];
        foreach (self::COLUMNS as $from => $column) {
            $value = $row[$from] ?? null;
            if ($value !== null && $value !== '') {
                $new[$column] = $this->value($column, $value, $from, $item);
            }
        }
        if (($row['variations'] ?? null) !== null && $row['variations'] !== '') {
            $new[$this->variationsColumn] = $this->value($this->variationsColumn, $row['variations'], 'variations', $item);
        }
        $new += $this->category($row, $item);

        $final = fn (string $column) => $new[$column] ?? $item->$column ?? null;
        if (isset($new['price']) || isset($new['discount']) || isset($new['discount_type'])) {
            $changed = !$item || array_filter(['price', 'discount', 'discount_type'], fn ($c) => isset($new[$c]) && !self::same($c, $new[$c], $item->$c));
            $off = $final('discount_type') === 'amount' ? (float) $final('discount') : (float) $final('price') * (float) $final('discount') / 100;
            if ($changed && $final('price') !== null && $off > 0 && $off >= (float) $final('price')) {
                throw new RowProblem('row_discount_too_high', $final('discount'));
            }
        }
        if ((isset($new['available_time_starts']) || isset($new['available_time_ends']))
            && ($final('available_time_starts') ?? '00:00:00') > ($final('available_time_ends') ?? '23:59:59')
            && (!$item || !self::same('available_time_starts', $final('available_time_starts'), $item->available_time_starts) || !self::same('available_time_ends', $final('available_time_ends'), $item->available_time_ends))) {
            throw new RowProblem('row_wrong_times');
        }

        return $new;
    }

    private function value(string $column, $raw, string $from, ?object $item): mixed
    {
        $wrong = fn () => new RowProblem('row_wrong_value', $from . ': ' . self::text($raw));
        $unchanged = fn ($value) => $item && self::same($column, $value, $item->$column);

        if (in_array($column, self::JSON, true)) {
            $text = self::text($raw);
            $list = json_decode($text, true);
            if (!is_array($list)) {
                throw $wrong();
            }
            if ($unchanged($text)) {
                return $text;
            }
            if ($column === 'images') {
                foreach ($list as $image) {
                    self::imageName(is_array($image) ? ($image['img'] ?? '') : $image) ?? throw $wrong();
                }
            }
            if ($column === 'add_ons' && array_filter($list, fn ($id) => !is_scalar($id) || !isset($this->addOns[(int) $id]))) {
                throw new RowProblem('row_not_your_add_on', $text);
            }

            return $text;
        }

        switch ($column) {
            case 'name':
                $name = self::text($raw);
                if (mb_strlen($name) > 191 && !$unchanged($name)) {
                    throw new RowProblem('row_name_too_long');
                }

                return $name;
            case 'description':
                return self::text($raw);
            case 'image':
                $image = self::text($raw);

                return $unchanged($image) ? $image : (self::imageName($image) ?? throw new RowProblem('row_wrong_image', $image));
            case 'unit_id':
                $unit = self::id($raw) ?? throw $wrong();
                if (!isset($this->units[$unit]) && !$unchanged($unit)) {
                    throw new RowProblem('row_no_such_unit', $unit);
                }

                return $unit;
            case 'stock':
                $stock = StoreFeedReader::number($raw);
                if ($stock === null || $stock < 0 || $stock > 2000000000) {
                    throw $wrong();
                }

                return (int) floor($stock);
            case 'price':
            case 'discount':
                $number = StoreFeedReader::number($raw);
                $number = $number === null ? null : round($number, 2);
                if ($number === null || $number < 0 || $number > 999999999999.99 || ($column === 'price' && $number < 0.01 && !$unchanged($number))) {
                    throw $wrong();
                }

                return $number;
            case 'discount_type':
                $type = mb_strtolower(self::text($raw));

                return in_array($type, ['percent', 'amount'], true) ? $type : throw $wrong();
            case 'available_time_starts':
            case 'available_time_ends':
                return self::time($raw) ?? throw $wrong();
            default: // status, veg, recommended
                $word = is_bool($raw) ? ($raw ? 'yes' : 'no') : mb_strtolower(self::text($raw));

                return match (true) {
                    in_array($word, ['active', 'yes', '1', 'true'], true) => 1,
                    in_array($word, ['inactive', 'no', '0', 'false'], true) => 0,
                    default => throw $wrong(),
                };
        }
    }

    private function category(array $row, ?object $item): array
    {
        [$wasMain, $wasSub] = $item ? self::categoryPair($item) : [0, 0];
        $cell = function (string $key) use ($row) {
            $value = $row[$key] ?? null;
            if ($value === null || $value === '') {
                return null;
            }

            return self::text($value) === '0' ? 0 : (self::id($value) ?? throw new RowProblem('row_no_such_category', self::text($value)));
        };
        $main = $cell('categoryid') ?: $wasMain;
        $sub = $cell('subcategoryid') ?? ($main === $wasMain ? $wasSub : 0);
        if (!$main || ($item && $main === $wasMain && $sub === $wasSub)) {
            return [];
        }
        if (!isset($this->categories[$main])) {
            throw new RowProblem('row_no_such_category', $main);
        }
        if ($sub && ($this->categories[$sub] ?? null) !== $main) {
            throw new RowProblem('row_wrong_sub_category', $sub);
        }
        if (!$sub && $this->categories[$main]) {
            // A sub-category alone: its main category is known.
            [$main, $sub] = [$this->categories[$main], $main];
        }
        // The number is text, as the product page saves it: the customer app looks for it that way.
        $pair = [['id' => (string) $main, 'position' => 1]];
        if ($sub) {
            $pair[] = ['id' => (string) $sub, 'position' => 2];
        }

        return ['category_id' => $sub ?: $main, 'category_ids' => json_encode($pair)];
    }

    /** @return array{0: int, 1: int} main and sub-category, 0 for none; as in the export */
    public static function categoryPair(object $item): array
    {
        $saved = json_decode($item->category_ids ?? '[]', true) ?: [];

        return [(int) ($saved[0]['id'] ?? 0), (int) ($saved[1]['id'] ?? 0)];
    }

    // ----------------------------------------------------------------- export

    /** The store's products in the layout this service reads, one by one. */
    public static function export(\Illuminate\Database\Query\Builder $items, string $moduleType): \Generator
    {
        $variations = $moduleType === 'food' ? 'food_variations' : 'variations';
        // Excel holds 32,767 letters in a cell. A longer text stays empty, which means "keep it" on the way back.
        $fits = fn ($text) => mb_strlen((string) $text) > 32000 ? '' : (string) $text;
        foreach ($items->lazyById(1000) as $item) {
            [$main, $sub] = self::categoryPair($item);
            yield [
                'Id' => (int) $item->id, 'Name' => $fits($item->name), 'Description' => $fits($item->description),
                'Image' => (string) $item->image, 'Images' => $fits($item->images), 'CategoryId' => $main, 'SubCategoryId' => $sub,
                'UnitId' => $item->unit_id ? (int) $item->unit_id : '', 'Stock' => (int) $item->stock, 'Price' => (float) $item->price,
                'Discount' => (float) $item->discount, 'DiscountType' => $item->discount_type,
                'AvailableTimeStarts' => (string) $item->available_time_starts, 'AvailableTimeEnds' => (string) $item->available_time_ends,
                'Variations' => $fits($item->$variations), 'ChoiceOptions' => $fits($item->choice_options),
                'AddOns' => (string) $item->add_ons, 'Attributes' => (string) $item->attributes,
                'StoreId' => (int) $item->store_id, 'ModuleId' => (int) $item->module_id,
                'Status' => $item->status == 1 ? 'active' : 'inactive', 'Veg' => $item->veg == 1 ? 'yes' : 'no',
                'Recommended' => $item->recommended == 1 ? 'yes' : 'no',
            ];
        }
    }

    // ---------------------------------------------------------------- helpers

    private static function same(string $column, $new, $old): bool
    {
        if (in_array($column, self::JSON, true)) {
            return $new === $old || (json_decode($new ?? '', true) ?: []) == (json_decode($old ?? '', true) ?: []);
        }
        if (in_array($column, ['price', 'discount'], true)) {
            return $old !== null && round((float) $new, 2) === round((float) $old, 2);
        }
        if (is_int($new)) {
            return $old !== null && $new === (int) $old;
        }

        // Cells are trimmed when they are read.
        return (string) $new === trim((string) $old);
    }

    private static function sameProduct($name, $category, $unit): string
    {
        return mb_strtolower(trim((string) $name)) . '|' . (int) $category . '|' . (int) $unit;
    }

    private static function text($value): string
    {
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return number_format($value, 0, '', '');
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function id($value): ?int
    {
        $number = StoreFeedReader::number($value);

        return $number !== null && $number > 0 && floor($number) === $number && $number < 1e15 ? (int) $number : null;
    }

    private static function time($value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('H:i:s');
        }
        if ($value instanceof \DateInterval) {
            return $value->format('%H:%I:%S');
        }
        if (is_float($value) && $value >= 0 && $value < 1) {
            return gmdate('H:i:s', (int) round($value * 86400)); // how Excel keeps a time
        }
        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?\s*(am|pm)?$/i', self::text($value), $m)) {
            return null;
        }
        $hour = (int) $m[1];
        if ($half = strtolower($m[4] ?? '')) {
            $hour = $hour % 12 + ($half === 'pm' ? 12 : 0);
        }

        return sprintf('%02d:%02d:%02d', $hour, $m[2], ($m[3] ?? '') === '' ? 0 : $m[3]);
    }

    private static function imageName($name): ?string
    {
        return is_string($name) && preg_match('/^[^\/\\\\]{1,30}$/u', $name) ? $name : null;
    }

    private static function storageRow(string $type, int $id): array
    {
        return ['data_type' => $type, 'data_id' => (string) $id, 'key' => 'image', 'value' => Helpers::getDisk(), 'created_at' => now(), 'updated_at' => now()];
    }

    private static function problem(int $line, $product, string $reason, $value): array
    {
        return ['line' => $line, 'product' => Str::limit(self::text($product), 190), 'reason' => $reason, 'value' => $value === null ? null : Str::limit(self::text($value), 190)];
    }

    /** A value the database refuses is this row's problem; a lost connection or a lock is not. */
    private function rethrowUnlessDataError(QueryException $e): void
    {
        if (!in_array(substr((string) $e->getCode(), 0, 2), ['22', '23'], true)) {
            throw $e;
        }
    }
}
