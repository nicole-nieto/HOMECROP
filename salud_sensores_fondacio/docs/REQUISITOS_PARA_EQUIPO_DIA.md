# Qué necesita el módulo "Salud de sensores" (equipo de noche) del dashboard PHP (equipo de día)

> Para pegar en el chat de Claude del equipo de día o entregar al equipo. Fecha: 2026-11-26.
> Se revisó `homecrop2-feature-homecrop` tal como llegó en el zip. Lo que **no** se pudo verificar está marcado *(sin verificar)*. No había PHP ni MySQL en nuestro entorno: los fragmentos SQL/PHP son **propuestas no ejecutadas**.

## 1. Resumen

1. Nuestro módulo (Python/pandas) calcula un puntaje de salud 0–100 por sensor a partir de **lecturas individuales con sensor y hora**. Hoy la BD y el export del dashboard **no las entregan**.
2. Faltan 3 cosas en PHP/MySQL: identificar el sensor (`sensor_id`), un catálogo de sensores y un export de lecturas **crudas** (no promedios diarios).
3. Nuestro lado ya trae un **validador de contrato** (`src/validar_datos.py`): si el CSV incumple el contrato no se calcula nada y se explica por qué. Pueden probar su export contra él antes de integrar (sección 5).
4. Nuestra salida es un CSV (`salud_sensores.csv`), una fila por sensor, escrito de forma atómica.
5. Hay 5 decisiones que dependen de ustedes (sección 6).

## 2. Lo que hay hoy en el repo de día y por qué no alcanza

| Hallazgo (verificado en el código) | Dónde | Consecuencia |
|---|---|---|
| `lecturas_eventos` guarda `fecha, ocurrio_el, temperatura, n_temp, humedad, n_hum`. **No hay `sensor_id` ni intervalo de medición.** | `database/migrations/001_application_schema.php` | No se pueden separar sensores. |
| `export_lecturas_csv.php` exporta **`lecturas_diarias`** (`fecha, temperatura, n_temp, humedad, n_hum, first_at, updated_at`): promedios por día. | `dashboard/bd/export_lecturas_csv.php` | No sirve: el puntaje necesita lecturas individuales (las últimas 30 por sensor). El validador lo rechaza con `E-COLUMNAS-LECTURAS`. |
| `ingesta.php` acepta temperatura −50…125 y humedad 0…100; lo demás se rechaza con 400. | `dashboard/api/ingesta.php` | Lo "imposible" fuera de ese rango nunca llega a la BD; lo de rango intermedio (p. ej. 40 °C) sí y lo detectamos nosotros. |
| `ingesta.php` pone `ocurrio_el` con hora del servidor en `America/Bogota`. | `ingesta.php` (~línea 68) | Coincide con nuestro contrato: hora de Bogotá **sin zona**. |
| La semilla `2026-10-simulated-readings.sql` trae 29.2 °C. | `database/seeds/` | Nuestro límite provisional 0–27 °C la marcaría "imposible" (decisión 6.2). |
| `n_temp` / `n_hum` son enteros del mensaje; el README solo dice "número entero". | `README.md` | *(sin verificar)* no sabemos qué significan (6.4). |
| `alert_settings` guarda `min/max_temp`, `min/max_hum`. | migración | Es el rango **agronómico** (alertas), distinto del rango **físico** del sensor (6.2). |

## 3. Contrato de datos

### 3.1 `lecturas.csv` (o la consulta equivalente)

| Columna | Tipo | Regla |
|---|---|---|
| `sensor_id` | texto (`S001`) | Obligatorio. Debe existir en `sensores.csv`. |
| `fecha` | fecha-hora `AAAA-MM-DD HH:MM:SS` | **Hora local de Bogotá, sin zona**, no vacía, única por `(sensor_id, fecha)`. |
| `temperatura` | número (°C) | Vacío permitido (cuenta como dato faltante). Nunca texto (`ERR`, `N/A`). |
| `humedad` | número (%) | Igual que temperatura. |
| `intervalo_medicion` | número (minutos) | Cada cuánto debe medir el sensor. Debe coincidir (±10 %) con la separación real entre lecturas. |

### 3.2 `sensores.csv` (catálogo)

| Columna | Tipo | Regla |
|---|---|---|
| `sensor_id` | texto | Único, sin vacíos. |
| `categoria_sensor` | texto | Modelo (p. ej. `DHT22`). |
| `tipo_sensor` | `hibrido` \| `temperatura` \| `humedad` | Decide qué variables se evalúan. Otro valor es error. |
| `material_a_medir` | `aire` \| `sustrato` | Otro valor es solo advertencia. |
| `fecha_adquisicion` | fecha | Puede venir vacía (edad = 0, con advertencia). No puede ser posterior a la primera lectura. |

### 3.3 Qué detecta el validador

**Errores (bloquean; no se escribe salida):** `E-COLUMNAS-LECTURAS`, `E-COLUMNAS-SENSORES`, `E-FECHA-TIPO`, `E-FECHA-VACIA`, `E-SENSOR-ID-VACIO`, `E-VALOR-NO-NUMERICO`, `E-LECTURA-HUERFANA`, `E-LECTURA-DUPLICADA`, `E-SENSOR-DUPLICADO`, `E-CATALOGO-ID-VACIO`, `E-TIPO-SENSOR`, `E-ADQUISICION-TIPO`, `E-ZONA-HORARIA`.

**Advertencias (el cálculo sigue):** `A-SIN-LECTURAS`, `A-INTERVALO-DECLARADO`, `A-VARIABLE-SIEMPRE-VACIA`, `A-VARIABLE-NO-ESPERADA`, `A-LECTURA-ANTERIOR-A-ADQUISICION`, `A-SENSOR-DESACTUALIZADO` (>24 h sin lecturas), `A-LECTURA-FUTURA`, `A-MATERIAL`, `A-ADQUISICION-VACIA`.

