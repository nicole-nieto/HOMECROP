import pandas as pd
import pytest

from src.formula_salud_sensor import (
    PESOS_POR_DEFECTO,
    salud_sensor,
    salud_todos_los_sensores,
    validar_pesos,
    variables_que_mide,
)

# Regla (provisional): salud = suma(peso * componente). Componentes por variable que mide el sensor, promediados;
# edad una sola vez. Pesos por defecto: imposibles .35, saltos .20, NaN .20, ruido .20, edad .05 (suman 1).
HIBRIDO = {"tipo_sensor": "hibrido", "fecha_adquisicion": pd.Timestamp("2026-11-23 08:00")}  # recien comprado -> edad 100


def df_sano(crear_df, n=30):
    """Tendencia suave dentro de limites: todos los componentes dan 100."""
    return crear_df([10 + 0.1 * i for i in range(n)], humedades=[60 + 0.2 * i for i in range(n)])


class TestPesos:

    def test_pesos_por_defecto_suman_uno(self):
        """Los pesos acordados por defecto forman una ponderacion completa.
        Entrada: PESOS_POR_DEFECTO
        Esperado: suman 1 y validar_pesos los acepta"""
        assert sum(PESOS_POR_DEFECTO.values()) == pytest.approx(1)
        assert validar_pesos(PESOS_POR_DEFECTO) == PESOS_POR_DEFECTO

    def test_pesos_que_no_suman_uno_se_rechazan(self):
        """Pesos que no suman 1 darian una salud fuera de 0-100.
        Entrada: pesos por defecto con edad = 0.5
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            validar_pesos({**PESOS_POR_DEFECTO, "edad": 0.5})

    def test_peso_negativo_se_rechaza(self):
        """Un peso negativo restaria salud.
        Entrada: imposibles = 0.45, edad = -0.05 (suman 1)
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            validar_pesos({**PESOS_POR_DEFECTO, "medidas_imposibles": 0.45, "edad": -0.05})

    def test_pesos_con_claves_faltantes_se_rechazan(self):
        """Faltar un componente es un error de configuracion.
        Entrada: pesos sin la clave 'edad' (suman 1)
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            validar_pesos({"medidas_imposibles": 0.4, "saltos_imposibles": 0.2, "porcentaje_nan": 0.2, "ruido_std": 0.2})


class TestVariablesPorTipo:

    def test_hibrido_mide_las_dos_variables(self):
        """Un sensor hibrido evalua temperatura y humedad.
        Entrada: tipo 'hibrido'
        Esperado: ('temperatura', 'humedad')"""
        assert variables_que_mide("hibrido") == ("temperatura", "humedad")

    def test_tipos_de_una_sola_variable(self):
        """Los sensores de una variable evaluan solo esa.
        Entrada: tipos 'temperatura' y 'humedad'
        Esperado: ('temperatura',) y ('humedad',)"""
        assert variables_que_mide("temperatura") == ("temperatura",)
        assert variables_que_mide("humedad") == ("humedad",)

    def test_tipo_desconocido_lanza_error(self):
        """Un tipo que no esta en el catalogo no se adivina.
        Entrada: tipo 'presion'
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            variables_que_mide("presion")


