# API REST del comedor

Prefijo `/api`. Envía `Accept: application/json`, `Content-Type: application/json` en solicitudes con JSON y `Authorization: Bearer <token>` con el token de Sanctum. Los contratos de `/api/auth/login`, `/api/auth/me` y `/api/auth/logout` siguen siendo los del proyecto.

Los atributos terminados en `_cents` son enteros en céntimos de sol. Saldo positivo significa crédito y saldo negativo significa deuda. Los días operativos y los rangos inclusivos `from` y `to` usan `America/Lima`. Las horas se devuelven en ISO 8601 en UTC.

## Endpoints y permisos

| Método y ruta                                             | Permiso                                                                                                                                   |
| --------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| `GET /pensioners`                                         | `pensioners.view` o `pensioners.manage` para el padrón, `pensioners.search` con `q`, o `attendance.register` para la búsqueda de atención |
| `POST /pensioners`                                        | `pensioners.create` o `pensioners.manage`                                                                                                 |
| `GET /pensioners/{id}`                                    | `pensioners.view` o `pensioners.manage`. Las secciones de historial tienen permisos propios                                               |
| `PATCH /pensioners/{id}`, `PATCH /pensioners/{id}/status` | `pensioners.update` o `pensioners.manage`                                                                                                 |
| `PATCH /pensioners/{id}/fingerprint`                      | `biometrics.enroll`                                                                                                                       |
| `GET /attendance/context?pensioner_id={id}`               | `attendance.register`                                                                                                                     |
| `GET /attendances`                                        | `consumptions.view` o `payments.view`. Cada permiso habilita sus propios registros y campos                                               |
| `POST /attendances`                                       | `attendance.register`. Además, `identification.use` para una nueva atención con origen `biometric_match`                                  |
| `GET /attendances/by-key/{key}`                           | `attendance.register`. Recupera una confirmación del mismo operador                                                                       |
| `GET /cash`, `GET /cash/movements/{id}`                   | `cash.view` o `cash.manage`                                                                                                               |
| `PATCH /cash/ticket-value`                                | `cash.manage`                                                                                                                             |
| `POST /cash/open`, `POST /cash/audit`, `POST /cash/close` | `cash.operate` o `cash.manage`                                                                                                            |
| `GET /dining/settings`, `PATCH /dining/settings`          | `settings.manage`                                                                                                                         |
| `GET /reports/period`                                     | `reports.view`                                                                                                                            |
| `GET /dashboard`                                          | Usuario autenticado. Cada grupo de métricas tiene sus propios permisos                                                                    |

Los roles `super-admin` y `admin` tienen todos los permisos del comedor. La recuperación por UUID sigue vinculada al operador de la confirmación.

## Formato y paginación

Los recursos individuales y los grupos de datos usan `{"data": ...}`. Las listas paginadas tienen esta estructura.

```json
{
    "data": [],
    "links": { "first": "...", "last": "...", "prev": null, "next": null },
    "meta": {
        "current_page": 1,
        "from": null,
        "last_page": 1,
        "per_page": 25,
        "to": null,
        "total": 0,
        "path": "...",
        "links": []
    }
}
```

`per_page` admite 1–100 y su valor por defecto es 25. El parámetro habitual es `page`. En la ficha, las listas internas usan `consumptions_page` y `payments_page`. En Caja se usa `page` para movimientos y `closed_page` para turnos cerrados. Los enlaces conservan los filtros.

## Pensionistas

`POST /pensioners` devuelve 201. `PATCH /pensioners/{id}` acepta los mismos campos y devuelve 200. Solo `full_name` es obligatorio al crear. El DNI, si se indica, tiene ocho dígitos y se envía como texto para conservar ceros a la izquierda. El teléfono tiene entre 7 y 15 dígitos. `dni` y `user_id` son opcionales y únicos cuando se informan. La ficha persistente nace activa, sin huella, con `temporary_profile: false` y saldos en cero.

```json
{
    "full_name": "María Núñez",
    "dni": "01234567",
    "phone": "987654321",
    "user_id": null
}
```

