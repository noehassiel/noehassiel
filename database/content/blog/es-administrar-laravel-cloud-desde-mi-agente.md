---
title: Cómo administro mis apps de Laravel Cloud desde mi agente de código con Cloud MCP
slug: administrar-laravel-cloud-desde-mi-agente-con-cloud-mcp
locale: es
translation_of: managing-laravel-cloud-apps-from-my-coding-agent-with-cloud-mcp
category: Laravel Cloud
excerpt: Nueve apps, dos organizaciones y un agente de código. Lo que le dejo hacer en Laravel Cloud por MCP, lo que pasa por el CLI y lo que nunca le dejo tocar.
---

*Laravel me dio créditos de Cloud por este post, pero las opiniones son mías.*

Administro nueve apps en <a href="https://cloud.laravel.com" rel="sponsored">Laravel Cloud</a> repartidas en dos organizaciones. Una es la mía, con este sitio, una app de tarjetas de lealtad, un sitio de invitaciones de boda y algunos proyectos de clientes. La otra es Clauger, la empresa industrial en Estados Unidos donde lidero el desarrollo de software.

Casi ya no abro el dashboard de Cloud. La mayoría de lo que antes resolvía a puro clic, ahora lo pido en palabras normales, y mi agente de código lo hace a través del [servidor MCP de Laravel Cloud](https://laravel.com/cloud/docs/mcp-server). Este post es cómo se ve eso en el día a día: dónde brilla, dónde me paso al CLI y las reglas que evitan que se vuelva un riesgo.

## La configuración es una línea

Uso [Amp](https://ampcode.com). Agregar el servidor MCP de Cloud es un comando, y la documentación de Cloud trae el equivalente para Claude Code, Cursor y Codex:

```bash
amp mcp add laravel-cloud cloud.laravel.com/mcp
```

Inicia sesión con OAuth, así que no hay token que pegar en ningún lado. A partir de ahí, cualquier conversación puede listar aplicaciones, leer entornos y deploys, traer logs y métricas, y también cambiar cosas: variables de entorno, procesos en segundo plano, dominios, deploys.

Cada conversación de Amp corre en su propio sandbox en la nube con mi repositorio clonado. Entonces el agente tiene Cloud de un lado y mi código del otro. Esa combinación es la que importa. Puede leer el error en producción *y* abrir el archivo al que apunta.

## Preguntas que antes resolvía a clics

Lo primero que pedí, por pura curiosidad, fue un inventario de todo lo que tengo corriendo. Una llamada para listar organizaciones, otra para listar aplicaciones con sus entornos, y tuve una tabla que nunca me había tomado la molestia de hacer:

| Qué | Respuesta |
| --- | --- |
| Apps | 9 en 2 organizaciones |
| PHP | 8.5 en todas menos una en 8.4 |
| Deploys | push-to-deploy en las nueve |
| Hibernación | prendida en cinco, apagada en las cuatro que tienen que responder al instante |

Algo pequeño, pero encontró algo: una app tenía comentado su comando de deploy `migrate --force`. Bueno saberlo antes de que la siguiente migración salga y en silencio no corra.

Las preguntas que más hago son más chicas y más urgentes. "¿Por qué falló el último deploy?" De esa escribí [un post completo](/blog/averiguar-por-que-fallo-un-deploy-preguntandole-a-tu-agente). La otra es "¿de verdad está roto producción, o somos nosotros?"

## "¿Es el caché, o somos nosotros?"

Una noche aparecieron tres errores en Nightwatch en quince minutos, todos de clauger.io, todos apuntando a Redis:

- `Undefined array key 1` dentro del `RedisQueue` del propio Laravel, en un worker
- `read error on connection to tls://cache-...caches.laravel.cloud:6379` mientras renderizaba una página
- `RedisException: Connection timed out` cuando alguien le hizo una pregunta a nuestro asistente de IA interno, lo que le dejó un error 500

Tres errores que parecen una caída. Le pedí al agente que revisara el caché antes de tocar código. De Cloud trajo:

- **El recurso de caché:** Valkey, estado `available`, unos 17 MB usados de 250 MB, política de expulsión `allkeys-lru`.
- **Las métricas del caché en esa ventana:** lecturas y escrituras estables alrededor de 36 por segundo, con una baja corta a unas 30 justo en el minuto del primer error. Nada raro en los otros dos.
- **Los deploys recientes:** el anterior terminó dos horas antes, y el siguiente empezó *después* de los tres errores. O sea que no los causó un deploy.

Su conclusión fue cuidadosa: el caché no falló ni se reinició. Hubo un parpadeo breve, y nuestro código no lo manejó bien. Eso cambió el arreglo por completo. En lugar de agrandar el caché, hicimos que la única acción que devolvía un 500 aguantara un tropiezo de Redis. Ahora el asistente atrapa la falla cuando encola la respuesta, la marca como fallida y le dice al usuario "Couldn't start answering just now. Please ask again." El usuario recibe un mensaje honesto, no un 500 y una pregunta atorada en "procesando" para siempre.

Sin el agente, habría abierto cuatro dashboards, alineado horarios a mano y probablemente agrandado el caché para sentir que hice algo.

## Cuando el agente *no* debe ver el valor

Aquí aprendí a ir más despacio.

En el sitio de la boda cambiamos su servidor MCP de un token simple a OAuth con Laravel Passport. Passport necesita una llave privada y una pública en el entorno. El agente pudo haberlas generado y escrito en Cloud con una sola llamada. No lo hizo, y tuvo razón. Todo lo que pasa por una llamada a una herramienta termina en el historial de la conversación, y una llave privada no tiene nada que hacer en un chat.

En cambio, me dio los comandos de `openssl` para correrlos en mi Mac y me pidió pegar las llaves yo mismo en el dashboard de Cloud. Detuvo el push hasta que le dije que ya estaban, porque hacer push a `master` despliega a producción de inmediato, y la versión con OAuth habría salido en vivo sin sus llaves.

En el camino salieron dos detalles de Cloud, y los dos me costaron tiempo:

- **Los valores de varias líneas necesitan comillas dobles.** El editor de entorno lee formato `.env`, así que una llave PEM sin comillas solo conserva su primera línea. En mi primer intento además había un espacio de más después del `=`.
- **Cloud oculta los valores de las variables en las respuestas de la API.** El agente pudo confirmar que las llaves existían, pero no que estuvieran bien formadas. Así que lo revisó desde afuera después del deploy: una petición con un token falso recibió `401 Unauthenticated`, lo que prueba que la llave pública carga. Una petición a `/oauth/token` recibió `invalid_client`, lo que prueba que la privada también.

Cuando OAuth funcionó, el agente borró por MCP la variable vieja `MCP_TOKEN`. Borrar una variable que ya nadie usa es justo el tipo de tarea que quiero que haga.

Mi regla desde entonces: **el agente puede administrar secretos, pero nunca maneja sus valores.** Para los secretos de clauger.io, escribimos los pasos para que el agente use el [CLI de Cloud](https://laravel.com/cloud/docs/api/cli), pasando el valor desde una variable de shell para que nunca aparezca en la conversación:

```bash
printf '%s' "$PAYCHEX_SECRET_VALUE" | cloud secret:create --name=PAYCHEX_CLIENT_SECRET --json -n
```

Ese mismo prompt le pide revisar que la variable no esté vacía con `test -n`, comparar solo nombres de llaves y detenerse al primer error. No intenta nada ingenioso.

## ¿MCP o CLI?

Uso los dos, y a estas alturas la línea entre ellos es bastante clara:

| Usa MCP para | Usa el CLI para |
| --- | --- |
| Preguntas: deploys, logs, métricas, issues | Todo lo que quiero repetible o en un script |
| Lecturas puntuales en varias apps | Secretos, pasados desde una variable |
| Cambios pequeños y aprobados en la conversación | Procesos en segundo plano de una app con mucho movimiento, donde quiero el comando exacto en el historial |

El CLI además tiene una trampa que vale la pena conocer. Lee primero la variable de entorno `LARAVEL_CLOUD_TOKEN`, y ese token pertenece a una sola organización. Mientras preparaba el sandbox para este mismo post, el script de configuración se detuvo con:

```text
The API token in LARAVEL_CLOUD_TOKEN belongs to [ClaugerUSA], not [noe-bandala].
```

El sandbox tenía mi token del trabajo, y este repositorio apunta a mi organización personal. El CLI se negó en lugar de desplegar en el lugar equivocado, que es justo lo que quieres. Pero si trabajas con varias organizaciones, dale a cada proyecto el token de su propia organización, y limítalo. Cloud te deja restringir un token a ciertos permisos y ciertos entornos.

## Las reglas viven en el repo

Lo más útil que hice no fue conectar el MCP. Fue escribir, en el repositorio, lo que el agente puede hacer, donde todo agente lo lee antes de trabajar. El `AGENTS.md` de este sitio tiene una tabla con la app, su único entorno (que es producción), sus dominios, y esto:

```text
Every write here touches production. Ask the user before deploying,
changing environment variables or secrets, or running `cloud command:run`
or `cloud tinker`.
```

Esa es toda la política. Leer es gratis. Escribir espera a que yo diga. El agente no tiene que adivinar, y yo no tengo que acordarme de repetirlo cada vez.

## Cómo se siente, honestamente

Es como trabajar con un colega que ya leyó cada línea de log y nunca se cansa de alinear horarios. Casi todo el valor está en la lectura. Me ahorra los veinte minutos entre "algo está mal" y "esto es lo que está mal", y esos son los veinte minutos en los que es más probable que haga algo precipitado.

No es magia. Solo sabe lo que Cloud guarda, y puede equivocarse con mucha seguridad. En una sesión me dijo que conectara a un cliente a la URL `laravel.cloud` de la app, que en esa app está apagada; la dirección real es el dominio propio. Cada vez que su respuesta depende de algo que no ha revisado, le pido que lo revise.

Si ya estás en Cloud y usas un agente de código, conecta el servidor MCP esta semana, antes de necesitarlo. Empieza con preguntas. Agrega escrituras poco a poco, y escribe las reglas antes de hacerlo.
