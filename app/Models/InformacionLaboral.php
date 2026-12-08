<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InformacionLaboral extends Model
{
    use HasFactory;

    protected $table = 'informacion_laboral';

    // Ejecutivo: jefes, chef, etc. con su propia planilla fuera del sistema. Se registran
    // solo para tenerlos en la lista (ej. cumpleaños): no entran en planillas ni en
    // aguinaldo/catorceavo y no se les guarda salario.
    public const EJECUTIVO = 'Ejecutivo';
    public const TIPOS_CONTRATO = ['Fijo', 'Extra', self::EJECUTIVO];

    protected $fillable = [
        'tipo_contrato', 'fecha_inicio', 'fecha_cese', 'motivo_cese',
        'estado', 'moneda', 'forma_de_pago', 'num_cuenta',
        'salario_base', 'salario_quincenal', 'salario_diario', 'salario_por_hora',
        'usa_salario_minimo', 'sin_promedio_dias', 'id_banco', 'id_usuario',
    ];

    protected $casts = [
        'fecha_inicio'      => 'date',
        'fecha_cese'        => 'date',
        'usa_salario_minimo' => 'boolean',
        'sin_promedio_dias'  => 'boolean',
        'salario_base'       => 'decimal:2',
        'salario_quincenal'  => 'decimal:2',
        'salario_diario'     => 'decimal:2',
        'salario_por_hora'   => 'decimal:2',
    ];

    public function empleado()
    {
        return $this->hasOne(Empleado::class, 'id_info_laboral');
    }

    public function banco()
    {
        return $this->belongsTo(Banco::class, 'id_banco');
    }

    // Cuenta que se copia a planillas y aguinaldos al generarlos: con cuenta va a
    // "Bancos", sin cuenta a "Cheques". Solo se copia si la forma de pago es
    // Transferencia: quien pidió cobrar por cheque conserva su cuenta en la ficha
    // para cuando vuelva a transferencia.
    public function cuentaParaPago(): ?string
    {
        return $this->forma_de_pago === 'Transferencia' && filled($this->num_cuenta) ? $this->num_cuenta : null;
    }
}
