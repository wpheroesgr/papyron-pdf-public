const cfg = window.papyronMigration;
const t = cfg.strings;
function format(message, ...values) {
  let next = 0;
  return message.replace(/%(?:(\d+)\$)?[ds]/g, (_, position) => String(values[position ? Number(position) - 1 : next++]));
}
const progressPanel = document.querySelector('#papyron-progress-panel');
const progress = document.querySelector('#papyron-progress');
const progressTrack = document.querySelector('.papyron-progress-track');
const progressFill = document.querySelector('#papyron-progress-fill');
const progressPercent = document.querySelector('#papyron-progress-percent');
const importButton = document.querySelector('#papyron-import');
const rewriteButton = document.querySelector('#papyron-rewrite');
const rollbackButton = document.querySelector('#papyron-rollback');
const thumbnailsButton = document.querySelector('#papyron-thumbnails');
const actionButtons = [importButton, rewriteButton, rollbackButton, thumbnailsButton];
const initiallyDisabled = new Map(actionButtons.map(button => [button, button.disabled]));
let busy = false;

function setBusy(value) {
  busy = value;
  actionButtons.forEach(button => { button.disabled = value || initiallyDisabled.get(button); });
}

function report(message, state = 'running', percent = null) {
  progressPanel.hidden = false;
  progressPanel.dataset.state = state;
  progress.textContent = message;
  progressTrack.hidden = percent === null;
  progressPercent.textContent = percent === null ? '' : `${Math.round(percent)}%`;
  progressFill.style.width = percent === null ? '0%' : `${Math.max(0, Math.min(100, percent))}%`;
}

async function call(action, data = {}) {
  const body = new URLSearchParams({action, nonce: cfg.nonce, ...data});
  const response = await fetch(cfg.ajax, {method: 'POST', credentials: 'same-origin', body});
  const result = await response.json();
  if (!response.ok || !result.success) throw new Error(typeof result.data === 'string' ? result.data : t.requestFailed);
  return result.data;
}

importButton.addEventListener('click', async () => {
  if (busy) return;
  setBusy(true);
  let offset = 0, created = 0, skipped = 0, redirects = 0, conflicts = 0;
  const auto = document.querySelector('#papyron-auto-primary');
  const enabled = auto?.checked ? '1' : '0';
  if (auto) auto.disabled = true;
  report(t.startingImport, 'running', 0);
  try {
    while (offset < cfg.total) {
      const result = await call('papyron_import_batch', {offset, papyron_auto: enabled});
      offset = result.next;
      created += result.created;
      redirects += result.redirects;
      conflicts += result.conflicts?.length ?? 0;
      skipped += result.skipped;
      if (result.errors.length) throw new Error(format(t.importIdsFailed, result.errors.join(', ')));
      report(format(t.importProgress, offset, result.total, created, skipped), 'running', offset / result.total * 100);
    }
    const summary = format(t.importDone, created, skipped) + ' ' + format(t.redirectsSaved, redirects);
    report(conflicts ? summary + ' ' + format(t.mappingConflicts, conflicts) : summary, conflicts ? 'error' : 'success', 100);
  } catch (error) { report(error.message, 'error'); }
  finally { if (auto) auto.disabled = !auto.defaultChecked; setBusy(false); }
});

rewriteButton.addEventListener('click', async () => {
  if (busy || !confirm(t.confirmRewrite)) return;
  setBusy(true);
  report(t.replacing);
  try {
    const result = await call('papyron_rewrite_shortcodes');
    report(format(t.rewriteDone, result.changed), 'success');
  } catch (error) { report(error.message, 'error'); }
  finally { setBusy(false); }
});

rollbackButton.addEventListener('click', async () => {
  if (busy || !confirm(t.confirmRollback)) return;
  setBusy(true);
  report(t.restoring);
  try {
    const result = await call('papyron_rollback_shortcodes');
    report(format(t.rollbackDone, result.restored, result.conflicts), 'success');
  } catch (error) { report(error.message, 'error'); }
  finally { setBusy(false); }
});

thumbnailsButton.addEventListener('click', async () => {
  if (busy) return;
  setBusy(true);
  let offset = 0, generated = 0, skipped = 0, failed = [];
  report(t.checkingCovers, 'running', 0);
  try {
    while (offset < cfg.documents) {
      const result = await call('papyron_generate_thumbnails', {offset});
      offset = result.next;
      generated += result.generated;
      skipped += result.skipped;
      failed.push(...result.failed);
      report(format(t.coverProgress, offset, result.total, generated, skipped, failed.length), 'running', offset / result.total * 100);
    }
    const detail = failed.length ? format(t.coverFailures, failed.join(', ')) : t.refreshCovers;
    report(format(t.coverDone, generated, skipped, detail), failed.length ? 'error' : 'success', 100);
  } catch (error) { report(error.message, 'error'); }
  finally { setBusy(false); }
});

document.querySelectorAll('.papyron-report [data-report]').forEach(button => {
  button.addEventListener('click', () => {
    const report = JSON.parse(button.dataset.report);
    const file = new Blob([JSON.stringify(report, null, 2)], {type: 'application/json'});
    const link = document.createElement('a');
    link.href = URL.createObjectURL(file);
    link.download = 'papyron-' + report.provider + '.json';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
  });
});
