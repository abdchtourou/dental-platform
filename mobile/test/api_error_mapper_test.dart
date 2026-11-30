import 'package:dental_app/core/failure/failure.dart';
import 'package:dental_app/core/network/api_error_mapper.dart';
import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';

DioException responseError(int status, Object? data, {String? retryHeader}) {
  final options = RequestOptions(path: 'student/login');
  return DioException(
    requestOptions: options,
    type: DioExceptionType.badResponse,
    response: Response<dynamic>(
      requestOptions: options,
      statusCode: status,
      data: data,
      headers: Headers.fromMap({
        if (retryHeader != null) 'retry-after': [retryHeader],
      }),
    ),
  );
}

void main() {
  test('maps transport failures without exposing exception details', () {
    final options = RequestOptions(path: 'student/login');
    expect(
      ApiErrorMapper.fromDio(
        DioException(
          requestOptions: options,
          type: DioExceptionType.connectionError,
        ),
      ),
      isA<NetworkFailure>(),
    );
    for (final type in [
      DioExceptionType.connectionTimeout,
      DioExceptionType.sendTimeout,
      DioExceptionType.receiveTimeout,
    ]) {
      expect(
        ApiErrorMapper.fromDio(
          DioException(requestOptions: options, type: type),
        ),
        isA<TimeoutFailure>(),
      );
    }
    expect(
      ApiErrorMapper.fromDio(
        DioException(requestOptions: options, type: DioExceptionType.cancel),
      ),
      isA<CancelledFailure>(),
    );
  });

  test(
    'maps status variants and preserves original code and Arabic message',
    () {
      final cases = <int, Type>{
        401: UnauthorizedFailure,
        403: ForbiddenFailure,
        404: NotFoundFailure,
        409: ConflictFailure,
        423: LockedFailure,
        429: RateLimitedFailure,
        500: ServerFailure,
      };
      for (final entry in cases.entries) {
        final failure = ApiErrorMapper.fromDio(
          responseError(entry.key, {
            'code': 'MIXED_Code',
            'message': 'رسالة عربية',
          }),
        );
        expect(failure.runtimeType, entry.value, reason: '${entry.key}');
        expect(failure.code, 'MIXED_Code');
        expect(failure.message, 'رسالة عربية');
      }
    },
  );

  test(
    '422 validation carries field errors while business 422 is distinct',
    () {
      final validation = ApiErrorMapper.fromDio(
        responseError(422, {
          'code': 'validation_failed',
          'message': 'بيانات غير صالحة',
          'field': 'email',
          'errors': {
            'email': ['البريد غير صالح'],
          },
        }),
      );
      expect(validation, isA<ValidationFailure>());
      expect(validation.field, 'email');
      expect(validation.fieldErrors['email'], ['البريد غير صالح']);
      final business = ApiErrorMapper.fromDio(
        responseError(422, {'code': 'CODE_INVALID', 'message': 'رمز غير صالح'}),
      );
      expect(business, isA<BusinessFailure>());
      expect(business.code, 'CODE_INVALID');
    },
  );

  test('423 and 429 parse retry seconds with body precedence and fallback', () {
    final locked = ApiErrorMapper.fromDio(
      responseError(423, {
        'code': 'MANUAL_ENTRY_BLOCKED',
        'retry_after': 120,
      }, retryHeader: '30'),
    );
    expect(locked.retryAfter, const Duration(seconds: 120));
    final rate = ApiErrorMapper.fromDio(
      responseError(429, {
        'code': 'too_many_requests',
        'retry_after': 'bad',
      }, retryHeader: '45'),
    );
    expect(rate.retryAfter, const Duration(seconds: 45));
    final invalid = ApiErrorMapper.fromDio(
      responseError(429, {'retry_after': -1}, retryHeader: 'not-a-number'),
    );
    expect(invalid.retryAfter, isNull);
  });

  test('malformed body, HTML and unexpected types use safe fallback', () {
    final malformed = ApiErrorMapper.fromDio(
      responseError(500, '<html>private trace</html>'),
    );
    expect(malformed, isA<ServerFailure>());
    expect(malformed.message, isNot(contains('private')));
    final typed = ApiErrorMapper.fromDio(
      responseError(403, {
        'code': 3,
        'message': ['bad'],
      }),
    );
    expect(typed.code, isNull);
    expect(typed.message, 'غير مسموح بهذا الإجراء.');
  });

  test(
    'Failure equality compares field values and toString hides messages',
    () {
      const a = ValidationFailure(
        code: 'validation_failed',
        fieldErrors: {
          'email': ['خطأ'],
        },
      );
      const b = ValidationFailure(
        code: 'validation_failed',
        fieldErrors: {
          'email': ['خطأ'],
        },
      );
      expect(a, b);
      expect(a.hashCode, b.hashCode);
      expect(a.toString(), isNot(contains('خطأ')));
    },
  );
}
