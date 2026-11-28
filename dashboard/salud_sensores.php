<?php
require_once "vistas/parte_superior.php";
?>

<div class="container-fluid">

  <!-- Encabezado -->
  <div class="d-sm-flex align-items-center justify-content-between mb-4">
    <div>
      <h1 class="h3 mb-0 text-gray-800">Monitoreo de salud del sensor</h1>
      <small id="subtituloSensor" class="text-muted">Un único sensor · Seguimiento y diagnóstico de la confiabilidad de los datos</small>
    </div>
    <div class="d-flex flex-wrap align-items-center mt-2 mt-sm-0">
      <select id="selectorPeriodo" class="form-control form-control-sm mr-2 mb-1 mb-sm-0" style="width: auto;">
        <option value="24h">Últimas 24 horas</option>
        <option value="7d" selected>Últimos 7 días</option>
        <option value="30d">Últimos 30 días</option>
        <option value="todo">Todo el historial</option>
      </select>
      <span id="ultimaActualizacionBadge" class="badge badge-light border text-gray-700 mr-2 py-2 px-3 mb-1 mb-sm-0">
        Última actualización: --
      </span>
      <button id="btnRefrescar" class="btn btn-sm btn-primary shadow-sm">
        <i class="fas fa-sync-alt fa-sm text-white-50 mr-1"></i>Actualizar
      </button>
    </div>
  </div>

  <!-- Fila 1: 4 KPIs superiores (Salud general, Estado semafórico, Salud Temperatura, Salud Humedad) -->
  <div class="row">

    <!-- KPI 1: Salud actual -->
    <div class="col-xl-3 col-md-6 mb-4">
      <div id="kpiCardSalud" class="card border-left-primary shadow h-100 py-2">
        <div class="card-body">
          <div class="row no-gutters align-items-center">
            <div class="col mr-2">
              <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Salud actual</div>
              <div id="kpiSaludValor" class="h4 mb-1 font-weight-bold text-gray-800">-- / 100</div>
              <div id="kpiSaludSub"><span class="badge badge-secondary">--</span></div>
            </div>
            <div class="col-auto">
              <i class="fas fa-heartbeat fa-2x text-gray-300"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- KPI 2: Estado semafórico -->
    <div class="col-xl-3 col-md-6 mb-4">
      <div id="kpiCardEstado" class="card border-left-secondary shadow h-100 py-2">
        <div class="card-body">
          <div class="row no-gutters align-items-center">
            <div class="col mr-2">
              <div class="text-xs font-weight-bold text-uppercase mb-1">Estado</div>
              <div id="kpiEstadoTexto" class="h5 mb-1 font-weight-bold text-gray-800">--</div>
              <div id="kpiEstadoDetalle" class="small text-muted">Semáforo de confiabilidad</div>
            </div>
            <div class="col-auto">
              <i id="kpiEstadoIcono" class="fas fa-traffic-light fa-2x text-gray-300"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- KPI 3: Salud Temperatura -->
    <div class="col-xl-3 col-md-6 mb-4">
      <div id="kpiCardTemp" class="card border-left-info shadow h-100 py-2">
        <div class="card-body">
          <div class="row no-gutters align-items-center">
            <div class="col mr-2">
              <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Temperatura</div>
              <div id="kpiTempValor" class="h4 mb-1 font-weight-bold text-gray-800">-- / 100</div>
              <div class="small text-muted">Salud de la medición</div>
            </div>
            <div class="col-auto">
              <i class="fas fa-thermometer-half fa-2x text-gray-300"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- KPI 4: Salud Humedad -->
    <div class="col-xl-3 col-md-6 mb-4">
      <div id="kpiCardHum" class="card border-left-info shadow h-100 py-2">
        <div class="card-body">
          <div class="row no-gutters align-items-center">
            <div class="col mr-2">
              <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Humedad</div>
              <div id="kpiHumValor" class="h4 mb-1 font-weight-bold text-gray-800">-- / 100</div>
              <div class="small text-muted">Salud de la medición</div>
            </div>
            <div class="col-auto">
              <i class="fas fa-tint fa-2x text-gray-300"></i>
            </div>
          </div>
        </div>
      </div>
    </div>

  </div>

  <!-- Fila 2: Trayectoria / Evolución de salud del sensor -->
  <div class="row">
    <div class="col-12 mb-4">
      <div class="card shadow">
        <div class="card-header py-3 d-flex flex-row align-items-center justify-content-between">
          <h6 class="m-0 font-weight-bold text-primary">
            <i class="fas fa-chart-line mr-1"></i> Evolución de salud del sensor
          </h6>
          <span id="etiquetaPeriodoEvolucion" class="small text-muted">Últimos 7 días · Umbral crítico: 50</span>
        </div>
        <div class="card-body">
          <div style="height: 280px;">
            <canvas id="graficaEvolucion"></canvas>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Fila 3: Datos reales del sensor (Temperatura °C y Humedad %) -->
  <div class="row">
    <div class="col-lg-6 mb-4">
      <div class="card shadow h-100">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
          <h6 class="m-0 font-weight-bold text-primary">
            <i class="fas fa-thermometer-half mr-1"></i> Temperatura (°C)
          </h6>
          <span class="etiqueta-periodo-fisica badge badge-light border text-muted">Últimos 7 días</span>
        </div>
        <div class="card-body">
          <div style="height: 220px;">
            <canvas id="graficaTemp"></canvas>
          </div>
        </div>
      </div>
    </div>

    <div class="col-lg-6 mb-4">
      <div class="card shadow h-100">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
          <h6 class="m-0 font-weight-bold text-primary">
            <i class="fas fa-tint mr-1"></i> Humedad (%)
          </h6>
          <span class="etiqueta-periodo-fisica badge badge-light border text-muted">Últimos 7 días</span>
        </div>
        <div class="card-body">
          <div style="height: 220px;">
            <canvas id="graficaHum"></canvas>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Fila 4: Diagnóstico de componentes, Alertas y eventos recientes, y Guía de estado -->
  <div class="row">

    <!-- Diagnóstico de componentes -->
    <div class="col-lg-4 mb-4">
      <div class="card shadow h-100">
        <div class="card-header py-3">
          <h6 class="m-0 font-weight-bold text-primary">
            <i class="fas fa-stethoscope mr-1"></i> Diagnóstico de componentes
          </h6>
        </div>
        <div class="card-body p-0">
          <div class="table-responsive">
            <table class="table table-sm mb-0">
              <thead class="thead-light">
                <tr>
                  <th>Métrica</th>
                  <th class="text-right">Puntaje</th>
                  <th class="text-right">Estado</th>
                </tr>
              </thead>
              <tbody id="tablaComponentes">
                <tr><td colspan="3" class="text-center text-muted py-3">Cargando...</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Alertas y eventos recientes -->
    <div class="col-lg-4 mb-4">
      <div class="card shadow h-100">
        <div class="card-header py-3">
          <h6 class="m-0 font-weight-bold text-primary">
            <i class="fas fa-bell mr-1"></i> Alertas y eventos recientes
          </h6>
        </div>
        <div class="card-body" id="listaEventos">
          <div class="text-muted small">Cargando eventos...</div>
        </div>
      </div>
    </div>

    <!-- ¿Qué significa este estado? -->
    <div class="col-lg-4 mb-4">
      <div class="card shadow h-100">
        <div class="card-header py-3">
          <h6 class="m-0 font-weight-bold text-primary">
            <i class="fas fa-info-circle mr-1"></i> ¿Qué significa este estado?
          </h6>
        </div>
        <div class="card-body small">
          <div class="d-flex align-items-start mb-3">
            <span class="badge badge-success mr-2 mt-1">80 – 100</span>
            <div>
              <div class="font-weight-bold text-gray-800">Saludable</div>
              <div class="text-muted">Funcionamiento óptimo y lecturas confiables.</div>
            </div>
          </div>
          <div class="d-flex align-items-start mb-3">
            <span class="badge badge-warning mr-2 mt-1">50 – 79</span>
            <div>
              <div class="font-weight-bold text-gray-800">En observación</div>
              <div class="text-muted">Variaciones o desfase; requiere seguimiento.</div>
            </div>
          </div>
          <div class="d-flex align-items-start mb-3">
            <span class="badge badge-danger mr-2 mt-1">0 – 49</span>
            <div>
              <div class="font-weight-bold text-gray-800">Crítico</div>
              <div class="text-muted">Inconsistencias relevantes; revisión prioritaria.</div>
            </div>
          </div>
          <hr class="my-2">
          <div class="text-muted font-italic">
            El monitoreo continuo ayuda a mantener la confiabilidad de los datos del sensor.
          </div>
        </div>
      </div>
    </div>

  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>