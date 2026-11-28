"""Genera el libro de la profesora (requisitos, historias de usuario, Gherkin) con las pruebas automatizadas.

Uso (desde la raiz del proyecto):
    python generar_registro_pruebas.py [--plantilla RUTA] [--salida RUTA]

1. Corre pytest y lee el docstring de cada prueba (descripcion / Entrada / Esperado).
2. Llena la plantilla con el contenido de especificacion_requisitos.py (RF, RNF, HU, Gherkin).
3. Agrega la hoja Pruebas_Automatizadas (una fila por prueba, con su historia, escenario y requisitos).
   El "Resultado de la verificacion" de cada escenario Gherkin es una FORMULA sobre esa hoja:
   Aprobado si todas sus pruebas pasan, Fallido si alguna falla, Pendiente si no tiene pruebas.
Requiere: pandas, pytest, openpyxl.
"""
import argparse
import ast
import math
import subprocess
import sys
import tempfile
import xml.etree.ElementTree as ET
from copy import copy
from datetime import datetime
from zoneinfo import ZoneInfo
from pathlib import Path

from openpyxl import load_workbook
from openpyxl.styles import Alignment, PatternFill, Font
from openpyxl.utils import get_column_letter

import especificacion_requisitos as spec

RAIZ = Path(__file__).resolve().parent
PLANTILLA = RAIZ / "plantilla" / "Plantilla_Requisitos_Historias_Usuario_UCatolica.xlsx"
SALIDA = RAIZ / "Requisitos_HU_Pruebas_Salud_Sensores.xlsx"
CLAVES = ("Entrada:", "Esperado:", "Nota:")
HOJA_PRUEBAS = "Pruebas_Automatizadas"
FILA_INICIAL = 7
RF_ESPECIAL = {  # pruebas que cubren varios RF a la vez
    "in::test_los_tres_puntajes_por_medida_estan_entre_0_y_100": "RF-001, RF-002, RF-003",
    "in::test_variable_que_el_sensor_no_mide_puntua_cero_en_nan": "RF-003",
    "fo::test_sensor_con_valores_imposibles_tiene_menos_salud_que_uno_sano": "RF-006",
}


# ----------------------------------------------------------------------------- pytest
def leer_docstrings():
    docs = {}
    for ruta in sorted((RAIZ / "test").glob("test_*.py")):
        arbol = ast.parse(ruta.read_text(encoding="utf-8"))
        for clase in [n for n in arbol.body if isinstance(n, ast.ClassDef)]:
            for fn in [n for n in clase.body if isinstance(n, ast.FunctionDef) and n.name.startswith("test_")]:
                campos = {"descripcion": [], "entrada": [], "esperado": [], "nota": []}
                actual = "descripcion"
                for linea in (ast.get_docstring(fn) or "").splitlines():
                    linea = linea.strip()
                    for clave in CLAVES:
                        if linea.startswith(clave):
                            actual, linea = clave[:-1].lower(), linea[len(clave):].strip()
                            break
                    campos[actual].append(linea)
                docs[(ruta.stem, fn.name)] = {k: " ".join(x for x in v if x) for k, v in campos.items()}
    return docs


def correr_pytest():
    with tempfile.TemporaryDirectory() as tmp:
        xml = Path(tmp) / "res.xml"
        subprocess.run([sys.executable, "-m", "pytest", "-q", "-p", "no:cacheprovider", f"--junitxml={xml}"],
                       cwd=RAIZ, capture_output=True, text=True)
        return ET.parse(xml).getroot()


