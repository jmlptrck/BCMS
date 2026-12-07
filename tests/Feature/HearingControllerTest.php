<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseDocument;
use App\Models\CaseModel;
use App\Models\CaseParty;
use App\Models\CaseUpdate;
use App\Models\MediationSession;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HearingControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_hearing_creation_converts_manual_time_and_assigns_lupon_members(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $member = User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']);

        $response = $this->actingAs($user)->post(route('hearings.store'), [
            'case_id' => $case->id,
            'title' => 'Initial mediation',
            'scheduled_date' => '2026-12-01',
            'scheduled_hour' => '12',
            'scheduled_minute' => '05',
            'scheduled_period' => 'AM',
            'location' => 'Barangay hall',
            'member_ids' => [$member->id],
        ]);

        $response->assertSessionHasNoErrors();
        $hearing = MediationSession::query()->sole();

        $response->assertRedirect(route('hearings.show', $hearing))
            ->assertSessionHas('success', 'Hearing scheduled successfully.');
        $this->assertSame('2026-12-01 00:05:00', $hearing->scheduled_at->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('session_members', [
            'mediation_session_id' => $hearing->id,
            'user_id' => $member->id,
            'attendance_status' => 'Scheduled',
        ]);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Scheduled']);
    }

    public function test_hearing_creation_rejects_out_of_range_time_and_non_lupon_members(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $nonMember = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $response = $this->actingAs($user)->from(route('hearings.create'))->post(route('hearings.store'), [
            'case_id' => $case->id,
            'title' => 'Invalid mediation',
            'scheduled_date' => '2026-12-01',
            'scheduled_hour' => '13',
            'scheduled_minute' => '60',
            'scheduled_period' => 'AM',
            'location' => 'Barangay hall',
            'member_ids' => [$nonMember->id],
        ]);

        $response->assertRedirect(route('hearings.create'))
            ->assertSessionHasErrors(['scheduled_hour', 'scheduled_minute', 'member_ids.0']);
        $this->assertDatabaseCount('mediation_sessions', 0);
    }

    public function test_hearing_update_saves_manual_time_and_preserves_member_attendance(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Scheduled');
        $member = User::factory()->create(['role' => 'Lupon Member', 'status' => 'Active']);
        $hearing = MediationSession::create([
            'case_id' => $case->id,
            'title' => 'Initial mediation',
            'scheduled_at' => '2026-12-01 09:00:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);
        $hearing->members()->attach($member->id, [
            'attendance_status' => 'Present',
            'role_name' => 'Chairperson',
        ]);

        $response = $this->actingAs($user)->put(route('hearings.update', $hearing), [
            'title' => 'Updated mediation',
            'scheduled_date' => '2026-12-02',
            'scheduled_hour' => '1',
            'scheduled_minute' => '45',
            'scheduled_period' => 'PM',
            'location' => 'Updated hall',
            'status' => 'Under Mediation',
            'member_ids' => [$member->id],
        ]);

        $response->assertRedirect(route('hearings.show', $hearing))
            ->assertSessionHas('success', 'Hearing updated.');
        $this->assertDatabaseHas('mediation_sessions', [
            'id' => $hearing->id,
            'scheduled_at' => '2026-12-02 13:45:00',
            'status' => 'Under Mediation',
        ]);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Under Mediation']);
        $this->assertDatabaseHas('session_members', [
            'mediation_session_id' => $hearing->id,
            'user_id' => $member->id,
            'attendance_status' => 'Present',
            'role_name' => 'Chairperson',
        ]);
    }

    public function test_hearing_dropdown_excludes_terminal_cases_and_shows_current_status(): void
    {
        $user = $this->administrator();
        $eligibleCase = $this->createCase('Received');
        $settledCase = $this->createCase('Settled');

        $response = $this->actingAs($user)->get(route('hearings.create'));

        $response->assertOk()
            ->assertSee($eligibleCase->case_number)
            ->assertSee('Current status: Received')
            ->assertDontSee($settledCase->case_number);
    }

    public function test_closed_case_hearing_attempt_is_friendly_and_does_not_create_a_session(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Closed');
        $case->update(['closed_at' => now()]);

        $this->actingAs($user)->get(route('hearings.create'))
            ->assertOk()
            ->assertDontSee($case->case_number);

        $response = $this->actingAs($user)
            ->from(route('hearings.create'))
            ->post(route('hearings.store'), [
                'case_id' => $case->id,
                'title' => 'Closed case schedule',
                'scheduled_date' => '2026-12-01',
                'scheduled_hour' => '10',
                'scheduled_minute' => '00',
                'scheduled_period' => 'AM',
                'location' => 'Barangay hall',
            ]);

        $response->assertRedirect(route('hearings.create'))
            ->assertSessionHasErrors(['case_id' => 'Closed cases cannot receive new hearing schedules.']);
        $this->assertDatabaseCount('mediation_sessions', 0);

        $this->actingAs($user)->get(route('cases.show', $case))
            ->assertOk()
            ->assertSee('Case Closed — Read-Only Mode.')
            ->assertDontSee('Schedule hearing</a>', false);
    }

    public function test_status_only_closed_case_cannot_be_changed_through_direct_hearing_route(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Closed');
        $hearing = MediationSession::create([
            'case_id' => $case->id,
            'title' => 'Historical hearing',
            'scheduled_at' => '2026-12-02 13:45:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);

        $this->actingAs($user)
            ->patch(route('hearings.status', $hearing), [
                'status' => 'Completed',
                'remarks' => 'Attempted direct update.',
            ])
            ->assertSessionHasErrors(['case' => 'This case is already closed and can only be viewed.']);

        $this->assertDatabaseHas('mediation_sessions', [
            'id' => $hearing->id,
            'status' => 'Scheduled',
            'notes' => null,
        ]);
    }

    public function test_hearing_calendar_uses_scheduled_cases_calendar_details_order(): void
    {
        $user = $this->administrator();

        $response = $this->actingAs($user)->get(route('hearings.index'));
        $html = $response->getContent();

        $this->assertLessThan(strpos($html, 'Monthly hearing calendar'), strpos($html, 'Scheduled hearings'));
        $this->assertLessThan(strpos($html, 'Selected hearing details'), strpos($html, 'Monthly hearing calendar'));
        $response->assertSee('hearing-calendar-layout', false);
    }

    public function test_calendar_does_not_expose_summons_or_officer_return_records(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Scheduled');
        $party = CaseParty::create(['case_id' => $case->id, 'role' => 'respondent', 'full_name' => 'Second Calendar Respondent', 'active' => true]);
        $first = MediationSession::create(['case_id' => $case->id, 'title' => 'First hearing', 'scheduled_at' => '2026-12-02 09:00:00', 'status' => 'Scheduled', 'location' => 'Barangay hall']);
        $second = MediationSession::create(['case_id' => $case->id, 'title' => 'Second hearing', 'scheduled_at' => '2027-01-03 10:00:00', 'status' => 'Scheduled', 'location' => 'Barangay hall']);
        $document = CaseDocument::create(['case_id' => $case->id, 'hearing_id' => $first->id, 'party_id' => $party->id, 'type' => 'summons', 'revision' => 1, 'status' => 'Issued', 'snapshot' => ['recipient' => $party->full_name], 'html' => '<p>Summons</p>']);
        DB::table('summons_services')->insert(['case_document_id' => $document->id, 'case_id' => $case->id, 'hearing_id' => $first->id, 'party_id' => $party->id, 'status' => 'Served', 'officer' => 'Calendar Serving Officer', 'remarks' => 'Delivered in person.']);

        $response = $this->actingAs($user)->get(route('hearings.index'));

        $response->assertOk();
        preg_match('/<script id="hearing-calendar-data" type="application\/json">(.*?)<\/script>/s', $response->getContent(), $matches);
        $hearings = collect(json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR))->keyBy('id');
        $this->assertSame('Second Calendar Respondent', $hearings[$first->id]['respondents']);
        $this->assertArrayNotHasKey('documents', $hearings[$first->id]);
        $this->assertArrayNotHasKey('services', $hearings[$first->id]);
        $this->assertStringNotContainsString('Summons and Officer’s Return', $response->getContent());
        $this->assertStringNotContainsString('Calendar Serving Officer', $response->getContent());
        $this->assertSame('2027-01-03', $hearings[$second->id]['date']);
        $this->assertSame('Review the schedule and prepare notices and summons. Record service and attendance when applicable.', $hearings[$second->id]['guidance']);
    }

    public function test_hearing_activity_transitions_case_and_noop_updates_add_no_history(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $this->actingAs($user)->post(route('hearings.store'), [
            'case_id' => $case->id,
            'title' => 'Initial mediation',
            'scheduled_date' => '2026-12-01',
            'scheduled_hour' => '10',
            'scheduled_minute' => '00',
            'scheduled_period' => 'AM',
            'location' => 'Barangay hall',
        ])->assertRedirect();
        $hearing = MediationSession::query()->sole();

        $payload = [
            'title' => 'Initial mediation',
            'scheduled_date' => '2026-12-01',
            'scheduled_hour' => '10',
            'scheduled_minute' => '00',
            'scheduled_period' => 'AM',
            'location' => 'Barangay hall',
            'status' => 'Under Mediation',
            'member_ids' => [],
        ];
        $this->actingAs($user)->put(route('hearings.update', $hearing), $payload)
            ->assertRedirect(route('hearings.show', $hearing));
        $historyCount = $case->updates()->count();

        $this->actingAs($user)->put(route('hearings.update', $hearing), $payload)
            ->assertRedirect(route('hearings.show', $hearing));

        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Under Mediation']);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'type' => 'status',
            'message' => 'Case status changed from Scheduled to Under Mediation. Hearing proceeding activity recorded.',
        ]);
        $this->assertSame($historyCount, $case->updates()->count());
    }

    public function test_hearing_activity_records_conciliation_for_an_eligible_case(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Pending Conciliation');
        $hearing = MediationSession::create([
            'case_id' => $case->id,
            'title' => 'Conciliation session',
            'scheduled_at' => '2026-12-01 10:00:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);

        $response = $this->actingAs($user)->put(route('hearings.update', $hearing), [
            'title' => $hearing->title,
            'scheduled_date' => '2026-12-01',
            'scheduled_hour' => '10',
            'scheduled_minute' => '00',
            'scheduled_period' => 'AM',
            'location' => $hearing->location,
            'status' => 'Under Conciliation',
            'member_ids' => [],
        ]);

        $response->assertRedirect(route('hearings.show', $hearing))
            ->assertSessionHas('success', 'Hearing updated.');
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Under Conciliation']);
        $this->assertDatabaseHas('case_updates', [
            'case_id' => $case->id,
            'type' => 'status',
            'message' => 'Case status changed from Pending Conciliation to Under Conciliation. Hearing proceeding activity recorded.',
        ]);
    }

    public function test_unresolved_case_can_schedule_conciliation_only_before_final_proceedings_are_recorded(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Unresolved');

        $this->actingAs($user)->get(route('hearings.create'))
            ->assertOk()
            ->assertSee($case->case_number);

        $this->actingAs($user)->post(route('hearings.store'), [
            'case_id' => $case->id,
            'title' => 'Conciliation hearing',
            'scheduled_date' => '2026-12-02',
            'scheduled_hour' => '10',
            'scheduled_minute' => '00',
            'scheduled_period' => 'AM',
            'location' => 'Barangay hall',
        ])->assertRedirect();

        $hearing = $case->mediationSessions()->sole();
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Pending Conciliation']);

        $this->actingAs($user)->put(route('hearings.update', $hearing), [
            'title' => 'Conciliation hearing',
            'scheduled_date' => '2026-12-02',
            'scheduled_hour' => '10',
            'scheduled_minute' => '00',
            'scheduled_period' => 'AM',
            'location' => 'Barangay hall',
            'status' => 'Under Conciliation',
            'member_ids' => [],
        ])->assertRedirect(route('hearings.show', $hearing));
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Under Conciliation']);

        $this->actingAs($user)->post(route('resolutions.store'), [
            'case_id' => $case->id,
            'final_resolution' => 'No agreement was reached.',
            'settlement_date' => '2026-12-02',
            'successful_settlement' => '0',
            'unresolved_reason' => 'Final conciliation did not produce an agreement.',
        ])->assertRedirect(route('resolutions.index'));

        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Unresolved']);
        $this->actingAs($user)->get(route('hearings.create'))
            ->assertOk()
            ->assertDontSee($case->case_number);
    }

    public function test_users_without_hearing_permission_cannot_schedule(): void
    {
        $user = User::factory()->create(['role' => 'Viewer', 'status' => 'Active']);

        $this->actingAs($user)->get(route('hearings.create'))->assertForbidden();
    }

    public function test_authorized_user_can_update_hearing_status_without_opening_the_case(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Scheduled');
        $hearing = MediationSession::create([
            'case_id' => $case->id,
            'title' => 'Direct status hearing',
            'scheduled_at' => '2026-12-02 13:45:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);

        $this->actingAs($user)->patch(route('hearings.status', $hearing), [
            'status' => 'Postponed',
            'remarks' => 'The parties requested a new date.',
        ])->assertRedirect()->assertSessionHas('success', 'Hearing status updated.');

        $this->assertDatabaseHas('mediation_sessions', [
            'id' => $hearing->id,
            'status' => 'Postponed',
            'notes' => 'The parties requested a new date.',
        ]);
        $this->assertDatabaseHas('cases', ['id' => $case->id, 'status' => 'Scheduled']);
    }

    public function test_cancellation_and_no_show_require_remarks(): void
    {
        $user = $this->administrator();
        $case = $this->createCase('Scheduled');
        $hearing = MediationSession::create([
            'case_id' => $case->id,
            'title' => 'Remarks hearing',
            'scheduled_at' => '2026-12-02 13:45:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);

        $this->actingAs($user)->patch(route('hearings.status', $hearing), [
            'status' => 'Cancelled',
        ])->assertSessionHasErrors('remarks');

        $this->assertDatabaseHas('mediation_sessions', ['id' => $hearing->id, 'status' => 'Scheduled']);
    }

    public function test_hearing_edit_form_displays_saved_date_and_time(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $hearing = MediationSession::create([
            'case_id' => $case->id,
            'title' => 'Existing mediation',
            'scheduled_at' => '2026-12-02 13:45:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);

        $response = $this->actingAs($user)->get(route('hearings.edit', $hearing));

        $response->assertOk()
            ->assertSee('value="2026-12-02"', false)
            ->assertSee('value="1"', false)
            ->assertSee('value="45"', false)
            ->assertSee('value="PM" selected', false);
    }

    public function test_hearing_cancellation_preserves_record_and_case(): void
    {
        $user = $this->administrator();
        $case = $this->createCase();
        $hearing = MediationSession::create([
            'case_id' => $case->id,
            'title' => 'Existing mediation',
            'scheduled_at' => '2026-12-02 13:45:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);

        $response = $this->actingAs($user)->delete(route('hearings.destroy', $hearing));

        $response->assertRedirect(route('hearings.index'))
            ->assertSessionHas('success', 'Hearing cancelled. The record is preserved.');
        $this->assertDatabaseHas('mediation_sessions', ['id' => $hearing->id, 'status' => 'Cancelled']);
        $this->assertDatabaseHas('cases', ['id' => $case->id]);
    }

    public function test_hearing_cards_receive_the_case_title_and_recorded_outcome_dates(): void
    {
        $settled = $this->createCase('Settled');
        $settled->resolution()->create([
            'successful_settlement' => true, 'settlement_date' => '2026-12-05', 'final_resolution' => 'Agreement reached.',
        ]);
        $closed = $this->createCase('Closed');
        $closed->update(['closed_at' => '2026-12-08 15:00:00', 'case_outcome' => 'Unresolved']);
        $closed->outcomes()->create(['outcome_date' => '2026-12-06', 'reason' => 'No agreement.']);
        $awaitingOutcome = $this->createCase('Under Mediation');

        foreach ([$settled, $closed, $awaitingOutcome] as $case) {
            $case->mediationSessions()->create([
                'title' => 'Category-based hearing title', 'scheduled_at' => '2026-12-03 13:00:00', 'location' => 'Hall', 'status' => 'Completed',
            ]);
        }

        $response = $this->actingAs($this->administrator())->get(route('hearings.index'))->assertOk()
            ->assertSee('data-hearing-filter="resolved"', false)->assertSee('data-hearing-filter="unresolved"', false)
            ->assertDontSee('data-hearing-filter="completed"', false);
        preg_match('~<script id="hearing-calendar-data" type="application/json">(.+?)</script>~s', $response->getContent(), $matches);
        $cards = collect(json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR))->keyBy('case_number');
        $this->assertSame($settled->title, $cards[$settled->case_number]['case_title']);
        $this->assertSame('2026-12-03', $cards[$settled->case_number]['date']);
        $this->assertSame('2026-12-05', $cards[$settled->case_number]['resolved_date']);
        $this->assertSame('2026-12-06', $cards[$closed->case_number]['unresolved_date']);
        $this->assertSame('2026-12-08', $cards[$closed->case_number]['closed_date']);
        $this->assertSame('Resolved', $cards[$settled->case_number]['status_label']);
        $this->assertSame('Unresolved', $cards[$closed->case_number]['status_label']);
        $this->assertSame('Awaiting outcome', $cards[$awaitingOutcome->case_number]['status_label']);
        $this->assertSame(route('cases.show', $awaitingOutcome).'#tab-resolution', $cards[$awaitingOutcome->case_number]['outcome_url']);
        $this->assertDatabaseHas('mediation_sessions', ['case_id' => $awaitingOutcome->id, 'status' => 'Completed']);
    }

    public function test_hearing_details_track_mediation_and_conciliation_calendar_days(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
        $case = $this->createCase('Pending Conciliation');
        $case->mediationSessions()->create([
            'title' => 'Cancelled mediation',
            'hearing_type' => 'Mediation',
            'scheduled_at' => '2026-11-20 09:00:00',
            'location' => 'Barangay hall',
            'status' => 'Cancelled',
        ]);
        $case->mediationSessions()->create([
            'title' => 'First mediation',
            'hearing_type' => 'Mediation',
            'scheduled_at' => '2026-12-01 09:00:00',
            'location' => 'Barangay hall',
            'status' => 'Completed',
        ]);
        $hearing = $case->mediationSessions()->create([
            'title' => 'Conciliation session',
            'hearing_type' => 'Conciliation',
            'scheduled_at' => '2026-12-12 09:00:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);
        $pangkatUpdate = CaseUpdate::create([
            'case_id' => $case->id,
            'type' => 'status',
            'message' => 'Case status changed from For Pangkat Constitution to Pending Conciliation. Pangkat constitution recorded.',
        ]);
        $pangkatUpdate->forceFill(['created_at' => '2026-12-05 12:00:00'])->save();

        $this->actingAs($this->administrator())->get(route('hearings.show', $hearing))
            ->assertOk()
            ->assertSee('Day 9 of 15.')
            ->assertSee('Dec 16, 2026')
            ->assertSee('Day 5 of 30.')
            ->assertSee('Dec 20, 2026')
            ->assertSee('Jan 04, 2027')
            ->assertSee('does not advance case status automatically');

        $this->assertSame('Pending Conciliation', $case->fresh()->status);
    }

    public function test_non_admin_hearing_calendar_does_not_serialize_documents(): void
    {
        $case = $this->createCase('Scheduled');
        $hearing = $case->mediationSessions()->create([
            'title' => 'Scheduled mediation',
            'hearing_type' => 'Mediation',
            'scheduled_at' => '2026-12-10 09:00:00',
            'location' => 'Barangay hall',
            'status' => 'Scheduled',
        ]);
        CaseDocument::create([
            'case_id' => $case->id,
            'hearing_id' => $hearing->id,
            'type' => 'summons',
            'revision' => 1,
            'status' => 'Prepared',
            'snapshot' => ['recipient' => 'Hearing calendar respondent'],
            'html' => '<p>Summons</p>',
        ]);
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);

        $response = $this->actingAs($secretary)->get(route('hearings.index'))->assertOk();
        preg_match('~<script id="hearing-calendar-data" type="application/json">(.+?)</script>~s', $response->getContent(), $matches);
        $calendarHearings = collect(json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR))->keyBy('id');

        $this->assertArrayNotHasKey('documents', $calendarHearings[$hearing->id]);
        $this->assertStringNotContainsString('Hearing calendar respondent', $response->getContent());
    }

    private function administrator(): User
    {
        return User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
    }

    private function createCase(string $status = 'Received'): CaseModel
    {
        $complainant = Resident::create(['full_name' => 'Hearing Complainant', 'address' => 'Test address']);
        $category = CaseCategory::firstOrCreate(['name' => 'Hearing test category']);

        return CaseModel::create([
            'case_number' => 'BRJ-'.fake()->unique()->numerify('####-####'),
            'title' => 'Hearing test case',
            'complainant_id' => $complainant->id,
            'category_id' => $category->id,
            'status' => $status,
            'incident_date' => '2026-11-20',
            'complaint_date' => '2026-11-21',
            'incident_location' => 'Test location',
            'complaint_description' => 'Test complaint description',
        ]);
    }
}
