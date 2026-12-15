# Guía de AutoNexo

Esta guía sirve para entender cómo funciona el sistema y para presentarlo.
Tiene 9 partes:

1. Qué es AutoNexo, en 30 segundos
2. Antes de presentar
3. Los datos de demostración
4. Recorrido por cada pantalla
5. Cómo funciona por dentro
6. Guion de la presentación (10 minutos)
7. Preguntas probables del docente
8. Si algo falla
9. Glosario

La instalación y los comandos están en el [README](README.md). El respaldo está explicado en [RESPALDO.md](RESPALDO.md).

---

## 1. Qué es AutoNexo, en 30 segundos

> AutoNexo es un sistema web para las comercializadoras de autos de Bolivia, como las de El Alto. Reúne en un solo lugar tres cosas que hoy se llevan en cuadernos y en Excel:
>
> 1. **Pagos.** Ventas a crédito con su plan de cuotas, cobros en bolivianos o en dólares, y la cartera de quién debe y cuánto.
> 2. **Inventario.** Los vehículos por chasis y su estado, y los repuestos con su kárdex.
> 3. **Transferencias.** El trámite de cada auto vendido, paso a paso, con alerta antes de que venza el plazo del IMT.
>
> Cada persona entra con su rol (dueño, cajero, vendedor o almacenero) y ve solo lo que le toca. Ningún cobro se borra: si hay un error, se anula con motivo y queda registrado.

**El problema que resuelve:**
- El dueño no sabe al momento cuánto le deben.
- Los cobros se anotan tarde o se pierden.
- Se pagan multas por pasarse del plazo del IMT.

**Lo que se construyó:**
- Los 17 PBI del MVP, en el orden del backlog v2 del documento de Kanban.
- Un commit por PBI.
- 501 pruebas automáticas.

---

## 2. Antes de presentar

Hazlo el día anterior y repítelo 10 minutos antes.

| ✓ | Paso | Comando o acción |
|---|---|---|
| ☐ | Abrir PostgreSQL | Debe estar corriendo; normalmente arranca solo con Windows |
| ☐ | Dejar los datos limpios | `php artisan autonexo:demo` y responder `yes` |
| ☐ | Levantar el sistema | `composer run dev`. Si también lo mostrarás en el celular, usa `composer run celular` |
| ☐ | Abrir el navegador | <http://localhost:8000> |
| ☐ | Probar el ingreso | Correo `dueno@autonexo.test` y contraseña `password` |
| ☐ | Tener las pruebas listas | Una segunda terminal con `php artisan test`, lista para ejecutar |
| ☐ | Tener GitHub abierto | El repositorio, la pestaña **Commits** y el tablero de **Projects** |
| ☐ | Navegador con zoom al 100 % o 110 % | Así se leen bien las tarjetas en el proyector |

> **Importante:** `autonexo:demo` borra todo y vuelve a cargar la demo. Úsalo antes de presentar, nunca durante la presentación.

**Por qué se reinicia la demo antes de presentar:** las fechas de la demo se calculan desde el día en que la cargas. Las cuotas vencidas, la reserva de 5 días y la alerta del IMT quedan bien solo si la cargas ese mismo día o el anterior.

---

## 3. Los datos de demostración

Los datos son simulados, como permitió el docente. Todo pertenece a un negocio llamado **Automotores Illimani (demo)**, de El Alto.

### Usuarios

La contraseña de todos es `password`.

| Rol | Nombre | Correo | Qué puede hacer |
|---|---|---|---|
| Dueño | Fernando Quispe | `dueno@autonexo.test` | Todo: anular cobros, confirmar QR, usuarios, respaldos, medición, carga inicial |
| Cajero | Rosa Mamani | `cajero@autonexo.test` | Cobrar, ver la cartera y cerrar la caja |
| Vendedor | Luis Condori | `vendedor@autonexo.test` | Registrar vehículos, reservar, vender y seguir transferencias |
| Almacenero | Marco Choque | `almacen@autonexo.test` | El kárdex de repuestos; ve los vehículos sin poder cambiarlos |

### Stock de 12 vehículos