def construir_pruebas():
    docs, raiz = leer_docstrings(), correr_pytest()
    esc_de = {}   # "archivo::base" -> (hu, ca)
    for hu, ca, *_resto, pruebas in spec.ESCENARIOS:
        for clave in pruebas:
            corto, base = clave.split("::")
            esc_de[f"{spec.ARCHIVO_CORTO[corto]}::{base}"] = (hu, ca, clave)
    rf_de_hu = {h[0]: h[6] for h in spec.HU}
    filas, vistas = [], set()
    for tc in raiz.iter("testcase"):
        archivo, nombre = tc.get("classname").split(".")[-2], tc.get("name")
        base = nombre.split("[")[0]
        param = nombre[len(base):]
        clave = f"{archivo}::{base}"
        vistas.add(clave)
        if clave not in esc_de:
            raise SystemExit(f"Prueba sin escenario en especificacion_requisitos.py: {clave}")
        hu, ca, clave_corta = esc_de[clave]
        info = docs.get((archivo, base), {"descripcion": base, "entrada": "", "esperado": "", "nota": ""})
        falla = tc.find("failure") if tc.find("failure") is not None else tc.find("error")
        estado = "Aprobó" if falla is None else "Falló"
        obtenido = "Cumple: el resultado coincide con lo esperado." if falla is None else (falla.get("message") or "Error sin mensaje")[:300]
        rnf = [r for r, frag in spec.RNF_POR_FRAGMENTO.items() if any(f in base for f in frag)]
        filas.append({
            "hu": hu, "ca": ca, "rf": RF_ESPECIAL.get(clave_corta, rf_de_hu[hu]), "rnf": ", ".join(rnf) or "—",
            "nivel": "Integración" if archivo == "test_integracion_datos_reales" else "Unitaria",
            "archivo": archivo + ".py", "prueba": base + param,
            "desc": info["descripcion"] + (f" ({info['nota']})" if info["nota"] else ""),
            "entrada": info["entrada"] + (f" {param}" if param else ""), "esperado": info["esperado"],
            "obtenido": obtenido, "estado": estado,
        })
    faltan = set(esc_de) - vistas
    if faltan:
        raise SystemExit(f"Escenarios que apuntan a pruebas inexistentes: {sorted(faltan)}")
    orden = {(h, c): i for i, (h, c, *_x) in enumerate(spec.ESCENARIOS)}
    filas.sort(key=lambda f: (orden[(f["hu"], f["ca"])], f["archivo"], f["prueba"]))
    for i, f in enumerate(filas, 1):
        f["id"] = f"P-{i:03d}"
    return filas


# ----------------------------------------------------------------------------- Excel
def copiar_estilo(origen, destino):
    destino._style = copy(origen._style)


def altura(ws, fila, valores, minimo=30.0):
    """Altura de fila estimada segun el texto mas largo de sus celdas (Tahoma 9, ~1.1 caracteres por unidad de ancho)."""
    lineas = 1
    for col, v in valores.items():
        if isinstance(v, str) and not v.startswith("="):
            ancho = ws.column_dimensions[col].width or 13
            lineas = max(lineas, sum(math.ceil(max(len(p), 1) / (ancho * 1.05)) for p in v.split("\n")))
    ws.row_dimensions[fila].height = max(minimo, lineas * 12 + 6)


def llenar(ws, fila_estilo, filas, copiar_ejemplo=True):
    """Pone las filas (lista de {col: valor}) desde FILA_INICIAL; la fila 7 de ejemplo toma el estilo de la fila vacia."""
    for col in range(1, ws.max_column + 1):
        for f in range(FILA_INICIAL, FILA_INICIAL + len(filas)):
            if f != fila_estilo:
                copiar_estilo(ws.cell(fila_estilo, col), ws.cell(f, col))
    for i, datos in enumerate(filas):
        f = FILA_INICIAL + i
        for col, v in datos.items():
            ws[f"{col}{f}"] = v
        altura(ws, f, datos)


def hoja_rf(wb):
    ws = wb["RF"]
    cols = "ABCDEFGHIJKLMNOPQRS"
    filas = []
    for (id_, tit, desc, just, pri, imp, est, pre, dis, flujo, reglas, crit, dep, hijos, com) in spec.RF:
        vals = [id_, tit, spec.VERSION, spec.FECHA, spec.AUTOR, desc, spec.FUENTE, just, pri, imp, est, pre, dis, flujo, reglas, crit, dep, hijos, com]
        filas.append(dict(zip(cols, vals)))
    llenar(ws, 8, filas)
    for i in range(len(filas)):
        ws[f"D{FILA_INICIAL + i}"].number_format = "dd/mm/yyyy"


