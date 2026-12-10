// Tests for the app's startup behaviour.
//
// This file used to hold the counter smoke test that `flutter create`
// generates. It referenced a MyApp with a counter that this app has never
// had, so it tested nothing and would not have compiled against the real
// widget tree. It now tests what the app actually does on launch.
//
// MyApp is pumped directly rather than calling main(), because main()
// initialises Firebase and that needs platform channels a widget test does
// not have.

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:remoco_app/main.dart';
import 'package:remoco_app/screens/splash_screen.dart';

void main() {
  group('splash screen', () {
    // The splash is pumped inside a small harness rather than inside MyApp so
    // the test covers the splash alone: where it goes next is a stub, so this
    // does not fail when the landing screen's layout changes.
    Widget harness() => MaterialApp(
          initialRoute: '/splash',
          routes: <String, WidgetBuilder>{
            '/splash': (_) => const SplashScreen(),
            '/landing': (_) => const Scaffold(body: Text('landing-stub')),
          },
        );

    testWidgets('shows the brand while it waits', (WidgetTester tester) async {
      await tester.pumpWidget(harness());

      expect(find.byType(SplashScreen), findsOneWidget);
      expect(find.text('REMOCO'), findsOneWidget);

      // Let the three-second timer run out, so the test does not end with it
      // still pending.
      await tester.pump(const Duration(seconds: 3));
      await tester.pumpAndSettle();
    });

    testWidgets('replaces itself with the landing route',
        (WidgetTester tester) async {
      await tester.pumpWidget(harness());

      await tester.pump(const Duration(seconds: 3));
      await tester.pumpAndSettle();

      expect(find.byType(SplashScreen), findsNothing);
      expect(find.text('landing-stub'), findsOneWidget);
    });

    testWidgets('does not navigate before its delay has passed',
        (WidgetTester tester) async {
      await tester.pumpWidget(harness());

      await tester.pump(const Duration(seconds: 2));
      expect(find.byType(SplashScreen), findsOneWidget);

      await tester.pump(const Duration(seconds: 1));
      await tester.pumpAndSettle();
      expect(find.byType(SplashScreen), findsNothing);
    });
  });

  testWidgets('app declares the routes the sign-in flow depends on',
      (WidgetTester tester) async {
    // A phone-sized surface: the default 800x600 test window is narrower than
    // any device this app targets, and the landing screen overflows it.
    await tester.binding.setSurfaceSize(const Size(1080, 2400));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(const MyApp());

    final MaterialApp app = tester.widget(find.byType(MaterialApp));

    expect(app.title, 'REMOCO');
    expect(app.initialRoute, '/splash');
    expect(
      app.routes!.keys,
      containsAll(<String>['/splash', '/landing', '/login', '/company_register']),
    );

    // Drain the splash timer before the tree is torn down.
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle();
  });
}
