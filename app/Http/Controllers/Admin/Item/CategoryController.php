<?php

namespace App\Http\Controllers\Admin\Item;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Categories to choose from on other pages. The list itself is WordListController's. */
class CategoryController extends Controller
{
    public function getNameList(Request $request): JsonResponse
    {
        $typed = (string) ($request->input('q') ?? $request->input('searchValue'));
        $names = Category::where('name', 'like', '%' . addcslashes($typed, '%_\\') . '%')->when($request->input('module_id'), fn ($q, $module) => $q->where('module_id', $module))
            ->limit(8)->get()->map(fn ($category) => ['id' => $category->id, 'text' => $category->name . ' (' . translate($category->position == 0 ? 'messages.main' : 'messages.sub') . ')']);

        return response()->json([...$names, ['id' => 'all', 'text' => 'All']]);
    }
}
