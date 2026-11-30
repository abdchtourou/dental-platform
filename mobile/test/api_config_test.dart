import 'package:dental_app/core/network/api_config.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('normalizes Android and iOS emulator base URLs', () {
    expect(
      ApiConfig.parse(
        'http://10.0.2.2:8000/api',
        isRelease: false,
      ).baseUri.toString(),
      'http://10.0.2.2:8000/api/',
    );
    expect(
      ApiConfig.parse(
        'http://127.0.0.1:8000/api/',
        isRelease: false,
      ).baseUri.toString(),
      'http://127.0.0.1:8000/api/',
    );
    expect(
      ApiConfig.parse(
        'http://192.168.1.10:8000/api/',
        isRelease: false,
      ).baseUri.host,
      '192.168.1.10',
    );
  });

  test('rejects missing, malformed, credentialed and extra-path URLs', () {
    for (final input in [
      '',
      'localhost:8000/api/',
      'https://u:p@example.com/api/',
      'https://example.com/api/x/',
      'https://example.com/api/?key=x',
      'ftp://example.com/api/',
    ]) {
      expect(
        () => ApiConfig.parse(input, isRelease: false),
        throwsFormatException,
        reason: input,
      );
    }
  });

  test('release requires explicit non-development HTTPS', () {
    expect(
      () => ApiConfig.parse('http://example.com/api/', isRelease: true),
      throwsFormatException,
    );
    expect(
      () => ApiConfig.parse('https://127.0.0.1/api/', isRelease: true),
      throwsFormatException,
    );
    expect(
      () => ApiConfig.parse('https://10.0.2.2/api/', isRelease: true),
      throwsFormatException,
    );
    expect(
      ApiConfig.parse(
        'https://api.example.com/api/',
        isRelease: true,
      ).baseUri.scheme,
      'https',
    );
  });

  test('endpoint rejects absolute, duplicate api, traversal and query', () {
    final config = ApiConfig.parse(
      'https://api.example.com/api/',
      isRelease: true,
    );
    expect(config.endpoint('student/login'), 'student/login');
    for (final path in [
      'api/student/login',
      '/student/login',
      'https://elsewhere.example/api/student/login',
      '../student/login',
      'student//login',
      'student/login?q=secret',
      'app/v1/%70atient/doctors',
      'app/v1/%2e%2e/patient/doctors',
    ]) {
      expect(() => config.endpoint(path), throwsFormatException, reason: path);
    }
  });
}
