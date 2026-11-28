import pandas as pd

from src.formula_salud_sensor import salud_sensor
from src.variables_salud import (
    LIMITE_TEMPERATURA,
    puntaje_medidas_imposibles,
    puntaje_saltos_imposibles,
)

# LIMITACIONES CONOCIDAS: comportamientos de la logica actual que el equipo debe decidir si cambia.
# Estas pruebas NO dicen que el comportamiento sea correcto: fijan lo que hoy hace el codigo, para que
# cualquier cambio (a favor o en contra) sea una decision consciente y quede registrado en el Excel.
HIBRIDO = {"tipo_sensor": "hibrido", "fecha_adquisicion": pd.Timestamp("2026-10-01")}


class TestLimitacionesConocidas:

    def test_un_sensor_que_dejo_de_reportar_conserva_su_salud(self, crear_df):
        """La salud mira las ultimas N lecturas, no cuanto hace que fueron: un sensor muerto hace semanas sigue viendose sano.
        Entrada: 30 lecturas sanas de octubre; la formula no recibe la fecha actual
        Esperado: salud ~100 (por eso calcular_salud.py agrega dias_sin_datos y validar_datos avisa A-SENSOR-DESACTUALIZADO)
        Nota: PENDIENTE DE DECISION: agregar un componente de frescura o que el dashboard use dias_sin_datos."""
        n = 30
        df = crear_df([10 + 0.1 * i for i in range(n)], humedades=[60 + 0.2 * i for i in range(n)], inicio="2026-10-01 00:00", intervalo_min=60)
        assert salud_sensor(df, HIBRIDO)["salud"] > 99.9

    def test_una_temperatura_plausible_de_29_grados_cuenta_como_imposible(self, crear_df):
        """El limite 0-27 C es un rango esperado en el invernadero, no un limite fisico del sensor: 29.2 C (dato real de la demo del equipo de dia) se marca como imposible.
        Entrada: 30 lecturas con 3 temperaturas de 29.2, 27.3 y 28.0 C (10 %)
        Esperado: puntaje de medidas imposibles = 0
        Nota: PENDIENTE DE DECISION: usar limites fisicos del sensor (p. ej. -40 a 80 C) para 'imposible' y dejar 0-27 como alerta agronomica."""
        temps = [20.0] * 27 + [29.2, 27.3, 28.0]
        assert puntaje_medidas_imposibles(crear_df(temps), *LIMITE_TEMPERATURA, "temperatura") == 0

    def test_lecturas_con_la_misma_fecha_generan_saltos_imposibles_falsos(self, crear_df):
        """Con dos lecturas en el mismo instante el tiempo transcurrido es 0 y cualquier cambio se considera un salto imposible.
        Entrada: 10 lecturas cada 10 min y una repetida en la misma fecha con 1 C de diferencia
        Esperado: puntaje de saltos imposibles < 100 aunque el cambio es minimo
        Nota: validar_datos reporta E-LECTURA-DUPLICADA; el equipo de dia debe evitar duplicados al exportar."""
        df = crear_df([20.0] * 10)
        repetida = df.iloc[[4]].assign(temperatura=21.0)
        assert puntaje_saltos_imposibles(pd.concat([df, repetida]), "temperatura") < 100

    def test_un_salto_de_30_grados_en_datos_horarios_no_se_detecta(self, crear_df):
        """Con lecturas cada 60 min el salto maximo permitido es 1.2 x 60 = 72 C: ningun salto fisico se marca.
        Entrada: 10 lecturas horarias de 20 C con una de 50 C
        Esperado: puntaje de saltos imposibles = 100
        Nota: PENDIENTE DE DECISION: agregar un tope absoluto de variacion por intervalo (p. ej. 10 C entre lecturas)."""
        temps = [20.0] * 4 + [50.0] + [20.0] * 5
        assert puntaje_saltos_imposibles(crear_df(temps, intervalo_min=60), "temperatura") == 100

    def test_una_medicion_anterior_a_la_adquisicion_da_edad_perfecta(self, crear_df):
        """Medir antes de adquirir el sensor es un dato inconsistente, pero la curva de edad lo trata como sensor nuevo.
        Entrada: sensor adquirido un ano despues de su ultima lectura
        Esperado: componente de edad = 100
        Nota: validar_datos reporta A-LECTURA-ANTERIOR-A-ADQUISICION."""
        n = 30
        df = crear_df([10.0 + 0.1 * i for i in range(n)], humedades=[60 + 0.2 * i for i in range(n)])
        info = {"tipo_sensor": "hibrido", "fecha_adquisicion": pd.Timestamp("2027-11-23")}
        assert salud_sensor(df, info)["componentes"]["edad"] == 100
