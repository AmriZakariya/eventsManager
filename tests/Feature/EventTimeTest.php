<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\EventSetting;
use App\Models\User;
use App\Support\EventTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class EventTimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Carbon::setTestNow('2026-12-22 10:00:00'); // UTC
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function event(string $tz): EventSetting
    {
        return EventSetting::create([
            'event_name' => 'Expo',
            'start_date' => '2027-01-10 09:00:00',
            'end_date'   => '2027-01-12 18:00:00',
            'timezone'   => $tz,
        ]);
    }

    public function test_casablanca_is_utc_even_with_old_timezone_data(): void
    {
        $this->event('Africa/Casablanca');

        $this->assertSame(0, EventTime::offsetMinutes());
        $this->assertSame('2026-12-22 10:00', EventTime::now()->format('Y-m-d H:i'));
    }

    public function test_other_zones_use_their_offset(): void
    {
        $this->event('Asia/Dubai');

        $this->assertSame(240, EventTime::offsetMinutes());
        $this->assertSame('2026-12-22 14:00', EventTime::now()->format('Y-m-d H:i'));
    }

    public function test_config_sends_offset_and_fresh_server_time(): void
    {
        $this->event('Asia/Dubai');

        $this->getJson('/api/config/init')
            ->assertOk()
            ->assertJsonPath('data.utc_offset_minutes', 240)
            ->assertJsonPath('data.server_time', '2026-12-22T10:00:00Z');

        // Cached config, but the clock is still current.
        Carbon::setTestNow('2026-12-22 10:03:00');
        $this->getJson('/api/config/init')
            ->assertJsonPath('data.server_time', '2026-12-22T10:03:00Z');
    }

    public function test_booking_is_checked_against_event_time(): void
    {
        $this->event('Asia/Dubai'); // event clock: 14:00
        $booker = User::factory()->create(['app_role' => User::APP_ROLE_VISITOR, 'password_is_set' => true]);
        $target = User::factory()->create(['app_role' => User::APP_ROLE_EXHIBITOR, 'password_is_set' => true]);

        // 12:00 is after server UTC (10:00) but already past at the event.
        $this->actingAs($booker)
            ->postJson('/api/book-meeting', ['target_user_id' => $target->id, 'scheduled_at' => '2026-12-22T12:00:00.000'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('scheduled_at');

        // 15:00 event time is fine; stored as sent, a trailing Z is ignored.
        $this->actingAs($booker)
            ->postJson('/api/book-meeting', ['target_user_id' => $target->id, 'scheduled_at' => '2026-12-22T15:00:00.000Z'])
            ->assertSuccessful();

        $this->assertSame('2026-12-22 15:00:00', Appointment::first()->scheduled_at->format('Y-m-d H:i:s'));
    }
}
