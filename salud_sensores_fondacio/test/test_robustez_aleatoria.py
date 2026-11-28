import warnings

import numpy as np
import pandas as pd

from src.formula_salud_sensor import VARIABLES_POR_TIPO, salud_sensor
from src.variables_salud import (
    LIMITE_HUMEDAD,
    LIMITE_TEMPERATURA,
    puntaje_edad_sensor,
    puntaje_medidas_imposibles,
    puntaje_porcentaje_NaN,
    puntaje_saltos_imposibles,
    puntaje_std,
)

# Pruebas de robustez: datos generados al azar (semilla fija, asi que son repetibles) con valores extremos, infinitos,
# vacios, filas desordenadas y huecos. Comprueban propiedades que deben cumplirse SIEMPRE, no casos escogidos a mano.
CASOS = 60
LIMITES = {"temperatura": LIMITE_TEMPERATURA, "humedad": LIMITE_HUMEDAD}


def generar(semilla, con_nan=True, con_extremos=True, desordenar=True):
    rng = np.random.default_rng(semilla)
    n = int(rng.integers(0, 90))
    intervalo = int(rng.choice([1, 5, 10, 30, 60, 120]))
    pasos = rng.integers(1, 4, n) * intervalo
    fechas = pd.Timestamp("2026-11-01") + pd.to_timedelta(np.cumsum(pasos), unit="m")   # estrictamente crecientes
    datos = {"fecha": fechas}
    for medida, base in (("temperatura", 15.0), ("humedad", 60.0)):
        v = base + np.cumsum(rng.normal(0, 0.5, n))
        if con_extremos:
            malos = rng.random(n) < 0.06
            v[malos] = rng.choice([-999.0, 999.0, np.inf, -np.inf], malos.sum())
        if con_nan:
            v[rng.random(n) < 0.12] = np.nan
        datos[medida] = v
    df = pd.DataFrame(datos)
    return df.sample(frac=1, random_state=semilla) if desordenar else df


def todos_los_puntajes(df, medida):
    return {
        "imposibles": puntaje_medidas_imposibles(df, *LIMITES[medida], medida),
        "saltos": puntaje_saltos_imposibles(df, medida),
        "nan": puntaje_porcentaje_NaN(df, medida),
        "std": puntaje_std(df, medida),
    }


