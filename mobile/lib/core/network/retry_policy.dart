import 'package:dio/dio.dart';

/// Maximum two retries after the first safe GET request.
final class RetryPolicy {
  const RetryPolicy({
    this.maxRetries = 2,
    this.initialDelay = const Duration(milliseconds: 300),
  }) : assert(maxRetries >= 0 && maxRetries <= 2);
  final int maxRetries;
  final Duration initialDelay;

  bool shouldRetry({
    required String method,
    required Object? body,
    required DioException error,
    required int retries,
    CancelToken? cancelToken,
  }) {
    if (retries >= maxRetries.clamp(0, 2) ||
        method.toUpperCase() != 'GET' ||
        body is FormData ||
        cancelToken?.isCancelled == true) {
      return false;
    }
    return error.type == DioExceptionType.connectionError ||
        error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.receiveTimeout;
  }

  Duration delayFor(int retryNumber) {
    if (initialDelay.isNegative || retryNumber < 1 || retryNumber > 2) {
      throw ArgumentError('Invalid retry delay or attempt');
    }
    return Duration(
      milliseconds: initialDelay.inMilliseconds * (1 << (retryNumber - 1)),
    );
  }
}
