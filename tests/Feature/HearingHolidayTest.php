<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HearingHolidayTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_embeds_verified_holidays_and_source_references_for_offline_use(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']))
            ->get(route('hearings.index'))->assertOk()->assertSee('calendar-selected-holidays')->assertSee('Holiday');
        preg_match('~<script id="hearing-holiday-data" type="application/json">(.+?)</script>~s', $response->getContent(), $matches);
        $data = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('Maundy Thursday', $data['dates']['2026-04-02'][0]['name']);
        $this->assertSame('Maundy Thursday', $data['dates']['2027-03-25'][0]['name']);
        $this->assertSame('Digos City', $data['dates']['2026-07-20'][0]['area']);
        $this->assertSame('Araw ng Davao del Sur', $data['dates']['2026-07-01'][0]['name']);
        $this->assertArrayNotHasKey('2026-09-08', $data['dates']);
        $this->assertArrayNotHasKey('2027-03-20', $data['dates']);
        $this->assertArrayNotHasKey('2026-02-25', $data['dates']);
        foreach ($data['dates'] as $date => $entries) {
            $this->assertSame($date, \DateTimeImmutable::createFromFormat('!Y-m-d', $date)->format('Y-m-d'));
            foreach ($entries as $entry) {
                $this->assertNotEmpty($entry['name']);
                $this->assertArrayHasKey($entry['source'], $data['sources']);
                $this->assertStringStartsWith('https://', $data['sources'][$entry['source']]['url']);
            }
        }
    }

    public function test_calendar_retains_overlapping_holidays_and_escapes_embedded_names(): void
    {
        config(['hearing_holidays.dates.2026-07-01' => [
            ['name' => 'Province holiday', 'type' => 'Public holiday', 'area' => 'Davao del Sur', 'source' => '6380'],
            ['name' => 'Local <script>alert("holiday")</script>', 'type' => 'Special non-working holiday', 'area' => 'Digos City', 'source' => '1350'],
        ]]);
        $response = $this->actingAs(User::factory()->create(['role' => 'Administrator', 'status' => 'Active']))->get(route('hearings.index'))->assertOk();
        $response->assertDontSee('<script>alert("holiday")</script>', false);
        preg_match('~<script id="hearing-holiday-data" type="application/json">(.+?)</script>~s', $response->getContent(), $matches);
        $this->assertCount(2, json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['dates']['2026-07-01']);
        $this->assertDatabaseCount('mediation_sessions', 0);
    }
}
