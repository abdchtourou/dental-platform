import 'package:dio/dio.dart';

import '../failure/failure.dart';

/// Transport errors become domain-safe values here, before reaching a repository.
abstract final class ApiErrorMapper {
  static Failure fromDio(DioException error) {
    if (error.error is RequestBlocked) {
      return const ForbiddenFailure(code: 'client_request_blocked');
    }
    switch (error.type) {
      case DioExceptionType.cancel:
        return const CancelledFailure();
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
      case DioExceptionType.transformTimeout:
        return const TimeoutFailure();
      case DioExceptionType.connectionError:
        return const NetworkFailure();
      case DioExceptionType.badCertificate:
        return const NetworkFailure();
      case DioExceptionType.badResponse:
        return _fromResponse(error.response);
      case DioExceptionType.unknown:
        return error.response == null
            ? const UnknownFailure()
            : _fromResponse(error.response);
    }
  }

  static Failure _fromResponse(Response<dynamic>? response) {
    final status = response?.statusCode;
    final body = response?.data;
    final map = body is Map ? body : const <Object?, Object?>{};
    final code = _rawCode(map['code']);
    final message = _arabicMessage(map['message']);
    final field = _plainString(map['field'], maxLength: 128);
    final errors = _fieldErrors(map['errors']);
    final context = _safeContext(map);
    final retryAfter = _retryAfter(map['retry_after'], _retryHeader(response));
    switch (status) {
      case 401:
        return UnauthorizedFailure(
          statusCode: status,
          code: code,
          message: message ?? FailureMessages.unauthorized,
        );
      case 403:
        return ForbiddenFailure(
          statusCode: status,
          code: code,
          message: message ?? FailureMessages.forbidden,
        );
      case 404:
        return NotFoundFailure(
          statusCode: status,
          code: code,
          message: message ?? FailureMessages.notFound,
        );
      case 409:
        return ConflictFailure(
          statusCode: status,
          code: code,
          message: message ?? FailureMessages.conflict,
          context: context,
        );
      case 422:
        if (code == 'validation_failed' || errors.isNotEmpty || field != null) {
          return ValidationFailure(
            statusCode: status,
            code: code,
            message: message ?? FailureMessages.validation,
            field: field,
            fieldErrors: errors,
          );
        }
        return BusinessFailure(
          statusCode: status,
          code: code,
          message: message ?? FailureMessages.business,
          context: context,
        );
      case 423:
        return LockedFailure(
          statusCode: status,
          code: code,
          message: message ?? FailureMessages.locked,
          retryAfter: retryAfter,
          context: context,
        );
      case 429:
        return RateLimitedFailure(
          statusCode: status,
          code: code,
          message: message ?? FailureMessages.rateLimited,
          retryAfter: retryAfter,
        );
      default:
        if (status != null && status >= 500) {
          return ServerFailure(
            statusCode: status,
            code: code,
            message: message ?? FailureMessages.server,
          );
        }
        return UnknownFailure(
          statusCode: status,
          code: code,
          message: message ?? FailureMessages.unknown,
        );
    }
  }

  static String? _plainString(Object? value, {required int maxLength}) {
    if (value is! String) return null;
    final trimmed = value.trim();
    if (trimmed.isEmpty ||
        trimmed.length > maxLength ||
        trimmed.contains(RegExp(r'[\x00-\x1f<>]'))) {
      return null;
    }
    return trimmed;
  }

  static String? _rawCode(Object? value) {
    if (value is! String ||
        value.trim().isEmpty ||
        value.length > 128 ||
        value.contains(RegExp(r'[\x00-\x1f<>]'))) {
      return null;
    }
    return value;
  }

  static String? _arabicMessage(Object? value) {
    final text = _plainString(value, maxLength: 500);
    return text != null && RegExp(r'[\u0600-\u06FF]').hasMatch(text)
        ? text
        : null;
  }

  static Map<String, List<String>> _fieldErrors(Object? value) {
    if (value is! Map) return const {};
    final result = <String, List<String>>{};
    for (final entry in value.entries) {
      final field = _plainString(entry.key, maxLength: 128);
      if (field == null || entry.value is! List) continue;
      final messages = (entry.value as List)
          .map(_arabicMessage)
          .whereType<String>()
          .toList(growable: false);
      if (messages.isNotEmpty) result[field] = messages;
    }
    return result;
  }

  static Map<String, Object?> _safeContext(Map body) {
    const keys = {
      'available',
      'stage',
      'count',
      'cap',
      'serials_left',
      'decision',
      'block_hours',
    };
    final result = <String, Object?>{};
    for (final key in keys) {
      final value = body[key];
      if (value is int && value >= 0) result[key] = value;
      if (value is String &&
          value.length <= 64 &&
          !value.contains(RegExp(r'[<>\x00-\x1f]'))) {
        result[key] = value;
      }
    }
    return result;
  }

  static String? _retryHeader(Response<dynamic>? response) {
    if (response == null) return null;
    for (final entry in response.headers.map.entries) {
      if (entry.key.toLowerCase() == 'retry-after' && entry.value.length == 1) {
        return entry.value.single;
      }
    }
    return null;
  }

  /// Body seconds win when valid; otherwise use Retry-After seconds. Dates and
  /// out-of-range values are ignored. The backend currently sends seconds.
  static Duration? _retryAfter(Object? body, String? header) {
    int? parse(Object? value) {
      final seconds = switch (value) {
        int n => n,
        String s when RegExp(r'^\d{1,7}$').hasMatch(s.trim()) => int.tryParse(
          s.trim(),
        ),
        _ => null,
      };
      return seconds != null && seconds >= 0 && seconds <= 604800
          ? seconds
          : null;
    }

    final seconds = parse(body) ?? parse(header);
    return seconds == null ? null : Duration(seconds: seconds);
  }
}

/// Marker only; its toString never contains URL, headers, or body.
final class RequestBlocked {
  const RequestBlocked();
  @override
  String toString() => 'RequestBlocked';
}
