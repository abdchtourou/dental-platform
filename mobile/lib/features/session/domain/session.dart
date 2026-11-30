import 'package:fpdart/fpdart.dart';

import '../../../core/failure/failure.dart';

enum UserRole { student, patient }

/// Deliberately contains no credential or private profile data.
final class SessionIdentity {
  const SessionIdentity({required this.role, required this.userId});
  final UserRole role;
  final int userId;

  @override
  String toString() => 'SessionIdentity(role: $role, userId: $userId)';
}

final class LogoutOutcome {
  const LogoutOutcome({required this.serverRevoked});
  final bool serverRevoked;
}

abstract interface class SessionRepository {
  int get generation;
  Future<Either<Failure, SessionIdentity?>> restore();
  Future<Either<Failure, SessionIdentity>> establish(
    UserRole role,
    String token,
  );
  Future<Either<Failure, LogoutOutcome>> logout();
  Future<Either<Failure, Unit>> switchRole();
  void invalidate();
  set onExpired(void Function(int generation)? callback);
}

final class RestoreSession {
  const RestoreSession(this.repository);
  final SessionRepository repository;
  Future<Either<Failure, SessionIdentity?>> call() => repository.restore();
}

final class EstablishSession {
  const EstablishSession(this.repository);
  final SessionRepository repository;
  Future<Either<Failure, SessionIdentity>> call(UserRole role, String token) =>
      repository.establish(role, token);
}

final class Logout {
  const Logout(this.repository);
  final SessionRepository repository;
  Future<Either<Failure, LogoutOutcome>> call() => repository.logout();
}