El recurso de ficha incluye esos campos y `id`, `code` (`P-{id}`), `active`, `fingerprint_enrolled`, `temporary_profile`, `balance_cents`, `tickets_balance`, `created_at` y `updated_at`. El ID se comparte con SecuSearch.

- `GET /pensioners?q=maría&filter=active` busca por nombre, DNI, código o teléfono. `filter` acepta `all`, `active`, `inactive` y `enrolled`. También se puede filtrar con `active=0|1` y `fingerprint_enrolled=0|1`.
- Para atender, envía `purpose=attendance`. Se devuelven únicamente fichas activas con la proyección mínima (`id`, `code`, `full_name`, `active`). `dni` solo se incluye cuando el operador tiene permisos de padrón o búsqueda (`pensioners.view`, `pensioners.manage`, `pensioners.update` o `pensioners.search`), y `fingerprint_enrolled` solo cuando tiene permisos de padrón o biometría (`pensioners.view`, `pensioners.manage`, `biometrics.enroll` o `identification.use`). El modo de atención es el predeterminado cuando el operador tiene `attendance.register` y carece de permisos de padrón y búsqueda general.
- `PATCH /pensioners/{id}/status` recibe `{"active":false}`. `PATCH /pensioners/{id}/fingerprint` recibe `{"fingerprint_enrolled":true}`. Ambos devuelven la proyección básica. El enrolamiento se captura y respalda en el escritorio.
- `GET /pensioners/{id}` devuelve `data.pensioner`, y si corresponden `data.consumptions`, `data.payments` y `data.monthly`. Cada historial es una lista paginada. Los consumos usan la proyección de atención con ítems. Los abonos devuelven `id`, `code`, `type`, `pensioner_id`, `pensioner_code`, `pensioner_name`, `operator_name`, `description`, `amount_cents`, `ticket_count`, `ticket_unit_cents`, `service_date` y `recorded_at`.
- `monthly.consumptions` incluye `month` (`YYYY-MM`), `entries`, `breakfasts`, `lunches` y `consumption_cents`. `monthly.payments` incluye `month`, `entries`, `tickets_count` y `amount_cents`. `consumptions.view` y `payments.view` habilitan sus historiales y desgloses por separado.

## Atenciones

`GET /attendance/context?pensioner_id=42` devuelve la proyección básica del pensionista activo y las tarifas para preparar una confirmación.

```json
{
    "data": {
        "pensioner": {
            "id": 42,
            "code": "P-42",
            "full_name": "María Núñez",
            "dni": "01234567",
            "active": true,
            "fingerprint_enrolled": true
        },
        "balance_cents": -350,
        "ticket_value_cents": 700,
        "breakfast_price_cents": 700,
        "lunch_price_cents": 700,
        "cash_open": true
    }
}
```

Ejemplo de `POST /attendances`.

```json
{
    "idempotency_key": "c616b51c-c546-4094-9e8c-ddd0bd414096",
    "pensioner_id": 42,
    "source": "manual_search",
    "items": [
        { "meal": "breakfast", "menu_type": "economic", "portions": 1 },
        {
            "meal": "lunch",
            "menu_type": "special",
            "portions": 2,
            "unit_price_cents": 950
        }
    ],
    "tickets_count": 3,
    "picked_up_by": "Rosa Díaz"
}
```

- `source` admite `global_search`, `manual_search` y `biometric_match`. La clave debe ser un UUID. Un nombre seleccionado del padrón y uno ingresado manualmente se envían como texto en `picked_up_by`. Omite el campo o envía `null` si el titular recoge. En abonos sin consumo se guarda como `null`.
- `items` admite hasta 50 líneas y puede omitirse para un abono sin consumo. Cada línea tiene `meal` (`breakfast`, `lunch`), `menu_type` (`economic`, `special`) y `portions` entre 1 y 1 000 000. El precio especial es obligatorio y se valida entre 1 y 100 000 000 céntimos. Los precios económicos se calculan según la configuración vigente.
- `tickets_count` admite 0–1 000 000 y vale 0 por defecto. Un consumo sin tickets se registra con Caja cerrada. Una atención con tickets requiere un turno abierto. El saldo resultante es el saldo anterior más el importe de tickets menos el consumo.
- La primera confirmación devuelve 201. El mismo operador puede recuperar el mismo resultado con `GET /attendances/by-key/{key}` o repetir el POST con los mismos datos normalizados y recibir 200. Conserva y reutiliza la clave si se pierde la respuesta. Cambiar la solicitud o el operador devuelve 409.

