import pandas as pd
import pytest

from src.cargar_variables import cargar_datos_sensor, cargar_sensores
from rutas_config import RUTA_LECTURAS, RUTA_SENSORES


class TestCargarVariables:

    # Prueba original del companero (movida desde test_medidas_imposibles.py)
    def test_cargue_sensor_inexistente(self):
        """Cargar un sensor que no existe devuelve None.
        Entrada: cargar_datos_sensor("inexistente")
        Esperado: None (no lanza error)"""
        assert cargar_datos_sensor("inexistente") is None

    def test_cargue_sensor_existente_solo_trae_sus_lecturas(self):
        """Cargar un sensor existente filtra las lecturas por sensor_id.
        Entrada: cargar_datos_sensor("S001") con los CSV reales de datos/
        Esperado: DataFrame no vacio donde todas las filas tienen sensor_id == "S001" """
        datos = cargar_datos_sensor("S001")
        assert datos is not None and not datos.empty
        assert set(datos["sensor_id"].unique()) == {"S001"}

    def test_cargue_sensor_existente_trae_columnas_esperadas(self):
        """Las lecturas cargadas traen las columnas que usan las funciones de puntaje.
        Entrada: cargar_datos_sensor("S001")
        Esperado: columnas sensor_id, fecha, temperatura, humedad, intervalo_medicion; fecha tipo datetime"""
        datos = cargar_datos_sensor("S001")
        assert {"sensor_id", "fecha", "temperatura", "humedad", "intervalo_medicion"} <= set(datos.columns)
        assert pd.api.types.is_datetime64_any_dtype(datos["fecha"])

    def test_cargar_sensores_trae_todos_los_registrados(self):
        """cargar_sensores devuelve la tabla completa de sensores, sin duplicados.
        Entrada: cargar_sensores(RUTA_SENSORES)
        Esperado: 16 sensores con sensor_id unicos y fecha_adquisicion tipo datetime"""
        sensores = cargar_sensores(RUTA_SENSORES)
        assert len(sensores) == 16
        assert sensores["sensor_id"].is_unique
        assert pd.api.types.is_datetime64_any_dtype(sensores["fecha_adquisicion"])

    def test_cargar_sensores_usa_la_ruta_recibida(self, tmp_path):
        """cargar_sensores lee el archivo que se le indica (antes ignoraba el parametro).
        Entrada: un CSV temporal con un solo sensor
        Esperado: DataFrame de 1 fila con ese sensor"""
        ruta = tmp_path / "otros_sensores.csv"
        ruta.write_text("sensor_id,categoria_sensor,tipo_sensor,material_a_medir,fecha_adquisicion\nX1,DHT22,hibrido,aire,2026-01-01\n")
        sensores = cargar_sensores(ruta)
        assert list(sensores["sensor_id"]) == ["X1"]

    def test_importar_variables_salud_no_lee_el_csv(self):
        """Importar el modulo no tiene efectos colaterales; `sensores` se carga solo al pedirlo.
        Entrada: import de src.variables_salud y acceso a lista_sensores
        Esperado: lista con los 16 sensores del CSV"""
        import src.variables_salud as vs
        assert "sensores" not in vars(vs)
        assert len(vs.lista_sensores) == 16

    def test_lista_de_sensores_trae_los_16_ids_en_orden(self):
        """lista_sensores (carga diferida) entrega los identificadores del catalogo.
        Entrada: src.variables_salud.lista_sensores
        Esperado: ['S001', ..., 'S016']"""
        import src.variables_salud as vs
        assert vs.lista_sensores == [f"S{i:03d}" for i in range(1, 17)]

    def test_sensores_diferido_devuelve_el_catalogo_completo(self):
        """El atributo sensores se carga solo al pedirlo y coincide con cargar_sensores.
        Entrada: src.variables_salud.sensores
        Esperado: DataFrame igual a cargar_sensores(RUTA_SENSORES)"""
        import src.variables_salud as vs
        pd.testing.assert_frame_equal(vs.sensores, cargar_sensores(RUTA_SENSORES))

    def test_un_atributo_inexistente_lanza_attributeerror(self):
        """La carga diferida no debe esconder errores de escritura.
        Entrada: src.variables_salud.no_existe y hasattr
        Esperado: AttributeError y hasattr = False"""
        import src.variables_salud as vs
        with pytest.raises(AttributeError):
            vs.no_existe
        assert hasattr(vs, "no_existe") is False

    def test_las_fechas_se_interpretan_como_mes_dia_anio(self):
        """El CSV trae fechas como 10/18/2026 0:00 (mes primero); leerlas dia primero daria meses imposibles.
        Entrada: lecturas de S001 (de 2026-10-18 a 2026-11-21)
        Esperado: primera lectura 2026-10-18 00:00, ultima 2026-11-21 23:00 y ninguna fecha vacia"""
        datos = cargar_datos_sensor("S001")
        assert datos["fecha"].min() == pd.Timestamp("2026-10-18 00:00")
        assert datos["fecha"].max() == pd.Timestamp("2026-11-21 23:00")
        assert datos["fecha"].notna().all()

    def test_las_lecturas_de_cada_sensor_son_horarias_y_sin_duplicados(self):
        """Los CSV actuales tienen exactamente una lectura por hora y sensor (840 filas).
        Entrada: lecturas de los 16 sensores
        Esperado: 840 filas por sensor, sin fechas repetidas y con 60 minutos entre lecturas consecutivas"""
        for sid in cargar_sensores(RUTA_SENSORES)["sensor_id"]:
            f = cargar_datos_sensor(sid)["fecha"].sort_values()
            assert len(f) == 840 and f.is_unique, sid
            assert (f.diff().dropna() == pd.Timedelta(minutes=60)).all(), sid

    def test_cada_sensor_del_catalogo_tiene_lecturas_y_viceversa(self):
        """No hay sensores huerfanos en ninguno de los dos archivos.
        Entrada: sensor_id de sensores.csv y de lecturas.csv
        Esperado: los dos conjuntos son iguales"""
        lecturas = pd.read_csv(RUTA_LECTURAS, parse_dates=["fecha"])
        assert set(lecturas["sensor_id"]) == set(cargar_sensores(RUTA_SENSORES)["sensor_id"])
