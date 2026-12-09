---
title: Cómo averiguar por qué falló un deploy preguntándole a tu agente de código
slug: averiguar-por-que-fallo-un-deploy-preguntandole-a-tu-agente
locale: es
translation_of: finding-out-why-a-deploy-failed-by-asking-your-coding-agent
category: Laravel Cloud
excerpt: Tres deploys fallidos reales en Laravel Cloud, cómo mi agente de código leyó los logs por mí, y el único que honestamente no pudo explicar.
---

*Laravel me dio créditos de Cloud por este post, pero las opiniones son mías.*

Tengo nueve apps en <a href="https://cloud.laravel.com" rel="sponsored">Laravel Cloud</a>. Siete son mías, incluido este sitio. Dos son de Clauger, la empresa industrial en Estados Unidos donde lidero el desarrollo de software. Todas se despliegan solas cada vez que hago push a la rama principal.

El push-to-deploy es maravilloso hasta que un push falla justo cuando vas entrando a una junta. La más grande de esas apps, clauger.io, lleva 1,719 deploys. 76 fallaron. Casi todos por una razón aburrida. El chiste no es arreglarlo, es encontrar la razón aburrida rápido.

Hoy ya no abro el dashboard para eso. Le pregunto a mi agente de código. Así funciona, con tres fallas reales: dos que resolvió en minutos y una que nadie pudo explicar.

## La configuración

