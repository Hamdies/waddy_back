<?php

namespace App\Http\Controllers\Vendor;

use App\CentralLogics\Helpers;
use App\Http\Controllers\Controller;
use App\Services\StoreTeamService;
use App\Models\VendorEmployee;
use App\Support\SignedIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** RD-6: your own name, phone, email, picture and password: of the owner or of an employee. */
class ProfileController extends Controller
{
    public function view()
    {
        $me = $this->me();

        return view('vendor-views.store.profile', ['me' => $me, 'email' => $me instanceof VendorEmployee ? EmployeeController::email($me) : (string) $me->email]);
    }

    public function update(Request $request): JsonResponse
    {
        $me = $this->me();
        $unique = "unique:{$me->getTable()}";
        $validator = Validator::make($request->all(), [
            'f_name' => 'required|string|max:100',
            'l_name' => 'nullable|string|max:100',
            // People added by phone have no address, and may leave it empty.
            'email' => [$me instanceof VendorEmployee && EmployeeController::email($me) === '' ? 'nullable' : 'required', 'email', 'max:100', "$unique,email,$me->id"],
            'phone' => ['required', 'regex:/^[0-9\s\-\+\(\)]*$/', 'min:10', 'max:20', "$unique,phone,$me->id"],
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], ['f_name.*' => __('panel.team_wrong_name'), 'email.unique' => __('panel.team_wrong_email_taken'), 'email.*' => __('panel.team_wrong_email'), 'phone.unique' => __('panel.shop_wrong_taken'), 'phone.*' => __('panel.shop_wrong_phone'), 'image.*' => __('panel.picture_wrong')]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }
        if ($request->input('phone') !== $me->phone && $me instanceof VendorEmployee && StoreTeamService::phoneTaken(StoreTeamService::phone($request->input('phone')), $me->id)) {
            return response()->json(['message' => translate('messages.team_phone_taken')], 422);
        }

        $me->f_name = trim($request->input('f_name'));
        $me->l_name = $request->input('l_name');
        $me->phone = $request->input('phone');
        if ($request->input('email')) {
            $me->email = $request->input('email');
            if (!$me instanceof VendorEmployee) {
                $me->store()->update(['email' => $me->email]);
            }
        }
        if ($request->hasFile('image')) {
            $me->image = Helpers::update('vendor/', $me->image, 'png', $request->file('image'));
        }
        $me->save();

        return response()->json(['message' => __('panel.set_saved')]);
    }

    public function settings_password_update(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), ['password' => ['required', 'string', 'max:72', EmployeeController::password()], 'confirm_password' => 'required|same:password']);
        if ($validator->fails()) {
            return response()->json(['message' => __($validator->errors()->has('password') ? 'panel.password_wrong' : 'panel.password_wrong_twice')], 422);
        }
        $me = $this->me();
        $me->password = bcrypt($request->input('password'));
        $me->save();
        // The cookie that keeps this device signed in went with the old password.
        $guard = auth('vendor')->check() ? 'vendor' : 'vendor_employee';
        if ($request->cookies->has(auth($guard)->getRecallerName())) {
            auth($guard)->login($me, true);
            SignedIn::mark($guard, $me->login_remember_token);
        }

        return response()->json(['message' => __('panel.password_saved')]);
    }

    private function me()
    {
        return auth('vendor')->user() ?? auth('vendor_employee')->user();
    }
}
