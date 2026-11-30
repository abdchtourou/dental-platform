import 'dart:async';

import 'package:bloc_test/bloc_test.dart';
import 'package:dental_app/app/di/session_scope.dart';
import 'package:dental_app/core/failure/failure.dart';
import 'package:dental_app/features/session/domain/session.dart';
import 'package:dental_app/features/session/presentation/session_bloc.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:fpdart/fpdart.dart';
import 'package:get_it/get_it.dart';

final class FakeSessionRepository implements SessionRepository {
  Future<Either<Failure, SessionIdentity?>> Function()? restoreHandler;
  Future<Either<Failure, SessionIdentity>> Function(UserRole, String)?
  establishHandler;
  void Function(int generation)? _expired;
  int _generation = 0;
  @override
  int get generation => _generation;
  int invalidations = 0;
  int clears = 0;
  @override
  set onExpired(void Function(int generation)? callback) => _expired = callback;
  void expire() => _expired?.call(_generation);
  @override
  void invalidate() {
    invalidations++;
    _generation++;
  }

  @override
  Future<Either<Failure, SessionIdentity?>> restore() =>
      restoreHandler?.call() ?? Future.value(right(null));
  @override
  Future<Either<Failure, SessionIdentity>> establish(
    UserRole role,
    String token,
  ) {
    _generation++;
    return establishHandler?.call(role, token) ??
        Future.value(right(SessionIdentity(role: role, userId: 1)));
  }

  @override
  Future<Either<Failure, LogoutOutcome>> logout() async {
    _generation++;
    return right(const LogoutOutcome(serverRevoked: true));
  }

  @override
  Future<Either<Failure, Unit>> switchRole() async {
    _generation++;
    clears++;
    return right(unit);
  }
}

