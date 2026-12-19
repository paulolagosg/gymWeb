<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class EjerciciosController extends Controller
{
    private function autorizarEdicion(): void
    {
        abort_unless(in_array((int) auth()->user()->id_tipo_usuario, [1, 2, 10], true), 403, 'No tiene acceso');
    }

    private function findModificable(string $slug): \App\Models\Ejercicios
    {
        $this->autorizarEdicion();
        $ejercicio = \App\Models\Ejercicios::where('slug', $slug)->firstOrFail();
        abort_unless(\App\Models\Ejercicios::puedeModificar($ejercicio->id_gimnasio), 403, 'Este ejercicio es común a todos los gimnasios y no se puede modificar.');

        return $ejercicio;
    }

    /** El nombre no se puede repetir entre los ejercicios que ve un mismo gimnasio. */
    private function nombreUnico(?int $ignorar = null): \Closure
    {
        return function (string $atributo, mixed $valor, \Closure $fallar) use ($ignorar) {
            if (\App\Models\Ejercicios::where('nombre', $valor)->when($ignorar, fn ($q) => $q->whereKeyNot($ignorar))->exists()) {
                $fallar('Ya existe un ejercicio con ese nombre.');
            }
        };
    }

    public function index()
    {
        $ejercicios = \App\Models\Ejercicios::where('estado', 1)
            ->orderBy('id_tipo', 'ASC')
            ->orderBy('nombre', 'ASC')
            ->get(); // Obtener todos los ejercicios
        return view('ejercicios.index', compact('ejercicios'));
    }

    public function create()
    {
        $this->autorizarEdicion();
        $tipos = \App\Models\TipoEjercicio::orderBy('nombre')->get();
        return view('ejercicios.create', compact('tipos'));
    }

    public function store(Request $request)
    {
        $this->autorizarEdicion();
        $validatedData = $request->validate([
            'nombre' => ['required', 'string', 'max:255', $this->nombreUnico()],
            'descripcion' => 'nullable|string|max:500',
            'id_tipo' => 'required|integer|exists:tipos_ejercicios,id',
            'estado' => 'required|integer', // 1: activo, 0: inactivo
        ]);

        // Obtener el tipo de ejercicio para copiar su icono
        $tipo = \App\Models\TipoEjercicio::findOrFail($validatedData['id_tipo']);
        $validatedData['icono'] = $tipo->icono;
        $base = \Illuminate\Support\Str::slug($validatedData['nombre']);
        $slug = $base;
        for ($i = 2; \App\Models\Ejercicios::withoutGlobalScope('gimnasio')->where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }
        $validatedData['slug'] = $slug;

        // Guardar el ejercicio en la base de datos
        \App\Models\Ejercicios::create($validatedData);

        return redirect()->route('ejercicios.index')->with('success', 'Ejercicio creado exitosamente.');
    }

    public function edit($slug)
    {
        $ejercicio = $this->findModificable($slug);
        $tipos = \App\Models\TipoEjercicio::orderBy('nombre')->get();
        return view('ejercicios.edit', compact('slug', 'ejercicio', 'tipos'));
    }

    public function update(Request $request, $slug)
    {
        $ejercicio = $this->findModificable($slug);

        $validatedData = $request->validate([
            'nombre' => ['required', 'string', 'max:255', $this->nombreUnico($ejercicio->id)],
            'descripcion' => 'nullable|string|max:500',
            'id_tipo' => 'required|integer|exists:tipos_ejercicios,id',
            'estado' => 'required|integer', // 1: activo, 0: inactivo
        ]);

        // Obtener el tipo de ejercicio para copiar su icono
        $tipo = \App\Models\TipoEjercicio::findOrFail($validatedData['id_tipo']);
        $validatedData['icono'] = $tipo->icono;

        // Actualizar el ejercicio en la base de datos
        $ejercicio->update($validatedData);

        return redirect()->route('ejercicios.index')->with('success', 'Ejercicio actualizado exitosamente.');
    }

    public function destroy($slug)
    {
        $ejercicio = $this->findModificable($slug);
        $ejercicio->delete();

        return redirect()->route('ejercicios.index')->with('success', 'Ejercicio eliminado exitosamente.');
    }

    public function toggleStatus($slug)
    {
        $ejercicio = $this->findModificable($slug);
        $ejercicio->estado = !$ejercicio->estado; // Cambiar el estado (1 a 0 o 0 a 1)
        $ejercicio->save();

        return redirect()->route('ejercicios.index')->with('success', 'Estado del ejercicio actualizado exitosamente.');
    }

    // Endpoint AJAX: devuelve ejercicios por tipo
    public function porTipo($id)
    {
        $ejercicios = \App\Models\Ejercicios::where('id_tipo', $id)->where('estado', 1)->orderBy('nombre')->get(['id', 'nombre']);
        return response()->json(['success' => true, 'data' => $ejercicios]);
    }
}
