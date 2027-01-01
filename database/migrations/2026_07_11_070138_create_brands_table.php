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
        Schema::create('brands', function (Blueprint $table) {
            // Normal auto-increment id — brands is a small, admin-curated
            // lookup table, unlike products (which use ULIDs).
            $table->id();
            // Plain string, not JSON-per-locale (brand names are proper
            // nouns like "Zebra"/"Honeywell", locale-invariant — matches
            // Product.name per CLAUDE.md's i18n section).
            $table->string('name')->unique();
            // Address of the public brand page; set from the name on save.
            $table->string('slug')->nullable()->unique();
            // The maker's official site, shown on the brand page.
            $table->string('website')->nullable();
            // Plain text per locale. The page is public only when all are filled.
            $table->json('description')->nullable();
            // Manufacturer brand logo (e.g. "Zebra"'s own logo), not to be
            // confused with sellers.logo_path (a marketplace vendor's own
            // company identity). Seller-uploaded via Livewire's
            // WithFileUploads; validated jpg/png, max 1MB, at the UI layer.
            $table->string('logo_path')->nullable();
            // Set for a company's own brand; one per company.
            $table->foreignId('seller_id')->nullable()->unique()->constrained()->nullOnDelete();
            // Switched off: not offered for new products and no public page; products already under it stay.
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('brands');
    }
};
