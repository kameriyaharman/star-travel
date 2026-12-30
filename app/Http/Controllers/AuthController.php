<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Brand;
use App\Models\Destination;
use App\Models\Trip;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required', 'remember' => 'boolean']);
        if (! Auth::attempt(['email' => $d['email'], 'password' => $d['password'], 'active' => true], $d['remember'] ?? false)) {
            throw ValidationException::withMessages(['email' => 'Email or password is incorrect.']);
        }
        $r->session()->regenerate();

        return $this->me($r);
    }

    public function logout(Request $r)
    {
        Auth::guard('web')->logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return ['ok' => true];
    }

    /** Everything the app shell and its dropdowns need. */
    public function me(Request $r)
    {
        $u = $r->user();
        $s = Settings::all();

        return [
            'user' => $u->only('id', 'name', 'email', 'phone', 'role', 'team', 'available') + ['permissions' => $u->permissions(), 'role_label' => User::ROLES[$u->role] ?? $u->role],
            'org' => $s['org'], 'sources' => $s['sources'], 'tags' => $s['tags'], 'cab_types' => $s['cab_types'], 'banks' => $s['banks'],
            'expense_categories' => $s['expense_categories'], 'presets' => $s['presets'], 'templates' => $s['templates'], 'roles' => User::ROLES,
            'brands' => Brand::orderBy('name')->get(['id', 'name', 'code', 'color', 'active']),
            'users' => User::orderBy('name')->get(['id', 'name', 'role', 'team', 'active', 'available', 'takes_leads']),
            'destinations' => Destination::orderBy('name')->get(['id', 'name', 'code', 'cities', 'photo']),
        ];
    }

    public function profile(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:100', 'phone' => 'nullable|string|max:20', 'available' => 'boolean', 'current_password' => 'nullable|string', 'password' => 'nullable|string|min:8|confirmed']);
        if (! empty($d['password'])) {
            if (! Hash::check($d['current_password'] ?? '', $r->user()->password)) {
                throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
            }
            $r->user()->password = $d['password'];
        }
        $r->user()->fill(collect($d)->only('name', 'phone', 'available')->all())->save();

        return $this->me($r);
    }

    public function alerts(Request $r)
    {
        return [
            'unread' => Alert::where('user_id', $r->user()->id)->whereNull('read_at')->count(),
            'items' => Alert::where('user_id', $r->user()->id)->latest('id')->limit(20)->get(),
        ];
    }

    public function readAlerts(Request $r)
    {
        Alert::where('user_id', $r->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return ['ok' => true];
    }

    public function find(Request $r)
    {
        $q = $this->search($r->q);
        if (! $q || strlen($r->q) < 2) {
            return [];
        }
        $u = $r->user();
        $phone = preg_replace('/\D/', '', $r->q);
        $out = $u->allowed('leads') || $u->allowed('operations') || $u->allowed('finance')
            ? Trip::visibleTo($u)->with('customer:id,name,phone')->where(fn ($w) => $w->where('code', 'like', $q)->orWhere('destination', 'like', $q)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $q)->when(strlen($phone) > 3, fn ($x) => $x->orWhere('phone', 'like', "%$phone%"))))
                ->latest('id')->limit(8)->get()->map(fn ($t) => ['type' => 'Trip', 'title' => "{$t->code} · {$t->customer->name}", 'sub' => $t->destination, 'link' => "/trips/{$t->id}"])->all()
            : [];
        if ($u->allowed('operations') || $u->allowed('finance')) {
            foreach (\App\Models\Supplier::where('name', 'like', $q)->limit(5)->get() as $s) {
                $out[] = ['type' => 'Supplier', 'title' => $s->name, 'sub' => $s->city, 'link' => $u->allowed('finance') ? "/ledgers/{$s->id}" : '/suppliers'];
            }
            foreach (\App\Models\Booking::with('trip:id,code')->where(fn ($w) => $w->where('confirmation_no', 'like', $q)->orWhere('voucher_no', 'like', $q))->limit(5)->get() as $b) {
                $out[] = ['type' => 'Booking', 'title' => $b->title, 'sub' => $b->trip->code.' · '.$b->confirmation_no, 'link' => "/trips/{$b->trip_id}?tab=bookings"];
            }
        }

        return $out;
    }
}
