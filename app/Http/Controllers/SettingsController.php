<?php

namespace App\Http\Controllers;

use App\Models\Integration;
use App\Models\Trip;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function show()
    {
        return ['settings' => Settings::all(), 'modules' => Settings::MODULES, 'users' => User::orderBy('name')->get(), 'roles' => User::ROLES,
            'integrations' => Integration::with('brand:id,name')->orderBy('id')->get(), 'whatsapp' => WhatsappAccount::with('brand:id,name', 'user:id,name')->get(),
            'status' => ['mail' => ! in_array(config('mail.default'), ['log', 'array']), 'meta' => (bool) config('services.meta.app_secret'), 'meta_leads' => (bool) config('services.meta.page_token')], 'base_url' => url('/')];
    }

    public function update(Request $r, string $key)
    {
        $list = ['value' => 'required|array|max:60', 'value.*' => 'required|string|max:60'];
        $rules = [
            'org' => ['value' => 'required|array', 'value.name' => 'required|string|max:120', 'value.prefix' => 'required|string|max:6', 'value.min_markup' => 'required|numeric|min:0|max:100', 'value.default_markup' => 'required|numeric|min:0|max:100', 'value.gst' => 'required|numeric|min:0|max:28', 'value.*' => 'nullable|max:1000'],
            'distribution' => ['value' => 'required|array', 'value.enabled' => 'required|boolean', 'value.start' => 'required|date_format:H:i', 'value.end' => 'required|date_format:H:i|after:value.start', 'value.days' => 'required|array|min:1', 'value.days.*' => 'integer|between:0,6', 'value.brand_only' => 'boolean'],
            'permissions' => ['value' => 'required|array', 'value.*' => 'array', 'value.*.*' => Rule::in(Settings::MODULES)],
            'terms' => ['value' => 'nullable|string|max:10000'], 'templates' => ['value' => 'required|array', 'value.*' => 'nullable|string|max:3000'],
            'presets' => ['value' => 'present|array|max:50', 'value.*.name' => 'required|string|max:80', 'value.*.inclusions' => 'nullable|string|max:3000', 'value.*.exclusions' => 'nullable|string|max:3000'],
            'sources' => $list, 'tags' => $list, 'cab_types' => $list, 'expense_categories' => $list, 'banks' => $list,
        ];
        abort_unless(isset($rules[$key]), 404);
        $v = $r->validate($rules[$key])['value'] ?? '';
        // The super admin always has full access and is never stored here.
        $key === 'permissions' && $v = array_intersect_key($v, User::ROLES);
        unset($v['super_admin']);
        Settings::put($key, $v);

        return Settings::get($key);
    }

    public function saveUser(Request $r, ?User $user = null)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'email' => ['required', 'email', Rule::unique('users')->ignore($user?->id)], 'phone' => 'nullable|string|max:20', 'role' => ['required', Rule::in(array_keys(User::ROLES))], 'team' => 'required|in:b2b,b2c,both',
            'active' => 'boolean', 'available' => 'boolean', 'takes_leads' => 'boolean', 'max_workload' => 'nullable|integer|min:0|max:1000', 'password' => [$user?->id ? 'nullable' : 'required', 'string', 'min:8']]);
        $me = $r->user();
        abort_if($me->role !== 'super_admin' && ($d['role'] === 'super_admin' || $user?->role === 'super_admin'), 403, 'Only the super admin can manage super admin logins.');
        abort_if($user?->id === $me->id && ($d['role'] !== $me->role || ! ($d['active'] ?? true)), 422, 'You cannot change your own role or deactivate yourself.');
        if (empty($d['password'])) {
            unset($d['password']);
        }
        $d['max_workload'] = $d['max_workload'] ?? 0;
        $user = $user?->id ? tap($user)->update($d) : User::create($d);
        if (! $user->active) {
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return $user;
    }

    public function saveIntegration(Request $r, ?Integration $integration = null)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'type' => 'required|in:website,booking_site,meta,google,email', 'brand_id' => 'nullable|exists:brands,id', 'active' => 'boolean']);

        return $integration?->id ? tap($integration)->update($d) : Integration::create($d + ['key' => Str::random(40)]);
    }

    public function deleteIntegration(Integration $integration)
    {
        $integration->delete();

        return ['ok' => true];
    }

    public function saveWhatsapp(Request $r, ?WhatsappAccount $account = null)
    {
        $d = $r->validate(['number' => 'required|string|max:20', 'brand_id' => 'nullable|exists:brands,id', 'user_id' => 'nullable|exists:users,id', 'department' => 'nullable|string|max:30', 'phone_number_id' => ['nullable', 'regex:/^\d+$/', Rule::unique('whatsapp_accounts')->ignore($account?->id)],
            'business_account_id' => 'nullable|string|max:60', 'token' => 'nullable|string|max:1000']);
        if (empty($d['token'])) {
            unset($d['token']);
        }
        $account = $account?->id ? tap($account)->update($d) : WhatsappAccount::create($d);
        $status = 'manual';
        if ($account->phone_number_id && $account->token) {
            $status = rescue(fn () => Http::withToken($account->token)->timeout(10)->get('https://graph.facebook.com/'.config('services.meta.version').'/'.$account->phone_number_id)->successful(), false) ? 'connected' : 'error';
        }
        $account->update(['status' => $status]);

        return $account->load('brand:id,name', 'user:id,name');
    }

    public function deleteWhatsapp(WhatsappAccount $account)
    {
        $account->delete();

        return ['ok' => true];
    }
}
