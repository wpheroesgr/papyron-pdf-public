(function (wp) {
  const el = wp.element.createElement;
  const config = window.papyronBlocks;
  const s = config.strings;
  const useSelect = wp.data.useSelect;
  const SelectControl = wp.components.SelectControl;
  const PanelBody = wp.components.PanelBody;
  const Placeholder = wp.components.Placeholder;
  const Spinner = wp.components.Spinner;
  const InspectorControls = wp.blockEditor.InspectorControls;
  const titleText = value => {
    const field = document.createElement('textarea');
    field.innerHTML = String(value || '').replace(/<[^>]*>/g, '');
    return field.value;
  };

  function picker(kind, props) {
    const isBook = kind === 'book';
    const [search, setSearch] = wp.element.useState('');
    const records = useSelect(select => select('core').getEntityRecords(
      isBook ? 'postType' : 'taxonomy', isBook ? 'papyron_pdf' : 'papyron_pdf_category',
      isBook ? {per_page: 100, status: 'publish', _embed: true, search} : {per_page: 100, hide_empty: false, search}
    ), [kind, search]);
    const selectedRecord = useSelect(select => props.attributes.id ? select('core').getEntityRecord(
      isBook ? 'postType' : 'taxonomy', isBook ? 'papyron_pdf' : 'papyron_pdf_category', props.attributes.id
    ) : null, [kind, props.attributes.id]);
    const selected = records?.find(item => item.id === props.attributes.id) || selectedRecord;
    const visible = records || [];
    const choices = [{value: 0, label: isBook ? s.chooseBook : s.chooseCategory}].concat((selected && !visible.some(item => item.id === selected.id) ? [selected] : []).concat(visible).map(item => ({
      value: item.id,
      label: isBook ? titleText(item.title?.rendered || '#' + item.id) : item.name
    })));
    const searchField = el(wp.components.TextControl, {label: isBook ? s.searchBooks : s.searchCategories, type: 'search', value: search, onChange: setSearch});
    const field = el(SelectControl, {
      label: isBook ? s.chooseBook : s.chooseCategory,
      value: props.attributes.id,
      options: choices,
      onChange: value => props.setAttributes({id: Number(value)})
    });
    const number = el(wp.components.TextControl, {
      label: isBook ? s.startingPage : s.perPage,
      help: isBook ? s.default : s.libraryDefault,
      type: 'number', min: isBook ? 0 : 0, max: isBook ? undefined : 100,
      value: isBook ? props.attributes.startPage || '' : props.attributes.perPage || '',
      onChange: value => props.setAttributes(isBook ? {startPage: Math.max(0, parseInt(value, 10) || 0)} : {perPage: Math.min(100, Math.max(0, parseInt(value, 10) || 0))})
    });
    const layout = !isBook ? el(SelectControl, {
      label: s.presentation,
      value: props.attributes.layout || '',
      options: [{value: '', label: s.inherit}, {value: 'grid', label: s.grid}, {value: 'shelf', label: s.shelf}],
      onChange: value => props.setAttributes({layout: value})
    }) : null;
    const inheritedLayout = selected?.papyron_presentation?.layout || config.globalLayout || 'grid';
    const effectiveLayout = props.attributes.layout || inheritedLayout;
    const material = !isBook && effectiveLayout === 'shelf' ? el(SelectControl, {
      label: s.material,
      value: props.attributes.material || '',
      options: [{value: '', label: s.inherit}, {value: 'wood', label: s.wood}, {value: 'glass', label: s.glass}, {value: 'metal', label: s.metal}],
      onChange: value => props.setAttributes({material: value})
    }) : null;
    const cover = isBook && selected?._embedded?.['wp:featuredmedia']?.[0]?.source_url;
    const preview = selected ? el('div', {className: 'papyron-block-preview'},
      cover ? el('img', {src: cover, alt: ''}) : null,
      el('strong', {}, isBook ? titleText(selected.title?.rendered) : selected.name),
      !isBook ? el('span', {}, String(selected.count || 0) + ' PDFs') : null
    ) : el('p', {}, records ? s.empty : el(Spinner));
    return el('div', {className: 'papyron-block-editor'},
      el(InspectorControls, {}, el(PanelBody, {title: isBook ? s.book : s.category, initialOpen: true}, field, number, layout, material)),
      el(Placeholder, {label: isBook ? s.book : s.category, icon: 'book'}, searchField, field, preview, number, layout, material)
    );
  }

  wp.blocks.registerBlockType('papyron/pdf', {
    title: s.book, icon: 'book', category: 'embed',
    attributes: {id: {type: 'integer', default: 0}, startPage: {type: 'integer', default: 0}},
    edit: props => picker('book', props), save: () => null
  });
  wp.blocks.registerBlockType('papyron/category', {
    title: s.category, icon: 'screenoptions', category: 'embed',
    attributes: {id: {type: 'integer', default: 0}, perPage: {type: 'integer', default: 0}, layout: {type: 'string', default: ''}, material: {type: 'string', default: ''}},
    edit: props => picker('category', props), save: () => null
  });
})(window.wp);
