#!/usr/bin/env bash
# Run once after unpacking (and in CI). Generates the standard Android and iOS project files that belong to your
# Flutter version, then applies the MSPL settings. Files already in this folder are kept.
set -Eeuo pipefail
cd "$(dirname "$0")/.."
flutter create --platforms=android,ios --org com.msplgroup --project-name mspl_hrms .
rm -f test/widget_test.dart
python3 tool/configure.py
flutter pub get
echo "Ready. Next: docs/FLUTTER_SETUP.md"
