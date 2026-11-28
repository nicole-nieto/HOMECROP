import dataclasses

import numpy as np
import pandas as pd
import pytest

from src.validar_datos import (
    ADVERTENCIA,
    ERROR,
    Hallazgo,
    hay_errores,
    validar_datos,
)

# Regla (contrato de datos): antes de calcular la salud se revisa que las lecturas y el catalogo cumplan el contrato
# acordado con el equipo de dia. Los ERRORES bloquean el calculo; las ADVERTENCIAS no.
AHORA = pd.Timestamp("2026-11-25 12:00")


def sensores_ok(**cambios):
    base = {"sensor_id": ["S001"], "categoria_sensor": ["DHT22"], "tipo_sensor": ["hibrido"],
            "material_a_medir": ["aire"], "fecha_adquisicion": [pd.Timestamp("2026-01-01")]}
    base.update({k: v if isinstance(v, list) else [v] for k, v in cambios.items()})
    return pd.DataFrame(base)


def lecturas_ok(n=6, sensor_id="S001", intervalo=60, fin=AHORA, **cambios):
    fechas = pd.date_range(end=fin, periods=n, freq=f"{intervalo}min")
    base = {"sensor_id": [sensor_id] * n, "fecha": fechas, "temperatura": np.linspace(10, 12, n),
            "humedad": np.linspace(60, 62, n), "intervalo_medicion": [intervalo] * n}
    base.update(cambios)
    return pd.DataFrame(base)


def codigos(hallazgos):
    return {h.codigo for h in hallazgos}


