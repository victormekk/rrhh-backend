<?php

namespace App\Http\Controllers;

use App\Models\LogSistema;
use App\Models\User;
use App\Traits\GeneraCorrelativo;
use App\Traits\NombraArchivos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

// Bitácora del sistema (Configuración). Requiere el permiso bitacora.ver; quien solo
// tiene permisos de Constancias ve únicamente el historial de constancias.
class LogSistemaController extends Controller
{
    use NombraArchivos, GeneraCorrelativo;

    private function filtrar(Request $request)
    {
        return LogSistema::with('usuario:id,name')
            ->when($request->modulo,      fn($q, $m) => $q->where('objeto_actualizado', $m))
            ->when($request->accion,      fn($q, $a) => $q->where('accion', $a))
            ->when($request->id_usuario,  fn($q, $u) => $q->where('id_usuario', $u))
            ->when($request->search,      fn($q, $s) => $q->where('descripcion', 'like', "%$s%"))
            ->when($request->fecha_desde, fn($q, $f) => $q->whereDate('created_at', '>=', $f))
            ->when($request->fecha_hasta, fn($q, $f) => $q->whereDate('created_at', '<=', $f))
            ->orderByDesc('created_at');
    }

    public function index(Request $request)
    {
        $this->limitarSinPermiso($request);

        return response()->json($this->filtrar($request)->paginate(25));
    }

    // Usuarios para el filtro: los que tienen algo registrado en la bitácora
    // (incluye los eliminados, porque sus registros siguen ahí).
    public function usuarios(Request $request)
    {
        $this->limitarSinPermiso($request);

        $ids = LogSistema::query()
            ->when($request->modulo, fn($q, $m) => $q->where('objeto_actualizado', $m))
            ->whereNotNull('id_usuario')
            ->distinct()
            ->pluck('id_usuario');

        return response()->json(
            User::withTrashed()->whereIn('id', $ids)->orderBy('name')->get(['id', 'name'])
        );
    }

    // Quien solo tiene permisos de Constancias ve únicamente el historial de constancias.
    private function limitarSinPermiso(Request $request): void
    {
        if (!$request->user()->tienePermiso('bitacora.ver')) {
            $request->merge(['modulo' => 'Constancias']);
        }
    }

    public function exportPdf(Request $request)
    {
        $logs = $this->filtrar($request)->get();

        $filtros = [
            'modulo'       => $request->modulo,
            'accion'       => $request->accion,
            'usuario'      => $request->id_usuario ? User::withTrashed()->find($request->id_usuario)?->name : null,
            'search'       => $request->search,
            'fecha_desde'  => $request->fecha_desde,
            'fecha_hasta'  => $request->fecha_hasta,
        ];

        $correlativo = $this->siguienteCorrelativo('bitacora');

        $pdf = Pdf::loadView('log-sistema.pdf', compact('logs', 'filtros', 'correlativo'))
            ->setPaper('letter', 'landscape');

        return $pdf->download($this->nombreArchivo('Bitacora', '', 'pdf'));
    }
}
