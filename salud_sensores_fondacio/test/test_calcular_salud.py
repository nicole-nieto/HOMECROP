import numpy as np
import pandas as pd
import pytest

from rutas_config import RUTA_LECTURAS, RUTA_SENSORES
from src import calcular_salud
from src.calcular_salud import COLUMNAS_SALIDA, calcular, main
from src.formula_salud_sensor import salud_todos_los_sensores

# Regla (puente hacia el dashboard): CSV de lecturas + CSV de sensores -> CSV con la salud de cada sensor.
# Los errores del contrato de datos impiden escribir la salida (codigo 1); un archivo ilegible da codigo 2.
AHORA = pd.Timestamp("2026-11-25 12:00")


def escribir_csvs(tmp_path, lecturas, sensores):
    ruta_l, ruta_s = tmp_path / "lecturas.csv", tmp_path / "sensores.csv"
    lecturas.to_csv(ruta_l, index=False)
    sensores.to_csv(ruta_s, index=False)
    return ruta_l, ruta_s


def catalogo(*ids, tipo="hibrido"):
    return pd.DataFrame({"sensor_id": list(ids), "categoria_sensor": "DHT22", "tipo_sensor": tipo,
                         "material_a_medir": "aire", "fecha_adquisicion": pd.Timestamp("2026-11-25 12:00")})


def lecturas_sanas(sensor_id="S001", n=30, intervalo=60, fin=AHORA):
    return pd.DataFrame({
        "sensor_id": sensor_id, "fecha": pd.date_range(end=fin, periods=n, freq=f"{intervalo}min"),
        "temperatura": [10 + 0.1 * i for i in range(n)], "humedad": [60 + 0.2 * i for i in range(n)],
        "intervalo_medicion": intervalo})


def argumentos(ruta_l, ruta_s, salida, *extra, ahora=AHORA):
    return ["--lecturas", str(ruta_l), "--sensores", str(ruta_s), "--salida", str(salida), "--ahora", str(ahora), *extra]


