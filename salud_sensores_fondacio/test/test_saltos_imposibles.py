import warnings

import pandas as pd
import pytest

from src.variables_salud import intervalo_real_minutos, puntaje_saltos_imposibles

# Reglas (reunion): maximo 1.2 C por minuto y 6 % de humedad por minuto.
# Con lecturas cada 10 min: salto maximo posible = 12 C  /  60 % de humedad.
# Error maximo permitido: 20 % de saltos imposibles -> puntaje 0.
# Si falta una lectura se acepta (hasta 2 intervalos); mas alla la pareja se descarta.


class TestSaltosImposibles:

    def test_sensor_sano_da_100(self, crear_df):
        """Variaciones pequenas no son saltos imposibles.
        Entrada: 10 temperaturas entre 20.0 y 20.3 C cada 10 min
        Esperado: 100"""
        df = crear_df([20.0, 20.1, 20.2, 20.1, 20.0, 20.2, 20.3, 20.2, 20.1, 20.0])
        assert puntaje_saltos_imposibles(df, "temperatura") == 100

    def test_salto_enorme_baja_el_puntaje_a_cero(self, crear_df):
        """Prueba original del companero, corregida (tenia typo en el nombre y no traia fechas).
        Entrada: temperaturas 20 -> 24 -> 40 cada 10 min (el salto de 16 C supera los 12 C permitidos; 1 de 2 saltos = 50 % de error)
        Esperado: 0"""
        assert puntaje_saltos_imposibles(crear_df([20, 24, 40]), "temperatura") == 0

    def test_un_salto_imposible_en_diez_da_50(self, crear_df):
        """Un salto imposible sobre 10 evaluados es 10 % de error, la mitad del umbral de 20 %.
        Entrada: 11 temperaturas: 20, luego 40 (salto de 20 C) y 40 constante
        Esperado: 50 (1 - 0.10/0.20)"""
        df = crear_df([20.0] + [40.0] * 10)
        assert puntaje_saltos_imposibles(df, "temperatura") == pytest.approx(50)

    def test_veinte_por_ciento_imposibles_da_cero(self, crear_df):
        """Con el 20 % de saltos imposibles el puntaje es 0.
        Entrada: 11 temperaturas con dos escalones de +20 C (2 de 10 saltos)
        Esperado: 0"""
        df = crear_df([20, 40, 40, 40, 60, 60, 60, 60, 60, 60, 60])
        assert puntaje_saltos_imposibles(df, "temperatura") == 0

    def test_salto_igual_al_maximo_no_es_imposible(self, crear_df):
        """Un salto exactamente igual al maximo permitido no se cuenta.
        Entrada: humedad 10 -> 70 -> 10 cada 10 min (salto de 60 puntos = maximo 6 x 10)
        Esperado: 100"""
        df = crear_df([20.0] * 3, humedades=[10.0, 70.0, 10.0])
        assert puntaje_saltos_imposibles(df, "humedad") == 100

    def test_humedad_de_0_a_80_en_10_minutos_es_imposible(self, crear_df):
        """Ejemplo de la reunion: 0 % a 80 % de humedad en 10 minutos.
        Entrada: humedad 0, 80, 0 cada 10 min
        Esperado: 0"""
        df = crear_df([20.0] * 3, humedades=[0.0, 80.0, 0.0])
        assert puntaje_saltos_imposibles(df, "humedad") == 0

    def test_la_humedad_tolera_mas_que_la_temperatura(self, crear_df):
        """Un mismo salto numerico es normal en humedad (6/min) pero imposible en temperatura (1.2/min).
        Entrada: temperatura y humedad saltan 30 unidades en 10 min
        Esperado: humedad = 100, temperatura = 0"""
        df = crear_df([20.0, 50.0, 50.0], humedades=[40.0, 70.0, 70.0])
        assert puntaje_saltos_imposibles(df, "humedad") == 100
        assert puntaje_saltos_imposibles(df, "temperatura") == 0

    def test_dos_lecturas_con_hueco_de_dos_intervalos_se_evaluan_con_limite_ampliado(self, crear_df):
        """Si falta una lectura (hueco de 20 min) el salto maximo se duplica: 1.2 x 20 = 24 C.
        Entrada: temperaturas 20 -> 40 con lecturas separadas 20 min
        Esperado: 100 (salto de 20 C <= 24 C)"""
        df = crear_df([20.0, 40.0], intervalo_min=20)
        assert puntaje_saltos_imposibles(df, "temperatura") == 100

    def test_salto_mayor_al_limite_ampliado_es_imposible(self, crear_df):
        """Con hueco de 20 min un salto de 30 C supera los 24 C permitidos.
        Entrada: temperaturas 20 -> 50 con lecturas separadas 20 min
        Esperado: 0"""
        df = crear_df([20.0, 50.0], intervalo_min=20)
        assert puntaje_saltos_imposibles(df, "temperatura") == 0

    def test_huecos_de_mas_de_dos_intervalos_se_descartan(self, crear_df):
        """Un hueco de 40 min (> 2 x 10) no se evalua: lo castiga el puntaje de NaN, no este.
        Entrada: lecturas 08:00, 08:10, 08:20, 09:00, 09:10 con temperaturas 20,20,20,50,50 (el 'salto' de 30 C cae en el hueco)
        Esperado: 100"""
        df = crear_df([20.0, 20.0, 20.0, 50.0, 50.0])
        df["fecha"] = pd.to_datetime([
            "2026-11-23 08:00", "2026-11-23 08:10", "2026-11-23 08:20",
            "2026-11-23 09:00", "2026-11-23 09:10"])
        assert puntaje_saltos_imposibles(df, "temperatura") == 100

    def test_nan_se_descartan_antes_de_medir_saltos(self, crear_df, nan):
        """Las lecturas vacias se eliminan; la pareja que queda se separa 20 min.
        Entrada: temperaturas 20, NaN, 22, 22, 22
        Esperado: 100 (salto de 2 C, limite ampliado 24 C)"""
        df = crear_df([20.0, nan, 22.0, 22.0, 22.0])
        assert puntaje_saltos_imposibles(df, "temperatura") == 100

    def test_todo_nan_da_cero_sin_error(self, crear_df, nan):
        """Si no hay ninguna medida no hay saltos evaluables.
        Entrada: 10 temperaturas todas NaN
        Esperado: 0 (sin excepcion)"""
        assert puntaje_saltos_imposibles(crear_df([nan] * 10), "temperatura") == 0

    def test_una_sola_lectura_da_cero_sin_warnings(self, crear_df, recwarn):
        """REGRESION: con una sola fila se dividia 0/0 y salia un RuntimeWarning.
        Entrada: 1 lectura
        Esperado: 0 y ningun warning"""
        assert puntaje_saltos_imposibles(crear_df([20.0]), "temperatura") == 0
        assert len(recwarn) == 0

    def test_datos_horarios_con_intervalo_por_defecto_se_infieren_de_las_fechas(self, crear_df):
        """Los CSV traen lecturas cada 60 min; sin pasar intervalo_tiempo se infiere de las fechas (antes el default 10 descartaba todo).
        Entrada: 5 lecturas separadas 60 min, sin pasar intervalo_tiempo
        Esperado: 100 (los pares si se evaluan con intervalo 60)"""
        df = crear_df([20.0, 20.1, 20.2, 20.3, 20.4], intervalo_min=60)
        assert puntaje_saltos_imposibles(df, "temperatura") == 100

    def test_intervalo_inferido_detecta_salto_imposible(self, crear_df):
        """Con el intervalo inferido (10 min) un salto de 16 C sigue siendo imposible.
        Entrada: 20, 24, 40 C cada 10 min, sin pasar intervalo_tiempo
        Esperado: 0 (1 de 2 saltos = 50 % > 20 %)"""
        assert puntaje_saltos_imposibles(crear_df([20.0, 24.0, 40.0]), "temperatura") == 0

    def test_intervalo_explicito_tiene_prioridad_sobre_el_inferido(self, crear_df):
        """Si se pasa intervalo_tiempo se usa ese valor, no el de las fechas.
        Entrada: 5 lecturas cada 60 min con intervalo_tiempo=10 explicito
        Esperado: 0 (con 10 min todos los pares quedan descartados por hueco > 2 intervalos)"""
        df = crear_df([20.0, 20.1, 20.2, 20.3, 20.4], intervalo_min=60)
        assert puntaje_saltos_imposibles(df, "temperatura", intervalo_tiempo=10) == 0

    def test_datos_horarios_con_intervalo_correcto_son_evaluables(self, crear_df):
        """Pasando el intervalo real (60) los mismos datos si se evaluan.
        Entrada: las mismas 5 lecturas cada 60 min con intervalo_tiempo=60
        Esperado: 100"""
        df = crear_df([20.0, 20.1, 20.2, 20.3, 20.4], intervalo_min=60)
        assert puntaje_saltos_imposibles(df, "temperatura", intervalo_tiempo=60) == 100

    def test_solo_evalua_las_ultimas_n_lecturas(self, crear_df):
        """Saltos viejos (fuera de las ultimas n) no cuentan.
        Entrada: 40 lecturas; las 10 primeras alternan 20 y 60 C; las 30 ultimas estables; lecturas=30
        Esperado: 100"""
        df = crear_df([20.0, 60.0] * 5 + [20.0] * 30)
        assert puntaje_saltos_imposibles(df, "temperatura", lecturas=30) == 100

    def test_datos_desordenados_se_ordenan_por_fecha(self, crear_df):
        """El orden de las filas no importa: se ordena por fecha.
        Entrada: 10 lecturas sanas mezcladas al azar
        Esperado: 100"""
        df = crear_df([20.0, 20.1, 20.2, 20.1, 20.0, 20.2, 20.3, 20.2, 20.1, 20.0]).sample(frac=1, random_state=3)
        assert puntaje_saltos_imposibles(df, "temperatura") == 100

    def test_no_modifica_el_dataframe_original(self, crear_df):
        """La funcion no agrega columnas auxiliares al DataFrame del llamador.
        Entrada: DataFrame con columnas sensor_id, fecha, temperatura, humedad
        Esperado: las mismas columnas despues de llamar"""
        df = crear_df([20.0, 21.0, 22.0])
        columnas = list(df.columns)
        puntaje_saltos_imposibles(df, "temperatura")
        assert list(df.columns) == columnas

    def test_devuelve_float_entre_0_y_100(self, crear_df):
        """El puntaje siempre es un numero entre 0 y 100.
        Entrada: DataFrame con un salto imposible entre varios normales
        Esperado: float en [0, 100]"""
        puntaje = puntaje_saltos_imposibles(crear_df([20.0] * 9 + [45.0]), "temperatura")
        assert isinstance(puntaje, float) and 0 <= puntaje <= 100

    def test_medida_desconocida_lanza_keyerror(self, crear_df):
        """Una medida que no es columna del DataFrame es un error claro.
        Entrada: medida="presion"
        Esperado: KeyError"""
        with pytest.raises(KeyError):
            puntaje_saltos_imposibles(crear_df([20.0] * 5), "presion")

    def test_sin_columna_fecha_lanza_keyerror(self):
        """La funcion exige la columna fecha (contrato de la funcion).
        Entrada: DataFrame solo con temperatura [20, 24, 40]
        Esperado: KeyError"""
        with pytest.raises(KeyError):
            puntaje_saltos_imposibles(pd.DataFrame({"temperatura": [20, 24, 40]}), "temperatura")

    @pytest.mark.parametrize("intervalo", [0, -10])
    def test_intervalo_no_positivo_lanza_error(self, crear_df, intervalo):
        """Un intervalo de 0 o negativo no existe; antes descartaba todos los pares y devolvia 0 sin avisar.
        Entrada: intervalo_tiempo = 0 y -10 con lecturas normales
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            puntaje_saltos_imposibles(crear_df([20.0, 20.1, 20.2]), "temperatura", intervalo_tiempo=intervalo)

    def test_fechas_con_zona_horaria_funcionan(self, crear_df):
        """Las fechas pueden venir con zona horaria (por ejemplo America/Bogota).
        Entrada: 10 lecturas sanas con fecha tz-aware
        Esperado: 100"""
        df = crear_df([20.0 + 0.1 * i for i in range(10)])
        df["fecha"] = df["fecha"].dt.tz_localize("America/Bogota")
        assert puntaje_saltos_imposibles(df, "temperatura") == 100

    def test_infinitos_no_producen_advertencias(self, crear_df):
        """Un infinito produce una diferencia infinita (imposible) y un NaN en la siguiente; ninguno debe generar warnings.
        Entrada: 10 lecturas con un +inf en la mitad, advertencias convertidas en error
        Esperado: puntaje entre 0 y 100 y sin excepciones"""
        temps = [20.0] * 4 + [float("inf")] + [20.0] * 5
        with warnings.catch_warnings():
            warnings.simplefilter("error")
            assert 0 <= puntaje_saltos_imposibles(crear_df(temps), "temperatura") <= 100

    def test_el_intervalo_inferido_es_la_mediana_de_las_ultimas_n(self, crear_df):
        """intervalo_real_minutos usa la mediana, asi un par de huecos no cambian el intervalo tipico.
        Entrada: 10 lecturas cada 10 minutos con una pausa de 2 horas en medio
        Esperado: 10.0 minutos"""
        df = crear_df([20.0] * 10)
        df.loc[5:, "fecha"] = df.loc[5:, "fecha"] + pd.Timedelta(hours=2)
        assert intervalo_real_minutos(df) == 10.0

    def test_el_intervalo_inferido_con_una_sola_lectura_es_none(self, crear_df):
        """Con una sola lectura no hay diferencias entre fechas.
        Entrada: 1 lectura
        Esperado: None"""
        assert intervalo_real_minutos(crear_df([20.0])) is None

    def test_la_humedad_admite_hasta_6_por_ciento_por_minuto(self, crear_df):
        """La regla acordada es 6 % de humedad por minuto: con lecturas cada 10 min el salto maximo es 60.
        Entrada: humedad que sube 65 puntos en 10 minutos (20 a 85) y luego se mantiene, y otra que sube 55 (20 a 75)
        Esperado: 0 con el salto de 65 (1 de 4 saltos = 25 %) y 100 con el de 55"""
        assert puntaje_saltos_imposibles(crear_df([20.0] * 5, humedades=[20, 85, 85, 85, 85]), "humedad") == 0
        assert puntaje_saltos_imposibles(crear_df([20.0] * 5, humedades=[20, 75, 75, 75, 75]), "humedad") == 100
