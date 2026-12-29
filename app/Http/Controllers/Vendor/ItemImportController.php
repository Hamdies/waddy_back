<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\ItemImport;
use App\Services\ItemImportService;
use App\Services\SheetDownload;
use App\Services\SheetRows;
use App\Support\ActingStore;
use App\Support\StoreOwned;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Http\Request;

/** Product files: upload, progress and what could not be saved. The work itself is in ItemImportService. */
class ItemImportController extends Controller
{
    public function index()
    {
        $module_type = Helpers::get_store_data()->module->module_type;
        $imports = ItemImport::where('store_id', Helpers::get_store_id())->latest('id')->limit(5)->get();

        $store = Helpers::get_store_data();
        $attributes = $module_type === 'food' ? collect() : Attribute::orderBy('name')->get(['id', 'name']);

        return view('vendor-views.product.bulk-import', compact('module_type', 'imports', 'store', 'attributes'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'products_file' => 'required|file|max:' . ItemImportService::MAX_KB,
            'button' => 'required|in:import,update',
        ], ['products_file.*' => translate('messages.import_file_needed')]);

        $store = Helpers::get_store_data();
        $file = $request->file('products_file');
        $extension = strtolower($file->getClientOriginalExtension());
        $refusal = match (true) {
            !$store->item_section && !ActingStore::on() => 'permission_denied',
            !ActingStore::on() && $store->store_business_model === 'subscription' && !$store->store_sub => 'you_are_not_subscribed_to_any_package',
            !in_array($extension, SheetRows::EXTENSIONS, true) => 'import_wrong_format',
            ItemImport::activeFor($store->id) !== null => 'import_one_at_a_time',
            default => ItemImportService::refusal($file->getRealPath(), $extension, $request->button),
        };
        if ($refusal && $request->expectsJson()) {
            return response()->json(['errors' => [['code' => 'products_file', 'message' => translate("messages.$refusal")]]], 422);
        }
        if ($refusal) {
            Toastr::error(translate("messages.$refusal"));

            return back();
        }

        $page = ActingStore::route('bulk-import.show', ItemImportService::start($store, $file, $request->button)->id);

        return $request->expectsJson() ? response()->json(['message' => __('panel.upload_started'), 'to' => $page]) : redirect($page);
    }

    public function show($id)
    {
        $import = StoreOwned::inPanel(ItemImport::class, $id);
        $problems = $import->problems()->paginate(50);

        return view('vendor-views.product.bulk-import-result', compact('import', 'problems'));
    }

    public function status($id)
    {
        $import = StoreOwned::inPanel(ItemImport::class, $id);

        return response()->json($import->only(['status', 'total', 'handled', 'added', 'updated', 'unchanged', 'for_approval', 'skipped'])
            + ['active' => $import->isActive(), 'percent' => $import->percent()]);
    }

    public function problems($id)
    {
        $import = StoreOwned::inPanel(ItemImport::class, $id);
        $rows = (function () use ($import) {
            foreach ($import->problems()->lazy(1000) as $problem) {
                yield [$problem->line, $problem->product, self::reason($problem)];
            }
        })();

        return SheetDownload::make("problems-$import->id.xlsx", [translate('messages.line'), translate('messages.product'), translate('messages.reason')], $rows);
    }

    public static function reason(object $problem): string
    {
        static $texts = []; // translate() reads the whole language file each time

        return ($texts[app()->getLocale() . $problem->reason] ??= translate("messages.$problem->reason")) . ($problem->value === null || $problem->value === '' ? '' : " ($problem->value)");
    }
}
