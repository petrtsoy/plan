<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Значения биндингов (ИИН, ФИО) не должны попадать в текст ошибки SQL, а с ним в логи и SIEM. */
class QueryExceptionMaskingTest extends TestCase
{
    public function test_binding_values_are_not_in_exception_message(): void
    {
        $iin = '900101300123';

        try {
            DB::select('select * from no_such_table where iin = ?', [$iin]);
            $this->fail('Запрос должен был упасть');
        } catch (QueryException $e) {
            $this->assertStringNotContainsString($iin, $e->getMessage());
            $this->assertStringContainsString('no_such_table', $e->getMessage());
        }
    }

    /** Включая подключения, которые фреймворк подставляет сам, если их нет в config/database.php. */
    public function test_masking_is_enabled_for_all_connections(): void
    {
        $connections = config('database.connections');

        foreach (['sqlite', 'mysql', 'mariadb', 'pgsql', 'sqlsrv'] as $name) {
            $this->assertArrayHasKey($name, $connections, "Нет подключения {$name}");
        }

        foreach ($connections as $name => $connection) {
            $this->assertTrue(
                $connection['mask_bindings_in_exception_messages'] ?? null,
                "Подключение {$name} без маскирования"
            );
        }
    }
}
