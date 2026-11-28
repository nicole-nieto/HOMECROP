import pandas as pd
import numpy as np
from src.cargar_variables import cargar_datos_sensor, cargar_sensores
from rutas_config import RUTA_LECTURAS, RUTA_SENSORES

# Reglas de negocio acordadas (configurables). Temperatura 0-27 C sigue "por confirmar" con la fundacion.
LIMITE_TEMPERATURA = (0, 27)
LIMITE_HUMEDAD = (0, 100)
# Desviacion estandar de los saltos consecutivos que lleva el puntaje de ruido a 0 (provisional).
UMBRAL_STD = {"temperatura": 5.0, "humedad": 15.0}
# Umbrales de error que llevan cada puntaje a 0, y reglas fisicas (todas ajustables aqui sin tocar las funciones).
UMBRAL_MEDIDAS_IMPOSIBLES = 0.10   # 10 % de lecturas fuera de limites
UMBRAL_SALTOS_IMPOSIBLES = 0.20    # 20 % de saltos imposibles
UMBRAL_NAN = 0.30                  # 30 % de valores vacios
VARIACION_MAXIMA_POR_MINUTO = {"temperatura": 1.2, "humedad": 6}   # grados C / % de humedad por minuto
PUNTOS_CURVA_EDAD = ([0, 2.5, 5], [100, 50, 0])                      # (anios, puntaje)
ANIO_EN_DIAS = 365.2
MIN_LECTURAS_CONGELADO = 5  # con al menos estas lecturas validas identicas se considera sensor congelado


def __getattr__(nombre):
    """Carga diferida: `sensores` y `lista_sensores` se leen del CSV solo cuando se piden.
    Antes se cargaban al importar el modulo, lo que rompia cualquier import si el CSV no existia."""
    if nombre == "sensores":
        return cargar_sensores(RUTA_SENSORES)
    if nombre == "lista_sensores":
        return cargar_sensores(RUTA_SENSORES)["sensor_id"].tolist()
    raise AttributeError(f"module {__name__!r} has no attribute {nombre!r}")


datos_sano = {
    "fecha": pd.date_range("2026-11-23 08:00", periods=10, freq="10min"),
    "temperatura": [20.0, 20.1, 20.2, 20.1, 20.0, 20.2, 20.3, 20.2, 20.1, 20.0],
    "humedad":     [70, 71, 70, 69, 70, 71, 70, 70, 69, 70],
}

datos_danado = {
    "fecha": pd.date_range("2026-11-23 08:00", periods=10, freq="10min"),
    "temperatura": [20.0, 20.1, 85.0, 20.1, 20.0, -40.0, 20.3, 20.2, 50.0, 20.0],
    "humedad":     [70, 71, 70, 0, 100, 71, 70, 0, 100, 70],
}
df_sano = pd.DataFrame(datos_sano)
df_danado = pd.DataFrame(datos_danado)

def datos_ultimos_lecturas(lecturas: int, dataframe):
    if lecturas < 0:
        raise ValueError(f"lecturas no puede ser negativo (recibido {lecturas}); tail(-n) devolveria todo menos las primeras n filas")  # CORRECCION: antes un n negativo devolvia datos equivocados sin avisar
    organizado_por_fecha = dataframe.sort_values(by=["fecha"], ascending=True) # organizamos por fecha donde el elemento 1 es el menos y va ascendiensodo
    return organizado_por_fecha.tail(lecturas) # damos las ultimas n lectuas

# podemos evaluar la temperatura y humedad medida que sea imposible tanto para sustrato como aire, evaluamos 5 horas
def puntaje_medidas_imposibles(datos_sensor, limite_inferior, limite_superior, medida: str, lecturas: int = 30):
    if limite_inferior > limite_superior:
        raise ValueError(f"limite_inferior ({limite_inferior}) no puede ser mayor que limite_superior ({limite_superior})")  # CORRECCION: limites invertidos marcaban todo como imposible sin avisar
    medidas_ultimos_n_dias = datos_ultimos_lecturas(lecturas, datos_sensor) # obtenemos los ultimos n dias
    medidas_imposibles = medidas_ultimos_n_dias[ (medidas_ultimos_n_dias[medida] < limite_inferior) | (medidas_ultimos_n_dias[medida] > limite_superior) ] # si superan el limite superior o inferior se guarda en esta variable
    # CORRECCION: el denominador son las ultimas n lecturas evaluadas (no todo el historial del sensor)
    if medidas_ultimos_n_dias.shape[0] == 0:
        return 0.0  # sin lecturas no hay evidencia de salud: puntaje 0 (antes lanzaba ZeroDivisionError)
    error = medidas_imposibles.shape[0] / medidas_ultimos_n_dias.shape[0] # porcentaje de error = imposibles / lecturas evaluadas
    puntaje = max(0, 1 - error/UMBRAL_MEDIDAS_IMPOSIBLES) # si el error es 10% (0.10) al dividirse por 0.10 da 1, dando 1-1=0 haciendo que si el 10% de datos son imposibles, da 0. Si hay 20, daria -2, pero max(0, resultado=2) hace que coja el maximo, y 0 va a ser mayoy si hay un negativo, entonces asi aseguramos que el puntaje es 0 si el 10% de los datos son valores sin sentido
    return float(puntaje * 100) # CORRECCION: escala 0-100 como las demas funciones (antes devolvia 0-1)

