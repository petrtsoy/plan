<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Office;
use App\Services\HrSync;
use His\Audit\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Филиалы и сотрудники из HR через his/hr-client, на поддельных ответах HR. */
class HrSyncTest extends TestCase
{
    use RefreshDatabase;

    /** Текущий ответ HR по сотрудникам: тест меняет его между прогонами. */
    private array $hrEmployees = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['hr.api_key' => 'k', 'hr.base_url' => 'https://hr.test']);
        Http::preventStrayRequests();
        Http::fake([
            'hr.test/api/it/offices' => Http::response(['status' => 'success', 'items' => [
                ['id' => 5, 'name' => 'Филиал Караганды', 'short_name' => 'Караганда', 'is_branch' => true, 'is_active' => true],
                ['id' => 6, 'name' => 'ЦА', 'is_branch' => false, 'is_active' => true],
            ]]),
            'hr.test/api/it/employees*' => fn () => Http::response(['status' => 'success', 'items' => $this->hrEmployees, 'count' => count($this->hrEmployees)]),
        ]);
    }

    private function hrEmployee(int $id, string $iin, ?string $dismissed = null): array
    {
        return [
            'id' => $id,
            'iin' => $iin,
            'last_name' => 'Ким',
            'first_name' => 'Ольга',
            'middle_name' => 'Викторовна',
            'email' => 'kim@hemcenter.kz',
            'status' => $dismissed ? 'dismissed' : 'working',
            'hired_at' => '2024-01-10',
            'dismissed_at' => $dismissed,
            // У уволенного HR отдает пустой список мест работы.
            'assignments' => $dismissed ? [] : [
                ['office_id' => 6, 'position_name' => 'Лаборант', 'is_combination' => true],
                ['office_id' => 5, 'position_name' => 'Медсестра', 'department_name' => 'Дневной стационар', 'is_combination' => false],
            ],
        ];
    }

    public function test_creates_offices_and_employees(): void
    {
        $this->hrEmployees = [$this->hrEmployee(77, '850101400777')];

        $reports = app(HrSync::class)->run();

        $this->assertSame(2, $reports['offices']->count('created'));
        $emp = Employee::where('hr_id', 77)->firstOrFail();
        $this->assertSame('Ким Ольга Викторовна', $emp->full_name);
        $this->assertSame('Медсестра', $emp->position, 'должность – из основного места, не совмещения');
        $this->assertSame('Дневной стационар', $emp->department);
        $this->assertCount(2, $emp->offices);
        $this->assertTrue(Office::where('hr_id', 5)->value('is_branch'));
        Http::assertSent(fn ($r) => $r->hasHeader('X-Api-Key', 'k') && str_contains($r->url(), 'include_dismissed_days=90'));
        $this->assertSame(1, AuditLog::where('subject_type', 'hr_sync')->where('action', 'synced')->count());
    }

    public function test_dismissal_is_marked_and_sync_is_idempotent(): void
    {
        $this->hrEmployees = [$this->hrEmployee(77, '850101400777')];
        app(HrSync::class)->run();

        $this->hrEmployees = [$this->hrEmployee(77, '850101400777', '2026-11-09')];
        $reports = app(HrSync::class)->run();

        $this->assertSame(1, $reports['employees']->count('fired'));
        $emp = Employee::where('hr_id', 77)->first();
        $this->assertSame('2026-11-09', $emp->fired_at->format('Y-m-d'));
        $this->assertCount(2, $emp->offices, 'филиалы уволенного остаются');

        $reports = app(HrSync::class)->run();
        $this->assertSame(0, $reports['employees']->count('updated'));
        $this->assertSame(0, $reports['employees']->count('fired'));
        $this->assertSame(1, $reports['employees']->count('unchanged'));
    }

    public function test_missing_from_hr_is_fired_and_empty_answer_changes_nothing(): void
    {
        $this->hrEmployees = [$this->hrEmployee(77, '850101400777'), $this->hrEmployee(78, '850101400778')];
        app(HrSync::class)->run();

        $this->hrEmployees = [$this->hrEmployee(77, '850101400777')];
        $reports = app(HrSync::class)->run();

        $this->assertCount(1, $reports['employees']->retired);
        $gone = Employee::where('hr_id', 78)->first();
        $this->assertTrue($gone->isFired());
        $this->assertSame('missing', $gone->hr_status);
        $this->assertNull(Employee::where('hr_id', 77)->first()->fired_at);

        $this->hrEmployees = [];
        $this->artisan('hr:sync')->expectsOutputToContain('пустой список')->assertExitCode(1);
        $this->assertNull(Employee::where('hr_id', 77)->first()->fired_at, 'пустой ответ HR никого не увольняет');
    }

    public function test_corrected_iin_moves_into_same_employee(): void
    {
        $this->hrEmployees = [$this->hrEmployee(77, '850101400777')];
        app(HrSync::class)->run();
        $id = Employee::where('hr_id', 77)->value('id');

        $this->hrEmployees = [$this->hrEmployee(77, '850101400999')];
        $reports = app(HrSync::class)->run();

        $this->assertCount(1, $reports['employees']->iinChanged);
        $this->assertSame(1, Employee::count());
        $this->assertSame('850101400999', Employee::find($id)->iin);

        // Старый HR без поля iin известный ИИН не затирает.
        $this->hrEmployees = [array_diff_key($this->hrEmployee(77, ''), ['iin' => 0])];
        app(HrSync::class)->run();
        $this->assertSame('850101400999', Employee::find($id)->iin);
    }

    public function test_duplicate_is_not_merged_but_logged(): void
    {
        Office::create(['hr_id' => 5, 'name' => 'Филиал Караганды']);
        Employee::create(['hr_id' => 77, 'iin' => '850101400777', 'full_name' => 'Ким О.В.']);

        // Тот же ИИН в HR у другого номера: это не тот человек, которого знали.
        $this->hrEmployees = [$this->hrEmployee(78, '850101400777')];
        $this->artisan('hr:sync')->expectsOutputToContain('разобрать руками')->assertExitCode(0);

        $this->assertNull(Employee::where('hr_id', 78)->first());
        $this->assertNull(Employee::where('hr_id', 77)->first()->fired_at, 'запись из конфликта не увольняется');
        $log = AuditLog::where('subject_type', 'hr_sync')->where('action', 'conflict')->first();
        $this->assertStringContainsString('номер 78', $log->comment);
        $this->assertStringNotContainsString('850101400777', $log->comment);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->hrEmployees = [$this->hrEmployee(77, '850101400777')];

        $this->artisan('hr:sync', ['--dry-run' => true])
            ->expectsOutputToContain('employees: всего 1, новых 1')
            ->expectsOutputToContain('Ничего не записано')
            ->assertExitCode(0);

        $this->assertSame(0, Office::count());
        $this->assertSame(0, Employee::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_hr_error_is_reported(): void
    {
        config(['hr.api_key' => null]);

        $this->artisan('hr:sync')->expectsOutputToContain('Не задан адрес или ключ API HR')->assertExitCode(1);
    }
}