void main() {
  late FakeSessionRepository repository;
  late SessionScopeManager scopes;
  setUp(() {
    repository = FakeSessionRepository();
    scopes = SessionScopeManager(GetIt.asNewInstance());
  });

  blocTest<SessionBloc, SessionState>(
    'startup with no record becomes unauthenticated',
    build: () => SessionBloc(repository, scopes),
    act: (bloc) => bloc.add(const SessionStarted()),
    expect: () => [isA<SessionRestoring>(), isA<SessionUnauthenticated>()],
  );

  blocTest<SessionBloc, SessionState>(
    'failed restoration retries and opens one account scope',
    build: () {
      var calls = 0;
      repository.restoreHandler = () async => ++calls == 1
          ? left(const NetworkFailure())
          : right(const SessionIdentity(role: UserRole.student, userId: 4));
      return SessionBloc(repository, scopes);
    },
    act: (bloc) async {
      bloc.add(const SessionStarted());
      await bloc.stream.firstWhere(
        (state) => state is SessionRestorationFailure,
      );
      bloc.add(const SessionRetryRequested());
      await bloc.stream.firstWhere((state) => state is SessionAuthenticated);
      expect(scopes.isOpen, isTrue);
      expect(scopes.services<SessionIdentity>().role, UserRole.student);
    },
    expect: () => [
      isA<SessionRestoring>(),
      isA<SessionRestorationFailure>(),
      isA<SessionRestoring>(),
      isA<SessionAuthenticated>(),
    ],
  );

  blocTest<SessionBloc, SessionState>(
    'logout closes scope and exposes no authenticated state',
    build: () => SessionBloc(repository, scopes),
    act: (bloc) async {
      bloc.add(const SessionEstablished(UserRole.student, 'private-token'));
      await bloc.stream.firstWhere((state) => state is SessionAuthenticated);
      bloc.add(const SessionLogoutRequested());
    },
    expect: () => [
      isA<SessionRestoring>(),
      isA<SessionAuthenticated>(),
      isA<SessionSigningOut>(),
      isA<SessionUnauthenticated>(),
    ],
    verify: (_) => expect(scopes.isOpen, isFalse),
  );

  blocTest<SessionBloc, SessionState>(
    'role choice wins over late restore completion',
    build: () {
      final pending = Completer<Either<Failure, SessionIdentity?>>();
      repository.restoreHandler = () => pending.future;
      lateRestore = pending;
      return SessionBloc(repository, scopes);
    },
    act: (bloc) async {
      bloc.add(const SessionStarted());
      await bloc.stream.firstWhere((state) => state is SessionRestoring);
      bloc.add(const SessionRoleSelected(UserRole.patient));
      lateRestore.complete(
        right(const SessionIdentity(role: UserRole.student, userId: 3)),
      );
    },
    expect: () => [
      isA<SessionRestoring>(),
      isA<SessionSigningOut>(),
      isA<SessionUnauthenticated>(),
    ],
    verify: (bloc) {
      expect(scopes.isOpen, isFalse);
      expect(
        (bloc.state as SessionUnauthenticated).selectedRole,
        UserRole.patient,
      );
    },
  );

  blocTest<SessionBloc, SessionState>(
    'duplicate expiry events clear scope and end unauthenticated',
    build: () => SessionBloc(repository, scopes),
    act: (bloc) async {
      bloc.add(const SessionEstablished(UserRole.student, 'secret'));
      await bloc.stream.firstWhere((state) => state is SessionAuthenticated);
      repository.expire();
      repository.expire();
    },
    verify: (bloc) {
      expect(bloc.state, isA<SessionUnauthenticated>());
      expect(scopes.isOpen, isFalse);
    },
  );

  blocTest<SessionBloc, SessionState>(
    'logout during restoration ignores late identity',
    build: () {
      final pending = Completer<Either<Failure, SessionIdentity?>>();
      repository.restoreHandler = () => pending.future;
      lateRestore = pending;
      return SessionBloc(repository, scopes);
    },
    act: (bloc) async {
      bloc.add(const SessionStarted());
      await bloc.stream.firstWhere((state) => state is SessionRestoring);
      bloc.add(const SessionLogoutRequested());
      lateRestore.complete(
        right(const SessionIdentity(role: UserRole.student, userId: 5)),
      );
    },
    expect: () => [
      isA<SessionRestoring>(),
      isA<SessionSigningOut>(),
      isA<SessionUnauthenticated>(),
    ],
    verify: (bloc) {
      expect(bloc.state, isA<SessionUnauthenticated>());
      expect(scopes.isOpen, isFalse);
    },
  );

  blocTest<SessionBloc, SessionState>(
    'repeated logout remains unauthenticated',
    build: () => SessionBloc(repository, scopes),
    act: (bloc) async {
      bloc.add(const SessionEstablished(UserRole.student, 'secret'));
      await bloc.stream.firstWhere((state) => state is SessionAuthenticated);
      bloc.add(const SessionLogoutRequested());
      await bloc.stream.firstWhere((state) => state is SessionUnauthenticated);
      bloc.add(const SessionLogoutRequested());
    },
    verify: (bloc) {
      expect(bloc.state, isA<SessionUnauthenticated>());
      expect(scopes.isOpen, isFalse);
    },
  );

  blocTest<SessionBloc, SessionState>(
    'student logout followed by patient session replaces account scope',
    build: () => SessionBloc(repository, scopes),
    act: (bloc) async {
      bloc.add(const SessionEstablished(UserRole.student, 'student-secret'));
      await bloc.stream.firstWhere((state) => state is SessionAuthenticated);
      bloc.add(const SessionLogoutRequested());
      await bloc.stream.firstWhere((state) => state is SessionUnauthenticated);
      bloc.add(const SessionRoleSelected(UserRole.patient));
      await bloc.stream.firstWhere(
        (state) =>
            state is SessionUnauthenticated &&
            state.selectedRole == UserRole.patient,
      );
      bloc.add(const SessionEstablished(UserRole.patient, 'patient-secret'));
      await bloc.stream.firstWhere(
        (state) =>
            state is SessionAuthenticated &&
            state.identity.role == UserRole.patient,
      );
      expect(scopes.services<SessionIdentity>().role, UserRole.patient);
    },
  );

  blocTest<SessionBloc, SessionState>(
    'queued expiry from old generation cannot clear newer account',
    build: () => SessionBloc(repository, scopes),
    act: (bloc) async {
      bloc.add(const SessionEstablished(UserRole.student, 'old'));
      await bloc.stream.firstWhere((state) => state is SessionAuthenticated);
      final oldGeneration = repository.generation;
      bloc.add(const SessionLogoutRequested());
      await bloc.stream.firstWhere((state) => state is SessionUnauthenticated);
      bloc.add(const SessionEstablished(UserRole.patient, 'new'));
      await bloc.stream.firstWhere(
        (state) =>
            state is SessionAuthenticated &&
            state.identity.role == UserRole.patient,
      );
      bloc.add(SessionExpired(oldGeneration));
    },
    verify: (bloc) {
      expect(
        (bloc.state as SessionAuthenticated).identity.role,
        UserRole.patient,
      );
    },
  );
}

late Completer<Either<Failure, SessionIdentity?>> lateRestore;
