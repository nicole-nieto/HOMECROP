"""Contrato de datos: revisa lecturas y catalogo de sensores ANTES de calcular la salud.

Dos niveles:
- ERROR: el calculo no es confiable (o ni siquiera es posible). calcular_salud.py no escribe la salida.
- ADVERTENCIA: algo raro que el equipo debe mirar, pero el calculo sigue.

El equipo de dia debe entregar (CSV o export de la BD):
- lecturas: sensor_id, fecha (fecha-hora real, sin zona horaria: hora local America/Bogota), temperatura, humedad, intervalo_medicion (minutos)
- sensores: sensor_id (unico), categoria_sensor, tipo_sensor (hibrido|temperatura|humedad), material_a_medir (aire|sustrato), fecha_adquisicion
"""
from dataclasses import dataclass
from typing import Optional

import pandas as pd

from src.formula_salud_sensor import VARIABLES_POR_TIPO

ERROR = "error"
ADVERTENCIA = "advertencia"

COLUMNAS_LECTURAS = ["sensor_id", "fecha", "temperatura", "humedad", "intervalo_medicion"]
COLUMNAS_SENSORES = ["sensor_id", "categoria_sensor", "tipo_sensor", "material_a_medir", "fecha_adquisicion"]
MATERIALES_VALIDOS = ("aire", "sustrato")
TOLERANCIA_INTERVALO = 0.10   # diferencia relativa tolerada entre el intervalo declarado y el real
DIAS_MAXIMOS_SIN_DATOS = 1    # mas de este tiempo sin lecturas = sensor desactualizado
VARIABLES = ("temperatura", "humedad")


@dataclass(frozen=True)
class Hallazgo:
    nivel: str
    codigo: str
    mensaje: str
    sensor_id: Optional[str] = None


def hay_errores(hallazgos):
    """True si algun hallazgo es un ERROR (las advertencias no bloquean)."""
    return any(h.nivel == ERROR for h in hallazgos)


def _faltantes(df, columnas):
    return [c for c in columnas if c not in df.columns]


def _es_numerica(serie):
    """Numerica, o completamente vacia (un export sin valores llega como columna de objetos)."""
    return pd.api.types.is_numeric_dtype(serie) or bool(serie.isna().all())


def _hallazgos_sensores(sensores):
    """Hallazgos del catalogo de sensores. Devuelve (hallazgos, se_puede_continuar)."""
    out = []
    faltan = _faltantes(sensores, COLUMNAS_SENSORES)
    if faltan:
        return [Hallazgo(ERROR, "E-COLUMNAS-SENSORES", f"sensores no trae las columnas: {', '.join(faltan)}")], False
    if not pd.api.types.is_datetime64_any_dtype(sensores["fecha_adquisicion"]):
        out.append(Hallazgo(ERROR, "E-ADQUISICION-TIPO", "la columna fecha_adquisicion no es de tipo fecha (leer el CSV con parse_dates=['fecha_adquisicion'])"))
    if sensores["sensor_id"].isna().any():
        out.append(Hallazgo(ERROR, "E-CATALOGO-ID-VACIO", f"{int(sensores['sensor_id'].isna().sum())} filas del catalogo sin sensor_id"))
    repetidos = sensores["sensor_id"].dropna()
    for sid in repetidos[repetidos.duplicated()].unique():
        out.append(Hallazgo(ERROR, "E-SENSOR-DUPLICADO", "el sensor esta repetido en el catalogo", sid))
    for _, fila in sensores.drop_duplicates("sensor_id").dropna(subset=["sensor_id"]).iterrows():
        if fila["tipo_sensor"] not in VARIABLES_POR_TIPO:
            out.append(Hallazgo(ERROR, "E-TIPO-SENSOR", f"tipo_sensor {fila['tipo_sensor']!r} desconocido (validos: {', '.join(sorted(VARIABLES_POR_TIPO))})", fila["sensor_id"]))
        if fila["material_a_medir"] not in MATERIALES_VALIDOS:
            out.append(Hallazgo(ADVERTENCIA, "A-MATERIAL", f"material_a_medir {fila['material_a_medir']!r} desconocido (validos: {', '.join(MATERIALES_VALIDOS)})", fila["sensor_id"]))
        if pd.isna(fila["fecha_adquisicion"]):
            out.append(Hallazgo(ADVERTENCIA, "A-ADQUISICION-VACIA", "fecha_adquisicion vacia: el puntaje de edad sera 0", fila["sensor_id"]))
    return out, not any(h.codigo == "E-ADQUISICION-TIPO" for h in out)


