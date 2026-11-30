import 'package:dental_app/core/storage/installation_id.dart';
import 'package:dental_app/core/storage/secure_store.dart';
import 'package:dental_app/core/storage/session_record.dart';
import 'package:flutter_test/flutter_test.dart';

final class MemorySecureStore implements SecureKeyValueStore {
  final values = <String, String>{};
  int reads = 0;
  int writes = 0;
  /Users/wonder/Documents/dental_app/
  @override
  Future<String?> read(String key) async {
    reads++;
    return values[key];
  }

  @override
  Future<void> write(String key, String value) async {
    writes++;
    values[key] = value;
  }

  @override
  Future<void> delete(String key) async => values.remove(key);
}

void main() {
  test('missing, corrupt and incomplete session records fail closed', () async {
    final memory = MemorySecureStore();
    final sessions = SessionRecordStore(memory);
    expect(await sessions.read(), isNull);
    await memory.write('wisal.session.v1', '{broken');
    expect(await sessions.read(), isNull);
    await memory.write('wisal.session.v1', '{"role":"student"}');
    expect(await sessions.read(), isNull);
    await memory.write('wisal.session.v1', '{"role":"admin","token":"secret"}');
    expect(await sessions.read(), isNull);
    await memory.write(
      'wisal.session.v1',
      '{"role":"student","token":"bad\\nvalue"}',
    );
    expect(await sessions.read(), isNull);
  });

  test(
    'session record round trip stores one role/token record, never prints token',
    () async {
      final memory = MemorySecureStore();
      final sessions = SessionRecordStore(memory);
      await sessions.write(
        const SessionRecord(
          role: SessionRole.student,
          token: 'sensitive-token',
        ),
      );
      final record = await sessions.read();
      expect(record?.role, SessionRole.student);
      expect(record?.token, 'sensitive-token');
      expect(memory.values.keys, ['wisal.session.v1']);
      expect(record.toString(), isNot(contains('sensitive-token')));
    },
  );

  test(
    'installation ID is random UUID v4, stable and separate from account',
    () async {
      final memory = MemorySecureStore();
      final id = InstallationId(memory);
      final first = await id.getOrCreate();
      expect(
        first,
        matches(
          RegExp(
            r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
          ),
        ),
      );
      expect(await id.getOrCreate(), first);
      expect(await InstallationId(memory).getOrCreate(), first);

      final sessions = SessionRecordStore(memory);
      await sessions.write(
        const SessionRecord(role: SessionRole.patient, token: 'private'),
      );
      await sessions.clearAccountData();
      expect(await sessions.read(), isNull);
      expect(await InstallationId(memory).getOrCreate(), first);
    },
  );

  test('concurrent initialization writes the installation ID once', () async {
    final memory = MemorySecureStore();
    var generated = 0;
    final id = InstallationId(
      memory,
      generate: () {
        generated++;
        return '123e4567-e89b-42d3-a456-426614174000';
      },
    );
    final values = await Future.wait([
      id.getOrCreate(),
      id.getOrCreate(),
      id.getOrCreate(),
    ]);
    expect(values.toSet(), {'123e4567-e89b-42d3-a456-426614174000'});
    expect(generated, 1);
    expect(memory.writes, 1);
  });
}