Uso [Amp](https://ampcode.com) como agente de código. Cada conversación corre en su propio sandbox en la nube con mi repo clonado, así que puede leer el código, correr las pruebas y hablar con el mundo exterior. Para Cloud tiene dos caminos:

- El [servidor MCP de Laravel Cloud](https://laravel.com/cloud/docs/mcp-server), conectado una sola vez en Amp. Le da al agente herramientas como *listar deploys*, *ver un deploy* y *leer los logs de un deploy*.
- El [CLI de Laravel Cloud](https://laravel.com/cloud/docs/api/cli), con un token de API guardado como secreto, para todo lo que quiero que sea repetible.

Entonces, cuando escribo "¿por qué falló el último deploy de returnpolicy.cc?", el agente hace más o menos esto:

```js
const failed = await list_deployments({
  organization_id,
  environment_id,      // production
  status: "failed",
})

const logs = await get_deployment_logs({
  organization_id,
  deployment_id: failed.data[0].id,
})
```

Los logs llegan por pasos: clonar, preparar el entorno, comandos de build, comandos de deploy, actualizar el stack y mandar el tráfico. Cada paso trae su estado y su salida. El agente busca el primer paso que falló y lee su salida, que es justo lo que yo haría, pero sin bajar por 140 líneas de `Installing ...`.

## Caso 1: un nombre con 7 caracteres de más

**returnpolicy.cc, 1 de noviembre, 22:54 UTC.** Una app de tarjetas de lealtad que construí. Subí una función que guarda qué correos del sistema ya recibió cada cliente. El deploy falló. El siguiente push, dos minutos después, también.

El agente regresó con esta línea del paso de comandos de deploy:

```text
SQLSTATE[42000]: Syntax error or access violation: 1059
Identifier name 'system_email_deliveries_system_email_recipient_type_recipient_id_unique'
is too long
```

Laravel arma los nombres de los índices con el nombre de la tabla y de las columnas. Ese mide 71 caracteres. MySQL acepta 64.

¿Por qué no lo detectaron las pruebas? Porque corren en SQLite en memoria, y a SQLite no le importa qué tan largo sea el nombre de tu índice. Producción corre en una base de datos MySQL de Laravel Cloud, y a esa sí.

La segunda falla traía otro error: `Table 'system_email_deliveries' already exists`. MySQL no revierte los cambios de esquema, así que el primer intento creó la tabla y murió en el índice. El segundo se tropezó con la tabla a medias.

El arreglo cubrió las dos cosas:

```php
Schema::dropIfExists('system_email_deliveries');

Schema::create('system_email_deliveries', function (Blueprint $table) {
    $table->id();
    $table->string('system_email');
    $table->morphs('recipient');
    $table->string('email');
    $table->timestamps();

    $table->unique(['system_email', 'recipient_type', 'recipient_id'], 'system_email_deliveries_unique');
});
```

El `dropIfExists` solo es seguro porque esa tabla era nueva y estaba vacía. No lo copies a una migración de una tabla con datos reales.

El arreglo salió en vivo a las 23:08, unos catorce minutos después de la primera falla. Lo que quiero que notes: **los clientes no vieron nada de esto.** En los dos deploys fallidos, los pasos de "actualizar el stack" y "mandar el tráfico" aparecen como cancelados. Cloud siguió sirviendo la última versión buena mientras yo arreglaba la migración. En Cloud, un deploy fallido es una molestia, no una caída.

Esa misma noche, otro commit hizo que las pruebas pasaran también en MySQL, para que la próxima vez este tipo de error aparezca antes del push.

## Caso 2: seis builds en rojo en cuarenta minutos

**clauger.io, 23 de noviembre, de 21:02 a 21:42 UTC.** Seis deploys seguidos fallaron en el build. Cada uno era un commit distinto, una función distinta del mismo módulo, subidos uno tras otro.

Cuando los builds fallan en fila, el más reciente es el lugar equivocado para empezar. Le pedí al agente que comparara los seis. La misma línea, todas las veces:

```text
PHP Fatal error: Cannot use Livewire\Attributes\Url as Url because
the name is already in use in /var/www/html/app/Livewire/Ppa/Show.php on line 30
```

El componente importaba el facade `URL` de Laravel y el atributo `#[Url]` de Livewire. En PHP los nombres de clase no distinguen mayúsculas, así que esos dos imports chocan. Moría durante `composer install`, cuando `php artisan package:discover` arranca la app, así que el build ni siquiera llegaba a `npm run build`.

El arreglo fue una línea, un alias:

```php
use Illuminate\Support\Facades\URL as SignedUrl;
use Livewire\Attributes\Url;
```

Se desplegó a las 21:54. Otra vez, producción se quedó en el último build bueno durante los cuarenta minutos. El costo fue una pila de filas en rojo y un equipo preguntándose por qué sus cambios no estaban en vivo.

Lo que cambié después fue cómo pregunto. "¿Por qué falló el último deploy?" te da una respuesta. "¿Los últimos deploys fallaron por la misma razón?" te da el patrón.

## Caso 3: el que los logs no pudieron explicar

**clauger.io, 2 de diciembre, 12:44 y 12:48 UTC.** Dos deploys fallaron con esto, y nada más:

```text
The deployment has failed unexpectedly, and we were unable to determine
the cause. Contact support for assistance.
```

Todos los pasos del build terminaron. La imagen se subió. El deploy simplemente no pasó. El siguiente push, cuatro minutos después, salió bien, igual que todo lo que vino después.

Lo incluyo porque aquí es donde descubres si tu agente sirve o solo suena seguro. No había nada en los logs de dónde razonar. La respuesta honesta fue: no es tu código, vuelve a intentarlo y escribe a soporte si se repite. No se repitió. Cualquier historia más allá de eso habría sido inventada, y una causa inventada es peor que ninguna, porque terminas "arreglando" algo que no estaba roto.

## Cómo le pregunto

Después de unos meses así, mis prompts para un deploy fallido se ven así:

```text
El último deploy a producción de clauger.io falló. Encuentra el primer
paso que falló y cita la línea exacta del error. Dime si producción siguió
sirviendo la versión anterior. Revisa si los deploys fallidos anteriores
tuvieron la misma causa. No despliegues ni cambies nada; solo dime.
```

Cada frase tiene su razón:

- **"Cita la línea exacta del error"** evita que el agente convierta un stack trace en algo más vago.
- **"Si producción siguió sirviendo"** es lo primero que de verdad necesito saber. Casi siempre la respuesta es sí, y me baja el pulso.
- **"Los deploys fallidos anteriores"** atrapa el Caso 2.
- **"No despliegues"** importa porque las mismas herramientas que leen deploys también pueden lanzarlos.

Esa última regla también vive en el repo, para no tener que repetirla. El `AGENTS.md` de este sitio, que los agentes leen antes de trabajar, dice:

```text
Every write here touches production. Ask the user before deploying,
changing environment variables or secrets, or running `cloud command:run`
or `cloud tinker`.
```

Leer logs es gratis. Desplegar a producción es decisión mía.

## Lo que te diría antes de intentarlo

El agente no sabe nada que no puedas encontrar en el dashboard. Cada respuesta de este post salió de los logs de deploy que Cloud ya guarda. Lo que te ahorra es la lectura: encontrar el único paso fallido entre nueve, la única línea fatal entre 400, y darte cuenta de que seis fallas en realidad son una.

Si despliegas con cada push, configúralo antes de necesitarlo. El peor momento para conectar un servidor MCP es mientras un deploy está en rojo.

*La documentación de Laravel Cloud que usé para esto: el [servidor MCP](https://laravel.com/cloud/docs/mcp-server) y el [CLI](https://laravel.com/cloud/docs/api/cli).*