class TestCalcular:

    def test_devuelve_una_fila_por_sensor_con_las_columnas_acordadas(self):
        """La tabla de salida tiene el formato que consumira el dashboard.
        Entrada: dos sensores sanos con lecturas hasta 'ahora'
        Esperado: columnas COLUMNAS_SALIDA en ese orden y una fila por sensor"""
        lec = pd.concat([lecturas_sanas("S001"), lecturas_sanas("S002")], ignore_index=True)
        t = calcular(lec, catalogo("S001", "S002"), ahora=AHORA)
        assert list(t.columns) == COLUMNAS_SALIDA
        assert t["sensor_id"].tolist() == ["S001", "S002"]

    def test_la_salud_coincide_con_la_formula(self):
        """El puente no recalcula nada: reutiliza la formula del modulo.
        Entrada: los CSV reales de los 16 sensores
        Esperado: salud y componentes identicos a salud_todos_los_sensores"""
        lec = pd.read_csv(RUTA_LECTURAS, parse_dates=["fecha"])
        sens = pd.read_csv(RUTA_SENSORES, parse_dates=["fecha_adquisicion"])
        esperado = salud_todos_los_sensores(lec, sens)
        t = calcular(lec, sens, ahora=AHORA)
        pd.testing.assert_frame_equal(t[list(esperado.columns)], esperado)

    def test_incluye_ultima_lectura_y_dias_sin_datos(self):
        """El dashboard debe poder mostrar cuanto lleva un sensor sin reportar (el puntaje solo mira sus ultimas lecturas).
        Entrada: S001 con ultima lectura hace 2,5 dias respecto de 'ahora'
        Esperado: ultima_lectura correcta, dias_sin_datos = 2.5 y calculado_el = 'ahora'"""
        lec = lecturas_sanas(fin=AHORA - pd.Timedelta(days=2, hours=12))
        t = calcular(lec, catalogo("S001"), ahora=AHORA)
        assert t.loc[0, "ultima_lectura"] == lec["fecha"].max()
        assert t.loc[0, "dias_sin_datos"] == pytest.approx(2.5)
        assert t.loc[0, "calculado_el"] == AHORA

    def test_la_ultima_lectura_es_la_de_cada_sensor(self):
        """Cada sensor reporta su propia ultima fecha, no la del conjunto.
        Entrada: S001 con lecturas hasta 'ahora' y S002 hasta hace 1 dia
        Esperado: dias_sin_datos 0 para S001 y 1 para S002"""
        lec = pd.concat([lecturas_sanas("S001"), lecturas_sanas("S002", fin=AHORA - pd.Timedelta(days=1))], ignore_index=True)
        t = calcular(lec, catalogo("S001", "S002"), ahora=AHORA).set_index("sensor_id")
        assert t["dias_sin_datos"].tolist() == pytest.approx([0, 1])

    def test_sin_fecha_de_referencia_no_calcula_dias_sin_datos(self):
        """Sin 'ahora' no se inventa una referencia.
        Entrada: calcular sin el parametro ahora
        Esperado: dias_sin_datos = NaN y calculado_el vacio"""
        t = calcular(lecturas_sanas(), catalogo("S001"))
        assert np.isnan(t.loc[0, "dias_sin_datos"]) and pd.isna(t.loc[0, "calculado_el"])

    def test_sensor_sin_lecturas_sale_con_salud_cero_y_sin_ultima_lectura(self):
        """Un sensor catalogado que no reporta aparece en la tabla (para que el dashboard lo muestre en rojo).
        Entrada: catalogo con S001 y S002, lecturas solo de S001
        Esperado: S002 con salud 0, ultima_lectura vacia y dias_sin_datos vacio"""
        t = calcular(lecturas_sanas("S001"), catalogo("S001", "S002"), ahora=AHORA).set_index("sensor_id")
        assert t.loc["S002", "salud"] == 0.0
        assert pd.isna(t.loc["S002", "ultima_lectura"]) and np.isnan(t.loc["S002", "dias_sin_datos"])

    def test_sin_ninguna_lectura_no_lanza_error(self):
        """Un export vacio no debe romper el calculo.
        Entrada: lecturas con las columnas pero sin filas
        Esperado: una fila por sensor con salud 0"""
        t = calcular(lecturas_sanas().iloc[0:0], catalogo("S001"), ahora=AHORA)
        assert t["salud"].tolist() == [0.0] and pd.isna(t.loc[0, "ultima_lectura"])

    def test_n_cambia_cuantas_lecturas_se_evaluan(self):
        """El parametro N llega hasta cada puntaje.
        Entrada: 40 lecturas de un sensor hibrido con solo la ultima temperatura imposible (85 C); N = 10 y N = 40
        Esperado: medidas_imposibles = 50 con N = 10 (temperatura 0 por 10 % y humedad 100) y 87.5 con N = 40 (temperatura 75 por 2,5 %)"""
        lec = lecturas_sanas(n=40)
        lec.loc[lec.index[-1], "temperatura"] = 85.0
        con_10 = calcular(lec, catalogo("S001"), lecturas_n=10, ahora=AHORA).loc[0, "medidas_imposibles"]
        con_40 = calcular(lec, catalogo("S001"), lecturas_n=40, ahora=AHORA).loc[0, "medidas_imposibles"]
        assert con_10 == pytest.approx(50)
        assert con_40 == pytest.approx(87.5)


