<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Customer;
use App\Models\Enquiry;
use App\Models\Trip;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LeadService
{
    /** Trip fields an incoming enquiry may set. */
    private const FIELDS = [
        'brand_id', 'agent_id', 'segment', 'source', 'channel', 'campaign', 'reference', 'destination', 'cities', 'start_date', 'nights',
        'adults', 'children', 'child_ages', 'foc', 'budget', 'hotel_category', 'meal_plan', 'rooms', 'vehicle', 'tags', 'requirement', 'remarks',
    ];

    /**
     * Single entry point for every lead source: forms, webhooks, imports, calls and WhatsApp.
     *
     * @return array{trip: Trip, duplicate: bool}
     */
    public function intake(array $d, bool $forceNew = false, ?int $assignTo = null): array
    {
        return DB::transaction(function () use ($d, $forceNew, $assignTo) {
            $phone = Settings::phone($d['phone'] ?? '');

            if (! empty($d['external_id']) && $seen = Enquiry::where('external_id', $d['external_id'])->first()) {
                return ['trip' => $seen->trip, 'duplicate' => true];
            }

            $customer = $phone !== ''
                ? Customer::where('phone', $phone)->orWhere('alt_phone', $phone)->lockForUpdate()->first()
                : null;
            $customer ??= Customer::create([
                'salutation' => $d['salutation'] ?? null, 'name' => $d['name'] ?: 'Unknown', 'phone' => $phone,
                'alt_phone' => Settings::phone($d['alt_phone'] ?? '') ?: null, 'email' => $d['email'] ?? null, 'city' => $d['city'] ?? null,
            ]);
            if (! $customer->email && ! empty($d['email'])) {
                $customer->update(['email' => $d['email']]);
            }

            $existing = $forceNew ? null : $customer->trips()->whereIn('stage', [...Trip::OPEN, 'converted', 'on_trip'])->latest('id')->first();
            $trip = $existing ?? $this->createTrip($customer, $d);

            $trip->enquiries()->create([
                'customer_id' => $customer->id, 'brand_id' => $d['brand_id'] ?? null, 'source' => $d['source'] ?? 'Website',
                'channel' => $d['channel'] ?? 'manual', 'campaign' => $d['campaign'] ?? null, 'message' => $d['requirement'] ?? null,
                'duplicate' => (bool) $existing, 'external_id' => $d['external_id'] ?? null,
            ]);

            if ($existing) {
                $trip->log('duplicate', 'Repeat enquiry from '.($d['source'] ?? 'Website').' linked to this trip');
                $this->alert($trip->user_id, 'Repeat enquiry', "{$customer->name} enquired again ({$trip->code})", "/trips/{$trip->id}");
            } elseif ($assignTo) {
                $this->assign($trip, $assignTo, 'manual');
            } else {
                $this->autoAssign($trip);
            }

            return ['trip' => $trip->refresh(), 'duplicate' => (bool) $existing];
        });
    }

    private function createTrip(Customer $customer, array $d): Trip
    {
        $data = array_filter(array_intersect_key($d, array_flip(self::FIELDS)), fn ($v) => $v !== null && $v !== '');
        $trip = $customer->trips()->create($data + ['source' => 'Website', 'received_at' => now()]);
        $trip->update(['code' => Settings::get('org.prefix').(2000 + $trip->id)]);
        $trip->log('created', "Query created from {$trip->source}");

        return $trip;
    }

    public function withinHours(?Carbon $at = null): bool
    {
        $at ??= now();
        $c = Settings::get('distribution');

        return in_array($at->dayOfWeek, array_map('intval', $c['days'])) && $at->format('H:i') >= $c['start'] && $at->format('H:i') < $c['end'];
    }

    public function autoAssign(Trip $trip, string $method = 'auto'): bool
    {
        if (! Settings::get('distribution.enabled') || ! $this->withinHours()) {
            return false;
        }
        $next = $this->nextEmployee($trip);

        return $next ? (bool) $this->assign($trip, $next->id, $method) : false;
    }

    /** Strict round robin: whoever received a lead longest ago is next. */
    private function nextEmployee(Trip $trip): ?User
    {
        $brandOnly = Settings::get('distribution.brand_only');

        return User::where(['active' => true, 'available' => true, 'takes_leads' => true])
            ->whereIn('team', [$trip->segment, 'both'])
            ->when($brandOnly && $trip->brand_id, fn ($q) => $q->whereHas('brands', fn ($b) => $b->where('brands.id', $trip->brand_id)))
            ->orderBy('assign_seq')->orderBy('id')->lockForUpdate()->get()
            ->first(fn ($u) => ! $u->max_workload || Trip::where('user_id', $u->id)->whereIn('stage', Trip::OPEN)->count() < $u->max_workload);
    }

    public function assign(Trip $trip, int $userId, string $method = 'manual', ?string $reason = null): bool
    {
        if ($trip->user_id === $userId) {
            return false;
        }
        $user = User::findOrFail($userId);
        $trip->assignments()->create([
            'from_user_id' => $trip->user_id, 'to_user_id' => $userId, 'by_user_id' => auth()->id(), 'method' => $method, 'reason' => $reason,
        ]);
        $trip->tasks()->whereNull('done_at')->where('user_id', $trip->user_id)->update(['user_id' => $userId]);
        $trip->update(['user_id' => $userId, 'assigned_at' => now()]);
        $user->update(['assign_seq' => User::max('assign_seq') + 1]);
        $trip->log('assigned', $method === 'manual' ? "Assigned to {$user->name}" : "Automatically assigned to {$user->name}");
        $this->alert($userId, 'New lead assigned', "{$trip->customer->name} · {$trip->destination}", "/trips/{$trip->id}");

        return true;
    }

    /** Hand out everything waiting in the queue. Returns the number assigned. */
    public function distributePending(): int
    {
        if (! Settings::get('distribution.enabled') || ! $this->withinHours()) {
            return 0;
        }

        return DB::transaction(function () {
            $n = 0;
            foreach (Trip::whereNull('user_id')->whereIn('stage', Trip::OPEN)->orderBy('received_at')->orderBy('id')->lockForUpdate()->get() as $trip) {
                $n += $this->autoAssign($trip, 'overnight') ? 1 : 0;
            }

            return $n;
        });
    }

    public function alert(?int $userId, string $title, ?string $body = null, ?string $link = null): void
    {
        if ($userId) {
            Alert::create(['user_id' => $userId, 'title' => $title, 'body' => $body, 'link' => $link]);
        }
    }

    public function alertModule(string $module, string $title, ?string $body = null, ?string $link = null): void
    {
        User::where('active', true)->get()
            ->filter(fn ($u) => $u->role !== 'super_admin' && $u->allowed($module))
            ->each(fn ($u) => $this->alert($u->id, $title, $body, $link));
    }

    /** Background upkeep. Runs from cron, or from ordinary traffic when no cron exists. */
    public function tick(): void
    {
        $this->distributePending();

        $today = today()->toDateString();
        foreach (Trip::whereIn('stage', ['converted', 'on_trip'])->whereNotNull('start_date')->where('start_date', '<=', $today)->get() as $t) {
            $stage = $t->start_date->copy()->addDays($t->nights)->toDateString() < $today ? 'past' : 'on_trip';
            if ($t->stage !== $stage) {
                $t->update(['stage' => $stage]);
                $t->log('stage', $stage === 'past' ? 'Trip completed' : 'Trip started');
            }
        }

        \App\Models\Task::whereNull('done_at')->whereNull('reminded_at')->whereBetween('due_at', [now()->subHour(), now()->addMinutes(15)])->get()
            ->each(function ($t) {
                $this->alert($t->user_id, 'Follow-up due '.$t->due_at->format('g:i A'), $t->title, $t->trip_id ? "/trips/{$t->trip_id}" : '/tasks');
                $t->update(['reminded_at' => now()]);
            });
    }
}
