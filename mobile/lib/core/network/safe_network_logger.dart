import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';

/// All output is built from fixed categories. No URL, query, headers or body.
final class SafeNetworkLogger extends Interceptor {
  SafeNetworkLogger({required this.enabled, required this.write});

  final bool enabled;
  final void Function(String) write;

  void _emit(
    RequestOptions request,
    String phase, {
    int? status,
    String? category,
  }) {
    if (!enabled || kReleaseMode) return;
    final method =
        const {
          'GET',
          'POST',
          'PUT',
          'PATCH',
          'DELETE',
        }.contains(request.method.toUpperCase())
        ? request.method.toUpperCase()
        : 'OTHER';
    final route = switch (request.extra['safe_route']) {
      'public_student' => 'public_student',
      'public_patient' => 'public_patient',
      'public_reference' => 'public_reference',
      'student' => 'student',
      'patient' => 'patient',
      _ => 'unclassified',
    };
    final attempt = request.extra['retry_attempt'] is int
        ? request.extra['retry_attempt'] as int
        : 0;
    final started = request.extra['started_at'];
    final elapsed = started is DateTime
        ? DateTime.now().difference(started).inMilliseconds.clamp(0, 3600000)
        : 0;
    final safeCategory =
        const {
          'network',
          'timeout',
          'cancelled',
          'http',
          'blocked',
          'unknown',
        }.contains(category)
        ? category
        : 'unknown';
    write(
      'api phase=$phase method=$method route=$route status=${status ?? 0} ms=$elapsed attempt=$attempt category=$safeCategory',
    );
  }

  @override
  void onRequest(RequestOptions options, RequestInterceptorHandler handler) {
    options.extra['started_at'] = DateTime.now();
    _emit(options, 'request');
    handler.next(options);
  }

  @override
  void onResponse(Response response, ResponseInterceptorHandler handler) {
    _emit(response.requestOptions, 'response', status: response.statusCode);
    handler.next(response);
  }

  @override
  void onError(DioException err, ErrorInterceptorHandler handler) {
    final category = switch (err.type) {
      DioExceptionType.connectionError => 'network',
      DioExceptionType.connectionTimeout ||
      DioExceptionType.sendTimeout ||
      DioExceptionType.receiveTimeout => 'timeout',
      DioExceptionType.cancel => 'cancelled',
      DioExceptionType.badResponse => 'http',
      _ => 'unknown',
    };
    _emit(
      err.requestOptions,
      'error',
      status: err.response?.statusCode,
      category: category,
    );
    handler.next(err);
  }
}
