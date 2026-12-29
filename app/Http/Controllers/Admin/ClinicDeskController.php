<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VetClinic;
use App\Services\AdminPanel\ClinicDesk;
use App\Traits\VetClinicInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * The vet clinics of the Pets app (AD-7). Clinics that applied on the public page
 * (/vets/apply) wait here until somebody says yes.
 */
class ClinicDeskController extends Controller
{
    use VetClinicInput;

    public function index(Request $request)
    {
        $one = fn (string $key, array $from) => in_array($request->query($key), $from, true) ? $request->query($key) : null;
        $with = ['show' => $one('show', ['on', 'off']) ?? 'all', 'pet' => $one('pet', VetClinic::SPECIES), 'service' => $one('service', VetClinic::SERVICES), 'typed' => self::typed($request)];

        return view('admin-views.stores.clinics', ['with' => $with, 'rows' => ClinicDesk::filtered($with)->orderBy('name')->orderBy('id')->paginate(ClinicDesk::PER_PAGE)->withQueryString(), 'waiting' => ClinicDesk::applications('waiting')->count()]);
    }

    public function applications(Request $request)
    {
        $show = $request->query('show') === 'refused' ? 'refused' : 'waiting';
        $typed = self::typed($request);
        $rows = ClinicDesk::applications($show, $typed)->paginate(ClinicDesk::PER_PAGE)->withQueryString();
        $open = is_string($request->query('open')) && ctype_digit($request->query('open')) ? ClinicDesk::applications($show)->find($request->query('open')) : null;
        $one = $open ?? $rows->first();

        return view('admin-views.stores.clinic-applications', ['show' => $show, 'typed' => $typed, 'rows' => $rows, 'opened' => (bool) $open, 'one' => $one, 'look' => $one ? ClinicDesk::look($one) : []]);
    }

    public function create()
    {
        return view('admin-views.stores.clinic', ['clinic' => null]);
    }

    public function show($clinic)
    {
        return view('admin-views.stores.clinic', ['clinic' => VetClinic::findOrFail($clinic)]);
    }

    public function save(Request $request, $clinic = null): JsonResponse
    {
        $clinic = $clinic ? VetClinic::findOrFail($clinic) : new VetClinic(['status' => VetClinic::STATUS_APPROVED, 'is_active' => true]);
        $website = trim((string) (is_string($request->website) ? $request->website : ''));
        $request->merge(['name' => $request->name ?: $request->name_ar, 'website' => $website && !preg_match('#^https?://#i', $website) ? "https://$website" : ($website ?: null)]); // typed as people say it

        $validator = Validator::make($request->all(), $this->clinicRules() + ['week' => 'nullable|array', 'week.*.kind' => 'nullable|in:hours,all,closed', 'week.*.open' => 'nullable|date_format:H:i', 'week.*.close' => 'nullable|date_format:H:i'], [
            'name.*' => __('admin.bonus_wrong_name'), 'name_ar.*' => __('admin.bonus_wrong_name'), 'description.*' => __('admin.sp_wrong_text'), 'description_ar.*' => __('admin.sp_wrong_text'),
            'latitude.*' => __('admin.sp_wrong_map'), 'longitude.*' => __('admin.sp_wrong_map'), 'address.*' => __('admin.sp_wrong_address'), 'phone.*' => __('admin.sp_wrong_phone'), 'website.*' => __('admin.sp_wrong_website'), 'instagram.*' => __('admin.sp_wrong_instagram'),
            'logo.*' => __('panel.picture_wrong'), 'cover.*' => __('panel.picture_wrong'), 'service_prices.*' => __('admin.vc_wrong_price'), 'vets.*.years.*' => __('admin.vc_wrong_years'), '*' => __('admin.vc_wrong'),
        ]);
        $validator->after(function ($validator) use ($request) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($request->phone && !preg_match('/^[\d\s+()\-]+$/', $request->phone)) {
                $validator->errors()->add('phone', __('admin.sp_wrong_phone'));
            }
            $week = array_map(fn ($day) => $request->input("week.$day", []), array_combine(VetClinic::DAYS, VetClinic::DAYS));
            $silent = array_filter($week, fn ($day) => empty($day['kind']));
            foreach ($week as $day => $said) {
                if (($said['kind'] ?? '') === 'hours' && (empty($said['open']) || empty($said['close']) || $said['open'] === $said['close'])) {
                    $validator->errors()->add("week.$day.open", __('admin.vc_wrong_times', ['day' => ClinicDesk::dayName($day)]));
                }
            }
            // A day without an answer counts as closed in the app.
            if ($silent && count($silent) < count($week)) {
                $validator->errors()->add('week.' . array_key_first($silent) . '.kind', __('admin.vc_wrong_week', ['day' => ClinicDesk::dayName(array_key_first($silent))]));
            }
        });
        if ($validator->fails()) {
            return self::wrong($validator->errors()->first(), $validator->errors()->keys()[0]);
        }

        $new = !$clinic->exists;
        $before = [];
        $clinic->fill(['opening_hours' => ClinicDesk::hours((array) $request->input('week', []))] + $this->clinicData($request));
        foreach (['logo', 'cover'] as $picture) {
            if ($request->hasFile($picture)) {
                $before[] = $clinic->$picture;
                $clinic->$picture = $this->uploadClinicFile($request->file($picture));
            }
        }
        $clinic->save();
        ClinicDesk::forget($before);

        return response()->json(['message' => __($new ? 'admin.vc_added' : 'admin.vc_saved')] + ($new ? ['to' => route('admin.stores.clinics.show', $clinic->id)] : []));
    }

    public function decide(Request $request, $clinic): JsonResponse
    {
        $said = $request->validate(['yes' => 'required|boolean', 'note' => 'nullable|string|max:1000']);
        $clinic = VetClinic::findOrFail($clinic);
        if (!ClinicDesk::decide($clinic->id, (bool) $said['yes'], $said['note'] ?? null)) {
            return self::wrong(__('admin.app_already'), 'yes');
        }

        return response()->json(['message' => __($said['yes'] ? 'admin.vc_yes_done' : 'admin.app_no_done', ['name' => $clinic->localizedName()]), 'to' => route('admin.stores.clinics.applications')]);
    }

    /** Only a clinic that joined can be shown or hidden: an application needs an answer first. */
    public function turn(Request $request, $clinic): JsonResponse
    {
        $on = (bool) $request->validate(['status' => 'required|boolean'])['status'];
        VetClinic::status(VetClinic::STATUS_APPROVED)->findOrFail($clinic)->update(['is_active' => $on]);

        return response()->json(['message' => __($on ? 'admin.vc_on' : 'admin.vc_off')]);
    }

    public function drop($clinic): JsonResponse
    {
        $clinic = VetClinic::findOrFail($clinic);
        $clinic->delete();
        ClinicDesk::forget([$clinic->logo, $clinic->cover, $clinic->license_document]);

        return response()->json(['message' => __('admin.vc_gone'), 'to' => route($clinic->status === VetClinic::STATUS_APPROVED ? 'admin.stores.clinics' : 'admin.stores.clinics.applications')]);
    }

    private static function typed(Request $request): string
    {
        return is_string($request->query('q')) ? trim(mb_substr($request->query('q'), 0, 80)) : '';
    }

    private static function wrong(string $message, string $field): JsonResponse
    {
        return response()->json(['message' => $message, 'field' => preg_replace('/\.([^.]+)/', '[$1]', $field)], 422);
    }
}
