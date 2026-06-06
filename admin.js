const appConfig = window.APP_CONFIG || {};
const shiftBth = appConfig.shiftBth;
const programRegular = appConfig.programRegular;
const programBth = appConfig.programBth;

function isAdminPage(url) {
  return new URL(url, window.location.href).pathname.endsWith('admin.php');
}

function isDashboardPage(url) {
  return new URL(url, window.location.href).pathname.endsWith('dashboard.php');
}

function setActiveMenu(url) {
  const target = new URL(url, window.location.href);
  document.querySelectorAll('.admin-menu a').forEach(link => {
    const linkUrl = new URL(link.href, window.location.href);
    const samePath = linkUrl.pathname === target.pathname;
    const sameSection = linkUrl.searchParams.get('section') === target.searchParams.get('section');
    if (link.classList.contains('subitem')) {
      link.classList.toggle('active-sub', samePath && sameSection);
    } else {
      const isAdminRoot = samePath && target.pathname.endsWith('admin.php') && linkUrl.pathname.endsWith('admin.php');
      link.classList.toggle('active', isAdminRoot || (samePath && (!target.searchParams.has('section') || linkUrl.searchParams.get('section') === target.searchParams.get('section'))));
    }
  });
}

function syncElementAttributes(target, source) {
  [...target.attributes].forEach(attribute => target.removeAttribute(attribute.name));
  [...source.attributes].forEach(attribute => target.setAttribute(attribute.name, attribute.value));
}

function applyPageHtml(html, url, pushState) {
  const doc = new DOMParser().parseFromString(html, 'text/html');
  const nextMain = doc.querySelector('.admin-content main') || doc.querySelector('main');
  const nextSidebar = doc.querySelector('.sidebar');
  const nextTopbar = doc.querySelector('.admin-topbar');
  const currentMain = document.querySelector('.admin-content main');
  const currentSidebar = document.querySelector('.sidebar');
  const currentTopbar = document.querySelector('.admin-topbar');

  if (nextMain && currentMain) {
    syncElementAttributes(currentMain, nextMain);
    currentMain.innerHTML = nextMain.innerHTML;
  }
  if (nextSidebar && currentSidebar) currentSidebar.innerHTML = nextSidebar.innerHTML;
  if (nextTopbar && currentTopbar) currentTopbar.innerHTML = nextTopbar.innerHTML;
  setActiveMenu(url);
  if (pushState) history.pushState(null, '', url);
  initializeDynamicPage(true);
  document.body.classList.remove('sidebar-open', 'page-loading');
}

async function fetchAppPage(url) {
  const headers = { 'X-Requested-With': 'XMLHttpRequest' };
  if (isAdminPage(url) && isAdminPage(window.location.href)) {
    headers['X-Admin-Partial'] = '1';
  }
  if (isDashboardPage(url) && isDashboardPage(window.location.href)) {
    headers['X-App-Partial'] = '1';
  }
  const response = await fetch(url, { headers });
  if (!response.ok) throw new Error('No se pudo cargar la pantalla.');
  return response.text();
}

async function loadAppPage(url, pushState = true) {
  const html = await fetchAppPage(url);
  applyPageHtml(html, url, pushState);
}

function syncDialogScrollLock() {
  document.body.classList.toggle('dialog-open', !!document.querySelector('dialog[open]'));
}

