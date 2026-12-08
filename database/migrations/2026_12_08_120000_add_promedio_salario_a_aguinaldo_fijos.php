<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Fijos a los que se les cambió el salario: el aguinaldo/catorceavo se calcula con el
        // promedio de los últimos 6 meses. salario_base pasa a ser ese promedio y el salario
        // que tenía al generarse el lote se guarda en salario_actual (para poder quitarlo).
        Schema::table('aguinaldo_fijos', function (Blueprint $table) {
            $table->boolean('promedio_salario')->default(false)->after('salario_base');
            $table->decimal('salario_actual', 10, 2)->nullable()->after('promedio_salario');
        });
    }

    public function down(): void
    {
        Schema::table('aguinaldo_fijos', function (Blueprint $table) {
            $table->dropColumn(['promedio_salario', 'salario_actual']);
        });
    }
};
