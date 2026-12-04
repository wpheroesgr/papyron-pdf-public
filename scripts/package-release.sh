#!/usr/bin/env bash
set -euo pipefail

repo_root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
output_dir="${1:-$repo_root/dist}"
version="$(sed -n 's/^ \* Version: //p' "$repo_root/papyron-pdf.php" | head -n 1)"
build="$(sed -n "s/^define('PAPYRON_PDF_BUILD', '\([0-9][0-9]*\)');/\1/p" "$repo_root/papyron-pdf.php" | head -n 1)"
if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
  printf 'Could not read a valid plugin version.\n' >&2
  exit 1
fi

mkdir -p "$output_dir"
output_dir="$(cd "$output_dir" && pwd)"
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
mkdir -p "$stage/papyron-pdf"
cp "$repo_root/papyron-pdf.php" "$repo_root/uninstall.php" "$repo_root/readme.txt" "$repo_root/LICENSE" "$stage/papyron-pdf/"
cp -R "$repo_root/assets" "$repo_root/includes" "$repo_root/languages" "$repo_root/templates" "$stage/papyron-pdf/"
find "$stage/papyron-pdf" -name '.DS_Store' -delete

archive="$output_dir/papyron-pdf-$version-candidate-$build.zip"
if [[ -e "$archive" ]]; then
  printf 'Candidate already exists and will not be overwritten: %s\n' "$archive" >&2
  exit 1
fi
# Validate copied bytes before creating the immutable ZIP.
python3 "$repo_root/scripts/verify-release.py" "$stage/papyron-pdf" --source "$repo_root"
(cd "$stage" && zip -qr "$archive" papyron-pdf)
unzip -tq "$archive"
python3 "$repo_root/scripts/verify-release.py" "$archive" --source "$repo_root" --write-manifest
printf '%s\n' "$archive"