class TestMain:

    def test_escribe_el_csv_de_salud(self, tmp_path):
        """Camino feliz de la linea de comandos.
        Entrada: CSV de un sensor sano y su catalogo
        Esperado: codigo 0 y un CSV con una fila, la salud ~100 y las columnas acordadas"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas(), catalogo("S001"))
        salida = tmp_path / "salud.csv"
        codigo = main(argumentos(ruta_l, ruta_s, salida))
        assert codigo == 0
        t = pd.read_csv(salida)
        assert list(t.columns) == COLUMNAS_SALIDA and len(t) == 1
        assert t.loc[0, "sensor_id"] == "S001" and t.loc[0, "salud"] == pytest.approx(100, abs=0.01)

    def test_la_salida_se_puede_leer_de_vuelta_con_fechas_iso(self, tmp_path):
        """El dashboard (PHP/MySQL) necesita fechas en formato ISO 8601, no el formato de Excel.
        Entrada: ejecucion normal con 'ahora' = 2026-11-25 12:00
        Esperado: ultima_lectura y calculado_el con el formato AAAA-MM-DD HH:MM:SS"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas(), catalogo("S001"))
        salida = tmp_path / "salud.csv"
        main(argumentos(ruta_l, ruta_s, salida))
        t = pd.read_csv(salida, dtype=str)
        assert t.loc[0, "ultima_lectura"] == "2026-11-25 12:00:00"
        assert t.loc[0, "calculado_el"] == "2026-11-25 12:00:00"

    def test_un_sensor_sin_lecturas_deja_las_fechas_vacias_en_el_csv(self, tmp_path):
        """Un sensor que no reporta se publica con salud 0 y sin fechas (celdas vacias, no 'NaT').
        Entrada: catalogo con S001 y S002, lecturas solo de S001
        Esperado: la fila de S002 trae salud 0 y ultima_lectura y dias_sin_datos vacios"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas(), catalogo("S001", "S002"))
        salida = tmp_path / "salud.csv"
        assert main(argumentos(ruta_l, ruta_s, salida)) == 0
        fila = pd.read_csv(salida, dtype=str, keep_default_na=False).set_index("sensor_id").loc["S002"]
        assert fila["salud"] == "0.0" and fila["ultima_lectura"] == "" and fila["dias_sin_datos"] == ""

    def test_redondea_a_dos_decimales(self, tmp_path):
        """Los puntajes se guardan legibles, no con 15 decimales.
        Entrada: datos reales de los 16 sensores
        Esperado: ningun puntaje ni dias_sin_datos del CSV tiene mas de 2 decimales"""
        salida = tmp_path / "salud.csv"
        assert main(["--salida", str(salida), "--ahora", "2026-11-22 10:17"]) == 0
        crudo = pd.read_csv(salida, dtype=str)
        for col in ["salud", "medidas_imposibles", "saltos_imposibles", "porcentaje_nan", "ruido_std", "edad", "dias_sin_datos"]:
            assert all(len(v.split(".")[-1]) <= 2 for v in crudo[col]), col

    def test_con_los_datos_reales_calcula_16_sensores(self, tmp_path):
        """Prueba de extremo a extremo con los CSV del proyecto y sus rutas por defecto.
        Entrada: main() sin lecturas ni sensores (usa datos/lecturas.csv y datos/sensores.csv)
        Esperado: codigo 0 y 16 filas con salud entre 0 y 100"""
        salida = tmp_path / "salud.csv"
        assert main(["--salida", str(salida), "--ahora", "2026-11-22"]) == 0
        t = pd.read_csv(salida)
        assert len(t) == 16 and t["salud"].between(0, 100).all()

    def test_sin_ahora_usa_la_hora_actual_de_bogota(self, tmp_path):
        """En produccion no se pasa --ahora: se toma el reloj.
        Entrada: main() sin --ahora con datos reales (de hace semanas)
        Esperado: calculado_el cercano a la hora actual y dias_sin_datos grande (> 1)"""
        salida = tmp_path / "salud.csv"
        antes = calcular_salud._ahora_por_defecto()
        assert main(["--salida", str(salida)]) == 0
        t = pd.read_csv(salida, parse_dates=["calculado_el"])
        assert abs(t.loc[0, "calculado_el"] - antes) < pd.Timedelta(minutes=5)
        assert (t["dias_sin_datos"] > 1).all()

    def test_la_hora_por_defecto_no_tiene_zona_horaria(self):
        """El contrato de datos usa hora local de Bogota sin zona; si 'ahora' trajera zona se mezclaria con los datos.
        Entrada: _ahora_por_defecto()
        Esperado: Timestamp sin zona y cercano a la hora de Bogota"""
        ahora = calcular_salud._ahora_por_defecto()
        assert ahora.tzinfo is None
        assert abs(ahora - pd.Timestamp.now(tz="America/Bogota").tz_localize(None)) < pd.Timedelta(minutes=5)

    def test_advertencias_se_imprimen_pero_no_bloquean(self, tmp_path, capsys):
        """Los avisos van a la salida de errores para que el equipo los vea sin romper el calculo.
        Entrada: sensor con intervalo_medicion = 10 pero lecturas cada 60 minutos
        Esperado: codigo 0, el CSV existe y stderr muestra 'ADVERTENCIA A-INTERVALO-DECLARADO [S001]'"""
        lec = lecturas_sanas()
        lec["intervalo_medicion"] = 10
        ruta_l, ruta_s = escribir_csvs(tmp_path, lec, catalogo("S001"))
        salida = tmp_path / "salud.csv"
        codigo = main(argumentos(ruta_l, ruta_s, salida))
        assert codigo == 0 and salida.exists()
        assert "ADVERTENCIA A-INTERVALO-DECLARADO [S001]" in capsys.readouterr().err

    def test_un_error_de_datos_devuelve_1_y_no_escribe_la_salida(self, tmp_path, capsys):
        """No se publica una salud calculada sobre datos que incumplen el contrato.
        Entrada: lecturas de un sensor que no esta en el catalogo
        Esperado: codigo 1, no se crea el CSV y stderr menciona E-LECTURA-HUERFANA"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas("S099"), catalogo("S001"))
        salida = tmp_path / "salud.csv"
        codigo = main(argumentos(ruta_l, ruta_s, salida))
        assert codigo == 1 and not salida.exists()
        err = capsys.readouterr().err
        assert "ERROR E-LECTURA-HUERFANA [S099]" in err and "no se calculo la salud" in err

    def test_un_error_de_datos_no_borra_la_salida_anterior(self, tmp_path):
        """Si falla, el dashboard sigue viendo el ultimo calculo bueno.
        Entrada: un salud.csv previo y una ejecucion con datos invalidos
        Esperado: codigo 1 y el contenido anterior intacto"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas("S099"), catalogo("S001"))
        salida = tmp_path / "salud.csv"
        salida.write_text("anterior", encoding="utf-8")
        assert main(argumentos(ruta_l, ruta_s, salida)) == 1
        assert salida.read_text(encoding="utf-8") == "anterior"

    def test_la_salida_nueva_reemplaza_a_la_anterior_sin_dejar_temporales(self, tmp_path):
        """La escritura es atomica: el dashboard nunca lee un CSV a medias ni quedan archivos .tmp.
        Entrada: un salud.csv previo y una ejecucion correcta
        Esperado: el archivo trae los datos nuevos y la carpeta solo tiene los 3 CSV"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas(), catalogo("S001"))
        salida = tmp_path / "salud.csv"
        salida.write_text("anterior", encoding="utf-8")
        assert main(argumentos(ruta_l, ruta_s, salida)) == 0
        assert salida.read_text(encoding="utf-8").startswith("sensor_id,salud")
        assert sorted(p.name for p in tmp_path.iterdir()) == ["lecturas.csv", "salud.csv", "sensores.csv"]

    def test_si_falla_la_escritura_no_queda_un_temporal_ni_se_pierde_la_salida(self, tmp_path):
        """Un fallo al escribir (por ejemplo una tabla invalida) limpia el temporal y conserva la salida anterior.
        Entrada: _escribir_atomico con un objeto que lanza error al escribir y un salud.csv previo
        Esperado: el error se propaga, el salud.csv previo queda intacto y no hay archivos .tmp"""
        class Roto:
            def to_csv(self, *a, **k):
                raise RuntimeError("disco lleno")
        salida = tmp_path / "salud.csv"
        salida.write_text("anterior", encoding="utf-8")
        with pytest.raises(RuntimeError):
            calcular_salud._escribir_atomico(Roto(), salida)
        assert salida.read_text(encoding="utf-8") == "anterior"
        assert [p.name for p in tmp_path.iterdir()] == ["salud.csv"]

    def test_archivo_inexistente_devuelve_2(self, tmp_path, capsys):
        """Una ruta mal escrita no debe terminar en un traceback.
        Entrada: --lecturas apuntando a un archivo que no existe
        Esperado: codigo 2 y un mensaje legible en stderr"""
        codigo = main(["--lecturas", str(tmp_path / "no_existe.csv"), "--salida", str(tmp_path / "s.csv")])
        assert codigo == 2 and "No se pudo leer" in capsys.readouterr().err

    def test_csv_vacio_devuelve_2(self, tmp_path):
        """Un archivo de 0 bytes (export que fallo) es un error de lectura, no un traceback.
        Entrada: lecturas.csv de 0 bytes
        Esperado: codigo 2"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas(), catalogo("S001"))
        ruta_l.write_text("", encoding="utf-8")
        assert main(argumentos(ruta_l, ruta_s, tmp_path / "s.csv")) == 2

    def test_csv_sin_columna_fecha_devuelve_2(self, tmp_path):
        """parse_dates sobre una columna inexistente es un ValueError de pandas: se traduce a un mensaje.
        Entrada: lecturas.csv sin la columna fecha
        Esperado: codigo 2"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas().drop(columns=["fecha"]), catalogo("S001"))
        assert main(argumentos(ruta_l, ruta_s, tmp_path / "s.csv")) == 2

    def test_la_opcion_n_se_respeta(self, tmp_path):
        """--n llega a las funciones de puntaje.
        Entrada: 40 lecturas con un valor imposible en la ultima; --n 10 y --n 40
        Esperado: la salud con --n 10 es menor que con --n 40"""
        lec = lecturas_sanas(n=40)
        lec.loc[lec.index[-1], "temperatura"] = 85.0
        ruta_l, ruta_s = escribir_csvs(tmp_path, lec, catalogo("S001"))
        salud = {}
        for n in (10, 40):
            salida = tmp_path / f"s{n}.csv"
            main(argumentos(ruta_l, ruta_s, salida, "--n", str(n)))
            salud[n] = pd.read_csv(salida).loc[0, "salud"]
        assert salud[10] < salud[40]

    def test_no_modifica_los_csv_de_entrada(self, tmp_path):
        """Calcular la salud solo lee.
        Entrada: los CSV de entrada antes y despues de ejecutar main
        Esperado: contenido de bytes identico"""
        ruta_l, ruta_s = escribir_csvs(tmp_path, lecturas_sanas(), catalogo("S001"))
        antes = (ruta_l.read_bytes(), ruta_s.read_bytes())
        main(argumentos(ruta_l, ruta_s, tmp_path / "s.csv"))
        assert (ruta_l.read_bytes(), ruta_s.read_bytes()) == antes

    def test_sin_n_se_evaluan_30_lecturas(self, tmp_path):
        """El valor por defecto de --n es 30, el acordado en la reunion.
        Entrada: 40 lecturas con una temperatura imposible justo en la lectura 31 contando desde la ultima, sin pasar --n
        Esperado: la salida es igual a la de --n 30 (la lectura imposible queda fuera) y distinta a la de --n 31"""
        lec = lecturas_sanas(n=40)
        lec.loc[lec.index[-31], "temperatura"] = 85.0
        ruta_l, ruta_s = escribir_csvs(tmp_path, lec, catalogo("S001"))
        salud = {}
        for etiqueta, extra in (("defecto", []), ("n30", ["--n", "30"]), ("n31", ["--n", "31"])):
            salida = tmp_path / f"{etiqueta}.csv"
            assert main(argumentos(ruta_l, ruta_s, salida, *extra)) == 0
            salud[etiqueta] = pd.read_csv(salida).loc[0, "medidas_imposibles"]
        assert salud["defecto"] == salud["n30"] == 100 and salud["n31"] < 100

    def test_el_temporal_se_crea_junto_a_la_salida(self, tmp_path):
        """El renombrado atomico solo es seguro dentro del mismo disco: el temporal debe estar en la carpeta de la salida.
        Entrada: _escribir_atomico con una ruta dentro de una carpeta temporal, espiando donde se crea el archivo temporal
        Esperado: mkstemp se llama con dir igual a la carpeta de la salida"""
        from unittest import mock
        import tempfile
        with mock.patch.object(tempfile, "mkstemp", wraps=tempfile.mkstemp) as espia:
            calcular_salud._escribir_atomico(pd.DataFrame({"a": [1]}), tmp_path / "salud.csv")
        assert espia.call_args.kwargs["dir"] == str(tmp_path)
