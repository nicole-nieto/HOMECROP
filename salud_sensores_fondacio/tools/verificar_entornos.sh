#!/usr/bin/env bash
# Corre la suite y la cobertura en cada Python disponible (3.11, 3.12, 3.13) con un venv por versión.
# Uso (desde la raíz del proyecto): bash tools/verificar_entornos.sh
# Requiere red para `pip install`. Los intérpretes que no existan se omiten y se avisa.
set -u
for v in 3.11 3.12 3.13; do
  py="python$v"
  if ! command -v "$py" >/dev/null 2>&1; then echo "== Python $v: NO DISPONIBLE (omitido)"; continue; fi
  echo "== Python $($py --version 2>&1)"
  rm -rf ".venv-$v" && "$py" -m venv ".venv-$v" || continue
  ".venv-$v/bin/pip" install -q -r requirements-dev.txt || { echo "falló la instalación"; continue; }
  ".venv-$v/bin/python" -m pytest -q || echo "FALLA pytest en $v"
  ".venv-$v/bin/python" -m pytest --cov=src --cov-report=term-missing --cov-fail-under=100 -q || echo "FALLA cobertura en $v"
done
