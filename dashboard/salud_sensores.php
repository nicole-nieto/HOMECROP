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


(function () {
  let chartEvolucion = null;
  let chartTemp = null;
  let chartHum = null;

  const textosPeriodo = {
    '24h': 'Últimas 24 horas',
    '7d': 'Últimos 7 días',
    '30d': 'Últimos 30 días',
    'todo': 'Todo el historial'
  };

  const bandasSaludPlugin = {
    id: 'bandasSaludPlugin',
    beforeDatasetsDraw(chart) {
      const { ctx, chartArea, scales } = chart;
      if (!chartArea || !scales.y) return;

      const yTop = chartArea.top;
      const yBottom = chartArea.bottom;
      const y80 = Math.max(yTop, Math.min(yBottom, scales.y.getPixelForValue(80)));
      const y50 = Math.max(yTop, Math.min(yBottom, scales.y.getPixelForValue(50)));

      ctx.save();
      ctx.fillStyle = 'rgba(28, 200, 138, 0.12)';
      ctx.fillRect(chartArea.left, yTop, chartArea.right - chartArea.left, y80 - yTop);

      ctx.fillStyle = 'rgba(246, 194, 62, 0.14)';
      ctx.fillRect(chartArea.left, y80, chartArea.right - chartArea.left, y50 - y80);

      ctx.fillStyle = 'rgba(231, 74, 59, 0.12)';
      ctx.fillRect(chartArea.left, y50, chartArea.right - chartArea.left, yBottom - y50);

      ctx.beginPath();
      ctx.setLineDash([5, 5]);
      ctx.strokeStyle = 'rgba(231, 74, 59, 0.65)';
      ctx.lineWidth = 1.5;
      ctx.moveTo(chartArea.left, y50);
      ctx.lineTo(chartArea.right, y50);
      ctx.stroke();
      ctx.restore();
    }
  };

  function renderEvolucion(labels, valores) {
    const ctx = document.getElementById('graficaEvolucion').getContext('2d');
    if (chartEvolucion) {
      chartEvolucion.data.labels = labels;
      chartEvolucion.data.datasets[0].data = valores;
      chartEvolucion.update();
      return;
    }
    chartEvolucion = new Chart(ctx, {
      type: 'line',
      data: {
        labels: labels,
        datasets: [{
          label: 'Salud del sensor',
          data: valores,
          borderColor: '#1cc88a',
          backgroundColor: 'rgba(28, 200, 138, 0.15)',
          borderWidth: 2.5,
          pointRadius: 4,
          pointBackgroundColor: '#1cc88a',
          tension: 0.25,
          fill: false
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: { min: 0, max: 100 }
        },
        plugins: {
          legend: { display: false }
        }
      },
      plugins: [bandasSaludPlugin]
    });
  }

  function renderLineaFisica(canvasId, chartRefSetter, getChartRef, labels, valores, colorHex, yMin, yMax) {
    const ctx = document.getElementById(canvasId).getContext('2d');
    const existing = getChartRef();
    if (existing) {
      existing.data.labels = labels;
      existing.data.datasets[0].data = valores;
      existing.update();
      return;
    }
    const created = new Chart(ctx, {
      type: 'line',
      data: {
        labels: labels,
        datasets: [{
          data: valores,
          borderColor: colorHex,
          backgroundColor: 'transparent',
          borderWidth: 2,
          pointRadius: 2,
          tension: 0.25,
          spanGaps: true
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: { suggestedMin: yMin, suggestedMax: yMax }
        },
        plugins: {
          legend: { display: false }
        }
      }
    });
    chartRefSetter(created);
  }

  function renderComponentes(componentes, congelado) {
    const tbody = document.getElementById('tablaComponentes');
    tbody.innerHTML = '';

    componentes.forEach(c => {
      const est = c.estado || { texto: 'Sin datos', badge: 'badge-secondary' };
      const puntajeTxt = (c.puntaje !== null && c.puntaje !== undefined) ? c.puntaje : '--';
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td class="font-weight-bold text-gray-800">${c.metrica}</td>
        <td class="text-right">${puntajeTxt}</td>
        <td class="text-right"><span class="badge ${est.badge}">${est.texto}</span></td>
      `;
      tbody.appendChild(tr);
    });

    const trCong = document.createElement('tr');
    trCong.innerHTML = `
      <td class="font-weight-bold text-gray-800">Sensor congelado</td>
      <td class="text-right">${congelado ? 'Sí' : 'No detectado'}</td>
      <td class="text-right">
        <span class="badge ${congelado ? 'badge-danger' : 'badge-light border text-muted'}">
          ${congelado ? 'Alerta' : 'Sin alerta'}
        </span>
      </td>
    `;
    tbody.appendChild(trCong);
  }

  function renderEventos(eventos) {
    const cont = document.getElementById('listaEventos');
    cont.innerHTML = '';

    eventos.forEach(ev => {
      const puntoColor = ev.tipo === 'danger' ? 'text-danger' : (ev.tipo === 'warning' ? 'text-warning' : 'text-success');
      const div = document.createElement('div');
      div.className = 'mb-3 pb-2 border-bottom';
      div.innerHTML = `
        <div class="small text-muted">
          <i class="fas fa-circle ${puntoColor} mr-1" style="font-size: 0.65rem;"></i>
          ${ev.fecha} — <strong class="text-gray-800">${ev.titulo}</strong>
        </div>
        <div class="small text-muted mt-1">${ev.detalle}</div>
      `;
      cont.appendChild(div);
    });
  }

  async function cargarDashboard() {
    const periodo = document.getElementById('selectorPeriodo').value || '7d';
    const textoPeriodo = textosPeriodo[periodo] || 'Últimos 7 días';

    document.getElementById('etiquetaPeriodoEvolucion').textContent = `${textoPeriodo} · Umbral crítico: 50`;
    document.querySelectorAll('.etiqueta-periodo-fisica').forEach(el => {
      el.textContent = textoPeriodo;
    });

    try {
      const resp = await fetch(`api/salud.php?periodo=${encodeURIComponent(periodo)}`, { credentials: 'same-origin' });
      const data = await resp.json();

      if (!resp.ok || !data.ok) {
        document.getElementById('listaEventos').innerHTML =
          `<div class="alert alert-danger small mb-0">${data.error || 'Error al cargar datos'}</div>`;
        return;
      }

      document.getElementById('subtituloSensor').textContent =
        `Sensor ${data.sensor_id} · Monitoreo continuo y diagnóstico de confiabilidad`;
      document.getElementById('ultimaActualizacionBadge').textContent =
        `Última actualización: ${data.ultima_actualizacion}`;

      const gPuntaje = data.salud_general?.puntaje;
      const gSem = data.salud_general?.semaforo || { texto: 'Sin datos', badge: 'badge-secondary', color: 'secondary' };

      document.getElementById('kpiCardSalud').className = `card border-left-${gSem.color} shadow h-100 py-2`;
      document.getElementById('kpiSaludValor').textContent =
        (gPuntaje !== null && gPuntaje !== undefined) ? `${Number(gPuntaje).toFixed(0)} / 100` : '-- / 100';
      document.getElementById('kpiSaludSub').innerHTML =
        `<span class="badge ${gSem.badge}">${gSem.texto}</span>`;

      document.getElementById('kpiCardEstado').className = `card border-left-${gSem.color} shadow h-100 py-2`;
      document.getElementById('kpiEstadoTexto').textContent = gSem.texto;
      document.getElementById('kpiEstadoDetalle').textContent =
        (data.dias_sin_datos !== null && data.dias_sin_datos > 1)
          ? `Sin datos hace ${Number(data.dias_sin_datos).toFixed(1)} días`
          : 'Lecturas al día';

      const tPuntaje = data.salud_temperatura?.puntaje ?? 0;
      const hPuntaje = data.salud_humedad?.puntaje ?? 0;
      document.getElementById('kpiTempValor').textContent = `${Number(tPuntaje).toFixed(0)} / 100`;
      document.getElementById('kpiHumValor').textContent = `${Number(hPuntaje).toFixed(0)} / 100`;

      renderEvolucion(data.evolucion?.labels || [], data.evolucion?.valores || []);
      renderLineaFisica(
        'graficaTemp',
        v => { chartTemp = v; },
        () => chartTemp,
        data.fisicas?.labels || [],
        data.fisicas?.temperatura || [],
        '#1cc88a',
        0,
        30
      );
      renderLineaFisica(
        'graficaHum',
        v => { chartHum = v; },
        () => chartHum,
        data.fisicas?.labels || [],
        data.fisicas?.humedad || [],
        '#36b9cc',
        0,
        100
      );
      renderComponentes(data.componentes || [], Boolean(data.sensor_congelado));
      renderEventos(data.eventos || []);
    } catch (err) {
      console.error(err);
      document.getElementById('listaEventos').innerHTML =
        `<div class="alert alert-danger small mb-0">Error de conexión con api/salud.php</div>`;
    }
  }

  document.getElementById('selectorPeriodo').addEventListener('change', cargarDashboard);
  document.getElementById('btnRefrescar').addEventListener('click', cargarDashboard);
  document.addEventListener('DOMContentLoaded', cargarDashboard);
})();
</script>

<?php
require_once "vistas/parte_inferior.php";
?>