# Mobile app

**This code has not been compiled.** Flutter could not be installed where the software was written, so only the syntax and the API calls were checked. Plan a day or so for a Flutter developer to run the steps below and fix what the compiler finds.

Needs Flutter 3.38 or newer, Android Studio, and a Mac with Xcode for iOS.

## First time

```bash
cd mobile
bash tool/bootstrap.sh      # creates the Android and iOS project files for your Flutter version and applies MSPL settings
flutter analyze
flutter test
flutter run --dart-define=API_URL=http://10.0.2.2:8000     # Android emulator to a local server
```

Run `python3 tool/configure.py` again after adding `google-services.json`.

`API_URL` is chosen at build time, so test and production are separate builds of the same code. Release builds only talk to `https://`.

## Android release

```bash
keytool -genkey -v -keystore ~/mspl-upload.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload
cp android/key.properties.example android/key.properties      # fill in; never commit
flutter build apk --release --dart-define=API_URL=https://hrms.example.com            # to install directly
flutter build appbundle --release --dart-define=API_URL=https://hrms.example.com      # for Google Play
```

Without `key.properties` the release build is signed with the debug key: fine for a trial, refused by Google Play. Keep the .jks file and its passwords safe; you need the same key for every update.

## iOS release

1. `open ios/Runner.xcworkspace`, choose your team under Signing & Capabilities.
2. Add the **Push Notifications** and **Background Modes > Remote notifications** capabilities. In Build Settings, Code Signing Entitlements should be `Runner/Runner.entitlements`.
3. `flutter build ipa --release --dart-define=API_URL=https://hrms.example.com`
4. Upload `build/ios/ipa/*.ipa` with Transporter.

## On a device with a test server

```bash
flutter test integration_test --dart-define=API_URL=https://test.example.com --dart-define=E2E_PASSWORD=...
```

## How it is built

| Folder | Contents |
|---|---|
| `lib/core` | API client, session, secure storage, offline database and queue, push, location |
| `lib/app` | Theme, routes, notification links, app lock |
| `lib/shared` | Common widgets and data providers |
| `lib/features` | One folder per screen group |

- The sign-in token is kept in the Android Keystore or iOS Keychain. Offline data is in an encrypted Drift database.
- Attendance, expense claims and customer visits can be made without a connection. Each carries its own number, so resending never creates a second one. If the server refuses one, the person sees the reason and chooses to retry or discard. Approvals are never queued.
- Location is read only when a button is pressed.
- Opening a notification goes through sign-in and then loads the record from the API, which checks access again.
- Forms come from the server, so a new field appears without an app update.

## Before release, on real phones

Location inside and outside a site, flight mode punch and later sync, camera, push with the app open, in the background and closed, app lock, sign-out from the web, small and large text.