| Vehículo | Estado en la demo | Detalle |
|---|---|---|
| Nissan Frontier 2016 | **Vendido** | Vendido hace 5 meses a crédito a **Juan Carlos Mamani**; tiene cuotas vencidas, cobros y la **transferencia en curso** con alerta del IMT |
| Kia Rio 2017 | **Vendido** | Vendido hace 2 meses a crédito a **María Elena Quispe** |
| Toyota Corolla 2020 | **Reservado** | Reserva de **Pedro Limachi**: anticipo de 500 USD que vence en 5 días |
| Las otras 9 | En exhibición | Amarok, Tucson, Swift, Sportage, Hilux, L200, RAV4, Grand Vitara y Accent |

- Las dos ventas son a 12 cuotas, con una inicial del 30 %.
- El Frontier y el Rio no tienen foto, así que el sistema muestra una silueta. Eso deja ver cómo queda un auto que se registra sin foto.

### Otros datos

- **Tipo de cambio de ejemplo:** la demo usa 12,26 Bs por dólar para reproducir los cobros del informe. La cotización real del día puede ser distinta.
- **Cobros:** 3 cobros hechos por la cajera. Dos son de Juan Carlos, uno en dólares y otro de 3000 Bs, y uno es de María Elena.
- **Consentimiento:** Juan Carlos autorizó recibir comprobantes, así que su venta permite sacar el PDF y el WhatsApp. María Elena todavía no autorizó; sirve para mostrar que sin consentimiento no se genera el PDF.
- **Repuestos:** 5 repuestos. Dos están **bajo el mínimo** y muestran alerta:
  - Pastillas de freno: hay 6 y el mínimo es 8.
  - Batería: hay 1 y el mínimo es 2.
- **Medición de uso:** 3 semanas anteriores con métricas simuladas. Los cobros del mismo día suben de 71 % a 84 %, como dice el Entregable en el capítulo 6.

---

## 4. Recorrido por cada pantalla

El menú de la izquierda cambia según el rol. Aquí van en el orden del menú.

### Panel (inicio)

**Qué es:** el resumen del día.

**Qué muestra:**
- Total por cobrar, en USD y en Bs.
- Cuotas vencidas, con los compradores más atrasados.
- La alerta del IMT de la transferencia que está por vencer.
- El recordatorio de cerrar la caja, si hubo cobros hoy.

**PBI:** 08, 09, 10 y 22.

**Qué decir:** «El dueño abre el sistema y en un vistazo sabe cuánto le deben y qué está por vencer.»

### Vehículos

**Qué es:** el inventario de autos. Se ve como **vitrina** (tarjetas con foto) o como **tabla**.

**Qué hace:**
- Busca por chasis, placa, marca o modelo, y filtra por estado: en exhibición, reservado, vendido o entregado.
- Al abrir un vehículo se ve su galería de fotos (hasta 8), sus datos y su **historial** de todo lo que le pasó.

**Reglas:**
- El chasis es único dentro del negocio. Se detecta aunque se escriba con minúsculas o con guiones.
- Si se corrige la placa, el vehículo es el mismo y el historial guarda el valor de antes y el de después.
- Una reserva vencida se libera sola al abrir la lista.

**PBI:** 03, 04 y 05.

### Reservar y vender (desde un vehículo)

**Reservar:** se registran el comprador, el anticipo y la fecha límite. El auto pasa a «Reservado».

**Vender:**
- Al contado o a crédito. Si ya tienes una factura, anota el número en **N.º de factura (opcional)**. También puedes escribir letras, guiones y ceros iniciales.
- A crédito se ponen la inicial, el número de cuotas y la fecha del primer vencimiento.
- El botón **Calcular** muestra el plan de cuotas antes de guardar.

**Reglas:**
- Si la cuota escrita no cuadra con el precio, el sistema rechaza la venta y dice la diferencia exacta.
- Cada cuota se redondea a 2 decimales y la diferencia va en la última, así el total cuadra al centavo.

**PBI:** 05 y 06.

### Ventas

**Qué es:** la lista de ventas. Puedes buscar por número de factura y consultarlo en la ficha junto con el plan de cuotas, los cobros y el saldo.

