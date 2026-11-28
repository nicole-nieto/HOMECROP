"""Ejecutor de mutación por AST (sin dependencias externas; NO es mutmut).

Genera mutantes de módulos de `src/`, reemplaza el archivo por cada mutante, corre
pytest y clasifica el resultado:
    KILLED    pytest falló            -> las pruebas detectaron el cambio
    SURVIVED  pytest pasó             -> las pruebas NO lo detectaron (revisar: puede ser equivalente)
    TIMEOUT   excedió MUT_TIMEOUT s
    ERROR     pytest no pudo ejecutarse (uso incorrecto, error interno, sin pruebas)
El archivo original SIEMPRE se restaura al terminar (incluso con Ctrl+C).

Uso (desde la raíz del proyecto):
    python tools/mutacion_ast.py --listar                 # solo lista los mutantes, no corre pytest
    MUT_TARGETS=variables_salud.py python tools/mutacion_ast.py
    MUT_TARGETS=variables_salud.py MUT_START=0 MUT_LIMIT=8 python tools/mutacion_ast.py

Variables de entorno:
    MUT_TARGETS   archivos de src/ separados por coma (por defecto: variables_salud.py,
                  formula_salud_sensor.py,cargar_variables.py)
    MUT_START     índice del primer mutante (por defecto 0)       -> permite correr por lotes
    MUT_LIMIT     cantidad máxima de mutantes (por defecto: todos)
    MUT_TIMEOUT   segundos por mutante (por defecto 300)
    MUT_TESTS     rutas de pruebas separadas por espacio (por defecto: test/)
    MUT_OUT       JSON de salida (por defecto docs/mutacion_resultado.json)
    MUT_CMD       comando de pruebas (por defecto: python -m pytest -x -q -p no:cacheprovider
                  y se deselecciona la prueba de rendimiento)

Operadores: comparison, arithmetic, boolean, negate_condition, numeric_constant,
builtin_call, method_call. No se mutan los docstrings ni los datos de demostración
`datos_sano` y `datos_danado` (no son lógica). Código de salida: 0 = ningún superviviente;
1 = hubo supervivientes, errores o timeouts; 2 = las pruebas ya fallaban sin mutar.
"""
import ast
import copy
import json
import os
import shlex
import subprocess
import sys
import tempfile
from collections import Counter
from datetime import datetime
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
OBJETIVOS_POR_DEFECTO = "variables_salud.py,formula_salud_sensor.py,cargar_variables.py"
IGNORAR_ASIGNACIONES = {"datos_sano", "datos_danado"}
PRUEBA_LENTA = "test_salud_de_los_16_sensores_se_calcula_en_menos_de_2_segundos"

CMP = {ast.Lt: ast.LtE, ast.LtE: ast.Lt, ast.Gt: ast.GtE, ast.GtE: ast.Gt, ast.Eq: ast.NotEq, ast.NotEq: ast.Eq}
ARIT = {ast.Add: ast.Sub, ast.Sub: ast.Add, ast.Mult: ast.Div, ast.Div: ast.Mult}
BOOL = {ast.And: ast.Or, ast.Or: ast.And}
BUILTIN = {"max": "min", "min": "max", "any": "all", "all": "any", "abs": "int", "float": "int", "int": "float"}
METODO = {"tail": "head", "head": "tail", "min": "max", "max": "min", "idxmin": "idxmax", "idxmax": "idxmin",
          "dropna": "copy", "std": "var", "mean": "sum", "sum": "mean", "median": "mean", "all": "any", "any": "all"}


def _ignorado(nodo):
    return isinstance(nodo, ast.Assign) and any(
        isinstance(t, ast.Name) and t.id in IGNORAR_ASIGNACIONES for t in nodo.targets)


