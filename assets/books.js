document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.papyron-copy').forEach(button => {
    const label = button.textContent;
    let timer;
    button.addEventListener('click', async () => {
      const code = button.previousElementSibling;
      try {
        await navigator.clipboard.writeText(code.textContent);
        button.textContent = button.dataset.done;
      } catch {
        const range = document.createRange();
        range.selectNodeContents(code);
        window.getSelection().removeAllRanges();
        window.getSelection().addRange(range);
        button.textContent = document.execCommand('copy') ? button.dataset.done : button.dataset.manual;
      }
      clearTimeout(timer);
      timer = setTimeout(() => { button.textContent = label; }, 2500);
    });
  });
  const panel = document.querySelector('.papyron-preview');
  if (!panel) return;
  const routes = document.querySelector('.papyron-routes select');
  routes?.addEventListener('change', () => {
    if (!routes.value) return;
    const field = routes.nextElementSibling;
    field.value = [...new Set([...field.value.split('\n'), routes.value].filter(Boolean))].join('\n');
    routes.value = '';
    field.dispatchEvent(new Event('input', { bubbles: true }));
  });

  const defaults = JSON.parse(panel.dataset.defaults);
  const field = key => document.getElementById('papyron_' + key);
  const value = (key, fallback) => field(key + '_override')?.checked ? field(key).value : fallback;
  function preview() {
    const file = field('pdf_url').value;
    panel.querySelector('iframe')?.remove();
    panel.querySelector('p').hidden = false;
    if (!/^https?:\/\//i.test(file)) return;
    const root = panel.querySelector('template').content.firstElementChild.cloneNode(true);
    const layout = root.querySelector('.papyron-layout');
    const config = JSON.parse(root.dataset.papyron);
    config.url = file;
    config.resumeLastPage = false;
    config.pdfLinks = Boolean(Number(value('pdf_links', 1)));
    config.startPage = Math.max(1, Number(value('start_page', config.startPage)));
    config.fitMode = value('fit_mode', config.fitMode);
    config.shareUrl = panel.dataset.share;
    root.dataset.papyron = JSON.stringify(config);
    root.querySelectorAll('a:not([download]):not(.papyron-open-direct)').forEach(link => link.remove());
    root.querySelectorAll('a').forEach(link => { link.href = file; });
    for (const [key, enabled] of Object.entries(defaults)) {
      if (Number(value('buttons_' + key, enabled)) && (key !== 'share' || config.shareUrl)) continue;
      const selector = key === 'zoom' ? '[data-action^="zoom-"]' :
        key === 'download' ? 'a' : '[data-action="' + key + '"]';
      root.querySelectorAll(selector).forEach(item => item.remove());
    }
    const height = Math.min(1200, Math.max(300, Number(value('height', parseInt(layout.style.height, 10)))));
    // The public viewport cap would otherwise shrink the iframe on every resize.
    layout.style.maxHeight = 'none';
    layout.style.height = height + 'px';
    const frame = document.createElement('iframe');
    frame.title = panel.querySelector('h2').textContent;
    frame.allowFullscreen = true;
    frame.style.height = (height + 56) + 'px';
    const css = document.createElement('link');
    css.rel = 'stylesheet';
    css.href = panel.dataset.assets + 'viewer.css?ver=' + panel.dataset.build;
    const script = document.createElement('script');
    script.type = 'module';
    script.src = panel.dataset.assets + 'viewer.js?ver=' + panel.dataset.build;
    frame.srcdoc = '<!doctype html><meta charset="utf-8">' + css.outerHTML +
      '<body style="margin:0">' + root.outerHTML + script.outerHTML;
    panel.querySelector('p').hidden = true;
    frame.addEventListener('load', () => {
      const viewer = frame.contentDocument?.querySelector('.papyron-viewer');
      if (!viewer) return;
      const resize = new ResizeObserver(() => {
        frame.style.height = Math.ceil(viewer.getBoundingClientRect().height) + 'px';
      });
      resize.observe(viewer);
      frame.contentWindow.addEventListener('pagehide', () => resize.disconnect(), { once: true });
    });
    panel.append(frame);
  }
  let timer;
  function refresh(event) {
    if (!event.target.name?.startsWith('papyron_document[')) return;
    clearTimeout(timer);
    timer = setTimeout(preview, 280);
  }
  panel.closest('form').addEventListener('input', refresh);
  panel.closest('form').addEventListener('change', refresh);
  preview();
});
