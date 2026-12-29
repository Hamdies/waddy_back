<?php

namespace App\Services\AdminPanel;

use App\CentralLogics\Helpers;
use App\Models\AddOn;
use App\Models\AddonCategory;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Cuisine;
use App\Models\Store;
use App\Models\Translation;
use App\Models\Unit;
use App\Scopes\StoreScope;
use App\Services\SheetRows;
use App\Services\StoreAddonGroupService;
use App\Support\ProducePreference;
use App\Support\StoreWords;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\TaxModule\Entities\SystemTaxSetup;
use Modules\TaxModule\Entities\Taxable;

/**
 * The lists that stores and products choose from (AD-5): categories, store types, add-ons, add-on groups, units, options.
 * They differ only in the fields they have, so they share one page, one way of saving and one file.
 */
class WordList
{
    public const PER_PAGE = 50;
    public const MAX_ROWS = 5000;

    /** right: who may open it. fields: what the form asks besides both names. kinds: kinds of store it exists for, [] = for all at once. */
    public const LISTS = [
        'categories' => ['model' => Category::class, 'right' => 'category', 'folder' => 'category/', 'kinds' => ['food', 'grocery'], 'fields' => ['image', 'parent', 'priority', 'ask', 'taxes'], 'on' => true, 'max' => 100, 'upload' => true],
        'types' => ['model' => Cuisine::class, 'right' => 'category', 'folder' => 'cuisine/', 'kinds' => [], 'fields' => ['image', 'kind', 'order'], 'on' => true, 'max' => 191],
        'addons' => ['model' => AddOn::class, 'right' => 'addon', 'kinds' => [], 'fields' => ['store', 'price', 'group', 'taxes'], 'on' => true, 'max' => 191, 'upload' => true],
        'addon-groups' => ['model' => AddonCategory::class, 'right' => 'addon', 'kinds' => ['food'], 'fields' => ['taxes'], 'on' => true, 'max' => 191],
        'units' => ['model' => Unit::class, 'right' => 'unit', 'kinds' => [], 'fields' => [], 'max' => 60, 'name' => 'unit'],
        'options' => ['model' => Attribute::class, 'right' => 'attribute', 'kinds' => [], 'fields' => [], 'max' => 100],
    ];

    /** Supermarkets are found by this name of their store type (Helpers::supermarketStoreIds), so it stays. */
    private const KEPT_TYPE = 'Supermarkets';

    public readonly array $about;

    public function __construct(public readonly string $list)
    {
        abort_unless(isset(self::LISTS[$list]), 404);
        $this->about = self::LISTS[$list] + ['name' => 'name', 'on' => false, 'upload' => false, 'folder' => null];
    }

    public function has(string $field): bool
    {
        return in_array($field, $this->about['fields'], true) && ($field !== 'taxes' || $this->taxes()->isNotEmpty());
    }

    /** The kinds of store this list is kept apart for: module id => its name. Empty when all are on one page. */
    public function kinds(): Collection
    {
        return StoreDesk::kinds()->whereIn('module_type', $this->about['kinds'])->mapWithKeys(fn ($module) => [$module->id => $module->module_name]);
    }

    // ----------------------------------------------------------------- reading

    /** Everything the signed-in person may see and change on this list, with its names in both languages. */
    public function query(): Builder
    {
        $query = $this->about['model']::query()->withoutGlobalScopes(['translate', StoreScope::class])->with(['translations' => fn ($q) => $q->withoutGlobalScopes()]);

        return match ($this->list) {
            // What one store made for itself belongs to its zone.
            'categories' => $query->where(fn ($q) => $q->whereNull('store_id')->orWhereHas('store'))->with('store')->withCount(['childes' => fn ($q) => $q->withoutGlobalScopes()]),
            'types' => $query->withCount(['stores' => fn ($q) => $q->withoutGlobalScopes()]),
            'addons' => $query->whereHas('store')->with('store'),
            'addon-groups' => $query->shared(),
            default => $query,
        };
    }

