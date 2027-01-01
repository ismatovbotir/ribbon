<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sellers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Public page /sellers/{slug}.
            $table->string('slug')->nullable()->unique();
            // The brand name this company sells its own products under.
            $table->string('brand_name', 60)->nullable();
            // From the business register (hippo.uz), for the approval check.
            $table->string('director')->nullable();
            $table->text('address');
            $table->foreignId('country_id')->constrained();
            $table->foreignId('region_id')->constrained();
            $table->foreignId('city_id')->constrained();
            $table->string('vat_number');
            $table->string('vat_reg_code', 20)->nullable();
            $table->string('district_code', 10)->nullable();
            $table->json('branches')->nullable();
            $table->string('phone');
            // Yandex Maps link to the company, shown to buyers.
            $table->string('map_url', 500)->nullable();
            // Public description; a new text waits in about_pending until staff approve it.
            $table->text('about')->nullable();
            $table->text('about_pending')->nullable();
            $table->text('about_rejected_reason')->nullable();
            $table->foreignId('about_moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('about_moderated_at')->nullable();
            // The seller company's own logo (distinct from brands.logo_path,
            // which is a product manufacturer brand). Seller-uploaded, may
            // be added later from the dashboard rather than at registration
            // — validated jpg/png, max 1MB, at the UI layer.
            $table->string('logo_path')->nullable();
            // Public B2B info shown on product pages. Null = not stated.
            $table->boolean('is_vat_payer')->nullable();
            $table->json('payment_methods')->nullable();
            $table->text('warranty_info')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'suspended'])->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejected_reason')->nullable();
            // Last day the manual monthly subscription covers (inclusive).
            // Null = never paid. Visibility is computed from this, never by
            // changing `status` (see Product::scopeVisibleOnStorefront()).
            $table->date('subscription_paid_until')->nullable();
            $table->boolean('free_period_eligible')->default(true);
            $table->date('free_period_starts_on')->nullable();
            $table->timestamps();

            // Storefront visibility scope (seller approved) + admin moderation lists.
            $table->index(['status', 'created_at']);
            // Geography foreign keys: "is this place still in use" checks.
            $table->index('country_id');
            $table->index('region_id');
            $table->index('city_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sellers');
    }
};