def hoja_rnf(wb):
    ws = wb["RNF"]
    filas = []
    for (id_, tit, desc, just, sub, pri, imp, est, met, uni, umb, cond, metodo, rfs, dep, com) in spec.RNF:
        vals = {"A": id_, "B": tit, "C": spec.VERSION, "D": spec.FECHA, "E": spec.AUTOR, "F": desc, "G": spec.FUENTE, "H": just,
                "J": sub, "K": pri, "L": imp, "M": est, "N": met, "O": uni, "P": umb, "Q": cond, "R": metodo, "S": rfs, "T": dep, "U": com}
        filas.append(vals)
    llenar(ws, 8, filas)   # la columna I (formula de la caracteristica) no se toca
    for i in range(len(filas)):
        ws[f"D{FILA_INICIAL + i}"].number_format = "dd/mm/yyyy"


def hoja_historias(wb):
    ws = wb["Historias_Usuario"]
    filas = []
    for (id_, ep, tit, rol, quiero, para, rf, rnf, pri, pts, sprint, estado, invest, dod) in spec.HU:
        d = {"A": id_, "B": ep, "C": tit, "D": rol, "E": quiero, "F": para, "H": rf, "I": rnf, "J": pri, "K": pts, "L": sprint, "M": estado}
        d.update(dict(zip("OPQRST", invest)))
        d.update(dict(zip("VWXYZ", dod)))
        filas.append(d)
    llenar(ws, 8, filas)   # G, N, U y AA son formulas de la plantilla: no se tocan


def hoja_gherkin(wb, n_pruebas):
    ws = wb["Criterios_Gherkin"]
    filas = []
    ult = FILA_INICIAL + n_pruebas + 50
    rng = lambda col: f"{HOJA_PRUEBAS}!${col}${FILA_INICIAL}:${col}${ult}"
    for i, (hu, ca, tipo, dado, cuando, entonces, _pruebas) in enumerate(spec.ESCENARIOS):
        f = FILA_INICIAL + i
        base = f"{rng('B')},$A{f},{rng('C')},$B{f}"
        formula = (f'=IF(COUNTIFS({base})=0,"Pendiente",IF(COUNTIFS({base},{rng("M")},"Falló")>0,"Fallido","Aprobado"))')
        filas.append({"A": hu, "B": ca, "C": tipo, "D": dado, "E": cuando, "F": entonces, "G": formula})
    llenar(ws, 9, filas)
    for i in range(len(filas)):   # G es derivada: estilo gris de la plantilla para campos calculados
        c = ws[f"G{FILA_INICIAL + i}"]
        c.fill = PatternFill("solid", start_color="EFEFEF")
        c.font = Font(name="Tahoma", size=9, color="595959")


