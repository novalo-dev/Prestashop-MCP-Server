---
title: Guía de uso
subtitle: Conecte Claude, ChatGPT y otros asistentes de IA a su tienda PrestaShop.
---

## Requisitos <a id="requirements"></a>

| | |
|---|---|
| PrestaShop | 8.0 a 9.x |
| PHP | 8.1 o posterior, con cURL |
| Dirección | HTTPS, accesible desde Internet |
| URL amigables | Activadas: **Parámetros de la tienda > Tráfico & SEO > URL amigable** |
| Ubicación | Raíz de un dominio o subdominio, no una subcarpeta |
| Multitienda | Compatible |

## Instalación <a id="installation"></a>

![Subir el módulo](images/es/01-upload.png)

### Paso 1 - Subir el módulo

**Módulos > Gestor de módulo > Subir un módulo** ①, luego suelte `OSo-MCP-Server-X.Y.Z.zip` ②.

### Paso 2 - Abrir los ajustes

**Configurar**. Los ajustes están en **Parámetros de la tienda > Servidor MCP**, que se abre con una tarjeta por página: haga clic en una tarjeta ① para abrir su página. Arriba de cada página, **Menú** vuelve a las tarjetas y los iconos llevan directamente a otra página. El mismo botón **Menú** está abajo.

![Parámetros de la tienda > Servidor MCP](images/es/19-cards.png)

Para actualizar más adelante, suba el nuevo zip del mismo modo. Los ajustes se conservan.

## Configuración <a id="configuration"></a>

![Parámetros de la tienda > Servidor MCP > Configuración](images/es/02-config.png)

### Paso 1 - Activar el servidor

**Parámetros de la tienda > Servidor MCP > Configuración > Activar el servidor MCP** ①: **Sí**.

Desactivarlo corta de una vez todos los asistentes conectados.

### Paso 2 - Copiar la dirección

**Parámetros de la tienda > Servidor MCP > Configuración > Dirección que debe dar a su asistente > Copiar** ②.

### Paso 3 - Lanzar el diagnóstico <a id="diagnostic"></a>

**Parámetros de la tienda > Servidor MCP > Configuración > Ejecutar el diagnóstico** ③.

- marca de verificación: todo va bien
- aviso: los asistentes siguen funcionando, lea el mensaje
- cruz: ningún asistente puede conectarse, el mensaje dice cómo corregirlo

![La línea Página de inicio de sesión mientras la página de consentimiento está cerrada](images/es/03-diag-off.png)

La línea **Página de inicio de sesión** ① muestra un aviso mientras la página de consentimiento está cerrada. Es el ajuste de origen. **Ir al ajuste** ② la abre.

### Opcional - Dejar que los agentes encuentren el servidor <a id="announce"></a>

**Parámetros de la tienda > Servidor MCP > Configuración > Anunciar el servidor a los agentes**: **No** por defecto.

| Ajustado en | Qué ocurre |
|---|---|
| **No** | Nada le dice a un desconocido que su tienda tiene un servidor MCP |
| **Sí** | Su dominio publica una MCP Server Card y un catálogo de IA, y cada página de su tienda remite a ellos y a su llms.txt |

- Cualquiera puede leer estos documentos. Nombran este módulo, su versión y la dirección del servidor.
- Conectarse sigue pidiendo un empleado y su aprobación.
- Hacen falta las URL amigables y una tienda en la raíz de su dominio, lo que el diagnóstico comprueba.

### Varias tiendas <a id="several-shops"></a>

Con la multitienda de PrestaShop activada, elija arriba del back office lo que está ajustando: todas las tiendas, un grupo o una tienda. En un grupo o una tienda, cada ajuste tiene una casilla **Valor propio en este nivel**.

| Casilla | Lo que usa la tienda o el grupo |
|---|---|
| Marcada | El valor que usted le da en esta página |
| Vacía | El valor del nivel superior: su grupo, luego todas las tiendas |

Cada casilla vale para su ajuste: los demás siguen el nivel superior. Vacíe una casilla y **Guardar** para devolver un ajuste.

## Quién puede conectarse <a id="access"></a>

![Parámetros de la tienda > Servidor MCP > Asistentes conectados > Ajustes](images/es/04-access.png)

| Ajuste | Ruta | Qué hacer |
|---|---|---|
| Empleados autorizados ① | **Asistentes conectados > Ajustes > Empleados autorizados a conectar un asistente** | Deje **Cualquier empleado**, o elija un perfil. Las conexiones de los empleados excluidos terminan |
| Página de consentimiento ② | **Asistentes conectados > Ajustes > Página de consentimiento** | **Sí** solo mientras conecta un asistente, luego **No** |
| Direcciones de retorno ③ | **Asistentes conectados > Ajustes > Permitir solo estas direcciones de retorno** | Añada aquí un n8n autoalojado, luego **Intro**. Un host retirado termina las conexiones que lo usan |
| Guardar ④ | **Asistentes conectados > Ajustes > Guardar** | |

Deje los demás ajustes como están.

## Herramientas y prompts <a id="tools"></a>

La página muestra una tarjeta por cada módulo que publica herramientas, y luego por cada uno que publica prompts. **Gestionar las herramientas** (o **Gestionar los prompts**) en una tarjeta abre la lista de ese módulo en una ventana, con su búsqueda y su propio botón **Guardar**.

![Parámetros de la tienda > Servidor MCP > Herramientas y prompts](images/es/05-tools.png)

| Elemento | Ruta | Qué hace |
|---|---|---|
| Grupo ① | **Herramientas y prompts > Herramientas disponibles > Gestionar las herramientas > Pedidos - lectura** | Los grupos se abren plegados: haga clic en un nombre en negrita para ver sus herramientas. Los interruptores del grupo retienen todas las herramientas que contiene |
| Asistentes conectados ② | **Herramientas y prompts > Herramientas disponibles > Gestionar las herramientas > Asistentes conectados** | Activado o no para Claude, ChatGPT... |
| Asistente integrado ③ | **Herramientas y prompts > Herramientas disponibles > Gestionar las herramientas > Asistente integrado** | Activado o no para el chat del back office |

