# Parrot Support — iOS App Store deployment

The iOS runner is generated and configured for bundle ID
`site.parrotcanada.wasupport` (iOS 15.0+, iPhone + iPad).

## Already configured in the repo

- `ios/Runner/Info.plist`: display name, contacts/microphone/camera/photos
  usage descriptions, `parrotsupport://` URL scheme, remote-notification
  background mode, `ITSAppUsesNonExemptEncryption=false`, and
  `FlutterDeepLinkingEnabled=false` (links are handled by `app_links`).
- `ios/Runner/Runner.entitlements`: Push Notifications (`aps-environment`) and
  Associated Domains (`applinks:whatsapp.parrotcanada.site`).
- `ios/Runner/PrivacyInfo.xcprivacy`: privacy manifest (no tracking).
- `ios/Runner/Assets.xcassets`: App Store icons (1024×1024, no alpha) and
  branded launch image.
- `ios/Podfile`: iOS 15.0, hybrid Swift Package Manager / CocoaPods, with
  `permission_handler` macros for Contacts and Notifications.
- Release builds always use `https://whatsapp.parrotcanada.site/api`
  (`lib/config/api_config.dart`), so no `--dart-define` is required.

## Manual steps (macOS + Apple Developer account required)

1. **Apple Developer / App Store Connect**
   - Register the App ID `site.parrotcanada.wasupport` and create the app in
     App Store Connect.
   - Enable **Push Notifications** and **Associated Domains** capabilities for
     the App ID.
   - Privacy policy URL: `https://whatsapp.parrotcanada.site/privacy`
   - Support URL: `https://whatsapp.parrotcanada.site/support`
   - Set screenshots, description, age rating, and App Privacy answers in
     App Store Connect.

2. **Signing**
   - On macOS: `cd wa_support_mobile && flutter pub get`
   - Open `ios/Runner.xcworkspace` in Xcode, select the **Runner** target →
     Signing & Capabilities, choose your Team and let Xcode create/update the
     provisioning profile. Confirm Push Notifications and Associated Domains
     appear with no errors.

3. **Firebase Cloud Messaging (iOS)**
   - The iOS app is registered in Firebase project `parrotchatsupport`
     (appId `1:309472083581:ios:31b14aabe497ef581c7b14`) and
     `lib/firebase_options.dart` already uses its real values.
   - `ios/Runner/GoogleService-Info.plist` is present locally but gitignored.
     On the build Mac, download it from Firebase Console (Project settings →
     Your apps → Parrot Support iOS) into `ios/Runner/GoogleService-Info.plist`.
   - Upload the APNs authentication key (or certificate) under Firebase →
     Project settings → Cloud Messaging.

4. **Universal Links (optional; custom scheme works without it)**
   - The AASA file uses Team ID `9243JLUW3Q`. Deploy the Laravel app so
     `https://whatsapp.parrotcanada.site/.well-known/apple-app-site-association`
     serves that value.
   - Verify `https://whatsapp.parrotcanada.site/.well-known/apple-app-site-association`
     returns JSON with `Content-Type: application/json`.

5. **Build and upload with Codemagic (no Mac required)**
   - `codemagic.yaml` (workflow `ios-app-store`) builds the IPA, signs it with
     the Apple Distribution certificate and the `IOS_APP_STORE` profile for
     the bundle ID, and uploads it to App Store Connect / TestFlight.
   - It needs a Codemagic environment variable group `ios_release` with the
     secure variables `APP_STORE_CONNECT_ISSUER_ID`,
     `APP_STORE_CONNECT_KEY_IDENTIFIER`, `APP_STORE_CONNECT_PRIVATE_KEY`
     (contents of the `.p8` key), `CERTIFICATE_PRIVATE_KEY` (PEM private key
     of the distribution certificate) and `GOOGLE_SERVICE_INFO_PLIST`
     (base64 of `GoogleService-Info.plist`).
   - The build number is `22 + Codemagic build number`, so every run uploads
     a new build.

6. **Archive and upload manually (alternative)**
   - `flutter build ipa --release` (or Product → Archive in Xcode), then upload
     with Transporter or Xcode Organizer.
   - Increment the build number in `wa_support_mobile/pubspec.yaml`
     (`version: 1.4.7+22` → `+23`, etc.) for every upload.

> Note: Apple may route internal-staff-only apps to Apple Business Manager
> Custom Apps / unlisted distribution (Guideline 3.2.1). Confirm the intended
> distribution track before submitting.
