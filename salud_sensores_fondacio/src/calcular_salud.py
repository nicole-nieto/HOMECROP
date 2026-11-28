"""Puente hacia el dashboard: CSV de lecturas + CSV de sensores -> CSV con la salud de cada sensor.

Uso:  python -m src.calcular_salud [--lecturas R] [--sensores R] [--salida R] [--n 30] [--ahora "AAAA-MM-DD HH:MM"]

Codigos de salida: 0 = listo; 1 = el contrato de datos tiene ERRORES (no se escribe la salida);
2 = un archivo de entrada no se pudo leer.
"""
import argparse
import os
import sys
import tempfile

import numpy as np
import pandas as pd

from rutas_config import RAIZ, RUTA_LECTURAS, RUTA_SENSORES
from src.formula_salud_sensor import PESOS_POR_DEFECTO, salud_todos_los_sensores
from src.validar_datos import hay_errores, validar_datos

COLUMNAS_SALIDA = ["sensor_id", "salud", *PESOS_POR_DEFECTO, "ultima_lectura", "dias_sin_datos", "calculado_el"]
COLUMNAS_PUNTAJES = ["salud", *PESOS_POR_DEFECTO]
FORMATO_FECHA = "%Y-%m-%d %H:%M:%S"
RUTA_SALIDA = RAIZ / "salud_sensores.csv"


def calcular(lecturas, sensores, lecturas_n=30, ahora=None):
    """Tabla de salud por sensor (en el orden del catalogo), con la ultima lectura y los dias sin datos.
    El puntaje solo mira las ultimas N lecturas: dias_sin_datos permite ver a un sensor que dejo de reportar."""
    tabla = salud_todos_los_sensores(lecturas, sensores, lecturas=lecturas_n)
    ultima = lecturas.groupby("sensor_id")["fecha"].max().reindex(tabla["sensor_id"])   # reindex (no map): con 0 lecturas map convertia las fechas a float
    ultima.index = tabla.index
    tabla["ultima_lectura"] = ultima
    if ahora is None:
        tabla["dias_sin_datos"] = np.nan
        tabla["calculado_el"] = pd.NaT
    else:
        tabla["dias_sin_datos"] = (ahora - ultima).dt.total_seconds() / 86400
        tabla["calculado_el"] = ahora
    return tabla[COLUMNAS_SALIDA]


def _ahora_por_defecto():
    """Hora actual de Bogota, sin zona (la convencion del contrato de datos)."""
    return pd.Timestamp.now(tz="America/Bogota").tz_localize(None)


def _leer(ruta, columna_fecha):
    return pd.read_csv(ruta, parse_dates=[columna_fecha])


def _escribir_atomico(tabla, ruta):
    """Escribe en un archivo temporal y lo renombra: el dashboard nunca ve un CSV a medias."""
    ruta = os.fspath(ruta)
    descriptor, temporal = tempfile.mkstemp(dir=os.path.dirname(ruta) or ".", suffix=".tmp")
    try:
        with os.fdopen(descriptor, "w", encoding="utf-8", newline="") as f:
            tabla.to_csv(f, index=False, date_format=FORMATO_FECHA)
        os.replace(temporal, ruta)
    except BaseException:
        os.unlink(temporal)
        raise


def main(argv=None):
    p = argparse.ArgumentParser(description="Calcula la salud de cada sensor y la guarda en un CSV para el dashboard.")
    p.add_argument("--lecturas", default=RUTA_LECTURAS)
    p.add_argument("--sensores", default=RUTA_SENSORES)
    p.add_argument("--salida", default=RUTA_SALIDA)
    p.add_argument("--n", type=int, default=30, help="cuantas lecturas recientes evalua cada puntaje")
    p.add_argument("--ahora", type=pd.Timestamp, default=None, help="fecha de referencia (por defecto, la hora actual de Bogota)")
    a = p.parse_args(argv)
    ahora = a.ahora if a.ahora is not None else _ahora_por_defecto()
    try:
        lecturas = _leer(a.lecturas, "fecha")
        sensores = _leer(a.sensores, "fecha_adquisicion")
    except (OSError, ValueError, pd.errors.ParserError) as e:   # archivo ausente, vacio, ilegible o sin la columna de fecha
        print(f"No se pudo leer los datos de entrada: {e}", file=sys.stderr)
        return 2
    hallazgos = validar_datos(lecturas, sensores, ahora)
    for h in hallazgos:
        sensor = f" [{h.sensor_id}]" if h.sensor_id else ""
        print(f"{h.nivel.upper()} {h.codigo}{sensor}: {h.mensaje}", file=sys.stderr)
    if hay_errores(hallazgos):
        print("Hay errores en los datos: no se calculo la salud ni se modifico la salida anterior.", file=sys.stderr)
        return 1
    tabla = calcular(lecturas, sensores, a.n, ahora)
    tabla[COLUMNAS_PUNTAJES + ["dias_sin_datos"]] = tabla[COLUMNAS_PUNTAJES + ["dias_sin_datos"]].round(2)
    _escribir_atomico(tabla, a.salida)
    return 0


if __name__ == "__main__":  # pragma: no cover
    sys.exit(main())
