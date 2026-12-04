(function () {
  const initialize = scope => {
    const node = scope?.[0] || scope || document;
    if (!node.querySelector?.('.papyron-viewer')) return;
    import(window.papyronElementor.viewerModule).then(module => module.initPapyronViewers(node));
  };
  window.addEventListener('elementor/frontend/init', () => {
    elementorFrontend.hooks.addAction('frontend/element_ready/papyron_pdf_book.default', initialize);
  });
})();
