<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Event promotions (decided 2026-12-27): a promotion price per tier, optional start and end per event. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ride_event_tiers', function (Blueprint $table): void {
            $table->unsignedBigInteger('promotion_price_minor')->nullable()->after('price_minor');
        });

        Schema::table('ride_events', function (Blueprint $table): void {
            $table->timestamp('promotion_starts_at')->nullable()->after('booking_closes_hours');
            $table->timestamp('promotion_ends_at')->nullable()->after('promotion_starts_at');
        });
    }

    public function down(): void
    {
        Schema::table('ride_event_tiers', function (Blueprint $table): void {
            $table->dropColumn('promotion_price_minor');
        });

        Schema::table('ride_events', function (Blueprint $table): void {
            $table->dropColumn(['promotion_starts_at', 'promotion_ends_at']);
        });
    }
};
