@php
    use App\Support\PlanComercial;

    $negocio = auth()->user()->negocio;
    $plan = $negocio->plan;
    $uso = [
        ['Usuarios', $negocio->usuarios()->count(), $plan->usuarios(), 'Incluye al dueño y a todo el equipo.'],
        ['Vehículos en stock', $negocio->stock()->count(), $plan->stock(), 'En exhibición y reservados.'],
    ];
@endphp

<x-layouts.app title="Mi plan">
    <div class="flex max-w-5xl flex-col gap-6">
        <div>
            <flux:heading size="xl">Mi plan</flux:heading>
            <flux:subheading>{{ $negocio->nombre }} · Negocio #{{ $negocio->id }} · 1 punto de venta</flux:subheading>
        </div>

        @if ($aviso = $negocio->avisoPlan())
            <flux:callout color="amber" icon="clock">
                <flux:callout.heading>{{ $aviso }}</flux:callout.heading>
            </flux:callout>
        @endif

        <div class="grid gap-4 lg:grid-cols-3">
            <flux:card class="tarjeta-dato destacada">
                <div class="flex items-center justify-between gap-2">
                    <flux:heading size="lg">{{ $plan->nombre() }}</flux:heading>
                    <flux:badge :color="$negocio->planVigente() ? 'green' : 'amber'">{{ $negocio->planVigente() ? 'Vigente' : 'Sin vigencia' }}</flux:badge>
                </div>
                <p class="my-3 font-mono text-2xl">Bs {{ $plan->tarifa() }} <span class="text-sm">{{ $plan === PlanComercial::Piloto ? 'por 30 días' : 'al mes' }}</span></p>
                <flux:text>Del {{ $negocio->plan_inicio->format('d/m/Y') }} al {{ $negocio->plan_fin->format('d/m/Y') }} inclusive.</flux:text>
            </flux:card>
            @foreach ($uso as [$titulo, $cantidad, $limite, $detalle])
                <flux:card>
                    <flux:heading size="lg">{{ $titulo }}</flux:heading>
                    <p class="my-3 font-mono text-2xl">{{ $cantidad }} <span class="text-sm">{{ $limite ? 'de '.$limite : 'sin límite en el piloto' }}</span></p>
                    <flux:text>{{ $detalle }}</flux:text>
                    @if ($limite && $cantidad >= $limite)
                        <p class="mt-2 text-sm text-amber-500">{{ $cantidad > $limite ? 'Superas el límite.' : 'Cupo completo.' }} Los registros actuales se conservan.</p>
                    @endif
                </flux:card>
            @endforeach
        </div>

        <flux:card class="overflow-x-auto">
            <flux:heading size="lg" class="mb-4">Planes de AutoNexo</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Plan</flux:table.column>
                    <flux:table.column>Tarifa</flux:table.column>
                    <flux:table.column>Usuarios</flux:table.column>
                    <flux:table.column>Stock</flux:table.column>
                    <flux:table.column>Mora por antigüedad</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach (PlanComercial::cases() as $opcion)
                        <flux:table.row>
                            <flux:table.cell variant="strong">{{ $opcion->nombre() }}</flux:table.cell>
                            <flux:table.cell>Bs {{ $opcion->tarifa() }} {{ $opcion === PlanComercial::Piloto ? 'por 30 días' : 'al mes' }}</flux:table.cell>
                            <flux:table.cell>{{ $opcion->usuarios() ?? 'Sin límite' }}</flux:table.cell>
                            <flux:table.cell>{{ $opcion->stock() ?? 'Sin límite' }}</flux:table.cell>
                            <flux:table.cell>{{ $opcion->incluyeAntiguedad() ? 'Sí' : 'No' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
        <div class="space-y-2">
            <flux:heading>Cómo cambiar o renovar el plan</flux:heading>
            <flux:text>Indica a la administración de AutoNexo el número de tu negocio (#{{ $negocio->id }}) y el plan que quieres. La prueba se ofrece una sola vez. No hay cobros automáticos.</flux:text>
            <flux:text>Si vence el plan, puedes seguir consultando datos, vendiendo los vehículos registrados y cobrando cuotas. Las altas de usuarios y vehículos y el desglose de mora por antigüedad quedan suspendidos.</flux:text>
        </div>
    </div>
</x-layouts.app>