def _hallazgos_lecturas_basicas(lecturas):
    """Columnas, tipos y vacios de las lecturas. Devuelve (hallazgos, se_puede_continuar)."""
    faltan = _faltantes(lecturas, COLUMNAS_LECTURAS)
    if faltan:
        return [Hallazgo(ERROR, "E-COLUMNAS-LECTURAS", f"lecturas no trae las columnas: {', '.join(faltan)}")], False
    if not pd.api.types.is_datetime64_any_dtype(lecturas["fecha"]):
        return [Hallazgo(ERROR, "E-FECHA-TIPO", "la columna fecha no es de tipo fecha (leer el CSV con parse_dates=['fecha'])")], False
    out = []
    for columna in (*VARIABLES, "intervalo_medicion"):
        if not _es_numerica(lecturas[columna]):
            malos = int(pd.to_numeric(lecturas[columna], errors="coerce").isna().sum() - lecturas[columna].isna().sum())
            out.append(Hallazgo(ERROR, "E-VALOR-NO-NUMERICO", f"la columna {columna} trae texto en lugar de numeros ({malos} valores no numericos)"))
    if out:
        return out, False
    if lecturas["sensor_id"].isna().any():
        out.append(Hallazgo(ERROR, "E-SENSOR-ID-VACIO", f"{int(lecturas['sensor_id'].isna().sum())} lecturas sin sensor_id"))
    if lecturas["fecha"].isna().any():
        out.append(Hallazgo(ERROR, "E-FECHA-VACIA", f"{int(lecturas['fecha'].isna().sum())} lecturas sin fecha"))
    return out, True


def _zona_horaria(serie_o_ts):
    """None si es naive; el objeto tz si trae zona horaria."""
    return serie_o_ts.dt.tz if hasattr(serie_o_ts, "dt") else serie_o_ts.tzinfo


def _hallazgos_zona_horaria(lecturas, sensores, ahora):
    """Comparar fechas con y sin zona horaria lanza TypeError en pandas: se avisa antes."""
    zonas = {"lecturas.fecha": _zona_horaria(lecturas["fecha"]), "sensores.fecha_adquisicion": _zona_horaria(sensores["fecha_adquisicion"])}
    if ahora is not None:
        zonas["ahora"] = _zona_horaria(ahora)
    if len({z is None for z in zonas.values()}) > 1:
        detalle = ", ".join(f"{k}: {'sin zona' if z is None else 'con zona'}" for k, z in zonas.items())
        return [Hallazgo(ERROR, "E-ZONA-HORARIA", f"se mezclan fechas con y sin zona horaria ({detalle}); usar todas sin zona (hora local America/Bogota)")]
    return []


