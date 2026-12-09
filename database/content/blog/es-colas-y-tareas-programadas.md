---
title: Colas y tareas programadas en Laravel Cloud, de principio a fin
slug: colas-y-tareas-programadas-en-laravel-cloud
locale: es
translation_of: setting-up-queues-and-scheduled-tasks-on-laravel-cloud
category: Laravel Cloud
excerpt: Cómo una app de Laravel en producción corre 25 procesos en segundo plano, una cola administrada y el scheduler en Laravel Cloud, y el deploy que mató nuestra nómina del martes.
---

*Laravel me dio créditos de Cloud por este post, pero las opiniones son mías.*

Casi todos los tutoriales de colas terminan en `php artisan queue:work`. Esa es la parte fácil. La difícil aparece semanas después: un job que tarda veinte minutos, un deploy a la mitad, y un correo a Recursos Humanos diciendo que la nómina falló.

Este post es sobre clauger.io, la plataforma interna que lidero en Clauger, una empresa industrial en Estados Unidos. Corre en <a href="https://cloud.laravel.com" rel="sponsored">Laravel Cloud</a> y hace mucho trabajo en segundo plano: nómina, cuentas por pagar, reportes de costos de obra, revisiones de documentos con IA, sincronización con Procore y Business Central. Aquí está cómo están configuradas sus colas y su agenda, para qué sirve cada decisión y qué se rompió.

## Lo que de verdad está corriendo

El entorno de producción tiene dos piezas de cómputo:

| Instancia | Tipo | Tamaño | Qué hace |
| --- | --- | --- | --- |
| App | app cluster | 1 vCPU, 4 GB | Tráfico web, el scheduler, 25 procesos en segundo plano |
| default | cola administrada | 256 MB, de 0 a 3 workers | La cola `default` |

La cola administrada se encarga de los jobs de todos los días: notificaciones, sincronizaciones pequeñas, todo lo que se despacha sin nombrar una cola. Cloud escala sus workers entre cero y tres según lo que esté esperando, así que solo la pagamos mientras trabaja. La instancia App también tiene un worker propio en esa misma conexión `cloud`:

```text
php artisan queue:work cloud --queue=default --sleep=0 --quiet
```

Todo lo demás tiene una cola con nombre y su propio worker. Algunos de los 25:

```text
php artisan queue:work redis --queue=procore --tries=20 --timeout=650 ...
php artisan queue:work redis --queue=ap-invoices --tries=1 --timeout=600 ...
php artisan queue:work bulk --queue=ppa --tries=3 --timeout=1800 ...
php artisan queue:work bulk --queue=payroll --tries=1 --timeout=1300
php artisan nightwatch:agent
```

¿Por qué una cola por módulo y no una cola gigante? Aislamiento. Cuando la API de Procore se pone lenta, los jobs de Procore se acumulan en la cola `procore` y nadie más se entera. Cuando alguien de contabilidad sube 300 facturas, la nómina no se queda esperando detrás.

