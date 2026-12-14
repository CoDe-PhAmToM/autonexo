# Publicar AutoNexo con Supabase y Render

**Si ya tienes un servicio creado**, entra a Render y abre su dirección pública. Continúa directamente en el apartado 3. Evita crear otro proyecto o reemplazar las claves. La instalación administrada usa el servidor de Render con una cuenta técnica de Supabase Storage y dos buckets privados. Las políticas de acceso solo permiten a esa cuenta leer y escribir los objetos. La cuenta técnica es independiente del dueño del negocio.

Cuando se usa esta modalidad, `AWS_ACCESS_KEY_ID` contiene la referencia del proyecto, `AWS_SECRET_ACCESS_KEY` contiene la clave `anon` compatible con S3 y las variables `SUPABASE_STORAGE_EMAIL` y `SUPABASE_STORAGE_PASSWORD` permiten renovar la sesión. Mantén estas variables en Render. Los pasos 1 y 2 describen otra instalación desde cero mediante claves S3 de servidor, en cuyo caso se omiten las dos variables de sesión.

Usa esta guía para una demostración en Internet con datos ficticios. Al finalizar, cualquier persona con el enlace podrá ver el inicio de sesión desde otra red. El dueño controla el acceso. La instalación empieza vacía y funciona con la PC apagada.

## 1. Preparar Supabase

