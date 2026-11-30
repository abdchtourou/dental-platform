import 'dart:convert';

import 'secure_store.dart';

enum SessionRole { student, patient }

/// Data shape only. M0-D owns restore, authentication, and logout workflows.
final class SessionRecord {
  const SessionRecord({required this.role, required this.token});

  final SessionRole role;
  final String token;

  String encode() => jsonEncode({'role': role.name, 'token': token});

  static SessionRecord? decode(String? encoded) {
    if (encoded == null) return null;
    try {
      final value = jsonDecode(encoded);
      if (value is! Map) return null;
      final role = switch (value['role']) {
        'student' => SessionRole.student,
        'patient' => SessionRole.patient,
        _ => null,
      };
      final token = value['token'];
      if (role == null ||
          token is! String ||
          token.trim().isEmpty ||
          token.contains(RegExp(r'\s'))) {
        return null;
      }
      return SessionRecord(role: role, token: token);
    } catch (_) {
      return null;
    }
  }

  @override
  String toString() => 'SessionRecord';
}

final class SessionRecordStore {
  const SessionRecordStore(this._store);

  static const _key = 'wisal.session.v1';
  final SecureKeyValueStore _store;

  Future<SessionRecord?> read() async =>
      SessionRecord.decode(await _store.read(_key));

  /// Retains the distinction between no record and a malformed record.
  Future<String?> readRaw() => _store.read(_key);

  Future<void> write(SessionRecord record) {
    if (record.token.trim().isEmpty || record.token.contains(RegExp(r'\s'))) {
      throw const FormatException('Invalid session token');
    }
    return _store.write(_key, record.encode());
  }

  /// Removes account data only. Never touches the installation identity.
  Future<void> clearAccountData() => _store.delete(_key);
}