Te soy honesto con el costo: 25 procesos de larga duración en una sola instancia de 1 vCPU es más de lo que recomienda la [documentación de Cloud](https://laravel.com/cloud/docs/workers). Sugieren un cluster de workers dedicado para el trabajo en segundo plano en producción, para que los jobs no compitan por CPU con las peticiones web. La mayoría de estos workers duermen casi todo el día, así que aguanta, pero el cluster de workers es el siguiente paso.

## ¿Worker o custom? Importa

Cloud ofrece dos tipos de proceso en segundo plano. Un **worker** arma el comando `queue:work` por ti a partir de la conexión, la cola, los intentos y el timeout que elijas. Un proceso **custom** corre exactamente el comando que escribes.

Los procesos tipo worker agregan sus propios valores por defecto. Todos los de tipo worker de arriba terminan en `--backoff=30 --sleep=3 --rest=0 --quiet`, los quieras o no. Cuando necesito control exacto, por ejemplo un worker con `--memory=512` y sin backoff, uso un proceso custom y escribo el comando completo.

La contra: con un proceso custom, Cloud no sabe cuál es la conexión ni la cola. La API las devuelve como `null`. Solo viven dentro del comando, así que se revisan viendo el proceso que corre, no el dashboard. Más sobre eso abajo.

## El ajuste que muerde: `retry_after` contra `--timeout`

Este nos costó jobs reales, así que tiene su propia sección.

Cada conexión de cola tiene un `retry_after`. Si un job lleva reservado más de esos segundos, Laravel asume que el worker murió y se lo pasa a otro worker. Mientras tanto, el primero puede seguir corriéndolo tan tranquilo. Ahora corre dos veces.

Nuestra nómina tarda hasta 20 minutos. Nuestra conexión `redis` normal reintenta a los 700 segundos. Así que en esa conexión, la nómina se le pasaría a un segundo worker unos doce minutos después de empezar, cada vez.

La solución es una segunda conexión que solo cambia en paciencia:

```php
// config/queue.php
'bulk' => [
    'driver' => 'redis',
    'connection' => 'default',
    'queue' => 'bulk-closure',
    'retry_after' => 3700, // longer than any job on this connection
],
```

Un detalle que no es obvio: `retry_after` sale de la conexión **que corre el worker**, no de la que usaste al despachar el job. Despachar a `bulk` es solo la mitad del arreglo. El worker también tiene que correr `queue:work bulk ...`. Si lo apuntas a `redis`, usa en silencio los 700 segundos de esa conexión.

Y la regla que seguimos para cada job largo:

- El `$timeout` del job (1200 segundos para la nómina) es cuánto puede correr.
- El `--timeout` del worker (1300) es un poco mayor, para que el job venza de forma limpia antes de que el worker lo mate.
- El `retry_after` de la conexión (3700) es mayor que los dos, para que ningún job se entregue dos veces mientras sigue corriendo.

```php
class BuildPayroll implements ShouldQueue
{
    public int $timeout = 1200; // below the bulk connection's 3700s retry_after

    public function __construct(public int $runId)
    {
        $this->onConnection('bulk');
        $this->onQueue((string) config('payroll.queue', 'payroll'));
    }
}
```

Pon esos tres números en ese orden y los jobs largos dejan de hacer cosas raras.

## Los deploys reinician tus workers. Planéalo

Aquí está el martes que mencioné. La nómina está programada cada martes a las 9:00, hora del Este. El 8 de diciembre, varias personas hicieron push a `master` entre las 9:06 y las 9:31. Cada push es un deploy, y cada deploy reemplaza los contenedores, workers incluidos. Así está diseñado: los workers tienen que reiniciarse para tomar el código nuevo. Pero mató la nómina que se estaba armando. Luego mató el reintento.

Cuando se asentó el polvo, los reintentos empezaron a chocar con el límite de Procore de 600 peticiones por hora, que comparten todos los módulos. El job tenía `$tries = 1`, así que un solo "too many requests" lo hacía fallar para siempre, y las copias que quedaron de las corridas muertas fallaban al instante con "attempted too many times". Cada una le mandó un correo a Recursos Humanos.

Cambiamos tres cosas.

**Esperar el límite en lugar de fallar.** Ahora el job se regresa a la cola por diez minutos cuando Procore pide bajarle:

```php
public int $tries = 8;
public int $maxExceptions = 1; // real errors still fail right away

if ($rateLimited && $this->attempts() < $this->tries) {
    $this->release(600);

    return;
}
```

`$maxExceptions = 1` es lo que hace seguro un `$tries` alto. Regresarse a la cola cuenta como intento, pero lanzar una excepción hace fallar el job a la primera.

**Ignorar las copias sobrantes.** Un job que despierta para una corrida que ya terminó o ya falló ahora no hace nada:

```php
if ($run === null || in_array($run->status, [PayrollRun::READY, PayrollRun::FAILED], true)) {
    return;
}
```

**Buscar corridas muertas más seguido y reintentar más de una vez.** Un comando programado marca como atoradas las corridas que llevan 25 minutos "armándose" y las vuelve a encolar, hasta cuatro veces por semana. Antes corría cada diez minutos y reintentaba una sola vez.

## El scheduler

En Cloud, el scheduler es un switch en la instancia App. Lo prendes, despliegas, y Cloud corre `schedule:run` cada minuto por ti. Sin cron que configurar. Todo lo demás vive en `routes/console.php`, como en cualquier app de Laravel:

```php
Schedule::command(ReapStalePayrollRuns::class)
    ->everyFiveMinutes()
    ->withoutOverlapping(10);
```

`withoutOverlapping` toma un candado en el caché, para que una corrida lenta no se apile sobre sí misma. El `10` son los minutos que dura el candado si el proceso muere sin soltarlo. Mantenlo corto: un candado que sobrevive a un deploy puede saltarse tu tarea en silencio hasta que expire.

Cloud también tiene una lista aparte de comandos programados por instancia, en el dashboard y en el CLI. No la usamos; mantenemos toda la agenda en el código para que se revise y se versione como todo lo demás.

## Agregar un worker sin adivinar

Cuando un módulo necesita una cola nueva, agregamos su worker con el [CLI de Laravel Cloud](https://laravel.com/cloud/docs/api/cli). Empezamos desde el dashboard, pero el CLI es más fácil de repetir y revisar. Casi siempre lo corre mi agente de código, y yo apruebo el comando antes.

```bash
cloud background-process:create inst-a26e4e28-... \
  --type=custom \
  --command='php artisan queue:work bulk --queue=payroll --tries=1 --timeout=1300' \
  --processes=1 --json -n
```

Dos hábitos salieron de hacerlo mal:

**Crear un proceso nuevo en lugar de editar el comando de uno viejo.** No confiamos en que un comando editado se aplique en el siguiente deploy, así que tratamos los procesos como reemplazables: agregamos el nuevo, lo revisamos y luego borramos el viejo.

**El proceso arranca en el siguiente deploy, no al instante.** Cuando agregamos el worker de nómina, no apareció ningún deploy nuevo durante unos dos minutos y medio. Una revisión en ese rato mostró 21 workers y ninguno de nómina. Espera a que termine un deploy antes de ir a buscarlo.

Después revisa lo real, no el dashboard:

```bash
cloud command:run production --cmd='ps aux | grep queue:work' -n
```

```text
www-data  111  ...  php artisan queue:work bulk --queue=payroll --tries=1 --timeout=1300
```

Si está en `ps`, está corriendo. Si no está, lo demás no importa.

## Lo que haría desde el día uno

Si empezara clauger.io de nuevo:

1. Pondría la cola `default` en una cola administrada y me olvidaría de ella.
2. Le daría a cada módulo lento o delicado su propia cola con nombre y su worker.
3. Escribiría juntos el `$timeout`, el `--timeout` del worker y el `retry_after` de la conexión, en ese orden, de menor a mayor.
4. Asumiría que cualquier deploy puede matar cualquier job en cualquier momento, y haría que fuera seguro volver a correrlo.
5. Movería el trabajo en segundo plano a un cluster de workers dedicado en cuanto hubiera más que un puñado de workers.

Nada de esto es exclusivo de Cloud. Cloud solo hace que las partes que no son tu código, como reiniciar workers, correr el scheduler y escalar la cola por defecto, sean trabajo de alguien más. Las partes que sí son tu código siguen necesitando el cuidado.

*Más detalle en la documentación de Laravel Cloud sobre [colas](https://cloud.laravel.com/docs/queues) y [workers](https://laravel.com/cloud/docs/workers).*
