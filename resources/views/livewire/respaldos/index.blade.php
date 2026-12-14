<?php

use App\Models\Respaldo;
use App\Servicios\Respaldos;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/**
 * PBI-21 (CA-21): respaldo, estado de los respaldos (los fallidos visibles)
 * y exportación de los registros del negocio (solo autorizada).
 */
new #[Title('Respaldos')] class extends Component {
    public function mount(): void
    {
        abort_unless(auth()->user()->can('respaldos.gestionar'), 403);
    }

    #[Computed]
    public function respaldos()
    {
        abort_unless(auth()->user()->can('respaldos.gestionar'), 403);

        return Respaldo::with('user')->where(function ($query) {
            $query->whereNull('user_id')->orWhereHas('user', fn ($usuario) =>
                $usuario->where('negocio_id', auth()->user()->negocio_id));
        })->latest('id')->limit(15)->get();
    }

    public function generar(Respaldos $respaldos): void
    {
        abort_unless(auth()->user()->can('respaldos.gestionar'), 403);
        $resultado = $respaldos->generar();
        unset($this->respaldos);

        session()->flash($resultado->exitoso() ? 'exito' : 'fallo', $resultado->exitoso()
            ? "Respaldo generado: {$resultado->archivo}"
            : 'El respaldo falló. Contacta al administrador de AutoNexo.');
    }
}; ?>

<div class="flex max-w-4xl flex-col gap-6">
    <div>
        <flux:heading size="xl">Respaldos</flux:heading>
        @if (config('filesystems.privados') === 's3')
            <flux:subheading>El ZIP contiene la base de datos. Las fotos y los comprobantes se guardan en Supabase y requieren una copia aparte.</flux:subheading>
        @else
            <flux:subheading>Copia de la base de datos y de las fotos y comprobantes, para no perder información.</flux:subheading>
        @endif
    </div>

    @if (session('exito'))
        <flux:callout variant="success" icon="check-circle" :heading="session('exito')" />
    @endif
    @if (session('fallo'))
        <flux:callout variant="danger" icon="x-circle" :heading="session('fallo')" />
    @endif

    @php $ultimo = $this->respaldos->first(); @endphp
    @if ($ultimo && ! $ultimo->exitoso())
        <flux:callout variant="danger" icon="exclamation-triangle" heading="El último respaldo falló ({{ $ultimo->created_at->format('d/m/Y H:i') }})">
            <flux:callout.text>Contacta al administrador de AutoNexo e indica la fecha y la hora.</flux:callout.text>
        </flux:callout>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <flux:card class="flex flex-col gap-3">
            <flux:heading size="lg">Generar una copia</flux:heading>
            <flux:text class="text-sm">Puedes crearla aquí. Para las copias diarias de las 23:30, el administrador debe activar el programador.</flux:text>
            @if (filled(config('backup.backup.password')))
                <flux:text class="text-sm">Los nuevos archivos ZIP se cifran con AES-256. Guarda la clave por separado para poder restaurarlos.</flux:text>
            @else
                <flux:callout variant="warning" heading="Configura BACKUP_ARCHIVE_PASSWORD en .env para habilitar los respaldos." />
            @endif
            <div>
                <flux:button variant="primary" icon="circle-stack" wire:click="generar" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="generar">Generar respaldo ahora</span>
                    <span wire:loading wire:target="generar">Generando…</span>
                </flux:button>
            </div>
        </flux:card>
        <flux:card class="flex flex-col gap-3">
            <flux:heading size="lg">Exportar mis registros</flux:heading>
            <flux:text class="text-sm">Excel con vehículos, ventas, cuotas, cobros y repuestos de {{ auth()->user()->negocio->nombre }}. Solo lo puede descargar el dueño.</flux:text>
            <div>
                <flux:button icon="arrow-down-tray" :href="route('respaldos.exportar')">Descargar Excel</flux:button>
            </div>
        </flux:card>
    </div>

    <flux:card class="overflow-x-auto">
        <flux:heading size="lg" class="mb-3">Últimos respaldos</flux:heading>
        @if ($this->respaldos->isEmpty())
            <flux:text>Todavía no se generó ningún respaldo.</flux:text>
        @else
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Fecha</flux:table.column>
                    <flux:table.column>Resultado</flux:table.column>
                    <flux:table.column>Archivo</flux:table.column>
                    <flux:table.column align="end">Tamaño</flux:table.column>
                    <flux:table.column>Generó</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->respaldos as $r)
                        <flux:table.row :key="'resp-'.$r->id">
                            <flux:table.cell>{{ $r->created_at->format('d/m/Y H:i') }}</flux:table.cell>
                            <flux:table.cell><flux:badge size="sm" :color="$r->exitoso() ? 'green' : 'red'">{{ $r->exitoso() ? 'Exitoso' : 'Fallido' }}</flux:badge></flux:table.cell>
                            <flux:table.cell class="whitespace-normal text-xs">{{ $r->archivo ?? 'Sin archivo' }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $r->tamano() }}</flux:table.cell>
                            <flux:table.cell>{{ $r->user?->name ?? 'Automático' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </flux:card>

    <flux:card>
        <flux:heading size="lg" class="mb-2">Cómo se restaura</flux:heading>
        <flux:text class="text-sm">
            @if (config('backup.backup.destination.disks.0') === 'respaldos')
                Descarga el ZIP privado de Supabase, descífralo y restaura el SQL en una base local nueva. Consulta la guía de despliegue.
            @else
            Para comprobar que el último respaldo sirve, ejecuta
            <code>php artisan autonexo:probar-restauracion</code>: lo restaura en una base limpia y compara los conteos y saldos con la base actual.
            @endif
        </flux:text>
    </flux:card>
</div>
