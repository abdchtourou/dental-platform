import 'package:uuid/uuid.dart';

import 'secure_store.dart';

/// Random installation ID for backend card activation; not a hardware ID.
final class InstallationId {
  InstallationId(this._store, {String Function()? generate})
    : _generate = generate ?? const Uuid().v4;

  static const _key = 'wisal.installation_id.v1';
  static final _uuidV4 = RegExp(
    r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
    caseSensitive: false,
  );

  final SecureKeyValueStore _store;
  final String Function() _generate;
  Future<String>? _pending;
  String? _cached;

  Future<String> getOrCreate() {
    if (_cached case final value?) return Future.value(value);
    if (_pending case final pending?) return pending;
    final pending = _loadOrCreate();
    _pending = pending;
    return pending.whenComplete(() => _pending = null);
  }

  Future<String> _loadOrCreate() async {
    final stored = await _store.read(_key);
    if (stored != null && _uuidV4.hasMatch(stored)) {
      _cached = stored;
      return stored;
    }
    final generated = _generate();
    if (!_uuidV4.hasMatch(generated)) {
      throw const FormatException(
        'Installation ID generator must return UUID v4',
      );
    }
    await _store.write(_key, generated);
    _cached = generated;
    return generated;
  }
}
