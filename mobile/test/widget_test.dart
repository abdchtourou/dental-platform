import 'package:dental_app/app/app.dart';
import 'package:dental_app/app/di/app_dependencies.dart';
import 'package:dental_app/app/router/app_router.dart';
import 'package:dental_app/core/theme/app_theme.dart';
import 'package:dental_app/core/network/api_client.dart';
import 'package:dental_app/core/storage/session_record.dart';
import 'package:dental_app/l10n/app_localizations.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';

import 'support/fake_http_adapter.dart';
import 'support/memory_secure_store.dart';

void main() {
  testWidgets('Arabic RTL foundation routes to role then student entry', (
    tester,
  ) async {
    final dependencies = AppDependencies.create(
      secureStore: MemorySecureStore(),
    );
    await tester.pumpWidget(WisalApp(dependencies: dependencies));
    await tester.pumpAndSettle();

    expect(find.byType(RoleSelectionPage), findsOneWidget);
    expect(find.text('وِصال'), findsOneWidget);
    final context = tester.element(find.byType(RoleSelectionPage));
    expect(AppLocalizations.of(context)!.localeName, 'ar');
    expect(Directionality.of(context), TextDirection.rtl);
    expect(Theme.of(context).colorScheme.primary, AppColors.brand);
    expect(Theme.of(context).textTheme.bodyMedium!.fontFamily, 'Tajawal');
    expect(Theme.of(context).useMaterial3, isTrue);

    await tester.tap(find.text('طالب'));
    await tester.pumpAndSettle();
    expect(find.byType(StudentEntryPage), findsOneWidget);
    expect(find.textContaining('M1-A'), findsOneWidget);
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.byType(RoleSelectionPage), findsOneWidget);
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets(
    'unauthenticated deep link is blocked and patient entry is deferred',
    (tester) async {
      final dependencies = AppDependencies.create(
        secureStore: MemorySecureStore(),
      );
      await tester.pumpWidget(WisalApp(dependencies: dependencies));
      await tester.pumpAndSettle();
      GoRouter.of(
        tester.element(find.byType(RoleSelectionPage)),
      ).go(AppRoutes.studentHome);
      await tester.pumpAndSettle();
      expect(find.byType(RoleSelectionPage), findsOneWidget);
      await tester.tap(find.text('مريض'));
      await tester.pumpAndSettle();
      expect(find.byType(PatientEntryPage), findsOneWidget);
      expect(find.textContaining('بعد إكمال ميزات الطالب'), findsOneWidget);
      await tester.pumpWidget(const SizedBox.shrink());
    },
  );

  testWidgets(
    'validated student cannot open patient route and logout returns to role',
    (tester) async {
      final store = MemorySecureStore();
      await SessionRecordStore(
        store,
      ).write(const SessionRecord(role: SessionRole.student, token: 'private'));
      final adapter = FakeHttpAdapter(
        (request, _) async => request.uri.path.endsWith('/logout')
            ? jsonReply('{"logged_out":true}')
            : jsonReply('{"id":7}'),
      );
      final dependencies = AppDependencies.create(
        secureStore: store,
        apiBaseUrl: 'http://10.0.2.2:8000/api/',
        clientFactory: (config, guard) =>
            ApiClient(config: config, adapter: adapter, protectedPolicy: guard),
      );
      await tester.pumpWidget(WisalApp(dependencies: dependencies));
      await tester.pumpAndSettle();
      expect(find.byType(StudentHomePage), findsOneWidget);
      GoRouter.of(
        tester.element(find.byType(StudentHomePage)),
      ).go(AppRoutes.patientHome);
      await tester.pumpAndSettle();
      expect(find.byType(StudentHomePage), findsOneWidget);
      expect(find.byType(PatientHomePage), findsNothing);
      await tester.tap(find.text('تسجيل الخروج'));
      await tester.pumpAndSettle();
      expect(find.byType(RoleSelectionPage), findsOneWidget);
      expect(store.values.containsKey('wisal.session.v1'), isFalse);
      await tester.pumpWidget(const SizedBox.shrink());
    },
  );

  testWidgets('network restoration failure shows retry and preserves session', (
    tester,
  ) async {
    final store = MemorySecureStore();
    await SessionRecordStore(
      store,
    ).write(const SessionRecord(role: SessionRole.student, token: 'private'));
    var online = false;
    final adapter = FakeHttpAdapter(
      (request, _) async =>
          online ? jsonReply('{"id":7}') : jsonReply('{}', status: 503),
    );
    final dependencies = AppDependencies.create(
      secureStore: store,
      apiBaseUrl: 'http://10.0.2.2:8000/api/',
      clientFactory: (config, guard) =>
          ApiClient(config: config, adapter: adapter, protectedPolicy: guard),
    );
    await tester.pumpWidget(WisalApp(dependencies: dependencies));
    await tester.pumpAndSettle();
    expect(find.byType(RestorationRetryPage), findsOneWidget);
    expect(store.values.containsKey('wisal.session.v1'), isTrue);
    online = true;
    await tester.tap(find.text('إعادة المحاولة'));
    await tester.pumpAndSettle();
    expect(find.byType(StudentHomePage), findsOneWidget);
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('validated patient cannot open student protected deep link', (
    tester,
  ) async {
    final store = MemorySecureStore();
    await SessionRecordStore(
      store,
    ).write(const SessionRecord(role: SessionRole.patient, token: 'private'));
    final adapter = FakeHttpAdapter((_, _) async => jsonReply('{"id":9}'));
    final dependencies = AppDependencies.create(
      secureStore: store,
      apiBaseUrl: 'http://10.0.2.2:8000/api/',
      clientFactory: (config, guard) =>
          ApiClient(config: config, adapter: adapter, protectedPolicy: guard),
    );
    await tester.pumpWidget(WisalApp(dependencies: dependencies));
    await tester.pumpAndSettle();
    expect(find.byType(PatientHomePage), findsOneWidget);
    GoRouter.of(
      tester.element(find.byType(PatientHomePage)),
    ).go(AppRoutes.studentHome);
    await tester.pumpAndSettle();
    expect(find.byType(PatientHomePage), findsOneWidget);
    expect(find.byType(StudentHomePage), findsNothing);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
