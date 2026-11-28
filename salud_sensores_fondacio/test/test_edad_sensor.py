import pandas as pd
import pytest

from src.variables_salud import puntaje_edad_sensor

# Curva (reunion): 0 anios = 100, 2.5 anios = 50, 5 anios o mas = 0 (interpolacion lineal).
# Anio = 365.2 dias (compensa bisiestos).
ADQUISICION = pd.Timestamp("2024-03-15")


def despues_de(dias):
    return ADQUISICION + pd.Timedelta(days=dias)


class TestEdadSensor:

    def test_sensor_nuevo_da_100(self):
        """Un sensor recien adquirido tiene el puntaje maximo.
        Entrada: ultima medicion el mismo dia de la adquisicion (0 dias)
        Esperado: 100"""
        assert puntaje_edad_sensor(ADQUISICION, ADQUISICION) == 100

    def test_dos_anios_y_medio_da_50(self):
        """A la mitad de la vida util (2.5 anios = 913 dias) el puntaje es 50.
        Entrada: 913 dias entre adquisicion y ultima medicion
        Esperado: 50"""
        assert puntaje_edad_sensor(ADQUISICION, despues_de(913)) == pytest.approx(50, abs=0.1)

    def test_cinco_anios_da_cero(self):
        """A los 5 anios (1826 dias) el puntaje es 0.
        Entrada: 1826 dias
        Esperado: 0"""
        assert puntaje_edad_sensor(ADQUISICION, despues_de(1826)) == pytest.approx(0, abs=0.1)

    def test_mas_de_cinco_anios_se_queda_en_cero(self):
        """Pasados 5 anios el puntaje no es negativo.
        Entrada: 10 anios (3652 dias)
        Esperado: 0"""
        assert puntaje_edad_sensor(ADQUISICION, despues_de(3652)) == 0

    def test_tramo_intermedio_interpola_linealmente(self):
        """Entre 0 y 2.5 anios el puntaje baja de forma lineal.
        Entrada: 1.25 anios (~456 dias)
        Esperado: ~75"""
        assert puntaje_edad_sensor(ADQUISICION, despues_de(456)) == pytest.approx(75, abs=0.5)

    def test_ejemplo_de_la_reunion(self):
        """Ejemplo del codigo del companero: adquirido 2024-03-15, medicion 2026-09-15.
        Entrada: Timestamp 2024-03-15 y 2026-09-15
        Esperado: ~50 (2.5 anios)"""
        puntaje = puntaje_edad_sensor(pd.Timestamp("2024-03-15"), pd.Timestamp("2026-09-15"))
        assert puntaje == pytest.approx(50, abs=1)

    def test_mas_viejo_nunca_puntua_mas_alto(self):
        """El puntaje es no creciente con la edad.
        Entrada: edades de 0, 200, 600, 1200, 1800 y 2500 dias
        Esperado: lista de puntajes ordenada de mayor a menor"""
        puntajes = [puntaje_edad_sensor(ADQUISICION, despues_de(d)) for d in (0, 200, 600, 1200, 1800, 2500)]
        assert puntajes == sorted(puntajes, reverse=True)

    def test_edad_negativa_da_100(self):
        """Documenta el comportamiento actual: una medicion anterior a la adquisicion no penaliza.
        Entrada: ultima medicion 1 anio ANTES de la adquisicion
        Esperado: 100"""
        assert puntaje_edad_sensor(despues_de(365), ADQUISICION) == 100

    def test_devuelve_float_entre_0_y_100(self):
        """El puntaje siempre es un float en [0, 100].
        Entrada: 700 dias
        Esperado: float en [0, 100]"""
        puntaje = puntaje_edad_sensor(ADQUISICION, despues_de(700))
        assert isinstance(puntaje, float) and 0 <= puntaje <= 100

    def test_fecha_vacia_da_cero(self):
        """Sin fecha de adquisicion o de medicion no hay edad calculable.
        Entrada: fecha_adquisicion = NaT, y luego ultima_medicion = NaT
        Esperado: 0 en ambos casos (antes devolvia NaN)"""
        assert puntaje_edad_sensor(pd.NaT, ADQUISICION) == 0
        assert puntaje_edad_sensor(ADQUISICION, pd.NaT) == 0

    def test_fechas_con_zona_horaria_funcionan(self):
        """Adquisicion y ultima medicion con la misma zona se pueden restar.
        Entrada: ambas fechas con zona America/Bogota y 913 dias de diferencia
        Esperado: 50"""
        adq = ADQUISICION.tz_localize("America/Bogota")
        assert puntaje_edad_sensor(adq, adq + pd.Timedelta(days=913)) == pytest.approx(50, abs=0.1)

    def test_mezclar_fechas_con_y_sin_zona_lanza_error(self):
        """Pandas no permite restar fechas con y sin zona horaria; el error debe ser explicito, no un puntaje inventado.
        Entrada: adquisicion sin zona y ultima medicion con zona
        Esperado: TypeError (src/validar_datos.py lo avisa antes como E-ZONA-HORARIA)"""
        with pytest.raises(TypeError):
            puntaje_edad_sensor(ADQUISICION, ADQUISICION.tz_localize("America/Bogota"))

    def test_la_edad_se_mide_en_dias_completos(self):
        """Las horas sueltas no cuentan: se usan los dias completos transcurridos.
        Entrada: 913 dias y 23 horas vs 913 dias exactos
        Esperado: el mismo puntaje"""
        assert puntaje_edad_sensor(ADQUISICION, despues_de(913) + pd.Timedelta(hours=23)) == puntaje_edad_sensor(ADQUISICION, despues_de(913))

    def test_un_dia_antes_de_los_5_anios_aun_tiene_puntaje(self):
        """El borde de la curva es continuo: justo antes del limite todavia queda un poco de puntaje.
        Entrada: 1825 dias (un dia menos que 5 anios de 365.2)
        Esperado: mayor que 0 y menor que 1"""
        assert 0 < puntaje_edad_sensor(ADQUISICION, despues_de(1825)) < 1
