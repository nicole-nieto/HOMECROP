import pandas as pd
import pytest

from src.variables_salud import datos_ultimos_lecturas


class TestDatosUltimasLecturas:

    def test_devuelve_las_n_mas_recientes(self, crear_df):
        """Devuelve solo las n lecturas mas recientes.
        Entrada: 10 lecturas cada 10 min (08:00 a 09:30), n=3
        Esperado: 3 filas, de 09:10 a 09:30"""
        resultado = datos_ultimos_lecturas(3, crear_df([20.0] * 10))
        assert len(resultado) == 3
        assert resultado["fecha"].iloc[0] == pd.Timestamp("2026-11-23 09:10")
        assert resultado["fecha"].iloc[-1] == pd.Timestamp("2026-11-23 09:30")

    def test_ordena_por_fecha_ascendente(self, crear_df):
        """Aunque el DataFrame llegue desordenado, el resultado sale ordenado por fecha.
        Entrada: 10 lecturas mezcladas al azar, n=10
        Esperado: columna fecha monotona creciente"""
        desordenado = crear_df([20.0] * 10).sample(frac=1, random_state=0)
        resultado = datos_ultimos_lecturas(10, desordenado)
        assert resultado["fecha"].is_monotonic_increasing

    def test_n_mayor_que_las_filas_devuelve_todo(self, crear_df):
        """Pedir mas lecturas de las que existen no falla.
        Entrada: 10 lecturas, n=50
        Esperado: 10 filas"""
        assert len(datos_ultimos_lecturas(50, crear_df([20.0] * 10))) == 10

    def test_n_cero_devuelve_vacio(self, crear_df):
        """Pedir 0 lecturas devuelve un DataFrame vacio.
        Entrada: 10 lecturas, n=0
        Esperado: 0 filas"""
        assert len(datos_ultimos_lecturas(0, crear_df([20.0] * 10))) == 0

    def test_no_modifica_el_dataframe_original(self, crear_df):
        """La funcion no altera el DataFrame que recibe.
        Entrada: 10 lecturas desordenadas, n=3
        Esperado: el original conserva su orden y sus 10 filas"""
        original = crear_df([20.0] * 10).sample(frac=1, random_state=0)
        copia = original.copy()
        datos_ultimos_lecturas(3, original)
        pd.testing.assert_frame_equal(original, copia)

    def test_n_negativo_lanza_error(self, crear_df):
        """Un n negativo no tiene sentido; tail(-n) devolveria todo menos las primeras n filas sin avisar.
        Entrada: datos_ultimos_lecturas(-5, df) con 10 lecturas
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            datos_ultimos_lecturas(-5, crear_df([20.0] * 10))

    def test_dataframe_vacio_devuelve_vacio(self, crear_df):
        """Sin lecturas no hay ultimas lecturas.
        Entrada: DataFrame con las columnas pero sin filas
        Esperado: DataFrame vacio, sin error"""
        assert datos_ultimos_lecturas(30, crear_df([20.0]).iloc[0:0]).empty
