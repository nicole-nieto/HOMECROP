import numpy as np
import pytest

from src.variables_salud import puntaje_medidas_imposibles

# Limites usados en las pruebas (la funcion los recibe por parametro).
# Temperatura: 0 a 27 C (acordado en la reunion, aun por confirmar). Humedad: 0 a 100 %.
T_MIN, T_MAX = 0, 27
H_MIN, H_MAX = 0, 100


class TestMedidasImposibles:

    def test_todas_las_medidas_validas_da_100(self, crear_df):
        """Sin medidas imposibles el puntaje es perfecto.
        Entrada: 10 temperaturas entre 20 y 21 C, limites 0-27
        Esperado: 100"""
        df = crear_df([20.0, 20.1, 20.2, 20.1, 20.0, 20.2, 20.3, 20.2, 20.1, 20.0])
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == 100

    def test_diez_por_ciento_imposibles_da_cero(self, crear_df):
        """Con el umbral de error maximo (10 %) el puntaje es 0.
        Entrada: 10 temperaturas, 1 de ellas = 99 C (10 % imposibles)
        Esperado: 0"""
        df = crear_df([20.0] * 9 + [99.0])
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == 0

    def test_mas_del_umbral_no_da_negativo(self, crear_df):
        """El puntaje nunca baja de 0 (el max(0, ...) de la formula).
        Entrada: 10 temperaturas, 5 imposibles (50 %)
        Esperado: 0 (no negativo)"""
        df = crear_df([20.0] * 5 + [99.0] * 5)
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == 0

    def test_error_intermedio_da_puntaje_proporcional(self, crear_df):
        """Error por debajo del umbral baja el puntaje de forma proporcional.
        Entrada: 20 temperaturas, 1 imposible (5 % de error, la mitad del umbral 10 %)
        Esperado: 50 (1 - 0.05/0.10 = 0.5 -> 50)"""
        df = crear_df([20.0] * 19 + [99.0])
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == pytest.approx(50)

    def test_valores_en_el_limite_exacto_son_validos(self, crear_df):
        """Los valores iguales al limite inferior o superior NO son imposibles.
        Entrada: 10 temperaturas, una = 0 y otra = 27 (los limites)
        Esperado: 100"""
        df = crear_df([0.0, 27.0] + [20.0] * 8)
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == 100

    def test_temperatura_bajo_el_limite_inferior_es_imposible(self, crear_df):
        """Una temperatura menor al limite inferior cuenta como imposible.
        Entrada: 10 temperaturas, una = -40 C (10 % imposibles)
        Esperado: 0"""
        df = crear_df([20.0] * 9 + [-40.0])
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == 0

    def test_humedad_fuera_de_0_a_100_es_imposible(self, crear_df):
        """La humedad se evalua con sus propios limites (0-100).
        Entrada: 10 humedades, una = 120 %
        Esperado: 0"""
        df = crear_df([20.0] * 10, humedades=[70.0] * 9 + [120.0])
        assert puntaje_medidas_imposibles(df, H_MIN, H_MAX, "humedad") == 0

    def test_humedad_en_extremos_validos_da_100(self, crear_df):
        """0 % y 100 % de humedad son valores posibles.
        Entrada: 10 humedades, una = 0 y otra = 100
        Esperado: 100"""
        df = crear_df([20.0] * 10, humedades=[0.0, 100.0] + [70.0] * 8)
        assert puntaje_medidas_imposibles(df, H_MIN, H_MAX, "humedad") == 100

    def test_los_nan_no_cuentan_como_imposibles(self, crear_df, nan):
        """Los valores vacios los castiga puntaje_porcentaje_NaN, no esta funcion.
        Entrada: 10 temperaturas, 3 son NaN y el resto validas
        Esperado: 100"""
        df = crear_df([20.0, nan, 20.0, nan, 20.0, nan, 20.0, 20.0, 20.0, 20.0])
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == 100

    def test_solo_evalua_las_ultimas_n_lecturas(self, crear_df):
        """Un dano viejo (fuera de las ultimas n) no afecta el puntaje.
        Entrada: 40 lecturas; las 10 primeras = 99 C y las 30 ultimas = 20 C; lecturas=30
        Esperado: 100"""
        df = crear_df([99.0] * 10 + [20.0] * 30)
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura", lecturas=30) == 100

    def test_el_porcentaje_se_calcula_sobre_las_ultimas_n_no_sobre_todo_el_historial(self, crear_df):
        """REGRESION del bug corregido: el denominador debia ser las ultimas n lecturas, no todo el historial.
        Entrada: 100 lecturas buenas + 3 imposibles al final; lecturas=30 (3/30 = 10 % de error)
        Esperado: 0 (antes daba ~70.9 por dividir entre 103)"""
        df = crear_df([20.0] * 100 + [99.0] * 3)
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura", lecturas=30) == 0

    def test_devuelve_escala_0_a_100(self, crear_df):
        """REGRESION: la funcion devolvia 0-1 mientras las demas devuelven 0-100.
        Entrada: DataFrame sano
        Esperado: 100 (no 1.0)"""
        df = crear_df([20.0] * 10)
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") > 1

    def test_dataframe_vacio_da_cero_sin_error(self, crear_df):
        """Sin lecturas no hay evidencia de salud: puntaje 0 y no se cae.
        Entrada: DataFrame con 0 filas
        Esperado: 0 (antes lanzaba ZeroDivisionError)"""
        df = crear_df([]).astype({"temperatura": float})
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == 0

    def test_funciona_sin_columna_sensor_id(self, crear_df):
        """La funcion no depende de la columna sensor_id.
        Entrada: DataFrame solo con fecha, temperatura y humedad
        Esperado: 100"""
        df = crear_df([20.0] * 10).drop(columns=["sensor_id"])
        assert puntaje_medidas_imposibles(df, T_MIN, T_MAX, "temperatura") == 100

    def test_medida_inexistente_lanza_keyerror(self, crear_df):
        """Pedir una columna que no existe es un error claro, no un puntaje silencioso.
        Entrada: medida="presion"
        Esperado: KeyError"""
        with pytest.raises(KeyError):
            puntaje_medidas_imposibles(crear_df([20.0] * 10), T_MIN, T_MAX, "presion")

    def test_limites_invertidos_lanzan_error(self, crear_df):
        """Un limite inferior mayor que el superior es un error de configuracion, no 'todo imposible'.
        Entrada: limites (27, 0) con lecturas normales
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            puntaje_medidas_imposibles(crear_df([20.0] * 10), 27, 0, "temperatura")

    def test_limites_iguales_solo_aceptan_ese_valor(self, crear_df):
        """Con limite inferior = superior solo es valido ese valor exacto.
        Entrada: limites (20, 20) y 10 lecturas de 20.0
        Esperado: 100"""
        assert puntaje_medidas_imposibles(crear_df([20.0] * 10), 20, 20, "temperatura") == 100

    def test_infinito_cuenta_como_imposible(self, crear_df):
        """Un valor infinito (error de lectura) esta fuera de cualquier limite.
        Entrada: 10 lecturas con una temperatura +inf y otra -inf (20 %)
        Esperado: 0"""
        temps = [20.0] * 8 + [float("inf"), float("-inf")]
        assert puntaje_medidas_imposibles(crear_df(temps), 0, 27, "temperatura") == 0

    def test_los_nan_cuentan_en_el_denominador(self, crear_df, nan):
        """Los vacios no son imposibles, pero si son lecturas evaluadas: diluyen el porcentaje (los castiga el puntaje de vacios).
        Entrada: 20 lecturas: 1 imposible (85 C), 9 vacias y 10 validas
        Esperado: error 1/20 = 5 % -> puntaje 50"""
        temps = [85.0] + [nan] * 9 + [20.0] * 10
        assert puntaje_medidas_imposibles(crear_df(temps), 0, 27, "temperatura") == pytest.approx(50)

    def test_con_n_personalizado_solo_cuenta_esas_lecturas(self, crear_df):
        """El parametro lecturas define el tamano de la ventana.
        Entrada: 20 lecturas con la penultima en 85 C; lecturas = 2 y lecturas = 20
        Esperado: 0 con lecturas = 2 (1 de 2 = 50 %) y 50 con lecturas = 20 (1 de 20 = 5 %)"""
        temps = [20.0] * 18 + [85.0, 20.0]
        df = crear_df(temps)
        assert puntaje_medidas_imposibles(df, 0, 27, "temperatura", lecturas=2) == 0
        assert puntaje_medidas_imposibles(df, 0, 27, "temperatura", lecturas=20) == pytest.approx(50)

    def test_los_limites_por_defecto_son_0_a_27_y_0_a_100(self, crear_df):
        """Las constantes del modulo son la regla acordada: se comprueban con valores justo dentro y justo fuera de cada borde.
        Entrada: LIMITE_TEMPERATURA y LIMITE_HUMEDAD con lecturas de 0.5 / 27.5 C y de 0.5 / 100.5 %
        Esperado: 0.5 es valido en ambas variables y 27.5 C y 100.5 % son imposibles"""
        from src.variables_salud import LIMITE_HUMEDAD, LIMITE_TEMPERATURA
        assert puntaje_medidas_imposibles(crear_df([0.5] * 10), *LIMITE_TEMPERATURA, "temperatura") == 100
        assert puntaje_medidas_imposibles(crear_df([27.5] * 10), *LIMITE_TEMPERATURA, "temperatura") == 0
        assert puntaje_medidas_imposibles(crear_df([20.0] * 10, humedades=[0.5] * 10), *LIMITE_HUMEDAD, "humedad") == 100
        assert puntaje_medidas_imposibles(crear_df([20.0] * 10, humedades=[100.5] * 10), *LIMITE_HUMEDAD, "humedad") == 0
