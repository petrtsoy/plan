<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Журнал переходит на пакет his/audit: таблица та же, записи сохраняются. Добавлены столбцы
 * единого формата (имя автора на момент записи, браузер), комментарий расширен до text,
 * имена сущности и действия – до 64 символов. Ничего не удаляется.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->string('user_name')->nullable()->after('user_id');
            $table->string('user_agent', 512)->nullable()->after('ip');
            $table->text('comment')->nullable()->change();
            $table->string('subject_type', 64)->change();
            $table->string('action', 64)->change();
            $table->index(['user_id', 'created_at']);
        });
    }

    /** Журнал откатом не трогаем: новые столбцы с данными остаются. */
    public function down(): void {}
};
