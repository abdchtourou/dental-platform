import 'dart:async';

import 'package:dental_app/core/failure/failure.dart';
import 'package:dental_app/core/network/api_client.dart';
import 'package:dental_app/core/network/api_config.dart';
import 'package:dental_app/core/storage/installation_id.dart';
import 'package:dental_app/core/storage/secure_store.dart';
import 'package:dental_app/core/storage/session_record.dart';
import 'package:dental_app/features/session/data/role_guard.dart';
import 'package:dental_app/features/session/data/session_repository_impl.dart';
import 'package:dental_app/features/session/domain/session.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_http_adapter.dart';
import 'support/memory_secure_store.dart';

final config = ApiConfig.parse('http://10.0.2.2:8000/api/', isRelease: false);

final class Fixture {
  Fixture(this.reply) {
    api = ApiClient(
      config: config,
      adapter: adapter,
      protectedPolicy: guard,
      delay: (_) async {},
    );
    repository = SessionRepositoryImpl(
      records: records,
      guard: guard,
      api: api,
    );
  }
  final AdapterReply reply;
  final MemorySecureStore store = MemorySecureStore();
  final RoleGuard guard = RoleGuard();
  late final SessionRecordStore records = SessionRecordStore(store);
  late final FakeHttpAdapter adapter = FakeHttpAdapter(reply);
  late final ApiClient api;
  late final SessionRepositoryImpl repository;
}