def hoja_pruebas(wb, pruebas):
    rf = wb["RF"]
    ws = wb.create_sheet(HOJA_PRUEBAS, index=wb.sheetnames.index("Criterios_Gherkin") + 1)
    cols = ["ID de la prueba", "ID de la historia", "ID del escenario", "Requisito funcional", "Requisitos no funcionales",
            "Nivel de la prueba", "Archivo pytest", "Prueba (nombre en pytest)", "Descripción de la prueba", "Datos de entrada",
            "Resultado esperado", "Resultado obtenido", "Estado"]
    anchos = [11, 12, 12, 14, 18, 13, 28, 44, 52, 48, 40, 34, 10]
    ncol = len(cols)
    ultima_col = get_column_letter(ncol)
    ws["A1"], ws["A2"], ws["A3"] = ("Pruebas automatizadas",
                                    "Una fila por prueba de pytest, enlazada a su historia, escenario y requisitos. El resultado de cada escenario Gherkin se calcula desde aquí.",
                                    f"Generado el {datetime.now(ZoneInfo("America/Bogota")):%Y-%m-%d %H:%M} (hora de Bogotá) con pytest. Para actualizar: python generar_registro_pruebas.py (no escribas en esta hoja).")
    for r in (1, 2, 3):
        ws.merge_cells(f"A{r}:{ultima_col}{r}")
        copiar_estilo(rf[f"A{r}"], ws[f"A{r}"])
        ws.row_dimensions[r].height = rf.row_dimensions[r].height
    for ini, fin, texto in (("A", "E", "TRAZABILIDAD"), ("F", "H", "PRUEBA"), ("I", "K", "DISEÑO DE LA PRUEBA"), ("L", "M", "EJECUCIÓN")):
        ws.merge_cells(f"{ini}5:{fin}5")
        ws[f"{ini}5"] = texto
        for c in range(ws[f"{ini}5"].column, ws[f"{fin}5"].column + 1):
            copiar_estilo(rf["A5"], ws.cell(5, c))
    ws.row_dimensions[5].height = rf.row_dimensions[5].height
    for c, (t, a) in enumerate(zip(cols, anchos), 1):
        ws.cell(6, c, t)
        copiar_estilo(rf["A6"], ws.cell(6, c))
        ws.column_dimensions[get_column_letter(c)].width = a
    ws.row_dimensions[6].height = rf.row_dimensions[6].height
    for i, p in enumerate(pruebas):
        f = FILA_INICIAL + i
        vals = [p["id"], p["hu"], p["ca"], p["rf"], p["rnf"], p["nivel"], p["archivo"], p["prueba"], p["desc"],
                p["entrada"], p["esperado"], p["obtenido"], p["estado"]]
        for c, v in enumerate(vals, 1):
            cel = ws.cell(f, c, v)
            copiar_estilo(rf["A8"], cel)
        est = ws.cell(f, ncol)
        ok = p["estado"] == "Aprobó"
        est.fill = PatternFill("solid", start_color="C6EFCE" if ok else "FFC7CE")
        est.font = Font(name="Tahoma", size=9, bold=True, color="006100" if ok else "9C0006")
        est.alignment = Alignment(horizontal="center", vertical="top")
        altura(ws, f, {get_column_letter(c): v for c, v in enumerate(vals, 1)}, minimo=24)
    ws.freeze_panes = "A7"
    ws.auto_filter.ref = f"A6:{ultima_col}{FILA_INICIAL + len(pruebas) - 1}"
    return ws


def portada(wb, n_pruebas):
    ws = wb["Portada"]
    for coord, v in spec.PORTADA.items():
        ws[coord] = v
    ws["C19"].number_format = "dd/mm/yyyy"
    pie = ws["B27"]
    texto_pie, estilo_pie = pie.value, copy(pie._style)
    pie.value = None
    ult = FILA_INICIAL + n_pruebas + 50
    rango = f"{HOJA_PRUEBAS}!$A${FILA_INICIAL}:$A${ult}"
    estado = f"{HOJA_PRUEBAS}!$M${FILA_INICIAL}:$M${ult}"
    for f, etiqueta, formula in (
            (26, "Pruebas automatizadas registradas", f'=COUNTIF({rango},"?*")'),
            (27, "Pruebas automatizadas aprobadas", f'=COUNTIF({estado},"Aprobó")')):
        for col in "BCDEF":
            copiar_estilo(ws[f"{col}25"], ws[f"{col}{f}"])
        ws.merge_cells(f"D{f}:F{f}")
        ws[f"B{f}"], ws[f"C{f}"] = etiqueta, formula
        ws.row_dimensions[f].height = 18
    ws.row_dimensions[28].height = 9.75
    ws["B29"] = texto_pie
    ws["B29"]._style = estilo_pie
    ws.print_area = "A1:G30"


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--plantilla", default=str(PLANTILLA))
    ap.add_argument("--salida", default=str(SALIDA))
    a = ap.parse_args()
    pruebas = construir_pruebas()
    wb = load_workbook(a.plantilla)
    portada(wb, len(pruebas))
    hoja_rf(wb)
    hoja_rnf(wb)
    hoja_historias(wb)
    hoja_gherkin(wb, len(pruebas))
    hoja_pruebas(wb, pruebas)
    wb.save(a.salida)
    aprobadas = sum(p["estado"] == "Aprobó" for p in pruebas)
    print(f"{len(pruebas)} pruebas ({aprobadas} aprobadas) -> {a.salida}")


if __name__ == "__main__":
    main()