**Qué se hace en una venta:**
- Registrar el **consentimiento** del comprador para enviarle comprobantes.
- Descargar el **comprobante PDF** de cada cobro y el **estado de cuenta**.
- Enviar el comprobante por **WhatsApp**. El mensaje lleva un enlace firmado: el comprador descarga su PDF sin cuenta, y el enlace vence en 7 días.
- **Anular** un cobro (solo el dueño). Pide un motivo de al menos 5 letras, recalcula el saldo y lo deja en la bitácora.

**PBI:** 06, 12 y 20.

### Cobros

**Qué es:** donde trabaja el cajero. Busca al comprador y cobra.

**Qué hace:**
- Se cobra en **bolivianos o dólares**, en **efectivo o QR**.
- Si se paga en otra moneda que la de la venta, convierte con el **tipo de cambio del día**.
- Al abrir **Cobros**, AutoNexo consulta la [tabla oficial del BCB](https://www.bcb.gob.bo/librerias/indicadores/otras/ultimo.php) si al negocio le falta el valor del día. La pantalla muestra fecha y fuente. También puedes entrar directamente desde **Ventas → Cobrar**.
- Si falla la consulta o la tabla tiene otra fecha, usa **Reintentar consulta al BCB** o registra el monto y la fuente manualmente. Si hay una cotización anterior, el formulario avisa qué fecha está usando. El valor registrado para hoy se conserva.
- La vista previa muestra qué cuotas se pagan con ese monto. Un pago parcial queda a cuenta de la siguiente cuota.

**Reglas:**
- Si el cajero cambia el tipo de cambio oficial, el sistema le pide un motivo.
- Un pago por **QR** queda «por confirmar» hasta que el dueño lo confirma. Mientras tanto no baja la deuda en la cartera.

**PBI:** 07.

### Cartera

**Qué es:** quién debe y cuánto.

**Qué muestra:**
- El total por cobrar y el saldo vencido por moneda. El piloto y el Estándar vigentes también muestran la deuda por **tramos de antigüedad** (por vencer, 1 a 30 días, 31 a 60 días y más de 60 días).
- Los pagos QR por confirmar, aparte.
- La lista de **compradores en mora**, ordenada por días de atraso. Muestra hasta 25 filas por página. El conteo y los saldos incluyen todas las páginas.

**PBI:** 08.

### Cierre de caja

**Qué es:** al final del día, el cajero escribe lo que contó en efectivo y en QR, en cada moneda.

**Qué hace:**
- Compara lo contado con lo que el sistema registró.
- Si hay diferencia, pide una **observación** y la guarda.
- Solo se cierra una vez por día.

**PBI:** 22. Es el pivote de la hipótesis HP-03: el recordatorio subió los cobros del mismo día.

### Transferencias

**Qué es:** la lista de control de cada auto vendido. Los trámites nuevos y en curso tienen seis pasos.

1. Minuta firmada
2. Pago del IMT
3. Protocolización notarial
4. Registro en Derechos Reales
5. Trámite en Tránsito
6. Registro en el RUAT

En **Transferencias**, abre el trámite, indica la fecha y el responsable del registro en el RUAT y pulsa **Marcar**. AutoNexo guarda la constancia que ingresas. El trámite ante el RUAT se realiza por separado. Las transferencias que ya habían concluido conservan su historial original.

**Qué hace:**
- Calcula la **fecha límite del IMT**: 10 días hábiles desde la minuta, sin contar fines de semana ni feriados de Bolivia.
- Muestra la **alerta** cuando faltan 2 días hábiles o menos.
- Al cumplir el último paso, el vehículo queda «Entregado».

**PBI:** 10.

### Repuestos

**Qué es:** el kárdex. Registra entradas y salidas, y cada movimiento guarda el saldo.

**Reglas:**
- No permite una salida mayor al stock: el stock nunca queda negativo.
- Un repuesto bajo el mínimo muestra alerta.
- Cada repuesto puede tener su foto.

**PBI:** 11.

### Administración (solo el dueño)

| Pantalla | Qué hace | PBI |
|---|---|---|
| **Usuarios** | Crear usuarios y asignarles uno de los 4 roles | 02 |
| **Mi plan** | Consultar la vigencia, tarifa y cupos del negocio | M07 |
| **Medición de uso** | Cobros del mismo día, consultas de cartera y tiempos, sin datos personales | 23 |
| **Respaldos** | Respaldo manual y el automático de cada noche; exportar todos los registros a Excel | 21 |
| **Carga inicial** | Importar vehículos y ventas a crédito vigentes desde Excel o CSV | 13 |

### Consultar, cambiar o renovar el plan

1. Entra como dueño y abre **Administración → Mi plan**. Verás el número del negocio, el periodo vigente y los cupos utilizados. El panel avisa desde siete días antes del vencimiento. La fecha final está incluida.
2. Revisa qué plan se ajusta al lote. Cada negocio opera en un punto de venta.

| Plan | Tarifa | Usuarios | Vehículos en stock | Mora por antigüedad |
|---|---|---|---|---|
| Prueba piloto | Bs 0 por 30 días, una sola vez | Sin tope durante la prueba | Sin tope durante la prueba | Sí |
| Básico | Bs 150 al mes | 3 | 30 | No |
| Estándar | Bs 250 al mes | 8 | 80 | Sí |

3. Para cambiar de plan, comunica el número del negocio y el plan elegido a quien administra AutoNexo. Se cuentan todos los usuarios, incluido el dueño. Solo los vehículos en exhibición y reservados ocupan cupo. La demo tiene cuatro usuarios, por lo que el Estándar cubre al equipo completo.
4. El administrador abre PowerShell en `D:\AutoNexo\autonexo` y ejecuta `php artisan autonexo:plan` para consultar los negocios. Este comando solo muestra información. Para aplicar un cambio, usa el ID que aparece en la lista. Por ejemplo, `php artisan autonexo:plan 1 estandar` o `php artisan autonexo:plan 1 basico`. Verifica el nombre, la tarifa y la operación antes de confirmar. Pulsa Enter para cancelar si hay algún error.
5. Vuelve a abrir **Mi plan** para comprobar la fecha. Cambiar a otro plan inicia un mes desde hoy y reemplaza el periodo anterior. Repetir el mismo plan vigente agrega un mes a la fecha final. Si ya venció, el nuevo mes empieza hoy. La bitácora guarda el cambio. Los pagos se gestionan fuera del sistema.

**Al llegar al límite**, se bloquean nuevas altas de ese tipo, incluso al cargar vehículos por Excel o CSV. Al bajar de plan se conservan los registros que superan el cupo y los usuarios mantienen su acceso.

**Al vencer**, se suspenden las altas de usuarios y vehículos y el informe por antigüedad. Siguen disponibles los registros, las correcciones, ventas del stock existente, cobros, cartera general y respaldos, según los permisos de cada rol.

### Evaluar el piloto

En **Medición de uso**, el dueño ve los tres pasos del negocio. Se consideran los primeros 30 días calendario desde el alta original, aunque cambie el plan. El criterio operativo para el apartado 11.2 del informe v13 incluye registrar una venta a crédito, confirmar al menos un cobro de esa venta y consultar la cartera. Cuenta la fecha de registro en el sistema. Los pagos importados, anulados o pendientes quedan fuera. Las estadísticas semanales siguen contando eventos del formulario, incluso si después se anula un pago.

Para el seguimiento conjunto, el administrador ejecuta `php artisan autonexo:cohorte 2 3 4` en la instalación que contiene los datos, sustituyendo los IDs de ejemplo por los de los negocios reales del piloto. Se selecciona una cohorte explícita para evitar mezclar ensayos y datos de campo. El informe de consola no altera registros ni muestra identidades.

- **Activación ≥ 70 %**. Proporción de negocios que completaron los tres pasos entre quienes ya terminaron sus 30 días. Los plazos abiertos se informan aparte.
- **Registro diario ≥ 80 %**. De los cobros válidos registrados en los primeros 28 días de cada negocio, proporción registrada el mismo día del pago. Solo se incluyen negocios que terminaron las cuatro semanas. Cada cobro pesa igual.
- **Abandono ≤ 4 %**. Entre los negocios con un plan comercial vigente al cierre del mes anterior al evaluado, proporción sin vigencia al final del mes evaluado. Se utiliza el último mes calendario completo y la bitácora de asignaciones y renovaciones. Es una aproximación basada en vigencia, no acredita pagos.

Sin denominador se muestra «Sin dato». La demostración y los ensayos automáticos no validan la adopción real. Para HP-01 se debe observar al dueño por separado, porque las consultas de cartera del sistema también incluyen a cajeros.

### Cargar vehículos y ventas

1. En **Carga inicial**, descarga el Excel de dos hojas o los CSV de vehículos y ventas por separado.
2. Sustituye los ejemplos por tus datos y conserva los encabezados. En las ventas en USD, usa el mismo chasis que en vehículos. La columna `numero_factura` es opcional. Las plantillas anteriores también funcionan.
3. Para CSV, guarda los archivos en UTF-8, separados por coma o punto y coma. Sube primero los vehículos y después las ventas. Cada archivo admite hasta 5 MB.
4. Revisa los totales y los errores por fila. Las filas válidas ya se guardaron. Vuelve a subir solo las que corregiste.

---

## 5. Cómo funciona por dentro

### El camino de un clic

```text
Navegador  →  Laravel (PHP)  →  PostgreSQL
 (pantalla)    (reglas)          (datos)
```

1. **La pantalla** está hecha con Livewire y Tailwind. Cuando tocas un botón, Livewire avisa al servidor sin recargar toda la página.
2. **Laravel** revisa que tengas permiso para esa acción y aplica las reglas del negocio. Las reglas viven en los «servicios», en la carpeta `app/Servicios`:
   - `CalculadoraDePlan`: las cuotas y las conversiones de moneda.
   - `Ventas`: reservar y vender.
   - `Cobros`: cobrar, convertir y anular.
   - `Cartera`: la deuda por tramos.
   - `CierresDeCaja`: el cierre diario.
   - `Transferencias`: los seis pasos y el plazo del IMT.
   - `CargaInicial`, `Respaldos`, `Comprobantes` y `Metricas`.
3. **PostgreSQL** guarda los datos. Si algo falla a mitad de una operación, se deshace todo (es una transacción), así nunca queda una venta sin su plan de cuotas.

### Las 5 decisiones importantes y por qué

| Decisión | Por qué |
|---|---|
| **El dinero se calcula en centavos enteros**, nunca con decimales sueltos (`float`) | Con decimales sueltos, 0,1 + 0,2 da 0,30000000000000004. Con centavos enteros, el plan cuadra siempre. Se probó con 300 casos sin una sola diferencia (spike PBI-01) |
| **Cada negocio ve solo lo suyo** | Todas las tablas tienen `negocio_id`, y el sistema filtra solo por el negocio del usuario. Un usuario de otro negocio recibe «no encontrado» aunque adivine la dirección |
| **Los cobros no se editan ni se borran, solo se anulan con motivo** | Así nadie puede esconder un cobro. Además, la **bitácora** está protegida dentro de PostgreSQL con un *trigger*: ni siquiera con acceso directo a la base se puede cambiar |
| **Roles y permisos** (spatie/laravel-permission) | Cada botón y cada ruta pide un permiso. El cajero no ve «Anular» y, si escribe la dirección a mano, recibe «prohibido» |
| **Días hábiles con feriados de Bolivia** | El plazo del IMT se cuenta en días hábiles. La clase `Feriados` conoce los feriados fijos y los móviles, como Carnaval, Viernes Santo y Corpus Christi |

### Pruebas automáticas

- Hay **501 pruebas** hechas con Pest. Corren sobre una base aparte, `autonexo_test`, así nunca tocan los datos de la demo.
- Cada criterio de aceptación (CA) de los documentos tiene su prueba. La tabla de trazabilidad del README dice cuál es cuál.
- Se ejecutan con `php artisan test`, y en GitHub también corren solas en cada commit (GitHub Actions).

### Rendimiento de Cartera

El requisito **RNF-02** pide que el percentil 90 (P90) de la carga de Cartera con 20.000 cuotas sea menor a 3 segundos. Para calcularlo, ordena las 30 duraciones de menor a mayor y toma la que ocupa el puesto 27. Se incluye la primera carga.

**Resultado local del 14 de diciembre de 2026** · P90 de **0,600 s**. Las 30 aperturas tardaron entre 0,3902 y 0,6385 s. [Ver los 30 tiempos en CSV](tests/Rendimiento/pr08-2026-12-14.csv). La ficha interactiva para presentar o imprimir está en `D:\AutoNexo\Documentacion\PR08_Cartera_2026-12-14.html`.

**Cómo repetir la prueba PR-08**

1. Abre PowerShell en `D:\AutoNexo\autonexo`. Se requiere Chrome, Node.js 20 o posterior, PHP, las dependencias de desarrollo y una cuenta local de PostgreSQL que pueda crear bases de datos. Usa la configuración normal por variables `DB_*` sin caché de configuración.
2. Si acabas de actualizar el proyecto, ejecuta `npm ci` para instalar las dependencias y `npm run build` para compilar los recursos. En esta PC ya están preparados.
3. Ejecuta `php tests/Rendimiento/cartera.php`. Si PowerShell no reconoce PHP en esta PC, usa `C:\PHP\php.exe tests/Rendimiento/cartera.php`. Se crea una base temporal con 1.000 ventas de 20 cuotas para un solo negocio. Se simulan 500 ventas en USD y 500 en Bs, con pagos completos y parciales, mora y vencimientos futuros. Al terminar se cierra el servidor de prueba y se elimina esa base.
4. La consola indica si cumple. El detalle de la última ejecución queda en `storage/app/pr08-cartera.csv`. La columna `respuesta_ms` mide hasta recibir el HTML y `cartera_lista_ms` incluye el tiempo hasta mostrar los saldos, los tramos y la primera página de mora. Esta última columna determina el P90. Una carga fallida, importes incorrectos o un P90 de 3.000 ms o más hacen fallar la prueba.

La prueba usó Chrome 158, PHP 8.5 y PostgreSQL 18 en Windows. Abrió Cartera 30 veces seguidas en una misma sesión de cajero, con los recursos compilados y la caché normal del navegador. El inicio de sesión se hizo antes de medir. Los resultados corresponden a esta PC con un usuario. Para evaluar Internet, 4G o usuarios simultáneos se requieren pruebas adicionales.

**Medición de uso** registra el tiempo que tarda el servidor en calcular la cartera al abrirla. Cambiar de página mantiene el conteo de consultas. El tiempo completo del navegador se mide por separado con PR-08.

### Respaldo

- Hay un respaldo **automático cada noche** mientras `composer run dev` está corriendo, y uno **manual** desde la pantalla Respaldos.
- Las copias nuevas usan AES-256. Guarda la clave de recuperación por separado. Consulta el [procedimiento de restauración](RESPALDO.md).
- La restauración se probó de verdad con `php artisan autonexo:probar-restauracion --generar`: respalda, restaura en una base limpia y compara conteos y saldos.

### Tecnologías

| Pieza | Herramienta | Para qué |
|---|---|---|
| Lenguaje y marco | PHP 8 con Laravel 12 | El servidor y las reglas |
| Pantallas | Livewire 3 (Volt), Flux y Tailwind CSS 4 | Pantallas que responden sin recargar |
| Base de datos | PostgreSQL | Los datos, las transacciones y el *trigger* de la bitácora |
| PDF | barryvdh/laravel-dompdf | Comprobantes y estado de cuenta |
| Excel | maatwebsite/excel | Plantilla de carga inicial y exportación |
| Respaldo | spatie/laravel-backup | Respaldo diario y manual |
| Pruebas | Pest 4 | Las 501 pruebas |
| Código | Git y GitHub | Un commit por PBI y pruebas automáticas |

---

## 6. Guion de la presentación (10 minutos)

Usa dos pestañas del navegador, o una normal y otra de incógnito: una con el **dueño** y otra con el **cajero**.

| Min. | Qué haces | Qué dices |
|---|---|---|
| 0:00 | Muestras el login | «AutoNexo es un sistema para comercializadoras de autos. Junta pagos, inventario y transferencias. Cada usuario entra con su rol.» |
| 0:30 | Entras como **dueño** y quedas en el Panel | «El dueño ve al instante cuánto le deben, las cuotas vencidas y esta alerta: a la transferencia del Frontier le queda poco para el plazo del IMT.» |
| 1:30 | **Vehículos**: vitrina, buscas «hilux», filtras «Vendido», abres el Frontier | «El inventario es por chasis, que no se puede repetir. Cada auto tiene su historial: quién lo registró, quién lo vendió y qué se corrigió.» |
| 2:30 | Abres un auto en exhibición y le das **Vender**: a crédito, inicial, 12 cuotas y **Calcular** | «El plan se calcula en centavos, así que siempre cuadra. Si escribo una cuota que no cuadra…» (cambias la cuota) «…el sistema me dice la diferencia exacta y no me deja guardar.» Luego registras la venta |
| 4:00 | Pestaña del **cajero**: Cobros, buscas al comprador nuevo y cobras en **bolivianos** | «El cajero cobra en Bs aunque la venta sea en dólares. Usa el tipo de cambio de hoy y me muestra qué cuotas se pagan.» Cambias el tipo de cambio: «Si lo cambio, me pide el motivo.» |
| 5:30 | El cajero intenta entrar a Usuarios o a Respaldos | «El cajero no ve lo que no le corresponde. Aunque escriba la dirección, el sistema se lo prohíbe.» |
| 6:00 | **Dueño**: abres la venta de Juan Carlos, **Anulas** un cobro con motivo y abres el **PDF** | «Un cobro nunca se borra: se anula con motivo, el saldo se recalcula y queda en la bitácora, que ni siquiera desde la base de datos se puede cambiar. Como el comprador dio su consentimiento, puedo sacar su comprobante en PDF o mandárselo por WhatsApp.» |
| 7:00 | **Cartera** por tramos y **Cierre de caja** | «Aquí está la deuda por antigüedad y quién está en mora. Al final del día el cajero cierra la caja; si falta plata, tiene que explicar por qué.» |
| 8:00 | **Transferencias**: marcas el pago del IMT | «El trámite tiene seis pasos, incluido el registro en el RUAT. El plazo del IMT se cuenta en días hábiles, sin fines de semana ni feriados de Bolivia. Al terminar los pasos, el auto queda entregado.» |
| 9:00 | **Medición de uso** y **Respaldos** | «Medimos si el sistema ayuda: los cobros del mismo día subieron de 71 % a 84 % con el recordatorio de cierre. Y hay respaldo automático cada noche, con la restauración probada.» |
| 9:30 | Terminal: `php artisan test`, y GitHub: commits y tablero | «Las 501 pruebas automáticas cubren los cálculos, los permisos y los flujos del sistema.» |

**Si tienes menos tiempo:** usa el guion corto de 5 minutos que está al final del [README](README.md).

**Extra si sobra tiempo:**
- Mostrar el sistema en el **celular** (`composer run celular`).
- Hacer una **Carga inicial** con Excel o CSV.
- Registrar un vehículo nuevo con fotos.

---

## 7. Preguntas probables del docente

**¿Por qué Laravel y PostgreSQL?**
Laravel trae resueltos el login, los permisos, las colas y las pruebas, así que el tiempo se usó en las reglas del negocio. PostgreSQL maneja bien las transacciones y permite proteger la bitácora con un *trigger* dentro de la misma base.

**¿Qué pasa si el cajero se equivoca en un cobro?**
No lo puede borrar ni editar. El dueño lo anula con un motivo, el saldo se recalcula y la anulación queda en la bitácora con quién la hizo y cuándo.

**¿Cómo evitan errores de redondeo con el dinero?**
Todo se calcula en centavos enteros. Cada cuota se redondea a 2 decimales y la diferencia va en la última. El spike del PBI-01 lo comprobó con 300 casos sin ninguna diferencia.

**¿Qué tipo de cambio usa?**
El sistema consulta el tipo oficial del BCB o usa el registrado por el negocio. La venta también puede usar un tipo **pactado** con el comprador. Si el cajero modifica el tipo oficial para un cobro, el motivo queda guardado.

**¿Qué pasa con un pago por QR?**
Queda «por confirmar» hasta que el dueño ve el dinero en su cuenta y lo confirma. Mientras tanto no baja la deuda en la cartera, pero sí cuenta en el cierre de caja del cajero, porque él lo recibió.

**¿Un negocio puede ver los datos de otro?**
No. Cada registro pertenece a un negocio y el sistema filtra siempre por el negocio del usuario. Hay pruebas que lo comprueban: un usuario de otro negocio recibe «no encontrado».

**¿Cómo cuenta el plazo del IMT?**
Son 10 días hábiles desde la minuta, sin fines de semana ni feriados de Bolivia, incluidos los móviles como Carnaval. La alerta aparece cuando faltan 2 días hábiles o menos.

**¿Y si se daña la computadora?**
Hay un respaldo automático cada noche y uno manual. La restauración se probó: respalda, restaura en una base limpia y compara que los conteos y los saldos sean iguales. El dueño también puede exportar todo a Excel.

**¿Cómo saben que funciona?**
Hay 501 pruebas automáticas. Corren en la base de pruebas local. En GitHub la rama de despliegue comprueba la imagen Docker con PostgreSQL temporal.

**¿Los datos son reales?**
No, son simulados, como se permitió. Las fotos son libres, de Unsplash, y cada una corresponde a su modelo. Los créditos están en el README.

**¿Qué falta?**
- Los 6 PBI diferidos (14 a 19), que según los documentos no entran en el MVP.
- Configurar un servicio SMTP y comprobar que llegan los enlaces de recuperación.
- Instalar en un servidor con dominio y HTTPS el ZIP preparado en `D:\AutoNexo\Despliegue`. Los pasos están en `D:\AutoNexo\GUIA_DE_ARRANQUE_Y_DESPLIEGUE.md`. La demostración local funciona sin publicar el sistema.

**¿Funciona en el celular?**
Sí. Las pantallas se adaptan, y en la misma red WiFi se entra con la IP de la computadora.

---

## 8. Si algo falla

| Síntoma | Solución |
|---|---|
| La página no abre | Revisa que la terminal de `composer run dev` siga abierta y sin errores |
| Error de conexión a la base | Abre PostgreSQL (en Servicios de Windows, `postgresql-x64-18`) y recarga |
| Se ve sin estilos | Ejecuta `npm run build` o vuelve a lanzar `composer run dev` |
| No aparece la alerta del IMT ni las cuotas vencidas | La demo se cargó hace días: ejecuta `php artisan autonexo:demo` |
| Las fotos no cambian después de reiniciar la demo | Recarga con `Ctrl + F5` |
| El celular no entra | La misma red WiFi, permitir PHP en el firewall en redes privadas, y la IP correcta (`ipconfig`) |
| «Registra primero el tipo de cambio del día» | Abre Cobros, reintenta la consulta al BCB o registra el valor y la fuente manualmente |
| Olvidaste la contraseña de un usuario demo | Todas son `password` |

---

## 9. Glosario

| Palabra | Qué significa |
|---|---|
| **PBI** | *Product Backlog Item*: cada funcionalidad del backlog. El MVP tiene 17 |
| **CA** | Criterio de aceptación: cómo se comprueba que un PBI está terminado |
| **MVP** | Producto mínimo viable: lo justo para que el negocio lo use |
| **Kanban** | El método con que se ordenó el trabajo: una tarjeta por PBI, de «por hacer» a «hecho» |
| **Spike** | Una prueba técnica corta para quitar un riesgo; aquí, el cálculo de cuotas del PBI-01 |
| **Cartera** | El total de lo que los compradores deben |
| **Mora** | Cuando un comprador tiene cuotas vencidas sin pagar |
| **Tramo** | Grupo de deuda según cuántos días lleva vencida |
| **Kárdex** | El registro de entradas y salidas de un repuesto, con el saldo después de cada movimiento |
| **Minuta** | El documento de compraventa que firman vendedor y comprador |
| **IMT** | Impuesto Municipal a las Transferencias; tiene plazo y multa si se paga tarde |
| **Derechos Reales** | La oficina donde se registra el cambio de dueño |
| **TC** | Tipo de cambio entre bolivianos y dólares |
| **Bitácora** | El registro de todo lo que pasa en el sistema: quién, qué y cuándo. No se puede cambiar |
| **Anular** | Dejar sin efecto un registro sin borrarlo, con un motivo |
| ***Trigger*** | Una regla dentro de PostgreSQL que se ejecuta sola; aquí impide cambiar la bitácora |
| **Livewire** | Hace que las pantallas respondan sin recargar la página |
| **Migración** | Un archivo que crea o cambia las tablas de la base, siempre igual en cualquier computadora |
| **Seeder** | El archivo que carga los datos de demostración |