def _hallazgos_de_un_sensor(datos, fila, ahora):
    """Revisa las lecturas ya ordenadas por fecha de un sensor del catalogo."""
    sid, out = fila["sensor_id"], []
    if datos["fecha"].duplicated().any():
        out.append(Hallazgo(ERROR, "E-LECTURA-DUPLICADA", f"{int(datos['fecha'].duplicated().sum())} lecturas con fecha repetida", sid))
    esperadas = VARIABLES_POR_TIPO.get(fila["tipo_sensor"])
    if esperadas is not None:
        for variable in VARIABLES:
            if variable in esperadas and datos[variable].isna().all():
                out.append(Hallazgo(ADVERTENCIA, "A-VARIABLE-SIEMPRE-VACIA", f"el sensor {fila['tipo_sensor']} debe medir {variable} y nunca la entrega", sid))
            if variable not in esperadas and datos[variable].notna().any():
                out.append(Hallazgo(ADVERTENCIA, "A-VARIABLE-NO-ESPERADA", f"el sensor {fila['tipo_sensor']} no mide {variable} pero la reporta (se ignora; revisar el tipo_sensor)", sid))
    pasos = datos["fecha"].diff().dt.total_seconds().div(60).dropna()
    pasos = pasos[pasos > 0]
    declarado = datos["intervalo_medicion"].dropna()
    if not pasos.empty and not declarado.empty:
        real, dicho = float(pasos.median()), float(declarado.median())
        if abs(dicho - real) / real > TOLERANCIA_INTERVALO:
            out.append(Hallazgo(ADVERTENCIA, "A-INTERVALO-DECLARADO", f"intervalo_medicion declara {dicho:g} min pero las lecturas llegan cada {real:g} min", sid))
    if pd.notna(fila["fecha_adquisicion"]) and datos["fecha"].min() < fila["fecha_adquisicion"]:
        out.append(Hallazgo(ADVERTENCIA, "A-LECTURA-ANTERIOR-A-ADQUISICION", "hay lecturas anteriores a la fecha de adquisicion (el puntaje de edad saldria 100 por error)", sid))
    if ahora is not None:
        dias = (ahora - datos["fecha"].max()).total_seconds() / 86400
        if dias > DIAS_MAXIMOS_SIN_DATOS:
            out.append(Hallazgo(ADVERTENCIA, "A-SENSOR-DESACTUALIZADO", f"la ultima lectura es de hace {dias:.1f} dias: su puntaje refleja datos viejos", sid))
        if dias < 0:
            out.append(Hallazgo(ADVERTENCIA, "A-LECTURA-FUTURA", "hay lecturas posteriores a la fecha de referencia (reloj del sensor mal configurado)", sid))
    return out


def _hallazgos_por_sensor(lecturas, sensores, ahora):
    out = []
    catalogo = sensores.drop_duplicates("sensor_id").dropna(subset=["sensor_id"])
    for _, fila in catalogo.iterrows():
        datos = lecturas[lecturas["sensor_id"] == fila["sensor_id"]].dropna(subset=["fecha"]).sort_values("fecha")
        if datos.empty:
            out.append(Hallazgo(ADVERTENCIA, "A-SIN-LECTURAS", "el sensor esta en el catalogo pero no tiene lecturas", fila["sensor_id"]))
        else:
            out += _hallazgos_de_un_sensor(datos, fila, ahora)
    for sid in sorted(set(lecturas["sensor_id"].dropna()) - set(catalogo["sensor_id"])):
        out.append(Hallazgo(ERROR, "E-LECTURA-HUERFANA", "hay lecturas de un sensor que no esta en el catalogo (sin tipo ni fecha de adquisicion)", sid))
    return out


def validar_datos(lecturas, sensores, ahora=None):
    """Lista de Hallazgo (vacia si todo cumple el contrato). No modifica los DataFrames.
    ahora: fecha de referencia (opcional) para detectar sensores desactualizados y lecturas futuras."""
    hallazgos, sensores_ok = _hallazgos_sensores(sensores)
    basicos, lecturas_ok = _hallazgos_lecturas_basicas(lecturas)
    hallazgos += basicos
    if not (sensores_ok and lecturas_ok):
        return hallazgos
    zona = _hallazgos_zona_horaria(lecturas, sensores, ahora)
    if zona:
        return hallazgos + zona
    return hallazgos + _hallazgos_por_sensor(lecturas, sensores, ahora)
