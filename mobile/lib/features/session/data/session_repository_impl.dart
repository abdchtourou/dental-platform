import 'dart:async';

import 'package:fpdart/fpdart.dart';

import '../../../core/failure/failure.dart';
import '../../../core/network/api_client.dart';
import '../../../core/storage/session_record.dart';
import '../domain/session.dart';
import 'role_guard.dart';

final class SessionRepositoryImpl implements SessionRepository {
  SessionRepositoryImpl({
    required SessionRecordStore records,
    required RoleGuard guard,
    ApiClient? api,
  }) : _records = records,
       _guard = guard,
       _api = api;

  final SessionRecordStore _records;
  final RoleGuard _guard;
  final ApiClient? _api;
  int _epoch = 0;
  bool _cleanupRequired = false;
  Future<void> _storageTail = Future.value();

  @override
  int get generation => _guard.generation;

  @override
  set onExpired(void Function(int generation)? callback) {
    _guard.onExpired = callback;
  }

  @override
  void invalidate() {
    _epoch++;
    _guard.invalidate();
  }

  Future<T> _serialized<T>(Future<T> Function() action) async {
    final previous = _storageTail;
    final done = Completer<void>();
    _storageTail = done.future;
    await previous;
    try {
      return await action();
    } finally {
      done.complete();
    }
  }

  Future<Either<Failure, Unit>> _clear(int epoch) async {
    try {
      await _serialized(() async {
        if (epoch == _epoch) {
          await _records.clearAccountData();
          _cleanupRequired = false;
        }
      });
      return right(unit);
    } catch (_) {
      if (epoch == _epoch) _cleanupRequired = true;
      return left(const StorageFailure());
    }
  }

  @override
  Future<Either<Failure, SessionIdentity?>> restore() async {
    final epoch = ++_epoch;
    _guard.invalidate();
    if (_cleanupRequired) {
      final cleared = await _clear(epoch);
      return cleared.match(left, (_) => right(null));
    }
    String? raw;
    try {
      raw = await _serialized(_records.readRaw);
    } catch (_) {
      return left(const StorageFailure());
    }
    if (epoch != _epoch) return left(const CancelledFailure());
    if (raw == null) return right(null);
    final record = SessionRecord.decode(raw);
    if (record == null) {
      final cleared = await _clear(epoch);
      return cleared.match(left, (_) => right(null));
    }
    final role = _role(record.role);
    _guard.beginValidation(role, record.token);
    final generation = _guard.generation;
    final result = await _me(role);
    if (epoch != _epoch || generation != _guard.generation) {
      return left(const CancelledFailure());
    }
    return result.match(
      (failure) async {
        _guard.invalidate();
        if (failure is UnauthorizedFailure) {
          final cleared = await _clear(epoch);
          return cleared.match(left, (_) => right(null));
        }
        return left(failure);
      },
      (identity) async {
        _guard.activate();
        return right(identity);
      },
    );
  }

  @override
  Future<Either<Failure, SessionIdentity>> establish(
    UserRole role,
    String token,
  ) async {
    if (token.trim().isEmpty || token.contains(RegExp(r'\s'))) {
      return left(const ValidationFailure());
    }
    final epoch = ++_epoch;
    _guard.beginValidation(role, token);
    final oldRecordCleared = await _clear(epoch);
    if (epoch != _epoch) return left(const CancelledFailure());
    if (oldRecordCleared.isLeft()) {
      _guard.invalidate();
      return left(const StorageFailure());
    }
    final generation = _guard.generation;
    final result = await _me(role);
    if (epoch != _epoch || generation != _guard.generation) {
      return left(const CancelledFailure());
    }
    return result.match(
      (failure) {
        _guard.invalidate();
        return Future.value(left(failure));
      },
      (identity) async {
        try {
          await _serialized(() async {
            if (epoch != _epoch) return;
            await _records.write(
              SessionRecord(role: _recordRole(role), token: token),
            );
          });
        } catch (_) {
          if (epoch != _epoch) return left(const CancelledFailure());
          _guard.invalidate();
          _cleanupRequired = true;
          return left(const StorageFailure());
        }
        if (epoch != _epoch || generation != _guard.generation) {
          return left(const CancelledFailure());
        }
        _guard.activate();
        return right(identity);
      },
    );
  }

  @override
  Future<Either<Failure, LogoutOutcome>> logout() async {
    final epoch = ++_epoch;
    final role = _guard.activeRole;
    _guard.beginLogout();
    var revoked = role == null;
    if (role != null && _api != null) {
      final result = await _api.execute<bool>(
        method: 'POST',
        path: '${role.name}/logout',
        decode: (body) => body is Map && body['logged_out'] == true,
      );
      revoked = result.match((_) => false, (value) => value);
    } else if (role != null) {
      revoked = false;
    }
    if (epoch != _epoch) return left(const CancelledFailure());
    _guard.invalidate();
    final cleared = await _clear(epoch);
    return cleared.match(
      left,
      (_) => right(LogoutOutcome(serverRevoked: revoked)),
    );
  }

  @override
  Future<Either<Failure, Unit>> switchRole() async {
    final epoch = ++_epoch;
    _guard.invalidate();
    return _clear(epoch);
  }

  Future<Either<Failure, SessionIdentity>> _me(UserRole role) async {
    if (_api == null) return left(const NetworkFailure());
    return _api.execute<SessionIdentity>(
      method: 'GET',
      path: '${role.name}/me',
      decode: (body) {
        if (body is! Map || body['id'] is! int || (body['id'] as int) <= 0) {
          throw const FormatException('Invalid identity');
        }
        return SessionIdentity(role: role, userId: body['id'] as int);
      },
    );
  }

  static UserRole _role(SessionRole role) => switch (role) {
    SessionRole.student => UserRole.student,
    SessionRole.patient => UserRole.patient,
  };
  static SessionRole _recordRole(UserRole role) => switch (role) {
    UserRole.student => SessionRole.student,
    UserRole.patient => SessionRole.patient,
  };
}