Ejemplo del recurso confirmado. `movement_code` es `null` cuando no hay abono y `cash_session_id` es `null` si la atención se registró con Caja cerrada.

```json
{
    "data": {
        "id": 87,
        "idempotency_key": "c616b51c-c546-4094-9e8c-ddd0bd414096",
        "pensioner_id": 42,
        "pensioner_code": "P-42",
        "pensioner_name": "María Núñez",
        "operator_id": 7,
        "operator_name": "Lucía Pérez",
        "cash_session_id": 4,
        "source": "manual_search",
        "picked_up_by": "Rosa Díaz",
        "breakfasts": 1,
        "lunches": 2,
        "items": [
            {
                "meal": "breakfast",
                "menu_type": "economic",
                "portions": 1,
                "unit_price_cents": 700,
                "subtotal_cents": 700
            },
            {
                "meal": "lunch",
                "menu_type": "special",
                "portions": 2,
                "unit_price_cents": 950,
                "subtotal_cents": 1900
            }
        ],
        "consumption_cents": 2600,
        "tickets_count": 3,
        "ticket_unit_cents": 700,
        "ticket_amount_cents": 2100,
        "balance_before_cents": -350,
        "balance_after_cents": -850,
        "movement_code": "MOV-52",
        "service_date": "2026-11-26",
        "recorded_at": "2026-11-26T17:15:00.000000Z"
    }
}
```

`GET /attendances` se filtra por `from`, `to`, `pensioner_id` y `source`. Con solo `consumptions.view` muestra atenciones con consumo y sus ítems. Con solo `payments.view` muestra atenciones con abono y sus datos de tickets. Con ambos permisos muestra el historial completo y los saldos por atención. La clave UUID solo se devuelve al confirmar o recuperar una operación.

## Caja y tarifas

- `GET /cash` devuelve `data.active_session` (o `null`), `data.ticket_value_cents`, `data.movements` y `data.closed_sessions`. Ambas listas se paginan. Movimientos admite `from`, `to`, `type` (`opening`, `closing`, `ticket_credit`, `cash_payment`), `cash_session_id`, `pensioner_id` y `q` (código, nombre o descripción). Turnos cerrados admite fechas de cierre y `cash_session_id`.
- `PATCH /cash/ticket-value` recibe `{"ticket_value_cents":850}` y devuelve `{"data":{"ticket_value_cents":850}}`.
- `POST /cash/open` recibe `{"opening_cash_cents":10000}` y devuelve el turno con 201. Solo puede existir un turno abierto.
- `POST /cash/audit` recibe `{"cash_session_id":4,"counted_tickets":15,"counted_cash_cents":10000}` y devuelve el arqueo con 201. `POST /cash/close` recibe los mismos campos y devuelve el turno cerrado con el arqueo final en `last_audit`. `cash_session_id` debe coincidir con el turno abierto vigente; si ya cambió o cerró, responde 409. Omitir `counted_tickets` o enviar `null` cuenta los tickets registrados dentro de la transacción. Un cero explícito cuenta como cero. El importe esperado conserva los precios aplicados a cada abono. El importe contado utiliza el valor vigente al arquear.
- `GET /cash/movements/{id}` admite el ID numérico o el código completo `MOV-{id}`. Devuelve los campos del recurso de abonos más `cash_session_id`, `attendance_id`, `operator_id`, `consumption_cents` y `resulting_balance_cents`. Los campos que no aplican al tipo de movimiento son `null`. El registro de pagos en efectivo queda para una etapa posterior.
- `GET /dining/settings` devuelve `ticket_value_cents`, `breakfast_price_cents`, `lunch_price_cents` y `updated_by` dentro de `data`. `PATCH /dining/settings` acepta uno o más de los tres precios y devuelve el recurso actualizado. Cada precio empieza en 700 y admite entre 1 y 100 000 000 céntimos.

