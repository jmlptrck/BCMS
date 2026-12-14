<?php

namespace Tests\Feature;

use App\Models\AnnualCasePresentation;
use App\Models\CaseCategory;
use App\Models\CaseModel;
use App\Models\User;
use App\Services\BuildAnnualCasePresentation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdminLtiaPacketManagementTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(): User
    {
        return User::factory()->create(['role' => 'Administrator', 'status' => 'Active']);
    }

    private function packet(User $user, string $title = 'Saved packet', int $year = 2026): AnnualCasePresentation
    {
        return AnnualCasePresentation::create(['title' => $title, 'assessment_year' => $year, 'performance_highlights' => 'Original highlights', 'prepared_by' => $user->id,
            'snapshot' => ['summary' => ['total_cases' => 0], 'cases' => [], 'barangay' => ['name' => 'Colorado'], 'generated_at' => '2026-01-01']]);
    }

    public function test_management_has_ten_record_pages_search_and_year_filters(): void
    {
        $admin = $this->administrator();
        for ($index = 1; $index <= 12; $index++) {
            $this->packet($admin, 'Administrative packet '.$index, $index === 1 ? 2025 : 2026);
        }
        $this->actingAs($admin)->get(route('admin.ltia-packets.index'))->assertOk()->assertSee('LTIA Packet Management')->assertSee('Confirm Delete')->assertViewHas('packets', fn ($packets) => $packets->count() === 10);
        $this->get(route('admin.ltia-packets.index', ['page' => 2]))->assertOk()->assertViewHas('packets', fn ($packets) => $packets->count() === 2);
        $this->get(route('admin.ltia-packets.index', ['year' => 2025]))->assertOk()->assertViewHas('packets', fn ($packets) => $packets->count() === 1);
        foreach (['Administrative packet', $admin->name, '2025'] as $search) {
            $this->get(route('admin.ltia-packets.index', ['search' => $search]))->assertOk()->assertSee('Administrative packet');
        }
        $this->get(route('admin.ltia-packets.index', ['page' => -1]))->assertOk();
        $this->get(route('annual-presentations.index'))->assertOk()->assertSee('Manage LTIA Packets');
    }

    #[TestWith(['Barangay Secretary', 'Active'])]
    #[TestWith(['Lupon Member', 'Active'])]
    #[TestWith(['Administrator', 'Inactive'])]
    public function test_unauthorized_accounts_cannot_manage_delete_or_restore(string $role, string $status): void
    {
        $packet = $this->packet($this->administrator());
        $this->actingAs(User::factory()->create(['role' => $role, 'status' => $status]));
        $this->get(route('admin.ltia-packets.index'))->assertForbidden();
        $this->delete(route('admin.ltia-packets.destroy', $packet), ['reason' => 'Unauthorized'])->assertForbidden();
        $packet->delete();
        $this->post(route('admin.ltia-packets.restore', $packet))->assertForbidden();
        $this->assertSoftDeleted($packet);
        $this->assertDatabaseCount('maintenance_activities', 0);
    }

    public function test_deletion_requires_a_reason_and_opening_confirmation_does_not_delete(): void
    {
        $admin = $this->administrator();
        $packet = $this->packet($admin);
        $this->actingAs($admin)->get(route('admin.ltia-packets.index'))->assertOk()->assertSee($packet->title);
        foreach (['', '   ', str_repeat('x', 121)] as $reason) {
            $this->delete(route('admin.ltia-packets.destroy', $packet), ['reason' => $reason])->assertSessionHasErrors('reason');
        }
        $this->assertNotSoftDeleted($packet);
        $this->assertDatabaseCount('maintenance_activities', 0);
    }

    public function test_delete_restore_preserves_snapshot_creation_date_and_underlying_case_records(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 13));
        $admin = $this->administrator();
        $category = CaseCategory::create(['name' => 'Packet test category']);
        $case = CaseModel::create(['case_number' => 'PACKET-CASE-1', 'title' => 'Preserved case', 'category_id' => $category->id, 'complaint_date' => '2026-01-01', 'complaint_description' => 'Captured complaint']);
        $case->documents()->create(['type' => 'reklamo', 'revision' => 1, 'status' => 'Prepared', 'snapshot' => [], 'html' => '<p>Saved document</p>']);
        $packet = $this->packet($admin);
        $packet->update(['snapshot' => app(BuildAnnualCasePresentation::class)->forYear(2026)]);
        $raw = $packet->getRawOriginal('snapshot');
        $created = $packet->getRawOriginal('created_at');
        $beforeCase = DB::table('cases')->where('id', $case->id)->first();
        $beforeDocuments = DB::table('case_documents')->get()->toJson();
        $this->actingAs($admin)->delete(route('admin.ltia-packets.destroy', [$packet, 'year' => 2026, 'search' => 'Saved']), ['reason' => 'Duplicate presentation'])
            ->assertRedirect(route('admin.ltia-packets.index', ['search' => 'Saved', 'year' => 2026]));
        $this->assertSoftDeleted($packet);
        $this->get(route('annual-presentations.index'))->assertOk()->assertDontSee('href="'.route('annual-presentations.show', $packet).'"', false);
        $this->get(route('annual-presentations.show', $packet))->assertNotFound();
        $this->get(route('admin.ltia-packets.index', ['tab' => 'deleted']))->assertOk()->assertSee('Duplicate presentation')->assertSee($admin->name);
        $this->delete(route('admin.ltia-packets.destroy', $packet), ['reason' => 'Again'])->assertStatus(409);
        $this->assertDatabaseCount('maintenance_activities', 1);
        $this->getJson(route('activities.index'))->assertOk()->assertJsonFragment(['description' => 'LTIA packet deleted #'.$packet->id.' | 2026 | Saved packet | Reason: Duplicate presentation']);
        $this->post(route('admin.ltia-packets.restore', [$packet, 'tab' => 'deleted']))->assertRedirect(route('admin.ltia-packets.index', ['tab' => 'deleted']));
        $this->post(route('admin.ltia-packets.restore', $packet))->assertStatus(409);
        $this->assertNotSoftDeleted($packet);
        $restored = $packet->fresh();
        $this->assertSame($raw, $restored->getRawOriginal('snapshot'));
        $this->assertSame($created, $restored->getRawOriginal('created_at'));
        $this->assertSame('Original highlights', $restored->performance_highlights);
        $this->assertEquals($beforeCase, DB::table('cases')->where('id', $case->id)->first());
        $this->assertSame($beforeDocuments, DB::table('case_documents')->get()->toJson());
        $this->get(route('annual-presentations.show', $packet))->assertOk()->assertSee('Preserved case');
        $this->get(route('annual-presentations.show', [$packet, 'print' => 1]))->assertOk()->assertSee('Preserved case');
        $this->assertDatabaseCount('annual_case_presentations', 1);
        $this->assertDatabaseCount('maintenance_activities', 2);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    public function test_secretary_retains_active_packet_access_and_guests_are_redirected(): void
    {
        $packet = $this->packet($this->administrator());
        $this->get(route('admin.ltia-packets.index'))->assertRedirect(route('login'));
        $secretary = User::factory()->create(['role' => 'Barangay Secretary', 'status' => 'Active']);
        $this->actingAs($secretary)->get(route('annual-presentations.index'))->assertOk()->assertDontSee('Manage LTIA Packets');
        $this->get(route('annual-presentations.show', $packet))->assertOk();
        $this->get(route('annual-presentations.show', [$packet, 'print' => 1]))->assertOk();
    }

    public function test_packet_audits_remain_available_across_activity_cursor_pages(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin);
        for ($index = 0; $index < 12; $index++) {
            $packet = $this->packet($admin, 'Audit packet '.$index);
            $this->delete(route('admin.ltia-packets.destroy', $packet), ['reason' => 'Duplicate packet'])->assertRedirect();
        }
        $first = $this->getJson(route('activities.index'))->assertOk()->assertJsonCount(10, 'activities');
        $next = $this->getJson(route('activities.index', ['cursor' => $first->json('next_cursor')]))->assertOk()->assertJsonCount(2, 'activities');
        $this->assertCount(12, collect([...$first->json('activities'), ...$next->json('activities')])->unique('description'));
        $this->assertDatabaseCount('maintenance_activities', 12);
    }

    public function test_populated_packet_migration_preserves_original_bytes_and_creates_nullable_metadata(): void
    {
        $packet = $this->packet($this->administrator());
        $raw = DB::table('annual_case_presentations')->where('id', $packet->id)->first();
        $migration = require database_path('migrations/2026_12_13_145916_add_soft_deletion_to_annual_case_presentations_table.php');
        $migration->down();
        $migration->up();
        $after = DB::table('annual_case_presentations')->where('id', $packet->id)->first();
        foreach (['snapshot', 'title', 'assessment_year', 'created_at', 'prepared_by', 'performance_highlights'] as $column) {
            $this->assertSame($raw->{$column}, $after->{$column});
        }
        $this->assertNull($after->deleted_at);
        $this->assertNull($after->deleted_by);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }
}
