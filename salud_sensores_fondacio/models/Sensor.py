from datetime import date
from sqlmodel import SQLModel, Field, Enum

class TipoSensor(str, Enum):
    TEMPERATURA_TIERRA = "temperatura_tierra"
    HUMEDAD_TIERRA = "humedad_tierra"
    HIBRIDO_TIERRA = "hibrido_tierra"
    TEMPERATURA_AIRE = "temperatura_aire"
    HUMEDAD_AIRE = "humedad_aire"
    HIBRIDO_AIRE = "hibrido_aire"

class Sensor(SQLModel, table=True):
    sensor_id: int | None = Field(default=None, primary_key=True)
    categoria: str = Field(...)
    tipo_sensor: TipoSensor = Field(...)
    fecha_adquisicion: date = Field(...)
    puntaje: float