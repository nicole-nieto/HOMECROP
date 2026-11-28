"""Puntaje de salud de un sensor (0-100): promedio ponderado de los puntajes de variables_salud.

Reglas (provisionales hasta que el equipo las confirme; todo es configurable por parametro):
- Cada puntaje por variable (medidas imposibles, saltos, NaN, ruido) se calcula SOLO para las variables
  que el tipo de sensor mide (hibrido: temperatura y humedad; temperatura; humedad) y se promedia.
  Asi un sensor solo de temperatura no es castigado por no medir humedad.
- La edad se calcula una vez por sensor.
- Los pesos deben sumar 1.
"""
import pandas as pd

from src.variables_salud import (
    LIMITE_HUMEDAD,
    LIMITE_TEMPERATURA,
    puntaje_edad_sensor,
    puntaje_medidas_imposibles,
    puntaje_porcentaje_NaN,
    puntaje_saltos_imposibles,
    puntaje_std,
)

PESOS_POR_DEFECTO = {
    "medidas_imposibles": 0.35,
    "saltos_imposibles": 0.20,
    "porcentaje_nan": 0.20,
    "ruido_std": 0.20,
    "edad": 0.05,
}
VARIABLES_POR_TIPO = {
    "hibrido": ("temperatura", "humedad"),
    "temperatura": ("temperatura",),
    "humedad": ("humedad",),
}
LIMITES = {"temperatura": LIMITE_TEMPERATURA, "humedad": LIMITE_HUMEDAD}


def validar_pesos(pesos):
    """Devuelve los pesos si son validos: mismas claves que PESOS_POR_DEFECTO, no negativos y suman 1."""
    if set(pesos) != set(PESOS_POR_DEFECTO):
        raise ValueError(f"Los pesos deben tener exactamente las claves {sorted(PESOS_POR_DEFECTO)}")
    if any(v < 0 for v in pesos.values()):
        raise ValueError("Los pesos no pueden ser negativos")
    if abs(sum(pesos.values()) - 1) > 1e-9:
        raise ValueError(f"Los pesos deben sumar 1 (suman {sum(pesos.values())})")
    return pesos


def variables_que_mide(tipo_sensor):
    """Variables que mide un tipo de sensor. Tipo desconocido -> ValueError."""
    if tipo_sensor not in VARIABLES_POR_TIPO:
        raise ValueError(f"tipo_sensor desconocido: {tipo_sensor!r}. Validos: {sorted(VARIABLES_POR_TIPO)}")
    return VARIABLES_POR_TIPO[tipo_sensor]


def salud_sensor(datos_sensor, info_sensor, pesos=None, lecturas: int = 30):
    """Salud (0-100) de un sensor.

    datos_sensor: lecturas del sensor (fecha, temperatura, humedad).
    info_sensor: fila/dict con tipo_sensor y fecha_adquisicion (una fila de sensores.csv).
    Devuelve {"salud": float, "componentes": {nombre: 0-100}, "variables": (...)}.
    Sin lecturas, todo vale 0 (no hay evidencia de que el sensor funcione).
    """
    pesos = validar_pesos(pesos or PESOS_POR_DEFECTO)
    variables = variables_que_mide(info_sensor["tipo_sensor"])
    if datos_sensor is None or len(datos_sensor) == 0:
        return {"salud": 0.0, "componentes": {k: 0.0 for k in pesos}, "variables": variables}

    def promedio(funcion):
        return sum(funcion(v) for v in variables) / len(variables)

    componentes = {
        "medidas_imposibles": promedio(lambda v: puntaje_medidas_imposibles(datos_sensor, *LIMITES[v], v, lecturas)),
        "saltos_imposibles": promedio(lambda v: puntaje_saltos_imposibles(datos_sensor, v, lecturas=lecturas)),
        "porcentaje_nan": promedio(lambda v: puntaje_porcentaje_NaN(datos_sensor, v, lecturas)),
        "ruido_std": promedio(lambda v: puntaje_std(datos_sensor, v, lecturas)),
        "edad": puntaje_edad_sensor(pd.Timestamp(info_sensor["fecha_adquisicion"]), datos_sensor["fecha"].max()),
    }
    salud = sum(componentes[k] * pesos[k] for k in pesos)
    return {"salud": float(salud), "componentes": componentes, "variables": variables}


def salud_todos_los_sensores(lecturas_df, sensores_df, pesos=None, lecturas: int = 30):
    """Tabla con la salud de cada sensor de sensores_df (columnas: sensor_id, salud, un componente por columna)."""
    filas = []
    for _, sensor in sensores_df.iterrows():
        datos = lecturas_df[lecturas_df["sensor_id"] == sensor["sensor_id"]]
        r = salud_sensor(datos, sensor, pesos, lecturas)
        filas.append({"sensor_id": sensor["sensor_id"], "salud": r["salud"], **r["componentes"]})
    return pd.DataFrame(filas, columns=["sensor_id", "salud", *PESOS_POR_DEFECTO])  # CORRECCION: con catalogo vacio antes salia una tabla sin columnas
