<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The public seller page (owner, 2026-12-30): an address for each company
 * (`slug`) and an "about" text. The text a seller writes waits in
 * `about_pending` until staff approve it into `about`. A phone reveal on
 * the seller page has no product, so the lead event's product is optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique();
            $table->text('about')->nullable();
            $table->text('about_pending')->nullable();
            $table->text('about_rejected_reason')->nullable();
            $table->foreignId('about_moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('about_moderated_at')->nullable();
        });

        $taken = ['register' => true];

        foreach (DB::table('sellers')->orderBy('id')->get(['id', 'name']) as $seller) {
            $base = Str::slug($seller->name) ?: 'company';
            $slug = $base;

            for ($n = 2; isset($taken[$slug]); $n++) {
                $slug = "{$base}-{$n}";
            }

            $taken[$slug] = true;
            DB::table('sellers')->where('id', $seller->id)->update(['slug' => $slug]);
        }

        Schema::table('seller_contact_events', function (Blueprint $table) {
            $table->foreignUlid('product_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sellers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('about_moderated_by');
            $table->dropUnique(['slug']);
            $table->dropColumn(['slug', 'about', 'about_pending', 'about_rejected_reason', 'about_moderated_at']);
        });
    }
};
