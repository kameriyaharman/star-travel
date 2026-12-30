<?php

namespace App\Http\Controllers;

use App\Models\Integration;
use App\Models\Message;
use App\Models\Payment;
use App\Models\WhatsappAccount;
use App\Services\LeadService;
use App\Services\QuoteService;
use App\Services\WhatsappService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Public endpoints for websites, booking engines, Meta Lead Ads and WhatsApp. */
class HookController extends Controller
{
    private function integration(string $key): Integration
    {
        $i = Integration::where(['key' => $key, 'active' => true])->first();
        abort_unless($i, 401, 'Unknown or inactive integration key.');

        return $i;
    }

    private function rules(): array
    {
        return [
            'name' => 'required|string|max:120', 'phone' => 'required|string|max:20|regex:/\d{6,}/', 'email' => 'nullable|email|max:150', 'destination' => 'nullable|string|max:120', 'start_date' => 'nullable|date', 'nights' => 'nullable|integer|min:0|max:60',
            'adults' => 'nullable|integer|min:0|max:500', 'children' => 'nullable|integer|min:0|max:200', 'requirement' => 'nullable|string|max:3000', 'message' => 'nullable|string|max:3000', 'campaign' => 'nullable|string|max:190', 'utm_campaign' => 'nullable|string|max:190',
            'utm_source' => 'nullable|string|max:60', 'external_id' => 'nullable|string|max:120', 'segment' => 'nullable|in:b2b,b2c',
        ];
    }

    private function map(array $d, Integration $i): array
    {
        $utm = strtolower($d['utm_source'] ?? '');
        $default = ['google' => 'Google Ads', 'meta' => 'Meta Ads', 'email' => 'Email', 'booking_site' => 'Booking website'][$i->type] ?? 'Website';
        $source = match (true) {
            str_contains($utm, 'google') => 'Google Ads', (bool) preg_match('/facebook|instagram|meta|fb|ig/', $utm) => 'Meta Ads', default => $default
        };

        return ['brand_id' => $i->brand_id, 'source' => $source, 'channel' => $i->type, 'campaign' => $d['campaign'] ?? $d['utm_campaign'] ?? null, 'requirement' => $d['requirement'] ?? $d['message'] ?? null,
            'external_id' => ! empty($d['external_id']) ? "{$i->id}:{$d['external_id']}" : null] + $d;
    }

    private function touch(Integration $i): void
    {
        $i->update(['received' => $i->received + 1, 'last_received_at' => now()]);
    }

    public function lead(Request $r, string $key, LeadService $leads)
    {
        $i = $this->integration($key);
        // Honeypot: people never fill this hidden box.
        if ($r->filled('website_url')) {
            return ['ok' => true];
        }
        $res = $leads->intake($this->map($r->validate($this->rules()), $i));
        $this->touch($i);

        return ['ok' => true, 'reference' => $res['trip']->code];
    }

    /** Paid or confirmed booking from an external site: lands as a confirmed trip, once per external id. */
    public function booking(Request $r, string $key, LeadService $leads, QuoteService $quotes)
    {
        $i = $this->integration($key);
        $d = $r->validate(['external_id' => 'required|string|max:120', 'start_date' => 'required|date', 'package' => 'nullable|string|max:190', 'amount' => 'required|numeric|min:0', 'paid_amount' => 'nullable|numeric|min:0', 'transaction_ref' => 'nullable|string|max:100'] + $this->rules());
        $trip = DB::transaction(function () use ($d, $i, $leads, $quotes) {
            $trip = $leads->intake(['requirement' => $d['package'] ?? null, 'reference' => $d['external_id']] + $this->map($d, $i), true)['trip'];
            if ($trip->converted_at) {
                return $trip;
            }
            $data = $quotes->blank($trip);
            $data['others'] = [];
            // The site sends the final price, so it is carried as the selling price with no known cost.
            $data['pricing'] = ['strategy' => 'overall', 'markup_type' => 'amount', 'markup_value' => (float) $d['amount'], 'tax_on' => 'total', 'gst' => 0, 'rounding' => 1, 'discount' => 0, 'internal' => 'Synced from '.$i->name] + $data['pricing'];
            $quotes->convert($quotes->create($trip, $data));
            if (($d['paid_amount'] ?? 0) > 0) {
                Payment::create(['direction' => 'in', 'trip_id' => $trip->id, 'amount' => $d['paid_amount'], 'txn_ref' => $d['transaction_ref'] ?? null, 'paid_at' => now(), 'mode' => 'Online', 'remarks' => 'Reported by '.$i->name]);
            }

            return $trip;
        });
        $this->touch($i);

        return ['ok' => true, 'reference' => $trip->code];
    }

