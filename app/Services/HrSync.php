<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Office;
use His\Audit\Audit;
use His\HrClient\Contracts\HrEmployeeStore;
use His\HrClient\Contracts\HrOfficeStore;
use His\HrClient\Data\Office as HrOffice;
use His\HrClient\HrClient;
use His\HrClient\HrSync as Sync;
use His\HrClient\Matching\Decision;
use His\HrClient\Matching\Known;
use His\HrClient\Report;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Синхронизация филиалов и сотрудников из HR на пакете his/hr-client (контракт
 * hr/docs/api-it.md, как в it.his.kz). Пакет сопоставляет сотрудника с записью (номер HR,
 * затем ИИН, конфликт вместо слияния), здесь – что и куда писать.
 *
 * Здесь эти списки не правят – только зеркалим. Записи, пропавшие из ответа HR,
 * не удаляем: к ним может быть привязана техника и история передач.
 * Уволенных HR отдает за последние include_dismissed_days дней – по ним
 * система подсвечивает технику, которую нужно забрать.
 */
class HrSync implements HrEmployeeStore, HrOfficeStore
{
    /** Сколько дней назад искать уволенных при обычной (ежедневной) синхронизации. */
    public const DISMISSED_DAYS = 90;

    /** Первая загрузка: уволенные за десять лет, чтобы закрепить историю. */
    public const DISMISSED_DAYS_FULL = 3650;

    private Carbon $now;

    /** @var \Illuminate\Support\Collection<int, int> hr_id филиала => id */
    private $officeIds;

    public function __construct(private readonly HrClient $client, private readonly Sync $sync) {}

    /** @return array{offices: Report, employees: Report} */
    public function run(bool $full = false, bool $dryRun = false): array
    {
        $this->now = now();

        $offices = $this->sync->offices($this, $dryRun);
        $this->officeIds = Office::pluck('id', 'hr_id');
        $list = $this->client->employees($full ? self::DISMISSED_DAYS_FULL : self::DISMISSED_DAYS);
        $employees = $this->sync->employees($this, $list, $dryRun);

        if (! $dryRun) {
            Audit::log('hr_sync', 0, 'synced', ['offices' => $offices->toArray(), 'employees' => $employees->toArray()]);
            // Дубль не сливаем молча: в журнал, администратор разбирает руками.
            foreach ($employees->conflictMessages() as $message) {
                Audit::log('hr_sync', 0, 'conflict', [], $message);
            }
        }

        return ['offices' => $offices, 'employees' => $employees];
    }

    public function saveOffice(HrOffice $item, bool $dryRun): string
    {
        $office = Office::firstOrNew(['hr_id' => $item->id]);
        $office->fill([
            'name' => $item->name,
            'short_name' => $item->shortName,
            'city' => $item->city,
            'address' => $item->address,
            'is_branch' => $item->isBranch,
            'is_active' => $item->isActive,
        ]);
        $outcome = $this->outcome($office);

        if (! $dryRun) {
            $office->synced_at = $this->now;
            $office->save();
        }

        return $outcome;
    }

    public function findByHrId(int $hrId): ?Known
    {
        return $this->known(Employee::where('hr_id', $hrId)->first());
    }

    public function findByIin(string $iin): ?Known
    {
        return $this->known(Employee::where('iin', $iin)->first());
    }

    public function save(Decision $decision, bool $dryRun): string
    {
        $item = $decision->employee;
        $employee = $decision->record ? Employee::findOrFail($decision->record->id) : new Employee;
        $wasWorking = $employee->exists && $employee->fired_at === null;

        $employee->fill([
            'hr_id' => $item->id,
            'full_name' => $item->fullName,
            // Основное место работы – не совмещение; из него должность и отдел.
            'position' => $item->position,
            'department' => $item->department,
            'email' => $item->email,
            // Старый HR ИИН не отдает – тогда не затираем известный.
            'iin' => $item->iin ?? $employee->iin,
            'hr_status' => $item->status,
            'hired_at' => $item->hiredAt,
            'fired_at' => $item->dismissedAt,
        ]);

        $outcome = $wasWorking && $employee->fired_at !== null ? 'fired' : $this->outcome($employee);

        if (! $dryRun) {
            DB::transaction(function () use ($employee, $item) {
                $employee->synced_at = $this->now;
                $employee->save();

                // У уволенного HR отдает пустой список мест – оставляем последние известные филиалы.
                if ($item->assignments) {
                    $ids = collect($item->officeIds())
                        ->map(fn ($hrId) => $this->officeIds[$hrId] ?? null)
                        ->filter()->unique()->values()->all();
                    $employee->offices()->sync($ids);
                }
            });
        }

        return $outcome;
    }

    /** Ответ полный: кого в нем нет, тот в HR не работает (уволен давно или без мест). */
    public function missing(array $seenHrIds, array $seenIds): iterable
    {
        return Employee::whereNull('fired_at')
            ->whereNotIn('hr_id', $seenHrIds)
            ->whereNotIn('id', $seenIds)
            ->get()
            ->map(fn (Employee $e) => $this->known($e));
    }

    public function retire(Known $record): void
    {
        Employee::whereKey($record->id)->update(['fired_at' => today(), 'hr_status' => 'missing', 'synced_at' => $this->now]);
    }

    private function known(?Employee $employee): ?Known
    {
        return $employee ? new Known($employee->id, $employee->hr_id, $employee->iin, $employee->full_name) : null;
    }

    private function outcome($model): string
    {
        return match (true) {
            ! $model->exists => 'created',
            $model->isDirty() => 'updated',
            default => 'unchanged',
        };
    }
}