Ejemplo de turno de Caja abierto.

```json
{
    "data": {
        "id": 4,
        "status": "open",
        "opened_by": 7,
        "opened_by_name": "Lucía Pérez",
        "opened_at": "2026-11-26T12:00:00.000000Z",
        "closed_by": null,
        "closed_by_name": null,
        "closed_at": null,
        "opening_cash_cents": 10000,
        "cash_inflow_cents": 0,
        "expected_cash_cents": 10000,
        "expected_tickets": 3,
        "expected_ticket_amount_cents": 2100,
        "movement_count": 2,
        "last_audit": null
    }
}
```

Un arqueo contiene `id`, `cash_session_id`, `operator_id`, `operator_name`, `audited_at`, `is_final`, `expected_tickets`, `counted_tickets`, `ticket_diff`, `ticket_unit_cents`, `expected_ticket_amount_cents`, `counted_ticket_amount_cents`, `ticket_amount_diff_cents`, `expected_cash_cents`, `counted_cash_cents` y `cash_diff_cents`. Las diferencias se expresan como contado menos esperado.

## Reportes y dashboard

`GET /reports/period?from=2026-11-26&to=2026-11-26` requiere ambos límites. Ejemplo de un día sin actividad.

```json
{
    "data": {
        "from": "2026-11-26",
        "to": "2026-11-26",
        "totals": {
            "breakfasts": 0,
            "lunches": 0,
            "economic_lunches": 0,
            "special_lunches": 0,
            "attendances": 0,
            "third_party_pickups": 0,
            "tickets_count": 0,
            "ticket_amount_cents": 0,
            "consumption_cents": 0
        },
        "daily": [
            {
                "date": "2026-11-26",
                "breakfasts": 0,
                "lunches": 0,
                "economic_lunches": 0,
                "special_lunches": 0,
                "attendances": 0,
                "third_party_pickups": 0,
                "tickets_count": 0,
                "ticket_amount_cents": 0,
                "consumption_cents": 0
            }
        ]
    }
}
```

`GET /dashboard` admite `from` y `to`. Sin fechas usa hoy en Lima. Con una sola fecha usa ese día. La respuesta contiene `data.from`, `data.to` y los grupos autorizados de esta tabla.

| Grupo          | Campos y permisos                                                                                                                              |
| -------------- | ---------------------------------------------------------------------------------------------------------------------------------------------- |
| `consumptions` | `breakfasts`, `lunches`, `rations`, `attendances`. Requiere `consumptions.view` o `reports.view`                                               |
| `tickets`      | `tickets_count`, `ticket_amount_cents`. Requiere `payments.view`, `reports.view`, `cash.view` o `cash.manage`                                  |
| `pensioners`   | `registered`, `active`, `fingerprint_enrolled`, `credit_balance_cents`, `pending_debt_cents`. Requiere `pensioners.view` o `pensioners.manage` |
| `cash`         | `status` (`open`, `closed`) y `expected_cash_cents` (`null` cuando está cerrada). Requiere `cash.view` o `cash.manage`                         |

## Errores

| Estado | Significado                                                                                        | JSON                                           |
| ------ | -------------------------------------------------------------------------------------------------- | ---------------------------------------------- |
| 401    | Token ausente, inválido o revocado                                                                 | `{"message":"..."}`                            |
| 403    | El operador carece del permiso para la acción                                                      | `{"message":"..."}`                            |
| 404    | Ficha, recibo o confirmación del operador inexistente, o ficha inactiva en el contexto de atención | `{"message":"..."}`                            |
| 409    | UUID de otra solicitud, turno ya abierto o acción que requiere Caja abierta                        | `{"message":"..."}`                            |
| 422    | Campos inválidos, pensionista inactivo durante la confirmación u operación sin consumo ni tickets  | `{"message":"...","errors":{"campo":["..."]}}` |

Después de incorporar el código, aplica `php artisan migrate` y `php artisan db:seed --class=AccessControlSeeder` en el entorno donde se usará la API.
