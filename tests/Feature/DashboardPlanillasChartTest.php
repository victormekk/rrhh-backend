<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Gráfica de costo por mes: además de Fijos y Extras trae los catorceavos/aguinaldos de cada uno.
class DashboardPlanillasChartTest extends TestCase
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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_el_mes_incluye_aguinaldos_y_catorceavos(): void
    {
        Carbon::setTestNow('2027-01-01 10:00:00');
        $admin = User::factory()->create(['id_rol' => Rol::where('es_admin', true)->value('id'), 'activo' => true]);
        Sanctum::actingAs($admin);

        $depto = DB::table('departamentos')->insertGetId(['nombre' => 'BARES', 'id_usuario' => $admin->id]);
        $cargo = DB::table('cargos')->insertGetId(['nombre' => 'BARTENDER', 'id_usuario' => $admin->id]);
        $info = DB::table('informacion_laboral')->insertGetId([
            'estado' => 'Activo', 'moneda' => 'Lempiras', 'forma_de_pago' => 'Cheque', 'usa_salario_minimo' => false,
            'id_usuario' => $admin->id, 'tipo_contrato' => 'Fijo', 'fecha_inicio' => '2020-01-01',
            'salario_base' => 18000, 'salario_quincenal' => 9000, 'salario_diario' => 600, 'salario_por_hora' => 75,
        ]);
        DB::table('empleados')->insert([
            'nombres' => 'ANA', 'apellidos' => 'PRUEBA', 'cedula' => '0801-ANA', 'genero' => 'Femenino',
            'fecha_nacimiento' => '1995-01-01', 'edad' => 31, 'estado_civil' => 'Soltero/a', 'num_hijos' => 0,
            'nacionalidad' => 'HONDUREÑA', 'residencia' => 'X', 'telefono' => '0000-0000',
            'contacto_emergencia' => 'X', 'parentesco_emergencia' => 'OTRO', 'telefono_emergencia' => '0000-0000',
            'tipo_sangre' => 'O+', 'id_info_laboral' => $info, 'id_cargo' => $cargo,
            'id_departamento' => $depto, 'id_usuario' => $admin->id,
        ]);

        $this->postJson('/api/aguinaldo', [
            'nombre_aguinaldo' => 'Aguinaldo 2026', 'concepto' => 'Aguinaldo', 'tipo_aguinaldo' => 'Fijos',
            'fecha_generada' => '2026-12-15', 'fecha_corte' => '2026-12-31',
        ])->assertCreated();

        // 12 meses que terminan en enero 2027: diciembre 2026 es el penúltimo.
        $meses = $this->getJson('/api/dashboard/planillas-chart')->assertOk()->json();
        $this->assertEquals(18000, $meses[10]['especiales_fijos']);
        $this->assertEquals(0, $meses[10]['especiales_extras']);
        $this->assertEquals(0, $meses[11]['especiales_fijos']);
    }
}