void main() {
  test('missing, malformed and failed secure storage stay distinct', () async {
    final fixture = Fixture((_, _) async => jsonReply('{"id":7}'));
    expect(
      (await fixture.repository.restore()).match(
        (_) => false,
        (v) => v == null,
      ),
      isTrue,
    );
    fixture.store.values['wisal.session.v1'] = '{bad';
    expect((await fixture.repository.restore()).isRight(), isTrue);
    expect(fixture.store.values.containsKey('wisal.session.v1'), isFalse);
    fixture.store.failRead = true;
    final failure = await fixture.repository.restore();
    failure.match(
      (f) => expect(f, isA<StorageFailure>()),
      (_) => fail('storage error expected'),
    );
    expect(fixture.adapter.requests, isEmpty);
  });

  for (final role in [UserRole.student, UserRole.patient]) {
    test('valid $role record validates only its own me endpoint', () async {
      final fixture = Fixture((_, _) async => jsonReply('{"id":7}'));
      await fixture.records.write(
        SessionRecord(
          role: role == UserRole.student
              ? SessionRole.student
              : SessionRole.patient,
          token: 'private-token',
        ),
      );
      final result = await fixture.repository.restore();
      result.match((_) => fail('valid session expected'), (identity) {
        expect(identity!.role, role);
        expect(identity.userId, 7);
        expect(identity.toString(), isNot(contains('private-token')));
      });
      expect(fixture.adapter.requests.single.uri.path, '/api/${role.name}/me');
      expect(
        fixture.adapter.requests.single.headers['Authorization'],
        'Bearer private-token',
      );
      expect(fixture.guard.activeRole, role);
    });
  }

  test('expired token clears record; outage and 403 preserve it', () async {
    for (final status in [401, 403, 503]) {
      final fixture = Fixture((_, _) async => jsonReply('{}', status: status));
      await fixture.records.write(
        const SessionRecord(role: SessionRole.student, token: 'private'),
      );
      final result = await fixture.repository.restore();
      if (status == 401) {
        expect(result.isRight(), isTrue);
        expect(fixture.store.values.containsKey('wisal.session.v1'), isFalse);
      } else {
        expect(result.isLeft(), isTrue);
        expect(fixture.store.values.containsKey('wisal.session.v1'), isTrue);
      }
      expect(fixture.guard.activeRole, isNull);
    }
  });

  test(
    'logout ends feature access, clears account and preserves installation ID',
    () async {
      final fixture = Fixture(
        (request, _) async => request.uri.path.endsWith('/logout')
            ? jsonReply('{"logged_out":true,"revoked_tokens":1}')
            : jsonReply('{"id":7}'),
      );
      final installation = InstallationId(fixture.store);
      final installationId = await installation.getOrCreate();
      expect(
        (await fixture.repository.establish(
          UserRole.student,
          'private',
        )).isRight(),
        isTrue,
      );
      final result = await fixture.repository.logout();
      result.match(
        (_) => fail('logout expected'),
        (outcome) => expect(outcome.serverRevoked, isTrue),
      );
      expect(fixture.store.values.containsKey('wisal.session.v1'), isFalse);
      expect(await installation.getOrCreate(), installationId);
      expect(fixture.guard.activeRole, isNull);
      expect(fixture.adapter.requests.last.uri.path, '/api/student/logout');
    },
  );

  test(
    'failed server revocation is reported; failed local deletion fails closed',
    () async {
      final fixture = Fixture(
        (request, _) async => request.uri.path.endsWith('/logout')
            ? jsonReply('{}', status: 503)
            : jsonReply('{"id":7}'),
      );
      await fixture.repository.establish(UserRole.student, 'private');
      final outcome = await fixture.repository.logout();
      outcome.match(
        (_) => fail('local logout expected'),
        (value) => expect(value.serverRevoked, isFalse),
      );
      await fixture.repository.establish(UserRole.student, 'private');
      fixture.store.failDelete = true;
      final failure = await fixture.repository.logout();
      failure.match(
        (f) => expect(f, isA<StorageFailure>()),
        (_) => fail('cleanup failure expected'),
      );
      expect(fixture.guard.activeRole, isNull);
    },
  );

  test(
    'wrong role, unknown paths and public credentials fail before adapter',
    () async {
      final fixture = Fixture((_, _) async => jsonReply('{"id":7}'));
      await fixture.repository.establish(UserRole.student, 'student-secret');
      fixture.adapter.requests.clear();
      for (final (method, path) in [
        ('GET', 'patient/me'),
        ('GET', 'app/v1/patient/doctors'),
        ('POST', 'app/v1/patient/bookings'),
        ('GET', 'app/v1/unlisted'),
        ('GET', 'app/v1/tasks/1'),
        ('POST', 'app/v1/bookings/abc/accept'),
      ]) {
        final result = await fixture.api.execute<Object?>(
          method: method,
          path: path,
          decode: (v) => v,
        );
        expect(result.isLeft(), isTrue, reason: '$method $path');
      }
      expect(fixture.adapter.requests, isEmpty);
      final public = await fixture.api.execute<Object?>(
        method: 'GET',
        path: 'app/v1/academic-years',
        decode: (v) => v,
      );
      expect(public.isRight(), isTrue);
      expect(
        fixture.adapter.requests.single.headers.keys.map(
          (e) => e.toLowerCase(),
        ),
        isNot(contains('authorization')),
      );
    },
  );

  test('stale protected 401 cannot expire a new session', () async {
    final delayed = Completer<ResponseBody>();
    final fixture = Fixture((request, _) async {
      if (request.uri.path == '/api/student/me') return jsonReply('{"id":7}');
      if (request.uri.path == '/api/app/v1/bookings') return delayed.future;
      return jsonReply('{}');
    });
    await fixture.repository.establish(UserRole.student, 'old-token');
    var expired = 0;
    fixture.repository.onExpired = (_) => expired++;
    final pending = fixture.api.execute<Object?>(
      method: 'GET',
      path: 'app/v1/bookings',
      decode: (v) => v,
    );
    await Future<void>.delayed(Duration.zero);
    fixture.repository.invalidate();
    await fixture.repository.establish(UserRole.student, 'new-token');
    delayed.complete(jsonReply('{}', status: 401));
    expect((await pending).isLeft(), isTrue);
    expect(fixture.guard.activeRole, UserRole.student);
    expect(expired, 0);
  });

  test(
    'current protected 401 expires once; public 401 never expires',
    () async {
      final fixture = Fixture((request, _) async {
        if (request.uri.path == '/api/student/me') return jsonReply('{"id":7}');
        return jsonReply('{}', status: 401);
      });
      await fixture.repository.establish(UserRole.student, 'private');
      var expired = 0;
      fixture.repository.onExpired = (_) => expired++;
      final public = await fixture.api.execute<Object?>(
        method: 'POST',
        path: 'student/login',
        decode: (v) => v,
      );
      expect(public.isLeft(), isTrue);
      expect(expired, 0);
      await fixture.api.execute<Object?>(
        method: 'GET',
        path: 'app/v1/bookings',
        decode: (v) => v,
      );
      expect(expired, 1);
      expect(fixture.guard.activeRole, isNull);
    },
  );

  test(
    'logout cancels in-flight authenticated request before adapter completion',
    () async {
      final delayed = Completer<ResponseBody>();
      final bookingStarted = Completer<void>();
      final fixture = Fixture((request, _) async {
        if (request.uri.path == '/api/student/me') return jsonReply('{"id":7}');
        if (request.uri.path == '/api/app/v1/bookings') {
          bookingStarted.complete();
          return delayed.future;
        }
        return jsonReply('{"logged_out":true}');
      });
      await fixture.repository.establish(UserRole.student, 'private');
      final pending = fixture.api.execute<Object?>(
        method: 'GET',
        path: 'app/v1/bookings',
        decode: (v) => v,
      );
      await bookingStarted.future;
      final result = await fixture.repository.logout();
      expect(result.isRight(), isTrue);
      delayed.complete(jsonReply('{"stale":true}'));
      (await pending).match(
        (failure) => expect(failure, isA<CancelledFailure>()),
        (_) => fail('late success must be hidden'),
      );
      expect(fixture.guard.activeRole, isNull);
    },
  );

  test(
    'write failure stays locked until old credential cleanup succeeds',
    () async {
      final fixture = Fixture((_, _) async => jsonReply('{"id":7}'));
      fixture.store.failWrite = true;
      final result = await fixture.repository.establish(
        UserRole.student,
        'private',
      );
      result.match(
        (failure) => expect(failure, isA<StorageFailure>()),
        (_) => fail('write failure expected'),
      );
      expect(fixture.guard.activeRole, isNull);
      fixture.store.failWrite = false;
      fixture.store.failDelete = true;
      final blocked = await fixture.repository.restore();
      blocked.match(
        (failure) => expect(failure, isA<StorageFailure>()),
        (_) => fail('cleanup failure expected'),
      );
      fixture.store.failDelete = false;
      expect((await fixture.repository.restore()).isRight(), isTrue);
      expect(fixture.guard.activeRole, isNull);
    },
  );

  test(
    'failed deletion after logout blocks restoration until cleanup recovers',
    () async {
      final fixture = Fixture(
        (request, _) async => request.uri.path.endsWith('/logout')
            ? jsonReply('{"logged_out":true}')
            : jsonReply('{"id":7}'),
      );
      await fixture.repository.establish(UserRole.patient, 'private');
      fixture.store.failDelete = true;
      final logout = await fixture.repository.logout();
      logout.match(
        (failure) => expect(failure, isA<StorageFailure>()),
        (_) => fail('cleanup failure expected'),
      );
      expect(fixture.guard.activeRole, isNull);
      expect((await fixture.repository.restore()).isLeft(), isTrue);
      fixture.store.failDelete = false;
      final recovered = await fixture.repository.restore();
      recovered.match(
        (_) => fail('cleanup should succeed'),
        (identity) => expect(identity, isNull),
      );
      expect(fixture.store.values.containsKey('wisal.session.v1'), isFalse);
    },
  );

  test(
    'both role tokens are isolated and all public endpoints are bearer-free',
    () async {
      for (final role in [UserRole.student, UserRole.patient]) {
        final fixture = Fixture(
          (request, _) async => request.uri.path.endsWith('/me')
              ? jsonReply('{"id":7}')
              : jsonReply('{}'),
        );
        await fixture.repository.establish(role, 'private');
        fixture.adapter.requests.clear();
        final opposite = role == UserRole.student ? 'patient' : 'student';
        final denied = await fixture.api.execute<Object?>(
          method: 'GET',
          path: '$opposite/me',
          decode: (v) => v,
        );
        expect(denied.isLeft(), isTrue);
        for (final (method, path) in [
          ('POST', 'student/login'),
          ('POST', 'student/register'),
          ('POST', 'patient/login'),
          ('POST', 'patient/register'),
          ('GET', 'app/v1/academic-years'),
        ]) {
          expect(
            (await fixture.api.execute<Object?>(
              method: method,
              path: path,
              decode: (v) => v,
            )).isRight(),
            isTrue,
          );
        }
        expect(fixture.adapter.requests, hasLength(5));
        for (final request in fixture.adapter.requests) {
          expect(
            request.headers.keys.map((e) => e.toLowerCase()),
            isNot(contains('authorization')),
          );
        }
        final external = await fixture.api.execute<Object?>(
          method: 'GET',
          path: 'https://other.invalid/api/student/me',
          decode: (v) => v,
        );
        expect(external.isLeft(), isTrue);
        expect(fixture.adapter.requests, hasLength(5));
      }
    },
  );

  test('parallel protected 401 responses expire one generation once', () async {
    final responses = [Completer<ResponseBody>(), Completer<ResponseBody>()];
    final bothStarted = Completer<void>();
    var started = 0;
    final fixture = Fixture((request, _) async {
      if (request.uri.path == '/api/student/me') return jsonReply('{"id":7}');
      final current = started++;
      if (started == 2) bothStarted.complete();
      return responses[current].future;
    });
    await fixture.repository.establish(UserRole.student, 'private');
    var expired = 0;
    fixture.repository.onExpired = (_) => expired++;
    final one = fixture.api.execute<Object?>(
      method: 'GET',
      path: 'app/v1/bookings',
      decode: (v) => v,
    );
    final two = fixture.api.execute<Object?>(
      method: 'GET',
      path: 'app/v1/subscriptions',
      decode: (v) => v,
    );
    await bothStarted.future;
    for (final response in responses) {
      response.complete(jsonReply('{}', status: 401));
    }
    await Future.wait([one, two]);
    expect(expired, 1);
    expect(fixture.guard.activeRole, isNull);
  });

  test(
    'restoration credential authorizes only matching me until validation',
    () async {
      final meResponse = Completer<ResponseBody>();
      final meStarted = Completer<void>();
      final fixture = Fixture((request, _) async {
        if (request.uri.path == '/api/student/me') {
          meStarted.complete();
          return meResponse.future;
        }
        return jsonReply('{}');
      });
      await fixture.records.write(
        const SessionRecord(role: SessionRole.student, token: 'private'),
      );
      final restoring = fixture.repository.restore();
      await meStarted.future;
      final blocked = await fixture.api.execute<Object?>(
        method: 'GET',
        path: 'app/v1/bookings',
        decode: (v) => v,
      );
      expect(blocked.isLeft(), isTrue);
      expect(fixture.adapter.requests, hasLength(1));
      meResponse.complete(jsonReply('{"id":7}'));
      expect((await restoring).isRight(), isTrue);
      expect(
        (await fixture.api.execute<Object?>(
          method: 'GET',
          path: 'app/v1/bookings',
          decode: (v) => v,
        )).isRight(),
        isTrue,
      );
    },
  );

  test('logout cancels authenticated retry before another HTTP call', () async {
    final waiting = Completer<void>();
    final neverDelay = Completer<void>();
    final store = MemorySecureStore();
    final guard = RoleGuard();
    var bookingCalls = 0;
    final adapter = FakeHttpAdapter((request, _) async {
      if (request.uri.path == '/api/student/me') return jsonReply('{"id":7}');
      if (request.uri.path.endsWith('/logout')) {
        return jsonReply('{"logged_out":true}');
      }
      bookingCalls++;
      throw DioException(
        requestOptions: request,
        type: DioExceptionType.connectionError,
      );
    });
    final api = ApiClient(
      config: config,
      adapter: adapter,
      protectedPolicy: guard,
      delay: (_) {
        waiting.complete();
        return neverDelay.future;
      },
    );
    final repository = SessionRepositoryImpl(
      records: SessionRecordStore(store),
      guard: guard,
      api: api,
    );
    await repository.establish(UserRole.student, 'private');
    final pending = api.execute<Object?>(
      method: 'GET',
      path: 'app/v1/bookings',
      decode: (v) => v,
    );
    await waiting.future;
    await repository.logout();
    (await pending).match(
      (failure) => expect(failure, isA<CancelledFailure>()),
      (_) => fail('cancel expected'),
    );
    expect(bookingCalls, 1);
  });

  test(
    'stale failed write cannot invalidate a newer patient session',
    () async {
      final store = _DelayedFirstWriteStore();
      final guard = RoleGuard();
      final adapter = FakeHttpAdapter((_, _) async => jsonReply('{"id":7}'));
      final api = ApiClient(
        config: config,
        adapter: adapter,
        protectedPolicy: guard,
      );
      final repository = SessionRepositoryImpl(
        records: SessionRecordStore(store),
        guard: guard,
        api: api,
      );
      final old = repository.establish(UserRole.student, 'old-token');
      await store.firstWriteStarted.future;
      final current = repository.establish(UserRole.patient, 'new-token');
      store.releaseFirstWrite.complete();
      (await old).match(
        (failure) => expect(failure, isA<CancelledFailure>()),
        (_) => fail('old write must be ignored'),
      );
      final latest = await current;
      latest.match(
        (_) => fail('patient session expected'),
        (identity) => expect(identity.role, UserRole.patient),
      );
      expect(guard.activeRole, UserRole.patient);
      expect((await SessionRecordStore(store).read())?.token, 'new-token');
    },
  );
}

final class _DelayedFirstWriteStore implements SecureKeyValueStore {
  final Map<String, String> values = {};
  final firstWriteStarted = Completer<void>();
  final releaseFirstWrite = Completer<void>();
  bool _first = true;
  @override
  Future<String?> read(String key) async => values[key];
  @override
  Future<void> delete(String key) async => values.remove(key);
  @override
  Future<void> write(String key, String value) async {
    if (_first) {
      _first = false;
      firstWriteStarted.complete();
      await releaseFirstWrite.future;
      throw StateError('stale write failed');
    }
    values[key] = value;
  }
}