    /** @param  array{kind: ?int, typed: string, own: bool, store: ?int}  $with */
    public function filtered(array $with): Builder
    {
        $name = $this->about['name'];
        $like = '%' . addcslashes($with['typed'], '%_\\') . '%';
        $table = $this->query()->getModel()->getTable();

        return $this->query()
            ->when($with['kind'] && $this->about['kinds'], fn ($q) => $q->where("$table.module_id", $with['kind']))
            ->when($this->list === 'categories', fn ($q) => $with['own'] ? $q->whereNotNull("$table.store_id") : $q->whereNull("$table.store_id"))
            ->when($with['store'] && in_array($this->list, ['addons', 'categories'], true), fn ($q) => $q->where("$table.store_id", $with['store']))
            ->when($with['typed'] !== '', fn ($q) => $q->where(fn ($q) => $q->where("$table.$name", 'like', $like)
                ->orWhereIn("$table.id", DB::table('translations')->select('translationable_id')->where('translationable_type', $this->about['model'])->where('key', $name)->where('value', 'like', $like))));
    }

    /** Shared categories come whole, as a tree; the lists that can grow come in pages. */
    public function page(array $with): Collection|LengthAwarePaginator
    {
        $query = $this->filtered($with);
        if ($this->list === 'categories' && !$with['own']) {
            return self::tree($query->orderByDesc('priority')->orderBy('name')->get());
        }

        return match ($this->list) {
            'types' => $query->orderByDesc('priority')->orderBy('name')->get(),
            'categories', 'addons' => $query->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
            default => $query->orderBy($this->about['name'])->get(),
        };
    }

    /** Each main category followed by its own. What was found without its main category stands by itself. */
    private static function tree(Collection $rows): Collection
    {
        $under = $rows->groupBy(fn ($row) => $row->parent_id && $rows->contains('id', $row->parent_id) ? $row->parent_id : 0);

        return ($under[0] ?? collect())->flatMap(fn ($main) => [$main, ...($under[$main->id] ?? [])]);
    }

    /** @return array{en: string, ar: string} */
    public function names(Model $row): array
    {
        $kept = $row->translations->where('key', $this->about['name'])->pluck('value', 'locale');
        $first = (string) $row->getRawOriginal($this->about['name']);
        $language = preg_match('/\p{Arabic}/u', $first) ? 'ar' : 'en';

        return ['en' => (string) ($kept['en'] ?? ($language === 'en' ? $first : '')), 'ar' => (string) ($kept['ar'] ?? ($language === 'ar' ? $first : ''))];
    }

    /** The name in the reader's language, and the other one when it is there and differs. */
    public function called(Model $row): array
    {
        $names = $this->names($row);
        [$mine, $other] = app()->getLocale() === 'ar' ? [$names['ar'], $names['en']] : [$names['en'], $names['ar']];

        return $mine === '' ? [$other, null] : [$mine, $other === $mine ? '' : $other];
    }

    /** How many products or stores use each of these: id => count. A main category counts what is under it too. */
    public function used(iterable $rows): Collection
    {
        $rows = collect($rows);
        $ids = $rows->pluck('id');
        $many = fn (string $column) => DB::table('items')->whereIn($column, $ids)->groupBy($column)->selectRaw("$column as id, COUNT(*) as many")->pluck('many', 'id')->map(intval(...));
        switch ($this->list) {
            case 'categories':
                $own = $many('category_id');
                $under = DB::table('items')->join('categories', 'categories.id', '=', 'items.category_id')->whereIn('categories.parent_id', $ids)
                    ->groupBy('categories.parent_id')->selectRaw('categories.parent_id as id, COUNT(*) as many')->pluck('many', 'id');

                return $ids->mapWithKeys(fn ($id) => [$id => ($own[$id] ?? 0) + (int) ($under[$id] ?? 0)]);
            case 'types':
                return $rows->pluck('stores_count', 'id');
            case 'units':
                return $many('unit_id');
            case 'addon-groups':
                return DB::table('add_ons')->whereIn('addon_category_id', $ids)->groupBy('addon_category_id')->selectRaw('addon_category_id as id, COUNT(*) as many')->pluck('many', 'id')->map(intval(...));
            case 'options':
                // Products keep their options as a short list of numbers; few different lists exist.
                $used = [];
                foreach (DB::table('items')->whereNotNull('attributes')->where('attributes', '!=', '[]')->groupBy('attributes')->selectRaw('attributes, COUNT(*) as many')->pluck('many', 'attributes') as $list => $count) {
                    foreach (array_unique(array_map(intval(...), (array) json_decode($list, true))) as $id) {
                        $used[$id] = ($used[$id] ?? 0) + $count;
                    }
                }

                return collect($used);
            default:
                return collect();
        }
    }

