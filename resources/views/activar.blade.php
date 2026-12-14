<x-layouts.auth>
    <div class="flex flex-col gap-6">
        <x-auth-header title="Activa AutoNexo" description="Crea la primera cuenta de dueño. Esta página se cerrará al terminar." />
        <form action="/activar" method="post" class="flex flex-col gap-5">
            @csrf
            <flux:input name="current_password" type="password" label="Código de activación de Render" required autocomplete="off" />
            <flux:input name="negocio" label="Nombre del negocio" :value="old('negocio')" required />
            <flux:input name="name" label="Tu nombre" :value="old('name')" required />
            <flux:input name="email" type="email" label="Correo en minúsculas" :value="old('email')" required />
            <flux:input name="password" type="password" label="Contraseña de 12 a 72 caracteres" required autocomplete="new-password" />
            <flux:input name="password_confirmation" type="password" label="Repite la contraseña" required autocomplete="new-password" />
            <flux:button variant="primary" type="submit">Crear la cuenta de dueño</flux:button>
        </form>
    </div>
</x-layouts.auth>
