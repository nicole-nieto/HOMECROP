import pytest

from src.variables_salud import (
    puntaje_medidas_imposibles,
    puntaje_porcentaje_NaN,
    puntaje_saltos_imposibles,
    puntaje_std,
)
from src.formula_salud_sensor import salud_sensor

# Regla (integridad): calcular un puntaje nunca debe alterar los datos que recibe.
FUNCIONES = {
    "medidas_imposibles": lambda df: puntaje_medidas_imposibles(df, 0, 27, "temperatura"),
    "saltos_imposibles": lambda df: puntaje_saltos_imposibles(df, "temperatura"),
    "porcentaje_nan": lambda df: puntaje_porcentaje_NaN(df, "temperatura"),
    "ruido_std": lambda df: puntaje_std(df, "temperatura"),
    "salud_sensor": lambda df: salud_sensor(df, {"tipo_sensor": "hibrido", "fecha_adquisicion": "2026-01-01"}),
}


class TestNoEfectosColaterales:

    @pytest.mark.parametrize("nombre", list(FUNCIONES))
    def test_ninguna_funcion_de_puntaje_modifica_el_dataframe(self, crear_df, nan, nombre):
        """Calcular el puntaje deja intactos los datos de entrada (orden, valores, columnas y NaN).
        Entrada: DataFrame desordenado con NaN y valores fuera de rango, pasado a cada funcion de puntaje
        Esperado: el DataFrame despues del calculo es identico al de antes"""
        df = crear_df([20.0, nan, 85.0, 21.0, -3.0, 20.5, 20.2, nan, 20.1, 20.0]).iloc[::-1]
        antes = df.copy(deep=True)
        FUNCIONES[nombre](df)
        assert df.equals(antes)
