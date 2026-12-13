<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Convenio;
use App\Models\AfiliadoConvenio;
use App\Models\AuditoriaSistema;
use App\Support\ExcelWorkbookBuilder;
use App\Support\RutChileno;
use Illuminate\Http\Request;

class ClienteController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->check() && auth()->user()->rol === 'bodeguero') {
            return redirect()->route('bodega.index')->with(
                'rbac_warning',
                'Acceso Restringido: El padrón de clientes corresponde a Caja POS, Dirección Técnica y Administración.'
            );
        }

        $q = trim((string) $request->query('q', ''));
        $clientesQuery = Cliente::with('convenio')->orderBy('nombre_completo');

        if ($q !== '') {
            $rutNorm = Cliente::normalizarRut($q);
            $clientesQuery->where(function ($builder) use ($q, $rutNorm) {
                $builder->where('nombre_completo', 'like', "%{$q}%")
                    ->orWhere('rut', 'like', "%{$q}%")
                    ->orWhere('rut', 'like', "%{$rutNorm}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('telefono', 'like', "%{$q}%");
            });
        }

        $clientes = $clientesQuery->get();
        $convenios = Convenio::where('activo', true)->orderBy('nombre')->get();

        return view('clientes.index', compact('clientes', 'convenios', 'q'));
    }

    public function store(Request $request)
    {
        if (auth()->check() && auth()->user()->rol === 'bodeguero') {
            return redirect()->route('bodega.index')->with(
                'rbac_warning',
                'Acceso Restringido: El rol Bodeguero no registra clientes.'
            );
        }

        $validated = $request->validate([
            'rut' => 'required|string|max:20',
            'nombre_completo' => 'required|string|max:150',
            'telefono' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:150',
            'direccion' => 'nullable|string|max:200',
            'convenio_id' => 'nullable|exists:convenios,id',
            'observaciones' => 'nullable|string|max:250',
        ]);

        if (!RutChileno::esValido($validated['rut'])) {
            if ($request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => 'El RUT ingresado no es válido (dígito verificador incorrecto).'], 422);
            }
            return back()->withErrors(['rut' => 'El RUT ingresado no es válido (verifica el dígito verificador).'])->withInput();
        }

        $rutNorm = Cliente::normalizarRut($validated['rut']);
        if (Cliente::where('rut', $rutNorm)->exists()) {
            if ($request->wantsJson()) {
                return response()->json(['status' => 'error', 'message' => 'Ya existe un cliente registrado con este RUT.'], 422);
            }
            return back()->withErrors(['rut' => 'Ya existe un cliente registrado con este RUT.'])->withInput();
        }

        $cliente = Cliente::create([
            'rut' => $rutNorm,
            'nombre_completo' => $validated['nombre_completo'],
            'telefono' => $validated['telefono'] ?? null,
            'email' => $validated['email'] ?? null,
            'direccion' => $validated['direccion'] ?? null,
            'convenio_id' => $validated['convenio_id'] ?? null,
            'observaciones' => $validated['observaciones'] ?? null,
            'activo' => true,
        ]);

        // Sincronizar con padrón de convenios si el cliente seleccionó convenio
        if (!empty($validated['convenio_id'])) {
            AfiliadoConvenio::updateOrCreate(
                ['rut' => $rutNorm],
                [
                    'nombre_afiliado' => $validated['nombre_completo'],
                    'convenio_id' => $validated['convenio_id'],
                    'estado' => 'ACTIVO',
                ]
            );
        }

        AuditoriaSistema::registrar(
            'REGISTRAR_CLIENTE',
            'Clientes',
            "Registró al cliente {$cliente->nombre_completo} (RUT: " . Cliente::formatearRut($rutNorm) . ")."
        );

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'ok',
                'cliente' => $cliente->load('convenio'),
                'rut_formateado' => Cliente::formatearRut($rutNorm),
                'message' => "Cliente {$cliente->nombre_completo} registrado exitosamente.",
            ]);
        }

        return redirect()->route('clientes.index')->with('success', "Cliente {$cliente->nombre_completo} registrado correctamente.");
    }

    /**
     * Exportar Padrón Corporativo de Clientes y Convenios en Excel (.xlsx)
     */
    public function exportarExcel()
    {
        if (auth()->check() && auth()->user()->rol === 'bodeguero') {
            return redirect()->route('bodega.index')->with(
                'rbac_warning',
                'Acceso Restringido: El padrón de clientes no corresponde al rol Encargado de Bodega.'
            );
        }

        $clientes = Cliente::with('convenio')->orderBy('nombre_completo')->get();
        $conConvenio = $clientes->whereNotNull('convenio_id')->count();
        $particulares = $clientes->count() - $conConvenio;

        AuditoriaSistema::registrar(
            'EXPORTAR_EXCEL',
            'Clientes y Convenios',
            'Exportó padrón de clientes y afiliados a convenios en formato Excel (.xlsx).'
        );

        $rows = [];
        foreach ($clientes as $c) {
            $tieneConv = $c->convenio !== null;
            $rows[] = [
                ExcelWorkbookBuilder::code($c->rut_formateado),
                ['value' => $c->nombre_completo, 'type' => 'bold'],
                $tieneConv
                    ? ExcelWorkbookBuilder::badge($c->convenio->nombre, 'success')
                    : ExcelWorkbookBuilder::badge('PARTICULAR', 'info'),
                $tieneConv
                    ? ExcelWorkbookBuilder::percent((float) $c->convenio->porcentaje_descuento)
                    : ExcelWorkbookBuilder::percent(0),
                $c->telefono ?: '—',
                $c->email ?: '—',
                $c->direccion ?: '—',
                $c->activo
                    ? ExcelWorkbookBuilder::badge('ACTIVO', 'success')
                    : ExcelWorkbookBuilder::badge('INACTIVO', 'danger'),
                ExcelWorkbookBuilder::code($c->created_at ? $c->created_at->format('d/m/Y') : '—'),
                $c->observaciones ?: 'Sin observaciones',
            ];
        }

        $wb = new ExcelWorkbookBuilder('Padrón de Clientes y Convenios — PharmaCore ERP');
        $wb->addCorporateSheet('Padron Clientes', [
            'title'    => 'PADRÓN MAESTRO DE CLIENTES Y AFILIADOS A CONVENIOS DE SALUD',
            'subtitle' => 'Integración Automática con Switch Validador RUT en Caja POS • Isapres, FONASA, Municipalidades y Adulto Mayor',
            'kpis'     => [
                ['label' => 'Total Clientes Registrados', 'value' => $clientes->count(), 'type' => 'integer'],
                ['label' => 'Con Convenio Activo', 'value' => $conConvenio, 'type' => 'integer'],
                ['label' => 'Clientes Particulares', 'value' => $particulares, 'type' => 'integer'],
            ],
            'tables'   => [
                [
                    'headers' => [
                        ['label' => 'RUT Cliente', 'align' => 'center'],
                        'Nombre Completo',
                        ['label' => 'Convenio Adherido', 'align' => 'center'],
                        ['label' => '% Bonificación', 'align' => 'right'],
                        'Teléfono',
                        'Correo Electrónico',
                        'Dirección',
                        ['label' => 'Estado', 'align' => 'center'],
                        ['label' => 'Fecha Alta', 'align' => 'center'],
                        'Observaciones',
                    ],
                    'rows'    => $rows,
                ],
            ],
        ]);

        return $wb->download('Padron_Clientes_PharmaCore_' . now()->format('Ymd_His') . '.xlsx');
    }
}
