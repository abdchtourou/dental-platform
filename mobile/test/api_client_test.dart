import 'dart:async';

import 'package:dental_app/core/failure/failure.dart';
import 'package:dental_app/core/network/api_client.dart';
import 'package:dental_app/core/network/api_config.dart';
import 'package:dental_app/core/network/safe_network_logger.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

import 'support/fake_http_adapter.dart';

final _config = ApiConfig.parse('http://10.0.2.2:8000/api/', isRelease: false);

Future<dynamic> _send(
  ApiClient client,
  String method,
  String path, {
  Object? data,
  Map<String, dynamic>? query,
  Map<String, dynamic>? headers,
  CancelToken? cancelToken,
}) => client.execute<Map<String, dynamic>>(
  method: method,
  path: path,
  data: data,
  queryParameters: query,
  headers: headers,
  cancelToken: cancelToken,
  decode: (body) => Map<String, dynamic>.from(body as Map),
);

final class _TestPolicy implements ProtectedRequestPolicy {
  @override
  Future<RequestAuthorization?> authorize(
    ApiRouteGroup group,
    String method,
    String path,
    CancelToken cancelToken,
  ) async => _TestAuthorization();
}

final class _TestAuthorization implements RequestAuthorization {
  @override
  String get token => 'sensitive-token';
  @override
  bool get isCurrent => true;
  @override
  void unauthorized() {}
  @override
  void finish() {}
}

