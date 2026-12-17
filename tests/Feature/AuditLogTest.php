<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Category;
use App\Models\Layer;
use App\Models\Office;
use App\Models\User;
use His\Audit\Audit;
use His\Audit\Models\AuditLog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_journal_rows_cannot_be_changed_even_past_the_model(): void
    {
        $log = Audit::log('asset', 1, 'updated', [], 'Проверка');

        foreach ([
            fn () => DB::table('audit_logs')->where('id', $log->id)->update(['comment' => 'правка']),
            fn () => DB::table('audit_logs')->where('id', $log->id)->delete(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('журнал изменен в обход модели');
            } catch (QueryException $e) {
                $this->assertStringContainsString('append-only', $e->getMessage());
            }
        }

        $this->assertSame('Проверка', DB::table('audit_logs')->where('id', $log->id)->value('comment'));
    }

    public function test_entry_keeps_author_name_and_skips_qr_code(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Иванов И.И.']));
        $category = Category::create(['layer_id' => Layer::create(['code' => 'med', 'name' => 'Медоборудование'])->id, 'name' => 'УЗИ']);
        $asset = Asset::create(['category_id' => $category->id, 'name' => 'УЗИ', 'inventory_number' => 'INV-1',
            'office_id' => Office::create(['hr_id' => 1, 'name' => 'Филиал'])->id]);

        $log = AuditLog::where(['subject_type' => 'asset', 'subject_id' => $asset->id, 'action' => 'created'])->sole();
        $this->assertSame('Иванов И.И.', $log->user_name);
        $this->assertSame('INV-1', $log->changes['inventory_number']);
        $this->assertArrayNotHasKey('qr_code', $log->changes);
    }
}
