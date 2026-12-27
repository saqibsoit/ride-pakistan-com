<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\SettingKey;
use App\Models\ScheduleRule;
use App\Support\Settings;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

/**
 * PLAN §2: Saturday and Sunday, 10:00–12:00 and 13:00–15:00 Asia/Karachi,
 * capacity from the "riders per slot" setting.
 */
class ScheduleRuleSeeder extends Seeder
{
    public function run(Settings $settings): void
    {
        $capacity = $settings->int(SettingKey::RidersPerSlot) ?? 6;

        foreach ([CarbonInterface::SATURDAY, CarbonInterface::SUNDAY] as $day) {
            foreach ([['10:00:00', '12:00:00'], ['13:00:00', '15:00:00']] as [$start, $end]) {
                ScheduleRule::query()->firstOrCreate(
                    ['day_of_week' => $day, 'start_time' => $start],
                    ['end_time' => $end, 'capacity' => $capacity, 'is_active' => true],
                );
            }
        }
    }
}
