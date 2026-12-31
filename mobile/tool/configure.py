"""Applies app settings to the generated native projects. Safe to run repeatedly."""
import plistlib
import re
from pathlib import Path

app = Path('android/app')
gradle = next(p for p in (app / 'build.gradle.kts', app / 'build.gradle') if p.exists())
kts = gradle.suffix == '.kts'
s = gradle.read_text()
s = re.sub(r'minSdk(Version)?\s*=?\s*flutter\.minSdkVersion', 'minSdk = 24' if kts else 'minSdkVersion 24', s)
if 'DesugaringEnabled' not in s:
    s = re.sub(r'compileOptions\s*\{', 'compileOptions {\n        ' + ('isCoreLibraryDesugaringEnabled = true' if kts else 'coreLibraryDesugaringEnabled true'), s, count=1)
    s += '\ndependencies {\n    ' + ('coreLibraryDesugaring("com.android.tools:desugar_jdk_libs:2.1.4")' if kts else "coreLibraryDesugaring 'com.android.tools:desugar_jdk_libs:2.1.4'") + '\n}\n'
if 'key.properties' not in s and kts:
    s = 'import java.util.Properties\n\n' + s
    s = re.sub(r'\nandroid\s*\{', '''
val signing = Properties().apply { rootProject.file("key.properties").takeIf { it.exists() }?.inputStream()?.use { load(it) } }

android {
    signingConfigs {
        create("release") {
            if (signing.containsKey("storeFile")) {
                storeFile = file(signing.getProperty("storeFile"))
                storePassword = signing.getProperty("storePassword")
                keyAlias = signing.getProperty("keyAlias")
                keyPassword = signing.getProperty("keyPassword")
            }
        }
    }''', s, count=1)
    s = s.replace('signingConfig = signingConfigs.getByName("debug")', 'signingConfig = signingConfigs.getByName(if (signing.containsKey("storeFile")) "release" else "debug")')
# The Google services plugin is added only when the Firebase file is there, so the app builds without it.
if 'google-services' not in s and (app / 'google-services.json').exists():
    settings = next(p for p in (Path('android/settings.gradle.kts'), Path('android/settings.gradle')) if p.exists())
    t = settings.read_text()
    line = 'id("com.google.gms.google-services") version("4.4.2") apply false' if kts else 'id "com.google.gms.google-services" version "4.4.2" apply false'
    settings.write_text(re.sub(r'(plugins\s*\{)', r'\1\n    ' + line, t, count=1))
    s = re.sub(r'(plugins\s*\{[^}]*?)\n\}', r'\1\n    ' + ('id("com.google.gms.google-services")' if kts else 'id "com.google.gms.google-services"') + '\n}', s, count=1)
gradle.write_text(s)

plist = Path('ios/Runner/Info.plist')
d = plistlib.loads(plist.read_bytes())
d.update({
    'CFBundleDisplayName': 'MSPL HRMS',
    'NSLocationWhenInUseUsageDescription': 'Your location is recorded when you check in, check out or visit a customer.',
    'NSCameraUsageDescription': 'The camera is used for receipts and, where your company requires it, an attendance selfie.',
    'NSPhotoLibraryUsageDescription': 'Photos can be attached as receipts or KPI proof.',
    'NSFaceIDUsageDescription': 'Face ID can unlock the app.',
    'UIBackgroundModes': ['remote-notification', 'fetch'],
})
plist.write_bytes(plistlib.dumps(d))
ent = Path('ios/Runner/Runner.entitlements')
ent.write_bytes(plistlib.dumps({'aps-environment': 'development'}))
podfile = Path('ios/Podfile')
if podfile.exists():
    podfile.write_text(re.sub(r"#?\s*platform :ios, '[\d.]+'", "platform :ios, '14.0'", podfile.read_text(), count=1))
print('Android and iOS settings applied.')
