<?php

namespace Tests\Feature;

use App\Models\AguinaldoFijo;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Fijo al que le subieron el salario: su aguinaldo se calcula con el promedio del
// salario de los últimos 6 meses (quincenas sin planilla todavía = salario actual).
class PromedioSalarioFijoTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase()
    {
        Event::listen(MigrationsStarted::class, fn () => DB::statement('SET FOREIGN_KEY_CHECKS=0'));
    }

    protected function afterRefreshingDatabase()
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public function test_promedia_los_ultimos_6_meses_y_se_puede_quitar(): void
    {
        $admin = User::factory()->create(['id_rol' => Rol::where('es_admin', true)->value('id'), 'activo' => true]);
        Sanctum::actingAs($admin);

        $depto = DB::table('departamentos')->insertGetId(['nombre' => 'BARES', 'id_usuario' => $admin->id]);
        $cargo = DB::table('cargos')->insertGetId(['nombre' => 'BARTENDER', 'id_usuario' => $admin->id]);
        $info = DB::table('informacion_laboral')->insertGetId([
            'estado' => 'Activo', 'moneda' => 'Lempiras', 'forma_de_pago' => 'Cheque', 'usa_salario_minimo' => false,
            'id_usuario' => $admin->id, 'tipo_contrato' => 'Fijo', 'fecha_inicio' => '2024-03-20',
            'salario_base' => 19200, 'salario_quincenal' => 9600, 'salario_diario' => 640, 'salario_por_hora' => 80,
        ]);
        $emp = DB::table('empleados')->insertGetId([
            'nombres' => 'CESAR', 'apellidos' => 'PRUEBA', 'cedula' => '0801-CESAR', 'genero' => 'Masculino',
            'fecha_nacimiento' => '1995-01-01', 'edad' => 31, 'estado_civil' => 'Soltero/a', 'num_hijos' => 0,
            'nacionalidad' => 'HONDUREÑA', 'residencia' => 'X', 'telefono' => '0000-0000',
            'contacto_emergencia' => 'X', 'parentesco_emergencia' => 'OTRO', 'telefono_emergencia' => '0000-0000',
            'tipo_sangre' => 'O+', 'id_info_laboral' => $info, 'id_cargo' => $cargo,
            'id_departamento' => $depto, 'id_usuario' => $admin->id,
        ]);

        // Planillas del 15/07 al 15/12: hasta el 15/10 con el mínimo, desde el 31/10 con 19,200.
        // Junio no entra en el período. El 31/12 todavía no existe.
        $fechas = ['2026-06-30', '2026-07-15', '2026-07-31', '2026-08-15', '2026-08-31', '2026-09-15', '2026-09-30',
                   '2026-10-15', '2026-10-31', '2026-11-15', '2026-11-30', '2026-12-15'];
        foreach ($fechas as $fecha) {
            $diario = $fecha >= '2026-10-31' ? 640 : 543.92;
            $cab = DB::table('cabecera_planillas')->insertGetId([
                'nombre_planilla' => "Fijos {$fecha}", 'tipo_planilla' => 'Fijos', 'fecha_generada' => $fecha, 'id_usuario' => $admin->id,
            ]);
            DB::table('detalle_planillas')->insert([
                'id_cabecera_planilla' => $cab, 'id_empleado' => $emp, 'nombre_planilla' => "Fijos {$fecha}",
                'departamento' => 'BARES', 'tipo_planilla' => 'Fijos', 'dias_trabajados' => 15,
                'salario_diario' => $diario, 'salario_base' => $diario * 15, 'fecha_generada' => $fecha, 'id_usuario' => $admin->id,
            ]);
        }

        $this->postJson('/api/aguinaldo', [
            'nombre_aguinaldo' => 'Aguinaldo 2026', 'concepto' => 'Aguinaldo', 'tipo_aguinaldo' => 'Fijos',
            'fecha_generada' => '2026-12-15', 'fecha_corte' => '2026-12-31',
        ])->assertCreated();
        $fila = AguinaldoFijo::first();
        $this->assertEquals(19200, $fila->total_aguinaldo);

        // (7 × 16,317.60 + 5 × 19,200) ÷ 12 = 17,518.60
        $this->getJson("/api/aguinaldo/fijos/{$fila->id}/salarios")->assertOk()
            ->assertJsonCount(12, 'quincenas')
            ->assertJsonPath('quincenas.0.fecha', '2026-07-15')
            ->assertJsonPath('quincenas.11.de_planilla', false)
            ->assertJsonPath('promedio', 17518.6);

        $this->putJson("/api/aguinaldo/fijos/{$fila->id}", ['promedio_salario' => true])->assertOk()
            ->assertJsonPath('promedio_salario', true)
            ->assertJsonPath('salario_base', '17518.60')
            ->assertJsonPath('salario_actual', '19200.00')
            ->assertJsonPath('total_aguinaldo', '17518.60');

        // Otro cambio (anticipo) mantiene el promedio.
        $this->putJson("/api/aguinaldo/fijos/{$fila->id}", ['anticipo' => 1000])->assertOk()
            ->assertJsonPath('total_aguinaldo', '16518.60');

        // Al quitarlo vuelve al salario que tenía.
        $this->putJson("/api/aguinaldo/fijos/{$fila->id}", ['promedio_salario' => false])->assertOk()
            ->assertJsonPath('salario_base', '19200.00')
            ->assertJsonPath('salario_actual', null)
            ->assertJsonPath('total_aguinaldo', '18200.00');
    }
}
