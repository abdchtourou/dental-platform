import 'package:dental_app/app/di/session_scope.dart';
import 'package:dental_app/features/session/domain/session.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:get_it/get_it.dart';

void main() {
  test(
    'application registration survives account scopes; old role is disposed',
    () async {
      final services = GetIt.asNewInstance();
      services.registerSingleton<String>('installation service');
      final scopes = SessionScopeManager(services);
      await scopes.open(
        const SessionIdentity(role: UserRole.student, userId: 1),
        () => true,
      );
      expect(services<SessionIdentity>().role, UserRole.student);
      await scopes.open(
        const SessionIdentity(role: UserRole.patient, userId: 2),
        () => true,
      );
      expect(services<SessionIdentity>().role, UserRole.patient);
      expect(services<SessionIdentity>().userId, 2);
      await scopes.clear();
      expect(services.isRegistered<SessionIdentity>(), isFalse);
      expect(services<String>(), 'installation service');
    },
  );

  test('stale asynchronous scope open cannot resurrect old account', () async {
    final services = GetIt.asNewInstance();
    final scopes = SessionScopeManager(services);
    var current = false;
    await scopes.open(
      const SessionIdentity(role: UserRole.student, userId: 1),
      () => current,
    );
    expect(scopes.isOpen, isFalse);
    current = true;
    await scopes.open(
      const SessionIdentity(role: UserRole.patient, userId: 2),
      () => current,
    );
    expect(services<SessionIdentity>().role, UserRole.patient);
  });

  test(
    'account-scoped subscriptions are disposed before next role opens',
    () async {
      final services = GetIt.asNewInstance();
      final scopes = SessionScopeManager(services);
      await scopes.open(
        const SessionIdentity(role: UserRole.student, userId: 1),
        () => true,
      );
      var disposed = false;
      services.registerSingleton<_AccountSubscription>(
        _AccountSubscription(),
        dispose: (_) => disposed = true,
      );
      await scopes.open(
        const SessionIdentity(role: UserRole.patient, userId: 2),
        () => true,
      );
      expect(disposed, isTrue);
      expect(services.isRegistered<_AccountSubscription>(), isFalse);
      expect(services<SessionIdentity>().role, UserRole.patient);
    },
  );
}

final class _AccountSubscription {}
