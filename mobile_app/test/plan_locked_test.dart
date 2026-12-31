import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:zeebroo_mobile/core/api/api_client.dart';
import 'package:zeebroo_mobile/core/auth/auth_state.dart';
import 'package:zeebroo_mobile/core/business/business_state.dart';
import 'package:zeebroo_mobile/core/business/business_storage.dart';
import 'package:zeebroo_mobile/core/plan/plan_state.dart';
import 'package:zeebroo_mobile/core/theme/app_theme.dart';
import 'package:zeebroo_mobile/features/plan/plan_locked_screen.dart';
import 'package:zeebroo_mobile/features/plan/trial_bar.dart';

/// Answers `auth/plan` with [plan] and everything else with a 402 [code].
class FakeServer implements HttpClientAdapter {
  FakeServer(this.plan, {this.code = 'package_required'});

  Map<String, dynamic> plan;
  String code;
  final posts = <String>[];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? body, Future<void>? cancel) async {
    if (options.method == 'POST') posts.add(options.path);
    final ok = options.path.contains('/auth/plan');
    return ResponseBody.fromString(
      jsonEncode(ok ? {'data': plan} : {'code': code, 'message': 'No plan'}),
      ok ? 200 : 402,
      headers: {
        Headers.contentTypeHeader: [Headers.jsonContentType],
      },
    );
  }

  @override
  void close({bool force = false}) {}
}

Map<String, dynamic> planInfo({Map? offer, List packages = const [], bool owner = true}) => {
  'trial': {'active': false, 'expired': false, 'days_left': null},
  'trial_offer': offer,
  'can_change': owner,
  'packages': packages,
};

Future<void> show(WidgetTester tester, FakeServer server) async {
  ApiClient.instance.httpClientAdapter = server;
  // The test font draws every letter as a full square, so allow some width.
  await tester.binding.setSurfaceSize(const Size(400, 640));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  await tester.pumpWidget(
    MultiProvider(
      providers: [
        ChangeNotifierProvider(create: (_) => AuthState()),
        ChangeNotifierProvider(create: (_) => BusinessState()),
      ],
      child: MaterialApp(theme: buildAppTheme(), home: const PlanLockedScreen()),
    ),
  );
  await tester.pumpAndSettle();
  expect(tester.takeException(), isNull);
}

void main() {
  setUp(() async {
    FlutterSecureStorage.setMockInitialValues({});
    await BusinessStorage.save(businessId: 7, businessName: 'Test Kade');
    PlanState.instance.reset();
  });

  test('only a 402 for the business in use locks the app', () async {
    ApiClient.instance.httpClientAdapter = FakeServer(planInfo(), code: 'trial_expired');

    await expectLater(ApiClient.instance.get('/x', headers: {'X-Business-Id': '9'}), throwsA(isA<DioException>()));
    expect(PlanState.instance.isLocked, isFalse);

    await expectLater(ApiClient.instance.get('/x'), throwsA(isA<DioException>()));
    expect(PlanState.instance.lockCode, 'trial_expired');
  });

  testWidgets('a business without a plan can start the free trial', (tester) async {
    final server = FakeServer(planInfo(offer: {'days': 7, 'plan': null}));
    PlanState.instance.reportLocked('package_required');
    await show(tester, server);

    await tester.tap(find.text('Start free trial'));
    await tester.pumpAndSettle();

    expect(server.posts.single, endsWith('/auth/plan/trial'));
    expect(PlanState.instance.isLocked, isFalse);
  });

  testWidgets('team members are sent to the owner', (tester) async {
    PlanState.instance.reportLocked('trial_expired');
    await show(tester, FakeServer(planInfo(owner: false)));

    expect(find.text('Your free trial has ended'), findsOneWidget);
    expect(find.text('Ask the business owner to choose a plan.'), findsOneWidget);
    expect(find.text('Sign out'), findsOneWidget);
  });

  testWidgets('Home shows the days left only during a trial', (tester) async {
    final server = FakeServer(planInfo());
    ApiClient.instance.httpClientAdapter = server;
    await tester.pumpWidget(const MaterialApp(home: Scaffold(body: TrialBar())));
    await tester.runAsync(PlanState.instance.load);
    await tester.pump();
    expect(find.textContaining('Free trial'), findsNothing);

    server.plan = {
      'trial': {'active': true, 'expired': false, 'days_left': 6},
    };
    await tester.runAsync(PlanState.instance.load);
    await tester.pump();
    expect(find.text('Free trial - 6 days left'), findsOneWidget);
  });
}
