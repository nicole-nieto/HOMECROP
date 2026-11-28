from sqlmodel import SQLModel, Field
from datetime import date

class Lecturas(SQLModel, table=True):
    lectura_id: int | None = Field(default=None, primary_key=True)
    sensor_id: int = Field(foreign_key="sensor.sensor_id")
    fecha: date = Field(...)
    temperatura: float | None = Field(default=None)
    humedad: float | None = Field(default=None)
    intervalo_medicion: int = Field(...)

    lista de medias = session.get(medidas)

    for i in lista de medidas:
