# Despliegues

## Título de la vista

Qué versión hay de cada servicio y cómo está en desarrollo y en producción.

## Descripción funcional

Muestra cada servicio de la plataforma (las aplicaciones Maya, Odoo, Keycloak, n8n y user-worker) con los pasos de su
última versión, en orden: etiqueta, imagen, registry, desarrollo y producción. Es de solo lectura: desde aquí no se
despliega nada.

La información la envía cada minuto un agente desde el servidor de cada entorno. La pantalla se actualiza sola.

## Objetivo para el usuario

Saber de un vistazo hasta dónde ha llegado una versión y, si algo ha fallado, en qué paso y por qué.

## Elementos visibles

- Aviso general: todo en orden, qué falla, qué está en marcha o qué servidor ha dejado de informar.
- Un bloque por servicio con sus cinco pasos. Cada paso está bien (✓), en marcha (…), ha fallado (✕) o no tiene datos (–).
- Bajo cada paso, su versión y, si lo hay, el enlace a su registro.
- «Producción tiene otra versión», cuando no es la de desarrollo.
- «Errores graves desde el despliegue»: los registros críticos y altos que ha enviado esa aplicación desde entonces.

| Aviso bajo un paso | Significa |
|---|---|
| Sin etiqueta | La versión se construyó desde `main`, sin etiqueta |
| Falta desplegar la última | Hay una versión más nueva que la que corre en desarrollo |
| Distinta de desarrollo | Producción corre otra versión |
| No es la versión apuntada | Lo que corre no coincide con la versión registrada para ese entorno |
| El servidor no informa | Han pasado más de 5 minutos sin noticias: lo que se ve es lo último que se supo |

## Acciones disponibles

- «Ver detalles»: por entorno, la causa del fallo, desde cuándo corre la versión, quién la lanzó, réplicas, componentes y
  módulos de Odoo; y el historial del servicio (versiones desplegadas, fallos y recuperaciones).
- «Ver registro»: abre la ejecución que construyó o desplegó la versión.

## Permiso

`deployments.index`. Lo tiene el rol de administración.
