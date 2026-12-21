# HL Live — suscripciones 3.0.7

Cliente: `App\Tracking\HapagLiveClient`. Comando: `php artisan tracking:hapag-live`.
Contrato fuente: `HL LIVE Subscription-v3.0.7.yaml` proporcionado por el usuario.
URL de producción: `https://api.hlag.com/hlag/external/v3/reefer`.

Configurar las variables `HAPAG_LIVE_*` de `.env.example`. Las credenciales deben
tener acceso al producto HL Live; no se asume que las de Track & Trace lo tengan.
`HAPAG_LIVE_PACKAGE_NAME` debe coincidir con el paquete contratado.
`HAPAG_LIVE_CALLBACK_URL` debe apuntar a un receptor de eventos ya operativo.
`HAPAG_LIVE_CALLBACK_SECRET` se envía como `secret` sin transformaciones; el YAML
solo establece un máximo de 255 caracteres, sin definir su codificación.
Tras cambiar configuración cacheada, ejecutar `php artisan config:clear`.

```sh
php artisan tracking:hapag-live list --limit=100 --sort=subscriptionCreatedDateTime:DESC
php artisan tracking:hapag-live show --id=SUBSCRIPTION_ID
php artisan tracking:hapag-live create --booking=123456789 --container=APZU4812090
php artisan tracking:hapag-live update --id=SUBSCRIPTION_ID --booking=123456789 --container=APZU4812090
php artisan tracking:hapag-live secret --id=SUBSCRIPTION_ID
php artisan tracking:hapag-live stop --id=SUBSCRIPTION_ID
```

`create` registra una suscripción real; `update` envía el cuerpo completo definido
por la configuración y opciones, no un parche. `secret` envía el secreto configurado.
`stop` cancela la suscripción. `list` y `show` muestran la URL completa del callback
registrado en Hapag o `No disponible` si Hapag la omite. Oculta el token antes de compartir la salida.
Para activar el alta automática, aplicar la migración y configurar
`HAPAG_LIVE_AUTO_SUBSCRIBE=true` con un callback operativo. Cada sincronización
exitosa de Hapag-Lloyd encola en `tracking` los contenedores refrigerados que
todavía no tienen ID de suscripción guardado. Un contenedor sin código ISO queda
pendiente hasta que Track & Trace informe su tipo.

El cliente expone las seis operaciones del contrato y devuelve la respuesta HTTP.
En el alta, HTTP 201 significa creada; HTTP 200 significa que ya existe y puede
devolver un objeto Error sin subscriptionId. Use list para obtener el ID.
El listado usa limit y sort; el contrato no describe paginación por cursor.
Las mutaciones no se reintentan automáticamente: ante un timeout, consultar el
estado remoto antes de repetir. Los errores HTTP conservan su respuesta en la
excepción del cliente; el comando muestra solo el estado para evitar revelar datos.

## Recepción y consulta de telemetría

Para recibir directamente en Tracking API, configure
`HAPAG_LIVE_CALLBACK_URL=https://tapi.ucclog.com/api/v1/hapag-live/callback`.
El job agrega únicamente `?token=...`, derivado del secreto para cada booking y
contenedor. Hapag-Lloyd debe conservar ese parámetro al hacer el POST.
El token valida el acceso al callback y debe mantenerse fuera de los logs de URL.
El receptor obtiene el contenedor del evento y resuelve el booking verificando
el token contra sus suscripciones de Hapag-Lloyd; no recibe `booking` ni `key` en la URL.
Las suscripciones existentes deben actualizar su callback al nuevo formato.
El callback acepta un evento con `metadata` y `payload`, o dentro de `event`.

### Diagnóstico de callbacks directos

Cada intento que llega al middleware de Laravel crea una fila en
`hapag_live_callback_requests` antes de validar el token o el contenido.
El UUID corresponde al `request_id` de los avisos de rechazo. Las horas están en UTC.
El cuerpo original está en `payload` y se usa base64 solo para bytes que no sean UTF-8.
No se copian la URL ni las cabeceras de autenticación. Restringir el acceso a estos
datos porque el cuerpo y los errores pueden contener información privada.

```sql
SELECT id, received_at, booking_reference, equipment_reference, token_status,
       tracking_shipment_id, tracking_container_id, status, http_status, reason, body_bytes,
       payload_encoding, payload, error_details
FROM hapag_live_callback_requests
ORDER BY received_at DESC
LIMIT 10;
```

Cada solicitud se analiza automáticamente después de guardar el cuerpo. El servidor
compara el token con los generados para las suscripciones de Hapag registradas.
La URL identifica el booking y el contenedor. Si el evento omite el equipo,
se completa con el de la suscripción y se conserva intacto el cuerpo de auditoría.
Un equipo distinto se rechaza con HTTP 403 y motivo `equipment_conflict`.
`matched` identifica el booking y el contenedor incluso en un rechazo HTTP 403.
`unmatched` indica que ninguna suscripción registrada coincide. Las discrepancias
se guardan en `error_details.equipment_conflict`. El token de la URL no se persiste.
Los registros anteriores sin token ni identificación no se pueden vincular por token.

`received` indica que aún no se registró el resultado. Los demás estados incluyen
`stored`, `duplicate`, `rejected` y `failed`. En un rechazo, revisar `reason` y
`error_details` para distinguir cuerpo vacío, JSON inválido, campos ausentes,
reglas de validación y excepciones. El cuerpo se guarda exclusivamente en la base
de datos. Si falla la inserción inicial se devuelve HTTP 503 sin procesar el evento.
Si falla la actualización final, el registro conserva el estado `received`.
Los rechazos del proxy
o del servidor web anteriores a Laravel deben consultarse en sus propios registros.

El receptor de confianza reenvía el JSON de la captura a
`POST /api/v1/hapag-live/events` con un token Bearer que tenga `tracking:write`.
El cuerpo contiene `booking_db` y `event` con `metadata` y `payload`.
El callback configurado en Hapag-Lloyd debe apuntar a ese receptor. La captura
recibida figura sin firma y esta ruta autentica al receptor que reenvía el evento.

El API guarda el JSON recibido en `hapag_live_events` y deduplica por contenedor
e ID del evento. Para eventos `MEAS` con `returnAir`, guarda la lectura en UTC y
normaliza las temperaturas en °C. `temperature_celsius` es el aire de retorno.
La ruta responde 201 al guardar y 200 a un reenvío del mismo evento.

El ERP consulta `GET /api/v1/tracking/{booking}/temperatures` con `tracking:read`.
El parámetro opcional `container` filtra por contenedor.

Pruebas locales con HTTP simulado:
`php artisan test --compact --filter=HapagLiveClientTest`.