class TestSaludSensor:

    def test_sensor_sano_y_nuevo_da_100(self, crear_df):
        """Sin ningun problema y recien adquirido, la salud es perfecta.
        Entrada: 30 lecturas sanas de un sensor hibrido adquirido el dia de la ultima lectura
        Esperado: salud 100 y todos los componentes en 100"""
        r = salud_sensor(df_sano(crear_df), HIBRIDO)
        assert r["salud"] == pytest.approx(100)
        assert all(v == pytest.approx(100) for v in r["componentes"].values())

    def test_salud_es_el_promedio_ponderado_de_los_componentes(self, crear_df):
        """La formula final es suma(peso x componente).
        Entrada: sensor sano de 2.5 anios (edad = 50) con pesos por defecto
        Esperado: 100 - 0.05 x 50 = 97.5"""
        info = {"tipo_sensor": "hibrido", "fecha_adquisicion": pd.Timestamp("2026-11-23 08:00") - pd.Timedelta(days=913)}
        r = salud_sensor(df_sano(crear_df), info)
        assert r["componentes"]["edad"] == pytest.approx(50, abs=0.1)
        assert r["salud"] == pytest.approx(97.5, abs=0.1)

    def test_pesos_personalizados_cambian_el_resultado(self, crear_df):
        """Los pesos son configurables.
        Entrada: sensor sano de 2.5 anios con todo el peso en la edad (1.0)
        Esperado: salud igual al componente de edad (~50)"""
        info = {"tipo_sensor": "hibrido", "fecha_adquisicion": pd.Timestamp("2026-11-23 08:00") - pd.Timedelta(days=913)}
        pesos = {"medidas_imposibles": 0, "saltos_imposibles": 0, "porcentaje_nan": 0, "ruido_std": 0, "edad": 1.0}
        assert salud_sensor(df_sano(crear_df), info, pesos)["salud"] == pytest.approx(50, abs=0.1)

    def test_sensor_de_temperatura_no_se_castiga_por_no_medir_humedad(self, crear_df, nan):
        """Un sensor solo de temperatura con la humedad vacia no pierde puntos por ella.
        Entrada: tipo 'temperatura', 30 temperaturas sanas, humedad 100 % NaN
        Esperado: salud 100 y variables = ('temperatura',)"""
        n = 30
        df = crear_df([10 + 0.1 * i for i in range(n)], humedades=[nan] * n)
        r = salud_sensor(df, {"tipo_sensor": "temperatura", "fecha_adquisicion": HIBRIDO["fecha_adquisicion"]})
        assert r["salud"] == pytest.approx(100)
        assert r["variables"] == ("temperatura",)

    def test_sensor_hibrido_con_una_variable_vacia_pierde_puntos(self, crear_df, nan):
        """Si el sensor DEBE medir humedad y no la entrega, se castiga.
        Entrada: tipo 'hibrido', temperatura sana, humedad 100 % NaN
        Esperado: salud menor a 100 y componente porcentaje_nan = 50 (promedio de 100 y 0)"""
        n = 30
        df = crear_df([10 + 0.1 * i for i in range(n)], humedades=[nan] * n)
        r = salud_sensor(df, HIBRIDO)
        assert r["componentes"]["porcentaje_nan"] == pytest.approx(50)
        assert r["salud"] < 100

    def test_medidas_imposibles_bajan_la_salud(self, crear_df):
        """Un sensor que reporta valores fuera de rango pierde salud.
        Entrada: 30 lecturas con 5 temperaturas de 85 C (16 % imposibles)
        Esperado: componente medidas_imposibles = 0 (de la temperatura) promediado con la humedad sana = 50"""
        temps = [10 + 0.1 * i for i in range(30)]
        for i in (5, 10, 15, 20, 25):
            temps[i] = 85.0
        r = salud_sensor(crear_df(temps, humedades=[60 + 0.2 * i for i in range(30)]), HIBRIDO)
        assert r["componentes"]["medidas_imposibles"] == pytest.approx(50)
        assert r["salud"] < 100

    def test_sensor_sin_lecturas_da_cero(self, crear_df):
        """Sin lecturas no hay evidencia de que funcione.
        Entrada: DataFrame vacio
        Esperado: salud 0 y todos los componentes en 0 (sin error)"""
        r = salud_sensor(crear_df([20.0]).iloc[0:0], HIBRIDO)
        assert r["salud"] == 0 and set(r["componentes"].values()) == {0.0}

    def test_datos_none_da_cero(self):
        """cargar_datos_sensor devuelve None para un sensor inexistente; la formula no debe romperse.
        Entrada: datos_sensor=None
        Esperado: salud 0"""
        assert salud_sensor(None, HIBRIDO)["salud"] == 0

    def test_salud_siempre_entre_0_y_100(self, crear_df):
        """Aun con datos muy malos la salud queda en el rango.
        Entrada: temperaturas extremas alternadas (-40 y 85) y humedades negativas
        Esperado: float en [0, 100]"""
        df = crear_df([-40.0, 85.0] * 15, humedades=[-5.0, 150.0] * 15)
        r = salud_sensor(df, HIBRIDO)["salud"]
        assert isinstance(r, float) and 0 <= r <= 100

    def test_tipo_desconocido_lanza_error(self, crear_df):
        """Un tipo de sensor no catalogado es un error, no una salud inventada.
        Entrada: tipo_sensor 'presion'
        Esperado: ValueError"""
        with pytest.raises(ValueError):
            salud_sensor(df_sano(crear_df), {"tipo_sensor": "presion", "fecha_adquisicion": HIBRIDO["fecha_adquisicion"]})

    def test_acepta_una_fila_de_pandas(self, crear_df):
        """info_sensor puede ser una fila de sensores.csv (pd.Series).
        Entrada: Series con tipo_sensor y fecha_adquisicion
        Esperado: mismo resultado que con dict"""
        fila = pd.Series(HIBRIDO)
        assert salud_sensor(df_sano(crear_df), fila)["salud"] == pytest.approx(100)


    def test_devuelve_la_estructura_acordada(self, crear_df):
        """El dashboard depende de la forma exacta del resultado.
        Entrada: salud_sensor de un sensor hibrido sano
        Esperado: dict con salud (float), componentes (las 5 claves de los pesos) y variables (tupla)"""
        r = salud_sensor(df_sano(crear_df), HIBRIDO)
        assert set(r) == {"salud", "componentes", "variables"}
        assert isinstance(r["salud"], float) and isinstance(r["variables"], tuple)
        assert list(r["componentes"]) == list(PESOS_POR_DEFECTO)

    def test_sensor_de_humedad_ignora_la_temperatura(self, crear_df, nan):
        """Un sensor solo de humedad no se castiga por una temperatura vacia o absurda.
        Entrada: tipo 'humedad', humedad sana y temperaturas 100 % vacias
        Esperado: salud 100 y variables = ('humedad',)"""
        n = 30
        df = crear_df([nan] * n, humedades=[60 + 0.2 * i for i in range(n)])
        r = salud_sensor(df, {"tipo_sensor": "humedad", "fecha_adquisicion": HIBRIDO["fecha_adquisicion"]})
        assert r["salud"] == pytest.approx(100) and r["variables"] == ("humedad",)

    def test_fecha_de_adquisicion_vacia_resta_solo_el_peso_de_la_edad(self, crear_df):
        """Sin fecha de adquisicion la edad vale 0, pero el resto del sensor sano no se afecta.
        Entrada: sensor sano con fecha_adquisicion vacia (NaT)
        Esperado: componente edad = 0 y salud = 95 (se pierde el peso 0.05)"""
        r = salud_sensor(df_sano(crear_df), {"tipo_sensor": "hibrido", "fecha_adquisicion": pd.NaT})
        assert r["componentes"]["edad"] == 0 and r["salud"] == pytest.approx(95)

    def test_la_fecha_de_adquisicion_puede_ser_texto(self, crear_df):
        """sensores.csv leido sin parse_dates trae la fecha como texto; la formula la convierte.
        Entrada: fecha_adquisicion = '2026-11-23 08:00' (cadena)
        Esperado: salud 100"""
        r = salud_sensor(df_sano(crear_df), {"tipo_sensor": "hibrido", "fecha_adquisicion": "2026-11-23 08:00"})
        assert r["salud"] == pytest.approx(100)

    def test_el_numero_de_lecturas_llega_a_cada_componente(self, crear_df):
        """El parametro lecturas define la ventana de todos los puntajes.
        Entrada: 40 lecturas con solo la ultima temperatura imposible; lecturas = 10 y lecturas = 40
        Esperado: medidas_imposibles = 50 con 10 y 87.5 con 40"""
        n = 40
        temps = [10 + 0.1 * i for i in range(n)]
        temps[-1] = 85.0
        df = crear_df(temps, humedades=[60 + 0.2 * i for i in range(n)])
        assert salud_sensor(df, HIBRIDO, lecturas=10)["componentes"]["medidas_imposibles"] == pytest.approx(50)
        assert salud_sensor(df, HIBRIDO, lecturas=40)["componentes"]["medidas_imposibles"] == pytest.approx(87.5)

    def test_cada_componente_es_el_promedio_de_su_funcion_sobre_las_variables(self, crear_df, nan):
        """Cada componente de un sensor hibrido es el promedio de la funcion de puntaje de temperatura y de humedad (la edad se calcula una vez).
        Entrada: 30 lecturas con una temperatura imposible, vacios, ruido y un sensor de 1 ano
        Esperado: cada componente coincide con el promedio calculado directamente con las funciones de variables_salud"""
        from src.variables_salud import (LIMITE_HUMEDAD, LIMITE_TEMPERATURA, puntaje_edad_sensor,
                                         puntaje_medidas_imposibles, puntaje_porcentaje_NaN,
                                         puntaje_saltos_imposibles, puntaje_std)
        temps = [10 + 0.1 * i for i in range(30)]
        temps[3], temps[10], temps[20] = 40.0, nan, nan
        hums = [60 + (i % 4) * 3.0 for i in range(30)]
        hums[5] = nan
        hums[8] = 120.0
        df = crear_df(temps, humedades=hums)
        adq = pd.Timestamp("2025-11-23 08:00")
        r = salud_sensor(df, {"tipo_sensor": "hibrido", "fecha_adquisicion": adq})
        prom = lambda f: (f("temperatura") + f("humedad")) / 2
        esperado = {
            "medidas_imposibles": prom(lambda v: puntaje_medidas_imposibles(df, *{"temperatura": LIMITE_TEMPERATURA, "humedad": LIMITE_HUMEDAD}[v], v)),
            "saltos_imposibles": prom(lambda v: puntaje_saltos_imposibles(df, v)),
            "porcentaje_nan": prom(lambda v: puntaje_porcentaje_NaN(df, v)),
            "ruido_std": prom(lambda v: puntaje_std(df, v)),
            "edad": puntaje_edad_sensor(adq, df["fecha"].max()),
        }
        assert len(set(round(v, 6) for v in esperado.values())) >= 4   # el caso distingue los componentes entre si
        for nombre, valor in esperado.items():
            assert r["componentes"][nombre] == pytest.approx(valor), nombre

    @pytest.mark.parametrize("componente", list(PESOS_POR_DEFECTO))
    def test_con_todo_el_peso_en_un_componente_la_salud_es_ese_componente(self, crear_df, nan, componente):
        """Cada peso gobierna exactamente a su componente (ninguno esta cruzado con otro).
        Entrada: sensor con datos malos distintos en cada criterio y peso 1.0 en un solo componente
        Esperado: salud = valor de ese componente"""
        temps = [10 + 0.1 * i for i in range(30)]
        temps[3], temps[10] = 40.0, nan
        hums = [60 + (i % 4) * 3.0 for i in range(30)]
        hums[8] = 120.0
        df = crear_df(temps, humedades=hums)
        info = {"tipo_sensor": "hibrido", "fecha_adquisicion": pd.Timestamp("2025-11-23 08:00")}
        componentes = salud_sensor(df, info)["componentes"]
        pesos = {k: (1.0 if k == componente else 0.0) for k in PESOS_POR_DEFECTO}
        assert salud_sensor(df, info, pesos)["salud"] == pytest.approx(componentes[componente])

    def test_los_datos_pueden_llegar_desordenados(self, crear_df):
        """La salud no depende del orden de las filas.
        Entrada: las mismas 30 lecturas ordenadas y en orden inverso
        Esperado: la misma salud"""
        df = df_sano(crear_df)
        assert salud_sensor(df.iloc[::-1], HIBRIDO)["salud"] == pytest.approx(salud_sensor(df, HIBRIDO)["salud"])


