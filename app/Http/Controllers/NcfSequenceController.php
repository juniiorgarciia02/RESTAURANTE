<?php

namespace App\Http\Controllers;

use App\Http\Requests\NcfSequenceRequest;
use App\Models\ActivityLog;
use App\Models\NcfSequence;
use Illuminate\Support\Facades\Auth;

class NcfSequenceController extends Controller
{
    public function index()
    {
        $ncfSequences = NcfSequence::latest()->paginate(15);
        $alerts = NcfSequence::alerts();

        return view('ncf-sequences.index', compact('ncfSequences', 'alerts'));
    }

    /**
     * Reactiva un rango desactivado (p. ej. por error). Sus números no usados
     * vuelven a estar disponibles.
     */
    public function activate(NcfSequence $ncfSequence)
    {
        if ($ncfSequence->is_expired) {
            return back()->with('error', 'El rango está vencido. Extienda su fecha de vencimiento si la DGII la prorrogó.');
        }

        $ncfSequence->update(['active' => true]);

        ActivityLog::record(
            'ncf.activate',
            "Reactivó el rango NCF {$ncfSequence->ncf_type} ({$ncfSequence->range_from}-{$ncfSequence->range_to})",
            $ncfSequence
        );

        return back()->with('success', 'Rango de NCF reactivado.');
    }

    /**
     * Cambia la fecha de vencimiento (prórroga de la DGII). El rango y los
     * números no se pueden editar.
     */
    public function updateExpiration(\Illuminate\Http\Request $request, NcfSequence $ncfSequence)
    {
        $data = $request->validate([
            'expiration_date' => 'required|date|after:today',
        ], [
            'expiration_date.after' => 'La nueva fecha de vencimiento debe ser posterior a hoy.',
        ]);

        $old = $ncfSequence->expiration_date->format('d/m/Y');
        $ncfSequence->update(['expiration_date' => $data['expiration_date']]);

        ActivityLog::record(
            'ncf.expiration',
            "Cambió el vencimiento del rango NCF {$ncfSequence->ncf_type} ({$ncfSequence->range_from}-{$ncfSequence->range_to}) de {$old} a "
                . $ncfSequence->expiration_date->format('d/m/Y'),
            $ncfSequence
        );

        return back()->with('success', 'Fecha de vencimiento actualizada.');
    }

    public function create()
    {
        return view('ncf-sequences.create');
    }

    public function store(NcfSequenceRequest $request)
    {
        $ncfSequence = NcfSequence::create($request->validated() + [
            'next_number' => $request->range_from,
            'active' => true,
            'created_by' => Auth::id(),
        ]);

        ActivityLog::record(
            'ncf.create',
            "Creó el rango NCF {$ncfSequence->ncf_type} ({$ncfSequence->range_from}-{$ncfSequence->range_to})",
            $ncfSequence
        );

        return redirect()
            ->route('ncf-sequences.index')
            ->with('success', 'Rango de NCF creado correctamente.');
    }

    public function deactivate(NcfSequence $ncfSequence)
    {
        $ncfSequence->update(['active' => false]);

        ActivityLog::record(
            'ncf.deactivate',
            "Desactivó el rango NCF {$ncfSequence->ncf_type} ({$ncfSequence->range_from}-{$ncfSequence->range_to})",
            $ncfSequence
        );

        return back()->with('success', 'Rango de NCF desactivado.');
    }
}