class TestRobustezAleatoria:

    def test_ningun_puntaje_sale_de_0_a_100_con_datos_aleatorios(self):
        """Ningun dato raro (infinitos, extremos, vacios, desorden, huecos, 0 a 89 filas) puede producir un puntaje invalido.
        Entrada: 60 DataFrames aleatorios (semilla fija) evaluados con las 4 funciones y las 2 variables, con advertencias convertidas en error
        Esperado: todo resultado es float, no es NaN y esta entre 0 y 100; no hay excepciones ni advertencias"""
        with warnings.catch_warnings():
            warnings.simplefilter("error")
            for semilla in range(CASOS):
                df = generar(semilla)
                for medida in ("temperatura", "humedad"):
                    for nombre, valor in todos_los_puntajes(df, medida).items():
                        assert isinstance(valor, float), (semilla, medida, nombre, valor)
                        assert 0 <= valor <= 100, (semilla, medida, nombre, valor)

    def test_la_salud_siempre_esta_entre_0_y_100_con_datos_aleatorios(self):
        """La salud consolidada tambien resiste datos raros, para cualquier tipo de sensor.
        Entrada: 60 DataFrames aleatorios y un tipo de sensor rotando entre hibrido, temperatura y humedad
        Esperado: salud float finita entre 0 y 100 y cada componente entre 0 y 100"""
        tipos = list(VARIABLES_POR_TIPO)
        with warnings.catch_warnings():
            warnings.simplefilter("error")
            for semilla in range(CASOS):
                info = {"tipo_sensor": tipos[semilla % 3], "fecha_adquisicion": pd.Timestamp("2025-06-01")}
                r = salud_sensor(generar(semilla), info)
                assert isinstance(r["salud"], float) and np.isfinite(r["salud"]) and 0 <= r["salud"] <= 100, (semilla, r)
                assert all(0 <= v <= 100 for v in r["componentes"].values()), (semilla, r)

    def test_el_orden_de_las_filas_no_cambia_el_resultado(self):
        """Los datos pueden llegar en cualquier orden: las funciones ordenan por fecha.
        Entrada: 60 DataFrames aleatorios, cada uno ordenado por fecha y en orden aleatorio
        Esperado: los cuatro puntajes de cada variable son iguales en ambos ordenes"""
        for semilla in range(CASOS):
            desordenado = generar(semilla)
            ordenado = desordenado.sort_values("fecha")
            for medida in ("temperatura", "humedad"):
                assert todos_los_puntajes(desordenado, medida) == todos_los_puntajes(ordenado, medida), (semilla, medida)

    def test_calcular_dos_veces_da_lo_mismo(self):
        """El calculo es determinista y no deja estado entre llamadas.
        Entrada: 60 DataFrames aleatorios evaluados dos veces seguidas
        Esperado: resultados identicos"""
        for semilla in range(CASOS):
            df = generar(semilla)
            assert todos_los_puntajes(df, "temperatura") == todos_los_puntajes(df, "temperatura"), semilla

    def test_lecturas_mas_viejas_que_la_ventana_no_cambian_el_puntaje(self):
        """Solo importan las ultimas N lecturas: agregar historia antigua no debe alterar el estado actual.
        Entrada: DataFrames aleatorios sin vacios; se les antepone una semana de lecturas muy malas (999 C) y se comparan los puntajes
        Esperado: los cuatro puntajes son iguales con y sin ese historial antiguo (siempre que haya 30 lecturas recientes)"""
        comparados = 0
        for semilla in range(CASOS):
            df = generar(semilla, con_nan=False, desordenar=False)
            if len(df) < 30:
                continue
            viejas = pd.DataFrame({"fecha": pd.date_range(end="2026-10-30", periods=40, freq="h"),
                                   "temperatura": 999.0, "humedad": -999.0})
            con_historia = pd.concat([viejas, df], ignore_index=True)
            for medida in ("temperatura", "humedad"):
                assert todos_los_puntajes(con_historia, medida) == todos_los_puntajes(df, medida), (semilla, medida)
            comparados += 1
        assert comparados >= 10   # la prueba no puede pasar "en vacio"

    def test_mas_valores_imposibles_nunca_suben_el_puntaje(self):
        """Propiedad de monotonia: empeorar los datos no puede mejorar la nota.
        Entrada: DataFrames aleatorios; se reemplazan lecturas validas de las ultimas 30 por 999 C, de a una, y se mide cada vez
        Esperado: el puntaje de medidas imposibles nunca sube"""
        comparados = 0
        for semilla in range(CASOS):
            df = generar(semilla, con_nan=False, con_extremos=False, desordenar=False)
            if len(df) < 5:
                continue
            anterior = puntaje_medidas_imposibles(df, *LIMITE_TEMPERATURA, "temperatura")
            for i in df.index[-30:]:
                df.loc[i, "temperatura"] = 999.0
                actual = puntaje_medidas_imposibles(df, *LIMITE_TEMPERATURA, "temperatura")
                assert actual <= anterior + 1e-9, (semilla, i, anterior, actual)
                anterior = actual
            comparados += 1
        assert comparados >= 10

    def test_mas_vacios_nunca_suben_el_puntaje_de_vacios(self):
        """Propiedad de monotonia para los vacios.
        Entrada: DataFrames aleatorios; se vacian temperaturas de las ultimas 30 lecturas de a una y se mide cada vez
        Esperado: el puntaje de porcentaje de vacios nunca sube"""
        comparados = 0
        for semilla in range(CASOS):
            df = generar(semilla, con_nan=False, con_extremos=False, desordenar=False)
            if len(df) < 5:
                continue
            anterior = puntaje_porcentaje_NaN(df, "temperatura")
            for i in df.index[-30:]:
                df.loc[i, "temperatura"] = np.nan
                actual = puntaje_porcentaje_NaN(df, "temperatura")
                assert actual <= anterior + 1e-9, (semilla, i, anterior, actual)
                anterior = actual
            comparados += 1
        assert comparados >= 10

    def test_un_sensor_mas_viejo_nunca_puntua_mejor_en_edad(self):
        """Propiedad de monotonia para la edad en todo el rango, incluidos los bordes de la curva.
        Entrada: edades de 0 a 8 anios en pasos de 7 dias
        Esperado: el puntaje nunca sube al envejecer y siempre esta entre 0 y 100"""
        inicio = pd.Timestamp("2020-01-01")
        puntajes = [puntaje_edad_sensor(inicio, inicio + pd.Timedelta(days=d)) for d in range(0, 8 * 366, 7)]
        assert all(0 <= p <= 100 for p in puntajes)
        assert all(b <= a + 1e-9 for a, b in zip(puntajes, puntajes[1:]))

    def test_la_salud_es_una_media_ponderada_de_sus_componentes(self):
        """La salud nunca puede estar por encima del mejor componente ni por debajo del peor.
        Entrada: DataFrames aleatorios con pesos por defecto
        Esperado: min(componentes) <= salud <= max(componentes)"""
        for semilla in range(CASOS):
            info = {"tipo_sensor": "hibrido", "fecha_adquisicion": pd.Timestamp("2025-01-01")}
            r = salud_sensor(generar(semilla), info)
            c = list(r["componentes"].values())
            assert min(c) - 1e-9 <= r["salud"] <= max(c) + 1e-9, (semilla, r)
