# Android release signing

For a local release, run `flutter build apk --release --no-tree-shake-icons` from mobile.
Authorized builders need the original PKCS12 file (alias complitrack) and its
single-line password in ~/.complitrack/release.p12 and ~/.complitrack/release.password.
Keep an encrypted backup outside Git. Never commit either file. Debug builds
still use the Android debug key. Release builds verify the public certificate
fingerprint in app/build.gradle.kts before packaging.

The GitHub android-release environment accepts only CompliTrack and Development.
The repository owner must review the exact commit and workflow before approving
each signed build. ANDROID_KEYSTORE_BASE64 holds the base64 of the PKCS12 file
and ANDROID_SIGNING_PASSWORD holds its password. GitHub secrets cannot be read
back as a backup. Do not grant untrusted branches access.

The visible version comes from pubspec.yaml with a development suffix on
Development. Release version codes count UTC seconds since 2025-01-01 at Gradle
configuration time. Keep build hosts time-synced and use the highest code when
two builds overlap. The APK metadata and Actions summary show the actual code.
This scheme is for universal APKs. Use a single universal APK for distribution.

Older debug-signed installations require a migration APK signed with proof of
rotation from their specific old key on Android 9 or later, or a reinstall.
Never upload the old debug keystore to Actions.