def _recorrer(tree):
    """Recorre el árbol en un orden determinista devolviendo (nodo, función contenedora)."""
    pila = [(tree, "__module__")]
    while pila:
        nodo, func = pila.pop(0)
        if _ignorado(nodo):
            continue
        yield nodo, func
        hijos_func = nodo.name if isinstance(nodo, (ast.FunctionDef, ast.AsyncFunctionDef)) else func
        for hijo in ast.iter_child_nodes(nodo):
            pila.append((hijo, hijos_func))


def candidatos(tree):
    """Lista determinista de mutaciones posibles: (operador, nodo, función, línea, original, aplicar)."""
    res = []
    for nodo, func in _recorrer(tree):
        linea = getattr(nodo, "lineno", 0)
        if isinstance(nodo, ast.Compare):
            for i, op in enumerate(nodo.ops):
                if type(op) in CMP:
                    res.append(("comparison", nodo, func, linea, type(op).__name__,
                                lambda n, i=i: n.ops.__setitem__(i, CMP[type(n.ops[i])]())))
        elif isinstance(nodo, ast.BinOp) and type(nodo.op) in ARIT:
            res.append(("arithmetic", nodo, func, linea, type(nodo.op).__name__,
                        lambda n: setattr(n, "op", ARIT[type(n.op)]())))
        elif isinstance(nodo, ast.BoolOp):
            res.append(("boolean", nodo, func, linea, type(nodo.op).__name__,
                        lambda n: setattr(n, "op", BOOL[type(n.op)]())))
        elif isinstance(nodo, ast.Constant) and isinstance(nodo.value, bool):
            res.append(("boolean", nodo, func, linea, repr(nodo.value),
                        lambda n: setattr(n, "value", not n.value)))
        elif isinstance(nodo, (ast.If, ast.While, ast.IfExp)):
            res.append(("negate_condition", nodo, func, linea, ast.unparse(nodo.test),
                        lambda n: setattr(n, "test", ast.UnaryOp(op=ast.Not(), operand=n.test))))
        elif isinstance(nodo, ast.Constant) and isinstance(nodo.value, (int, float)) and not isinstance(nodo.value, bool):
            res.append(("numeric_constant", nodo, func, linea, repr(nodo.value),
                        lambda n: setattr(n, "value", n.value + 1)))
        elif isinstance(nodo, ast.Call):
            if isinstance(nodo.func, ast.Name) and nodo.func.id in BUILTIN:
                res.append(("builtin_call", nodo, func, linea, nodo.func.id,
                            lambda n: setattr(n.func, "id", BUILTIN[n.func.id])))
            elif isinstance(nodo.func, ast.Attribute) and nodo.func.attr in METODO:
                res.append(("method_call", nodo, func, linea, nodo.func.attr,
                            lambda n: setattr(n.func, "attr", METODO[n.func.attr])))
    return res


def generar(fuente):
    """Devuelve [(meta, codigo_mutado)] para todos los mutantes de `fuente`."""
    base = ast.parse(fuente)
    n = len(candidatos(base))
    salida = []
    for k in range(n):
        tree = copy.deepcopy(base)
        op, nodo, func, linea, original, aplicar = candidatos(tree)[k]
        negacion = op == "negate_condition"
        antes = ast.unparse(nodo.test) if negacion else ast.unparse(nodo)
        aplicar(nodo)
        ast.fix_missing_locations(tree)
        despues = ast.unparse(nodo.test) if negacion else ast.unparse(nodo)
        meta = {"function": func, "operator": op, "original": antes, "mutated": despues, "line": linea}
        salida.append((meta, ast.unparse(tree) + "\n"))
    return salida


def comando_pruebas():
    if os.environ.get("MUT_CMD"):
        return shlex.split(os.environ["MUT_CMD"])
    cmd = [sys.executable, "-m", "pytest", "-x", "-q", "-p", "no:cacheprovider", "-k", f"not {PRUEBA_LENTA}"]
    return cmd + shlex.split(os.environ.get("MUT_TESTS", "test/"))


