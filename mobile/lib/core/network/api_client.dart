import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:fpdart/fpdart.dart';

import '../failure/failure.dart';
import 'api_config.dart';
import 'api_error_mapper.dart';
import 'retry_policy.dart';
import 'safe_network_logger.dart';

enum ApiRouteGroup {
  publicStudent,
  publicPatient,
  publicReference,
  student,
  patient,
  unsupported,
}

/// A request lease binds credentials to one session generation.
abstract interface class RequestAuthorization {
  String get token;
  bool get isCurrent;
  void unauthorized();
  void finish();
}

abstract interface class ProtectedRequestPolicy {
  Future<RequestAuthorization?> authorize(
    ApiRouteGroup group,
    String method,
    String path,
    CancelToken cancelToken,
  );
}

typedef RetryDelay = Future<void> Function(Duration duration);

final class ApiClient {
  ApiClient({
    required ApiConfig config,
    HttpClientAdapter? adapter,
    ProtectedRequestPolicy? protectedPolicy,
    RetryPolicy retryPolicy = const RetryPolicy(),
    RetryDelay? delay,
    SafeNetworkLogger? logger,
  }) : _config = config,
       _retryPolicy = retryPolicy,
       _delay = delay ?? Future<void>.delayed {
    _dio = Dio(
      BaseOptions(
        baseUrl: config.baseUri.toString(),
        connectTimeout: const Duration(seconds: 10),
        receiveTimeout: const Duration(seconds: 30),
        headers: const {'Accept': 'application/json'},
        responseType: ResponseType.json,
        followRedirects: false,
        maxRedirects: 0,
      ),
    );
    if (adapter != null) _dio.httpClientAdapter = adapter;
    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          try {
            final path = _config.endpoint(options.path);
            final group = classifyRoute(options.method, path);
            if (group == ApiRouteGroup.unsupported ||
                _hasForbiddenHeader(options.headers) ||
                options.baseUrl != _config.baseUri.toString()) {
              throw const RequestBlocked();
            }
            options.followRedirects = false;
            options.maxRedirects = 0;
            options.headers['Accept'] = 'application/json';
            options.extra['safe_route'] = switch (group) {
              ApiRouteGroup.publicStudent => 'public_student',
              ApiRouteGroup.publicPatient => 'public_patient',
              ApiRouteGroup.publicReference => 'public_reference',
              ApiRouteGroup.student => 'student',
              ApiRouteGroup.patient => 'patient',
              ApiRouteGroup.unsupported => 'unclassified',
            };
            if (group == ApiRouteGroup.student ||
                group == ApiRouteGroup.patient) {
              final lease = await protectedPolicy?.authorize(
                group,
                options.method,
                path,
                options.cancelToken!,
              );
              if (lease == null ||
                  !lease.isCurrent ||
                  lease.token.isEmpty ||
                  lease.token.contains(RegExp(r'\s'))) {
                throw const RequestBlocked();
              }
              options.extra['authorization_lease'] = lease;
              options.headers['Authorization'] = 'Bearer ${lease.token}';
            }
            handler.next(options);
          } catch (_) {
            handler.reject(
              DioException(
                requestOptions: options,
                type: DioExceptionType.unknown,
                error: const RequestBlocked(),
              ),
            );
          }
        },
      ),
    );
    _dio.interceptors.add(
      logger ?? SafeNetworkLogger(enabled: !kReleaseMode, write: debugPrint),
    );
  }

  final ApiConfig _config;
  final RetryPolicy _retryPolicy;
  final RetryDelay _delay;
  late final Dio _dio;

  static ApiRouteGroup classifyRoute(String method, String path) {
    final verb = method.toUpperCase();
    final route = '$verb $path';
    if (verb == 'GET' && path == 'app/v1/academic-years') {
      return ApiRouteGroup.publicReference;
    }
    if (verb == 'POST' &&
        (path == 'student/login' || path == 'student/register')) {
      return ApiRouteGroup.publicStudent;
    }
    if (verb == 'POST' &&
        (path == 'patient/login' || path == 'patient/register')) {
      return ApiRouteGroup.publicPatient;
    }
    const studentExact = {
      'GET student/me',
      'POST student/logout',
      'POST student/logout-all',
      'GET app/v1/verification',
      'POST app/v1/verification',
      'POST app/v1/activations',
      'GET app/v1/subscriptions',
      'GET app/v1/courses/available',
      'GET app/v1/bookings',
    };
    const patientExact = {
      'GET patient/me',
      'POST patient/logout',
      'POST patient/logout-all',
      'GET app/v1/patient/medical-conditions',
      'GET app/v1/patient/profile',
      'PUT app/v1/patient/profile',
      'GET app/v1/patient/filters',
      'GET app/v1/patient/doctors',
      'GET app/v1/patient/bookings',
      'POST app/v1/patient/bookings',
    };
    if (studentExact.contains(route)) return ApiRouteGroup.student;
    if (patientExact.contains(route)) return ApiRouteGroup.patient;
    const studentPatterns = <(String, String)>[
      ('GET', r'^app/v1/subscriptions/[1-9][0-9]*$'),
      ('POST', r'^app/v1/subscriptions/[1-9][0-9]*/course$'),
      ('POST', r'^app/v1/subscriptions/[1-9][0-9]*/tasks$'),
      ('PATCH', r'^app/v1/tasks/[1-9][0-9]*$'),
      ('DELETE', r'^app/v1/tasks/[1-9][0-9]*$'),
      ('POST', r'^app/v1/tasks/[1-9][0-9]*/images$'),
      ('DELETE', r'^app/v1/tasks/[1-9][0-9]*/images/[1-9][0-9]*$'),
      (
        'POST',
        r'^app/v1/bookings/[1-9][0-9]*/(accept|reject|cancel|complete)$',
      ),
    ];
    const patientPatterns = <(String, String)>[
      ('GET', r'^app/v1/patient/doctors/[1-9][0-9]*$'),
      ('GET', r'^app/v1/patient/bookings/[1-9][0-9]*$'),
      ('POST', r'^app/v1/patient/bookings/[1-9][0-9]*/(cancel|report)$'),
    ];
    if (studentPatterns.any(
      (entry) => entry.$1 == verb && RegExp(entry.$2).hasMatch(path),
    )) {
      return ApiRouteGroup.student;
    }
    if (patientPatterns.any(
      (entry) => entry.$1 == verb && RegExp(entry.$2).hasMatch(path),
    )) {
      return ApiRouteGroup.patient;
    }
    return ApiRouteGroup.unsupported;
  }

  static bool _hasForbiddenHeader(Map<String, dynamic> headers) =>
      headers.keys.any((key) {
        final name = key.toLowerCase();
        return name == 'authorization' ||
            name == 'cookie' ||
            name == 'proxy-authorization' ||
            name == 'host';
      });

  /// Application/data boundary: decoder maps JSON to an entity or DTO. No Dio
  /// object appears in the returned Either, so domain code stays transport-free.
  Future<Either<Failure, T>> execute<T>({
    required String method,
    required String path,
    required T Function(Object?) decode,
    Object? data,
    Map<String, dynamic>? queryParameters,
    Map<String, dynamic>? headers,
    CancelToken? cancelToken,
  }) async {
    final requestCancelToken = cancelToken ?? CancelToken();
    var retries = 0;
    while (true) {
      if (requestCancelToken.isCancelled) {
        return left(const CancelledFailure());
      }
      RequestAuthorization? lease;
      try {
        final response = await _dio.request<Object?>(
          path,
          data: data,
          queryParameters: queryParameters,
          cancelToken: requestCancelToken,
          options: Options(
            method: method,
            headers: headers,
            sendTimeout: data is FormData ? const Duration(seconds: 120) : null,
            extra: {'retry_attempt': retries},
          ),
        );
        lease =
            response.requestOptions.extra['authorization_lease']
                as RequestAuthorization?;
        if (lease != null && !lease.isCurrent) {
          return left(const CancelledFailure());
        }
        Object? body = response.data;
        if (body is String) {
          try {
            body = jsonDecode(body);
          } catch (_) {
            return left(const UnknownFailure());
          }
        }
        if (body is! Map && body is! List) return left(const UnknownFailure());
        try {
          final value = decode(body);
          return lease != null && !lease.isCurrent
              ? left(const CancelledFailure())
              : right(value);
        } catch (_) {
          return left(const UnknownFailure());
        }
      } on DioException catch (error) {
        lease =
            error.requestOptions.extra['authorization_lease']
                as RequestAuthorization?;
        if (lease != null && !lease.isCurrent) {
          return left(const CancelledFailure());
        }
        if (lease != null && error.response?.statusCode == 401) {
          lease.unauthorized();
        }
        if (_retryPolicy.shouldRetry(
          method: method,
          body: data,
          error: error,
          retries: retries,
          cancelToken: requestCancelToken,
        )) {
          retries++;
          await Future.any<void>([
            _delay(_retryPolicy.delayFor(retries)),
            requestCancelToken.whenCancel.then((_) {}),
          ]);
          continue;
        }
        return left(ApiErrorMapper.fromDio(error));
      } catch (_) {
        return left(const UnknownFailure());
      } finally {
        lease?.finish();
      }
    }
  }
}
