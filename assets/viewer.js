import * as pdfjs from './pdf.min.js';

let activeViewer = null;
let directStyles = null;

function ensureViewerStyles(root) {
  const layout = root.querySelector('.papyron-layout');
  const book = root.querySelector('.papyron-book');
  if (getComputedStyle(root).getPropertyValue('--papyron-css-build').trim() === '26' &&
      getComputedStyle(layout).display === 'flex' && getComputedStyle(book).display === 'flex') return Promise.resolve();
  if (!directStyles) {
    directStyles = new Promise(resolve => {
      const stylesheet = document.createElement('link');
      const url = new URL('./viewer.css', import.meta.url);
      url.search = new URL(import.meta.url).search;
      stylesheet.rel = 'stylesheet';
      stylesheet.href = url.href;
      stylesheet.onload = resolve;
      stylesheet.onerror = resolve;
      document.head.append(stylesheet);
    });
  }
  return directStyles;
}

export function initPapyronViewers(scope = document) {
for (const root of scope.querySelectorAll('.papyron-viewer')) {
  if (root.dataset.papyronReady === 'true') continue;
  root.dataset.papyronReady = 'true';
  const config = JSON.parse(root.dataset.papyron);
  const strings = config.strings || {};
  const stage = root.querySelector('.papyron-stage');
  const book = root.querySelector('.papyron-book');
  const sheets = [...book.querySelectorAll('.papyron-sheet')];
  const loading = root.querySelector('.papyron-loading');
  const loadingMessage = root.querySelector('.papyron-loading-message');
  const retryButton = root.querySelector('.papyron-retry');
  const errorActions = root.querySelector('.papyron-error-actions');
  const thumbnails = root.querySelector('.papyron-thumbnails');
  const counter = root.querySelector('.papyron-counter');
  const buttons = Object.fromEntries([...root.querySelectorAll('[data-action]')].map(button => [button.dataset.action, button]));
  const edgeButtons = Object.fromEntries([...root.querySelectorAll('[data-edge-action]')].map(button => [button.dataset.edgeAction, button]));
  const deepLink = new URL(location.href);
  const linkedId = Number(deepLink.searchParams.get('papyron_book'));
  const linkedPage = Number(deepLink.searchParams.get('papyron_page'));
  const hasExplicitPage = linkedId === Number(config.documentId) && Number.isSafeInteger(linkedPage) && linkedPage > 0;
  const readingPositionKey = 'papyron:last-page:' + Number(config.documentId);
  let pdf, page = hasExplicitPage ? linkedPage : (config.startPage || 1), zoom = 1, rendering = false, queued = false, hasRendered = false;
  let loadTask = null, lastFailure = null;
  let gesture = null, suppressClickUntil = 0, gestureFrame = 0;
  const nativeTouch = 'ontouchstart' in window;
  let navigationBusy = false, navigationTarget = null, pendingNavigation = null, motionGeneration = 0;
  let motionState = 'idle', activeMotion = null;
  const renderCache = new Map();
  const lifecycle = new AbortController();
  let resizeObserver = null;
  root.tabIndex = 0;
  root.setAttribute('role', 'region');
  root.setAttribute('aria-keyshortcuts', 'ArrowLeft ArrowRight');
  book.dataset.rtl = String(Boolean(config.rtl));
  stage.dataset.rtl = String(Boolean(config.rtl));
  pdfjs.GlobalWorkerOptions.workerSrc = config.worker;

  function setMotionState(state) {
    motionState = state;
    root.dataset.motionState = state;
  }
  setMotionState('idle');

  const single = () => stage.clientWidth < 640;
  const spread = number => number <= 1 ? 1 : 2 + 2 * Math.floor((number - 2) / 2);
  const pagesInView = number => single() || number === 1 ? [number] : [number, number + 1].filter(value => value <= pdf.numPages);
  const nextFrom = number => single() ? number + 1 : number === 1 ? 2 : number + 2;
  const prevFrom = number => single() ? number - 1 : number === 2 ? 1 : number - 2;
  const next = () => nextFrom(page);
  const prev = () => prevFrom(page);

  function showStatus(message, failed = false) {
    loading.hidden = false;
    loading.setAttribute('role', failed ? 'alert' : 'status');
    loadingMessage.textContent = message;
    retryButton.hidden = !failed;
    if (errorActions) errorActions.hidden = !failed;
  }

  function loadFailureMessage(error) {
    const status = Number(error?.status || 0);
    if (status === 404 || error?.name === 'MissingPDFException') return strings.missingPdf;
    if (status === 401 || status === 403) return strings.accessDenied;
    if (error?.name === 'InvalidPDFException') return strings.invalidPdf;
    if (error?.name === 'PasswordException') return strings.passwordPdf;
    if (!navigator.onLine || error?.name === 'NetworkError') return strings.networkPdf;
    if (error?.name === 'UnexpectedResponseException' || error instanceof TypeError) return strings.sourceError;
    return strings.loadError;
  }

  function rememberedPage() {
    if (!config.resumeLastPage || hasExplicitPage) return 0;
    try {
      const value = Number(localStorage.getItem(readingPositionKey));
      return Number.isSafeInteger(value) && value > 0 ? value : 0;
    } catch (error) {
      return 0;
    }
  }

  function rememberPage(number) {
    if (!config.resumeLastPage || !Number.isSafeInteger(number) || number < 1) return;
    try { localStorage.setItem(readingPositionKey, String(number)); } catch (error) {}
  }

  async function resolvePage(dest) {
    try {
      const target = typeof dest === 'string' ? await pdf.getDestination(dest) : dest;
      if (!Array.isArray(target) || !['XYZ', 'Fit', 'FitB', 'FitH', 'FitBH', 'FitV', 'FitBV', 'FitR'].includes(target[1]?.name)) return null;
      const ref = target[0];
      const index = Number.isInteger(ref) ? ref : await pdf.getPageIndex(ref);
      return Number.isInteger(index) && index >= 0 && index < pdf.numPages ? index + 1 : null;
    } catch { return null; }
  }

  function jump(number) {
    if (!Number.isInteger(number) || number < 1 || number > pdf.numPages) return;
    navigate(number, number < page ? 'prev' : 'next');
    root.focus({preventScroll: true});
  }

  async function appendLinks(pdfPage, scale, sheet, canvas) {
    const viewport = pdfPage.getViewport({scale});
    const links = document.createElement('div');
    links.className = 'papyron-links';
    links.style.width = viewport.width + 'px';
    links.style.height = viewport.height + 'px';
    const annotations = await pdfPage.getAnnotations({intent: 'display'});
    for (const item of annotations) {
      if (lifecycle.signal.aborted || sheet.querySelector('canvas') !== canvas) return;
      if (item.subtype !== 'Link' || item.action || item.actions || item.attachment || item.setOCGState || !Array.isArray(item.rect)) continue;
      const [x, y] = viewport.convertToViewportPoint(item.rect[0], item.rect[1]);
      const [u, v] = viewport.convertToViewportPoint(item.rect[2], item.rect[3]);
      const left = Math.max(0, Math.min(x, u)), top = Math.max(0, Math.min(y, v));
      const width = Math.min(viewport.width, Math.max(x, u)) - left;
      const height = Math.min(viewport.height, Math.max(y, v)) - top;
      if (!(width > 0 && height > 0)) continue;
      let control;
      if (item.url) {
        let url;
        try { url = new URL(item.url); } catch { continue; }
        if (!['https:', 'http:'].includes(url.protocol) || url.username || url.password) continue;
        control = document.createElement('a');
        control.href = url.href;
        control.rel = 'noopener noreferrer';
        control.target = '_blank';
        control.draggable = false;
        control.setAttribute('aria-label', url.href + ' · ' + strings.newWindow);
      } else {
        const number = await resolvePage(item.dest);
        if (!number) continue;
        control = document.createElement('button');
        control.type = 'button';
        control.setAttribute('aria-label', strings.page + ' ' + number);
        control.addEventListener('click', () => jump(number));
      }
      Object.assign(control.style, {left: left + 'px', top: top + 'px', width: width + 'px', height: height + 'px'});
      let start, dragged;
      control.addEventListener('pointerdown', event => {
        control.setPointerCapture?.(event.pointerId);
        start = [event.clientX, event.clientY];
        dragged = false;
      });
      control.addEventListener('pointermove', event => {
        if (start && Math.hypot(event.clientX - start[0], event.clientY - start[1]) > 6) dragged = true;
      });
      control.addEventListener('click', event => {
        if (event.detail && (dragged || performance.now() < suppressClickUntil)) {
          event.preventDefault();
          event.stopImmediatePropagation();
        }
      }, true);
      links.append(control);
    }
    if (links.childElementCount && !lifecycle.signal.aborted && sheet.querySelector('canvas') === canvas) sheet.append(links);
  }

  const contents = document.createElement('button');
  contents.type = 'button';
  contents.disabled = true;
  contents.dataset.action = 'contents';
  contents.setAttribute('aria-label', strings.contents);
  contents.setAttribute('aria-expanded', 'false');
  contents.textContent = '☰';
  buttons.next.after(contents);
  const panel = document.createElement('div');
  panel.className = 'papyron-contents';
  panel.hidden = true;
  const entry = document.createElement('input');
  entry.type = 'number';
  entry.min = '1';
  entry.required = true;
  entry.setAttribute('aria-label', strings.page);
  const go = document.createElement('button');
  go.type = 'button';
  go.textContent = strings.go;
  const outline = document.createElement('ul');
  panel.append(entry, go, outline);
  root.querySelector('.papyron-toolbar').before(panel);
  function closeContents() {
    panel.hidden = true;
    contents.setAttribute('aria-expanded', 'false');
    contents.focus({preventScroll: true});
  }
  function submitPage() {
    if (!entry.reportValidity()) return;
    closeContents();
    navigate(entry.valueAsNumber, entry.valueAsNumber < page ? 'prev' : 'next');
  }
  go.addEventListener('click', submitPage);
  entry.addEventListener('keydown', event => {
    if (event.key === 'Enter') { event.preventDefault(); submitPage(); }
  });
  let outlineRequested = false;
  function addSections(items, list, depth = 0) {
    if (!Array.isArray(items) || depth > 24) return;
    for (const item of items) {
      const li = document.createElement('li');
      const label = document.createElement('span');
      label.textContent = item?.title || strings.contents;
      li.append(label);
      list.append(li);
      if (item?.dest) resolvePage(item.dest).then(number => {
        if (!number || lifecycle.signal.aborted) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label.textContent;
        button.addEventListener('click', () => {
          closeContents();
          navigate(number, number < page ? 'prev' : 'next');
        });
        label.replaceWith(button);
      });
      if (item?.items?.length) {
        const children = document.createElement('ul');
        li.append(children);
        addSections(item.items, children, depth + 1);
      }
    }
  }
  contents.addEventListener('click', () => {
    if (!panel.hidden) return closeContents();
    panel.hidden = false;
    contents.setAttribute('aria-expanded', 'true');
    entry.max = String(pdf.numPages);
    entry.value = String(page);
    entry.focus();
    entry.select();
    if (outlineRequested) return;
    outlineRequested = true;
    pdf.getOutline().then(items => {
      if (!lifecycle.signal.aborted) addSections(items, outline);
    }).catch(() => { /* Keep page entry available without a readable outline. */ });
  });

  root.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !panel.hidden) {
      event.preventDefault();
      closeContents();
    }
  }, {signal: lifecycle.signal});

  async function appendTextLayer(pdfPage, number, scale, sheet, canvas) {
    const viewport = pdfPage.getViewport({scale});
    const layer = document.createElement('div');
    layer.className = 'papyron-text-layer';
    layer.setAttribute('aria-hidden', 'true');
    layer.style.setProperty('--total-scale-factor', String(scale));
    const textLayer = new pdfjs.TextLayer({
      textContentSource: pdfPage.streamTextContent({includeMarkedContent: true, disableNormalization: true}),
      container: layer,
      viewport
    });
    layer.style.width = viewport.width + 'px';
    layer.style.height = viewport.height + 'px';
    await textLayer.render();
    if (lifecycle.signal.aborted || sheet.querySelector('canvas') !== canvas) return;
    if (!textLayer.textContentItemsStr.some(value => value.trim())) {
      const note = document.createElement('span');
      note.className = 'papyron-no-text';
      note.textContent = strings.noText;
      sheet.append(note);
      return;
    }
    const readable = document.createElement('div');
    readable.className = 'papyron-page-readable';
    readable.setAttribute('role', 'group');
    readable.setAttribute('aria-label', (strings.page || 'Page') + ' ' + number);
    readable.textContent = textLayer.textContentItemsStr.join(' ');
    sheet.append(layer, readable);
  }

  function cachedCanvas(pdfPage, number, scale, ratio) {
    const key = number + ':' + scale.toFixed(4) + ':' + ratio;
    if (renderCache.has(key)) return renderCache.get(key);
    const promise = (async () => {
      const viewport = pdfPage.getViewport({scale});
      const canvas = document.createElement('canvas');
      ratio = Math.min(ratio, 4096 / Math.max(viewport.width, viewport.height),
        Math.sqrt(4000000 / (viewport.width * viewport.height)));
      canvas.width = Math.max(1, Math.floor(viewport.width * ratio));
      canvas.height = Math.max(1, Math.floor(viewport.height * ratio));
      canvas.style.width = viewport.width + 'px';
      canvas.style.height = viewport.height + 'px';
      await pdfPage.render({canvasContext: canvas.getContext('2d'), viewport, transform: ratio === 1 ? null : [ratio, 0, 0, ratio, 0, 0]}).promise;
      return canvas;
    })().catch(error => {
      renderCache.delete(key);
      throw error;
    });
    renderCache.set(key, promise);
    if (renderCache.size > 6) renderCache.delete(renderCache.keys().next().value);
    return promise;
  }

  async function prepareSpread(pageNumber, zoomLevel) {
    const isSingle = single();
    const numbers = pagesInView(pageNumber);
    const pdfPages = await Promise.all(numbers.map(number => pdf.getPage(number)));
    const sizes = pdfPages.map(item => item.getViewport({scale: 1}));
    const maxWidth = Math.max(...sizes.map(item => item.width));
    const maxHeight = Math.max(...sizes.map(item => item.height));
    const edgeGutter = parseFloat(getComputedStyle(stage).getPropertyValue('--papyron-edge-gutter')) || 0;
    const availableWidth = Math.max(1, stage.clientWidth - 24 - edgeGutter * 2);
    const availableHeight = Math.max(1, stage.clientHeight - 24);
    const widthFit = availableWidth / (maxWidth * (isSingle ? 1 : 2));
    const fit = config.fitMode === 'width' && !isSingle ? widthFit : Math.min(widthFit, availableHeight / maxHeight);
    const scale = Math.min(fit, 2) * zoomLevel;
    const ratio = Math.min(devicePixelRatio || 1, 2);
    const canvases = await Promise.all(pdfPages.map((item, index) => cachedCanvas(item, numbers[index], scale, ratio)));
    const slots = isSingle ? [1] : numbers.length === 1 ? [config.rtl ? 0 : 1] : config.rtl ? [1, 0] : [0, 1];
    return {numbers, canvases, pdfPages, scale, slots, isSingle, width: maxWidth * scale, height: maxHeight * scale};
  }

  function copyCanvas(source) {
    const canvas = document.createElement('canvas');
    canvas.width = source.width;
    canvas.height = source.height;
    canvas.getContext('2d').drawImage(source, 0, 0);
    return canvas;
  }

  function sliceCanvas(source, start, end) {
    const from = Math.max(0, Math.floor(source.width * start));
    const to = Math.min(source.width, Math.ceil(source.width * end));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, to - from);
    canvas.height = source.height;
    canvas.getContext('2d').drawImage(source, from, 0, canvas.width, source.height, 0, 0, canvas.width, source.height);
    return canvas;
  }

  function curlOverlay(front, back, index, width, height) {
    const count = 24;
    const overlay = document.createElement('div');
    overlay.className = 'papyron-curl-sheet papyron-curl-from-' + (index === 0 ? 'left' : 'right');
    overlay.style.width = width + 'px';
    overlay.style.height = height + 'px';
    const strips = [];
    for (let stripIndex = 0; stripIndex < count; stripIndex++) {
      const strip = document.createElement('div');
      strip.className = 'papyron-curl-strip';
      strip.style.left = stripIndex / count * width + 'px';
      strip.style.width = width / count + 1.6 + 'px';
      const frontFace = document.createElement('div');
      frontFace.className = 'papyron-curl-face papyron-curl-front';
      frontFace.append(sliceCanvas(front, stripIndex / count, (stripIndex + 1) / count));
      const backFace = document.createElement('div');
      backFace.className = 'papyron-curl-face papyron-curl-back';
      if (back) backFace.append(sliceCanvas(back, (count - stripIndex - 1) / count, (count - stripIndex) / count));
      strip.append(frontFace, backFace);
      overlay.append(strip);
      strips.push(strip);
    }
    return {overlay, strips};
  }

  function paintCurl(strips, index, width, progress) {
    const count = strips.length;
    const stripWidth = width / count;
    const startSide = index === 0 ? -1 : 1;
    const anchor = startSide === 1 ? 0 : width;
    const base = Math.PI * progress;
    const bend = Math.sin(Math.PI * progress) * 1.08;
    let projected = 0;
    let depth = 0;
    for (let outward = 0; outward < count; outward++) {
      const stripIndex = startSide === 1 ? outward : count - outward - 1;
      const position = (outward + .5) / count;
      const profile = Math.sin((position * 2 - 1) * Math.PI / 2);
      const magnitude = Math.max(0, Math.min(Math.PI, base + bend * profile));
      const stepX = startSide * Math.cos(magnitude) * stripWidth;
      const stepZ = Math.max(0, Math.sin(magnitude)) * stripWidth * .08;
      const centerX = anchor + projected + stepX / 2;
      const centerZ = depth + stepZ / 2;
      const nativeCenter = (stripIndex + .5) * stripWidth;
      const angle = -startSide * magnitude * 180 / Math.PI;
      const strip = strips[stripIndex];
      strip.style.transform = 'translate3d(' + (centerX - nativeCenter) + 'px,0,' + centerZ + 'px) rotateY(' + angle + 'deg)';
      strip.style.setProperty('--papyron-strip-shade', String(.03 + Math.sin(magnitude) * .24));
      projected += stepX;
      depth += stepZ;
    }
  }

  function capture(direction, progress = 0) {
    let index = single() ? 1 : direction === 'next' ? (config.rtl ? 0 : 1) : (config.rtl ? 1 : 0);
    if (sheets[index].classList.contains('is-empty')) index = 1 - index;
    if (sheets[index].classList.contains('is-empty')) return null;
    const front = sheets[index].querySelector('canvas');
    const stationary = sheets[1 - index].classList.contains('is-empty') ? null : sheets[1 - index].querySelector('canvas');
    if (!front) return null;
    return {
      direction,
      front: copyCanvas(front),
      stationary: stationary ? copyCanvas(stationary) : null,
      index,
      isSingle: single(),
      progress: Math.max(0, Math.min(.72, progress))
    };
  }

  function cleanupMotion() {
    activeMotion?.finish?.(false);
    activeMotion = null;
    book.querySelectorAll('.papyron-curl-sheet,.papyron-turn-sheet,.papyron-stationary-sheet,.papyron-single-turn').forEach(element => element.remove());
    delete book.dataset.motionSpine;
    setMotionState('idle');
  }

  function cleanupGesture() {
    if (gestureFrame) cancelAnimationFrame(gestureFrame);
    gestureFrame = 0;
    const activeGesture = gesture;
    gesture = null;
    if (activeGesture && !activeGesture.touch && activeGesture.sheet.hasPointerCapture?.(activeGesture.id)) {
      activeGesture.sheet.releasePointerCapture(activeGesture.id);
    }
    root.classList.remove('is-page-turn-dragging');
    sheets.forEach(sheet => {
      sheet.classList.remove('is-dragging', 'is-cancelling');
      sheet.style.removeProperty('--papyron-drag-transform');
    });
    if (motionState === 'dragging') setMotionState('idle');
  }

  function animate(snapshot, prepared) {
    if (!snapshot || matchMedia('(prefers-reduced-motion: reduce)').matches) return Promise.resolve(true);
    cleanupMotion();
    setMotionState('settling');
    const other = 1 - snapshot.index;
    const backPosition = prepared.slots.indexOf(other);
    const back = backPosition >= 0 ? prepared.canvases[backPosition] : null;
    const underlayPosition = prepared.slots.indexOf(snapshot.index);
    const underlayCanvas = underlayPosition >= 0 ? copyCanvas(prepared.canvases[underlayPosition]) : null;
    const duration = snapshot.isSingle ? Math.max(140, Math.round(280 * (1 - snapshot.progress))) : Math.max(220, Math.round(620 * (1 - snapshot.progress)));
    const motionHasSpine = !snapshot.isSingle && (Boolean(snapshot.stationary) || prepared.numbers.length > 1);
    if (motionHasSpine) book.dataset.motionSpine = 'true';
    else delete book.dataset.motionSpine;
    const originalClosed = book.dataset.closed;
    const originalWidth = book.style.width;
    if (!snapshot.isSingle && originalClosed === 'true' && prepared.numbers.length > 1) {
      book.dataset.closed = 'false';
      book.style.width = prepared.width * 2 + 'px';
    }
    let underlay = null;
    if (underlayCanvas) {
      underlay = document.createElement('div');
      const side = snapshot.isSingle || snapshot.index === 0 ? 'left' : 'right';
      underlay.className = 'papyron-stationary-sheet papyron-side-' + side;
      underlay.style.width = prepared.width + 'px';
      underlay.append(underlayCanvas);
      book.append(underlay);
    }
    let overlay;
    let strips = null;
    if (snapshot.isSingle) {
      overlay = document.createElement('div');
      overlay.style.setProperty('--papyron-turn-duration', duration + 'ms');
      overlay.style.setProperty('--papyron-turn-start', (snapshot.dragOffset || 0) + '%');
      const visualDirection = config.rtl ? (snapshot.direction === 'next' ? 'prev' : 'next') : snapshot.direction;
      overlay.className = 'papyron-single-turn papyron-single-turn-' + visualDirection;
      overlay.style.width = prepared.width + 'px';
      overlay.append(snapshot.front);
    } else {
      const curl = curlOverlay(snapshot.front, back, snapshot.index, prepared.width, prepared.height);
      overlay = curl.overlay;
      strips = curl.strips;
      paintCurl(strips, snapshot.index, prepared.width, snapshot.progress);
    }
    book.append(overlay);
    snapshot.dragSheet?.classList.remove('is-dragging');
    snapshot.dragSheet?.style.removeProperty('--papyron-drag-transform');
    return new Promise(resolve => {
      let settled = false;
      let animationFrame = 0;
      const finish = completed => {
        if (settled) return;
        settled = true;
        if (animationFrame) cancelAnimationFrame(animationFrame);
        clearTimeout(fallback);
        overlay.remove();
        underlay?.remove();
        if (activeMotion?.overlay === overlay) activeMotion = null;
        if (!completed) {
          delete book.dataset.motionSpine;
          book.dataset.closed = originalClosed;
          book.style.width = originalWidth;
        }
        resolve(completed);
      };
      const fallback = setTimeout(() => finish(true), duration + 180);
      if (snapshot.isSingle) {
        overlay.addEventListener('animationend', () => finish(true), {once: true});
      } else {
        const started = performance.now();
        const advance = now => {
          const elapsed = Math.min(1, (now - started) / duration);
          const eased = elapsed < .5 ? 4 * elapsed * elapsed * elapsed : 1 - Math.pow(-2 * elapsed + 2, 3) / 2;
          const progress = snapshot.progress + (1 - snapshot.progress) * eased;
          paintCurl(strips, snapshot.index, prepared.width, progress);
          if (elapsed < 1) animationFrame = requestAnimationFrame(advance);
          else finish(true);
        };
        animationFrame = requestAnimationFrame(advance);
      }
      activeMotion = {overlay, finish};
    });
  }

  function updateControls(numbers, isSingle) {
    counter.textContent = numbers.length === 2 ? numbers[0] + '–' + numbers[1] + ' / ' + pdf.numPages : numbers[0] + ' / ' + pdf.numPages;
    for (const button of thumbnails.querySelectorAll('button')) {
      if (numbers.includes(Number(button.dataset.page))) button.setAttribute('aria-current', 'page');
      else button.removeAttribute('aria-current');
    }
    const atStart = page <= 1;
    const atEnd = next() > pdf.numPages;
    const focusedControl = document.activeElement;
    for (const button of [buttons.prev, edgeButtons.prev]) if (button) button.disabled = atStart;
    for (const button of [buttons.next, edgeButtons.next]) if (button) button.disabled = atEnd;
    if (focusedControl instanceof HTMLButtonElement && focusedControl.disabled) {
      const fallback = focusedControl === edgeButtons.next ? edgeButtons.prev : focusedControl === edgeButtons.prev ? edgeButtons.next : focusedControl === buttons.next ? buttons.prev : buttons.next;
      fallback?.focus({preventScroll: true});
    }
    if (isSingle) {
      sheets[0].dataset.clickable = 'false';
      sheets[1].dataset.clickable = String(!atEnd);
    } else if (numbers.length === 1) {
      const visibleIndex = sheets[0].classList.contains('is-empty') ? 1 : 0;
      sheets[0].dataset.clickable = 'false';
      sheets[1].dataset.clickable = 'false';
      sheets[visibleIndex].dataset.clickable = String(page <= 1 ? !atEnd : !atStart);
    } else {
      sheets[config.rtl ? 0 : 1].dataset.clickable = String(!atEnd);
      sheets[config.rtl ? 1 : 0].dataset.clickable = String(!atStart);
    }
  }

  function applyPrepared(prepared, snapshot = null) {
    const {numbers, canvases, pdfPages, scale, slots, isSingle, width, height} = prepared;
    snapshot?.dragSheet?.classList.remove('is-dragging');
    snapshot?.dragSheet?.style.removeProperty('--papyron-drag-transform');
    book.style.height = height + 'px';
    book.dataset.single = String(isSingle);
    book.dataset.spread = String(!isSingle && numbers.length > 1);
    sheets.forEach(sheet => {
      sheet.style.width = width + 'px';
      sheet.style.height = height + 'px';
      sheet.replaceChildren();
      sheet.classList.add('is-empty');
      sheet.classList.remove('is-dragging', 'is-cancelling');
      sheet.style.removeProperty('--papyron-drag-transform');
    });
    canvases.forEach((canvas, index) => {
      const sheet = sheets[slots[index]];
      sheet.replaceChildren(canvas);
      sheet.classList.remove('is-empty');
      if (config.pdfLinks !== false) appendLinks(pdfPages[index], scale, sheet, canvas).catch(() => {});
      appendTextLayer(pdfPages[index], numbers[index], scale, sheet, canvas).catch(error => console.warn('Papyron PDF text layer error', error));
    });
    const closed = !isSingle && numbers.length === 1 && numbers[0] === 1;
    book.dataset.closed = String(closed);
    book.style.width = width * (isSingle || closed ? 1 : 2) + 'px';
    updateControls(numbers, isSingle);
    rememberPage(numbers[0]);
    contents.disabled = false;
    hasRendered = true;
    loading.hidden = true;
    lastFailure = null;
  }

  function prefetchAdjacent(pageNumber = page, zoomLevel = zoom) {
    if (document.hidden || !pdf) return;
    const previous = prevFrom(pageNumber);
    const following = nextFrom(pageNumber);
    if (previous >= 1 && previous !== pageNumber) prepareSpread(single() ? previous : spread(previous), zoomLevel).catch(() => {});
    if (following <= pdf.numPages && following !== pageNumber) prepareSpread(single() ? following : spread(following), zoomLevel).catch(() => {});
  }

  async function render() {
    if (!pdf) return;
    // A zoom or fullscreen resize can interrupt a turn before it commits.
    // Render the last requested destination in the new layout.
    const destination = pendingNavigation?.number ?? navigationTarget ?? page;
    page = single() ? destination : spread(destination);
    queued = true;
    if (rendering) return;
    rendering = true;
    const generation = ++motionGeneration;
    navigationBusy = false;
    navigationTarget = null;
    pendingNavigation = null;
    cleanupGesture();
    cleanupMotion();
    while (queued) {
      queued = false;
      const pageNumber = page;
      const zoomLevel = zoom;
      if (!hasRendered) {
        loading.hidden = false;
        showStatus(strings.loadingPage || 'Loading page…');
      }
      try {
        const prepared = await prepareSpread(pageNumber, zoomLevel);
        if (generation !== motionGeneration) break;
        if (queued) continue;
        applyPrepared(prepared);
        prefetchAdjacent(pageNumber, zoomLevel);
      } catch (error) {
        if (!queued && generation === motionGeneration) {
          lastFailure = 'render';
          showStatus(strings.renderError || 'Could not display this PDF page. Please try again.', true);
          console.error('Papyron PDF rendering error', error);
        }
      }
    }
    rendering = false;
  }

  async function performNavigation(number, direction, snapshot) {
    const generation = ++motionGeneration;
    const zoomLevel = zoom;
    setMotionState('rendering');
    navigationTarget = number;
    try {
      const prepared = await prepareSpread(number, zoomLevel);
      if (generation !== motionGeneration) return;
      const completed = await animate(snapshot, prepared);
      if (generation !== motionGeneration) return;
      if (!completed) {
        navigationBusy = false;
        navigationTarget = null;
        pendingNavigation = null;
        setMotionState('idle');
        return;
      }
      page = number;
      applyPrepared(prepared, snapshot);
      delete book.dataset.motionSpine;
      setMotionState('idle');
      navigationBusy = false;
      navigationTarget = null;
      prefetchAdjacent(page, zoomLevel);
      const pending = pendingNavigation;
      pendingNavigation = null;
      if (pending) navigate(pending.number, pending.direction);
    } catch (error) {
      if (generation !== motionGeneration) return;
      snapshot?.dragSheet?.classList.remove('is-dragging');
      snapshot?.dragSheet?.style.removeProperty('--papyron-drag-transform');
      navigationBusy = false;
      navigationTarget = null;
      pendingNavigation = null;
      setMotionState('idle');
      lastFailure = 'render';
      showStatus(strings.renderError || 'Could not display this PDF page. Please try again.', true);
      console.error('Papyron PDF rendering error', error);
    }
  }

  async function renderThumbnail(button) {
    if (button.dataset.rendered) return;
    button.dataset.rendered = '1';
    try {
      const item = await pdf.getPage(Number(button.dataset.page));
      const viewport = item.getViewport({scale: 90 / item.getViewport({scale: 1}).width});
      const canvas = button.querySelector('canvas');
      canvas.width = Math.ceil(viewport.width);
      canvas.height = Math.ceil(viewport.height);
      await item.render({canvasContext: canvas.getContext('2d'), viewport}).promise;
    } catch (error) { button.dataset.rendered = ''; console.error('Papyron thumbnail error', error); }
  }

  function navigate(number, direction, options = {}) {
    if (!pdf || number < 1 || number > pdf.numPages) return;
    number = single() ? number : spread(number);
    if (navigationBusy) {
      if (number === navigationTarget) pendingNavigation = null;
      else pendingNavigation = {number, direction};
      return;
    }
    if (number === page) return;
    navigationBusy = true;
    const snapshot = options.snapshot || capture(direction, options.progress || 0);
    if (options.dragSheet && snapshot) {
      snapshot.dragSheet = options.dragSheet;
      snapshot.dragOffset = options.dragOffset;
    }
    performNavigation(number, direction, snapshot);
  }

  function requestStep(direction, options = {}) {
    const base = pendingNavigation?.number ?? navigationTarget ?? page;
    const number = direction === 'next' ? nextFrom(base) : prevFrom(base);
    navigate(number, direction, options);
  }

  function openThumbnails() {
    const open = thumbnails.hidden;
    thumbnails.hidden = !open;
    buttons.thumbnails.setAttribute('aria-expanded', String(open));
    if (!open || thumbnails.childElementCount) return;
    const observer = 'IntersectionObserver' in window ? new IntersectionObserver(entries => {
      for (const entry of entries) if (entry.isIntersecting) { observer.unobserve(entry.target); renderThumbnail(entry.target); }
    }, {root: thumbnails, rootMargin: '100px'}) : null;
    lifecycle.signal.addEventListener('abort', () => observer?.disconnect());
    for (let number = 1; number <= pdf.numPages; number++) {
      const button = document.createElement('button');
      button.type = 'button';
      button.dataset.page = number;
      button.setAttribute('aria-label', (strings.page || 'Page') + ' ' + number);
      if (pagesInView(page).includes(number)) button.setAttribute('aria-current', 'page');
      button.append(document.createElement('canvas'), document.createTextNode(String(number)));
      button.addEventListener('click', () => navigate(number, number < page ? 'prev' : 'next'));
      thumbnails.append(button);
      if (observer) observer.observe(button);
      else button.querySelector('canvas').hidden = true;
    }
  }

  const searchPanel = root.querySelector('.papyron-search-panel');
  const searchInput = searchPanel.querySelector('input');
  const searchStatus = searchPanel.querySelector('.papyron-search-status');
  const searchResults = searchPanel.querySelector('.papyron-search-results');
  const shareStatus = root.querySelector('.papyron-share-status');
  let searchGeneration = 0;
  buttons.search?.addEventListener('click', () => {
    const open = searchPanel.hidden;
    searchPanel.hidden = !open;
    buttons.search.setAttribute('aria-expanded', String(open));
    if (open) searchInput.focus();
    else searchGeneration++;
  });
  async function searchPdf() {
    const query = searchInput.value.trim();
    const generation = ++searchGeneration;
    searchResults.replaceChildren();
    if (!query || !pdf) { searchStatus.textContent = ''; return; }
    searchStatus.textContent = strings.searching || 'Searching PDF pages…';
    const needle = query.toLocaleLowerCase();
    let matches = 0;
    try {
      for (let number = 1; number <= pdf.numPages; number++) {
        if (generation !== searchGeneration) return;
        const item = await pdf.getPage(number);
        const content = await item.getTextContent();
        if (generation !== searchGeneration) return;
        const full = content.items.map(piece => piece.str || '').join(' ').replace(/\s+/g, ' ');
        const index = full.toLocaleLowerCase().indexOf(needle);
        if (index !== -1) {
          matches++;
          const result = document.createElement('button');
          result.type = 'button';
          result.className = 'papyron-search-result';
          result.textContent = (strings.page || 'Page') + ' ' + number + ': ' + full.slice(Math.max(0, index - 35), index + query.length + 65);
          result.addEventListener('click', () => { navigate(number, number < page ? 'prev' : 'next'); searchPanel.hidden = true; buttons.search?.setAttribute('aria-expanded', 'false'); root.focus(); });
          searchResults.append(result);
        }
        if (number % 8 === 0) await new Promise(resolve => setTimeout(resolve, 0));
      }
      if (generation === searchGeneration) searchStatus.textContent = matches ? String(matches) + ' ' + (strings.matches || 'matching pages') : (strings.noMatches || 'No matches found.');
    } catch (error) {
      if (generation === searchGeneration) searchStatus.textContent = strings.searchUnavailable || 'Search is unavailable for this PDF.';
    }
  }
  buttons['search-submit'].addEventListener('click', searchPdf);
  searchInput.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); searchPdf(); } });
  buttons.share?.addEventListener('click', async () => {
    const url = new URL(config.shareUrl || location.href);
    url.searchParams.delete('papyron_pdf');
    url.searchParams.set('papyron_book', String(config.documentId));
    url.searchParams.set('papyron_page', String(page));
    try {
      await navigator.clipboard.writeText(url.href);
      shareStatus.textContent = strings.linkCopied || 'Page link copied';
    } catch (error) {
      shareStatus.textContent = strings.copyFailed || 'Could not copy the link.';
    }
  });

  buttons.prev.addEventListener('click', () => requestStep('prev'));
  buttons.next.addEventListener('click', () => requestStep('next'));
  edgeButtons.prev?.addEventListener('click', () => requestStep('prev'));
  edgeButtons.next?.addEventListener('click', () => requestStep('next'));
  sheets.forEach((sheet, index) => {
    const matchesGesture = (id, touch) => gesture?.sheet === sheet && gesture.id === id && gesture.touch === touch;
    const beginGesture = (id, x, y, touch) => {
      if (!pdf || gesture || navigationBusy || motionState !== 'idle' || sheet.classList.contains('is-empty')) return;
      activeViewer = root;
      gesture = {
        id,
        touch,
        startX: x,
        startY: y,
        lastX: x,
        lastTime: performance.now(),
        velocityX: 0,
        dx: 0,
        dy: 0,
        progress: 0,
        dragOffset: 0,
        sheet,
        moved: false
      };
    };
    const moveGesture = (id, x, y, touch, event) => {
      if (!matchesGesture(id, touch)) return;
      const dx = x - gesture.startX;
      const dy = y - gesture.startY;
      if (!gesture.moved && touch && (!event.cancelable || (Math.abs(dy) > 8 && Math.abs(dy) >= Math.abs(dx)))) {
        cleanupGesture();
        return;
      }
      if (!gesture.moved && !touch && window.getSelection()?.toString() && sheet.contains(window.getSelection().anchorNode)) {
        cleanupGesture();
        return;
      }
      if (!gesture.moved && Math.abs(dx) > 8 && Math.abs(dx) > Math.abs(dy) * 1.2) {
        gesture.moved = true;
        root.focus({preventScroll: true});
        window.getSelection()?.removeAllRanges();
        if (!touch && !sheet.hasPointerCapture(id)) sheet.setPointerCapture(id);
        root.classList.add('is-page-turn-dragging');
        setMotionState('dragging');
      }
      if (!gesture.moved) return;
      event.preventDefault();
      const now = performance.now();
      const elapsed = Math.max(1, now - gesture.lastTime);
      gesture.velocityX = (x - gesture.lastX) / elapsed;
      gesture.lastX = x;
      gesture.lastTime = now;
      gesture.dx = dx;
      gesture.dy = dy;
      if (gestureFrame) return;
      gestureFrame = requestAnimationFrame(() => {
        gestureFrame = 0;
        if (!gesture || gesture.sheet !== sheet) return;
        const width = Math.max(1, sheet.clientWidth);
        gesture.progress = Math.min(.58, Math.abs(gesture.dx) / width * .82);
        const isSingle = single();
        gesture.dragOffset = isSingle ? Math.max(-35, Math.min(35, gesture.dx / width * 100)) : 0;
        const angle = Math.max(-72, Math.min(72, gesture.dx / width * 105));
        sheet.classList.add('is-dragging');
        sheet.style.setProperty('--papyron-drag-transform', isSingle ? 'translateX(' + gesture.dragOffset + '%)' : 'rotateY(' + angle + 'deg)');
      });
    };
    const release = (id, touch, cancelled = false) => {
      if (!matchesGesture(id, touch)) return;
      if (gestureFrame) cancelAnimationFrame(gestureFrame);
      gestureFrame = 0;
      const {dx, dy, moved, velocityX, progress, dragOffset} = gesture;
      gesture = null;
      root.classList.remove('is-page-turn-dragging');
      if (!moved) return;
      suppressClickUntil = performance.now() + 500;
      const forward = config.rtl ? dx > 0 : dx < 0;
      const direction = forward ? 'next' : 'prev';
      const destination = forward ? next() : prev();
      const onlyVisibleSheet = !single() && sheets[1 - index].classList.contains('is-empty');
      const expectedIndex = single() || onlyVisibleSheet ? index : direction === 'next' ? (config.rtl ? 0 : 1) : (config.rtl ? 1 : 0);
      const enoughDistance = Math.abs(dx) >= Math.max(50, sheet.clientWidth * .18);
      const enoughVelocity = Math.abs(velocityX) >= .45;
      const canNavigate = index === expectedIndex && destination >= 1 && destination <= pdf.numPages;
      if (!cancelled && Math.abs(dx) > Math.abs(dy) * 1.2 && (enoughDistance || enoughVelocity) && canNavigate) {
        navigate(destination, direction, {progress, dragOffset, dragSheet: sheet});
        return;
      }
      sheet.classList.add('is-cancelling');
      sheet.style.removeProperty('--papyron-drag-transform');
      const clean = () => {
        sheet.classList.remove('is-dragging', 'is-cancelling');
        sheet.style.removeProperty('--papyron-drag-transform');
        setMotionState('idle');
      };
      sheet.addEventListener('transitionend', clean, {once: true});
      setTimeout(clean, 280);
    };
    const usePointer = event => !nativeTouch || event.pointerType !== 'touch';
    sheet.addEventListener('pointerdown', event => {
      if (event.target.closest('.papyron-links')) return;
      if (event.button === 0 && usePointer(event)) beginGesture(event.pointerId, event.clientX, event.clientY, false);
    });
    sheet.addEventListener('pointermove', event => {
      if (usePointer(event)) moveGesture(event.pointerId, event.clientX, event.clientY, false, event);
    });
    sheet.addEventListener('pointerup', event => {
      if (usePointer(event)) release(event.pointerId, false);
    });
    sheet.addEventListener('pointercancel', event => {
      if (usePointer(event)) release(event.pointerId, false, true);
    });
    sheet.addEventListener('lostpointercapture', event => {
      if (event.target === sheet && usePointer(event)) release(event.pointerId, false, true);
    });

    if (nativeTouch) {
      // Safari can cancel Pointer Events before deciding whether a touch is a horizontal drag.
      // Keep tracking the native touch and suppress scrolling only after it becomes a page turn.
      sheet.addEventListener('touchstart', event => {
        if (event.target.closest('.papyron-links')) return;
        if (event.touches.length !== 1) {
          if (gesture?.touch) cleanupGesture();
          return;
        }
        const touch = event.changedTouches[0];
        if (touch) beginGesture(touch.identifier, touch.clientX, touch.clientY, true);
      }, {passive: true});
      sheet.addEventListener('touchmove', event => {
        if (event.touches.length !== 1) {
          if (gesture?.touch) cleanupGesture();
          return;
        }
        const touch = event.touches[0];
        moveGesture(touch.identifier, touch.clientX, touch.clientY, true, event);
      }, {passive: false});
      sheet.addEventListener('touchend', event => {
        for (const touch of Array.from(event.changedTouches)) release(touch.identifier, true);
      }, {passive: true});
      sheet.addEventListener('touchcancel', event => {
        for (const touch of Array.from(event.changedTouches)) release(touch.identifier, true, true);
      }, {passive: true});
    }
    sheet.addEventListener('dragstart', event => event.preventDefault());
    sheet.addEventListener('selectstart', event => { if (root.classList.contains('is-page-turn-dragging')) event.preventDefault(); });
    sheet.addEventListener('click', event => {
      if (event.target.closest('.papyron-links')) return;
      if (performance.now() < suppressClickUntil || event.target.closest('.papyron-text-layer span') || window.getSelection()?.toString()) return;
      const onlyVisibleSheet = !single() && sheets[1 - index].classList.contains('is-empty');
      const forward = single() || (onlyVisibleSheet ? page <= 1 : index === (config.rtl ? 0 : 1));
      requestStep(forward ? 'next' : 'prev');
    });
  });
  buttons.thumbnails?.addEventListener('click', () => { if (pdf) openThumbnails(); });
  buttons['zoom-in']?.addEventListener('click', () => { zoom = Math.min(zoom + .25, 3); renderCache.clear(); render(); });
  buttons['zoom-out']?.addEventListener('click', () => { zoom = Math.max(zoom - .25, .5); renderCache.clear(); render(); });
  let fullscreenPlaceholder = null;
  const updateFullscreenButton = () => {
    if (!buttons.fullscreen) return;
    const active = document.fullscreenElement === root || root.classList.contains('papyron-fullscreen');
    buttons.fullscreen.setAttribute('aria-label', active ? strings.exitFullscreen : strings.fullscreen);
    buttons.fullscreen.setAttribute('aria-pressed', String(active));
    buttons.fullscreen.dataset.fullscreenActive = String(active);
  };
  const exitFallbackFullscreen = () => {
    if (!fullscreenPlaceholder) return;
    root.classList.remove('papyron-fullscreen');
    fullscreenPlaceholder.replaceWith(root);
    fullscreenPlaceholder = null;
    document.documentElement.classList.remove('papyron-fullscreen-open');
    document.body.classList.remove('papyron-fullscreen-open');
    updateFullscreenButton();
    buttons.fullscreen?.focus({preventScroll: true});
  };
  const enterFallbackFullscreen = () => {
    fullscreenPlaceholder = document.createComment('Papyron fullscreen position');
    root.before(fullscreenPlaceholder);
    document.body.append(root);
    root.classList.add('papyron-fullscreen');
    document.documentElement.classList.add('papyron-fullscreen-open');
    document.body.classList.add('papyron-fullscreen-open');
    updateFullscreenButton();
    root.focus({preventScroll: true});
  };
  buttons.fullscreen?.addEventListener('click', async () => {
    if (fullscreenPlaceholder) { exitFallbackFullscreen(); return; }
    if (document.fullscreenElement === root) { await document.exitFullscreen(); return; }
    if (typeof root.requestFullscreen === 'function') {
      try {
        await root.requestFullscreen();
        if (document.fullscreenElement === root) return;
      } catch (error) {
        // iOS Safari does not support element fullscreen; use the in-page view.
      }
    }
    enterFallbackFullscreen();
  });
  document.addEventListener('fullscreenchange', updateFullscreenButton, {signal: lifecycle.signal});
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape' || event.defaultPrevented || !root.contains(event.target)) return;
    if (!searchPanel.hidden) {
      searchPanel.hidden = true;
      searchGeneration++;
      buttons.search?.setAttribute('aria-expanded', 'false');
      buttons.search?.focus({preventScroll: true});
      event.preventDefault();
      return;
    }
    if (!thumbnails.hidden) {
      thumbnails.hidden = true;
      buttons.thumbnails?.setAttribute('aria-expanded', 'false');
      buttons.thumbnails?.focus({preventScroll: true});
      event.preventDefault();
      return;
    }
    if (gesture) cleanupGesture();
    if (fullscreenPlaceholder) exitFallbackFullscreen();
  }, {signal: lifecycle.signal});
  window.addEventListener('blur', cleanupGesture, {signal: lifecycle.signal});
  updateFullscreenButton();
  buttons.print?.addEventListener('click', async () => {
    if (!pdf) return;
    const printingDocument = pdf;
    buttons.print.disabled = true;
    try {
      const bytes = await printingDocument.getData();
      if (lifecycle.signal.aborted || printingDocument !== pdf) return;

      // Print the PDF.js document instead of navigating a frame to its source URL.
      const url = URL.createObjectURL(new Blob([bytes], {type: 'application/pdf'}));
      const frame = document.createElement('iframe');
      frame.style.display = 'none';
      frame.addEventListener('load', () => frame.contentWindow?.print(), {once: true});
      frame.src = url;
      document.body.append(frame);
      setTimeout(() => {
        frame.remove();
        URL.revokeObjectURL(url);
      }, 60000);
    } catch (error) {
      console.error('Papyron PDF print preparation failed', error);
    } finally {
      buttons.print.disabled = false;
    }
  }, {signal: lifecycle.signal});
  root.addEventListener('pointerenter', () => { activeViewer = root; });
  root.addEventListener('pointerleave', () => { if (!root.contains(document.activeElement) && activeViewer === root) activeViewer = null; });
  root.addEventListener('focusin', () => { activeViewer = root; });
  root.addEventListener('focusout', () => { if (!root.matches(':hover') && activeViewer === root) activeViewer = null; });
  document.addEventListener('keydown', event => {
    if (activeViewer !== root || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    if (event.target instanceof Element && event.target.closest('input,textarea,select,[contenteditable="true"]')) return;
    event.preventDefault();
    const forward = event.key === (config.rtl ? 'ArrowLeft' : 'ArrowRight');
    requestStep(forward ? 'next' : 'prev');
  }, {signal: lifecycle.signal});
  let stageWidth = stage.clientWidth, stageHeight = stage.clientHeight;
  resizeObserver = new ResizeObserver(() => {
    const width = stage.clientWidth, height = stage.clientHeight;
    if (width === stageWidth && height === stageHeight) return;
    stageWidth = width; stageHeight = height;
    if (pdf) { renderCache.clear(); render(); }
  });
  resizeObserver.observe(stage);
  async function loadDocument() {
    showStatus(strings.loadingPdf || 'Loading PDF…');
    lastFailure = null;
    if (loadTask) await loadTask.destroy().catch(() => {});
    try {
      await ensureViewerStyles(root);
      if (lifecycle.signal.aborted) return;
      loadTask = pdfjs.getDocument({url: config.url});
      pdf = await loadTask.promise;
      page = rememberedPage() || page;
      page = Math.min(Math.max(page, 1), pdf.numPages);
      if (!single()) page = spread(page);
      render();
    } catch (error) {
      if (lifecycle.signal.aborted) return;
      lastFailure = 'load';
      showStatus(loadFailureMessage(error) || strings.loadError || 'Could not load this PDF.', true);
      console.error('Papyron PDF loading error', error);
    }
  }
  retryButton.addEventListener('click', () => {
    if (lastFailure === 'render' && pdf) render();
    else loadDocument();
  });
  root.papyronDestroy = () => {
    if (root.dataset.papyronReady !== 'true') return;
    lifecycle.abort();
    searchGeneration++;
    motionGeneration++;
    cleanupMotion();
    contents.remove();
    panel.remove();
    thumbnails.replaceChildren();
    sheets.forEach(sheet => sheet.replaceChildren());
    resizeObserver?.disconnect();
    if (gesture) cleanupGesture();
    if (activeViewer === root) activeViewer = null;
    loadTask?.destroy().catch(() => {});
    renderCache.clear();
    delete root.dataset.papyronReady;
    delete root.papyronDestroy;
  };
  // Start visible readers without waiting for the first observer callback.
  const bounds = root.getBoundingClientRect();
  const visible = bounds.width > 0 && bounds.height > 0 && bounds.top < innerHeight &&
    bounds.bottom > 0 && bounds.left < innerWidth && bounds.right > 0;
  if (visible || hasExplicitPage || !('IntersectionObserver' in window)) loadDocument();
  else {
    let started = false;
    const activate = document.createElement('button');
    activate.type = 'button';
    activate.textContent = strings.load;
    loadingMessage.textContent = '';
    loading.append(activate);
    function start() {
      if (started || lifecycle.signal.aborted) return;
      started = true;
      observer.disconnect();
      if (document.activeElement === activate) root.focus({preventScroll: true});
      activate.remove();
      loadDocument();
    }
    const observer = new IntersectionObserver(entries => {
      if (entries.some(entry => entry.isIntersecting)) start();
    }, {rootMargin: '240px'});
    activate.addEventListener('click', start);
    root.addEventListener('focusin', start, {once: true, signal: lifecycle.signal});
    lifecycle.signal.addEventListener('abort', () => { observer.disconnect(); activate.remove(); });
    observer.observe(root);
  }
}
}

initPapyronViewers();

if (!window.papyronViewerRemovalObserver && document.body) {
  window.papyronViewerRemovalObserver = new MutationObserver(records => {
    const removed = new Set();
    for (const record of records) for (const node of record.removedNodes) {
      if (!(node instanceof Element)) continue;
      if (node.matches('.papyron-viewer')) removed.add(node);
      node.querySelectorAll('.papyron-viewer').forEach(root => removed.add(root));
    }
    if (removed.size) queueMicrotask(() => removed.forEach(root => { if (!root.isConnected) root.papyronDestroy?.(); }));
  });
  window.papyronViewerRemovalObserver.observe(document.body, {childList: true, subtree: true});
}