    /** Meta's subscription handshake for both Lead Ads and WhatsApp. */
    public function metaVerify(Request $r)
    {
        $token = config('services.meta.verify_token');
        abort_unless($token && hash_equals($token, (string) $r->query('hub_verify_token')), 403);

        return response((string) $r->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
    }

    public function meta(Request $r, LeadService $leads, WhatsappService $wa)
    {
        $secret = config('services.meta.app_secret');
        abort_unless($secret && hash_equals('sha256='.hash_hmac('sha256', $r->getContent(), $secret), (string) $r->header('X-Hub-Signature-256')), 403);

        foreach ($r->input('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $v = $change['value'] ?? [];
                match ($change['field'] ?? '') {
                    'messages' => $this->whatsapp($v, $wa), 'leadgen' => $this->leadgen($v, $leads), default => null
                };
            }
        }

        return ['ok' => true];
    }

    private function whatsapp(array $v, WhatsappService $wa): void
    {
        $account = WhatsappAccount::where('phone_number_id', $v['metadata']['phone_number_id'] ?? '')->first();
        if (! $account) {
            return;
        }
        $names = collect($v['contacts'] ?? [])->pluck('profile.name', 'wa_id');
        foreach ($v['messages'] ?? [] as $m) {
            $wa->receive($m['from'], $names[$m['from']] ?? null, $m['text']['body'] ?? $m['button']['text'] ?? '['.($m['type'] ?? 'message').']', ['account' => $account, 'wa_id' => $m['id']]);
        }
        foreach ($v['statuses'] ?? [] as $s) {
            Message::where('wa_id', $s['id'])->update(['status' => $s['status']]);
        }
    }

    private function leadgen(array $v, LeadService $leads): void
    {
        $token = config('services.meta.page_token');
        $id = preg_replace('/\D/', '', (string) ($v['leadgen_id'] ?? ''));
        if (! $token || ! $id) {
            Log::warning('Meta lead received but META_PAGE_TOKEN is missing');

            return;
        }
        $lead = Http::timeout(15)->get('https://graph.facebook.com/'.config('services.meta.version')."/$id", ['fields' => 'field_data,campaign_name,form_id', 'access_token' => $token])->throw()->json();
        $f = collect($lead['field_data'] ?? [])->mapWithKeys(fn ($x) => [strtolower($x['name']) => $x['values'][0] ?? null]);
        // A Meta integration named with the form id routes that form to its brand.
        $i = Integration::where('type', 'meta')->where('active', true)->get()->sortByDesc(fn ($x) => str_contains($x->name, (string) ($lead['form_id'] ?? '-')))->first();
        $leads->intake(['name' => $f['full_name'] ?? $f['name'] ?? 'Meta lead', 'phone' => $f['phone_number'] ?? $f['phone'] ?? '', 'email' => $f['email'] ?? null, 'destination' => $f['destination'] ?? null, 'brand_id' => $i?->brand_id, 'source' => 'Meta Ads', 'channel' => 'meta',
            'campaign' => $lead['campaign_name'] ?? null, 'requirement' => $f->except('full_name', 'name', 'phone_number', 'phone', 'email')->map(fn ($x, $k) => "$k: $x")->implode("\n"), 'external_id' => "meta:$id"]);
        $i && $this->touch($i);
    }
}
