# Despliegues

## Título de la vista

Qué versión corre en desarrollo y en producción, y todas las versiones de cada servicio con su recorrido.

## Descripción funcional

A la izquierda están los servicios de la plataforma (las aplicaciones Maya, Odoo, Keycloak, n8n y user-worker). Al elegir
uno se ve lo que corre en cada entorno y, debajo, sus versiones, de la más nueva a la más antigua. Cada versión lleva sus
pasos en el orden en que ocurren: cambio, imagen, registry, desarrollo, etiqueta y producción. Los servicios de la plataforma
(Keycloak, n8n y user-worker) no llevan ni cambio ni etiqueta.

Los cambios de versión se piden aquí y los hace el servidor de cada entorno, que recoge la petición en unos segundos. Desde el
panel de desarrollo, producción solo se ensaya: se calcula qué cambiaría y no se toca nada. Si un servidor no admite cambios en
ese momento, el botón explica qué va a pasar y da los comandos para hacerlo a mano.

Un agente en el servidor de cada entorno envía la información: cada 30 segundos o cada minuto y, mientras hay algo en
marcha, cada 10 segundos. La pantalla se actualiza sola.

## Objetivo para el usuario

Seguir una versión desde que entra el cambio hasta que llega a producción, saber en qué paso ha fallado y por qué, y poder
poner otra versión.

## Elementos visibles

- Lista de servicios: qué versión corre, qué está en marcha (con su avance) o qué ha fallado.
- Desarrollo y Producción: la versión que corre, desde cuándo, lo que viene de camino y los errores graves desde el
  despliegue (los registros críticos y altos que ha enviado esa aplicación).
- Versiones: qué cambia, cuándo se hizo y sus pasos. Si la etiqueta y la imagen de `main` son del mismo cambio, salen juntas.

| Estado de un paso | Significa |
|---|---|
| Hecho | Terminó bien |
| Un porcentaje | Está en marcha. Si no lo mide el agente, se calcula con lo que tardó otras veces |
| En espera | Empieza cuando acabe el paso anterior |
| Corriendo | Es la versión que corre en ese entorno |
| Estuvo aquí | Corrió en ese entorno y ahora corre otra |
| Ha fallado | Al abrirlo se ve la causa y el enlace a su registro |
| Sin hacer | No ha llegado a ese paso |

## Acciones disponibles

- Pulsar un paso: lo abre por dentro, con lo que ha tardado cada parte. Lo que está en marcha o acaba de fallar se abre solo.
- «Volver a…» y «Poner en desarrollo»: cambian la versión de un entorno. A desarrollo puede ir cualquiera que tenga imagen.
- «Publicar… como…» y «Poner en producción»: a producción solo van la que corre en desarrollo, si su servidor
  sigue informando y dice que responde bien, y las que ya estuvieron en producción. Si aún no tiene etiqueta, se le pone antes.
- «Ensayar en producción»: enseña qué cambiaría al poner esa versión, sin ponerla. Aquí vale también una sin etiqueta.
- «Anular»: para un cambio pedido. En desarrollo, solo hasta que empieza a desplegarse: cortarlo a medias dejaría la
  aplicación bloqueada. Si ya ha empezado, se espera a que acabe y se vuelve a la versión anterior.
- «Ver detalles»: réplicas, componentes, módulos de Odoo, cambios pedidos (quién y cómo acabaron) e historial del servicio.
- «Ver registro»: abre la ejecución que construyó o desplegó la versión.

### Odoo

Una versión de Odoo es una imagen con todos sus módulos, y cada módulo lleva su número y su etiqueta. Al abrir el paso
«Etiqueta» se ve a cuáles les falta. A desarrollo va sola, con cada cambio que entra en `main` de un módulo.

- «Publicar»: etiqueta los módulos que faltan y sube la imagen que corre en desarrollo, entera. El servidor la ensaya antes en
  una copia; después para Odoo unos minutos, copia la base de datos y lo actualiza. Si algo falla, lo deja como estaba.
- «Volver a…»: restaura la copia que se hizo al quitar esa versión. **Se pierde lo que se haya escrito en Odoo desde entonces.**

Los dos funcionan solo en el panel de producción. En el de desarrollo, el botón enseña los comandos para hacerlo a mano.

### Antes de volver atrás

Al volver atrás, lo que la versión actual cambió en la base de datos no se deshace. Y el próximo cambio que entre en `main`
vuelve a poner en desarrollo la última versión.

En cada entorno hay un solo cambio a la vez. Si el servidor no lo recoge en dos minutos se da por fallido y no se hace: no se
ejecuta más tarde por sorpresa.

## Permisos

| Permiso | Deja |
|---|---|
| `deployments.index` | Ver los despliegues y los comandos |
| `deployments.promote` | Pedir una versión más nueva que la que corre |
| `deployments.rollback` | Pedir la vuelta a una anterior |

Si no se puede saber cuál de las dos es más nueva, hacen falta los dos. Los tres los tiene el rol de administración. Anula un cambio quien podría haberlo pedido.
