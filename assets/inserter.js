document.addEventListener('DOMContentLoaded', () => {
  const config = window.papyronInserter;
  const dialog = document.getElementById('papyron-insert-dialog');
  if (!config || !dialog) return;
  const t = config.strings;

  const search = dialog.querySelector('#papyron-insert-search');
  const documents = dialog.querySelector('#papyron-insert-document');
  const category = dialog.querySelector('#papyron-insert-category');
  const perPage = dialog.querySelector('#papyron-insert-per-page');
  const categoryLayout = dialog.querySelector('#papyron-insert-layout');
  const categoryMaterial = dialog.querySelector('#papyron-insert-material');
  const categoryMaterialWrap = dialog.querySelector('[data-papyron-insert-material]');
  const startPage = dialog.querySelector('#papyron-insert-start-page');
  const newStartPage = dialog.querySelector('#papyron-insert-new-start-page');
  const title = dialog.querySelector('#papyron-insert-title-field');
  const fileLabel = dialog.querySelector('.papyron-insert-file');
  const fileInput = dialog.querySelector('#papyron-insert-file-input');
  const dropzone = dialog.querySelector('.papyron-insert-dropzone');
  const newFields = dialog.querySelector('.papyron-insert-new-fields');
  const existingSection = dialog.querySelector('.papyron-insert-existing');
  const newSection = dialog.querySelector('.papyron-insert-new');
  const categorySection = dialog.querySelector('.papyron-insert-category');
  const status = dialog.querySelector('.papyron-insert-status');
  const submit = dialog.querySelector('.papyron-insert-submit');
  let attachment = null, uploadFile = null, createdDocumentId = 0, active = 'existing';
  let frame, searchTimer, searchSequence = 0, insertionPoint = null, classicSelection = null;

  const message = text => { status.textContent = text; };
  const categoryEffectiveLayout = () => categoryLayout?.value || category?.selectedOptions?.[0]?.dataset.papyronLayout || 'grid';
  const syncCategoryMaterial = () => {
    if (categoryMaterialWrap) categoryMaterialWrap.hidden = categoryEffectiveLayout() !== 'shelf';
  };
  const setActive = next => {
    active = next;
    existingSection.classList.toggle('is-active', next === 'existing');
    newSection?.classList.toggle('is-active', next === 'new');
    categorySection.classList.toggle('is-active', next === 'category');
    if (next !== 'category') categorySection.open = false;
    submit.textContent = next === 'new' ? t.createAndInsert : t.insertShortcode;
    message('');
  };
  const resetNew = () => {
    attachment = null;
    uploadFile = null;
    createdDocumentId = 0;
    if (fileInput) fileInput.value = '';
    if (fileLabel) { fileLabel.textContent = ''; fileLabel.hidden = true; }
    if (newFields) newFields.hidden = true;
    if (title) title.value = '';
    if (newStartPage) newStartPage.value = '';
    const mediaCategory = dialog.querySelector('#papyron-insert-media-category');
    if (mediaCategory) mediaCategory.selectedIndex = 0;
  };

  async function loadDocuments() {
    const sequence = ++searchSequence;
    documents.replaceChildren(new Option(t.searching, ''));
    const body = new URLSearchParams({action: 'papyron_search_documents', nonce: config.nonce, search: search.value});
    try {
      const response = await fetch(config.ajax, {method: 'POST', credentials: 'same-origin', body});
      const result = await response.json();
      if (!response.ok || !result.success) throw new Error(t.searchFailed);
      if (sequence !== searchSequence) return;
      documents.replaceChildren();
      if (!result.data.length) { documents.add(new Option(t.noPdfs, '')); return; }
      result.data.forEach(item => documents.add(new Option(item.title, item.id)));
      documents.selectedIndex = 0;
    } catch (error) {
      if (sequence === searchSequence) { documents.replaceChildren(new Option(t.loadFailed, '')); message(error.message); }
    }
  }

  function rememberClassicSelection(editorId) {
    classicSelection = null;
    const editor = window.tinymce?.get(editorId);
    if (editor && !editor.isHidden()) {
      classicSelection = {editor, bookmark: editor.selection.getBookmark(2, true)};
      return;
    }
    const field = document.getElementById(editorId);
    if (field && typeof field.selectionStart === 'number') {
      classicSelection = {field, start: field.selectionStart, end: field.selectionEnd};
    }
  }

  function openDialog(editorId = 'content') {
    if (config.blockEditor) insertionPoint = window.wp?.data?.select('core/block-editor')?.getBlockInsertionPoint();
    else rememberClassicSelection(editorId);
    resetNew();
    search.value = '';
    startPage.value = '';
    perPage.value = '';
    category.selectedIndex = 0;
    categorySection.open = false;
    setActive('existing');
    dialog.showModal();
    loadDocuments();
    search.focus();
  }

  function insertShortcode(shortcode) {
    if (config.blockEditor) {
      const block = wp.blocks.createBlock('core/shortcode', {text: shortcode});
      const point = insertionPoint || wp.data.select('core/block-editor').getBlockInsertionPoint();
      wp.data.dispatch('core/block-editor').insertBlock(block, point?.index, point?.rootClientId, true);
      return;
    }
    if (classicSelection?.editor) {
      classicSelection.editor.focus();
      classicSelection.editor.selection.moveToBookmark(classicSelection.bookmark);
      classicSelection.editor.execCommand('mceInsertContent', false, shortcode);
      return;
    }
    if (classicSelection?.field) {
      const {field, start, end} = classicSelection;
      field.value = field.value.slice(0, start) + shortcode + field.value.slice(end);
      field.focus();
      field.setSelectionRange(start + shortcode.length, start + shortcode.length);
      field.dispatchEvent(new Event('input', {bubbles: true}));
      return;
    }
    if (window.wp?.media?.editor?.insert) wp.media.editor.insert(shortcode);
    else throw new Error(t.noEditor);
  }

  function chooseMedia() {
    if (!window.wp?.media) { message(t.mediaUnavailable); return; }
    if (!frame) {
      frame = wp.media({title: t.choosePdf, library: {type: 'application/pdf'}, button: {text: t.usePdf}, multiple: false});
      frame.on('close', () => { if (!dialog.open) dialog.showModal(); });
      frame.on('select', () => {
        const item = frame.state().get('selection').first()?.toJSON();
        if (!item || item.mime !== 'application/pdf') { message(t.selectPdfFile); return; }
        attachment = item;
        uploadFile = null;
        createdDocumentId = 0;
        fileLabel.textContent = item.filename || item.title;
        fileLabel.hidden = false;
        newFields.hidden = false;
        title.value = item.filename?.replace(/\.pdf$/i, '').replace(/[_-]+/g, ' ') || item.title || '';
        setActive('new');
      });
    }
    dialog.close();
    frame.open();
  }

  function chooseFile(file) {
    if (!file || !/\.pdf$/i.test(file.name)) { message(t.selectPdfFile); return; }
    uploadFile = file;
    attachment = null;
    createdDocumentId = 0;
    fileLabel.textContent = file.name;
    fileLabel.hidden = false;
    newFields.hidden = false;
    title.value = file.name.replace(/\.pdf$/i, '').replace(/[_-]+/g, ' ');
    setActive('new');
    title.focus();
  }

  async function createDocument() {
    const body = new FormData();
    body.append('action', 'papyron_create_document');
    body.append('nonce', config.nonce);
    body.append('attachment_id', attachment?.id || '0');
    body.append('title', title.value.trim());
    body.append('category_id', dialog.querySelector('#papyron-insert-media-category')?.value || '');
    if (uploadFile) body.append('pdf_file', uploadFile, uploadFile.name);
    const response = await fetch(config.ajax, {method: 'POST', credentials: 'same-origin', body});
    const result = await response.json();
    if (!response.ok || !result.success) throw new Error(typeof result.data === 'string' ? result.data : t.createFailed);
    return Number(result.data.id);
  }

  async function submitSelection() {
    let shortcode;
    try {
      submit.disabled = true;
      message('');
      if (active === 'category') {
        const id = Number(category.value);
        if (!id) throw new Error(t.chooseCategory);
        shortcode = `[papyron_pdf_category id="${id}"`;
        if (perPage.value !== '') {
          const count = Number(perPage.value);
          if (!Number.isInteger(count) || count < 1 || count > 100) throw new Error(t.pageCountRange);
          shortcode += ` per_page="${count}"`;
        }
        if (categoryLayout?.value) shortcode += ` layout="${categoryLayout.value}"`;
        if (categoryEffectiveLayout() === 'shelf' && categoryMaterial?.value) shortcode += ` material="${categoryMaterial.value}"`;
        shortcode += ']';
      } else {
        let page = null;
        const selectedPage = active === 'new' ? newStartPage.value : startPage.value;
        if (selectedPage !== '') {
          page = Number(selectedPage);
          if (!Number.isInteger(page) || page < 1) throw new Error(t.startPositive);
        }
        let id = Number(documents.value);
        if (active === 'new') {
          if (!attachment && !uploadFile) throw new Error(t.dropOrSelect);
          if (!title.value.trim()) throw new Error(t.enterTitle);
          if (!createdDocumentId) {
            message(uploadFile ? t.uploading : t.creating);
            createdDocumentId = await createDocument();
          }
          id = createdDocumentId;
        }
        if (!id) throw new Error(t.selectBook);
        shortcode = `[papyron_pdf id="${id}"`;
        if (page !== null) shortcode += ` startpage="${page}"`;
        shortcode += ']';
      }
      insertShortcode(shortcode);
      dialog.close();
    } catch (error) { message(error.message); }
    finally { submit.disabled = false; }
  }

  document.querySelectorAll('.papyron-insert-trigger').forEach(button => {
    button.addEventListener('click', () => openDialog(button.dataset.editor || 'content'));
  });
  search.addEventListener('focus', () => setActive('existing'));
  search.addEventListener('input', () => { setActive('existing'); clearTimeout(searchTimer); searchTimer = setTimeout(loadDocuments, 250); });
  documents.addEventListener('change', () => setActive('existing'));
  documents.addEventListener('click', () => setActive('existing'));
  newSection?.addEventListener('click', () => setActive('new'));
  categorySection.addEventListener('toggle', () => { if (categorySection.open) setActive('category'); else if (active === 'category') setActive('existing'); });
  category.addEventListener('change', () => { setActive('category'); syncCategoryMaterial(); });
  categoryLayout?.addEventListener('change', syncCategoryMaterial);
  syncCategoryMaterial();
  fileInput?.addEventListener('change', () => chooseFile(fileInput.files?.[0]));
  dropzone?.addEventListener('click', () => fileInput.click());
  dropzone?.addEventListener('keydown', event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); fileInput.click(); } });
  for (const name of ['dragenter', 'dragover']) dropzone?.addEventListener(name, event => { event.preventDefault(); dropzone.classList.add('is-dragging'); });
  for (const name of ['dragleave', 'drop']) dropzone?.addEventListener(name, event => { event.preventDefault(); dropzone.classList.remove('is-dragging'); });
  dropzone?.addEventListener('drop', event => chooseFile(event.dataTransfer?.files?.[0]));
  dialog.querySelector('.papyron-insert-choose')?.addEventListener('click', chooseMedia);
  dialog.querySelector('.papyron-insert-close').addEventListener('click', () => dialog.close());
  dialog.querySelector('.papyron-insert-cancel').addEventListener('click', () => dialog.close());
  submit.addEventListener('click', submitSelection);

  if (config.blockEditor && window.wp?.plugins?.registerPlugin) {
    const Panel = wp.editor?.PluginDocumentSettingPanel || wp.editPost?.PluginDocumentSettingPanel;
    if (Panel) {
      const element = wp.element.createElement;
      wp.plugins.registerPlugin('papyron-pdf-inserter', {
        icon: 'book-alt',
        render: () => element(Panel, {name: 'papyron-pdf-inserter', title: 'Papyron PDF'},
          element('p', null, t.panelHelp),
          element(wp.components.Button, {variant: 'primary', onClick: () => openDialog()}, t.addPdf)),
      });
    }
  }
});