void main() {
  test(
    'actual adapter sees one /api path, Accept and configured timeouts',
    () async {
      final adapter = FakeHttpAdapter((_, _) async => jsonReply('{"ok":true}'));
      final client = ApiClient(config: _config, adapter: adapter);
      final result = await _send(client, 'GET', 'app/v1/academic-years');
      expect(result.isRight(), isTrue);
      expect(adapter.requests, hasLength(1));
      final request = adapter.requests.single;
      expect(
        request.uri.toString(),
        'http://10.0.2.2:8000/api/app/v1/academic-years',
      );
      expect(request.headers['Accept'], 'application/json');
      expect(request.connectTimeout, const Duration(seconds: 10));
      expect(request.receiveTimeout, const Duration(seconds: 30));
      expect(request.followRedirects, isFalse);
    },
  );

  test(
    'absolute, duplicate /api and protected requests fail before adapter',
    () async {
      final adapter = FakeHttpAdapter((_, _) async => jsonReply('{}'));
      final client = ApiClient(config: _config, adapter: adapter);
      for (final path in [
        'https://evil.example/api/student/login',
        'api/student/login',
        'student/me',
        'app/v1/patient/doctors',
        'app/v1/bookings',
        'admin/me',
      ]) {
        final result = await _send(client, 'GET', path);
        expect(result.isLeft(), isTrue, reason: path);
      }
      expect(adapter.requests, isEmpty);
      expect(
        ApiClient.classifyRoute('GET', 'app/v1/patient/doctors'),
        ApiRouteGroup.patient,
      );
      expect(
        ApiClient.classifyRoute('GET', 'app/v1/bookings'),
        ApiRouteGroup.student,
      );
      expect(
        ApiClient.classifyRoute('GET', 'app/v1/academic-years'),
        ApiRouteGroup.publicReference,
      );
    },
  );

  test(
    'public login never accepts caller bearer/cookie and public 401 stays a value',
    () async {
      final adapter = FakeHttpAdapter(
        (_, _) async => jsonReply(
          '{"code":"invalid_credentials","message":"بيانات الدخول غير صحيحة"}',
          status: 401,
        ),
      );
      final client = ApiClient(
        config: _config,
        adapter: adapter,
        protectedPolicy: _TestPolicy(),
      );
      final blocked = await _send(
        client,
        'POST',
        'student/login',
        headers: {'Authorization': 'Bearer secret'},
      );
      expect(blocked.isLeft(), isTrue);
      expect(adapter.requests, isEmpty);
      final result = await _send(
        client,
        'POST',
        'student/login',
        data: {'password': 'secret'},
      );
      result.match(
        (failure) => expect(failure, isA<UnauthorizedFailure>()),
        (_) => fail('expected 401'),
      );
      expect(
        adapter.requests.single.headers.keys.map((e) => e.toLowerCase()),
        isNot(contains('authorization')),
      );
    },
  );

  test(
    'multipart sets boundary and upload timeout without global Content-Type',
    () async {
      final adapter = FakeHttpAdapter((_, _) async => jsonReply('{"ok":true}'));
      final client = ApiClient(
        config: _config,
        adapter: adapter,
        protectedPolicy: _TestPolicy(),
      );
      final form = FormData.fromMap({
        'document': MultipartFile.fromString('fake-file'),
      });
      final result = await _send(
        client,
        'POST',
        'app/v1/verification',
        data: form,
      );
      expect(result.isRight(), isTrue);
      final request = adapter.requests.single;
      final contentType = request.headers.entries
          .firstWhere((entry) => entry.key.toLowerCase() == 'content-type')
          .value
          .toString();
      expect(contentType, contains('multipart/form-data'));
      expect(contentType, contains('boundary='));
      expect(request.sendTimeout, const Duration(seconds: 120));
      expect(request.headers['Authorization'], 'Bearer sensitive-token');
    },
  );

  test(
    'GET retries transient adapter failures twice with injected backoff',
    () async {
      var calls = 0;
      final delays = <Duration>[];
      final adapter = FakeHttpAdapter((request, _) async {
        calls++;
        if (calls <= 2) {
          throw DioException(
            requestOptions: request,
            type: DioExceptionType.connectionError,
          );
        }
        return jsonReply('{"ok":true}');
      });
      final client = ApiClient(
        config: _config,
        adapter: adapter,
        delay: (duration) async => delays.add(duration),
      );
      expect(
        (await _send(client, 'GET', 'app/v1/academic-years')).isRight(),
        isTrue,
      );
      expect(adapter.requests, hasLength(3));
      expect(delays, [
        const Duration(milliseconds: 300),
        const Duration(milliseconds: 600),
      ]);
    },
  );

  test('retry cap, mutations, activation and 429 never retry', () async {
    final transient = FakeHttpAdapter(
      (request, _) async => throw DioException(
        requestOptions: request,
        type: DioExceptionType.connectionError,
      ),
    );
    final client = ApiClient(
      config: _config,
      adapter: transient,
      protectedPolicy: _TestPolicy(),
      delay: (_) async {},
    );
    expect(
      (await _send(client, 'GET', 'app/v1/academic-years')).isLeft(),
      isTrue,
    );
    expect(transient.requests, hasLength(3));
    expect((await _send(client, 'POST', 'student/login')).isLeft(), isTrue);
    expect(
      (await _send(client, 'POST', 'app/v1/activations')).isLeft(),
      isTrue,
    );
    expect(transient.requests, hasLength(5));
    for (final (method, path) in [
      ('PATCH', 'app/v1/tasks/1'),
      ('PUT', 'app/v1/patient/profile'),
      ('DELETE', 'app/v1/tasks/1'),
    ]) {
      expect((await _send(client, method, path)).isLeft(), isTrue);
    }
    expect(transient.requests, hasLength(8));

    final limited = FakeHttpAdapter(
      (_, _) async => jsonReply(
        '{"code":"too_many_requests","retry_after":42}',
        status: 429,
      ),
    );
    final limitedClient = ApiClient(config: _config, adapter: limited);
    final result = await _send(limitedClient, 'GET', 'app/v1/academic-years');
    result.match(
      (failure) => expect(failure, isA<RateLimitedFailure>()),
      (_) => fail('expected rate limit'),
    );
    expect(limited.requests, hasLength(1));
  });

  test('cancelled request never dispatches or retries', () async {
    final adapter = FakeHttpAdapter((_, _) async => jsonReply('{}'));
    final client = ApiClient(config: _config, adapter: adapter);
    final token = CancelToken()..cancel();
    final result = await _send(
      client,
      'GET',
      'app/v1/academic-years',
      cancelToken: token,
    );
    result.match(
      (failure) => expect(failure, isA<CancelledFailure>()),
      (_) => fail('expected cancellation'),
    );
    expect(adapter.requests, isEmpty);
  });

  test(
    'cancellation during retry backoff stops next adapter request',
    () async {
      final token = CancelToken();
      final enteredDelay = Completer<void>();
      final stalledDelay = Completer<void>();
      final adapter = FakeHttpAdapter(
        (request, _) async => throw DioException(
          requestOptions: request,
          type: DioExceptionType.connectionError,
        ),
      );
      final client = ApiClient(
        config: _config,
        adapter: adapter,
        delay: (_) async {
          enteredDelay.complete();
          await stalledDelay.future;
        },
      );
      final pending = _send(
        client,
        'GET',
        'app/v1/academic-years',
        cancelToken: token,
      );
      await enteredDelay.future;
      token.cancel();
      final result = await pending;
      result.match(
        (failure) => expect(failure, isA<CancelledFailure>()),
        (_) => fail('expected cancellation'),
      );
      expect(adapter.requests, hasLength(1));
    },
  );

  test('in-flight cancellation reaches the HTTP adapter', () async {
    final entered = Completer<void>();
    final adapter = FakeHttpAdapter((request, cancelFuture) async {
      entered.complete();
      expect(cancelFuture, isNotNull);
      await cancelFuture!;
      throw DioException(
        requestOptions: request,
        type: DioExceptionType.cancel,
      );
    });
    final token = CancelToken();
    final client = ApiClient(config: _config, adapter: adapter);
    final pending = _send(
      client,
      'GET',
      'app/v1/academic-years',
      cancelToken: token,
    );
    await entered.future;
    token.cancel();
    final result = await pending;
    result.match(
      (failure) => expect(failure, isA<CancelledFailure>()),
      (_) => fail('expected cancellation'),
    );
    expect(adapter.requests, hasLength(1));
  });

  test('HTML success and cross-origin redirect are not followed', () async {
    final html = FakeHttpAdapter(
      (_, _) async => ResponseBody.fromString(
        '<html>private</html>',
        200,
        headers: {
          Headers.contentTypeHeader: ['text/html'],
        },
      ),
    );
    final bad = await _send(
      ApiClient(config: _config, adapter: html),
      'GET',
      'app/v1/academic-years',
    );
    bad.match(
      (failure) => expect(failure, isA<UnknownFailure>()),
      (_) => fail('expected malformed response'),
    );

    final redirect = FakeHttpAdapter(
      (_, _) async => ResponseBody.fromString(
        '',
        302,
        headers: {
          'location': ['https://other.example/secret'],
        },
      ),
    );
    final redirected = await _send(
      ApiClient(config: _config, adapter: redirect),
      'GET',
      'app/v1/academic-years',
    );
    expect(redirected.isLeft(), isTrue);
    expect(redirect.requests, hasLength(1));
    expect(redirect.requests.single.followRedirects, isFalse);
  });

  test('safe logging omits secret values on error and retry', () async {
    final output = <String>[];
    var attempt = 0;
    final adapter = FakeHttpAdapter((request, _) async {
      attempt++;
      if (attempt == 1) {
        throw DioException(
          requestOptions: request,
          type: DioExceptionType.connectionError,
        );
      }
      return jsonReply(
        '{"code":"private-secret","message":"اسم حساس"}',
        status: 500,
      );
    });
    final client = ApiClient(
      config: _config,
      adapter: adapter,
      delay: (_) async {},
      logger: SafeNetworkLogger(enabled: true, write: output.add),
    );
    await _send(
      client,
      'GET',
      'app/v1/academic-years',
      query: {'phone': '0999999999', 'token': 'query-secret'},
    );
    final log = output.join('\n');
    expect(output, isNotEmpty);
    for (final secret in [
      '0999999999',
      'query-secret',
      'private-secret',
      'اسم حساس',
    ]) {
      expect(log, isNot(contains(secret)));
    }
    expect(log, contains('attempt=1'));
  });

  test(
    'protected request logging never emits token or multipart content',
    () async {
      final output = <String>[];
      final adapter = FakeHttpAdapter(
        (_, _) async => jsonReply(
          '{"code":"CODE_INVALID","message":"اسم مريض حساس"}',
          status: 422,
        ),
      );
      final client = ApiClient(
        config: _config,
        adapter: adapter,
        protectedPolicy: _TestPolicy(),
        logger: SafeNetworkLogger(enabled: true, write: output.add),
      );
      await _send(
        client,
        'POST',
        'app/v1/verification',
        data: FormData.fromMap({
          'document': MultipartFile.fromString('private-document-bytes'),
          'password': 'private-password',
        }),
      );
      final log = output.join('\n');
      expect(output, isNotEmpty);
      for (final secret in [
        'sensitive-token',
        'private-document-bytes',
        'private-password',
        'CODE_INVALID',
        'اسم مريض حساس',
      ]) {
        expect(log, isNot(contains(secret)));
      }
    },
  );
}