Cada tarjeta muestra el logotipo del módulo, su nombre y cuántas herramientas o prompts publica.

| En una tarjeta | Qué hace |
|---|---|
| **Gestionar las herramientas** / **Gestionar los prompts** | Abre las herramientas (o los prompts) de ese módulo en una ventana: búsquelas, actívelas, luego **Guardar** en la ventana |
| El interruptor | Solo para otro módulo: retiene de una vez todas sus herramientas (o sus prompts), para los asistentes conectados y el asistente integrado. Reactivado, cada una vuelve a seguir sus propios interruptores. Luego **Guardar** |

Las herramientas de otros módulos llevan el nombre del módulo delante del suyo. Las que no piden ningún permiso propio están en **Herramientas de los módulos - lectura** y **Herramientas de los módulos - cambios**, activadas y desactivadas como cualquier grupo.

Las herramientas y los prompts de otro módulo solo se ofrecen una vez que usted lo ha buscado: haga clic en **Buscar módulos compatibles** en **Herramientas y prompts > Ajustes**. Ese botón encuentra los módulos que usan los hooks de O'So MCP Server y los que declaran sus herramientas para el servidor MCP de PrestaShop, con atributos PHP. La línea junto al botón nombra los módulos encontrados y la fecha de la búsqueda. Busque de nuevo después de instalar o actualizar un módulo así: **Configuración > Ejecutar el diagnóstico** nombra cualquier módulo que espera una búsqueda, con un enlace al botón. Un módulo que no funciona en su versión de PrestaShop queda fuera, y la línea junto al botón lo nombra.

### Modo compacto <a id="compact"></a>

![Herramientas y prompts > Ajustes > Lista compacta de herramientas](images/es/06-compact.png)

| Elemento | Ruta | Qué hace |
|---|---|---|
| Lista compacta de herramientas | **Herramientas y prompts > Ajustes > Lista compacta de herramientas** | **Sí**: los asistentes conectados reciben siete herramientas y buscan las demás cuando las necesitan. **No**: reciben la lista entera |

