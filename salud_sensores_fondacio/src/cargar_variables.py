from rutas_config import RUTA_LECTURAS, RUTA_SENSORES
import pandas as pd

def cargar_datos_sensor(id_sensor):

    lecturas = pd.read_csv(RUTA_LECTURAS, parse_dates=["fecha"])
    sensores = pd.read_csv(RUTA_SENSORES, parse_dates=["fecha_adquisicion"])

    sensor = sensores[sensores["sensor_id"] == id_sensor]
    if sensor.empty:
        return None

    data_sensor = lecturas[ lecturas["sensor_id"] == id_sensor ]
    return data_sensor

def cargar_sensores(ruta_sensores):
    return pd.read_csv(ruta_sensores, parse_dates=["fecha_adquisicion"])  # CORRECCION: antes ignoraba el parametro