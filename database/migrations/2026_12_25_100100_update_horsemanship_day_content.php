<?php

declare(strict_types=1);

use App\Actions\Events\UpdateHorsemanshipDay;
use Illuminate\Database\Migrations\Migration;

/** Horsemanship Day's new page copy (decided 2026-12-25). Does nothing where the event doesn't exist. */
return new class extends Migration
{
    public function up(): void
    {
        app(UpdateHorsemanshipDay::class)->handle();
    }

    public function down(): void
    {
        // Content stays; the old texts are in the activity log.
    }
};