class TestValidarDatos:

    def test_datos_correctos_no_tienen_hallazgos(self):
        """Lecturas y catalogo que cumplen el contrato no generan ni errores ni advertencias.
        Entrada: 6 lecturas horarias de un sensor hibrido catalogado, con intervalo_medicion = 60 y ultima lectura en 'ahora'
        Esperado: lista vacia y hay_errores = False"""
        h = validar_datos(lecturas_ok(), sensores_ok(), AHORA)
        assert h == []
        assert hay_errores(h) is False

    def test_columnas_de_lecturas_faltantes_son_un_error(self):
        """Sin las columnas acordadas no se puede evaluar nada.
        Entrada: lecturas sin la columna sensor_id
        Esperado: un error E-COLUMNAS-LECTURAS que nombra la columna faltante"""
        h = validar_datos(lecturas_ok().drop(columns=["sensor_id"]), sensores_ok())
        assert [x.codigo for x in h] == ["E-COLUMNAS-LECTURAS"]
        assert "sensor_id" in h[0].mensaje and h[0].nivel == ERROR

    def test_el_export_diario_del_equipo_de_dia_se_rechaza(self):
        """export_lecturas_csv.php hoy entrega promedios diarios, que no sirven para calcular la salud.
        Entrada: DataFrame con las columnas del export actual (fecha, temperatura, n_temp, humedad, n_hum, first_at, updated_at)
        Esperado: error E-COLUMNAS-LECTURAS que pide sensor_id e intervalo_medicion"""
        export = pd.DataFrame(columns=["fecha", "temperatura", "n_temp", "humedad", "n_hum", "first_at", "updated_at"])
        h = validar_datos(export, sensores_ok())
        assert codigos(h) == {"E-COLUMNAS-LECTURAS"}
        assert "sensor_id" in h[0].mensaje and "intervalo_medicion" in h[0].mensaje

    def test_columnas_del_catalogo_faltantes_son_un_error(self):
        """El catalogo debe traer tipo y fecha de adquisicion.
        Entrada: sensores sin la columna tipo_sensor
        Esperado: error E-COLUMNAS-SENSORES (y no se intenta evaluar sensor por sensor)"""
        h = validar_datos(lecturas_ok(), sensores_ok().drop(columns=["tipo_sensor"]), AHORA)
        assert [x.codigo for x in h] == ["E-COLUMNAS-SENSORES"]
        assert "tipo_sensor" in h[0].mensaje

    def test_fecha_como_texto_es_un_error(self):
        """Si el CSV no se leyo con fechas reales, ordenar y restar fechas daria resultados falsos.
        Entrada: columna fecha con cadenas de texto
        Esperado: error E-FECHA-TIPO"""
        lec = lecturas_ok()
        lec["fecha"] = lec["fecha"].dt.strftime("%Y-%m-%d %H:%M")
        assert codigos(validar_datos(lec, sensores_ok())) == {"E-FECHA-TIPO"}

    def test_fecha_vacia_es_un_error(self):
        """Una lectura sin fecha no se puede ordenar ni ubicar en el tiempo.
        Entrada: una lectura con fecha NaT
        Esperado: error E-FECHA-VACIA"""
        lec = lecturas_ok()
        lec.loc[2, "fecha"] = pd.NaT
        assert "E-FECHA-VACIA" in codigos(validar_datos(lec, sensores_ok(), AHORA))

    def test_sensor_id_vacio_es_un_error(self):
        """Una lectura sin sensor no se puede asignar a ningun puntaje.
        Entrada: una lectura con sensor_id vacio
        Esperado: error E-SENSOR-ID-VACIO"""
        lec = lecturas_ok()
        lec.loc[1, "sensor_id"] = None
        assert "E-SENSOR-ID-VACIO" in codigos(validar_datos(lec, sensores_ok(), AHORA))

    def test_valores_de_texto_son_un_error(self):
        """Texto en temperatura o humedad (por ejemplo 'ERR') haria fallar las comparaciones.
        Entrada: columna temperatura con una cadena 'ERR'
        Esperado: error E-VALOR-NO-NUMERICO"""
        lec = lecturas_ok(temperatura=["10", "11", "ERR", "12", "10", "11"])
        assert "E-VALOR-NO-NUMERICO" in codigos(validar_datos(lec, sensores_ok(), AHORA))

    def test_lecturas_de_un_sensor_que_no_esta_catalogado_son_un_error(self):
        """Lecturas huerfanas indican un sensor sin tipo ni fecha de adquisicion: no se puede calcular su salud.
        Entrada: lecturas del sensor S099 que no esta en el catalogo
        Esperado: error E-LECTURA-HUERFANA asociado a S099"""
        lec = pd.concat([lecturas_ok(), lecturas_ok(sensor_id="S099")], ignore_index=True)
        h = [x for x in validar_datos(lec, sensores_ok(), AHORA) if x.codigo == "E-LECTURA-HUERFANA"]
        assert len(h) == 1 and h[0].sensor_id == "S099" and h[0].nivel == ERROR

    def test_sensor_catalogado_sin_lecturas_es_solo_una_advertencia(self):
        """Un sensor nuevo o desconectado no debe bloquear el calculo de los demas.
        Entrada: catalogo con S001 y S002, lecturas solo de S001
        Esperado: advertencia A-SIN-LECTURAS para S002 y hay_errores = False"""
        sens = pd.concat([sensores_ok(), sensores_ok(sensor_id="S002")], ignore_index=True)
        h = validar_datos(lecturas_ok(), sens, AHORA)
        assert [(x.codigo, x.sensor_id, x.nivel) for x in h] == [("A-SIN-LECTURAS", "S002", ADVERTENCIA)]
        assert hay_errores(h) is False

    def test_sensor_repetido_en_el_catalogo_es_un_error(self):
        """Dos filas con el mismo sensor_id harian que sus lecturas se calculen dos veces.
        Entrada: catalogo con S001 dos veces
        Esperado: error E-SENSOR-DUPLICADO asociado a S001"""
        sens = pd.concat([sensores_ok(), sensores_ok()], ignore_index=True)
        h = [x for x in validar_datos(lecturas_ok(), sens, AHORA) if x.codigo == "E-SENSOR-DUPLICADO"]
        assert len(h) == 1 and h[0].sensor_id == "S001"

    def test_un_sensor_repetido_no_duplica_los_demas_avisos(self):
        """Aunque el catalogo repita un sensor, sus lecturas se revisan una sola vez.
        Entrada: catalogo con S001 dos veces y lecturas con intervalo mal declarado
        Esperado: un solo A-INTERVALO-DECLARADO"""
        sens = pd.concat([sensores_ok(), sensores_ok()], ignore_index=True)
        h = validar_datos(lecturas_ok(intervalo_medicion=[10] * 6), sens, AHORA)
        assert [x.codigo for x in h].count("A-INTERVALO-DECLARADO") == 1

    def test_sensor_id_vacio_en_el_catalogo_es_un_error(self):
        """Una fila del catalogo sin identificador no se puede cruzar con ninguna lectura.
        Entrada: catalogo con S001 y una fila sin sensor_id
        Esperado: error E-CATALOGO-ID-VACIO y el resto de la revision sigue funcionando"""
        sens = pd.concat([sensores_ok(), sensores_ok(sensor_id=None)], ignore_index=True)
        h = validar_datos(lecturas_ok(), sens, AHORA)
        assert codigos(h) == {"E-CATALOGO-ID-VACIO"} and h[0].nivel == ERROR

    def test_tipo_de_sensor_desconocido_es_un_error(self):
        """El tipo decide que variables se evaluan; uno desconocido no se adivina.
        Entrada: sensor con tipo_sensor 'presion'
        Esperado: error E-TIPO-SENSOR asociado al sensor, sin otros avisos de variables"""
        h = validar_datos(lecturas_ok(), sensores_ok(tipo_sensor="presion"), AHORA)
        assert [(x.codigo, x.sensor_id) for x in h] == [("E-TIPO-SENSOR", "S001")]

    def test_material_desconocido_es_una_advertencia(self):
        """El material no cambia el puntaje hoy, asi que solo se avisa.
        Entrada: sensor con material_a_medir 'agua'
        Esperado: advertencia A-MATERIAL, sin errores"""
        h = validar_datos(lecturas_ok(), sensores_ok(material_a_medir="agua"), AHORA)
        assert codigos(h) == {"A-MATERIAL"} and not hay_errores(h) and h[0].sensor_id == "S001"

    def test_fecha_de_adquisicion_vacia_es_una_advertencia(self):
        """Sin fecha de adquisicion el puntaje de edad queda en 0.
        Entrada: sensor con fecha_adquisicion vacia
        Esperado: advertencia A-ADQUISICION-VACIA"""
        h = validar_datos(lecturas_ok(), sensores_ok(fecha_adquisicion=pd.NaT), AHORA)
        assert codigos(h) == {"A-ADQUISICION-VACIA"} and h[0].nivel == ADVERTENCIA

    def test_fecha_de_adquisicion_como_texto_es_un_error(self):
        """Restar fechas de texto fallaria en el puntaje de edad.
        Entrada: fecha_adquisicion como cadena '2026-01-01'
        Esperado: error E-ADQUISICION-TIPO"""
        h = validar_datos(lecturas_ok(), sensores_ok(fecha_adquisicion="2026-01-01"), AHORA)
        assert codigos(h) == {"E-ADQUISICION-TIPO"}

    def test_lecturas_duplicadas_son_un_error(self):
        """Dos lecturas con la misma fecha dan un intervalo de 0 minutos y saltos 'imposibles' falsos.
        Entrada: dos lecturas del mismo sensor con la misma fecha
        Esperado: error E-LECTURA-DUPLICADA asociado a S001"""
        lec = lecturas_ok()
        lec.loc[3, "fecha"] = lec.loc[2, "fecha"]
        h = [x for x in validar_datos(lec, sensores_ok(), AHORA) if x.codigo == "E-LECTURA-DUPLICADA"]
        assert len(h) == 1 and h[0].sensor_id == "S001" and h[0].nivel == ERROR

    def test_la_misma_fecha_en_dos_sensores_distintos_no_es_un_duplicado(self):
        """Dos sensores miden al mismo tiempo: eso es normal.
        Entrada: S001 y S002 con exactamente las mismas fechas
        Esperado: sin hallazgos"""
        sens = pd.concat([sensores_ok(), sensores_ok(sensor_id="S002")], ignore_index=True)
        lec = pd.concat([lecturas_ok(), lecturas_ok(sensor_id="S002")], ignore_index=True)
        assert validar_datos(lec, sens, AHORA) == []

    def test_intervalo_declarado_distinto_al_real_es_una_advertencia(self):
        """Caso real de los CSV actuales: intervalo_medicion dice 10 pero las lecturas son cada 60 minutos.
        Entrada: lecturas cada 60 minutos con intervalo_medicion = 10
        Esperado: advertencia A-INTERVALO-DECLARADO que menciona 10 y 60"""
        h = validar_datos(lecturas_ok(intervalo=60, intervalo_medicion=[10] * 6), sensores_ok(), AHORA)
        assert codigos(h) == {"A-INTERVALO-DECLARADO"} and "10" in h[0].mensaje and "60" in h[0].mensaje

    def test_intervalo_con_diferencia_de_hasta_10_por_ciento_no_avisa(self):
        """Un pequeno retraso en el envio no es un problema.
        Entrada: lecturas cada 60 minutos con intervalo_medicion = 55 (8,3 % menos), 54 (10 % menos exacto) y 66 (10 % mas)
        Esperado: sin hallazgos en los tres casos"""
        for declarado in (55, 54, 66):
            assert validar_datos(lecturas_ok(intervalo_medicion=[declarado] * 6), sensores_ok(), AHORA) == [], declarado

    def test_intervalo_con_diferencia_mayor_al_10_por_ciento_avisa(self):
        """Pasado el 10 % el intervalo declarado ya no describe a las lecturas.
        Entrada: lecturas cada 60 minutos con intervalo_medicion = 53 (11,7 % menos) y 67 (11,7 % mas)
        Esperado: advertencia A-INTERVALO-DECLARADO en ambos casos"""
        assert "A-INTERVALO-DECLARADO" in codigos(validar_datos(lecturas_ok(intervalo_medicion=[53] * 6), sensores_ok(), AHORA))
        assert "A-INTERVALO-DECLARADO" in codigos(validar_datos(lecturas_ok(intervalo_medicion=[67] * 6), sensores_ok(), AHORA))

    def test_intervalo_declarado_vacio_no_se_compara(self):
        """Sin intervalo declarado no hay nada que contrastar.
        Entrada: intervalo_medicion vacio en todas las lecturas
        Esperado: sin hallazgos"""
        assert validar_datos(lecturas_ok(intervalo_medicion=[np.nan] * 6), sensores_ok(), AHORA) == []

    def test_sensor_hibrido_con_una_variable_siempre_vacia_avisa(self):
        """Un sensor que debe medir humedad y nunca la entrega esta fallando.
        Entrada: sensor hibrido con humedad 100 % vacia
        Esperado: advertencia A-VARIABLE-SIEMPRE-VACIA"""
        lec = lecturas_ok(humedad=[np.nan] * 6)
        assert codigos(validar_datos(lec, sensores_ok(), AHORA)) == {"A-VARIABLE-SIEMPRE-VACIA"}

    def test_sensor_de_temperatura_con_humedad_vacia_es_normal(self):
        """Un sensor solo de temperatura no mide humedad: que venga vacia es lo esperado.
        Entrada: sensor tipo 'temperatura' con humedad 100 % vacia
        Esperado: sin hallazgos"""
        lec = lecturas_ok(humedad=[np.nan] * 6)
        assert validar_datos(lec, sensores_ok(tipo_sensor="temperatura"), AHORA) == []

    def test_sensor_que_reporta_una_variable_que_no_mide_avisa(self):
        """Un sensor de temperatura que trae humedad indica un tipo mal catalogado (esa humedad se ignora).
        Entrada: sensor tipo 'temperatura' con humedades reales
        Esperado: advertencia A-VARIABLE-NO-ESPERADA"""
        assert codigos(validar_datos(lecturas_ok(), sensores_ok(tipo_sensor="temperatura"), AHORA)) == {"A-VARIABLE-NO-ESPERADA"}

    def test_lecturas_anteriores_a_la_adquisicion_avisan(self):
        """Medir antes de comprar el sensor es imposible y hace que el puntaje de edad de 100 por error.
        Entrada: fecha_adquisicion posterior a la primera lectura
        Esperado: advertencia A-LECTURA-ANTERIOR-A-ADQUISICION"""
        h = validar_datos(lecturas_ok(), sensores_ok(fecha_adquisicion=pd.Timestamp("2026-11-25 10:00")), AHORA)
        assert codigos(h) == {"A-LECTURA-ANTERIOR-A-ADQUISICION"}

    def test_primera_lectura_justo_en_la_adquisicion_no_avisa(self):
        """El limite es estricto: medir el mismo instante de la adquisicion es valido.
        Entrada: fecha_adquisicion igual a la primera lectura
        Esperado: sin hallazgos"""
        lec = lecturas_ok()
        assert validar_datos(lec, sensores_ok(fecha_adquisicion=lec["fecha"].min()), AHORA) == []

    def test_sin_fecha_de_referencia_no_se_revisa_la_actualidad(self):
        """Sin 'ahora' no hay con que comparar la ultima lectura.
        Entrada: lecturas de hace 30 dias y de fecha futura, sin pasar 'ahora'
        Esperado: sin advertencias de desactualizacion ni de fecha futura"""
        viejas = lecturas_ok(fin=AHORA - pd.Timedelta(days=30))
        futuras = lecturas_ok(fin=AHORA + pd.Timedelta(days=30))
        assert validar_datos(viejas, sensores_ok()) == []
        assert validar_datos(futuras, sensores_ok()) == []

    def test_sensor_que_dejo_de_reportar_avisa(self):
        """Un sensor muerto conserva sus ultimas lecturas buenas y su puntaje seguiria alto: hay que avisar.
        Entrada: ultima lectura de hace 3 dias
        Esperado: advertencia A-SENSOR-DESACTUALIZADO que menciona 3.0 dias"""
        h = validar_datos(lecturas_ok(fin=AHORA - pd.Timedelta(days=3)), sensores_ok(), AHORA)
        assert codigos(h) == {"A-SENSOR-DESACTUALIZADO"} and "3.0" in h[0].mensaje

    def test_un_dia_exacto_sin_reportar_todavia_no_avisa(self):
        """El limite es mas de 1 dia (24 h).
        Entrada: ultima lectura de hace exactamente 24 horas y de hace 24 h + 1 minuto
        Esperado: sin hallazgos con 24 h; advertencia con 24 h y 1 minuto"""
        assert validar_datos(lecturas_ok(fin=AHORA - pd.Timedelta(hours=24)), sensores_ok(), AHORA) == []
        mas = lecturas_ok(fin=AHORA - pd.Timedelta(hours=24, minutes=1))
        assert "A-SENSOR-DESACTUALIZADO" in codigos(validar_datos(mas, sensores_ok(), AHORA))

    def test_lectura_con_fecha_futura_avisa(self):
        """Una fecha posterior a 'ahora' delata un reloj mal configurado en el sensor.
        Entrada: ultima lectura 2 horas despues de 'ahora'
        Esperado: solo la advertencia A-LECTURA-FUTURA (no tambien 'desactualizado')"""
        h = validar_datos(lecturas_ok(fin=AHORA + pd.Timedelta(hours=2)), sensores_ok(), AHORA)
        assert codigos(h) == {"A-LECTURA-FUTURA"}

    def test_mezclar_fechas_con_y_sin_zona_horaria_es_un_error(self):
        """Restar fechas con y sin zona lanza TypeError en pandas; se avisa antes de calcular.
        Entrada: lecturas con zona America/Bogota y catalogo sin zona
        Esperado: error E-ZONA-HORARIA"""
        lec = lecturas_ok()
        lec["fecha"] = lec["fecha"].dt.tz_localize("America/Bogota")
        h = validar_datos(lec, sensores_ok())
        assert codigos(h) == {"E-ZONA-HORARIA"} and "America/Bogota" in h[0].mensaje

    def test_ahora_con_zona_y_datos_sin_zona_es_un_error(self):
        """La fecha de referencia tambien debe seguir la misma convencion.
        Entrada: datos sin zona y 'ahora' con zona UTC
        Esperado: error E-ZONA-HORARIA"""
        h = validar_datos(lecturas_ok(), sensores_ok(), pd.Timestamp("2026-11-25 12:00", tz="UTC"))
        assert codigos(h) == {"E-ZONA-HORARIA"}

    def test_todas_las_fechas_con_la_misma_zona_son_validas(self):
        """Si todo tiene zona, no hay mezcla.
        Entrada: lecturas, adquisicion y 'ahora' con zona America/Bogota
        Esperado: sin hallazgos"""
        lec = lecturas_ok()
        lec["fecha"] = lec["fecha"].dt.tz_localize("America/Bogota")
        sens = sensores_ok(fecha_adquisicion=pd.Timestamp("2026-01-01", tz="America/Bogota"))
        assert validar_datos(lec, sens, AHORA.tz_localize("America/Bogota")) == []

    def test_lecturas_vacias_con_las_columnas_correctas_no_lanzan_error(self):
        """Un export sin filas debe producir avisos, no una excepcion.
        Entrada: lecturas con las columnas acordadas y cero filas, catalogo con un sensor
        Esperado: advertencia A-SIN-LECTURAS y hay_errores = False"""
        vacio = lecturas_ok(n=0)
        vacio["fecha"] = pd.to_datetime(vacio["fecha"])
        h = validar_datos(vacio, sensores_ok(), AHORA)
        assert codigos(h) == {"A-SIN-LECTURAS"} and not hay_errores(h)

    def test_dataframes_totalmente_vacios_no_lanzan_error(self):
        """Dos DataFrames sin columnas (archivo vacio) deben reportar columnas faltantes y no romper.
        Entrada: pd.DataFrame() para lecturas y para sensores
        Esperado: errores E-COLUMNAS-LECTURAS y E-COLUMNAS-SENSORES"""
        h = validar_datos(pd.DataFrame(), pd.DataFrame())
        assert codigos(h) == {"E-COLUMNAS-LECTURAS", "E-COLUMNAS-SENSORES"}

    def test_cada_hallazgo_indica_su_sensor(self):
        """El dashboard necesita saber a que sensor corresponde cada aviso.
        Entrada: dos sensores, uno sin lecturas y otro con intervalo mal declarado
        Esperado: cada hallazgo trae el sensor_id correcto; los generales traen None"""
        sens = pd.concat([sensores_ok(), sensores_ok(sensor_id="S002")], ignore_index=True)
        h = validar_datos(lecturas_ok(intervalo_medicion=[10] * 6), sens, AHORA)
        assert {(x.codigo, x.sensor_id) for x in h} == {("A-INTERVALO-DECLARADO", "S001"), ("A-SIN-LECTURAS", "S002")}
        assert validar_datos(pd.DataFrame(), sensores_ok())[0].sensor_id is None

    def test_los_hallazgos_siguen_el_orden_del_catalogo(self):
        """La lista sale en el orden de sensores.csv: facil de leer y de comparar entre corridas.
        Entrada: catalogo S003, S001, S002, todos sin lecturas
        Esperado: A-SIN-LECTURAS en el orden S003, S001, S002"""
        sens = pd.concat([sensores_ok(sensor_id=s) for s in ("S003", "S001", "S002")], ignore_index=True)
        h = validar_datos(lecturas_ok(sensor_id="S003").iloc[0:0], sens, AHORA)
        assert [x.sensor_id for x in h] == ["S003", "S001", "S002"]

    def test_hay_errores_distingue_errores_de_advertencias(self):
        """Solo los errores bloquean el calculo.
        Entrada: lista vacia, lista con solo advertencias y lista con una advertencia y un error
        Esperado: False, False y True"""
        adv = Hallazgo(ADVERTENCIA, "A-X", "x")
        err = Hallazgo(ERROR, "E-X", "x")
        assert hay_errores([]) is False
        assert hay_errores([adv]) is False
        assert hay_errores([adv, err]) is True

    def test_el_hallazgo_es_inmutable(self):
        """Un hallazgo es un registro: nadie debe poder cambiarlo despues de creado.
        Entrada: intento de modificar el codigo de un Hallazgo
        Esperado: FrozenInstanceError"""
        with pytest.raises(dataclasses.FrozenInstanceError):
            Hallazgo(ERROR, "E-X", "x").codigo = "otro"

    def test_no_modifica_los_dataframes_recibidos(self):
        """Validar es solo leer.
        Entrada: lecturas desordenadas con problemas y catalogo, comparados antes y despues
        Esperado: ambos DataFrames identicos"""
        lec = lecturas_ok(intervalo_medicion=[10] * 6).iloc[::-1]
        sens = pd.concat([sensores_ok(), sensores_ok(sensor_id="S002", tipo_sensor="presion")], ignore_index=True)
        lec0, sens0 = lec.copy(deep=True), sens.copy(deep=True)
        validar_datos(lec, sens, AHORA)
        assert lec.equals(lec0) and sens.equals(sens0)

    def test_datos_desordenados_se_evaluan_igual_que_ordenados(self):
        """El orden de las filas del export no debe cambiar los hallazgos.
        Entrada: las mismas lecturas ordenadas y en orden inverso
        Esperado: mismos hallazgos"""
        lec = lecturas_ok(intervalo_medicion=[10] * 6)
        assert validar_datos(lec, sensores_ok(), AHORA) == validar_datos(lec.iloc[::-1], sensores_ok(), AHORA)

    def test_el_error_de_texto_cuenta_solo_los_valores_no_numericos(self):
        """El mensaje debe decir cuantos valores son texto, sin contar los vacios legitimos.
        Entrada: temperatura con un vacio, un 'ERR' y numeros escritos como texto
        Esperado: E-VALOR-NO-NUMERICO que menciona 1 valor no numerico"""
        lec = lecturas_ok(temperatura=["10", None, "ERR", "12", "10", "11"])
        h = [x for x in validar_datos(lec, sensores_ok(), AHORA) if x.codigo == "E-VALOR-NO-NUMERICO"]
        assert len(h) == 1 and "temperatura" in h[0].mensaje and "(1 valores no numericos)" in h[0].mensaje

    def test_texto_en_una_columna_numerica_detiene_la_revision_sin_lanzar_error(self):
        """Con texto en intervalo_medicion no se puede seguir comparando intervalos: se reporta y se corta.
        Entrada: intervalo_medicion con la cadena 'diez' en una lectura
        Esperado: solo el error E-VALOR-NO-NUMERICO, sin excepcion"""
        lec = lecturas_ok(intervalo_medicion=[60, 60, "diez", 60, 60, 60])
        assert codigos(validar_datos(lec, sensores_ok(), AHORA)) == {"E-VALOR-NO-NUMERICO"}

    def test_el_error_de_zona_indica_cual_columna_trae_zona(self):
        """El mensaje debe decir quien trae zona y quien no, para que el equipo de dia sepa que arreglar.
        Entrada: lecturas con zona America/Bogota y catalogo sin zona
        Esperado: el mensaje dice 'lecturas.fecha: con zona' y 'sensores.fecha_adquisicion: sin zona'"""
        lec = lecturas_ok()
        lec["fecha"] = lec["fecha"].dt.tz_localize("America/Bogota")
        m = validar_datos(lec, sensores_ok())[0].mensaje
        assert "lecturas.fecha: con zona" in m and "sensores.fecha_adquisicion: sin zona" in m

    def test_las_fechas_repetidas_no_cuentan_como_intervalo(self):
        """Las lecturas duplicadas dan pasos de 0 minutos: no deben usarse para estimar el intervalo real (dividiria entre 0).
        Entrada: 6 lecturas donde las 4 primeras tienen la misma fecha y las 2 siguientes llegan cada 60 minutos, con intervalo_medicion = 60
        Esperado: solo E-LECTURA-DUPLICADA (3 lecturas repetidas), sin excepcion ni aviso de intervalo"""
        t0 = AHORA - pd.Timedelta(hours=2)
        lec = lecturas_ok()
        lec["fecha"] = [t0] * 4 + [t0 + pd.Timedelta(hours=1), t0 + pd.Timedelta(hours=2)]
        h = validar_datos(lec, sensores_ok(), AHORA)
        assert codigos(h) == {"E-LECTURA-DUPLICADA"} and "3 lecturas" in h[0].mensaje

    def test_intervalos_de_un_minuto_tambien_se_comparan(self):
        """Un sensor rapido (una lectura por minuto) debe contrastarse con su intervalo declarado igual que uno lento.
        Entrada: lecturas cada 1 minuto con intervalo_medicion = 10
        Esperado: advertencia A-INTERVALO-DECLARADO"""
        h = validar_datos(lecturas_ok(intervalo=1, intervalo_medicion=[10] * 6), sensores_ok(), AHORA)
        assert codigos(h) == {"A-INTERVALO-DECLARADO"}

    def test_un_segundo_mas_de_un_dia_ya_avisa(self):
        """El limite es exacto: pasadas las 24 h, aunque sea por un segundo, el sensor se considera desactualizado.
        Entrada: ultima lectura de hace 24 horas y 1 segundo
        Esperado: advertencia A-SENSOR-DESACTUALIZADO"""
        h = validar_datos(lecturas_ok(fin=AHORA - pd.Timedelta(hours=24, seconds=1)), sensores_ok(), AHORA)
        assert codigos(h) == {"A-SENSOR-DESACTUALIZADO"}