### 3.4 Fechas

Una convención en todo el flujo: **hora de Bogotá, sin zona** (`2026-11-25 14:30:00`). Mezclar fechas con y sin zona se rechaza (`E-ZONA-HORARIA`). Los CSV de ejemplo usan `10/18/2026 0:00` (mes/día/año): Python los lee, pero **ISO es preferible**.

## 4. Cambios propuestos en PHP/MySQL

**4.1 Migración (p. ej. `002_sensores.php`)**

```sql
CREATE TABLE IF NOT EXISTS sensores (
  sensor_id VARCHAR(10) PRIMARY KEY,
  categoria_sensor VARCHAR(50) NOT NULL,
  tipo_sensor ENUM('hibrido','temperatura','humedad') NOT NULL,
  material_a_medir ENUM('aire','sustrato') NOT NULL,
  fecha_adquisicion DATE NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE lecturas_eventos
  ADD COLUMN sensor_id VARCHAR(10) NULL AFTER id,
  ADD COLUMN intervalo_medicion INT NULL,
  ADD CONSTRAINT fk_lectura_sensor FOREIGN KEY (sensor_id) REFERENCES sensores(sensor_id),
  ADD UNIQUE KEY uq_sensor_hora (sensor_id, ocurrio_el);
```

El `UNIQUE` evita `E-LECTURA-DUPLICADA`. Las lecturas ya guardadas: asignarlas al sensor del prototipo actual (6.1).

**4.2 Ingesta:** aceptar `sensor_id` (alias `id`, `sensor`) en `msg=`, guardarlo y rechazar con 400 un sensor que no esté en `sensores`.

**4.3 Export nuevo** (no tocar el actual) `dashboard/bd/export_lecturas_eventos_csv.php`:

```sql
SELECT sensor_id, DATE_FORMAT(ocurrio_el, '%Y-%m-%d %H:%i:%s') AS fecha,
       temperatura, humedad, intervalo_medicion
FROM lecturas_eventos
WHERE ocurrio_el BETWEEN ? AND ?
ORDER BY sensor_id, ocurrio_el;
```

Cabecera exacta: `sensor_id,fecha,temperatura,humedad,intervalo_medicion`. Un export análogo de `sensores` con las columnas de 3.2. **Rango recomendado: al menos la última semana** (la profesora pidió ~1 semana de datos reales).

**4.4 Dónde va nuestra salida.** Opción A (recomendada, sin dependencias nuevas): tarea programada que corre `python -m src.calcular_salud --lecturas ... --sensores ... --salida salud_sensores.csv`; PHP lee ese CSV o lo carga con `LOAD DATA`. La escritura es atómica (PHP nunca ve un CSV a medias) y si los datos son inválidos el CSV anterior se conserva. Opción B: Python escribe directo en MySQL (requiere credenciales y driver).

```sql
CREATE TABLE IF NOT EXISTS salud_sensores (
  sensor_id VARCHAR(10) PRIMARY KEY,
  salud DECIMAL(5,2) NOT NULL,
  medidas_imposibles DECIMAL(5,2), saltos_imposibles DECIMAL(5,2), porcentaje_nan DECIMAL(5,2),
  ruido_std DECIMAL(5,2), edad DECIMAL(5,2),
  ultima_lectura DATETIME NULL, dias_sin_datos DECIMAL(8,2) NULL, calculado_el DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**Cómo mostrarla:** `salud` 0–100 por sensor. El puntaje solo mira las últimas 30 lecturas, así que un sensor muerto hace semanas conserva su puntaje viejo: **el dashboard debe resaltar `dias_sin_datos` > 1**. Los sensores sin lecturas salen con salud 0 y fechas vacías.

**Códigos de salida** (para la tarea programada): `0` listo, `1` datos con errores (no se escribió salida; ver stderr), `2` archivo de entrada ilegible.

## 5. Cómo probar su export antes de integrar

```
pip install pandas
python -m src.calcular_salud --lecturas export_lecturas.csv --sensores export_sensores.csv --salida /tmp/salud.csv
```

Los avisos salen por stderr: `ERROR E-LECTURA-HUERFANA [S099]: ...`. Si solo imprime advertencias y termina en `0`, el contrato se cumple.

## 6. Decisiones que necesitamos de ustedes

1. **Sensor del prototipo actual:** ¿qué `sensor_id` reciben las lecturas ya guardadas? ¿Cuántos sensores tendrá el prototipo final y de qué tipo?
2. **Rango "imposible" de temperatura:** hoy 0–27 °C (provisional; se habló de 25, 27 y 30) pero su semilla trae 29.2 °C, plausible en invernadero. Propuesta: "imposible" = rango **físico** del sensor (−40…80 °C, o su −50…125 de `ingesta.php`) y el rango agronómico queda como **alerta** (`alert_settings`).
3. **`intervalo_medicion`:** ¿lo conoce el firmware o se calcula? En nuestros CSV simulados dice 10 aunque las lecturas son horarias.
4. **`n_temp` y `n_hum`:** ¿qué significan (contadores, muestras promediadas)? Si sirven para la salud, los incorporamos.
5. **Quién programa la tarea** que corre el cálculo y con qué frecuencia (¿cron en el servidor del dashboard?).

## 7. Datos reales

Los CSV de prueba (16 sensores × 840 lecturas horarias, 2026-10-18 → 2026-11-21) son **simulados**. Con datos reales hay que revisar umbrales (10 % imposibles, 20 % saltos, 30 % vacíos, ruido 5 °C / 15 %) y pesos (imposibles .35, saltos .20, vacíos .20, ruido .20, edad .05), que son provisionales.
