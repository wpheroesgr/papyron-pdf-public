# Build Papyron PDF

Use the source tag for the version you want to build. Run the commands from the repository root.

## Requirements

- Bash, Python 3, `zip`, and `unzip` to create and verify the installation archive.
- Node.js 22.13 or later and npm to rebuild the bundled PDF.js files. CI uses Node.js 24. The repository pins the PDF.js dependency in `package-lock.json`.

## Rebuild the bundled PDF.js files

```sh
npm ci
npm run bundle-pdfjs
```

The build copies Mozilla's `pdf.min.mjs` and `pdf.worker.min.mjs` from the pinned `pdfjs-dist` package into `assets/` as `pdf.min.js` and `pdf.worker.min.js`. The source checkout already includes these generated files. [Mozilla PDF.js source](https://github.com/mozilla/pdf.js)

## Create and verify the WordPress ZIP

```sh
bash scripts/package-release.sh dist
```

The script prints the path to `dist/papyron-pdf-<version>-candidate-<build>.zip`. Next to it, the script writes a SHA-256 checksum and a manifest identifying the Git commit and package files. Use an empty output directory when building the same version and build again.

To verify a built archive against the checkout, set `archive` to the path printed by the packaging script.

```sh
python3 scripts/verify-release.py "$archive" --source .
```

The ZIP contains a top-level `papyron-pdf/` directory. Install it through **Plugins → Add New → Upload Plugin** in WordPress.
