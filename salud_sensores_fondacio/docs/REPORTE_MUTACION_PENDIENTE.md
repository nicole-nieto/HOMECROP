# Reporte final de pruebas y mutación — Salud de sensores

**Fecha:** 26 de noviembre de 2026  
**Alcance:** `src/variables_salud.py`, `src/formula_salud_sensor.py` y `src/cargar_variables.py`

## 1. Pruebas funcionales

| Ejecución | Resultado |
|---|---:|
| `pytest -q` | **364 passed** |
| Comando exacto del CI (`pytest --cov=src --cov-report=term-missing --cov-fail-under=100`) | **364 passed; 100 % de cobertura de líneas** |
| Cobertura de ramas (`--cov-branch`) | **100 %** (363 passed; 1 prueba de rendimiento excluida de esta medición) |

La prueba de rendimiento `test_salud_de_los_16_sensores_se_calcula_en_menos_de_2_segundos` pasó tanto en `pytest -q` como en el comando exacto del CI. Solo se excluyó al medir ramas (`--cov-branch`), porque la instrumentación altera la medición del tiempo. El comando de CI real (cobertura de líneas, como en `.github/workflows/tests.yml`) aprobó las 364 pruebas al 100 %.

### Cobertura por módulo

| Módulo | Statements | Miss | Branches | Branches no cubiertas | Cobertura |
|---|---:|---:|---:|---:|---:|
| `src/calcular_salud.py` | 64 | 0 | 6 | 0 | 100 % |
| `src/cargar_variables.py` | 12 | 0 | 2 | 0 | 100 % |
| `src/formula_salud_sensor.py` | 34 | 0 | 12 | 0 | 100 % |
| `src/validar_datos.py` | 120 | 0 | 66 | 0 | 100 % |
| `src/variables_salud.py` | 99 | 0 | 32 | 0 | 100 % |
| **Total** | **329** | **0** | **118** | **0** | **100 %** |

## 2. Mutación pendiente completada

No fue posible instalar `mutmut` porque el entorno no tenía acceso a DNS/red. Para no inventar resultados de `mutmut`, se utilizó un ejecutor AST propio que muta expresiones seleccionadas y ejecuta los tests correspondientes. **Nota:** el script original que produjo los 47 mutantes se perdió y no está en este paquete. Los resultados 47/47 se conservan como evidencia en `docs/REPORTE_MUTACION_PENDIENTE.json`. En su lugar, el paquete incluye una herramienta **nueva** (`tools/mutacion_ast.py`, misma idea y mismos operadores) que genera una muestra más amplia (≈172 mutantes posibles) y cuyos resultados aún no se han medido con pytest real.

| Módulo | Mutantes generados | Muertos por pruebas | Supervivientes |
|---|---:|---:|---:|
| `variables_salud.py` | 22 | 22 | 0 |
| `formula_salud_sensor.py` | 22 | 22 | 0 |
| `cargar_variables.py` | 3 | 3 | 0 |
| **Total** | **47** | **47** | **0** |

**Resultado de la muestra: 47/47 mutantes muertos (100.0 %); sin errores ni timeouts.**

### Operadores aplicados

- `arithmetic`: 4
- `boolean`: 4
- `builtin_call`: 4
- `comparison`: 7
- `method_call`: 2
- `negate_condition`: 16
- `numeric_constant`: 10

### Funciones alcanzadas

| Función | Mutantes muertos |
|---|---:|
| `src/cargar_variables.py::cargar_datos_sensor` | 3 |
| `src/formula_salud_sensor.py::__module__` | 5 |
| `src/formula_salud_sensor.py::salud_sensor` | 8 |
| `src/formula_salud_sensor.py::salud_todos_los_sensores` | 1 |
| `src/formula_salud_sensor.py::validar_pesos` | 7 |
| `src/formula_salud_sensor.py::variables_que_mide` | 1 |
| `src/variables_salud.py::datos_ultimos_lecturas` | 4 |
| `src/variables_salud.py::intervalo_real_minutos` | 3 |
| `src/variables_salud.py::puntaje_edad_sensor` | 2 |
| `src/variables_salud.py::puntaje_medidas_imposibles` | 7 |
| `src/variables_salud.py::puntaje_porcentaje_NaN` | 1 |
| `src/variables_salud.py::puntaje_saltos_imposibles` | 4 |
| `src/variables_salud.py::puntaje_std` | 1 |

