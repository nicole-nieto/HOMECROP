"""Pruebas de integracion: las funciones de puntaje contra los CSV reales de datos/.

No fijan puntajes exactos (los datos reales van a cambiar); verifican contratos:
rango, tipo, ausencia de errores/warnings y que un dano simulado baje el puntaje.
"""
import math
import time
import warnings

import pandas as pd
import pytest

from rutas_config import RUTA_SENSORES
from src.cargar_variables import cargar_datos_sensor, cargar_sensores
from rutas_config import RUTA_LECTURAS
from src.formula_salud_sensor import salud_sensor, salud_todos_los_sensores
from src.variables_salud import (
    puntaje_std,
    puntaje_edad_sensor,
    puntaje_medidas_imposibles,
    puntaje_porcentaje_NaN,
    puntaje_saltos_imposibles,
)

SENSORES = cargar_sensores(RUTA_SENSORES)
IDS = SENSORES["sensor_id"].tolist()
LIMITES = {"temperatura": (0, 27), "humedad": (0, 100)}
INTERVALO_REAL_MIN = 60  # los CSV traen una lectura por hora (aunque intervalo_medicion diga 10)


def en_rango(valor):
    return isinstance(valor, float) and not math.isnan(valor) and 0 <= valor <= 100


class TestIntegracionDatosReales:

    @pytest.mark.parametrize("sensor_id", IDS)
    @pytest.mark.parametrize("medida", ["temperatura", "humedad"])
    def test_los_tres_puntajes_por_medida_estan_entre_0_y_100(self, sensor_id, medida):
        """Para cada sensor y cada medida, los tres puntajes son float en [0, 100], sin errores ni warnings.
        Entrada: lecturas reales de cada sensor (16 sensores x 2 medidas)
        Esperado: puntaje_medidas_imposibles, puntaje_saltos_imposibles y puntaje_porcentaje_NaN en [0, 100]"""
        datos = cargar_datos_sensor(sensor_id)
        minimo, maximo = LIMITES[medida]
        with warnings.catch_warnings():
            warnings.simplefilter("error")
            assert en_rango(puntaje_medidas_imposibles(datos, minimo, maximo, medida))
            assert en_rango(puntaje_saltos_imposibles(datos, medida, INTERVALO_REAL_MIN))
            assert en_rango(puntaje_porcentaje_NaN(datos, medida))

    @pytest.mark.parametrize("sensor_id", IDS)
    def test_puntaje_de_edad_esta_entre_0_y_100(self, sensor_id):
        """La edad de cada sensor real da un puntaje valido.
        Entrada: fecha_adquisicion del sensor y fecha maxima de sus lecturas
        Esperado: float en [0, 100]"""
        fila = SENSORES[SENSORES["sensor_id"] == sensor_id].iloc[0]
        datos = cargar_datos_sensor(sensor_id)
        assert en_rango(puntaje_edad_sensor(fila["fecha_adquisicion"], datos["fecha"].max()))

    @pytest.mark.parametrize("sensor_id", IDS)
    def test_variable_que_el_sensor_no_mide_puntua_cero_en_nan(self, sensor_id):
        """Un sensor que nunca reporta una variable obtiene 0 en NaN para esa variable.
        Entrada: cada sensor cuya columna temperatura o humedad es 100 % NaN en el CSV
        Esperado: puntaje_porcentaje_NaN == 0 (si el sensor mide ambas variables, la prueba no aplica)"""
        datos = cargar_datos_sensor(sensor_id)
        for medida in ("temperatura", "humedad"):
            if datos[medida].isna().all():
                assert puntaje_porcentaje_NaN(datos, medida) == 0

    def test_dano_simulado_baja_el_puntaje_de_medidas_imposibles(self):
        """Inyectar valores imposibles en las ultimas lecturas de un sensor real baja su puntaje.
        Entrada: S005 original vs S005 con 5 de sus ultimas 30 temperaturas = 99 C (16.7 % > 10 %)
        Esperado: original > danado, y danado == 0"""
        original = cargar_datos_sensor("S005")
        danado = original.sort_values("fecha").copy()
        danado.iloc[-5:, danado.columns.get_loc("temperatura")] = 99.0
        puntaje_original = puntaje_medidas_imposibles(original, 0, 27, "temperatura")
        puntaje_danado = puntaje_medidas_imposibles(danado, 0, 27, "temperatura")
        assert puntaje_original > puntaje_danado
        assert puntaje_danado == 0

    def test_con_datos_horarios_el_chequeo_de_saltos_no_detecta_danos(self):
        """Documenta una limitacion de diseno: el salto maximo crece con el intervalo (1.2 C/min x 60 min = 72 C).
        Entrada: S005 con temperatura alternando 5 y 45 C en sus ultimas 10 lecturas horarias, intervalo_tiempo=60
        Esperado: 100 (ningun salto supera 72 C, asi que no se detecta el dano)
        Nota: si el equipo cambia la regla para datos horarios, esta prueba debe actualizarse."""
        danado = cargar_datos_sensor("S005").sort_values("fecha").copy()
        danado.iloc[-10:, danado.columns.get_loc("temperatura")] = [5.0, 45.0] * 5
        assert puntaje_saltos_imposibles(danado, "temperatura", INTERVALO_REAL_MIN) == 100

    @pytest.mark.parametrize("sensor_id", IDS)
    def test_salud_de_cada_sensor_esta_entre_0_y_100(self, sensor_id):
        """La formula final da un float valido para cada sensor real, sin warnings.
        Entrada: lecturas reales y fila de sensores.csv de cada uno de los 16 sensores
        Esperado: salud float en [0, 100] y 5 componentes en [0, 100]"""
        fila = SENSORES[SENSORES["sensor_id"] == sensor_id].iloc[0]
        with warnings.catch_warnings():
            warnings.simplefilter("error")
            r = salud_sensor(cargar_datos_sensor(sensor_id), fila)
        assert en_rango(r["salud"])
        assert len(r["componentes"]) == 5 and all(en_rango(v) for v in r["componentes"].values())

    def test_sensores_de_una_sola_variable_no_son_castigados_por_la_otra(self):
        """Los sensores solo de temperatura/humedad (con la otra columna vacia en el CSV) no deben quedar en 0 por NaN.
        Entrada: sensores con tipo_sensor temperatura o humedad (S007-S014)
        Esperado: componente porcentaje_nan > 50 en todos"""
        solo_una = SENSORES[SENSORES["tipo_sensor"].isin(["temperatura", "humedad"])]
        assert len(solo_una) > 0
        for _, fila in solo_una.iterrows():
            r = salud_sensor(cargar_datos_sensor(fila["sensor_id"]), fila)
            assert r["componentes"]["porcentaje_nan"] > 50, fila["sensor_id"]

    def test_sensor_con_valores_imposibles_tiene_menos_salud_que_uno_sano(self):
        """S013 reporta humedades de -6 % y 107 %; S005 es estable y nuevo.
        Entrada: salud de S013 y de S005
        Esperado: S013 < S005 y S013 con medidas_imposibles = 0"""
        def salud(sid):
            return salud_sensor(cargar_datos_sensor(sid), SENSORES[SENSORES["sensor_id"] == sid].iloc[0])
        sano, malo = salud("S005"), salud("S013")
        assert malo["salud"] < sano["salud"]
        assert malo["componentes"]["medidas_imposibles"] == 0

    def test_sensores_congelados_puntuan_cero_en_ruido(self):
        """S003 (humedad) y S008 (temperatura) repiten exactamente el mismo valor en sus ultimas 30 lecturas.
        Entrada: puntaje_std de S003 humedad y de S008 temperatura
        Esperado: 0 en ambos"""
        assert puntaje_std(cargar_datos_sensor("S003"), "humedad") == 0
        assert puntaje_std(cargar_datos_sensor("S008"), "temperatura") == 0

    def test_salud_de_todos_los_sensores_trae_una_fila_por_sensor(self):
        """La tabla que consumira el dashboard cubre los 16 sensores.
        Entrada: lecturas.csv y sensores.csv completos
        Esperado: 16 filas, sensor_id unicos y salud en [0, 100]"""
        lecturas = pd.read_csv(RUTA_LECTURAS, parse_dates=["fecha"], date_format="%m/%d/%Y %H:%M")
        tabla = salud_todos_los_sensores(lecturas, SENSORES)
        assert len(tabla) == 16 and tabla["sensor_id"].is_unique
        assert all(en_rango(float(v)) for v in tabla["salud"])

    def test_saltos_con_intervalo_inferido_funcionan_en_datos_reales(self):
        """Con datos reales horarios, sin pasar intervalo, los pares si se evaluan (el default viejo los descartaba).
        Entrada: S005 temperatura sin intervalo_tiempo
        Esperado: 100 (sensor sano)"""
        assert puntaje_saltos_imposibles(cargar_datos_sensor("S005"), "temperatura") == 100

    def test_salud_de_los_16_sensores_se_calcula_en_menos_de_2_segundos(self):
        """El calculo completo de la tabla de salud no debe volverse lento (el dashboard lo pide al cargar).
        Entrada: lecturas.csv completo (16 sensores x 840 lecturas = 13 440 filas) y sensores.csv
        Esperado: salud_todos_los_sensores termina en menos de 2 s (medido en desarrollo: ~0.2 s)"""
        lecturas = pd.read_csv(RUTA_LECTURAS, parse_dates=["fecha"], date_format="%m/%d/%Y %H:%M")
        inicio = time.perf_counter()
        salud_todos_los_sensores(lecturas, SENSORES)
        assert time.perf_counter() - inicio < 2
