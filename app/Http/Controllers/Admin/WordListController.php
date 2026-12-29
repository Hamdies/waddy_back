<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminPanel\WordList;
use App\Services\AdminPanel\WordListError;
use App\Services\SheetDownload;
use App\Services\SheetRows;
use App\Support\AppClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Categories, store types, add-ons, add-on groups, units and options (AD-5): one page for each list, see WordList. */
class WordListController extends Controller
{
    public function index(Request $request)
    {
        $list = self::list($request);
        $with = self::asked($request, $list);
        $rows = $list->page($with);

        return view('admin-views.lists.index', ['list' => $list, 'with' => $with, 'rows' => $rows, 'used' => $list->used($rows instanceof \Illuminate\Contracts\Pagination\Paginator ? $rows->items() : $rows)]);
    }

    public function save(Request $request): JsonResponse
    {
        $list = self::list($request);
        $row = ($id = $request->route('id')) ? $list->find((int) $id) : null;
        $wrong = Validator::make($request->all(), ['en' => 'nullable|string', 'ar' => 'nullable|string', 'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120'] + array_fill_keys(['kind', 'parent', 'store', 'group', 'priority', 'order'], 'nullable|integer') + ['price' => 'nullable|string|max:20', 'ask' => 'nullable|string|max:20']);
        if ($wrong->fails()) {
            return response()->json(['message' => $wrong->errors()->first(), 'field' => $wrong->errors()->keys()[0]], 422);
        }
        $said = $wrong->validated();
        unset($said['image']);
        if ($request->boolean('taxed')) {
            $said['taxes'] = $list->taxes()->pluck('id')->filter(fn ($tax) => $request->boolean("tax_$tax"))->all();
        }

        return self::try(function () use ($list, $row, $said, $request) {
            $saved = $list->find($list->save($row, $said, $request->file('image'))->id);

            return __($row ? 'admin.word_saved' : 'admin.word_added', ['name' => self::named($list, $saved)]);
        });
    }

    /** On or off, or shown first in the app. */
    public function set(Request $request): JsonResponse
    {
        $list = self::list($request);
        $what = $request->query('what') === 'featured' && $list->list === 'categories' ? 'featured' : 'status';
        abort_unless($what === 'featured' || $list->about['on'], 404);
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        $row = $list->find((int) $request->route('id'));
        $row->$what = (int) $on;
        $row->save();

        return response()->json(['message' => __('admin.word_' . ($what === 'featured' ? 'star' : 'turn') . ($on ? '_on' : '_off'), ['name' => self::named($list, $row)])]);
    }

    public function delete(Request $request): JsonResponse
    {
        $list = self::list($request);
        $row = $list->find((int) $request->route('id'));

        return self::try(function () use ($list, $row) {
            $name = self::named($list, $row);
            $list->delete($row);

            return __('admin.word_deleted', ['name' => $name]);
        });
    }

    public function file(Request $request)
    {
        $list = self::list($request);

        return SheetDownload::make("{$list->list}-" . AppClock::now()->toDateString() . '.xlsx', $list->columns(), $list->rows(self::asked($request, $list)));
    }

    public function upload(Request $request): JsonResponse
    {
        $list = self::list($request);
        abort_unless($list->about['upload'], 404);
        $file = $request->file('file');
        $extension = strtolower((string) $file?->getClientOriginalExtension());
        if (!$file?->isValid() || !in_array($extension, SheetRows::EXTENSIONS, true) || $file->getSize() > 10 * 1024 * 1024) {
            return response()->json(['message' => __('admin.word_file_wrong')], 422);
        }
        @set_time_limit(300);

        return self::try(function () use ($list, $file, $extension, $request) {
            try {
                $done = $list->upload($file->getRealPath(), $extension, self::asked($request, $list)['kind']);
            } catch (\OpenSpout\Common\Exception\OpenSpoutException) {
                throw new WordListError(__('admin.word_file_wrong'));
            }

            return __('admin.word_file_done', array_map(number_format(...), $done));
        });
    }

    // ----------------------------------------------------------------- reading

    private static function list(Request $request): WordList
    {
        return new WordList((string) $request->route('list'));
    }

    private static function named(WordList $list, $row): string
    {
        return "\u{2068}{$list->called($row)[0]}\u{2069}";
    }

    private static function try(\Closure $do): JsonResponse
    {
        try {
            return response()->json(['message' => $do()]);
        } catch (WordListError $error) {
            return response()->json(['message' => $error->getMessage(), 'field' => $error->field], 422);
        }
    }

    /** @return array{kind: ?int, typed: string, own: bool, store: ?int} */
    private static function asked(Request $request, WordList $list): array
    {
        $number = fn (string $key) => is_scalar($value = $request->query($key)) && ctype_digit((string) $value) ? (int) $value : null;
        $kinds = $list->kinds()->keys();
        $kind = $number('kind');

        return ['kind' => $kinds->contains($kind) ? $kind : $kinds->first(), 'typed' => is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '',
            'own' => $list->list === 'categories' && $request->query('of') === 'stores', 'store' => $number('store')];
    }
}
