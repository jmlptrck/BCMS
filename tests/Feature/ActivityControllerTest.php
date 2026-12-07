<?php

namespace Tests\Feature;

use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\LabelAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ActivityControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_receive_401(): void
    {
        $this->getJson(route('activities.index'))->assertUnauthorized();
    }

    #[TestWith(['Administrator', 'Inactive'])]
    #[TestWith(['Unrecognized role', 'Active'])]
    public function test_users_without_activity_access_receive_403_and_see_no_topbar_button(string $role, string $status): void
    {
        $this->actingAs(User::factory()->create(['role' => $role, 'status' => $status]));

        $this->getJson(route('activities.index'))->assertForbidden();
        $this->get(route('profile'))->assertOk()->assertDontSee('id="activity-trigger"', false);
    }

    public function test_activity_is_available_from_the_case_form_and_uses_stable_ten_entry_pages(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        $this->actingAs($user);
        for ($number = 1; $number <= 11; $number++) {
            $this->case('BRJ-TEST-'.$number)->updates()->create([
                'type' => 'created', 'message' => 'Case registered', 'user_id' => $user->id,
            ]);
        }
        LabelAudit::create(['action' => 'created', 'label_name' => 'Internal label', 'user_id' => $user->id]);

        $this->get(route('cases.create'))->assertOk()->assertSee('id="activity-trigger"', false);
        $response = $this->getJson(route('activities.index'))->assertOk()
            ->assertJsonCount(10, 'activities')
            ->assertJsonPath('activities.0.description', 'Label created')
            ->assertJsonPath('activities.1.case_number', 'BRJ-TEST-11')
            ->assertJsonPath('activities.9.case_number', 'BRJ-TEST-3');
        $this->case('BRJ-TEST-12')->updates()->create(['type' => 'created', 'message' => 'Case registered']);

        $this->getJson(route('activities.index', ['cursor' => $response->json('next_cursor')]))->assertOk()
            ->assertJsonCount(2, 'activities')
            ->assertJsonPath('activities.0.case_number', 'BRJ-TEST-2')
            ->assertJsonPath('activities.1.case_number', 'BRJ-TEST-1')
            ->assertJsonPath('next_cursor', null);
        $this->getJson(route('activities.index'))->assertOk()->assertJsonPath('activities.1.case_number', 'BRJ-TEST-12');
    }

    public function test_administrator_sees_database_maintenance_events_without_backup_secrets(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
        DB::table('maintenance_activities')->insert([
            'user_id' => $user->id,
            'event' => 'Database backup successful',
            'description' => 'Database backup successful: bjms-20261206-manual.bjmsbak',
            'created_at' => now(),
        ]);

        $this->actingAs($user)->getJson(route('activities.index', ['type' => 'administration']))
            ->assertOk()
            ->assertJsonCount(1, 'activities')
            ->assertJsonPath('activities.0.description', 'Database backup successful: bjms-20261206-manual.bjmsbak')
            ->assertJsonPath('activities.0.actor', $user->name);
    }

    public function test_search_and_filters_find_older_results_and_exclude_private_text(): void
    {
        $this->travelTo('2026-11-26 00:15:00');
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active', 'name' => 'Rosa Clerk']);
        $case = $this->case('BRJ-TEST-SEARCH');
        $this->actingAs($user);
        $hearing = $case->updates()->make([
            'type' => 'hearing', 'message' => 'Hearing status updated to Postponed. Remarks: confidential notes', 'user_id' => $user->id,
        ]);
        $hearing->created_at = '2026-11-24 18:00:00';
        $hearing->save();
        for ($index = 0; $index < 11; $index++) {
            $case->updates()->create(['type' => 'case', 'message' => 'Case updated']);
        }

        $parameters = ['type' => 'hearing', 'date' => '2026-11-25', 'timezone' => 'Asia/Manila'];
        foreach (['postponed', 'BRJ-TEST-SEARCH', 'Rosa Clerk'] as $search) {
            $this->getJson(route('activities.index', [...$parameters, 'search' => $search]))->assertOk()
                ->assertJsonCount(1, 'activities')
                ->assertJsonPath('activities.0.description', 'Hearing postponed')
                ->assertJsonPath('activities.0.tone', 'orange')
                ->assertJsonPath('activities.0.day', 'Yesterday')
                ->assertJsonPath('activities.0.timestamp', '2026-11-25T02:00:00+08:00')
                ->assertJsonPath('activities.0.case_url', route('cases.open', $case, absolute: false))
                ->assertJsonMissingPath('activities.0.message')
                ->assertDontSee('confidential notes');
        }
        foreach (['confidential', '%', '_'] as $search) {
            $this->getJson(route('activities.index', ['search' => $search]))->assertOk()->assertJsonCount(0, 'activities');
        }
        $this->getJson(route('activities.index', ['date' => '2026-11-24', 'timezone' => 'Asia/Manila']))
            ->assertOk()->assertJsonCount(0, 'activities');
    }

    public function test_case_viewers_only_receive_permitted_activity_and_never_receive_deleted_case_entries(): void
    {
        $staff = User::factory()->create(['role' => 'Authorized Staff', 'status' => 'Active']);
        $case = $this->case('BRJ-TEST-PRIVATE');
        $case->updates()->create(['type' => 'document', 'message' => 'Malinawong Kasabutan revision 1 prepared.']);
        $case->updates()->create(['type' => 'resolution', 'message' => 'Settlement outcome recorded for 2026-11-24.']);
        $case->updates()->create(['type' => 'certificate', 'message' => 'CFA explicitly issued.']);
        $case->updates()->create(['type' => 'document', 'message' => 'Summons revision 2: Issued explicitly recorded.']);
        $case->updates()->create(['type' => 'note', 'message' => 'Private note']);
        $case->updates()->create(['type' => 'status', 'message' => 'Case status changed from Received to Scheduled. Ignore notes ending to Settled.']);
        $deleted = $this->case('BRJ-TEST-DELETED');
        $deleted->updates()->create(['type' => 'created', 'message' => 'Case registered']);
        $deleted->delete();
        LabelAudit::create(['action' => 'updated', 'label_name' => 'Internal label']);

        $this->actingAs($staff)->getJson(route('activities.index'))->assertOk()
            ->assertJsonCount(2, 'activities')
            ->assertJsonPath('activities.0.description', 'Case status changed to Scheduled')
            ->assertJsonPath('activities.1.description', 'Summons issuance recorded')
            ->assertDontSee('BRJ-TEST-DELETED');
        $this->getJson(route('activities.index', ['type' => 'administration']))->assertOk()->assertJsonCount(0, 'activities');
    }

    public function test_invalid_filters_and_cursor_receive_422(): void
    {
        $user = User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);

        $this->actingAs($user)->getJson(route('activities.index', ['date' => 'yesterday', 'type' => 'unknown', 'timezone' => 'unknown']))
            ->assertUnprocessable()->assertJsonValidationErrors(['date', 'type', 'timezone']);
        $this->getJson(route('activities.index', ['cursor' => 'invalid']))->assertUnprocessable()->assertJsonValidationErrors('cursor');
    }

    private function case(string $number): CaseModel
    {
        return CaseModel::create([
            'case_number' => $number,
            'title' => 'Test complaint',
            'complainant_name' => 'Test complainant',
            'respondent_name' => 'Test respondent',
            'category_id' => CaseCategory::firstOrCreate(['name' => 'Activity test category'])->id,
            'complaint_date' => '2025-01-01',
            'incident_date' => '2025-01-01',
            'complaint_description' => 'Test details',
            'incident_location' => 'Test location',
        ]);
    }
}
