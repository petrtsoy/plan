<?php

use His\Audit\Database\AppendOnlyTriggers;
use Illuminate\Database\Migrations\Migration;

/**
 * Журнал только дописывается и на уровне базы (his/audit, README "Только дописывание"):
 * триггеры audit_logs_no_update и audit_logs_no_delete отклоняют правку и удаление строк
 * и в обход модели. На hc-corp для этого включен log_bin_trust_function_creators = 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        AppendOnlyTriggers::create('audit_logs');
    }

    public function down(): void
    {
        AppendOnlyTriggers::drop('audit_logs');
    }
};
