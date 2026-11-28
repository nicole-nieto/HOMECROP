import numpy as np
import pandas as pd
import pytest

from rutas_config import RUTA_LECTURAS, RUTA_SENSORES
from src.formula_salud_sensor import VARIABLES_POR_TIPO, salud_todos_los_sensores

# Regresion sobre los datos reales (simulados) del proyecto: la salud de cada sensor hoy.
# Si cambias a proposito un peso, umbral o limite, estos numeros DEBEN cambiar: regenerarlos con
#   python -c "import pandas as pd; from src.formula_salud_sensor import salud_todos_los_sensores as f; print(f(pd.read_csv('datos/lecturas.csv', parse_dates=['fecha']), pd.read_csv('datos/sensores.csv', parse_dates=['fecha_adquisicion'])).round(2).to_string())"
# y volver a revisar a mano algunos sensores (medidas imposibles y vacios se verifican abajo con un calculo independiente).
# Columnas: (salud, medidas_imposibles, saltos_imposibles, porcentaje_nan, ruido_std, edad)
ESPERADO = {
    "S001": (95.84, 100.0, 100.0, 100.0, 82.64, 86.25),
    "S002": (91.88, 100.0, 100.0, 88.89, 81.78, 54.93),
    "S003": (82.29, 100.0, 100.0, 77.78, 40.91, 71.03),
    "S004": (81.08, 83.33, 100.0, 100.0, 52.35, 28.86),
    "S005": (98.52, 100.0, 100.0, 100.0, 94.14, 93.87),
    "S006": (86.02, 100.0, 100.0, 100.0, 40.13, 59.86),
    "S007": (97.64, 100.0, 100.0, 100.0, 94.23, 75.79),
    "S008": (77.27, 100.0, 100.0, 100.0, 0.0, 45.35),
    "S009": (93.53, 100.0, 100.0, 100.0, 83.15, 37.9),
    "S010": (96.01, 100.0, 100.0, 100.0, 82.56, 89.98),
    "S011": (98.15, 100.0, 100.0, 100.0, 94.79, 83.84),
    "S012": (80.99, 100.0, 100.0, 77.78, 40.24, 47.65),
    "S013": (41.67, 0.0, 100.0, 100.0, 0.0, 33.46),
    "S014": (92.85, 100.0, 100.0, 88.89, 80.2, 80.67),
    "S015": (90.88, 100.0, 100.0, 100.0, 63.21, 64.84),
    "S016": (97.12, 100.0, 100.0, 100.0, 91.18, 77.77),
}
COLUMNAS = ["salud", "medidas_imposibles", "saltos_imposibles", "porcentaje_nan", "ruido_std", "edad"]


@pytest.fixture(scope="module")
def lecturas():
    return pd.read_csv(RUTA_LECTURAS, parse_dates=["fecha"])


@pytest.fixture(scope="module")
def sensores():
    return pd.read_csv(RUTA_SENSORES, parse_dates=["fecha_adquisicion"])


@pytest.fixture(scope="module")
def tabla(lecturas, sensores):
    return salud_todos_los_sensores(lecturas, sensores).set_index("sensor_id")


class TestRegresionDatosReales:

    @pytest.mark.parametrize("sensor_id", list(ESPERADO))
    def test_la_salud_de_cada_sensor_no_cambia_sin_querer(self, tabla, sensor_id):
        """Si una modificacion del codigo cambia la salud de un sensor real, esta prueba lo delata.
        Entrada: lecturas.csv y sensores.csv con los pesos y umbrales actuales (provisionales)
        Esperado: salud y los 5 componentes iguales a los valores guardados (+- 0,01)"""
        obtenido = tabla.loc[sensor_id, COLUMNAS].astype(float).tolist()
        assert obtenido == pytest.approx(list(ESPERADO[sensor_id]), abs=0.01)

    def test_medidas_imposibles_y_vacios_coinciden_con_un_calculo_independiente(self, tabla, lecturas, sensores):
        """Los numeros guardados no son solo una foto: dos de sus componentes se recalculan aqui con pandas puro (sin usar el modulo).
        Entrada: ultimas 30 lecturas de cada sensor, limites 0-27 C y 0-100 %, umbrales 10 % y 30 %
        Esperado: componentes medidas_imposibles y porcentaje_nan iguales al calculo independiente, promediando solo las variables que mide cada sensor"""
        limites = {"temperatura": (0, 27), "humedad": (0, 100)}
        for _, s in sensores.iterrows():
            g = lecturas[lecturas["sensor_id"] == s["sensor_id"]].sort_values("fecha").tail(30)
            imposibles, vacios = [], []
            for v in VARIABLES_POR_TIPO[s["tipo_sensor"]]:
                lo, hi = limites[v]
                malos = ((g[v] < lo) | (g[v] > hi)).sum() / len(g)
                nulos = g[v].isna().sum() / len(g)
                imposibles.append(max(0.0, 1 - malos / 0.10) * 100)
                vacios.append(max(0.0, 1 - nulos / 0.30) * 100)
            fila = tabla.loc[s["sensor_id"]]
            assert fila["medidas_imposibles"] == pytest.approx(np.mean(imposibles)), s["sensor_id"]
            assert fila["porcentaje_nan"] == pytest.approx(np.mean(vacios)), s["sensor_id"]

    def test_el_orden_de_los_sensores_es_el_del_catalogo(self, tabla, sensores):
        """La tabla sale en el mismo orden que sensores.csv.
        Entrada: salud_todos_los_sensores con los CSV reales
        Esperado: S001 a S016 en orden"""
        assert tabla.index.tolist() == sensores["sensor_id"].tolist() == list(ESPERADO)

    def test_ningun_sensor_real_sale_con_un_componente_vacio(self, tabla):
        """Con los datos actuales todos los componentes de todos los sensores son numeros.
        Entrada: tabla de salud de los 16 sensores
        Esperado: sin NaN en ninguna columna"""
        assert not tabla.isna().any().any()
