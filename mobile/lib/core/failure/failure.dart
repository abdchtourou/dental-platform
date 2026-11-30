/// Central Arabic fallback text for transport-independent failures.
abstract final class FailureMessages {
  static const network = 'تعذر الاتصال بالشبكة.';
  static const timeout = 'انتهت مهلة الاتصال.';
  static const cancelled = 'أُلغي الطلب.';
  static const unauthorized = 'يلزم تسجيل الدخول مجددًا.';
  static const forbidden = 'غير مسموح بهذا الإجراء.';
  static const notFound = 'العنصر غير موجود.';
  static const validation = 'تحقق من البيانات المدخلة.';
  static const business = 'تعذر إتمام العملية.';
  static const conflict = 'تغيرت حالة البيانات. حدّث الصفحة وحاول مجددًا.';
  static const locked = 'الإجراء مقفل مؤقتًا.';
  static const rateLimited = 'طلبات كثيرة. حاول لاحقًا.';
  static const server = 'حدث خطأ في الخادم. حاول لاحقًا.';
  static const unknown = 'تعذر إتمام الطلب.';
  static const storage = 'تعذر الوصول إلى بيانات الجلسة الآمنة.';
}

/// Domain-safe failures. No transport or Flutter types cross this boundary.
sealed class Failure {
  const Failure({
    this.statusCode,
    this.code,
    required this.message,
    this.field,
    this.fieldErrors = const {},
    this.retryAfter,
    this.context = const {},
  });

  final int? statusCode;
  final String? code;
  final String message;
  final String? field;
  final Map<String, List<String>> fieldErrors;
  final Duration? retryAfter;
  final Map<String, Object?> context;

  @override
  bool operator ==(Object other) =>
      identical(this, other) ||
      other.runtimeType == runtimeType &&
          other is Failure &&
          other.statusCode == statusCode &&
          other.code == code &&
          other.message == message &&
          other.field == field &&
          other.retryAfter == retryAfter &&
          _sameMap(other.fieldErrors, fieldErrors) &&
          _sameMap(other.context, context);

  @override
  int get hashCode => Object.hash(
    runtimeType,
    statusCode,
    code,
    message,
    field,
    retryAfter,
    Object.hashAllUnordered(
      fieldErrors.entries.map(
        (e) => Object.hash(e.key, Object.hashAll(e.value)),
      ),
    ),
    Object.hashAllUnordered(
      context.entries.map((e) => Object.hash(e.key, e.value)),
    ),
  );

  // Intentionally never includes server messages, tokens, or context.
  @override
  String toString() => runtimeType.toString();
}

bool _sameMap(Map<String, Object?> a, Map<String, Object?> b) {
  if (a.length != b.length) return false;
  for (final entry in a.entries) {
    if (!b.containsKey(entry.key)) return false;
    final left = entry.value;
    final right = b[entry.key];
    if (left is List && right is List) {
      if (left.length != right.length) return false;
      for (var i = 0; i < left.length; i++) {
        if (left[i] != right[i]) return false;
      }
    } else if (left != right) {
      return false;
    }
  }
  return true;
}

final class NetworkFailure extends Failure {
  const NetworkFailure({super.code, super.message = FailureMessages.network});
}

final class TimeoutFailure extends Failure {
  const TimeoutFailure({super.code, super.message = FailureMessages.timeout});
}

final class CancelledFailure extends Failure {
  const CancelledFailure({
    super.code,
    super.message = FailureMessages.cancelled,
  });
}

final class UnauthorizedFailure extends Failure {
  const UnauthorizedFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.unauthorized,
  });
}

final class ForbiddenFailure extends Failure {
  const ForbiddenFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.forbidden,
  });
}

final class NotFoundFailure extends Failure {
  const NotFoundFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.notFound,
  });
}

final class ValidationFailure extends Failure {
  const ValidationFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.validation,
    super.field,
    super.fieldErrors,
  });
}

/// HTTP 422 business rule without validation field errors.
final class BusinessFailure extends Failure {
  const BusinessFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.business,
    super.field,
    super.context,
  });
}

final class ConflictFailure extends Failure {
  const ConflictFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.conflict,
    super.context,
  });
}

final class LockedFailure extends Failure {
  const LockedFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.locked,
    super.retryAfter,
    super.context,
  });
}

final class RateLimitedFailure extends Failure {
  const RateLimitedFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.rateLimited,
    super.retryAfter,
  });
}

final class ServerFailure extends Failure {
  const ServerFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.server,
  });
}

final class UnknownFailure extends Failure {
  const UnknownFailure({
    super.statusCode,
    super.code,
    super.message = FailureMessages.unknown,
  });
}

final class StorageFailure extends Failure {
  const StorageFailure({super.message = FailureMessages.storage});
}
