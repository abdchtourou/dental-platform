import 'package:get_it/get_it.dart';

import '../../features/session/domain/session.dart';

/// One account scope at a time; future account caches live below this scope.
final class SessionScopeManager {
  SessionScopeManager(this.services);
  final GetIt services;
  bool _open = false;
  Future<void> _tail = Future.value();

  bool get isOpen => _open;

  Future<void> open(SessionIdentity identity, bool Function() isCurrent) =>
      _enqueue(() async {
        await _clearNow();
        if (!isCurrent()) return;
        services.pushNewScope(
          scopeName: 'authenticated_role',
          init: (scope) => scope.registerSingleton<SessionIdentity>(identity),
        );
        _open = true;
      });

  Future<void> _enqueue(Future<void> Function() action) {
    final result = _tail.then((_) => action());
    _tail = result.catchError((Object _) {});
    return result;
  }

  Future<void> clear() => _enqueue(_clearNow);

  Future<void> _clearNow() async {
    if (!_open) return;
    _open = false;
    await services.popScope();
  }
}
