document.addEventListener('DOMContentLoaded', () => {
  const i18n = window.papyronAdmin?.strings || {};
  let dirty = false;
  const trackedForms = [...document.querySelectorAll('#papyron-settings-form, #post')];
  const saveState = document.querySelector('[data-papyron-save-state]');
  const setDirty = value => {
    dirty = value;
    document.body.classList.toggle('papyron-has-unsaved', value);
    if (saveState) saveState.textContent = value ? (i18n.unsaved || 'Unsaved changes') : (i18n.saved || 'All changes are saved.');
  };
  trackedForms.forEach(form => {
    form.addEventListener('input', () => setDirty(true));
    form.addEventListener('change', () => setDirty(true));
    form.addEventListener('submit', () => setDirty(false));
  });
  window.addEventListener('beforeunload', event => {
    if (!dirty) return;
    event.preventDefault();
    event.returnValue = i18n.leaveWarning || '';
  });
  document.querySelector('[data-papyron-copy-diagnostics]')?.addEventListener('click', async event => {
    const report = document.querySelector('.papyron-diagnostics-report');
    const status = document.querySelector('.papyron-diagnostics-status');
    try {
      await navigator.clipboard.writeText(report?.value || '');
      if (status) status.textContent = i18n.reportCopied || 'Safe diagnostics copied.';
    } catch (error) {
      report?.focus(); report?.select();
      if (status) status.textContent = i18n.reportCopyFailed || 'Select and copy the report manually.';
    }
    event.currentTarget.focus();
  });
  document.querySelectorAll('.papyron-color-control input[type="color"]').forEach(color => {
    color.addEventListener('input', () => { color.nextElementSibling.textContent = color.value.toUpperCase(); });
  });
  document.querySelectorAll('[data-papyron-layout-select]').forEach(layout => {
    const scope = layout.closest('form') || document;
    const material = scope.querySelector('[data-papyron-material-control]');
    if (!material) return;
    const row = material.closest('[data-papyron-material-row]');
    const syncMaterial = () => {
      const effectiveLayout = layout.value || layout.dataset.papyronInheritLayout || 'grid';
      material.hidden = effectiveLayout !== 'shelf';
      if (row) row.hidden = effectiveLayout !== 'shelf';
    };
    layout.addEventListener('change', syncMaterial);
    syncMaterial();
  });
  const picker = document.querySelector('#papyron-pdf-picker');
  if (!picker) return;
  const idField = picker.querySelector('#papyron_pdf_id');
  const urlField = picker.querySelector('#papyron_pdf_url');
  const current = picker.querySelector('.papyron-current-file');
  const empty = picker.querySelector('.papyron-empty-file');
  const link = picker.querySelector('.papyron-current-link');
  const dropzone = picker.querySelector('.papyron-dropzone');
  const status = picker.querySelector('.papyron-upload-status');
  let frame;
  let pickerOpener = null;

  function updateFile(id, url, name) {
    idField.value = id || '';
    urlField.value = url || '';
    current.hidden = !url;
    empty.hidden = !!url;
    link.href = url || '#';
    link.textContent = name || (url ? decodeURIComponent(url.split('/').pop()) : '');
    status.textContent = url ? i18n.selected : i18n.removed;
    idField.dispatchEvent(new Event('change', {bubbles: true}));
    urlField.dispatchEvent(new Event('change', {bubbles: true}));
  }

  function openLibrary() {
    if (!window.wp?.media) { status.textContent = i18n.mediaUnavailable; return; }
    pickerOpener = document.activeElement;
    if (!frame) {
      frame = wp.media({title: i18n.selectPdf, library: {type: 'application/pdf'}, button: {text: i18n.usePdf}, multiple: false});
      frame.on('select', () => {
        const item = frame.state().get('selection').first()?.toJSON();
        if (!item || item.mime !== 'application/pdf') { status.textContent = i18n.selectPdfFile; return; }
        updateFile(item.id, item.url, item.filename || item.title);
      });
      frame.on('close', () => pickerOpener?.focus?.());
    }
    frame.open();
  }

  picker.querySelectorAll('.papyron-select-pdf').forEach(button => button.addEventListener('click', openLibrary));
  picker.querySelector('.papyron-remove-pdf').addEventListener('click', () => updateFile('', '', ''));
  dropzone.addEventListener('click', openLibrary);
  dropzone.addEventListener('keydown', event => {
    if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openLibrary(); }
  });
  for (const eventName of ['dragenter', 'dragover']) {
    dropzone.addEventListener(eventName, event => { event.preventDefault(); dropzone.classList.add('is-dragging'); });
  }
  for (const eventName of ['dragleave', 'drop']) {
    dropzone.addEventListener(eventName, event => { event.preventDefault(); dropzone.classList.remove('is-dragging'); });
  }
  dropzone.addEventListener('drop', async event => {
    const file = event.dataTransfer?.files?.[0];
    if (!file) return;
    if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) { status.textContent = i18n.dropPdfFile; return; }
    const body = new FormData();
    body.append('action', 'papyron_upload_pdf');
    body.append('nonce', window.papyronAdmin.nonce);
    body.append('post_id', picker.dataset.postId);
    body.append('file', file);
    status.textContent = i18n.uploading.replace('%s', file.name);
    try {
      const response = await fetch(window.papyronAdmin.ajax, {method: 'POST', credentials: 'same-origin', body});
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(typeof result.data === 'string' ? result.data : i18n.uploadFailed);
      updateFile(result.data.id, result.data.url, result.data.name || file.name);
    } catch (error) { status.textContent = error.message; }
  });
});
