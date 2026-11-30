import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../app/di/session_scope.dart';
import '../../../core/failure/failure.dart';
import '../domain/session.dart';

sealed class SessionEvent {
  const SessionEvent();
}

final class SessionStarted extends SessionEvent {
  const SessionStarted();
}

final class SessionRetryRequested extends SessionEvent {
  const SessionRetryRequested();
}

/// Only a successful future login repository may dispatch this event.
final class SessionEstablished extends SessionEvent {
  const SessionEstablished(this.role, this.token);
  final UserRole role;
  final String token;
  @override
  String toString() => 'SessionEstablished';
}

final class SessionLogoutRequested extends SessionEvent {
  const SessionLogoutRequested();
}

final class SessionExpired extends SessionEvent {
  const SessionExpired(this.generation);
  final int generation;
}

final class SessionRoleSelected extends SessionEvent {
  const SessionRoleSelected(this.role);
  final UserRole? role;
}

sealed class SessionState {
  const SessionState();
}

final class SessionInitial extends SessionState {
  const SessionInitial();
}

final class SessionRestoring extends SessionState {
  const SessionRestoring();
}

final class SessionUnauthenticated extends SessionState {
  const SessionUnauthenticated({this.selectedRole, this.notice});
  final UserRole? selectedRole;
  final String? notice;
}

final class SessionAuthenticated extends SessionState {
  const SessionAuthenticated(this.identity);
  final SessionIdentity identity;
}

final class SessionRestorationFailure extends SessionState {
  const SessionRestorationFailure(this.failure);
  final Failure failure;
}

final class SessionSigningOut extends SessionState {
  const SessionSigningOut();
}

final class SessionBloc extends Bloc<SessionEvent, SessionState> {
  SessionBloc(this._repository, this._scopes) : super(const SessionInitial()) {
    _repository.onExpired = (generation) => add(SessionExpired(generation));
    on<SessionStarted>((_, emit) => _restore(emit));
    on<SessionRetryRequested>((_, emit) => _restore(emit));
    on<SessionEstablished>(_establish);
    on<SessionLogoutRequested>(_logout);
    on<SessionExpired>(_expire);
    on<SessionRoleSelected>(_selectRole);
  }

  final SessionRepository _repository;
  final SessionScopeManager _scopes;
  int _operation = 0;

  Future<void> _restore(Emitter<SessionState> emit) async {
    final operation = ++_operation;
    emit(const SessionRestoring());
    await _scopes.clear();
    if (operation != _operation) return;
    final result = await _repository.restore();
    if (operation != _operation) return;
    await result.match(
      (failure) async {
        if (failure is CancelledFailure) return;
        emit(SessionRestorationFailure(failure));
      },
      (identity) async {
        if (identity == null) {
          emit(const SessionUnauthenticated());
          return;
        }
        await _scopes.open(identity, () => operation == _operation);
        if (operation == _operation) emit(SessionAuthenticated(identity));
      },
    );
  }

  Future<void> _establish(
    SessionEstablished event,
    Emitter<SessionState> emit,
  ) async {
    final operation = ++_operation;
    emit(const SessionRestoring());
    await _scopes.clear();
    if (operation != _operation) return;
    final result = await _repository.establish(event.role, event.token);
    if (operation != _operation) return;
    await result.match(
      (failure) async => emit(SessionRestorationFailure(failure)),
      (identity) async {
        await _scopes.open(identity, () => operation == _operation);
        if (operation == _operation) emit(SessionAuthenticated(identity));
      },
    );
  }

  Future<void> _logout(
    SessionLogoutRequested event,
    Emitter<SessionState> emit,
  ) async {
    final operation = ++_operation;
    emit(const SessionSigningOut());
    final resultFuture = _repository.logout();
    await _scopes.clear();
    final result = await resultFuture;
    if (operation != _operation) return;
    if (result.isLeft()) {
      result.match(
        (failure) => emit(SessionRestorationFailure(failure)),
        (_) {},
      );
      return;
    }
    emit(
      SessionUnauthenticated(
        notice: result.match(
          (failure) => failure.message,
          (outcome) => outcome.serverRevoked
              ? null
              : 'انتهت الجلسة محليًا، ولم يتأكد إلغاء الرمز في الخادم.',
        ),
      ),
    );
  }

  Future<void> _expire(SessionExpired event, Emitter<SessionState> emit) async {
    if (event.generation != _repository.generation) return;
    final operation = ++_operation;
    emit(const SessionSigningOut());
    _repository.invalidate();
    await _scopes.clear();
    final result = await _repository.switchRole();
    if (operation != _operation) return;
    if (result.isLeft()) {
      result.match(
        (failure) => emit(SessionRestorationFailure(failure)),
        (_) {},
      );
      return;
    }
    emit(
      SessionUnauthenticated(
        notice: result.match(
          (failure) => failure.message,
          (_) => FailureMessages.unauthorized,
        ),
      ),
    );
  }

  Future<void> _selectRole(
    SessionRoleSelected event,
    Emitter<SessionState> emit,
  ) async {
    final operation = ++_operation;
    emit(const SessionSigningOut());
    final resultFuture = _repository.switchRole();
    await _scopes.clear();
    final result = await resultFuture;
    if (operation != _operation) return;
    if (result.isLeft()) {
      result.match(
        (failure) => emit(SessionRestorationFailure(failure)),
        (_) {},
      );
      return;
    }
    emit(
      SessionUnauthenticated(
        selectedRole: event.role,
        notice: result.match((failure) => failure.message, (_) => null),
      ),
    );
  }

  @override
  Future<void> close() async {
    _repository.onExpired = null;
    _repository.invalidate();
    await _scopes.clear();
    await super.close();
  }
}