class TestSaludTodosLosSensores:

    def test_devuelve_una_fila_por_sensor(self, crear_df):
        """La tabla final tiene un sensor por fila con su salud y sus componentes.
        Entrada: 2 sensores (uno sano, uno sin lecturas)
        Esperado: 2 filas; columnas sensor_id, salud y los 5 componentes; el sin lecturas con 0"""
        sensores = pd.DataFrame([
            {"sensor_id": "S001", **HIBRIDO},
            {"sensor_id": "S002", **HIBRIDO},
        ])
        lecturas = df_sano(crear_df)
        tabla = salud_todos_los_sensores(lecturas, sensores)
        assert list(tabla["sensor_id"]) == ["S001", "S002"]
        assert {"salud", *PESOS_POR_DEFECTO} <= set(tabla.columns)
        assert tabla.loc[0, "salud"] == pytest.approx(100)
        assert tabla.loc[1, "salud"] == 0

    def test_un_sensor_del_catalogo_sin_lecturas_sale_en_cero(self, crear_df):
        """El dashboard debe ver tambien a los sensores que no reportan.
        Entrada: catalogo con S001 (con lecturas) y S002 (sin lecturas)
        Esperado: S002 con salud 0 y todos sus componentes en 0"""
        sens = pd.DataFrame([{"sensor_id": "S001", **HIBRIDO}, {"sensor_id": "S002", **HIBRIDO}])
        t = salud_todos_los_sensores(df_sano(crear_df, 30), sens).set_index("sensor_id")
        assert t.loc["S002", list(PESOS_POR_DEFECTO) + ["salud"]].eq(0).all()

    def test_las_lecturas_de_sensores_no_catalogados_se_ignoran(self, crear_df):
        """La tabla se arma desde el catalogo; las lecturas huerfanas no crean filas (src/validar_datos.py las reporta como error).
        Entrada: lecturas de S099, que no esta en el catalogo con S001
        Esperado: la tabla solo trae S001"""
        lec = pd.concat([crear_df([20.0] * 30, sensor_id="S001"), crear_df([20.0] * 30, sensor_id="S099")])
        t = salud_todos_los_sensores(lec, pd.DataFrame([{"sensor_id": "S001", **HIBRIDO}]))
        assert t["sensor_id"].tolist() == ["S001"]

    def test_conserva_el_orden_del_catalogo(self, crear_df):
        """La tabla sale en el mismo orden que sensores.csv.
        Entrada: catalogo con S003, S001 y S002
        Esperado: la tabla sale S003, S001, S002"""
        sens = pd.DataFrame([{"sensor_id": s, **HIBRIDO} for s in ("S003", "S001", "S002")])
        assert salud_todos_los_sensores(df_sano(crear_df), sens)["sensor_id"].tolist() == ["S003", "S001", "S002"]

    def test_catalogo_vacio_devuelve_tabla_vacia_con_columnas(self, crear_df):
        """Sin sensores no hay filas, pero la tabla conserva su forma para que el resto del flujo no falle.
        Entrada: catalogo sin filas
        Esperado: 0 filas y las columnas sensor_id, salud y los 5 componentes"""
        t = salud_todos_los_sensores(df_sano(crear_df), pd.DataFrame(columns=["sensor_id", "tipo_sensor", "fecha_adquisicion"]))
        assert len(t) == 0 and list(t.columns) == ["sensor_id", "salud", *PESOS_POR_DEFECTO]

    def test_los_pesos_y_el_numero_de_lecturas_llegan_a_cada_sensor(self, crear_df):
        """Los parametros opcionales se aplican a todos los sensores.
        Entrada: sensor de 2.5 anios, todo el peso en la edad y lecturas = 5
        Esperado: salud ~50 (el componente de edad)"""
        info = {"sensor_id": "S001", "tipo_sensor": "hibrido", "fecha_adquisicion": pd.Timestamp("2026-11-23 08:00") - pd.Timedelta(days=913)}
        pesos = {k: (1.0 if k == "edad" else 0.0) for k in PESOS_POR_DEFECTO}
        t = salud_todos_los_sensores(df_sano(crear_df), pd.DataFrame([info]), pesos, lecturas=5)
        assert t.loc[0, "salud"] == pytest.approx(50, abs=0.1)

    def test_pesos_invalidos_detienen_el_calculo(self, crear_df):
        """Una configuracion de pesos erronea no debe producir una tabla.
        Entrada: pesos que suman 2
        Esperado: ValueError"""
        pesos = {k: 0.4 for k in PESOS_POR_DEFECTO}
        with pytest.raises(ValueError):
            salud_todos_los_sensores(df_sano(crear_df), pd.DataFrame([{"sensor_id": "S001", **HIBRIDO}]), pesos)

    def test_un_tipo_desconocido_detiene_el_calculo(self, crear_df):
        """Un tipo de sensor no catalogado es un error de datos (src/validar_datos.py lo reporta antes).
        Entrada: catalogo con un sensor de tipo 'presion'
        Esperado: ValueError"""
        sens = pd.DataFrame([{"sensor_id": "S001", "tipo_sensor": "presion", "fecha_adquisicion": HIBRIDO["fecha_adquisicion"]}])
        with pytest.raises(ValueError):
            salud_todos_los_sensores(df_sano(crear_df), sens)

    def test_no_modifica_los_dataframes(self, crear_df):
        """Calcular la tabla solo lee.
        Entrada: lecturas desordenadas y catalogo, comparados antes y despues
        Esperado: ambos iguales"""
        lec = df_sano(crear_df).iloc[::-1]
        sens = pd.DataFrame([{"sensor_id": "S001", **HIBRIDO}])
        lec0, sens0 = lec.copy(deep=True), sens.copy(deep=True)
        salud_todos_los_sensores(lec, sens)
        assert lec.equals(lec0) and sens.equals(sens0)
