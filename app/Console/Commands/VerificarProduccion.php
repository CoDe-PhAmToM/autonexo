<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Roles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\ExecutableFinder;

final class VerificarProduccion extends Command
{
    protected $signature = 'autonexo:verificar-produccion';

    protected $description = 'Revisar la instalación del piloto sin modificar datos ni mostrar credenciales';

    public function handle(): int
    {
        $url = (string) config('app.url');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $clave = (string) config('app.key');
        $respaldo = (string) config('backup.backup.password');
        $nube = config('filesystems.privados') === 's3';
        $bin = config('database.connections.pgsql.dump.dump_binary_path');
        $buscador = new ExecutableFinder;
        $herramienta = fn ($nombre) => $bin
            ? is_executable(rtrim($bin, '/\\').'/'.$nombre.(PHP_OS_FAMILY === 'Windows' ? '.exe' : ''))
            : $buscador->find($nombre) !== null;
        $controles = [
            'Entorno production con APP_DEBUG=false' => app()->isProduction() && config('app.debug') === false,
            'APP_URL con dominio HTTPS propio' => filter_var($url, FILTER_VALIDATE_URL)
                && preg_match('~^https://[a-z0-9.-]+\.[a-z]{2,}/?$~iD', $url)
                && ! preg_match('/(^|\.)(example\.(com|net|org)|test|example|invalid|local|localhost)$/D', $host),
            'APP_KEY generada para AES-256' => str_starts_with($clave, 'base64:')
                && strlen((string) base64_decode(substr($clave, 7), true)) === 32,
            'Cookie de sesión segura, HttpOnly y SameSite' => config('session.secure') === true
                && config('session.http_only') === true && in_array(config('session.same_site'), ['lax', 'strict'], true),
            'Registro web cerrado para el piloto administrado' => config('app.registro_publico') === false,
            'Sesiones y caché persistentes con cola adecuada al servidor' => config('session.driver') === 'database'
                && config('cache.default') === 'database' && config('queue.default') === ($nube ? 'sync' : 'database'),
            'Recursos compilados sin public/hot' => $this->recursosListos(),
            'Escritura en almacenamiento y caché para el usuario actual' => is_writable(storage_path('app/private'))
                && is_writable(storage_path('logs')) && is_writable(storage_path('framework/views'))
                && is_writable(base_path('bootstrap/cache')),
            'Contraseña de respaldo independiente de al menos 24 caracteres' => strlen(trim($respaldo)) >= 24
                && ! in_array($respaldo, [$clave, config('database.connections.pgsql.password')], true),
            'Herramientas pg_dump y psql disponibles' => $herramienta('pg_dump') && $herramienta('psql'),
            'Correo para recuperar contraseñas configurado' => filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)
                && (config('mail.default') === 'resend' && filled(config('services.resend.key'))
                    || config('mail.default') === 'smtp' && filled(config('mail.mailers.smtp.host'))
                    && filled(config('mail.mailers.smtp.username')) && filled(config('mail.mailers.smtp.password'))),
            'Configuración en caché' => app()->configurationIsCached(),
        ];

        try {
            if ($nube) {
                $s3 = config('filesystems.disks.s3');
                $destino = config('filesystems.disks.respaldos.bucket');
                $controles['Discos separados para archivos y respaldos'] = filled($s3['bucket']) && filled($destino)
                    && $destino !== $s3['bucket'] && filled($s3['key']) && filled($s3['secret'])
                    && str_starts_with((string) $s3['endpoint'], 'https://')
                    && config('backup.backup.destination.disks.0') === 'respaldos';
                $controles['Esquema autonexo y conexión TLS'] = config('database.connections.pgsql.sslmode') === 'require'
                    && DB::scalar('select current_schema()') === 'autonexo';
            }
            $db = DB::selectOne('SELECT current_database() AS nombre, rolsuper, rolcreatedb FROM pg_roles WHERE rolname = current_user');
            $controles['PostgreSQL con usuario limitado y base independiente de las pruebas'] = DB::getDriverName() === 'pgsql'
                && ! $db->rolsuper && ! $db->rolcreatedb && ! preg_match('/(_test|_restauracion|_pr08_.*)$/D', $db->nombre);
            $migrador = app('migrator');
            $controles['Migraciones completas'] = $migrador->repositoryExists()
                && ! array_diff(array_keys($migrador->getMigrationFiles(database_path('migrations'))), $migrador->getRepository()->getRan());
            $controles['Sin usuarios de la demo'] = ! User::where('email', 'ilike', '%@autonexo.test')->exists();
            $controles['Negocio con dueño registrado'] = User::role(Roles::DUENO)->whereHas('negocio')->exists();
        } catch (\Throwable) {
            $controles['Conexión PostgreSQL, tablas y roles disponibles'] = false;
        }

        $fallos = 0;
        foreach ($controles as $control => $ok) {
            $this->line(($ok ? '[OK] ' : '[PENDIENTE] ').$control);
            $fallos += (int) ! $ok;
        }
        $this->line('Verifica aparte HTTPS, acceso externo, correo, archivos, programación y restauración de respaldos.');

        return $fallos ? self::FAILURE : self::SUCCESS;
    }

    private function recursosListos(): bool
    {
        $archivo = public_path('build/manifest.json');
        if (file_exists(public_path('hot')) || ! is_file($archivo)) {
            return false;
        }
        $manifest = json_decode(file_get_contents($archivo), true);
        foreach (['resources/css/app.css', 'resources/js/app.js'] as $entrada) {
            if (! is_file(public_path('build/'.($manifest[$entrada]['file'] ?? '')))) {
                return false;
            }
        }

        return true;
    }
}