## 3. Pruebas añadidas para matar mutantes

Se añadieron siete pruebas de borde, sin modificar la lógica de `src/`:
- `test_medidas_imposibles.py`: Ventana predeterminada de 30 lecturas: una lectura dañada anterior queda fuera; el resultado sigue siendo 100.
- `test_medidas_imposibles.py`: El puntaje conserva el contrato de tipo `float`, incluso cuando matemáticamente vale 100.
- `test_saltos_imposibles.py`: La inferencia del intervalo respeta las 30 lecturas predeterminadas y distingue 30 frente a 31 registros.
- `test_formula_salud_sensor.py`: `salud_sensor` utiliza 30 lecturas predeterminadas.
- `test_formula_salud_sensor.py`: `salud_todos_los_sensores` utiliza 30 lecturas predeterminadas.
- `test_formula_salud_sensor.py`: Se rechaza una suma de pesos desviada en 0.001.
- `test_formula_salud_sensor.py`: Se acepta exactamente el límite de tolerancia 1e-9; usa `Fraction` para representar el valor de borde sin ambigüedad binaria.

## 4. Reproducción en Linux

Instala dependencias:

```bash
pip install -r requirements-dev.txt
```

Suite completa:

```bash
pytest -q
```

Cobertura de líneas: comando exacto de CI (incluye las 364 pruebas):

```bash
pytest --cov=src --cov-report=term-missing --cov-fail-under=100
```

Cobertura de ramas (la prueba de rendimiento se excluye solo de esta medición):

```bash
pytest --cov=src --cov-branch --cov-report=term-missing -q -k 'not test_salud_de_los_16_sensores_se_calcula_en_menos_de_2_segundos'
```

Mutación con la herramienta nueva `tools/mutacion_ast.py` (no es la original; no reproduce exactamente los 47 mutantes de arriba):

```bash
python tools/mutacion_ast.py --listar                       # lista los mutantes sin ejecutar pytest
MUT_TARGETS=cargar_variables.py python tools/mutacion_ast.py  # 3 mutantes
MUT_TARGETS=formula_salud_sensor.py python tools/mutacion_ast.py
MUT_TARGETS=variables_salud.py MUT_START=0 MUT_LIMIT=40 python tools/mutacion_ast.py   # por lotes
```

La herramienta comprueba primero que la suite pasa sin mutar, restaura siempre el archivo original y guarda `docs/mutacion_resultado.json`. Puede dejar supervivientes: cada uno debe revisarse a mano (puede ser un mutante equivalente o una prueba que falta). Probada solo con un proyecto de juguete; **no se ha ejecutado contra este proyecto con pytest real**.

Los resultados detallados de los 47 mutantes, incluido el operador, expresión mutada, función y resumen de pytest, están en `docs/REPORTE_MUTACION_PENDIENTE.json`.

## 5. Límites del resultado

- La mutación es una muestra AST propia y reproducible, **no una ejecución de `mutmut`**. El 100 % se refiere a los 47 mutantes efectivamente generados por esta herramienta, no a todos los mutantes que podría generar `mutmut`.
- No se alteró `src/`; los cambios funcionales de este cierre son pruebas y documentación. Los datos demostrativos `datos_sano` y `datos_danado` no se trataron como lógica mutante.
- Las decisiones funcionales del equipo descritas en `HANDOFF.md` siguen pendientes; no se cambiaron umbrales, pesos ni reglas de negocio.