def intervalo_real_minutos(datos_sensor, lecturas: int = 30):
    """Intervalo tipico (mediana, en minutos) entre lecturas consecutivas de las ultimas n.
    Se infiere de las fechas porque la columna intervalo_medicion del CSV hoy dice 10 cuando las lecturas son cada 60.
    Devuelve None si hay menos de 2 lecturas."""
    fechas = datos_ultimos_lecturas(lecturas, datos_sensor)["fecha"]
    diffs = fechas.diff().dt.total_seconds().dropna() / 60
    if diffs.empty:
        return None
    return float(diffs.median())

def puntaje_saltos_imposibles(datos_sensor, medida: str, intervalo_tiempo=None, lecturas: int = 30):
    # CORRECCION: intervalo_tiempo=None -> se infiere de las fechas (antes 10 fijo descartaba todos los pares en datos horarios)
    if intervalo_tiempo is not None and intervalo_tiempo <= 0:
        raise ValueError(f"intervalo_tiempo debe ser positivo (recibido {intervalo_tiempo})")  # CORRECCION: 0 descartaba todos los pares sin avisar
    if intervalo_tiempo is None:
        intervalo_tiempo = intervalo_real_minutos(datos_sensor, lecturas)
        if intervalo_tiempo is None:
            return 0.0  # una sola lectura: no hay saltos que evaluar
    # si es temperatura, en un minuto solo puede variar en un invernadero bogota MAXIMO 1.2 grados y 6% en humedad
    valor_normal_medida_por_minuto = VARIACION_MAXIMA_POR_MINUTO.get(medida, 0)  # medida desconocida: 0 (luego dropna lanza KeyError)
    no_medibles = intervalo_tiempo*2 # si durante 3 intervalos de tiempo no se mide nada, no se cuenta, puesto que esto lo castiga el porcentaje de NaN
    datos_sensor_limpio = datos_sensor.dropna(subset=[medida]) # dependiendo si se evalua temperatura o humedad, se limpian los valores NaN
    datos_sensor_limpio =  datos_ultimos_lecturas(lecturas, datos_sensor_limpio).copy() # nos asegramos que esten organizado en las ultimas 5 horas (.copy() evita SettingWithCopyWarning)
    datos_sensor_limpio["intervalo_tiempo"] = datos_sensor_limpio["fecha"].diff().dt.total_seconds() / 60 # sacamos una nueva columna que calcule la diferencia entre una fecha y la otra en minutos, para poder ver si se pasa de la variable "no_medibles"
    datos_sensor_limpio["saltos"] = datos_sensor_limpio[medida].diff().abs() # sacamos los diferencia entre una medida y otra, es decir restamos el valor actual de la fila que se evalua con la anterior (la primera fila es NaN porque no tiene un anterior)
    datos_sensor_limpio = datos_sensor_limpio[ datos_sensor_limpio["intervalo_tiempo"] <= no_medibles ] # aca volvemos NaN los saltos en el que el intervalo pasado entre una medicion y otra, es mayor a la variable variacion_maxima, para no medir intervalos muy largos, pues en ese caso la variacion de la temperatura o humedad si puede variar en extremos y solo queremos saber que tanto varia en intervalos cortos para saber el ruido del sensor ( que tanto varian los datos de forma normal)
    datos_sensor_limpio["maximo_salto"] = datos_sensor_limpio["intervalo_tiempo"] * valor_normal_medida_por_minuto # 1.2 * 10 = 12
    imposibles = (datos_sensor_limpio["saltos"] > datos_sensor_limpio["maximo_salto"]).sum() # si un salto pasa la variacion maxima, es un salto imposible
    total_medidos = datos_sensor_limpio["saltos"].notna().sum() # son el total de saltos evaluados, no contamos nulos porque esa variables la castiga el porcentaje de nulos
    if total_medidos == 0:
        return 0.0  # CORRECCION: ningun salto evaluable (pocas filas o huecos > 2 intervalos): antes daba NaN con RuntimeWarning
    error = imposibles/total_medidos
    puntaje = max(0, 1-error/UMBRAL_SALTOS_IMPOSIBLES)
    return float(puntaje*100)

