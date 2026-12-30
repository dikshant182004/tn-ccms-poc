$(async function () {
  let currentUser = null;

  try {
    const session = await CCMS_API.refresh();
    currentUser = session.user;
    $('#roleBadge').text(`${currentUser.role_label} · ${currentUser.full_name}`);
    if (currentUser.role !== 'admin') {
      $('#runAlertsBtn').addClass('d-none');
    }
  } catch {
    window.location.href = '/login.html';
    return;
  }

  function showTab(tab) {
    $('[data-panel]').addClass('d-none');
    $(`[data-panel="${tab}"]`).removeClass('d-none');
    $('#sidebarNav button').removeClass('active');
    $(`#sidebarNav button[data-tab="${tab}"]`).addClass('active');

    if (tab === 'overview') loadOverview();
    if (tab === 'cases') loadCases();
    if (tab === 'alerts') loadAlerts();
    if (tab === 'missing') loadMissing();
    if (tab === 'analytics') loadAnalytics();
    if (tab === 'registers') loadRegisters();
  }

  function loadOverview() {
    CCMS_API.get('/api/dashboard/overview').then(function (res) {
      const t = res.totals || {};
      const u = res.urgency || {};
      const d = res.daily_tracker || {};
      $('#kpiAll').text(t.all || 0);
      $('#kpiMhc').text(t.madras || 0);
      $('#kpiMb').text(t.madurai || 0);
      $('#kpiSc').text(t.supreme || 0);
      $('#urgRed').text(u.red || 0);
      $('#urgOrange').text(u.orange || 0);
      $('#urgYellow').text(u.yellow || 0);
      $('#urgGreen').text(u.green || 0);
      $('#dailyRec').text(d.received_today || 0);
      $('#dailyComp').text(d.completed_today || 0);

      const $list = $('#actFirstList').empty();
      (res.act_first || []).forEach(function (c) {
        $list.append(`<li class="list-group-item bg-transparent d-flex justify-content-between"><span><strong>${c.case_number}</strong> · ${c.court_name}</span><span class="badge bg-danger text-uppercase">${c.urgency}</span></li>`);
      });
    });
  }

  function loadCases() {
    CCMS_API.get('/api/dashboard/cases?limit=100').then(function (res) {
      const rows = res.data || [];
      if ($.fn.DataTable.isDataTable('#casesTable')) {
        $('#casesTable').DataTable().destroy();
      }
      const $tbody = $('#casesTable tbody').empty();
      rows.forEach(function (c) {
        $tbody.append(`<tr><td>${c.case_number}</td><td>${c.court_name}</td><td>${c.title}</td><td>${c.urgency}</td><td>${c.status}</td><td>${c.due_date || ''}</td></tr>`);
      });
      $('#casesTable').DataTable({ pageLength: 10 });
    });
  }

  function loadAlerts() {
    CCMS_API.get('/api/dashboard/alerts').then(function (res) {
      const $list = $('#alertsList').empty();
      (res.data || []).forEach(function (a) {
        $list.append(`<li class="list-group-item bg-transparent d-flex justify-content-between small"><span><strong>${a.case_number}</strong> · ${a.alert_type} → ${a.recipient_name || 'Officer'}</span><span>${a.status} · ${a.sent_at}</span></li>`);
      });
    });
  }

  function loadMissing() {
    CCMS_API.get('/api/dashboard/missing-items').then(function (res) {
      const $list = $('#missingList').empty();
      (res.data || []).forEach(function (m) {
        $list.append(`<li class="list-group-item bg-transparent small"><strong>${m.case_number}</strong> (${m.court_name}) — Missing: <span class="text-danger">${m.missing.join(', ')}</span></li>`);
      });
    });
  }

  function renderChart(elId, option) {
    const el = document.getElementById(elId);
    if (!el || !window.echarts) return;
    const existing = echarts.getInstanceByDom(el);
    const chart = existing || echarts.init(el);
    chart.setOption(option, true);
    chart.resize();
  }

  function loadAnalytics() {
    CCMS_API.get('/api/dashboard/analytics').then(function (res) {
      if (!window.echarts) return;
      const u = res.urgency_split || {};
      renderChart('chartUrgency', {
        tooltip: { trigger: 'item' },
        series: [{ type: 'pie', radius: ['45%', '70%'], data: [
          { value: u.red || 0, name: 'Red', itemStyle: { color: '#b91c1c' } },
          { value: u.orange || 0, name: 'Orange', itemStyle: { color: '#ea580c' } },
          { value: u.yellow || 0, name: 'Yellow', itemStyle: { color: '#f59e0b' } },
          { value: u.green || 0, name: 'Green', itemStyle: { color: '#047857' } },
        ]}],
      });
      const f = res.funnel || {};
      renderChart('chartFunnel', {
        xAxis: { type: 'category', data: Object.keys(f) },
        yAxis: { type: 'value' },
        series: [{ type: 'bar', data: Object.values(f), itemStyle: { color: '#6E1E2B' } }],
      });
      const a = res.ageing || {};
      renderChart('chartAgeing', {
        xAxis: { type: 'category', data: Object.keys(a) },
        yAxis: { type: 'value' },
        series: [{ type: 'bar', data: Object.values(a), itemStyle: { color: '#B58938' } }],
      });
      const w = res.section_workload || {};
      renderChart('chartWorkload', {
        tooltip: { trigger: 'axis' },
        grid: { left: 40, right: 20, bottom: 55, top: 20 },
        xAxis: { type: 'category', data: Object.keys(w), axisLabel: { interval: 0, rotate: 12 } },
        yAxis: { type: 'value' },
        series: [{ type: 'bar', data: Object.values(w), itemStyle: { color: '#4F131D', borderRadius: [4, 4, 0, 0] } }],
      });
      const rec = (res.trends && res.trends.received) || {};
      const comp = (res.trends && res.trends.completed) || {};
      const dates = Array.from(new Set([...Object.keys(rec), ...Object.keys(comp)])).sort();
      renderChart('chartTrend', {
        tooltip: { trigger: 'axis' },
        legend: { bottom: 0 },
        xAxis: { type: 'category', data: dates },
        yAxis: { type: 'value' },
        series: [
          { name: 'Received', type: 'line', smooth: true, data: dates.map((d) => rec[d] || 0), itemStyle: { color: '#6E1E2B' } },
          { name: 'Completed', type: 'line', smooth: true, data: dates.map((d) => comp[d] || 0), itemStyle: { color: '#047857' } },
        ],
      });
      const rej = res.rejection_reasons || {};
      renderChart('chartRejections', {
        tooltip: { trigger: 'item' },
        series: [{
          type: 'pie',
          radius: '65%',
          data: Object.keys(rej).length
            ? Object.entries(rej).map(([name, value]) => ({ name, value }))
            : [{ name: 'No rejections', value: 1, itemStyle: { color: '#d6d3d1' } }],
        }],
      });
    });
  }

  function loadRegisters() {
    CCMS_API.get('/api/dashboard/registers').then(function (res) {
      const $grid = $('#registersGrid').empty();
      (res.data || []).forEach(function (r) {
        const rows = Object.entries(r)
          .filter(([k]) => k !== 'name')
          .map(([k, v]) => `<div class="d-flex justify-content-between small"><span>${k}</span><strong>${v}</strong></div>`)
          .join('');
        $grid.append(`<div class="col-sm-6 col-lg-4"><div class="ccms-card p-3 h-100"><h2 class="h6 mb-2" style="color:var(--maroon);">${r.name}</h2>${rows}</div></div>`);
      });
    });
  }

  $('#sidebarNav button').on('click', function () {
    showTab($(this).data('tab'));
  });

  $('#runAlertsBtn').on('click', function () {
    CCMS_API.post('/api/dashboard/alerts/run', {}).then(function (res) {
      $('#dashAlert').removeClass('d-none').text(res.message);
      loadAlerts();
    });
  });

  $('#exportCsvBtn').on('click', function () {
    window.location.href = '/api/dashboard/cases/export';
  });

  $('#changePwdForm').on('submit', async function (e) {
    e.preventDefault();
    const $msg = $('#pwdMsg').addClass('d-none').removeClass('alert-danger alert-success');
    try {
      const res = await CCMS_API.post('/api/auth/change-password', {
        current_password: $('#currentPwd').val(),
        new_password: $('#newPwd').val(),
      });
      CCMS_API.setSession(res.access_token);
      $('#currentPwd').val('');
      $('#newPwd').val('');
      $msg.removeClass('d-none').addClass('alert-success').text('Password updated successfully.');
    } catch (xhr) {
      $msg.removeClass('d-none').addClass('alert-danger').text(xhr.responseJSON?.message || 'Password update failed.');
    }
  });

  $('#logoutBtn').on('click', async function () {
    try { await CCMS_API.post('/api/auth/logout', {}); } finally {
      CCMS_API.clearSession();
      window.location.href = '/login.html';
    }
  });

  showTab('overview');
});
