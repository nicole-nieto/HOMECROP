import pandas as pd
import pytest

from src.variables_salud import puntaje_porcentaje_NaN

# Regla: error maximo permitido 30 % de valores vacios -> puntaje 0.


class TestPorcentajeNaN:

    def test_sin_valores_vacios_da_100(self, crear_df):
        """Ninguna lectura vacia es puntaje perfecto.
        Entrada: 10 temperaturas validas
        Esperado: 100"""
        assert puntaje_porcentaje_NaN(crear_df([20.0] * 10), "temperatura") == 100

    def test_treinta_por_ciento_vacios_da_cero(self, crear_df, nan):
        """Con el umbral maximo (30 %) el puntaje es 0.
        Entrada: 10 temperaturas, 3 NaN
        Esperado: 0"""
        assert puntaje_porcentaje_NaN(crear_df([nan] * 3 + [20.0] * 7), "temperatura") == 0

    def test_quince_por_ciento_vacios_da_50(self, crear_df, nan):
        """La mitad del umbral (15 %) deja el puntaje en 50.
        Entrada: 20 temperaturas, 3 NaN (15 %)
        Esperado: 50 (1 - 0.15/0.30)"""
        assert puntaje_porcentaje_NaN(crear_df([nan] * 3 + [20.0] * 17), "temperatura") == pytest.approx(50)

    def test_todo_vacio_da_cero(self, crear_df, nan):
        """Un sensor que no entrega nada tiene 0.
        Entrada: 10 temperaturas todas NaN
        Esperado: 0"""
        assert puntaje_porcentaje_NaN(crear_df([nan] * 10), "temperatura") == 0

    def test_puntaje_nunca_es_negativo(self, crear_df, nan):
        """Mas del umbral no produce puntaje negativo.
        Entrada: 10 temperaturas, 8 NaN (80 %)
        Esperado: 0"""
        assert puntaje_porcentaje_NaN(crear_df([nan] * 8 + [20.0] * 2), "temperatura") == 0

    def test_evalua_la_medida_pedida(self, crear_df, nan):
        """Temperatura y humedad se miden por separado.
        Entrada: temperatura toda NaN, humedad completa
        Esperado: humedad = 100, temperatura = 0"""
        df = crear_df([nan] * 10, humedades=[70.0] * 10)
        assert puntaje_porcentaje_NaN(df, "humedad") == 100
        assert puntaje_porcentaje_NaN(df, "temperatura") == 0

    def test_solo_cuenta_las_ultimas_n_lecturas(self, crear_df, nan):
        """Los vacios viejos (fuera de las ultimas n) no afectan.
        Entrada: 40 lecturas; las 10 primeras NaN y las 30 ultimas validas; lecturas=30
        Esperado: 100"""
        df = crear_df([nan] * 10 + [20.0] * 30)
        assert puntaje_porcentaje_NaN(df, "temperatura", lecturas=30) == 100

    def test_funciona_sin_columna_sensor_id(self, crear_df):
        """REGRESION: la funcion imprimia sensor_id y fallaba si el DataFrame no la traia.
        Entrada: DataFrame solo con fecha, temperatura y humedad
        Esperado: 100 (sin KeyError)"""
        df = crear_df([20.0] * 10).drop(columns=["sensor_id"])
        assert puntaje_porcentaje_NaN(df, "temperatura") == 100

    def test_dataframe_vacio_da_cero_sin_error(self, crear_df):
        """REGRESION: con 0 filas fallaba con IndexError.
        Entrada: DataFrame con 0 filas
        Esperado: 0"""
        df = crear_df([]).astype({"temperatura": float})
        assert puntaje_porcentaje_NaN(df, "temperatura") == 0

    def test_devuelve_float_entre_0_y_100(self, crear_df, nan):
        """El puntaje siempre es un float entre 0 y 100.
        Entrada: 10 lecturas con 1 NaN
        Esperado: float en [0, 100]"""
        puntaje = puntaje_porcentaje_NaN(crear_df([nan] + [20.0] * 9), "temperatura")
        assert isinstance(puntaje, float) and 0 <= puntaje <= 100

    def test_medida_inexistente_lanza_keyerror(self, crear_df):
        """Pedir una columna que no existe es un error claro.
        Entrada: medida="presion"
        Esperado: KeyError"""
        with pytest.raises(KeyError):
            puntaje_porcentaje_NaN(crear_df([20.0] * 5), "presion")

    def test_infinito_no_cuenta_como_vacio(self, crear_df):
        """Un infinito es un valor (imposible), no un vacio: lo castiga otro puntaje.
        Entrada: 10 lecturas con 2 temperaturas infinitas
        Esperado: 100"""
        assert puntaje_porcentaje_NaN(crear_df([20.0] * 8 + [float("inf"), float("-inf")]), "temperatura") == 100
