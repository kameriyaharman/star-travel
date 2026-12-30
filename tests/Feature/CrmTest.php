<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Booking;
use App\Models\Brand;
use App\Models\Hotel;
use App\Models\Integration;
use App\Models\Payable;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Supplier;
use App\Models\Trip;
use App\Models\User;
use App\Services\FinanceService;
use App\Services\LeadService;
use App\Services\QuoteService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 9811100000;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flush();
        $this->withoutVite();
        Storage::fake();
        Carbon::setTestNow('2026-12-29 11:00:00');
    }

    private function user(string $role, array $more = []): User
    {
        return User::create($more + ['name' => ucfirst($role).User::count(), 'email' => uniqid().'@t.test', 'password' => 'password1', 'role' => $role])->refresh();
    }

    private function sales(int $n): array
    {
        return array_map(fn () => $this->user('sales_exec', ['takes_leads' => true]), range(1, $n));
    }

    private function lead(array $d = []): Trip
    {
        return app(LeadService::class)->intake($d + ['name' => 'Guest', 'phone' => (string) $this->n++, 'source' => 'Website', 'destination' => 'Ujjain', 'nights' => 2, 'start_date' => '2027-01-20'])['trip'];
    }

    private function converted(float $cost = 8000): Trip
    {
        $s = Supplier::firstOrCreate(['name' => 'Hotel Bhavya', 'type' => 'hotel']);
        $h = Hotel::firstOrCreate(['name' => 'Hotel Bhavya', 'city' => 'Ujjain'], ['supplier_id' => $s->id]);
        $t = $this->lead();
        $q = app(QuoteService::class);
        $data = $q->blank($t);
        $data['hotels'] = [['hotel_id' => $h->id, 'hotel' => $h->name, 'nights' => 2, 'rooms' => 2, 'double' => $cost / 4]];

        return $q->convert($q->create($t, $data));
    }

    public function test_design_example_prices_to_82600(): void
    {
        $h = fn ($d, $c, $n) => ['rooms' => 1, 'double' => $d, 'cweb_qty' => 1, 'cweb' => $c, 'nights' => $n];
        $p = QuoteService::price(['hotels' => [$h(6500, 1200, 2), $h(8500, 1400, 1), $h(7000, 1200, 2)], 'transport' => [['cost' => 22800]], 'activities' => [['price' => 3900]],
            'adults' => 2, 'children' => 1, 'pricing' => ['markup_value' => 15, 'gst' => 5, 'rounding' => 100]]);
        $this->assertEquals([68400, 10260, 3933, 82600], [$p['cost'], $p['markup'], $p['tax'], $p['selling']]);
    }

    public function test_fifty_leads_are_shared_equally(): void
    {
        $this->sales(5);
        $this->user('sales_exec', ['takes_leads' => true, 'available' => false]);
        foreach (range(1, 50) as $_) {
            $this->lead();
        }
        $this->assertEquals([10, 10, 10, 10, 10], Trip::selectRaw('count(*) c')->groupBy('user_id')->pluck('c')->all());
    }

    public function test_seven_people_get_seven_or_eight(): void
    {
        $this->sales(7);
        foreach (range(1, 50) as $_) {
            $this->lead();
        }
        $this->assertEquals([7, 7, 7, 7, 7, 7, 8], Trip::selectRaw('count(*) c')->groupBy('user_id')->pluck('c')->sort()->values()->all());
    }

    public function test_night_leads_wait_until_morning(): void
    {
        $this->sales(2);
        Carbon::setTestNow('2026-12-29 21:00:00');
        $t = $this->lead();
        $this->assertNull($t->user_id);
        $this->assertSame(0, app(LeadService::class)->distributePending());
        Carbon::setTestNow('2026-12-30 09:01:00');
        app(LeadService::class)->tick();
        $this->assertNotNull($t->refresh()->user_id);
    }

    public function test_workload_limit_and_team_pools(): void
    {
        $b2b = $this->user('sales_exec', ['takes_leads' => true, 'team' => 'b2b', 'max_workload' => 1]);
        $this->assertNull($this->lead()->user_id);
        $this->assertSame($b2b->id, $this->lead(['segment' => 'b2b'])->user_id);
        $this->assertNull($this->lead(['segment' => 'b2b'])->user_id);
    }

    public function test_same_phone_from_three_brands_is_one_trip(): void
    {
        $this->sales(3);
        $s = app(LeadService::class);
        $brand = fn ($c) => Brand::create(['name' => $c, 'code' => $c])->id;
        $a = $s->intake(['name' => 'A', 'phone' => '98000 00001', 'source' => 'Website', 'brand_id' => $brand('MP')]);
        $b = $s->intake(['name' => 'A', 'phone' => '+91 9800000001', 'source' => 'Google Ads', 'brand_id' => $brand('UT')]);
        $s->intake(['name' => 'A', 'phone' => '09800000001', 'source' => 'WhatsApp', 'brand_id' => $brand('VU')]);
        $this->assertFalse($a['duplicate']);
        $this->assertTrue($b['duplicate']);
        $this->assertSame(1, Trip::count());
        $this->assertSame(3, Trip::first()->enquiries()->count());
        $this->assertSame('Website', Trip::first()->source);
    }

    public function test_reassigning_keeps_brand_and_source(): void
    {
        [$a, $b] = $this->sales(2);
        $brand = Brand::create(['name' => 'X', 'code' => 'X']);
        $t = $this->lead(['brand_id' => $brand->id, 'source' => 'Meta Ads']);
        $to = $t->user_id === $a->id ? $b : $a;
        $this->actingAs($this->user('super_admin'))->postJson('/api/assign', ['trip_ids' => [$t->id], 'user_id' => $to->id])->assertOk();
        $this->putJson("/api/trips/{$t->id}", ['source' => 'Website', 'brand_id' => null, 'nights' => 3])->assertOk();
        $t->refresh();
        $this->assertSame([$to->id, $brand->id, 'Meta Ads', 3], [$t->user_id, $t->brand_id, $t->source, $t->nights]);
    }

    public function test_conversion_runs_once(): void
    {
        $t = $this->converted();
        app(QuoteService::class)->convert($t->quotes()->first());
        $this->assertSame(1, Booking::count());
        $this->assertSame(2, $t->instalments()->count());
        $this->assertEquals($t->package_amount, $t->instalments()->sum('amount'));
    }

    public function test_confirming_a_booking_posts_the_ledger_once(): void
    {
        $t = $this->converted();
        $this->actingAs($this->user('ops_manager'));
        $b = $t->bookings()->first();
        $this->putJson("/api/bookings/{$b->id}", ['status' => 'confirmed'])->assertStatus(422);
        $this->assertSame('pending', $b->refresh()->status);
        $this->putJson("/api/bookings/{$b->id}", ['status' => 'confirmed', 'actual_cost' => 7800])->assertOk();
        $this->putJson("/api/bookings/{$b->id}", ['status' => 'checked_in', 'extra_cost' => 200])->assertOk();
        $this->assertSame(1, Payable::count());
        $this->assertEquals(8000, Payable::first()->amount);
        $this->putJson("/api/bookings/{$b->id}", ['status' => 'cancelled'])->assertOk();
        $this->assertSame(0, Payable::count());
    }

    private function owed(array $amounts): Supplier
    {
        $s = Supplier::create(['name' => 'Hotel Bhavya', 'type' => 'hotel']);
        foreach ($amounts as $a) {
            Payable::create(['supplier_id' => $s->id, 'description' => 'Stay', 'amount' => $a, 'service_date' => '2026-12-01', 'due_date' => '2026-12-20']);
        }

        return $s;
    }

    private function settle(Supplier $s, array $alloc, string $ref = 'UTR1')
    {
        return $this->postJson("/api/finance/suppliers/{$s->id}/settle", ['amount' => array_sum($alloc), 'paid_at' => '2026-12-29 10:00', 'mode' => 'UPI', 'txn_ref' => $ref, 'allocations' => json_encode($alloc)]);
    }

    public function test_bulk_settlement_leaves_the_right_balance(): void
    {
        $this->actingAs($this->user('finance_manager'));
        $s = $this->owed([60000, 50000, 40000]);
        [$a, $b, $c] = Payable::pluck('id')->all();
        $id = $this->settle($s, [$a => 60000, $b => 40000])->assertCreated()->json('id');
        // Unverified money is reserved but not counted as paid.
        $this->assertEquals(150000, app(FinanceService::class)->supplierBalances()->first()['outstanding']);
        $this->settle($s, [$a => 100], 'UTR2')->assertStatus(422);
        $this->postJson("/api/finance/payments/$id/verify", ['status' => 'verified'])->assertOk();
        $row = app(FinanceService::class)->supplierBalances()->first();
        $this->assertEquals([100000, 50000], [$row['paid'], $row['outstanding']]);
        $this->assertSame(['paid', 'partial', 'unpaid'], Payable::orderBy('id')->get()->pluck('state')->all());
        $this->settle($s, [$c => 40000], 'UTR1')->assertStatus(422);
        $this->settle($s, [$b => 10001], 'UTR3')->assertStatus(422);
        $this->settle($s, [$b => 10000, $c => 40000], 'UTR3')->assertCreated();
    }

    public function test_rejected_payment_frees_the_amount(): void
    {
        $this->actingAs($this->user('finance_manager'));
        $s = $this->owed([5000]);
        $p = Payable::value('id');
        $id = $this->settle($s, [$p => 5000])->json('id');
        $this->postJson("/api/finance/payments/$id/verify", ['status' => 'rejected'])->assertOk();
        $this->settle($s, [$p => 5000])->assertCreated();
    }

    public function test_repeat_bill_is_flagged_with_the_old_payment(): void
    {
        $this->actingAs($this->user('finance_manager'));
        $s = $this->owed([15000]);
        $p = Payable::value('id');
        $bill = ['supplier_id' => $s->id, 'payable_id' => $p, 'invoice_no' => 'B-1', 'amount' => 15000];
        $this->postJson('/api/finance/bills', $bill)->assertOk()->assertJsonPath('bill.status', 'accepted');
        $id = $this->settle($s, [$p => 15000])->json('id');
        $this->postJson("/api/finance/payments/$id/verify", ['status' => 'verified']);
        $this->postJson('/api/finance/bills', $bill)->assertOk()->assertJsonPath('bill.status', 'review')->assertJsonPath('matches.0.txn_ref', 'UTR1')->assertJsonPath('matches.0.state', 'paid');
    }

    public function test_customer_payment_counts_after_verification(): void
    {
        $t = $this->converted();
        $this->actingAs($this->user('finance_manager'));
        $id = $this->post("/api/finance/trips/{$t->id}/payments", ['amount' => 1000, 'paid_at' => '2026-12-29', 'mode' => 'UPI', 'proof' => UploadedFile::fake()->image('a.jpg')])->assertCreated()->json('id');
        $money = fn () => app(FinanceService::class)->tripMoney()->first();
        $this->assertEquals(0, $money()['received']);
        $this->postJson("/api/finance/payments/$id/verify", ['status' => 'verified'])->assertStatus(422);
        $this->postJson("/api/finance/payments/$id/verify", ['status' => 'verified', 'txn_ref' => 'T1'])->assertOk();
        $this->assertEquals($t->package_amount - 1000, $money()['outstanding']);
        $this->get('/api/files/'.Payment::find($id)->proof)->assertOk();
        $this->get("/api/payments/$id/receipt")->assertOk();
    }

    public function test_profit_matches_plan_example(): void
    {
        $t = $this->converted();
        $t->update(['package_amount' => 30000, 'tax_amount' => 0, 'commission' => 1000]);
        $s = Supplier::first();
        $t->bookings()->delete();
        foreach (['hotel' => 10000, 'transport' => 8000, 'activity' => 2000] as $type => $c) {
            $t->bookings()->create(['type' => $type, 'title' => $type, 'supplier_id' => $s->id, 'actual_cost' => $c, 'status' => 'confirmed']);
        }
        $t->expenses()->create(['category' => 'Other', 'amount' => 500, 'spent_on' => today()]);
        $m = app(FinanceService::class)->tripMoney()->first();
        $this->assertEquals([21500, 8500, 28.33], [$m['spent'], $m['actual_profit'], $m['margin']]);
    }

    public function test_cancellation_makes_a_refund_due(): void
    {
        $t = $this->converted();
        $this->actingAs($this->user('finance_manager'));
        Payment::create(['direction' => 'in', 'trip_id' => $t->id, 'amount' => 5000, 'paid_at' => now(), 'status' => 'verified']);
        $this->postJson("/api/trips/{$t->id}/amend", ['type' => 'cancellation', 'reason' => 'Ill', 'new_amount' => 2000])->assertSuccessful()->assertJsonPath('refund_due', 3000);
        $this->postJson("/api/finance/trips/{$t->id}/payments", ['direction' => 'refund', 'amount' => 3500, 'paid_at' => '2026-12-29', 'mode' => 'Cash'])->assertStatus(422);
        $id = $this->postJson("/api/finance/trips/{$t->id}/payments", ['direction' => 'refund', 'amount' => 3000, 'paid_at' => '2026-12-29', 'mode' => 'Cash'])->assertCreated()->json('id');
        $this->postJson("/api/finance/payments/$id/verify", ['status' => 'verified'])->assertOk();
        $this->assertEquals(0, app(FinanceService::class)->tripMoney()->first()['outstanding']);
    }

    public function test_sales_sees_only_own_trips_and_no_finance(): void
    {
        [$a, $b] = $this->sales(2);
        $t = $this->lead();
        $other = $t->user_id === $a->id ? $b : $a;
        $this->actingAs($other);
        $this->getJson("/api/trips/{$t->id}")->assertForbidden();
        $this->getJson('/api/trips')->assertOk()->assertJsonPath('page.total', 0);
        foreach (['finance/summary', 'finance/transactions', 'operations', 'settings', 'reports/team', 'distribution', 'masters/suppliers', 'masters/brands'] as $u) {
            $this->getJson("/api/$u")->assertForbidden();
        }
        $this->postJson('/api/assign', ['trip_ids' => [$t->id], 'user_id' => $other->id])->assertForbidden();
        auth()->logout();
        $this->getJson('/api/trips')->assertUnauthorized();
    }

    public function test_guest_link_hides_cost_and_accepts_once(): void
    {
        $sales = $this->sales(1)[0];
        $t = $this->lead();
        $s = app(QuoteService::class);
        $data = $s->blank($t);
        $data['others'] = [['name' => 'Guide', 'cost' => 1000, 'type' => 'service']];
        $data['pricing']['internal'] = 'SECRET';
        $q = $s->create($t, $data);
        $this->postJson("/api/guest/{$q->token}/accept")->assertStatus(422);
        $this->actingAs($sales)->postJson("/api/quotes/{$q->id}/send", ['via' => 'whatsapp'])->assertOk();
        auth()->logout();
        $body = $this->getJson("/api/guest/{$q->token}")->assertOk()->getContent();
        $this->assertStringNotContainsString('SECRET', $body);
        $this->assertStringNotContainsString('markup', $body);
        $this->assertSame(1, $q->refresh()->views);
        $this->postJson("/api/guest/{$q->token}/accept")->assertOk();
        $this->postJson("/api/guest/{$q->token}/accept")->assertOk();
        $this->assertSame(1, Booking::count());
        $this->actingAs($sales)->putJson("/api/quotes/{$q->id}", ['data' => $data])->assertStatus(422);
        $this->get("/api/guest/{$q->token}/pdf")->assertOk();
    }

    public function test_low_markup_needs_a_manager(): void
    {
        $sales = $this->sales(1)[0];
        $t = $this->lead();
        $s = app(QuoteService::class);
        $data = $s->blank($t);
        $data['others'] = [['name' => 'x', 'cost' => 1000]];
        $data['pricing']['markup_value'] = 2;
        $q = $s->create($t, $data);
        $this->actingAs($sales)->postJson("/api/quotes/{$q->id}/send", ['via' => 'link'])->assertStatus(422);
        $this->actingAs($this->user('super_admin'))->postJson("/api/quotes/{$q->id}/send", ['via' => 'link'])->assertOk();
    }

    public function test_website_and_booking_hooks(): void
    {
        $this->sales(1);
        $i = Integration::create(['name' => 'Site', 'type' => 'booking_site', 'key' => 'k1']);
        $this->postJson('/api/hooks/lead/bad', ['name' => 'A', 'phone' => '9800000009'])->assertUnauthorized();
        $this->postJson('/api/hooks/lead/k1', ['name' => 'A', 'phone' => '9800000009', 'utm_source' => 'google'])->assertOk();
        $this->assertSame('Google Ads', Trip::first()->source);
        $b = ['external_id' => 'WEB-1', 'name' => 'B', 'phone' => '9800000010', 'start_date' => '2027-02-01', 'nights' => 2, 'adults' => 2, 'amount' => 12000, 'paid_amount' => 4000, 'transaction_ref' => 'PG1', 'destination' => 'Ujjain'];
        $this->postJson('/api/hooks/booking/k1', $b)->assertOk();
        $this->postJson('/api/hooks/booking/k1', $b)->assertOk();
        $this->assertSame(1, Payment::count());
        $t = Trip::where('reference', 'WEB-1')->sole();
        $this->assertEquals([12000, 'converted'], [$t->package_amount, $t->stage]);
        $this->assertSame(2, $i->refresh()->received ? 2 : 0);
        $this->postJson('/api/hooks/meta', [])->assertForbidden();
    }

    public function test_every_report_loads(): void
    {
        $this->sales(2);
        $this->converted();
        $this->actingAs($this->user('super_admin'));
        foreach (['team', 'brands', 'sources', 'destinations', 'segments', 'trips', 'campaigns', 'cost-per-lead', 'dropped', 'employees', 'bookings', 'vendor-volume', 'collections', 'monthly', 'customer-outstanding', 'supplier-outstanding', 'settlements', 'verification', 'expenditure', 'trip-profit', 'brand-profit', 'commission'] as $r) {
            $this->getJson("/api/reports/$r")->assertOk()->assertJsonStructure(['columns', 'rows']);
        }
        foreach (['me', 'alerts', 'find?q=gu', 'dashboard', 'tasks', 'trips', 'quotes', 'operations', 'bookings', 'calendar?from=2026-12-01&to=2027-02-01', 'finance/summary', 'finance/receivables', 'finance/suppliers', 'finance/transactions?q=100', 'finance/bills', 'finance/expenses', 'settings', 'distribution', 'duplicates', 'chats', 'amendments', 'activity', 'downloads', 'masters/customers', 'masters/agents', 'masters/hotel-rates', 'library?destination=Ujjain'] as $u) {
            $this->getJson("/api/$u")->assertOk();
        }
        $this->assertGreaterThan(0, Alert::count() + Quote::count());
    }

    public function test_setup_link_works_only_with_a_long_matching_key(): void
    {
        $this->get('/setup/')->assertOk();
        $this->get('/setup/anything')->assertNotFound();
        config(['crm.setup_key' => 'short']);
        $this->get('/setup/short')->assertNotFound();
        config(['crm.setup_key' => str_repeat('k', 24), 'crm.admin_password' => 'secret-pass', 'crm.demo_data' => false]);
        $this->get('/setup/'.str_repeat('k', 24))->assertOk()->assertSee('Done');
        $this->assertDatabaseCount('users', 1);
        $this->get('/trips/3')->assertOk();
    }
}
