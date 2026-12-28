<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminPanel\Frame;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What surrounds every admin page: the counts in the menu and the search window. */
class FrameController extends Controller
{
    public function counts(): JsonResponse
    {
        return response()->json(Frame::counts());
    }

    public function find(Request $request): JsonResponse
    {
        return response()->json(['rows' => Frame::find((string) $request->query('q'))]);
    }
}
