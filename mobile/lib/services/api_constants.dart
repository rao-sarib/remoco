/// API endpoint configuration.
///
/// Both the host and the scheme are build-time settings, so one source tree
/// targets the emulator, a device on the LAN and a real deployment without an
/// edit to this file:
///
///   flutter run
///   flutter build apk --dart-define=API_HOST=api.example.com \
///                     --dart-define=API_SCHEME=https
///
/// [apiHost] defaults to 10.0.2.2, which is the host machine as seen from the
/// Android emulator. Point it at your machine's LAN IP for a physical device,
/// or at a host or domain for a deployed server.
const String apiHost = String.fromEnvironment(
  'API_HOST',
  defaultValue: '10.0.2.2',
);

/// [apiScheme] defaults to http, for the local workflow above. A release build
/// must pass https: cleartext traffic is permitted only by the debug manifest,
/// so a release APK cannot talk to an http:// host at all.
const String apiScheme = String.fromEnvironment(
  'API_SCHEME',
  defaultValue: 'http',
);

/// Every API URL is built from this. It assumes the API is served under
/// `/remoco_app/api/`; adjust the path if you serve it elsewhere (for example,
/// pointing a web server's document root at the repository's `public/` makes
/// the path `/api/`).
const String apiRoot = '$apiScheme://$apiHost/remoco_app/api';

/// [apiRoot] with the trailing slash, for callers that append a bare filename.
const String apiBaseUrl = '$apiRoot/';
