// The API host and scheme are build-time settings. These tests pin both the
// defaults a plain `flutter run` relies on and the composition of the URL every
// request is built from, so a change to either is deliberate rather than a
// surprise discovered against a live server.
//
// The overridden case is covered by running this suite with
// `--dart-define=API_HOST=...`; see the group at the bottom.

import 'package:flutter_test/flutter_test.dart';
import 'package:remoco_app/services/api_constants.dart';

void main() {
  group('api configuration', () {
    test('composes the root from the scheme and the host', () {
      expect(apiRoot, '$apiScheme://$apiHost/remoco_app/api');
    });

    test('the slashed form differs from the root by exactly one slash', () {
      expect(apiBaseUrl, '$apiRoot/');
    });

    test('builds a usable endpoint URL', () {
      final uri = Uri.parse('$apiRoot/get_tasks.php');
      expect(uri.scheme, apiScheme);
      expect(uri.host, apiHost);
      expect(uri.path, '/remoco_app/api/get_tasks.php');
    });
  });

  group('defaults', () {
    // These hold unless the suite is run with --dart-define, which is how the
    // override is exercised. Skipped in that case rather than failed.
    final overridden = apiHost != '10.0.2.2' || apiScheme != 'http';

    test('host defaults to the emulator view of the host machine', () {
      expect(apiHost, '10.0.2.2');
    }, skip: overridden ? 'API_HOST/API_SCHEME overridden by --dart-define' : null);

    test('scheme defaults to http for local development', () {
      expect(apiScheme, 'http');
    }, skip: overridden ? 'API_HOST/API_SCHEME overridden by --dart-define' : null);
  });
}