1. En [Supabase](https://supabase.com/dashboard/projects) crea un proyecto nuevo en una organización **Free**. Elige una región cercana a Virginia si está disponible. Conserva la contraseña administrativa en tu gestor de contraseñas.
2. En **SQL Editor**, abre una consulta nueva, pega el contenido de [supabase.sql](supabase.sql) y ejecútalo una sola vez. Crea el esquema privado `autonexo` y el usuario limitado `autonexo_app`. Copia el resultado `DB_PASSWORD` a tu gestor. Si no ves el resultado, revisa la pestaña de resultados de la consulta. No vuelvas a crear el proyecto ni ejecutes el archivo sobre la demo local.
3. En **Connect → Session pooler** copia el servidor, el puerto 5432 y el usuario. Sustituye únicamente el prefijo `postgres.` por `autonexo_app.` en el usuario. Mantén el identificador del proyecto. Deja el esquema `autonexo` fuera de los esquemas expuestos por la Data API. Puedes desactivar esa API si el proyecto solo aloja AutoNexo.
4. En **Storage** crea dos buckets privados llamados `autonexo-archivos` y `autonexo-respaldos`. Mantén desactivado **Public bucket** en ambos. En la configuración S3 de Storage genera las claves de acceso y copia también el endpoint y la región. Las claves S3 permiten acceder a todos los buckets del proyecto. Úsalas exclusivamente en las variables del servidor.

## 2. Crear el servicio en Render

Abre [el despliegue preparado para esta rama](https://render.com/deploy?repo=https://github.com/CoDe-PhAmToM/autonexo/tree/despliegue/render-supabase). Si el enlace selecciona otra rama, entra a [Render](https://dashboard.render.com/) y elige **New → Blueprint**. Selecciona `CoDe-PhAmToM/autonexo`, la rama `despliegue/render-supabase` y [render.yaml](../../render.yaml). Revisa que aparezca **un único servicio web Free**, sin disco, trabajador, cron ni base adicional de pago. Si se pide contratar un plan, detente.

| Variable que pide Render | Valor que debes copiar de Supabase |
| --- | --- |
| `DB_HOST` | Servidor del Session pooler, sin protocolo ni puerto |
| `DB_USERNAME` | `autonexo_app.` seguido del identificador del proyecto |
| `DB_PASSWORD` | Resultado de la consulta del paso 1 |
| `AWS_ENDPOINT` | Endpoint S3 completo de Storage, incluida la ruta `/storage/v1/s3` |
| `AWS_DEFAULT_REGION` | Región de Storage |
| `AWS_ACCESS_KEY_ID` | Access key ID de S3 |
| `AWS_SECRET_ACCESS_KEY` | Secret access key de S3 |

Pulsa **Deploy Blueprint** o **Apply**. Render genera cuatro secretos. Cuando aparezca **Live**, abre **Environment** y guarda una copia privada de `BACKUP_ARCHIVE_PASSWORD` y `AUTONEXO_APP_SECRET` fuera de Render. El primero descifra los ZIP y el segundo determina la clave de Laravel. Consérvalos al actualizar. Evita capturas de pantalla de las claves.

## 3. Crear al dueño y verificar la web

1. En Render copia la dirección HTTPS que termina en `.onrender.com`. La dirección exacta la asigna el servicio.
2. Abre esa dirección con `/activar` al final. Copia el valor de `AUTONEXO_ACTIVACION` desde **Environment** y completa los datos. Elige una contraseña propia de al menos 12 caracteres. La creación inicia el piloto de 30 días y cierra la activación. Si vuelves a abrir esa página sin iniciar sesión, debe responder 404.
3. Entra por `/login`. Crea usuarios desde **Usuarios**. Para comprobar que funciona por Internet, apaga el Wi-Fi del celular, abre la URL con datos móviles e inicia sesión.
4. Crea un vehículo ficticio y sube una foto de prueba. Genera un respaldo desde **Respaldos**, comprueba que llegó al bucket de respaldos y reinicia el servicio de Render. Verifica de nuevo el vehículo, la foto y el acceso desde el celular. La dirección `/up` solo indica que el servidor responde.
5. El correo de recuperación es opcional. Para habilitarlo añade en Render `RESEND_KEY` y `MAIL_FROM_ADDRESS` con un remitente verificado en Resend. Vuelve a desplegar y prueba la recuperación con una cuenta propia. Sin esas variables se oculta la recuperación por correo.

## 4. Activar y comprobar los respaldos

En Supabase activa **pg_cron** y **pg_net** en **Database → Extensions**. En **Vault** crea dos secretos. Guarda la URL HTTPS de Render sin barra final como `autonexo_url` y el valor de `AUTONEXO_TAREA` de Render como `autonexo_tarea`. Ejecuta [tarea.sql](tarea.sql) en SQL Editor. No pegues el secreto en la consulta. Programa una copia diaria a las 23:30 de Bolivia, que corresponde a las 03:30 UTC del día siguiente.

Comprueba **Respaldos** y **Storage** después de la primera ejecución. Un registro de cron por sí solo confirma el envío. El servidor intenta conservar hasta 150 MB de ZIP al ejecutar la limpieza programada. Revisa el espacio libre antes de alcanzar los límites del proveedor. La cotización del BCB se consulta al usar el módulo de cobros y se mantiene la opción manual.

**El ZIP AES-256 incluye la base de datos del esquema autonexo.** Las fotos y los comprobantes están en el otro bucket. Descarga copias de ambos fuera del proyecto y guarda la contraseña de respaldo por separado. Para ensayar una recuperación, extrae el SQL del ZIP con 7-Zip y usa PostgreSQL 18 en una base local nueva y vacía. Ejecuta `psql -X -v ON_ERROR_STOP=1 -d nombre_de_base_nueva -f ruta_al_archivo.sql` con tu usuario local y revisa las filas de `autonexo.vehiculos`, `autonexo.ventas` y `autonexo.cuotas`. Conserva las rutas originales de los archivos al copiarlos. Nunca restaures sobre la demo ni sobre el servicio activo.

## 5. Límites y actualizaciones

- [Render Free](https://render.com/docs/free) suspende el servicio tras 15 minutos sin tráfico. La primera visita puede tardar alrededor de un minuto. Abre el sitio antes de exponer. Los archivos temporales y las subidas en curso pueden perderse durante un reinicio.
- [Supabase Free](https://supabase.com/pricing) incluye 500 MB de base y 1 GB de archivos compartido por los dos buckets. El proyecto puede pausarse tras una semana de inactividad. Reanúdalo en Supabase si se pausa. El [máximo por archivo](https://supabase.com/docs/guides/storage/uploads/file-limits) es 50 MB en el plan gratuito. Si un ZIP se aproxima a ese tamaño, prepara otro destino antes de que fallen las copias.
- Antes de actualizar, descarga las copias, revisa la [prueba del contenedor](https://github.com/CoDe-PhAmToM/autonexo/actions) y usa **Manual Deploy** en Render. El arranque aplica las migraciones pendientes. Volver a una imagen anterior no revierte los cambios de la base.
- Si falla el inicio, revisa **Logs** en Render, el servidor, el prefijo del usuario y la contraseña del rol. Si falla una foto, comprueba el endpoint S3, la región y los nombres de los buckets. Comparte únicamente mensajes sin credenciales.

Consulta la documentación oficial del [Blueprint](https://render.com/docs/blueprint-spec), la [conexión PostgreSQL](https://supabase.com/docs/guides/database/connecting-to-postgres), las [claves S3](https://supabase.com/docs/guides/storage/s3/authentication) y el [programador con Vault](https://supabase.com/docs/guides/functions/schedule-functions).
