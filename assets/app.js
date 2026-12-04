(() => {
  'use strict';

  // Password visibility: only changes input type, never stores credentials.
  document.querySelectorAll('[data-password-toggle]').forEach(button => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.passwordToggle);
      if (!input) return;
      input.type = input.type === 'password' ? 'text' : 'password';
      button.setAttribute('aria-label', input.type === 'password' ? 'Show password' : 'Hide password');
      const icon = button.querySelector('i');
      if (icon) icon.className = input.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
    });
  });

  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebarOverlay');
  const setSidebar = show => {
    if (!sidebar || !overlay) return;
    sidebar.classList.toggle('is-open', show);
    overlay.classList.toggle('is-open', show);
  };
  document.getElementById('sidebarOpen')?.addEventListener('click', () => setSidebar(true));
  document.getElementById('sidebarClose')?.addEventListener('click', () => setSidebar(false));
  overlay?.addEventListener('click', () => setSidebar(false));

  let previousFocus = null;
  const showModal = (id) => {
    const modal = document.getElementById(id);
    if (!modal) return;
    previousFocus = document.activeElement;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    modal.querySelector('input:not([type="hidden"]),select,button')?.focus();
  };
  const hideModal = () => {
    document.querySelectorAll('.modal-backdrop.is-open').forEach(modal => {
      modal.classList.remove('is-open');
      modal.setAttribute('aria-hidden', 'true');
    });
    document.body.style.overflow = '';
    previousFocus?.focus?.();
  };
  document.querySelectorAll('[data-open-modal]').forEach(button => {
    button.addEventListener('click', () => {
      if (button.disabled) return;
      if (button.dataset.openModal === 'scheduleModal') resetScheduleForm();
      showModal(button.dataset.openModal);
    });
  });
  document.querySelectorAll('[data-close-modal]').forEach(button => button.addEventListener('click', hideModal));
  document.querySelectorAll('.modal-backdrop').forEach(modal => {
    modal.addEventListener('click', event => { if (event.target === modal) hideModal(); });
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape') { hideModal(); setSidebar(false); }
    if (event.key !== 'Tab') return;
    const modal = document.querySelector('.modal-backdrop.is-open');
    if (!modal) return;
    const nodes = [...modal.querySelectorAll('button:not(:disabled),input:not([type="hidden"]):not(:disabled),select:not(:disabled)')];
    if (nodes.length < 2) return;
    const first = nodes[0], last = nodes[nodes.length - 1];
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
  });

  function resetScheduleForm() {
    const form = document.getElementById('scheduleForm');
    if (!form) return;
    form.reset();
    document.getElementById('scheduleAction').value = 'add_schedule';
    document.getElementById('scheduleId').value = '';
    document.getElementById('scheduleModalTitle').textContent = 'New feeding schedule';
    document.getElementById('scheduleSubmit').textContent = 'Save schedule';
  }
  document.querySelectorAll('[data-edit-schedule]').forEach(button => {
    button.addEventListener('click', () => {
      try {
        const value = JSON.parse(button.dataset.editSchedule);
        document.getElementById('scheduleAction').value = 'edit_schedule';
        document.getElementById('scheduleId').value = value.id;
        document.getElementById('scheduleDevice').value = String(value.device_id);
        document.getElementById('feedingTime').value = value.feeding_time;
        document.getElementById('foodAmount').value = value.food_amount;
        document.getElementById('scheduleModalTitle').textContent = 'Edit feeding schedule';
        document.getElementById('scheduleSubmit').textContent = 'Save changes';
        showModal('scheduleModal');
      } catch (error) {
        console.error('Unable to load schedule into the editor.');
      }
    });
  });
  document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => {
      if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
  });

  const source = document.getElementById('chart-data');
  const canvas = document.getElementById('conditionsChart');
  if (source && canvas && typeof Chart !== 'undefined') {
    try {
      const data = JSON.parse(source.textContent);
      const datasets = {
        water: { name: 'Water level', unit: '%', color: '#13a89e', fill: 'rgba(19,168,158,0.10)', values: data.water, min: 0, max: 100 },
        temperature: { name: 'Temperature', unit: '°C', color: '#dd9360', fill: 'rgba(221,147,96,0.10)', values: data.temperature },
        ph: { name: 'pH level', unit: 'pH', color: '#8a72d1', fill: 'rgba(138,114,209,0.10)', values: data.ph, min: 0, max: 14 }
      };
      const getDataset = key => ({
        label: datasets[key].name,
        data: datasets[key].values,
        borderColor: datasets[key].color,
        backgroundColor: datasets[key].fill,
        borderWidth: 2.5,
        tension: 0.35,
        fill: true,
        pointRadius: data.labels.length <= 8 ? 3 : 0,
        pointHoverRadius: 5,
        pointBackgroundColor: datasets[key].color
      });
      let current = 'water';
      const chart = new Chart(canvas, {
        type: 'line',
        data: { labels: data.labels, datasets: [getDataset(current)] },
        options: {
          maintainAspectRatio: false, responsive: true,
          interaction: { mode: 'index', intersect: false },
          plugins: {
            legend: { display: false },
            tooltip: { backgroundColor: '#132e40', padding: 12, titleFont: { family: 'DM Sans' }, bodyFont: { family: 'DM Sans' }, callbacks: { label: ctx => `${ctx.parsed.y} ${datasets[current].unit}` } }
          },
          scales: {
            x: { grid: { display: false }, border: { display: false }, ticks: { maxTicksLimit: 5, color: '#9eb1be', font: { size: 10, family: 'DM Sans' }, maxRotation: 0 } },
            y: { min: 0, max: 100, grid: { color: '#eff3f5' }, border: { display: false, dash: [4, 4] }, ticks: { maxTicksLimit: 5, color: '#9eb1be', font: { size: 10, family: 'DM Sans' } } }
          }
        }
      });
      document.querySelectorAll('[data-chart]').forEach(tab => {
        tab.addEventListener('click', () => {
          current = tab.dataset.chart;
          document.querySelectorAll('[data-chart]').forEach(other => other.classList.toggle('is-active', other === tab));
          chart.data.datasets = [getDataset(current)];
          chart.options.scales.y.max = datasets[current].max;
          chart.options.scales.y.min = datasets[current].min;
          chart.update();
        });
      });
    } catch (error) {
      console.error('Unable to draw sensor history chart.');
    }
  }
})();
