#!/bin/sh
# Renders the App Store screenshots into store_Screenshots/maqam/.
# Run from the "mobile app" folder: sh tool/store_screenshots/generate.sh
# Optional filters: SCENES=01_home,04_wheel DEVICES=iphone_6.9 sh tool/store_screenshots/generate.sh
set -e
flutter test tool/store_screenshots/store_screenshots_test.dart
# App Store Connect rejects screenshots with an alpha channel: round-trip
# through JPEG to drop it, then store as PNG again.
find store_Screenshots/maqam -name '*.png' | while read -r f; do
  sips -s format jpeg -s formatOptions 100 "$f" --out "$f.jpg" >/dev/null
  sips -s format png "$f.jpg" --out "$f" >/dev/null
  rm "$f.jpg"
done
echo "Done: store_Screenshots/maqam"
