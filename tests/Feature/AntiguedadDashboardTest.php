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

// Distribución por antigüedad del dashboard: activos (sin ejecutivos) por años desde su inicio.
class AntiguedadDashboardTest extends TestCase
{
    use RefreshDatabase;

    private int $usuario;
    private int $depto;
    private int $cargo;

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

    private function empleado(string $nombre, string $inicio, string $tipo = 'Fijo', string $estado = 'Activo'): void
    {
        static $n = 0;
        $n++;
        $info = DB::table('informacion_laboral')->insertGetId([
            'tipo_contrato' => $tipo, 'fecha_inicio' => $inicio, 'estado' => $estado,
            'moneda' => 'Lempiras', 'forma_de_pago' => 'Cheque', 'salario_base' => 15000,
            'salario_quincenal' => 7500, 'salario_diario' => 500, 'salario_por_hora' => 62.5,
            'usa_salario_minimo' => false, 'id_usuario' => $this->usuario,
        ]);
        DB::table('empleados')->insert([
            'nombres' => $nombre, 'apellidos' => 'PRUEBA', 'cedula' => "0801-ANT-{$n}", 'genero' => 'Masculino',
            'fecha_nacimiento' => '1990-01-01', 'edad' => 0, 'estado_civil' => 'Soltero/a', 'num_hijos' => 0,
            'nacionalidad' => 'HONDUREÑO', 'residencia' => 'X', 'telefono' => '0000-0000',
            'contacto_emergencia' => 'X', 'parentesco_emergencia' => 'OTRO', 'telefono_emergencia' => '0000-0000',
            'tipo_sangre' => 'O+', 'id_info_laboral' => $info, 'id_cargo' => $this->cargo,
            'id_departamento' => $this->depto, 'id_usuario' => $this->usuario,
        ]);
    }

    public function test_agrupa_a_los_activos_por_anios_de_antiguedad(): void
    {
        Carbon::setTestNow('2027-01-01 10:00:00');
        $admin = User::factory()->create(['id_rol' => Rol::where('es_admin', true)->value('id'), 'activo' => true]);
        $this->usuario = $admin->id;
        $this->depto = DB::table('departamentos')->insertGetId(['nombre' => 'COCINA', 'id_usuario' => $admin->id]);
        $this->cargo = DB::table('cargos')->insertGetId(['nombre' => 'COCINERO', 'id_usuario' => $admin->id]);
        Sanctum::actingAs($admin);

        $this->empleado('NUEVO', '2026-06-01');             // 7 meses
        $this->empleado('CASI UNO', '2026-01-02');          // 11 meses
        $this->empleado('UNO JUSTO', '2026-01-01');         // 1 año
        $this->empleado('EXTRA', '2023-06-15', 'Extra');    // 3 años 6 meses
        $this->empleado('VETERANO', '2012-03-01');          // 14 años
        $this->empleado('JEFE', '2010-01-01', 'Ejecutivo'); // ejecutivo: no cuenta
        $this->empleado('BAJA', '2015-01-01', 'Fijo', 'Inactivo');

        $grupos = $this->getJson('/api/dashboard/antiguedad')->assertOk()->json();

        $this->assertSame(['Menos de 1 año', '1 a 3 años', '3 a 5 años', '5 a 10 años', 'Más de 10 años'], array_column($grupos, 'label'));
        $this->assertSame([2, 1, 1, 0, 1], array_column($grupos, 'total'));
        // Cada grupo trae sus empleados, del más antiguo al más nuevo.
        $this->assertSame(['CASI UNO PRUEBA', 'NUEVO PRUEBA'], array_column($grupos[0]['empleados'], 'nombre'));
        $this->assertSame(['anios' => 3, 'meses' => 6], array_intersect_key($grupos[2]['empleados'][0], ['anios' => 0, 'meses' => 0]));
        $this->assertSame('Extra', $grupos[2]['empleados'][0]['tipo']);
    }
}
