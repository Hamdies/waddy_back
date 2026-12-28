<?php

namespace App\Http\Controllers\Vendor;

use App\Models\Category;
use Illuminate\Http\Request;
use App\CentralLogics\Helpers;
use Illuminate\Support\Facades\DB;
use App\Services\StoreProductAdd;
use App\Exports\StoreCategoryExport;
use App\Http\Controllers\Controller;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\StoreSubCategoryExport;

class CategoryController extends Controller
{
    /** All categories of this kind of store, with how many of the store's products are in each. */
    public function index(Request $request)
    {
        $store = Helpers::get_store_data();
        $search = trim((string) $request->search);
        $counts = DB::table('items')->where('store_id', $store->id)->groupBy('category_id')->selectRaw('category_id, count(*) as many')->pluck('many', 'category_id');
        $taxes = Helpers::getTaxSystemType(false)['categoryWiseTax']
            ? DB::table('taxables')->join('taxes', 'taxes.id', '=', 'taxables.tax_id')->where('taxable_type', Category::class)->get(['taxable_id', 'name', 'tax_rate'])->groupBy('taxable_id') : collect();
        $fits = fn (string $name) => $search === '' || mb_stripos($name, $search) !== false;
        $categories = StoreProductAdd::categories($store)->map(function ($one) use ($counts, $taxes, $fits) {
            $own = (int) ($counts[$one['id']] ?? 0);
            $subs = array_map(fn ($sub) => $sub + ['count' => (int) ($counts[$sub['id']] ?? 0)], $one['subs']);

            return ['count' => $own + array_sum(array_column($subs, 'count')), 'tax' => ($taxes[$one['id']] ?? collect())->map(fn ($tax) => "$tax->name ($tax->tax_rate%)")->join(', '),
                'subs' => $fits($one['name']) ? $subs : array_values(array_filter($subs, fn ($sub) => $fits($sub['name']))), 'fits' => $fits($one['name'])] + $one;
        })->filter(fn ($one) => $one['fits'] || $one['subs']);

        return view('vendor-views.category.index', compact('categories', 'search'));
    }

    public function get_all(Request $request){
        $data = Category::where('name', 'like', '%'.$request->q.'%')->module(Helpers::get_store_data()->module_id)->limit(8)->get([DB::raw('id, CONCAT(name, " (", if(position = 0, "'.translate('messages.main').'", "'.translate('messages.sub').'"),")") as text')]);
        if(isset($request->all))
        {
            $data[]=(object)['id'=>'all', 'text'=>translate('messages.all')];
        }
        return response()->json($data);
    }

    public function export_categories(Request $request){
        $key = explode(' ', $request['search']);
        $categories=Category::where(['position'=>0])->module(Helpers::get_store_data()->module_id)
        ->when(isset($key) , function($q) use($key){
            $q->where(function ($q) use ($key) {
                foreach ($key as $value) {
                    $q->orWhere('name', 'like', "%{$value}%");
                }
            });
        })
        ->latest()->get();

        $taxData = Helpers::getTaxSystemType();
        $categoryWiseTax = $taxData['categoryWiseTax'];
        $data=[
            'data' =>$categories,
            'search' =>$request['search'] ?? null,
            'categoryWiseTax' => $categoryWiseTax
        ];
        if($request->type == 'csv'){
            return Excel::download(new StoreCategoryExport($data), 'Categories.csv');
        }
        return Excel::download(new StoreCategoryExport($data), 'Categories.xlsx');


    }

    public function export_sub_categories(Request $request){
        $key = explode(' ', $request['search']);
        $categories=Category::with(['parent'])
        ->whereHas('parent',function($query){
            $query->module(Helpers::get_store_data()->module_id);
        })
        ->where(['position'=>1])
        ->when(isset($key) , function($q) use($key){
                $q->where(function ($q) use ($key) {
                    foreach ($key as $value) {
                        $q->orWhere('name', 'like', "%{$value}%");
                    }
                });
            })
            ->latest()->get();

            $data=[
                'data' =>$categories,
                'search' =>$request['search'] ?? null,
            ];
            if($request->type == 'csv'){
                return Excel::download(new StoreSubCategoryExport($data), 'SubCategories.csv');
            }
            return Excel::download(new StoreSubCategoryExport($data), 'SubCategories.xlsx');

    }
}
