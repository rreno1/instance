#!/usr/bin/env bash
set -euo pipefail
package=online.ritzreno.tabo
apk="$RUNNER_TEMP/tabo-release/Tabo.apk"
adb wait-for-device
test "$(adb shell getprop ro.build.version.sdk | tr -d '\r')" = 34
if test -f "$RUNNER_TEMP/tabo-baseline/Tabo.apk"; then
  adb install "$RUNNER_TEMP/tabo-baseline/Tabo.apk"
  adb install -r "$apk"
  echo 'Android 14 in-place upgrade succeeded.'
  adb uninstall "$package"
fi
adb install "$apk"
adb shell dumpsys package "$package" > "$RUNNER_TEMP/tabo-installed-package.txt"
grep -m1 versionCode "$RUNNER_TEMP/tabo-installed-package.txt"
adb logcat -c
adb shell monkey -p "$package" -c android.intent.category.LAUNCHER 1
sleep 12
adb shell pidof "$package"
adb logcat -d -b crash > "$RUNNER_TEMP/tabo-crash.txt"
adb logcat -d -s AndroidRuntime:E ReactNativeJS:E > "$RUNNER_TEMP/tabo-runtime-errors.txt"
if grep -Eq 'FATAL EXCEPTION|ReactNativeJS.*Error:' "$RUNNER_TEMP/tabo-runtime-errors.txt"; then
  cat "$RUNNER_TEMP/tabo-runtime-errors.txt"
  exit 1
fi
if grep -F "$package" "$RUNNER_TEMP/tabo-crash.txt"; then
  echo 'Tabo crashed during startup.'
  exit 1
fi
echo 'Android 14 clean installation and process startup succeeded.'
