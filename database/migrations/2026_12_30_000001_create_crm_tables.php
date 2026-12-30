<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->longText('value')->nullable();
        });

        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 10)->unique();
            $t->string('logo')->nullable();
            $t->string('website')->nullable();
            $t->string('landing_url')->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('whatsapp', 20)->nullable();
            $t->string('google_ads')->nullable();
            $t->string('meta_ads')->nullable();
            $t->decimal('google_spend', 12, 2)->default(0);
            $t->decimal('meta_spend', 12, 2)->default(0);
            $t->string('color', 9)->default('#E8760A');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('brand_user', function (Blueprint $t) {
            $t->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['brand_id', 'user_id']);
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('salutation', 10)->nullable();
            $t->string('name');
            $t->string('phone', 20)->index(); // normalised, digits only
            $t->string('alt_phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('city')->nullable();
            $t->text('address')->nullable();
            $t->string('id_type', 40)->nullable();
            $t->string('id_number', 60)->nullable();
            $t->date('dob')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('agents', function (Blueprint $t) {
            $t->id();
            $t->string('agency_name');
            $t->string('agent_name')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->text('address')->nullable();
            $t->text('business_details')->nullable();
            $t->string('gstin', 20)->nullable();
            $t->decimal('markup_percent', 5, 2)->nullable(); // agent specific pricing
            $t->decimal('commission_percent', 5, 2)->default(0);
            $t->unsignedInteger('credit_days')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('trips', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('brand_id')->nullable()->constrained();
            $t->foreignId('agent_id')->nullable()->constrained();
            $t->foreignId('user_id')->nullable()->constrained(); // current owner
            $t->string('segment', 5)->default('b2c');
            $t->string('source', 40);
            $t->string('channel', 30)->default('manual'); // website|whatsapp|call|import|meta|email|manual|booking_site
            $t->string('campaign')->nullable();
            $t->string('reference')->nullable();
            $t->string('stage', 20)->default('new')->index();
            $t->string('destination')->nullable();
            $t->string('cities')->nullable();
            $t->date('start_date')->nullable()->index();
            $t->unsignedInteger('nights')->default(0);
            $t->unsignedInteger('adults')->default(2);
            $t->unsignedInteger('children')->default(0);
            $t->string('child_ages')->nullable();
            $t->unsignedInteger('foc')->default(0);
            $t->string('budget')->nullable();
            $t->string('hotel_category', 20)->nullable();
            $t->string('meal_plan', 10)->nullable();
            $t->unsignedInteger('rooms')->default(1);
            $t->string('vehicle')->nullable();
            $t->json('tags')->nullable();
            $t->text('requirement')->nullable();
            $t->text('remarks')->nullable();
            $t->decimal('package_amount', 12, 2)->default(0); // incl. tax
            $t->decimal('tax_amount', 12, 2)->default(0);
            $t->decimal('estimated_cost', 12, 2)->default(0);
            $t->decimal('commission', 12, 2)->default(0);
            $t->decimal('commission_paid', 12, 2)->default(0);
            $t->string('drop_reason')->nullable();
            $t->timestamp('received_at')->nullable()->index();
            $t->timestamp('assigned_at')->nullable();
            $t->timestamp('contacted_at')->nullable();
            $t->timestamp('converted_at')->nullable()->index();
            $t->timestamps();
        });

        // Every incoming enquiry is retained, even when it is merged into an existing trip.
        Schema::create('enquiries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('brand_id')->nullable()->constrained();
            $t->string('source', 40);
            $t->string('channel', 30);
            $t->string('campaign')->nullable();
            $t->text('message')->nullable();
            $t->boolean('duplicate')->default(false);
            $t->timestamp('reviewed_at')->nullable();
            $t->string('external_id')->nullable()->unique();
            $t->timestamps();
        });

        Schema::create('assignments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('from_user_id')->nullable()->constrained('users');
            $t->foreignId('to_user_id')->nullable()->constrained('users');
            $t->foreignId('by_user_id')->nullable()->constrained('users');
            $t->string('method', 20); // auto | manual | overnight
            $t->string('reason')->nullable();
            $t->timestamps();
        });

        Schema::create('tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->string('type', 20)->default('followup');
            $t->string('title');
            $t->dateTime('due_at')->nullable()->index();
            $t->dateTime('done_at')->nullable();
            $t->dateTime('reminded_at')->nullable();
            $t->text('outcome')->nullable();
            $t->timestamps();
        });

        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('type', 30);
            $t->text('text');
            $t->timestamps();
            $t->index('created_at');
        });

        Schema::create('alerts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->string('body')->nullable();
            $t->string('link')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        // ---- masters ----
        Schema::create('destinations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 10);
            $t->string('currency', 5)->default('INR');
            $t->string('tagline')->nullable();
            $t->string('cities')->nullable();
            $t->string('photo')->nullable();
            $t->timestamps();
        });

        Schema::create('sightseeings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('destination_id')->constrained()->cascadeOnDelete();
            $t->string('city')->nullable();
            $t->string('name');
            $t->string('duration')->nullable();
            $t->text('description')->nullable();
            $t->string('photo')->nullable();
            $t->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('type', 20); // hotel | cab | activity | other
            $t->string('name');
            $t->string('contact')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('city')->nullable();
            $t->string('gstin', 20)->nullable();
            $t->text('bank_details')->nullable();
            $t->string('upi')->nullable();
            $t->unsignedInteger('settlement_days')->default(30);
            $t->string('preferred_mode', 30)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('hotels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('destination_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('city');
            $t->unsignedTinyInteger('star')->default(3);
            $t->string('photo')->nullable();
            $t->string('phone', 20)->nullable();
            $t->timestamps();
        });

        Schema::create('hotel_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $t->date('from_date');
            $t->date('to_date');
            $t->string('meal', 5)->default('CP');
            $t->string('room', 60)->default('Deluxe');
            $t->decimal('double_rate', 10, 2);
            $t->decimal('aweb', 10, 2)->default(0);
            $t->decimal('cweb', 10, 2)->default(0);
            $t->decimal('cwoeb', 10, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('transport_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('destination_id')->nullable()->constrained()->nullOnDelete();
            $t->string('route');
            $t->string('cab_type', 60);
            $t->unsignedInteger('capacity')->default(4);
            $t->decimal('price', 10, 2);
            $t->timestamps();
        });

        Schema::create('activity_rates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('destination_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('unit', 30)->default('Per person');
            $t->decimal('price', 10, 2);
            $t->timestamps();
        });

        Schema::create('packages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('destination_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('category', 40)->nullable();
            $t->string('cities')->nullable();
            $t->unsignedInteger('nights');
            $t->decimal('price_per_person', 10, 2)->default(0);
            $t->string('photo')->nullable();
            $t->json('data');
            $t->timestamps();
        });

        // ---- quotes ----
        Schema::create('quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->unsignedInteger('version');
            $t->string('title')->nullable();
            $t->string('status', 20)->default('draft'); // draft | sent | revised | accepted | rejected
            $t->json('data');
            $t->decimal('cost', 12, 2)->default(0);
            $t->decimal('markup', 12, 2)->default(0);
            $t->decimal('discount', 12, 2)->default(0);
            $t->decimal('tax', 12, 2)->default(0);
            $t->decimal('selling', 12, 2)->default(0);
            $t->string('token', 40)->unique();
            $t->unsignedInteger('views')->default(0);
            $t->timestamp('last_viewed_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamps();
            $t->unique(['trip_id', 'version']);
        });

        // ---- operations ----
        Schema::create('bookings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained();
            $t->foreignId('quote_id')->nullable()->constrained();
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->foreignId('hotel_id')->nullable()->constrained();
            $t->string('source_key', 60)->nullable()->unique(); // makes conversion idempotent
            $t->string('type', 20); // hotel | transport | activity | flight | visa | service
            $t->string('title');
            $t->string('city')->nullable();
            $t->date('start_date')->nullable()->index();
            $t->date('end_date')->nullable();
            $t->unsignedInteger('qty')->default(1); // rooms / vehicles / tickets
            $t->unsignedInteger('nights')->default(1);
            $t->unsignedInteger('pax')->default(1);
            $t->string('room', 60)->nullable();
            $t->string('meal', 10)->nullable();
            $t->json('details')->nullable(); // route, vehicle no, driver, times, pnr, passport …
            $t->decimal('quoted_cost', 12, 2)->default(0);
            $t->decimal('actual_cost', 12, 2)->nullable();
            $t->decimal('extra_cost', 12, 2)->default(0);
            $t->decimal('customer_charge', 12, 2)->default(0); // billed on top of the package
            $t->string('status', 20)->default('pending')->index();
            $t->string('confirmation_no')->nullable();
            $t->string('voucher_no')->nullable();
            $t->string('attachment')->nullable();
            $t->text('remarks')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamps();
        });

        // ---- finance ----
        Schema::create('payables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('booking_id')->nullable()->unique()->constrained();
            $t->foreignId('trip_id')->nullable()->constrained();
            $t->string('description');
            $t->decimal('amount', 12, 2);
            $t->date('service_date')->nullable();
            $t->date('due_date')->nullable()->index();
            $t->string('invoice_no', 80)->nullable();
            $t->boolean('opening')->default(false);
            $t->boolean('disputed')->default(false);
            $t->timestamps();
        });

        Schema::create('instalments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->string('label');
            $t->decimal('amount', 12, 2);
            $t->date('due_date')->nullable();
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->string('direction', 5); // in | out | refund
            $t->foreignId('trip_id')->nullable()->constrained();
            $t->foreignId('supplier_id')->nullable()->constrained();
            $t->decimal('amount', 12, 2);
            $t->string('txn_ref', 100)->nullable()->index();
            $t->string('upi_ref', 100)->nullable();
            $t->dateTime('paid_at');
            $t->string('mode', 30)->default('UPI');
            $t->string('bank_account')->nullable();
            $t->string('proof')->nullable();
            $t->string('bill')->nullable();
            $t->text('remarks')->nullable();
            $t->string('status', 20)->default('pending'); // pending | verified | rejected
            $t->foreignId('recorded_by')->nullable()->constrained('users');
            $t->foreignId('verified_by')->nullable()->constrained('users');
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });

        Schema::create('payment_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('payable_id')->constrained();
            $t->decimal('amount', 12, 2);
            $t->unique(['payment_id', 'payable_id']);
        });

        Schema::create('vendor_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('payable_id')->nullable()->constrained();
            $t->foreignId('trip_id')->nullable()->constrained();
            $t->string('invoice_no', 80)->nullable();
            $t->string('booking_ref', 80)->nullable();
            $t->string('customer_name')->nullable();
            $t->date('service_from')->nullable();
            $t->date('service_to')->nullable();
            $t->decimal('amount', 12, 2);
            $t->string('file')->nullable();
            $t->string('status', 20)->default('accepted'); // accepted | review | rejected
            $t->json('matches')->nullable();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->timestamps();
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->nullable()->constrained();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('category', 60);
            $t->decimal('amount', 12, 2);
            $t->date('spent_on');
            $t->string('remarks')->nullable();
            $t->string('proof')->nullable();
            $t->timestamps();
        });

        Schema::create('amendments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('type', 20); // cancellation | amendment
            $t->text('reason');
            $t->decimal('old_amount', 12, 2)->default(0);
            $t->decimal('new_amount', 12, 2)->default(0);
            $t->decimal('refund_due', 12, 2)->default(0);
            $t->timestamps();
        });

        // ---- communication & integrations ----
        Schema::create('whatsapp_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('department', 30)->nullable();
            $t->string('number', 20);
            $t->string('phone_number_id', 60)->nullable()->unique();
            $t->string('business_account_id', 60)->nullable();
            $t->text('token')->nullable(); // encrypted
            $t->string('status', 20)->default('manual'); // manual | connected | error
            $t->timestamps();
        });

        Schema::create('conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('whatsapp_account_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedInteger('unread')->default(0);
            $t->timestamp('last_message_at')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('direction', 5); // in | out | note
            $t->text('body')->nullable();
            $t->string('attachment')->nullable();
            $t->string('wa_id')->nullable()->unique();
            $t->string('status', 20)->nullable();
            $t->timestamps();
        });

        Schema::create('integrations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('brand_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('type', 30); // website | booking_site | meta | google | email
            $t->string('key', 60)->unique();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('received')->default(0);
            $t->timestamp('last_received_at')->nullable();
            $t->timestamps();
        });

        Schema::create('downloads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained();
            $t->string('name');
            $t->string('filters')->nullable();
            $t->unsignedInteger('rows')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['downloads', 'integrations', 'messages', 'conversations', 'whatsapp_accounts', 'amendments', 'expenses', 'vendor_bills', 'payment_allocations', 'payments', 'instalments', 'payables', 'bookings', 'quotes', 'packages', 'activity_rates', 'transport_rates', 'hotel_rates', 'hotels', 'suppliers', 'sightseeings', 'destinations', 'alerts', 'activities', 'tasks', 'assignments', 'enquiries', 'trips', 'agents', 'customers', 'brand_user', 'brands', 'settings'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
