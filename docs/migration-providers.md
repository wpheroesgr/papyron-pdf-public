# External migration provider matrix

The migration reader is intentionally format-specific. These mappings were checked against the official WordPress.org distributions listed below on 2026-10-30. A reference is imported only when it resolves to an HTTP(S) PDF URL or a local attachment whose MIME type is `application/pdf`.

| Provider | Verified distribution | Supported source formats | Deliberately not transferred |
| --- | --- | --- | --- |
| PDF.js Viewer | 3.2.0 (`ca649a6fe0de099411a0f09e134b16d13101766ef8b69d5dbb22b87ee775bfec`) | `[pdfjs-viewer url="…"]`, `[pdfjs-viewer attachment_id="…"]` | Viewer height and toolbar presentation |
| Wonder PDF Embed | 3.1 (`2d43d4d33e7cd0e8af3c2d3925dc0d336607354e692e2f51477878182f8b7e59`) | `[wonderplugin_pdf src="…"]`, legacy alias `[wonder_pdf src="…"]` | Width, height, style and source viewer appearance |
| EmbedPress | 4.7.1 (`ebfbe60981f9577cbfe5f8a675641ffa0ed11d5949f07febab6993ffe7a6ca1d`) | `[embedpress_pdf]URL[/embedpress_pdf]`, `embedpress/embedpress-pdf` block (`href`) | PDF galleries, Elementor metadata, generic document/embed blocks, lightbox/viewer styling, annotations, watermark, analytics and protected content |
| PDF Poster | 2.6.2 (`15fe142d23b259c7163344ae4c9cc2cebcec3c45ec3ffcdc4bb9cb62d2c4c2eb`) | `[pdf_embed url="…"]`, `[pdf id="…"]`, `pdfp/pdfposter` block (`file`/`fileId`), `meta-box/document-embedder` selector block, published `pdfposter` records with block content or `_fpdf` source metadata | Image-page sources, private records, protected or watermarked PDFs, viewer/lightbox styling, annotations and analytics |

Existing Papyron readers for PDF Embedder, FlowPaper and DearFlip remain available. DearFlip and PDF Poster stored records must be published. A source featured image is copied only for a compatible stored PDF Poster record; the original record and source file remain untouched.

Migration scans normal WordPress post content in bounded keyset batches, deduplicates compatible references by their normalized PDF URL, and creates at most 20 drafts per import request. Review source access rules before publishing a draft. References found only in draft, private or password-protected posts are reported for manual review. Replacement is a separate action and requires a published, unlocked destination. The original post content is stored for conflict-aware rollback, and protected, private, malformed and unresolved references remain unchanged.

Official project pages:

- <https://wordpress.org/plugins/pdfjs-viewer-shortcode/>
- <https://wordpress.org/plugins/wonderplugin-pdf-embed/>
- <https://wordpress.org/plugins/embedpress/>
- <https://wordpress.org/plugins/pdf-poster/>
