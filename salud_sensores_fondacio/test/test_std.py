import warnings

import pandas as pd
import pytest

from src.variables_salud import puntaje_std

# Regla (provisional): ruido = desviacion estandar de los saltos entre lecturas consecutivas (ultimas n, sin NaN).
# Puntaje = max(0, 1 - std/umbral) * 100; umbral temperatura 5 C, humedad 15 %.
# Sensor congelado (>= 5 lecturas validas identicas) -> 0. Menos de 2 lecturas validas -> 0.


class TestStd:

    def test_saltos_constantes_no_son_ruido(self, crear_df):
        """Una tendencia lineal perfecta (todos los saltos iguales) tiene desviacion de saltos 0.
        Entrada: 10 temperaturas 20.0, 20.5, 21.0 ... (sube 0.5 C por lectura)
        Esperado: 100"""
        assert puntaje_std(crear_df([20 + 0.5 * i for i in range(10)]), "temperatura") == pytest.approx(100)

    def test_ruido_moderado_baja_el_puntaje(self, crear_df):
        """Saltos que alternan +1 y -1 tienen desviacion 1.
        Entrada: temperaturas 20, 21, 20, 21 ... 20 (11 lecturas, 10 saltos: 5 de +1 y 5 de -1)
        Esperado: 80 (1 - 1/5)"""
        assert puntaje_std(crear_df([20.0, 21.0] * 5 + [20.0]), "temperatura") == pytest.approx(80)

    def test_ruido_igual_al_umbral_da_cero(self, crear_df):
        """Con desviacion igual al umbral (5 C) el puntaje es 0.
        Entrada: temperaturas 20, 30, 20, 30 ... (saltos +10/-10, desviacion 10)
        Esperado: 0 (no negativo)"""
        assert puntaje_std(crear_df([20.0, 30.0] * 5), "temperatura") == 0

    def test_umbral_de_humedad_es_mayor_que_el_de_temperatura(self, crear_df):
        """El mismo ruido de 1 unidad pesa menos en humedad (umbral 15) que en temperatura (umbral 5).
        Entrada: humedades 70, 71, 70, 71 ... 70 (11 lecturas, saltos +1/-1)
        Esperado: 93.33 (1 - 1/15)"""
        df = crear_df([20.0] * 11, humedades=[70.0, 71.0] * 5 + [70.0])
        assert puntaje_std(df, "humedad") == pytest.approx(100 * (1 - 1 / 15))

    def test_umbral_personalizado(self, crear_df):
        """Se puede pasar un umbral distinto al de la regla.
        Entrada: temperaturas 20, 21, 20, 21 ... 20 (11 lecturas) con umbral=2
        Esperado: 50 (1 - 1/2)"""
        assert puntaje_std(crear_df([20.0, 21.0] * 5 + [20.0]), "temperatura", umbral=2) == pytest.approx(50)

    def test_sensor_congelado_da_cero(self, crear_df):
        """Un sensor que repite exactamente el mismo valor esta atascado, no es 'sin ruido'.
        Entrada: 10 temperaturas iguales (12.5)
        Esperado: 0"""
        assert puntaje_std(crear_df([12.5] * 10), "temperatura") == 0

    def test_pocas_lecturas_identicas_no_se_consideran_congeladas(self, crear_df):
        """Con menos de 5 lecturas validas no hay evidencia para decir que esta congelado.
        Entrada: 4 temperaturas iguales (20.0)
        Esperado: 100"""
        assert puntaje_std(crear_df([20.0] * 4), "temperatura") == 100

    def test_una_sola_lectura_da_cero(self, crear_df):
        """Con una lectura no hay saltos que medir.
        Entrada: 1 temperatura
        Esperado: 0"""
        assert puntaje_std(crear_df([20.0]), "temperatura") == 0

    def test_dataframe_vacio_da_cero(self, crear_df):
        """Sin lecturas no hay evidencia de salud.
        Entrada: DataFrame con columnas pero sin filas
        Esperado: 0 (sin error)"""
        assert puntaje_std(crear_df([20.0]).iloc[0:0], "temperatura") == 0

    def test_ignora_los_nan(self, crear_df, nan):
        """Los vacios no cuentan como ruido (los castiga el puntaje de NaN).
        Entrada: 20, NaN, 21, NaN, 20, 21, 20, 21, 20 (entre validas: saltos +1/-1 balanceados)
        Esperado: 80"""
        assert puntaje_std(crear_df([20.0, nan, 21.0, nan, 20.0, 21.0, 20.0, 21.0, 20.0]), "temperatura") == pytest.approx(80)

    def test_todo_nan_da_cero(self, crear_df, nan):
        """Una medida sin ningun dato no tiene ruido medible.
        Entrada: 10 temperaturas NaN
        Esperado: 0"""
        assert puntaje_std(crear_df([nan] * 10), "temperatura") == 0

    def test_solo_evalua_las_ultimas_n_lecturas(self, crear_df):
        """Ruido viejo (fuera de las ultimas n) no cuenta.
        Entrada: 10 lecturas que alternan 0 y 40 C seguidas de 30 lecturas estables con tendencia; lecturas=30
        Esperado: 100"""
        df = crear_df([0.0, 40.0] * 5 + [20 + 0.1 * i for i in range(30)])
        assert puntaje_std(df, "temperatura", lecturas=30) == pytest.approx(100)

    def test_datos_desordenados_se_ordenan_por_fecha(self, crear_df):
        """El resultado no depende del orden de las filas.
        Entrada: las filas de una tendencia lineal perfecta en orden invertido
        Esperado: 100"""
        df = crear_df([20 + 0.5 * i for i in range(10)]).iloc[::-1]
        assert puntaje_std(df, "temperatura") == pytest.approx(100)

    def test_devuelve_float_entre_0_y_100(self, crear_df):
        """El resultado es un float nativo dentro del rango.
        Entrada: 10 temperaturas con ruido aleatorio razonable
        Esperado: float en [0, 100]"""
        r = puntaje_std(crear_df([20.0, 20.4, 19.8, 20.9, 20.1, 19.5, 20.2, 20.6, 19.9, 20.3]), "temperatura")
        assert isinstance(r, float) and 0 <= r <= 100

    def test_sin_columna_de_la_medida_lanza_keyerror(self, crear_df):
        """Pedir una medida que no existe es un error de uso, no un puntaje.
        Entrada: DataFrame sin la columna 'presion', medida='presion'
        Esperado: KeyError"""
        with pytest.raises(KeyError):
            puntaje_std(crear_df([20.0] * 10), "presion", umbral=1)

    @pytest.mark.parametrize("umbral", [0, -1])
    def test_umbral_no_positivo_lanza_error(self, crear_df, umbral):
        """Un umbral de 0 o negativo no es una regla valida (antes lanzaba ZeroDivisionError).
        Entrada: umbral = 0 y -1
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            puntaje_std(crear_df([20.0, 20.5, 20.1, 20.6, 20.2, 20.7]), "temperatura", umbral=umbral)

    def test_los_infinitos_se_tratan_como_vacios(self, crear_df):
        """Un infinito no es una medida: se descarta igual que un NaN, sin advertencias de numpy.
        Entrada: las mismas lecturas con y sin un +inf intercalado, advertencias convertidas en error
        Esperado: puntajes iguales"""
        base = [20.0, 20.4, 20.1, 20.7, 20.3, 20.8]
        con_inf = base[:3] + [float("inf")] + base[3:]
        with warnings.catch_warnings():
            warnings.simplefilter("error")
            assert puntaje_std(crear_df(con_inf), "temperatura") == pytest.approx(puntaje_std(crear_df(base), "temperatura"))

    def test_el_limite_de_congelado_es_inclusivo(self, crear_df):
        """Con exactamente 5 lecturas identicas ya se considera congelado (el limite es inclusivo).
        Entrada: 5 lecturas de 20.0 y 4 lecturas de 20.0
        Esperado: 0 con 5; con 4 no aplica la regla de congelado (saltos de 0 -> 100)"""
        assert puntaje_std(crear_df([20.0] * 5), "temperatura") == 0
        assert puntaje_std(crear_df([20.0] * 4), "temperatura") == 100

    def test_la_ventana_se_cuenta_en_lecturas_no_en_validas(self, crear_df, nan):
        """Las ultimas N filas se toman antes de quitar los vacios.
        Entrada: 10 filas con las 5 ultimas vacias y lecturas = 5
        Esperado: 0 (no queda ninguna lectura valida en la ventana)"""
        df = crear_df([20.0, 20.4, 20.1, 20.7, 20.3] + [nan] * 5)
        assert puntaje_std(df, "temperatura", lecturas=5) == 0