def correr(cmd, timeout):
    with tempfile.TemporaryDirectory() as cache:
        env = dict(os.environ, PYTHONDONTWRITEBYTECODE="1", PYTHONPYCACHEPREFIX=cache)
        try:
            p = subprocess.run(cmd, cwd=RAIZ, capture_output=True, text=True, timeout=timeout, env=env)
        except subprocess.TimeoutExpired:
            return "TIMEOUT", "timeout", ""
    salida = (p.stdout + p.stderr).strip()
    resumen = salida.splitlines()[-1] if salida else ""
    if p.returncode == 0:
        return "SURVIVED", resumen, salida[-600:]
    if p.returncode == 1:
        return "KILLED", resumen, salida[-600:]
    return "ERROR", resumen, salida[-600:]


def main():
    solo_listar = "--listar" in sys.argv
    objetivos = [t.strip() for t in os.environ.get("MUT_TARGETS", OBJETIVOS_POR_DEFECTO).split(",") if t.strip()]
    inicio = int(os.environ.get("MUT_START", "0"))
    limite = os.environ.get("MUT_LIMIT")
    timeout = int(os.environ.get("MUT_TIMEOUT", "300"))
    cmd = comando_pruebas()

    if not solo_listar:
        estado, resumen, _ = correr(cmd, timeout)
        if estado != "SURVIVED":
            print(f"Las pruebas NO pasan sin mutar ({estado}: {resumen}). Corrige eso antes de medir mutación.")
            sys.exit(2)
        print(f"Línea base OK: {resumen}")

    resultados = []
    for nombre in objetivos:
        ruta = RAIZ / "src" / nombre
        original = ruta.read_bytes()
        mutantes = generar(original.decode("utf-8"))
        lote = mutantes[inicio: inicio + int(limite)] if limite else mutantes[inicio:]
        print(f"{nombre}: {len(mutantes)} mutantes posibles; se evalúan {len(lote)} (desde {inicio})")
        try:
            for i, (meta, codigo) in enumerate(lote, start=inicio):
                meta = {"file": f"src/{nombre}", **meta, "index": i}
                if solo_listar:
                    print(f"  [{i}] {meta['operator']:17} {meta['function']}:{meta['line']}  {meta['original']}  ->  {meta['mutated']}")
                    continue
                ruta.write_text(codigo, encoding="utf-8")
                estado, resumen, salida = correr(cmd, timeout)
                meta.update(status=estado, summary=resumen, output=salida)
                resultados.append(meta)
                print(f"  [{i}] {estado:8} {meta['operator']:17} {meta['function']}:{meta['line']}  {meta['original']} -> {meta['mutated']}")
        finally:
            ruta.write_bytes(original)   # siempre restaurar

    if solo_listar:
        return
    cuenta = Counter(r["status"] for r in resultados)
    total = len(resultados)
    resumen = {"killed": cuenta["KILLED"], "survived": cuenta["SURVIVED"], "errors": cuenta["ERROR"],
               "timeouts": cuenta["TIMEOUT"], "mutation_score_pct": round(100 * cuenta["KILLED"] / total, 1) if total else None}
    informe = {"titulo": "Resultado de mutación — Salud de sensores", "fecha": datetime.now().strftime("%Y-%m-%d %H:%M"),
               "runner": "tools/mutacion_ast.py (herramienta AST propia; no es mutmut)",
               "alcance": {"modulos": [f"src/{n}" for n in objetivos], "mutantes_generados": total,
                           "operadores": dict(Counter(r["operator"] for r in resultados))},
               "resultado": resumen, "mutantes": resultados}
    salida = Path(os.environ.get("MUT_OUT", RAIZ / "docs" / "mutacion_resultado.json"))
    salida.parent.mkdir(parents=True, exist_ok=True)
    salida.write_text(json.dumps(informe, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"\nResumen: {resumen}\nGuardado en {salida}")
    sys.exit(0 if cuenta["SURVIVED"] == cuenta["ERROR"] == cuenta["TIMEOUT"] == 0 else 1)


if __name__ == "__main__":
    main()
