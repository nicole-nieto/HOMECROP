"""Configuracion comun de pytest.

- Al estar en la raiz del proyecto, pytest agrega esta carpeta al sys.path, asi
  `from src.variables_salud import ...` funciona con `pytest` a secas.
- `crear_df` es una fabrica de DataFrames simulados (como dijo el companero:
  diccionario -> pd.DataFrame, con las columnas EXACTAS del CSV, en minuscula).
"""
import numpy as np
import pandas as pd
import pytest


@pytest.fixture
def crear_df():
    def _crear(temperaturas, humedades=None, intervalo_min=10, inicio="2026-11-23 08:00", sensor_id="S001"):
        n = len(temperaturas)
        return pd.DataFrame({
            "sensor_id": [sensor_id] * n,
            "fecha": pd.date_range(inicio, periods=n, freq=f"{intervalo_min}min"),
            "temperatura": temperaturas,
            "humedad": humedades if humedades is not None else [70.0] * n,
        })
    return _crear


@pytest.fixture
def nan():
    return np.nan