Una de las siete cambia varias cosas a la vez: treinta precios por cambiar son una sola pregunta de su asistente, no treinta. Cada elemento sigue siendo un cambio aparte en el [historial](#history).

Después de un cambio, actualice las herramientas de la conexión en los ajustes de ChatGPT. El asistente integrado no se ve afectado.

## Archivos <a id="files"></a>

| Sentido | Qué ocurre |
|---|---|
| Hacia la tienda | El asistente envía el archivo él mismo: una foto adjunta en ChatGPT, un archivo que ha creado, o una dirección web. Cuando no puede, le da una página de su back office donde soltar el archivo |
| Desde la tienda | Una factura, una foto de producto o un archivo llega adjunto a la respuesta del asistente: lo lee o se lo muestra. Ningún enlace que pulsar |

> [!TIP]
> A un asistente que ejecuta código se le puede impedir llegar a su tienda. Autorice el dominio de su tienda en sus ajustes de red o de dominios permitidos: entonces envía los archivos sin pedírselo.

## Registro de seguridad <a id="log"></a>

| Ajuste | Ruta | Qué hace |
|---|---|---|
| Llevar un registro de seguridad | **Registro de seguridad > Ajustes > Mantener un registro de seguridad** | Conexiones, aprobaciones y rechazos, guardados treinta días. **Sí** por defecto |
| Escribir también en los registros de PrestaShop | **Registro de seguridad > Ajustes > Escribir también en los registros de PrestaShop** | Cada evento también en **Parámetros Avanzados > Registros**, sin su detalle ni dirección IP. **No** por defecto: PrestaShop nunca vacía esos registros |
| Guardar el historial de cambios | **Registro de seguridad > Ajustes > Mantener el historial de cambios** | Lo que cada herramienta cambia se guarda treinta días con los valores reemplazados, para poder deshacerlo. **Sí** por defecto. **No**: no se guarda nada, nada puede deshacerse |

> [!WARNING]
> **Vaciar el registro** vacía también el historial de cambios, tras una confirmación: nada de lo que un asistente cambió antes puede deshacerse después.

### Historial de cambios <a id="history"></a>

Cada cambio que hace un asistente es una línea del registro, con un ojo al final.

![Parámetros de la tienda > Servidor MCP > Registro de seguridad](images/es/20-log.png)

1. Haga clic en el **ojo** de una línea.
2. Lea lo que cambió: el objeto, el campo, su valor **Antes** y **Después**.
3. Haga clic en **Deshacer** para deshacer la llamada, con todos los cambios que hizo.

![La ventana de una llamada](images/es/21-call.png)

| Columna | Qué dice |
|---|---|
| Objeto | Lo que se cambió: un producto, un proveedor, un ajuste |
| Acción | **Añadido**, **Modificado** o **Eliminado** |
| Campo, Antes, Después | El valor reemplazado y el nuevo |
| Estado | **Aplicado**, **Deshecho** con su fecha, o por qué no puede deshacerse |

| Botón | Qué hace |
|---|---|
| Deshacer | Deshace la llamada: todos los cambios que hizo, de una vez |
| Repetir | Se muestra una vez deshecha la llamada: vuelve a poner sus cambios |

Todo lo que una herramienta cambia puede deshacerse: un ajuste, un pedido con sus líneas y su stock, una categoría eliminada, un logotipo o una imagen, los archivos de un módulo reemplazados por una nueva versión.

Algunas líneas dicen **Se queda**: un correo que salió, una línea del registro. Deshacer la llamada revierte todo lo demás y las deja.

![Una llamada que envió un correo: el mensaje se deshace, el correo se queda](images/es/22-call-stays.png)

Un archivo se muestra por su ruta y su tamaño: un logotipo, una imagen, `robots.txt`.

Lo que deja un deshacer, y qué hacer entonces:

| Lo que queda | Qué hacer |
|---|---|
| Un valor cambiado de nuevo desde entonces: se conserva el valor más reciente | Deshaga primero el cambio posterior, o escriba el valor usted mismo |
| Un correo enviado: la línea dice **Se queda** | Envíe una corrección al cliente |
| Un cliente eliminado: las contraseñas nunca se guardan | Desactive una cuenta en lugar de eliminarla: eso se deshace. Un cliente eliminado se registra de nuevo |
| Un empleado o una clave de webservice eliminados | Créelos de nuevo, con una nueva contraseña o clave |
| Un archivo de más de 64 MB, o una llamada que toca más de 256 MB o 5.000 archivos: la línea da el tamaño | Repóngalo desde la copia de seguridad de su tienda |
| Lo que una llamada cambió más allá de sus 1.000 primeros cambios: una última línea dice que no se guardó | **Deshacer** deshace los 1.000 guardados. Reponga el resto a mano o desde la copia de seguridad de su tienda |
| Un cambio escrito en masa: la línea muestra la instrucción, no los valores | Escriba los valores usted mismo, o repóngalos desde la copia de seguridad de su tienda |
| Un pago hecho en el proveedor de pagos | Reembólselo allí |

> [!NOTE]
> Las contraseñas y las claves nunca se guardan en el historial. Cuando se elimina un cliente, lo que el historial guardaba de él también se va.

También puede preguntar a su asistente: *«¿Qué has cambiado hoy?»*, *«Deshaz el último cambio de precio.»*

## Derechos de los empleados <a id="rights"></a>

Un asistente recibe los derechos del empleado que lo conectó. Nada más.

![Equipo > Permisos](images/es/access-permissions.png)

**Equipo > Permisos** > el perfil ① > marque lo que puede hacer ②.

## Conectar un asistente <a id="connect"></a>

> [!NOTE]
> Primero: **Parámetros de la tienda > Servidor MCP > Asistentes conectados > Ajustes > Página de consentimiento > Sí > Guardar**. Mientras está cerrada, el asistente recibe una «página no encontrada».

### Paso 1 - Añadir la dirección a su asistente

Pegue la dirección de **Configuración > Dirección que debe dar a su asistente**. Dónde pegarla, en la documentación de cada asistente:

| Asistente | Tipo | Documentación |
|---|---|---|
| Claude (web, escritorio, móvil) | Chat | [Custom connectors](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp) |
| ChatGPT | Chat | [Developer mode and MCP apps](https://help.openai.com/en/articles/12584461) |
| Mistral | Chat | [Configuring a custom connector](https://help.mistral.ai/en/articles/393572-configuring-a-custom-connector) |
| Dust | Chat de equipo | [Adding an MCP server](https://docs.dust.tt/docs/remote-mcp-server) |
| Claude Code | Línea de comandos | [Connect Claude Code to tools via MCP](https://code.claude.com/docs/en/mcp) |
| Codex (OpenAI) | Línea de comandos | [Model Context Protocol](https://developers.openai.com/codex/mcp) |
| Gemini CLI (Google) | Línea de comandos | [MCP servers with Gemini CLI](https://geminicli.com/docs/tools/mcp-server/) |
| GitHub Copilot CLI | Línea de comandos | [Adding MCP servers](https://docs.github.com/en/copilot/how-tos/copilot-cli/customize-copilot/add-mcp-servers) |
| Cursor | Editor de código | [Model Context Protocol](https://cursor.com/docs/context/mcp) |
| VS Code (GitHub Copilot) | Editor de código | [Add MCP servers in VS Code](https://code.visualstudio.com/docs/copilot/customization/mcp-servers) |
| Windsurf (Devin Desktop) | Editor de código | [MCP servers](https://docs.devin.ai/desktop/devin-local/customizations#mcp-servers) |
| Zed | Editor de código | [Model Context Protocol](https://zed.dev/docs/ai/mcp) |
| n8n Cloud | Automatización | [MCP Client node](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-langchain.mcpclient/) |
| n8n autoalojado | Automatización | [MCP Client node](https://docs.n8n.io/integrations/builtin/core-nodes/n8n-nodes-langchain.mcpclient/) |
| Make | Automatización | [MCP Client](https://apps.make.com/c5ZhYquO55e90hoCJ0rzt) |

### Paso 2 - Iniciar sesión

![La página de inicio de sesión](images/es/08-signin.png)

Compruebe primero **Las respuestas se enviarán a**: debe ser su asistente (`claude.ai`, `chatgpt.com`...).

Correo electrónico ①, contraseña ②, **No soy un robot** ③, **Iniciar sesión** ④.

> [!TIP]
> 5 fallos desde una misma dirección, o 10 en una misma cuenta: bloqueo de 15 minutos.

### Paso 3 - Escribir el código

![El correo](images/es/10-mail-code.png)

![La página del código](images/es/09-code.png)

El código del correo ①, **Validar** ②. Sin correo: mire el correo no deseado, luego **Enviar un código nuevo** ③ (tras 30 s, luego 45 s, 3 códigos como máximo).

> [!NOTE]
> En una tienda de prueba, **Asistentes conectados > Ajustes > Código por correo electrónico en la página de consentimiento > No** salta este paso: no se pide ningún código. Déjelo en **Sí** en una tienda abierta a los clientes: desactivado, una contraseña robada basta para conectar un asistente.

### Paso 4 - Autorizar

![La página de consentimiento](images/es/11-consent.png)

Compruebe la dirección ①, lea los permisos ②, **Permitir la conexión** ③.

Un correo confirma la conexión:

![El correo enviado en cada conexión](images/es/12-mail-new.png)

### Paso 5 - Volver a cerrar la página

**Parámetros de la tienda > Servidor MCP > Asistentes conectados > Ajustes > Página de consentimiento > No > Guardar**. El asistente sigue funcionando.

## Proveedores de IA <a id="providers"></a>

Las empresas cuya IA usted usa, o la IA de su propio ordenador. Cada una se añade una sola vez: el asistente integrado, el chatbot y la memoria eligen después entre ellas, cada uno en su página, sin depender unos de otros.

![Parámetros de la tienda > Servidor MCP > Proveedores de IA](images/es/28-providers.png)

| Elemento | Ruta | Qué hacer |
|---|---|---|
| Añadir un proveedor ① | **Proveedores de IA > Añadir un proveedor de IA** | Elija la empresa, pegue su clave de API, **Guardar**: la clave se prueba al momento |
| Usar su ordenador ② | **Proveedores de IA > Utilizar la IA de su ordenador** | Siga los pasos en pantalla, con O'So AI Relay |
| Nombre | **Proveedores de IA > Editar > Nombre** | Opcional. Útil con dos claves de la misma empresa |
| Probar | La flecha junto a **Editar > Probar la clave** | Pregunta de nuevo al proveedor, y lee sus modelos |
| Quitar | La flecha junto a **Editar > Quitar** | Rechazado mientras algo lo usa: elija otro allí primero |

Lo que dice la columna **Clave**:

| Marca | Qué significa |
|---|---|
| **Funciona** | El proveedor aceptó la clave la última vez que se le preguntó |
| **Clave rechazada** | No la aceptó: nada responde con este proveedor hasta que escriba otra clave |
| **Aún sin probar** | Nunca respondió: pruébela de nuevo |
| **En línea** / **Desconectado** | Su ordenador: si O'So AI Relay funciona allí o no |

Dónde obtener una clave de API:

| Proveedor | Clave de API |
|---|---|
| Claude (Anthropic) | [console.anthropic.com/settings/keys](https://console.anthropic.com/settings/keys) |
| ChatGPT (OpenAI) | [platform.openai.com/api-keys](https://platform.openai.com/api-keys) |
| Gemini (Google) | [aistudio.google.com/apikey](https://aistudio.google.com/apikey) |
| Mistral | [console.mistral.ai/api-keys](https://console.mistral.ai/api-keys) |
| DeepSeek | [platform.deepseek.com/api_keys](https://platform.deepseek.com/api_keys) |
| Grok (xAI) | [console.x.ai](https://console.x.ai) |
| Cohere | [dashboard.cohere.com/api-keys](https://dashboard.cohere.com/api-keys) |
| Ollama, LM Studio (en su ordenador) | Sin clave: **Utilizar la IA de su ordenador**, con [O'So AI Relay](https://github.com/novalo-dev/Somcp-Relay) |

## Asistente integrado <a id="builtin"></a>

Un chat arriba a la derecha de cada página del back office.

![El asistente integrado](images/es/chat.png)

**Asistente** ①, elija la tienda ②, escriba su pregunta y envíe ③.

Un prompt, elegido entre las sugerencias o con el **+** del campo, lanza un trabajo habitual. Cuando necesita detalles, como un periodo, sus campos se abren encima de su mensaje: rellénelos y envíe. Los marcados como opcionales pueden quedar vacíos.

Una línea bajo un mensaje dice cuándo algo salió mal:

| Línea | Qué hacer |
|---|---|
| **No enviado.** | **Reintentar** envía de nuevo el mensaje y sus archivos, **Editar** los devuelve al campo |
| **Sin respuesta.** | **Reintentar** pide de nuevo la respuesta. Su mensaje no se envía dos veces |

Puede hablar en lugar de escribir: haga clic en el micrófono junto al botón de enviar, hable, haga clic de nuevo para parar. Lo que dice se escribe en el campo, y lo envía usted mismo. El micrófono aparece donde su navegador lo permite (Chrome, Edge, Safari, no Firefox); el módulo no graba nada.

Un superadministrador puede pedir al asistente que lea los ajustes del módulo, incluidos los de la página **Chatbot**, y que los cambie, cada cambio tras su aprobación.

![Parámetros de la tienda > Servidor MCP > Asistente integrado](images/es/16-builtin.png)

| Elemento | Ruta | Qué hacer |
|---|---|---|
| Añadir un asistente ① | **Asistente integrado > Sus asistentes > Añadir un asistente** | Elija uno de sus [proveedores de IA](#providers) y su modelo |
| Empleados autorizados ② | **Asistente integrado > Ajustes > Empleados autorizados a usar el asistente integrado** | Déjelo, o elija un perfil |
| Límite mensual ③ | **Asistente integrado > Ajustes > Límite mensual, todos los asistentes** | Tokens al mes, 0 = sin límite |

### Tareas programadas <a id="tasks"></a>

El asistente integrado lanza sus tareas programadas cuando el alojamiento de su tienda llama a una dirección. Una sola dirección para la tienda, sea cual sea el número de tareas. Con varias tiendas, cada una tiene la suya: elija la tienda arriba del back office antes de copiarla.

| Elemento | Ruta | Qué hacer |
|---|---|---|
| Dirección a llamar | **Asistente integrado > Tareas programadas > Dirección que llamar** | **Copiar**, désela a su alojamiento o a un servicio de cron |
| Línea para un crontab | **Asistente integrado > Tareas programadas > Línea para un crontab** | **Copiar**, péguela en el crontab de su servidor |
| Llamar cada | **Asistente integrado > Tareas programadas > Llamar cada** | 5, 10, 15, 30 o 60 minutos, como esté ajustado en su alojamiento, luego **Guardar** |
| Última llamada | **Asistente integrado > Tareas programadas > Última llamada** | Compruebe que el alojamiento llama: **Nunca** hasta que lo haga |
| Nueva dirección | **Asistente integrado > Tareas programadas > Regenerar la dirección** | La dirección antigua se detiene al momento: dé la nueva a su alojamiento |

Cada tarea se ejecuta en una conversación del empleado al que pertenece, solo con sus derechos. Una tarea que pregunta antes de un cambio espera su aprobación en esa conversación; una tarea que actúa sola hace el cambio.

> [!NOTE]
> Una tarea está activa y el alojamiento no ha llamado desde hace más de tres veces su ritmo: el bloque y el diagnóstico le avisan. Compruebe la línea del crontab, o el servicio de cron, en su alojamiento.

En el chat, pida la lista de sus tareas programadas: usted ve las suyas, un superadministrador ve todas las tareas de la tienda. Pida al asistente que cree, cambie, pause, reanude o elimine una tarea: cada cambio espera su aprobación en una tarjeta, con **Manual** o **Auto** a elegir. Una tarea nueva es **Manual** salvo que elija **Auto** en su tarjeta. La hora es la suya, tal como la lee su ordenador: una tarea ajustada en otro huso lo nombra junto a su hora, por ejemplo **(Asia/Tokyo)**.

**Tareas programadas**, bajo **Nueva conversación** en el menú del chat, abre la lista de sus tareas sin abrir una conversación:

| Elemento | Qué hacer |
|---|---|
| **Pausar** / **Reanudar** | Detiene una tarea, o la reanuda en su próxima hora |
| **Editar** | Abre una nueva conversación con la petición empezada: complétela y envíe |
| **Eliminar** | Confirme, y la tarea desaparece |
| **Nueva tarea** | Junto al título de la lista: una nueva conversación con la petición empezada |

## Chatbot <a id="chatbot"></a>

Un chat en su tienda que responde a sus clientes. Tiene su propio proveedor, su propio modelo y sus propios límites: el asistente integrado de sus empleados no le cambia nada.

![El chat en la tienda](images/es/25-chatbot-shop.png)

### Paso 1 - Activarlo

![Parámetros de la tienda > Servidor MCP > Chatbot](images/es/23-chatbot.png)

| Elemento | Ruta | Qué hacer |
|---|---|---|
| Activarlo ① | **Chatbot > Chatbot en la tienda** | **Sí**, luego **Guardar** |
| Proveedor y modelo ② | **Chatbot > Proveedor y modelo** | Elija uno de sus [proveedores de IA](#providers), luego su modelo. **Automático** toma uno de la gama media. Sin proveedor, o cuando rechazó su clave, el chat no está en su tienda y la página dice por qué |
| Instrucciones | **Chatbot > Instrucciones > Editar** | Un bloque por tema, ver más abajo |

#### Sus instrucciones <a id="chatbot-instructions"></a>

![Parámetros de la tienda > Servidor MCP > Chatbot > Instrucciones > Editar](images/es/26-chatbot-instructions.png)

| Bloque | Qué escribir |
|---|---|
| **Identidad** | Quién es: su papel, su oficio, si habla de sí en masculino o en femenino. Nunca se hace pasar por una persona |
| **Tono** | Cómo habla |
| **Lo que debe saber** | Lo que sus páginas y sus productos no dicen |
| **Lo que no debe hacer** | Lo que deja a su equipo o no dice nunca |
| **Palabras que evitar** ① | Palabras o expresiones, una por línea o entre comas. Escriba cada forma: *lo siento, me disculpo* |

El módulo busca las palabras a evitar en cada respuesta, antes de que su cliente la vea:

| Ajuste | Qué hace |
|---|---|
| **Reescribir la respuesta** | **Sí** por defecto: una respuesta que contiene una de esas palabras se escribe de nuevo sin ella. **No**: se muestra tal cual |
| **Reescrita por** ② | El proveedor y el modelo que la escriben de nuevo. **El proveedor del chatbot** hasta que usted elija. Un modelo pequeño basta y cuesta menos |

Una respuesta se escribe de nuevo una vez como máximo. Cuando la nueva es mucho más larga, o cambia un precio o un enlace, se conserva la primera. Si una palabra de la lista sigue ahí, el módulo quita su frase, o la palabra sola junto a un precio o un enlace: su cliente nunca la lee. *désolé* vale también para *désolée*, *désolés* y *désolées*.

### Paso 2 - Elegir lo que puede hacer

| Elemento, en **Chatbot > Lo que puede hacer** ③ | En **Sí** |
|---|---|
| **Páginas de la tienda y datos de contacto** | Responde a partir de sus propias páginas, sus datos de contacto, los horarios de sus tiendas y sus transportistas, con sus plazos y precios. Una tienda se muestra como una tarjeta con un botón para llamarla |
| **Buscar en el catálogo y mostrar productos** | Encuentra sus productos y los muestra en tarjetas, con los botones que usted elige más abajo. Conoce sus combinaciones, sus packs, sus descuentos y los códigos de descuento que muestra en el carrito |
| **Leer el carrito y modificarlo cuando el cliente lo pida** | Dice lo que contiene el carrito, añade, cambia o quita un producto. No puede pagar ni pedir |
| **Leer los pedidos de un cliente conectado** | Un cliente identificado pregunta dónde está su pedido. Desactivado hasta que usted lo active: lo que lee se envía al proveedor que usted eligió |

El chatbot conoce la página desde la que escribe su cliente. En la página de un producto, puede preguntar *¿este está en stock?* sin nombrarlo. Un producto o un pedido que no puede ver nunca se le nombra.

**Chatbot > Botones de una ficha de producto**: marque los botones que quiera, póngalos en su orden con las flechas, luego **Guardar**. Hasta que elija, una tarjeta tiene **Pedir** y **Añadir al carrito**.

| Botón | Qué hace |
|---|---|
| **Pedir** | Pone el producto en el carrito y va al pedido |
| **Añadir al carrito** | Pone el producto en el carrito, el cliente se queda en la página |
| **Ver el producto** | Abre la página del producto |
| **Hacer una pregunta** | Pregunta al chatbot por este producto |
| **Avisarme cuando vuelva** | Abre la página de un producto agotado, donde el cliente deja su correo. Necesita el módulo **Alertas por correo electrónico** |

Ninguno marcado: una tarjeta solo abre el producto. Un botón que no haría nada para un producto queda fuera de su tarjeta. Otro módulo puede dar a un producto su propio botón, sus textos o su formulario, como **Pedir un presupuesto**.

**Chatbot > Elegir la combinación en la ficha**: en **Sí**, un producto en varias tallas, colores u otras combinaciones se elige en su tarjeta. Nada se elige por el cliente; una vez que ha elegido, el precio, la imagen y los botones son los de su combinación. En **No**, o con más de 20 combinaciones, la tarjeta abre la página del producto.

Un producto con campos de **Personalización** los pide en su tarjeta cuando el cliente lo pide: su texto, o su imagen. También puede decir el texto en la conversación. Con más de 6 campos, se rellena en su página.

![Un producto en el chat: la combinación elegida, luego un texto para imprimir](images/es/31-chatbot-card.png)

### Paso 3 - Darle su aspecto

![Parámetros de la tienda > Servidor MCP > Chatbot > Apariencia](images/es/24-chatbot-look.png)

**Chatbot > Apariencia** muestra tres modelos: **Aplicar** pone uno en su tienda, **Editar** abre sus ajustes con el chat al lado. Un chatbot nuevo empieza como **Pastilla**.

| Elemento | Ruta | Qué hacer |
|---|---|---|
| Aspecto de un modelo | **Chatbot > Apariencia > Editar** | Su color, su lado de la pantalla y las palabras de su botón |
| Lugar del botón | **Chatbot > Apariencia > Editar > Subir**, **Separar del borde** | Píxeles que añadir cuando otro botón de su tienda aún lo tapa |
| Nombre | **Chatbot > Apariencia > Nombre** | El nombre que sus clientes ven arriba de la burbuja |
| Línea bajo el nombre | **Chatbot > Apariencia > Línea bajo el nombre** | Las palabras bajo su nombre, en cada idioma: **Asistente automático** hasta que las cambie |
| Icono | **Chatbot > Apariencia > Icono** | Elija un dibujo o el logotipo del asistente que responde, o **Examinar** para su propia imagen: JPEG, PNG, GIF o WebP, 512 KB como máximo. La suya va primero mientras la conserve |
| Línea de abajo | **Chatbot > Apariencia > Línea al pie del chat** | La frase bajo el campo donde escriben sus clientes. Debe seguir diciendo que las respuestas son automáticas |

El chat junto a los campos muestra al momento lo que usted escribe. Cada texto tiene la lista de sus idiomas al lado. Vaciado, vuelve a mostrar las palabras del módulo.

### Paso 4 - Recibir a sus clientes en cada página

![Parámetros de la tienda > Servidor MCP > Chatbot > Bienvenida y preguntas](images/es/29-chatbot-welcome.png)

Un cliente que abre el chat en un producto no tiene las mismas preguntas que uno que mira su carrito. Cada página tiene su título, su frase y hasta cuatro preguntas, ya escritos en los idiomas del módulo.

1. **Chatbot > Bienvenida y preguntas > Página de la tienda** ①: elija una página.
2. Cambie sus textos. Haga clic en un botón de **Palabras que cambian solas** ② para escribir un nombre que sigue la página.
3. Mire el chat a la derecha, luego **Guardar**.

| Página de la tienda | Dónde se muestra |
|---|---|
| **Todas las páginas** | Toda página sin textos propios, y allí donde un campo de otra página está vacío |
| **Página de inicio**, **Categoría**, **Página de producto**, **Resultados de búsqueda** | Mientras el cliente busca un producto |
| **Marca**, **Proveedor**, **Ofertas**, **Novedades**, **Más vendidos** | Las demás listas de productos |
| **Carrito**, **Pedido confirmado**, **Cuenta de cliente** | En torno a su pedido. La cuenta es su página de inicio, los pedidos, las facturas de abono, los cupones y el seguimiento de un pedido sin cuenta |
| **Página de contenido**, **Página de contacto**, **Tiendas**, **Página no encontrada** | Las demás páginas |

| Palabra | Qué ocupa su lugar | En |
|---|---|---|
| `{shop}` | El nombre de su tienda | Todas las páginas |
| `{product}` | El nombre del producto | Página de producto |
| `{category}` | El nombre de la categoría | Categoría, página de producto |
| `{brand}` | El nombre de la marca | Marca, página de producto |
| `{supplier}` | El nombre del proveedor | Proveedor |
| `{search}` | Las palabras buscadas, 64 caracteres como máximo | Resultados de búsqueda |
| `{page}` | El título de la página | Página de contenido |

Una pregunta que nombra lo que la página no tiene, como la marca de un producto sin marca, no se muestra allí.

| Elemento | Ruta | Qué hacer |
|---|---|---|
| Cliente identificado | **Chatbot > Bienvenida y preguntas > Título para un cliente conectado**, **Mensaje de cumpleaños** | Se muestran en cada página. `{firstname}` vale por su nombre |

> [!NOTE]
> ¿Había escrito su propia frase o sus preguntas antes de que las páginas tuvieran las suyas? Tras la actualización siguen en todas las páginas: rellene las páginas que quiera cambiar.

### Paso 5 - Ajustar quién lo tiene, los límites y los mensajes

| Elemento | Ruta | Qué hacer |
|---|---|---|
| Clientes | **Chatbot > Límites y equipo > Clientes > Editar** | Por grupo de clientes: el chat activado o no, **Varias solicitudes** activado o no, y un límite de tokens propio |
| Límites | **Chatbot > Límites y equipo > Límites** | Tokens por conversación, por cliente y para la tienda en 24 horas, y para la tienda al mes, 0 = sin límite. Hasta que los cambie: 50.000, 100.000, 500.000 y ninguno |
| Adónde van los mensajes | **Chatbot > Límites y equipo > Adónde van los mensajes** | El contacto del Servicio al Cliente. Un visitante da primero una dirección de correo: cuando su dominio no existe, el chatbot le pide que la compruebe |
| Cuando su equipo responde | **Chatbot > Límites y equipo > El chatbot vuelve a responder después de** | Una vez que su equipo ha respondido, el chatbot calla y cada mensaje va a su equipo, durante ese tiempo |
| Política de privacidad | **Chatbot > Límites y equipo > Política de privacidad** | La página a la que enlaza la burbuja, o **Ningún enlace** |

Un cliente puede hablar en lugar de escribir: el micrófono junto al botón de enviar escribe lo que dice, hasta que hace clic de nuevo o no dice nada durante un minuto, y lo envía él mismo. El micrófono aparece donde su navegador lo permite (Chrome, Edge, Safari, no Firefox); el módulo no graba nada.

El chat nunca se muestra durante el pedido, ni donde un cliente inicia sesión o rellena sus datos, sus direcciones o una devolución. Sus tokens cuentan en sus propios límites, nunca en el límite de la página **Asistente integrado**. Alcanzado un límite, le dice a su cliente que hoy no puede responder más y enlaza su página de contacto.

### Leer las conversaciones

**Chatbot > Conversaciones** lista las 100 más recientes, con sus tokens. El ojo de una línea abre una, **Ver el hilo** abre su hilo en el Servicio al Cliente: el mensaje allí es un resumen, y **Ver la conversación con el chatbot** muestra todo como lo vio el cliente.

![Una conversación, con una respuesta escrita de nuevo](images/es/27-chatbot-conversation.png)

Una respuesta escrita de nuevo muestra las dos: lo que su cliente leyó, y la primera respuesta. Él nunca ve esta.

Una petición sobre un pedido de un cliente identificado se archiva en ese pedido: la encuentra también en los mensajes del pedido.

| Quién escribe | Qué vuelve a encontrar |
|---|---|
| Un cliente identificado | Su conversación, en cualquier dispositivo |
| Un visitante | Su conversación, hasta que cierra su navegador. Cuando inicia sesión, le sigue a su cuenta. Lo que su equipo responde le llega a la dirección de correo que dio |

#### Una petición o varias <a id="chatbot-requests"></a>

![Parámetros de la tienda > Servidor MCP > Chatbot > Límites y equipo](images/es/30-chatbot-customers.png)

**Chatbot > Límites y equipo > Clientes > Editar > Varias solicitudes** lo decide para cada grupo de clientes ①:

| En | Lo que tiene un cliente del grupo |
|---|---|
| **No**, hasta que lo cambie | Una conversación. Cuando alcanza **Tokens por conversación**, su mensaje siguiente abre la siguiente por sí solo |
| **Sí** | **Nueva solicitud** empieza otra junto a la que tiene, y **Mis solicitudes** las lista todas |

Un cliente que ya tiene varias conserva **Mis solicitudes** en **No**: sigue leyendo lo que su equipo respondió.

> [!NOTE]
> Una conversación del chatbot se guarda doce meses tras su último mensaje, luego se elimina: **Chatbot > Límites y equipo > Conservar las conversaciones** elige menos (1, 3 o 6 meses). Las conversaciones de un cliente se borran con su cuenta.

## El servidor MCP de PrestaShop <a id="official"></a>

Con el módulo servidor MCP de PrestaShop (`ps_mcp_server`) instalado, las herramientas y los prompts de O'So MCP Server se ofrecen allí también, bajo **O'So MCP Server**: siete herramientas, que buscan y lanzan todas las demás, y los prompts.

1. **Parámetros de la tienda > Servidor MCP > Asistentes conectados > Ajustes > Cuenta para el servidor MCP de PrestaShop**: elija la cuenta en cuyo nombre actúan las herramientas, luego **Guardar**. Hasta que la cambie, es la primera cuenta de la tienda.
2. En ese módulo, añada a las personas que pueden conectarse, en su página **Members & permissions**. No necesitan ser empleados.
3. Conecte el asistente a ese módulo, como explica su propia guía.

> [!WARNING]
> Todos los que ese módulo deja entrar actúan en nombre de la cuenta que usted eligió. Elija una que solo tenga los derechos que necesitan.

| Qué | Dónde | Nota |
|---|---|---|
| Qué cuenta | **Asistentes conectados > Ajustes > Cuenta para el servidor MCP de PrestaShop** | Las herramientas reciben sus derechos, como en **Derechos de los empleados**. **Ninguno**: todas las herramientas rechazadas allí |
| Todas las herramientas a la vez | La línea de O'So MCP Server en ese módulo | Activado o no |
| Una herramienta | **Herramientas y prompts > Herramientas disponibles > Asistentes conectados** | Desactivada aquí, rechazada allí también |
| Un prompt | **Herramientas y prompts > Prompts disponibles > Asistentes conectados** | Desactivado aquí, rechazado allí también |
| Solo lectura | El rol **Viewer** de ese módulo | Busca y lee, no cambia nada |
| Archivos | - | Se dan como una dirección válida 15 minutos, nunca adjuntos |

> [!NOTE]
> Instale los dos módulos en cualquier orden: ese módulo encuentra O'So MCP Server en ambos casos. Si O'So MCP Server falta en su página **Modules & features**, lance de nuevo el descubrimiento desde su página **Developer options**.

## Para un desarrollador <a id="developer"></a>

Otro módulo puede publicar sus propias herramientas y prompts a través de O'So MCP Server, y completar el chatbot de la tienda. Conserva su lógica: O'So MCP Server se ocupa del protocolo, de la conexión, de la página de consentimiento, de los derechos, del registro y de sus interruptores.

Hay dos maneras, y un módulo usa una sola: un módulo suscrito a los hooks de abajo se lee solo por sus hooks. En ambos casos, el módulo no nombra ninguna clase de O'So MCP Server. El contrato entero, con un ejemplo que funciona de cada manera, está en [Extending somcp from your own module](https://github.com/novalo-dev/Prestashop-MCP-Server/blob/main/docs/EXTENDING.md) (en inglés).

### Con atributos PHP <a id="attributes"></a>

Un módulo que responde a `isMcpCompliant()` y marca métodos públicos de su carpeta `src/` con `#[PsMcpTool]` o `#[PsMcpPrompt]` no tiene nada que añadir. Son los atributos del servidor MCP de PrestaShop: la misma declaración sirve a los dos servidores, a partir de PrestaShop 8.2.

    #[PsMcpTool(
        name: 'count_orders_by_status',
        title: 'Count orders by status',
        description: 'Count the orders of the shop that have a given status.',
        annotations: new PsMcpToolAnnotations(readOnlyHint: true),
        meta: [
            'mcp/permission' => ['view', 'AdminOrders'],
            'mcp/scopes' => ['orders.read' => 'Count the orders of this shop by status'],
            'mcp/domain' => 'Modules.Mymodule.Admin',
        ]
    )]
    public function countOrdersByStatus(int $statusId): string

La herramienta se publica con el nombre de la carpeta del módulo, un guion, y luego su propio nombre: `mymodule-count_orders_by_status`. Lo que el atributo no sabe decir va en su `meta`:

| Clave de `meta` | En | Qué dice |
|---|---|---|
| `mcp/permission` | Herramienta, prompt | El derecho del back office que pide la herramienta: `['edit', 'AdminOrders']`. Sin ella, un derecho sobre la página Módulos |
| `mcp/scopes` | Herramienta, prompt | Los permisos mostrados en la página de consentimiento, de nombre a etiqueta |
| `mcp/files` | Herramienta | `true` cuando la herramienta toma un archivo |
| `mcp/domain` | Herramienta, prompt | El dominio de traducción de sus textos, como `Modules.Mymodule.Admin` |
| `mcp/tools` | Prompt | Las herramientas que usa el prompt |
| `mcp/icon` | Prompt | Su icono |

`readOnlyHint: true` marca una herramienta que solo lee, `openWorldHint: true` una que llega a un servicio fuera de la tienda.

### Con hooks <a id="hooks"></a>

El módulo registra en la instalación los hooks que necesita, y cada método devuelve un simple array. Nada se llama cuando O'So MCP Server no está instalado, y el orden de instalación no importa.

| Hook | Qué devuelve el módulo |
|---|---|
| `actionSomcpRegisterTools` | Sus herramientas, y los permisos que piden: `['scopes' => [...], 'tools' => [...]]` |
| `actionSomcpRegisterPrompts` | Sus prompts: `['prompts' => [...]]` |
| `actionSomcpChatbotTools` | Herramientas para el chatbot de la tienda. Cualquier visitante puede hacer que las llame: dele solo lo que un visitante puede hacer en sus propias páginas |
| `actionSomcpChatbotCardButtons` | Los botones de un producto en el chat, para una reserva, una suscripción o un presupuesto |
| `actionSomcpChatbotCardBlocks` | Bloques en la tarjeta de un producto: un texto, una lista o un formulario, como datos, nunca como marcado |
| `actionSomcpChatbotCardSubmit` | Recibe el formulario de un bloque, una vez comprobados sus valores |

Los métodos de los dos primeros hooks deben declararse `: array` y devolver el array: un método que no devuelve nada no publica nada.

### Comprobar su módulo <a id="developer-check"></a>

1. Haga clic en **Buscar módulos compatibles** en **Herramientas y prompts > Ajustes**: su módulo aparece nombrado y tiene su tarjeta, y **Gestionar las herramientas** lista sus herramientas.
2. Lea el **Registro de seguridad**: ninguna línea `tool_declaration_refused`, `prompt_declaration_refused`, `tool_schema_refused` o `tool_result_refused` nombra su módulo.
3. Empiece una nueva conversación en su asistente: sus herramientas aparecen, y sus prompts están en su menú.

## Solución de problemas <a id="troubleshooting"></a>

| Problema | Solución |
|---|---|
| El asistente recibe «página no encontrada» | **Asistentes conectados > Ajustes > Página de consentimiento > Sí** |
| «Demasiados intentos» | Espere 15 minutos |
| Sin código por correo | Carpeta de correo no deseado, luego **Parámetros Avanzados > Dirección de correo electrónico**, luego **Registro de seguridad** (`code_mail_failed`). En una tienda de prueba: **Asistentes conectados > Ajustes > Código por correo electrónico en la página de consentimiento > No** |
| La conexión falla | **Configuración > Ejecutar el diagnóstico** |
| n8n autoalojado rechazado | **Asistentes conectados > Ajustes > Permitir solo estas direcciones de retorno**: añada su nombre de host |
| El asistente se detuvo tras 30 días sin uso | Conéctelo de nuevo |
| O'So MCP Server falta en el servidor MCP de PrestaShop | **Developer options** de ese módulo: lance de nuevo el descubrimiento |
| Servidor MCP de PrestaShop: «No back office account is chosen» | **Asistentes conectados > Ajustes > Cuenta para el servidor MCP de PrestaShop**: elija una cuenta activa |

![Tras demasiados intentos](images/es/18-blocked.png)

## Actualizaciones y asistencia <a id="support"></a>

![Parámetros de la tienda > Servidor MCP > Ayuda y actualizaciones](images/es/17-help.png)

| Elemento | Ruta | Qué hacer |
|---|---|---|
| Buscar nuevas versiones ① | **Ayuda y actualizaciones > Actualizaciones > Buscar nuevas versiones** | **Sí**: el módulo pregunta una vez al día a novalo.fr por la última versión y las listas que muestran sus páginas, como los colaboradores. **No**: no se pregunta nada |
| Buscar ahora ② | **Ayuda y actualizaciones > Actualizaciones > Comprobar ahora** | Cuando ha salido una versión: **Descargar el zip**, luego [Instalación](#installation) |

### ¿Necesita ayuda? <a id="help"></a>

Al final de **Ayuda y actualizaciones**, **¿Necesita ayuda?** reúne los caminos hacia una respuesta.

| Elemento | Qué hace |
|---|---|
| **Informar de un problema o una idea** | Abre GitHub, donde el módulo se construye en abierto |
| **Documentación** | La documentación de la versión que tiene instalada |
| **Código fuente** | El código del módulo en GitHub |
| La línea con **Copiar** | Las versiones del módulo, de PrestaShop y de PHP: péguela en su mensaje |

1. Diga en qué página estaba y qué hizo.
2. Diga qué esperaba, y qué ocurrió en su lugar.
3. Dé el texto exacto del mensaje de error, o una captura de pantalla.

Los mensajes en GitHub son públicos: nunca pegue una clave, una contraseña, la dirección de su back office ni los datos de un cliente.

Desinstalar elimina todos los asistentes conectados y todos los tokens.