def puntaje_porcentaje_NaN(datos_sensor, medida: str, lecturas: int = 30):
    datos_sensor = datos_ultimos_lecturas(lecturas, datos_sensor)
    if datos_sensor.shape[0] == 0:
        return 0.0  # CORRECCION: antes lanzaba IndexError por el print de sensor_id con DataFrame vacio
    numero_nulls = datos_sensor[medida].isna().sum()
    porcentaje = numero_nulls/datos_sensor.shape[0]
    puntaje = max(0, 1-porcentaje/UMBRAL_NAN)
    # CORRECCION: se elimino el print del sensor_id; obligaba a que el DataFrame trajera la columna sensor_id
    return float(puntaje*100)

def puntaje_edad_sensor(fecha_adquisicion, ultima_medicion):
    if pd.isna(fecha_adquisicion) or pd.isna(ultima_medicion):
        return 0.0  # CORRECCION: fecha vacia (NaT) devolvia NaN; sin dato no hay evidencia de salud
    edad = (ultima_medicion - fecha_adquisicion).days / ANIO_EN_DIAS
    return float(np.interp(edad, *PUNTOS_CURVA_EDAD))

def puntaje_std(datos_sensor, medida: str, lecturas: int = 30, umbral=None):
    """Ruido del sensor: desviacion estandar de los saltos entre lecturas consecutivas (ultimas n, sin NaN).
    Se miden los saltos y no los valores para que el ciclo diario normal de temperatura/humedad no cuente como ruido.
    Puntaje = max(0, 1 - std/umbral) * 100. Umbral por defecto en UMBRAL_STD (provisional). Menos de 2 lecturas validas -> 0.
    Si hay al menos MIN_LECTURAS_CONGELADO lecturas validas y todas son identicas (sensor congelado) -> 0."""
    if umbral is None:
        umbral = UMBRAL_STD[medida]
    if umbral <= 0:
        raise ValueError(f"umbral debe ser positivo (recibido {umbral})")  # CORRECCION: umbral 0 lanzaba ZeroDivisionError
    # CORRECCION: los infinitos (+-inf) se tratan como vacios; antes np.std daba NaN con RuntimeWarning y el 0 salia de casualidad (max(0, nan))
    validas = datos_ultimos_lecturas(lecturas, datos_sensor).replace([np.inf, -np.inf], np.nan).dropna(subset=[medida])
    if len(validas) >= MIN_LECTURAS_CONGELADO and validas[medida].nunique() == 1:
        return 0.0  # sensor congelado: repite exactamente el mismo valor (ruido 0 no es sano, es un sensor atascado)
    saltos = validas[medida].diff().dropna()
    if saltos.empty:
        return 0.0
    std = float(np.std(saltos.to_numpy(), ddof=0))
    return float(max(0, 1 - std / umbral) * 100)

# algunas pruebas rapidas

# Puntaje con edad sensor
"""
for sensor in lista_sensores:
    print(puntaje_edad_sensor(pd.Timestamp("2024-03-15"), cargar_datos_sensor(sensor)["fecha"].max()))
"""

# Puntaje con edad sensor simulando edades
"""
print(puntaje_edad_sensor(pd.Timestamp("2024-03-15"), pd.Timestamp("2026-09-15")))
print(puntaje_edad_sensor(pd.Timestamp("2024-03-15"), pd.Timestamp("2028-03-15")))
print(puntaje_edad_sensor(pd.Timestamp("2024-03-15"), pd.Timestamp("2024-04-15")))
"""
# Puntaje con NaN
"""
for sensor in lista_sensores:
    print(puntaje_porcentaje_NaN(cargar_datos_sensor(sensor), "humedad"))
    print(puntaje_porcentaje_NaN(cargar_datos_sensor(sensor), "temperatura"))
"""

#se prueba saltos imposibles
"""
print(puntaje_saltos_imposibles(cargar_datos_sensor(lista_sensores[8]), "temperatura", 60))
"""
#se prueba el puntaje de saltos imposibles
"""
lista_sensores_hibridos = sensores[sensores["tipo_sensor"] == "hibrido"]
lista_sensores_hibridos_ids = lista_sensores_hibridos["sensor_id"].tolist()
for sensor in lista_sensores_hibridos_ids:
    print(puntaje_saltos_imposibles(cargar_datos_sensor(sensor), "humedad", 60, 48))
    """

# se prueba puntaje de saltos imposibles con datos mas raros
"""
print(puntaje_saltos_imposibles(df_danado, "humedad", 10))
"""