function escapeSelectorValue(value) {
  if (window.CSS && typeof window.CSS.escape === 'function') {
    return window.CSS.escape(value);
  }

  return String(value).replace(/["\\]/g, '\\$&');
}

function captureScheduleState(form) {
  const scheduleSection = form.closest('[data-schedule-level-panel]') || document.querySelector('[data-schedule-level-panel]:not(.is-hidden)');
  const browser = form.closest('[data-schedule-browser]') || scheduleSection?.querySelector('[data-schedule-browser]');
  const levelId = scheduleSection?.dataset.scheduleLevelPanel || form.querySelector('input[name="level_id"]')?.value || '';

  return {
    scrollY: window.scrollY,
    activeElementId: document.activeElement?.id || '',
    levelId,
    teacherId: browser?.querySelector('[data-schedule-teacher].is-active')?.dataset.scheduleTeacher || '',
    courseId: browser?.querySelector('[data-schedule-course].is-active')?.dataset.scheduleCourse || '',
    openFormIds: [...document.querySelectorAll('.subject-load-card[open] form[id]')].map(item => item.id),
  };
}

function restoreScheduleState(state) {
  if (!state) return;

  if (state.levelId) {
    document.querySelector(`[data-schedule-level-tab="${escapeSelectorValue(state.levelId)}"]`)?.click();
  }

  const levelPanel = state.levelId
    ? document.querySelector(`[data-schedule-level-panel="${escapeSelectorValue(state.levelId)}"]`)
    : document;
  const browser = levelPanel?.querySelector('[data-schedule-browser]');

  if (browser && state.teacherId) {
    browser.querySelector(`[data-schedule-teacher="${escapeSelectorValue(state.teacherId)}"]`)?.click();
  }

  if (browser && state.courseId) {
    browser.querySelector(`[data-schedule-course="${escapeSelectorValue(state.courseId)}"]`)?.click();
  }

  state.openFormIds.forEach(formId => {
    document.getElementById(formId)?.closest('details')?.setAttribute('open', '');
  });

  if (state.activeElementId) {
    document.getElementById(state.activeElementId)?.focus({ preventScroll: true });
  }

  requestAnimationFrame(() => window.scrollTo(0, state.scrollY));
}

function capturePageState(form) {
  return {
    scrollY: window.scrollY,
    activeElementId: document.activeElement?.id || '',
    openDetailsIds: [...document.querySelectorAll('details[open][id]')].map(item => item.id),
    openDialogId: form.closest('dialog')?.id || '',
    schedule: form.closest('[data-schedule-level-panel]') || form.querySelector('input[name="section"]')?.value === 'carga'
      ? captureScheduleState(form)
      : null,
  };
}

function restorePageState(state) {
  if (!state) return;

  restoreScheduleState(state.schedule);
  state.openDetailsIds.forEach(id => {
    document.getElementById(id)?.setAttribute('open', '');
  });

  const dialogToReopen = state.openDialogId ? document.getElementById(state.openDialogId) : null;
  if (dialogToReopen) {
    if (typeof dialogToReopen.showModal === 'function') {
      dialogToReopen.showModal();
    } else {
      dialogToReopen.setAttribute('open', '');
    }
  }

  if (state.activeElementId) {
    document.getElementById(state.activeElementId)?.focus({ preventScroll: true });
  }

  requestAnimationFrame(() => window.scrollTo(0, state.scrollY));
}

function formStateUrl(url, formData) {
  const nextUrl = new URL(url.href);
  ['section', 'date', 'shift', 'level_id'].forEach(key => {
    const value = formData.get(key);
    if (value) nextUrl.searchParams.set(key, value);
  });
  return nextUrl.href;
}

function initializeSignatureForm() {
  const signatureForm = document.getElementById('signatureForm');
  const signatureCanvas = document.getElementById('signatureCanvas');
  const signatureData = document.getElementById('signatureData');
  const clearSignature = document.getElementById('clearSignature');
  if (!signatureForm || !signatureCanvas || !signatureData || !clearSignature || signatureForm.dataset.initialized === '1') return;
  signatureForm.dataset.initialized = '1';

  const context = signatureCanvas.getContext('2d');
  let drawing = false;
  let hasSignature = false;

  function resizeSignatureCanvas() {
    const rect = signatureCanvas.getBoundingClientRect();
    const ratio = Math.max(window.devicePixelRatio || 1, 1);
    const image = hasSignature ? signatureCanvas.toDataURL('image/png') : '';
    signatureCanvas.width = Math.max(320, Math.floor(rect.width * ratio));
    signatureCanvas.height = Math.max(130, Math.floor(rect.height * ratio));
    context.setTransform(ratio, 0, 0, ratio, 0, 0);
    context.lineCap = 'round';
    context.lineJoin = 'round';
    context.strokeStyle = '#003fbd';
    context.lineWidth = 2.8;
    if (image) {
      const previous = new Image();
      previous.onload = () => context.drawImage(previous, 0, 0, rect.width, rect.height);
      previous.src = image;
    }
  }

  function pointerPosition(event) {
    const rect = signatureCanvas.getBoundingClientRect();
    return { x: event.clientX - rect.left, y: event.clientY - rect.top };
  }

  signatureCanvas.addEventListener('pointerdown', event => {
    event.preventDefault();
    signatureCanvas.setPointerCapture(event.pointerId);
    drawing = true;
    hasSignature = true;
    const point = pointerPosition(event);
    context.beginPath();
    context.moveTo(point.x, point.y);
  });

  signatureCanvas.addEventListener('pointermove', event => {
    if (!drawing) return;
    event.preventDefault();
    const point = pointerPosition(event);
    context.lineTo(point.x, point.y);
    context.stroke();
  });

  ['pointerup', 'pointercancel', 'pointerleave'].forEach(type => {
    signatureCanvas.addEventListener(type, () => {
      drawing = false;
    });
  });

  clearSignature.addEventListener('click', () => {
    context.clearRect(0, 0, signatureCanvas.width, signatureCanvas.height);
    signatureData.value = '';
    hasSignature = false;
  });

  signatureForm.addEventListener('submit', event => {
    const fileInput = signatureForm.querySelector('input[type="file"]');
    if (hasSignature) {
      signatureData.value = signatureCanvas.toDataURL('image/png');
      return;
    }
    signatureData.value = '';
    if (!fileInput || !fileInput.files.length) {
      event.preventDefault();
      alert('Dibuje su firma antes de guardarla.');
    }
  }, true);

  resizeSignatureCanvas();
  window.addEventListener('resize', resizeSignatureCanvas);
}

function distanceMeters(lat1, lon1, lat2, lon2) {
  const radius = 6371000;
  const toRad = value => value * Math.PI / 180;
  const dLat = toRad(lat2 - lat1);
  const dLon = toRad(lon2 - lon1);
  const a = Math.sin(dLat / 2) ** 2 +
    Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) *
    Math.sin(dLon / 2) ** 2;
  return Math.round(radius * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
}

function initializeGpsForms() {
  const main = document.querySelector('main[data-page="dashboard"]');
  const gpsStatus = document.querySelector('#gpsStatus');
  const gpsButtons = document.querySelectorAll('.gps-button');
  const gpsForms = document.querySelectorAll('.gps-form');
  if (!main || gpsForms.length === 0 || main.dataset.gpsInitialized === '1') return;
  main.dataset.gpsInitialized = '1';

  const schoolLocation = {
    lat: main.dataset.gpsLat ? Number(main.dataset.gpsLat) : null,
    lng: main.dataset.gpsLng ? Number(main.dataset.gpsLng) : null,
    radius: Number(main.dataset.gpsRadius || 0),
    maxAccuracy: Number(main.dataset.gpsMaxAccuracy || 0),
    timeout: Number(main.dataset.gpsTimeout || appConfig.gpsTimeout || 10000),
    maximumAge: Number(main.dataset.gpsMaximumAge || appConfig.gpsMaximumAge || 0),
  };
  const needsGps = main.dataset.needsGps === '1';
  const auditBase = {
    csrf_token: main.dataset.auditCsrf || '',
    section: 'asistencia',
    action: 'log_gps_issue',
    date: main.dataset.auditDate || '',
    shift: main.dataset.auditShift || '',
  };

  function lockGps(message) {
    if (!gpsStatus) return;
    gpsStatus.textContent = message;
    gpsStatus.className = 'gps-status gps-denied';
    gpsButtons.forEach(button => button.disabled = true);
  }

  function logGpsIssue(eventType, message, details = {}) {
    const body = new FormData();
    Object.entries({ ...auditBase, event_type: eventType, message, ...details }).forEach(([key, value]) => {
      if (value !== undefined && value !== null) body.append(key, value);
    });
    fetch('dashboard.php', { method: 'POST', body, credentials: 'same-origin' }).catch(() => {});
  }

  function unlockGps(position) {
    if (!gpsStatus) return false;
    const lat = position.coords.latitude;
    const lng = position.coords.longitude;
    const accuracy = position.coords.accuracy || 0;
    const locatedAt = Math.floor(Date.now() / 1000);
    const distance = distanceMeters(schoolLocation.lat, schoolLocation.lng, lat, lng);

    if (accuracy > schoolLocation.maxAccuracy) {
      const message = `La precision del GPS es baja (${Math.round(accuracy)} m). Intente nuevamente.`;
      lockGps(message);
      logGpsIssue('gps_baja_precision', message, { latitude: lat, longitude: lng, distance });
      gpsButtons.forEach(button => button.disabled = false);
      return false;
    }

    if (distance > schoolLocation.radius) {
      const message = `Fuera del colegio. Distancia aproximada: ${distance} m.`;
      gpsStatus.textContent = `${message} Radio configurado: ${schoolLocation.radius} m.`;
      gpsStatus.className = 'gps-status gps-ok';
      logGpsIssue('gps_distancia_cliente', message, { latitude: lat, longitude: lng, distance });
    } else {
      gpsStatus.textContent = `Ubicacion verificada. Distancia aproximada: ${distance} m.`;
      gpsStatus.className = 'gps-status gps-ok';
    }

    gpsForms.forEach(form => {
      form.querySelector('[name="latitude"]').value = lat;
      form.querySelector('[name="longitude"]').value = lng;
      form.querySelector('[name="accuracy"]').value = accuracy;
      form.querySelector('[name="located_at"]').value = locatedAt;
    });
    gpsButtons.forEach(button => button.disabled = false);
    return true;
  }

  gpsForms.forEach(form => {
    form.addEventListener('submit', event => {
      if (form.dataset.gpsFresh === '1') return;
      event.preventDefault();
      const button = form.querySelector('.gps-button');
      if (button) {
        button.dataset.originalText = button.dataset.originalText || button.textContent;
        button.disabled = true;
        button.textContent = 'Verificando ubicacion...';
      }
      navigator.geolocation.getCurrentPosition(position => {
        if (unlockGps(position)) {
          form.dataset.gpsFresh = '1';
          form.requestSubmit();
          return;
        }
        if (button) button.textContent = button.dataset.originalText;
      }, () => {
        const message = 'No se pudo obtener ubicacion actual. Active el GPS e intente nuevamente.';
        lockGps(message);
        logGpsIssue('sin_permiso_gps', message);
        if (button) button.textContent = button.dataset.originalText;
      }, { enableHighAccuracy: true, timeout: schoolLocation.timeout, maximumAge: schoolLocation.maximumAge });
    });
  });

  if (!needsGps) {
    gpsButtons.forEach(button => button.disabled = true);
  } else if (!schoolLocation.lat || !schoolLocation.lng) {
    const message = 'El director debe configurar la ubicacion GPS del colegio.';
    lockGps(message);
    logGpsIssue('gps_no_configurado', message);
  } else if (!navigator.geolocation) {
    const message = 'Este navegador no permite obtener ubicacion GPS.';
    lockGps(message);
    logGpsIssue('sin_gps', message);
  } else {
    navigator.geolocation.getCurrentPosition(unlockGps, () => {
      const message = 'Active el permiso de ubicacion para registrar asistencia.';
      lockGps(message);
      logGpsIssue('sin_permiso_gps', message);
    }, { enableHighAccuracy: true, timeout: schoolLocation.timeout, maximumAge: schoolLocation.maximumAge });
  }
}

function initializeDynamicPage(afterPartial = false) {
  document.querySelectorAll('.admin-content form').forEach(syncWorkShiftSelection);
  initializeSignatureForm();
  if (afterPartial) {
    initializeGpsForms();
  }
}

document.addEventListener('click', event => {
  const levelButton = event.target.closest('[data-schedule-level-tab]');
  if (levelButton) {
    const levelId = levelButton.dataset.scheduleLevelTab;
    const section = levelButton.closest('.admin-section') || document;

    section.querySelectorAll('[data-schedule-level-tab]').forEach(button => {
      button.classList.toggle('is-active', button === levelButton);
    });
    section.querySelectorAll('[data-schedule-level-panel]').forEach(panel => {
      panel.classList.toggle('is-hidden', panel.dataset.scheduleLevelPanel !== levelId);
    });
    return;
  }

  const teacherButton = event.target.closest('[data-schedule-teacher]');
  if (teacherButton) {
    const browser = teacherButton.closest('[data-schedule-browser]');
    if (!browser) return;
    const teacherId = teacherButton.dataset.scheduleTeacher;

    browser.querySelectorAll('[data-schedule-teacher]').forEach(button => {
      button.classList.toggle('is-active', button === teacherButton);
    });
    browser.querySelectorAll('[data-teacher-courses]').forEach(panel => {
      panel.classList.toggle('is-hidden', panel.dataset.teacherCourses !== teacherId);
    });
    browser.querySelectorAll('[data-course-subjects]').forEach(panel => {
      panel.classList.add('is-hidden');
    });

    const firstCourse = browser.querySelector(`[data-teacher-courses="${teacherId}"] [data-schedule-course]`);
    if (firstCourse) {
      firstCourse.click();
    }
    return;
  }

  const courseButton = event.target.closest('[data-schedule-course]');
  if (courseButton) {
    const browser = courseButton.closest('[data-schedule-browser]');
    if (!browser) return;
    const courseId = courseButton.dataset.scheduleCourse;
    const courseList = courseButton.closest('[data-teacher-courses]');

    courseList?.querySelectorAll('[data-schedule-course]').forEach(button => {
      button.classList.toggle('is-active', button === courseButton);
    });
    browser.querySelectorAll('[data-course-subjects]').forEach(panel => {
      panel.classList.toggle('is-hidden', panel.dataset.courseSubjects !== courseId);
    });
    return;
  }

  const dialogOpenButton = event.target.closest('[data-dialog-open]');
  if (dialogOpenButton) {
    const dialog = document.getElementById(dialogOpenButton.dataset.dialogOpen);
    if (dialog) {
      document.querySelectorAll('dialog[open]').forEach(openDialog => {
        if (openDialog !== dialog && typeof openDialog.close === 'function') {
          openDialog.close();
        }
      });
      if (typeof dialog.showModal === 'function') {
        dialog.showModal();
      } else {
        dialog.setAttribute('open', '');
      }
      syncDialogScrollLock();
      dialog.querySelector('input:not([type="hidden"]), select, textarea, button')?.focus();
    }
    return;
  }

  const dialogCloseButton = event.target.closest('[data-dialog-close]');
  if (dialogCloseButton) {
    const dialog = dialogCloseButton.closest('dialog');
    if (dialog && typeof dialog.close === 'function') {
      dialog.close();
    } else {
      dialog?.removeAttribute('open');
    }
    syncDialogScrollLock();
    return;
  }

  if (typeof HTMLDialogElement !== 'undefined' && event.target instanceof HTMLDialogElement && event.target.classList.contains('app-dialog')) {
    event.target.close();
    syncDialogScrollLock();
    return;
  }

  const confirmButton = event.target.closest('[data-confirm]');
  if (confirmButton && !confirm(confirmButton.dataset.confirm)) {
    event.preventDefault();
    return;
  }

  const link = event.target.closest('a[href]');
  if (!link || event.ctrlKey || event.metaKey || event.shiftKey) return;

  const url = new URL(link.href, window.location.href);
  const sameOrigin = url.origin === window.location.origin;
  const ajaxPage = ['admin.php', 'dashboard.php', 'reporte.php'].some(page => url.pathname.endsWith(page));
  if (!sameOrigin || !ajaxPage) return;

  event.preventDefault();
  if (url.href === window.location.href) {
    document.body.classList.remove('sidebar-open', 'page-loading');
    return;
  }
  document.body.classList.add('page-loading');
  setActiveMenu(url.href);
  loadAppPage(url.href).catch(() => {
    window.location.href = url.href;
  });
});

document.addEventListener('submit', event => {
  if (event.defaultPrevented) return;
  const form = event.target;
  if (!form.matches('.admin-content form')) return;
  if (form.matches('[data-full-submit]')) return;
  const method = (form.getAttribute('method') || 'get').toLowerCase();
  const url = new URL(form.action || window.location.href, window.location.href);
  const ajaxPostPage = ['admin.php', 'dashboard.php'].some(page => url.pathname.endsWith(page));

  if (method !== 'get' && !ajaxPostPage) return;

  event.preventDefault();
  const formData = new FormData(form);
  if (event.submitter && event.submitter.name) {
    formData.set(event.submitter.name, event.submitter.value);
  }

  if (method === 'get') {
    formData.forEach((value, key) => url.searchParams.set(key, value));
    document.body.classList.add('page-loading');
    loadAppPage(url.href).catch(() => {
      window.location.href = url.href;
    });
    return;
  }

  const pageState = capturePageState(form);
  const headers = { 'X-Requested-With': 'XMLHttpRequest' };
  if (url.pathname.endsWith('admin.php')) headers['X-Admin-Partial'] = '1';
  if (url.pathname.endsWith('dashboard.php')) headers['X-App-Partial'] = '1';

  document.body.classList.add('page-loading');
  fetch(url.href, {
    method: 'POST',
    body: formData,
    headers
  })
    .then(response => response.text())
    .then(html => {
      const doc = new DOMParser().parseFromString(html, 'text/html');
      const nextMain = doc.querySelector('.admin-content main') || doc.querySelector('main');
      const nextSidebar = doc.querySelector('.sidebar');
      const nextTopbar = doc.querySelector('.admin-topbar');
      const currentMain = document.querySelector('.admin-content main');
      if (nextMain && currentMain) {
        syncElementAttributes(currentMain, nextMain);
        currentMain.innerHTML = nextMain.innerHTML;
      }
      if (nextSidebar) document.querySelector('.sidebar').innerHTML = nextSidebar.innerHTML;
      if (nextTopbar && document.querySelector('.admin-topbar')) document.querySelector('.admin-topbar').innerHTML = nextTopbar.innerHTML;
      initializeDynamicPage(true);
      syncDialogScrollLock();
      restorePageState(pageState);
      history.replaceState(null, '', formStateUrl(url, formData));
      document.body.classList.remove('page-loading');
    })
    .catch(() => {
      document.body.classList.remove('page-loading');
      form.submit();
    });
});

window.addEventListener('popstate', () => {
  loadAppPage(window.location.href, false).catch(() => window.location.reload());
});

document.addEventListener('click', event => {
  const captureLocationBtn = event.target.closest('#captureLocationBtn');
  if (!captureLocationBtn) return;

  const adminGpsStatus = document.querySelector('#adminGpsStatus');
  const latitudeInput = document.querySelector('input[name="latitude"]');
  const longitudeInput = document.querySelector('input[name="longitude"]');

  function showAdminGpsStatus(message, ok) {
    adminGpsStatus.hidden = false;
    adminGpsStatus.textContent = message;
    adminGpsStatus.className = ok ? 'gps-status gps-ok' : 'gps-status gps-denied';
  }

  if (!navigator.geolocation) {
    showAdminGpsStatus('Este navegador no permite obtener ubicaci\u00f3n GPS.', false);
    return;
  }

  showAdminGpsStatus('Obteniendo ubicaci\u00f3n actual...', true);
  navigator.geolocation.getCurrentPosition(position => {
    latitudeInput.value = position.coords.latitude.toFixed(7);
    longitudeInput.value = position.coords.longitude.toFixed(7);
    showAdminGpsStatus('Ubicaci\u00f3n capturada. Ahora presione Guardar dise\u00f1o.', true);
  }, () => {
    showAdminGpsStatus('No se pudo obtener la ubicaci\u00f3n. Active el GPS y acepte el permiso.', false);
  }, {
    enableHighAccuracy: true,
    timeout: window.APP_CONFIG?.gpsTimeout,
    maximumAge: window.APP_CONFIG?.gpsMaximumAge
  });
});

document.addEventListener('change', event => {
  if (!event.target.matches('select[name="shift"]')) return;

  const form = event.target.closest('form');
  const program = form ? form.querySelector('select[name="program"]') : null;
  const periodFrom = form ? form.querySelector('input[name="period_from"]') : null;
  const periodTo = form ? form.querySelector('input[name="period_to"]') : null;
  if (program && event.target.value === shiftBth) {
    program.value = programBth;
  } else if (program && event.target.value !== shiftBth) {
    program.value = programRegular;
  }

  if (periodFrom && periodTo) {
    periodFrom.readOnly = false;
    periodTo.readOnly = false;
  }
});

function syncWorkShiftSelection(form) {
  const roleSelect = form.querySelector('select[name="role"]');
  const shiftChecks = [...form.querySelectorAll('input[name="work_shift[]"]')];
  if (!roleSelect || shiftChecks.length === 0) return;

  const allowMultiple = ['Director', 'Secretaria', 'Portera'].includes(roleSelect.value);
  let checked = shiftChecks.filter(input => input.checked);
  if (!allowMultiple && checked.length > 1) {
    checked.slice(1).forEach(input => input.checked = false);
    checked = shiftChecks.filter(input => input.checked);
  }
  if (checked.length === 0 && shiftChecks[0]) {
    shiftChecks[0].checked = true;
  }
}

document.addEventListener('change', event => {
  const roleSelect = event.target.closest('select[name="role"]');
  if (roleSelect) {
    syncWorkShiftSelection(roleSelect.closest('form'));
    return;
  }

  const workShift = event.target.closest('input[name="work_shift[]"]');
  if (!workShift) return;

  const form = workShift.closest('form');
  const roleSelectInForm = form?.querySelector('select[name="role"]');
  if (['Director', 'Secretaria', 'Portera'].includes(roleSelectInForm?.value)) return;

  if (workShift.checked) {
    form.querySelectorAll('input[name="work_shift[]"]').forEach(input => {
      if (input !== workShift) input.checked = false;
    });
  }
  syncWorkShiftSelection(form);
});

initializeDynamicPage(false);

document.addEventListener('input', event => {
  const input = event.target.closest('[data-filter-target]');
  if (!input) return;

  const query = input.value.trim().toLowerCase();
  const selectors = input.dataset.filterTarget.split(',').map(item => item.trim());

  selectors.forEach(selector => {
    document.querySelectorAll(selector).forEach(container => {
      const rows = container.matches('table')
        ? container.querySelectorAll('tbody tr')
        : container.querySelectorAll('[data-filter-item]');

      rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        row.hidden = query !== '' && !text.includes(query);
      });
    });
  });
});
