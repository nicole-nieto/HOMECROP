# Verificación de pruebas — módulo Salud de sensores

**Fecha:** 26 de noviembre de 2026  
**Paquete revisado:** `salud_sensores_fondacio_v2.zip`  
**Entorno de esta revisión:** Python 3.13.5, Linux

## Resultado funcional

| Comprobación | Resultado |
|---|---:|
| `python -m pytest -q` | **364 passed** |
| Cobertura de líneas: `python -m pytest --cov=src --cov-report=term-missing --cov-fail-under=100 -q` | **364 passed; 100 %** |
| Cobertura de ramas: `python -m pytest --cov=src --cov-branch --cov-report=term-missing -q -k 'not test_salud_de_los_16_sensores_se_calcula_en_menos_de_2_segundos'` | **363 passed, 1 deselected; 100 %** |

La prueba de rendimiento se excluyó solo en la medición de ramas para evitar que la instrumentación altere el tiempo. Sí pasó en la suite completa y en la medición de cobertura de líneas.

## Pruebas de borde añadidas en este cierre

1. La ventana predeterminada de 30 lecturas excluye un valor imposible antiguo.
2. El puntaje de medidas imposibles conserva el tipo `float` cuando vale 100.
3. La inferencia del intervalo de saltos usa las últimas 30 lecturas por defecto y distingue la ventana de 30 frente a 31.
4. `salud_sensor` usa 30 lecturas por defecto.
5. `salud_todos_los_sensores` usa 30 lecturas por defecto.
6. `validar_pesos` rechaza una suma desviada en 0.001.
7. `validar_pesos` acepta el límite exacto de tolerancia `1e-9`.

Los siete casos están vinculados a escenarios en `especificacion_requisitos.py`.

## Pendientes detectados antes de regenerar el Excel de la profesora

- El `especificacion_requisitos.py` que venía dentro del ZIP todavía es una versión anterior: contiene 7 requisitos funcionales, 6 no funcionales, 8 historias y 41 escenarios.
- La especificación más reciente compartida por el equipo en la conversación amplía el alcance a RF-001…RF-009, RNF-001…RNF-008 y HU-001…HU-012, además de los escenarios nuevos de integración, validación, robustez y limitaciones.
- En consecuencia, la especificación incluida en el ZIP no tiene la trazabilidad de 161 casos de prueba recogidos por pytest. El generador `generar_registro_pruebas.py` no debe ejecutarse contra esa versión antigua para producir el Excel final: primero debe sincronizarse el archivo de especificación completo con la versión más reciente. El libro generado que venía en la raíz se renombró como `Requisitos_HU_Pruebas_Salud_Sensores_ANTERIOR.xlsx` para que no se confunda con el registro final pendiente.
- El ZIP tampoco contiene `tools/mutacion_ast.py` ni `docs/REPORTE_MUTACION_PENDIENTE.json`. El resultado de mutación 47/47 consignado en el reporte compartido se conserva como evidencia aportada, pero no se pudo reproducir en esta revisión sin el ejecutor y su JSON.

## Reproducción

Instalar dependencias de desarrollo:

```bash
pip install -r requirements-dev.txt
```

Ejecutar la suite:

```bash
python -m pytest -q
```

Comprobar cobertura de líneas:

```bash
python -m pytest --cov=src --cov-report=term-missing --cov-fail-under=100 -q
```

Comprobar cobertura de ramas (sin la prueba de rendimiento):

```bash
python -m pytest --cov=src --cov-branch --cov-report=term-missing -q -k 'not test_salud_de_los_16_sensores_se_calcula_en_menos_de_2_segundos'
```

**Nota:** esta verificación se ejecutó con Python 3.13.5. La matriz CI del proyecto declara Python 3.11 y 3.12; esos entornos deben verificarse también en CI antes de afirmar compatibilidad con toda la matriz.

## Actualización del paquete (estado de este zip)

- `especificacion_requisitos.py` fue sustituido por la versión completa (HU-001…HU-012, 75 escenarios); mapea las 244 funciones de prueba sin faltantes ni sobrantes (comprobado por análisis estático).
- El Excel incluido (`Requisitos_HU_Pruebas_Salud_Sensores.xlsx`) fue generado antes de las 7 pruebas de borde: registra 357 pruebas frente a las 364 ejecuciones actuales. Debe regenerarse con `python generar_registro_pruebas.py` en un entorno con pytest.
- No se pudo volver a ejecutar pytest al armar este zip (sin acceso a red); las cifras de 364 pruebas y 100 % de cobertura provienen de la verificación anterior.
- Python 3.11 y 3.12 siguen sin verificarse.
- `tools/mutacion_ast.py` fue reescrito y se incluye; solo se probó con un proyecto de juguete, no con pytest real sobre `src/`. `tools/verificar_entornos.sh` ejecuta la suite y la cobertura en Python 3.11, 3.12 y 3.13; no se ha ejecutado todavía.