    /** Main categories of a kind, to put another one under. */
    public function parents(?int $kind): Collection
    {
        return (new self('categories'))->query()->whereNull('store_id')->where('parent_id', 0)->where('module_id', $kind)->orderBy('name')->get();
    }

    /** @return Collection<int, string> the groups an add-on can be in: Waddy's, and the ones that stores made for these add-ons */
    public function groups(iterable $addons): Collection
    {
        $groups = new self('addon-groups');

        return AddonCategory::withoutGlobalScope('translate')->with(['translations' => fn ($q) => $q->withoutGlobalScopes()])
            ->where(fn ($q) => $q->where(fn ($q) => $q->shared()->where('status', 1))->orWhereIn('id', collect($addons)->pluck('addon_category_id')->filter()->unique()))
            ->orderByRaw('store_id IS NOT NULL')->orderBy('name')->get()->mapWithKeys(fn ($group) => [$group->id => $groups->called($group)[0]]);
    }

    /** Stores that can have their own entry here, by name. */
    public function stores(?int $kind = null): Collection
    {
        $kinds = $this->list === 'addons' ? StoreDesk::kinds()->filter(fn ($module) => config("module.$module->module_type.add_on"))->pluck('id') : [$kind];

        return StoreDesk::joined()->whereIn('module_id', $kinds)->get(['id', 'name', 'module_id'])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /** The taxes that can be put on this list, when taxes are set up that way. */
    public function taxes(): Collection
    {
        $kept = request()->attributes;
        if (!$kept->has('wd-list-taxes')) {
            $kept->set('wd-list-taxes', Helpers::getTaxSystemType());
        }
        $setup = $kept->get('wd-list-taxes');

        return collect($setup[$this->list === 'addons' ? 'productWiseTax' : 'categoryWiseTax'] ? $setup['taxVats'] : []);
    }

    // ---------------------------------------------------------------- changing

    public function find(int $id): Model
    {
        return $this->query()->findOrFail($id);
    }

    /**
     * A new entry, or a change to one. Says what is wrong with a WordListError. Fields that were not sent stay as they are.
     *
     * @param  array<string, mixed>  $said  en, ar, kind, parent, store, price, group, priority, on, ask, taxes
     */
    public function save(?Model $row, array $said, ?UploadedFile $image = null): Model
    {
        $new = !$row;
        $row ??= new $this->about['model']();
        $names = $new ? ['en' => '', 'ar' => ''] : $this->names($row);
        foreach (['en', 'ar'] as $language) {
            if (array_key_exists($language, $said)) {
                $names[$language] = trim((string) $said[$language]);
            }
            if (mb_strlen($names[$language]) > $this->about['max']) {
                throw new WordListError(__('admin.word_long', ['max' => $this->about['max']]), $language);
            }
        }
        if ($names['en'] === '' && $names['ar'] === '') {
            throw new WordListError(__('admin.word_name_missing'), 'en');
        }
        match ($this->list) {
            'categories' => $this->category($row, $said, $new, $image),
            'types' => $this->type($row, $said),
            'addons' => $this->addon($row, $said, $new),
            'addon-groups' => $new && $row->module_id = $this->kind($said),
            default => null,
        };
        $this->once($row, $names);
        if ($this->about['on'] && ($new || array_key_exists('on', $said))) {
            $row->status = (int) (bool) ($said['on'] ?? true);
        }

        DB::transaction(function () use ($row, $names, $said, $image, $new) {
            $first = $row->getRawOriginal('name');
            if ($image && $this->about['folder']) {
                $row->image = $new || in_array((string) $row->image, ['', 'def.png'], true) ? Helpers::upload($this->about['folder'], 'png', $image) : Helpers::update($this->about['folder'], $row->image, 'png', $image);
            }
            if ($new) { // the words need its number
                $row->{$this->about['name']} = $names['en'] !== '' ? $names['en'] : $names['ar'];
                $row->save();
            }
            StoreWords::write($row, $this->about['name'], $names);
            if ($this->list === 'types' && $first === self::KEPT_TYPE) {
                $row->name = $first;
            }
            $row->save();
            if (isset($said['taxes']) && $this->has('taxes') && ($this->list !== 'categories' || !$row->parent_id)) {
                $this->tax($row, $said['taxes']);
            }
        });

        return $row->unsetRelation('translations');
    }

    private function category(Category $row, array $said, bool $new, ?UploadedFile $image): void
    {
        $store = (int) ($said['store'] ?? 0);
        if ($new && $store) { // a store's own is always a main one, a name without a picture
            $store = StoreDesk::joined()->find($store) ?? throw new WordListError(__('admin.word_store_missing'), 'store');
            $row->fill(['store_id' => $store->id, 'module_id' => $store->module_id, 'parent_id' => 0]);
        } elseif (!$row->store_id && ($new || array_key_exists('parent', $said))) {
            $parent = (int) ($said['parent'] ?? 0);
            if ($parent) {
                $main = Category::where('parent_id', 0)->whereNull('store_id')->find($parent);
                if (!$main || $main->id === $row->id) {
                    throw new WordListError(__('admin.word_parent_wrong'), 'parent');
                }
            }
            if (!$new && $parent !== (int) $row->parent_id) {
                // Products keep the numbers of both levels.
                if ($row->childes_count || DB::table('items')->where('category_id', $row->id)->exists()) {
                    throw new WordListError(__('admin.word_parent_used'), 'parent');
                }
            }
            $row->parent_id = $parent;
            $row->module_id = $parent ? $main->module_id : ($new ? $this->kind($said) : $row->module_id);
        }
        if ($new && !$row->store_id && !$row->parent_id && !$image && empty($said['file'])) {
            throw new WordListError(__('admin.word_picture_missing'), 'image');
        }
        $row->position = $row->parent_id ? 1 : 0; // how deep it is, not an order
        if ($new || array_key_exists('priority', $said)) {
            $row->priority = max(0, min(2, (int) ($said['priority'] ?? 0)));
        }
        if (array_key_exists('ask', $said)) {
            $row->prep_option = ProducePreference::isOption($said['ask']) ? $said['ask'] : null;
        }
    }

    private function type(Cuisine $row, array $said): void
    {
        if (array_key_exists('kind', $said) && (int) $said['kind'] !== (int) $row->module_id) {
            $row->module_id = $said['kind'] ? $this->kind($said) : null;
        }
        $row->priority = max(0, min(9999, (int) ($said['order'] ?? $row->priority)));
    }

    private function addon(AddOn $row, array $said, bool $new): void
    {
        if ($new) { // it stays with its store: products of the store offer it
            $row->store_id = $this->stores()->firstWhere('id', (int) ($said['store'] ?? 0))?->id ?? throw new WordListError(__('admin.word_store_missing'), 'store');
        }
        if ($new || array_key_exists('price', $said)) {
            $price = str_replace(',', '', (string) ($said['price'] ?? ''));
            if (!is_numeric($price) || $price < 0 || $price > 999999999) {
                throw new WordListError(__('admin.word_price_wrong'), 'price');
            }
            $row->price = $price;
        }
        if (array_key_exists('group', $said) && (int) $said['group'] !== (int) $row->addon_category_id) {
            if ($said['group'] && !AddonCategory::where(fn ($q) => $q->whereNull('store_id')->orWhere('store_id', $row->store_id))->whereKey((int) $said['group'])->exists()) {
                throw new WordListError(__('admin.word_group_wrong'), 'group');
            }
            $row->addon_category_id = $said['group'] ? (int) $said['group'] : null;
        }
    }

    private function kind(array $said): int
    {
        $kinds = $this->about['kinds'] ? $this->kinds()->keys() : StoreDesk::kinds()->pluck('id');

        return $kinds->contains((int) ($said['kind'] ?? 0)) ? (int) $said['kind'] : throw new WordListError(__('admin.word_kind_missing'), 'kind');
    }

    /** Units, options and store types are chosen by name, so a name is there once. */
    private function once(Model $row, array $names): void
    {
        if (!in_array($this->list, ['units', 'options', 'types'], true)) {
            return;
        }
        $same = $this->about['model']::withoutGlobalScopes()->where($this->about['name'], $names['en'] !== '' ? $names['en'] : $names['ar'])->when($row->exists, fn ($q) => $q->whereKeyNot($row->id))
            ->when($this->list === 'types', fn ($q) => $q->where('module_id', $row->module_id))->exists();
        if ($same) {
            throw new WordListError(__('admin.word_twice'), $names['en'] !== '' ? 'en' : 'ar');
        }
    }

    private function tax(Model $row, array $taxes): void
    {
        $taxes = $this->taxes()->pluck('id')->intersect(array_map(intval(...), $taxes))->sort()->values();
        if ($row->taxVats()->pluck('tax_id')->map(intval(...))->sort()->values()->all() === $taxes->all()) {
            return;
        }
        $setup = SystemTaxSetup::where('is_active', 1)->where('is_default', 1)->where('tax_payer', 'vendor')->value('id');
        $row->taxVats()->delete();
        foreach ($taxes as $tax) {
            Taxable::create(['taxable_type' => $row::class, 'taxable_id' => $row->id, 'system_tax_setup_id' => $setup, 'tax_id' => $tax]);
        }
    }

    /** Why this entry cannot be deleted now, or null when it can. */
    public function held(Model $row, int $used): ?string
    {
        return match (true) {
            $this->list === 'categories' && $row->childes_count > 0 => trans_choice('admin.word_has_under', $row->childes_count, ['count' => $row->childes_count]),
            $this->list === 'types' && $row->getRawOriginal('name') === self::KEPT_TYPE => __('admin.word_kept'),
            $this->list === 'types', $used === 0 => null,
            $this->list === 'addon-groups' => trans_choice('admin.word_has_addons', $used, ['count' => $used]),
            default => trans_choice('admin.word_has_products', $used, ['count' => $used]),
        };
    }

    public function delete(Model $row): void
    {
        if ($why = $this->held($row, (int) ($this->used([$row])[$row->id] ?? 0))) {
            throw new WordListError($why);
        }
        $column = ['categories' => 'category_id', 'units' => 'unit_id'][$this->list] ?? null;
        if ($column && DB::table('catalog_products')->where($column, $row->id)->exists()) {
            throw new WordListError(__('admin.word_in_catalogue'));
        }
        if ($this->list === 'addons') {
            DB::transaction(fn () => StoreAddonGroupService::deleteAddons(Store::withoutGlobalScopes()->findOrFail($row->store_id), collect([$row->id])));

            return;
        }
        DB::transaction(function () use ($row) {
            Translation::where('translationable_type', $row::class)->where('translationable_id', $row->id)->delete();
            if (method_exists($row, 'taxVats')) {
                $row->taxVats()->delete();
            }
            $row->delete();
        });
        if ($this->about['folder'] && !in_array((string) $row->image, ['', 'def.png'], true)) {
            Helpers::check_and_delete($this->about['folder'], $row->image);
        }
    }

    // ------------------------------------------------------------------- files

    /** The file's columns. Names of columns stay English so that the same file can be sent back. */
    public function columns(): array
    {
        return match ($this->list) {
            'categories' => ['Id', 'Name', 'Name Arabic', 'Parent Id', 'Image', 'Priority', 'Status', 'Store', 'Products'],
            'types' => ['Id', 'Name', 'Name Arabic', 'Kind', 'Priority', 'Status', 'Stores'],
            'addons' => ['Id', 'Name', 'Name Arabic', 'Price', 'Store Id', 'Store', 'Group Id', 'Status'],
            'addon-groups' => ['Id', 'Name', 'Name Arabic', 'Status', 'Add-ons'],
            default => ['Id', 'Name', 'Name Arabic', 'Products'],
        };
    }

    public function rows(array $with): \Generator
    {
        $status = fn ($row) => $row->status ? 'active' : 'inactive';
        foreach ($this->filtered($with)->orderBy('id')->lazyById(500)->chunk(500) as $rows) {
            $used = $this->used($rows->collect());
            foreach ($rows as $row) {
                $names = array_values($this->names($row));
                $many = (int) ($used[$row->id] ?? 0);
                yield [$row->id, ...$names, ...match ($this->list) {
                    'categories' => [$row->parent_id, (string) $row->image, $row->priority, $status($row), (string) $row->store?->name, $many],
                    'types' => [$row->module_id ? StoreDesk::kind($row->module_id) : '', $row->priority, $status($row), $many],
                    'addons' => [(float) $row->price, $row->store_id, (string) $row->store?->name, $row->addon_category_id ?? '', $status($row)],
                    'addon-groups' => [$status($row), $many],
                    default => [$many],
                }];
            }
        }
    }

    /**
     * Saves a filled-in file: rows with an Id change that entry, rows without one add it. Either all of it or nothing.
     * The files of the old pages have fewer columns and work too.
     *
     * @return array{added: int, changed: int}
     */
    public function upload(string $path, string $extension, ?int $kind): array
    {
        $sheet = new SheetRows($path, $extension);
        $columns = $sheet->columns();
        if (!in_array('name', $columns, true) || ($this->list === 'addons' && !array_intersect(['storeid', 'id'], $columns))) {
            throw new WordListError(__('admin.word_file_columns', ['columns' => implode(', ', $this->columns())]));
        }
        $from = ['name' => 'en', 'namearabic' => 'ar', 'priority' => 'priority', 'price' => 'price', 'storeid' => 'store', 'groupid' => 'group', 'parentid' => 'parent'];
        $done = ['added' => 0, 'changed' => 0];
        $wrong = [];
        DB::beginTransaction();
        try {
            foreach ($sheet->rows() as $line => $cells) {
                if (array_sum($done) + count($wrong) >= self::MAX_ROWS) {
                    throw new WordListError(__('admin.word_file_long', ['max' => number_format(self::MAX_ROWS)]));
                }
                $said = ['kind' => $kind, 'file' => true];
                foreach ($from as $column => $field) {
                    if (array_key_exists($column, $cells)) {
                        $said[$field] = is_scalar($cells[$column]) ? $cells[$column] : null;
                    }
                }
                if (array_key_exists('status', $cells)) {
                    $said['on'] = in_array(mb_strtolower((string) $cells['status']), ['active', '1', 'yes', 'on', 'نعم'], true);
                }
                $id = (int) ($cells['id'] ?? 0);
                $row = $id ? $this->query()->find($id) : null;
                try {
                    if ($id && !$row) {
                        throw new WordListError(__('admin.word_file_unknown', ['id' => $id]));
                    }
                    if ($this->list === 'categories') {
                        // A column "Store Id" in this file is somebody's own addition; the store of an entry does not change here.
                        unset($said['store']);
                        if (!$id && preg_match('/^[\w-]+\.\w{3,4}$/', (string) ($cells['image'] ?? ''))) {
                            $row = null;
                            $said['picture'] = $cells['image'];
                        }
                    }
                    $saved = $this->save($row, $said);
                    if (isset($said['picture'])) {
                        $saved->image = $said['picture'];
                        $saved->save();
                    }
                    $done[$id ? 'changed' : 'added']++;
                } catch (WordListError $error) {
                    $wrong[] = __('admin.word_file_line', ['line' => $line, 'wrong' => $error->getMessage()]);
                    if (count($wrong) === 5) {
                        break;
                    }
                }
            }
            if ($wrong) {
                throw new WordListError(__('admin.word_file_nothing') . "\n" . implode("\n", $wrong));
            }
            if (!array_sum($done)) {
                throw new WordListError(__('admin.word_file_empty'));
            }
            DB::commit();
        } catch (\Throwable $error) {
            DB::rollBack();
            throw $error;
        }

        return $done;
    }
}
