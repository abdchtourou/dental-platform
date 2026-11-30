import 'package:dio/dio.dart';

import '../../../core/network/api_client.dart';
import '../domain/session.dart';

/// The only production owner of a Bearer token. No widget can request it.
final class RoleGuard implements ProtectedRequestPolicy {
  UserRole? _role;
  String? _token;
  int _generation = 0;
  bool _validated = false;
  bool _logoutOnly = false;
  final Set<CancelToken> _pending = {};
  void Function(int generation)? onExpired;

  int get generation => _generation;
  UserRole? get activeRole => _validated ? _role : null;

  void beginValidation(UserRole role, String token) {
    _rotate();
    _role = role;
    _token = token;
  }

  void activate() {
    if (_role == null || _token == null) throw StateError('No validation');
    _validated = true;
  }

  void beginLogout() {
    final role = _role;
    final token = _token;
    _rotate();
    _role = role;
    _token = token;
    _logoutOnly = role != null && token != null;
  }

  void invalidate() => _rotate();

  void _rotate() {
    _generation++;
    for (final token in _pending.toList()) {
      token.cancel('session changed');
    }
    _pending.clear();
    _role = null;
    _token = null;
    _validated = false;
    _logoutOnly = false;
  }

  @override
  Future<RequestAuthorization?> authorize(
    ApiRouteGroup group,
    String method,
    String path,
    CancelToken cancelToken,
  ) async {
    final role = _role;
    final token = _token;
    if (role == null || token == null || cancelToken.isCancelled) return null;
    final matches = switch (role) {
      UserRole.student => group == ApiRouteGroup.student,
      UserRole.patient => group == ApiRouteGroup.patient,
    };
    if (!matches) return null;
    final allowed =
        _validated ||
        (!_logoutOnly && method == 'GET' && path == '${role.name}/me') ||
        (_logoutOnly && method == 'POST' && path == '${role.name}/logout');
    if (!allowed) return null;
    final generation = _generation;
    _pending.add(cancelToken);
    return _Lease(
      token,
      () => generation == _generation && !cancelToken.isCancelled,
      () {
        _pending.remove(cancelToken);
      },
      () {
        if (generation != _generation || !_validated) return;
        _rotate();
        onExpired?.call(_generation);
      },
    );
  }
}

final class _Lease implements RequestAuthorization {
  _Lease(this.token, this._current, this._finish, this._unauthorized);
  @override
  final String token;
  final bool Function() _current;
  final void Function() _finish;
  final void Function() _unauthorized;
  @override
  bool get isCurrent => _current();
  @override
  void finish() => _finish();
  @override
  void unauthorized() => _unauthorized();
  @override
  String toString() => 'RequestAuthorization';
}
