<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminPanel\MissedSearches;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Customers search for oat milk, no store near them has it" (AD-7). */
class SearchDeskController extends Controller
{
    public function index(Request $request)
    {
        $show = $request->query('show') === 'hidden' ? 'hidden' : 'missing';

        return view('admin-views.grow.searches', ['show' => $show, 'rows' => $show === 'missing' ? MissedSearches::rows() : [], 'hidden' => MissedSearches::hidden()]);
    }

    /** Some words are a spelling mistake, or nothing Waddy wants to sell. */
    public function turn(Request $request): JsonResponse
    {
        $said = $request->validate(['words' => 'required|string|max:100', 'hide' => 'required|boolean']);
        $said['hide'] ? MissedSearches::hide($said['words']) : MissedSearches::showAgain($said['words']);

        return response()->json(['message' => __($said['hide'] ? 'admin.ms_hidden_done' : 'admin.ms_back_done', ['words' => $said['words']])]);
    }
}
