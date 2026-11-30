/// One explicitly supplied origin ending in /api/. No built-in server default.
final class ApiConfig {
  static const _compiledRelease = bool.fromEnvironment('dart.vm.product');
  ApiConfig.parse(String value, {required bool isRelease})
    : baseUri = _parse(value, isRelease);

  factory ApiConfig.fromEnvironment({required bool isRelease}) =>
      ApiConfig.parse(
        const String.fromEnvironment('API_BASE_URL'),
        isRelease: isRelease,
      );

  final Uri baseUri;

  static Uri _parse(String value, bool isRelease) {
    final uri = Uri.tryParse(value.trim());
    if (uri == null ||
        !uri.hasAuthority ||
        (uri.scheme != 'http' && uri.scheme != 'https') ||
        uri.host.isEmpty ||
        uri.userInfo.isNotEmpty ||
        uri.hasQuery ||
        uri.hasFragment ||
        !RegExp(r'^/api/?$').hasMatch(uri.path)) {
      throw const FormatException(
        'API_BASE_URL must be an absolute /api/ URL without credentials, query, or fragment',
      );
    }
    if ((isRelease || _compiledRelease) &&
        (uri.scheme != 'https' || _isDevelopmentHost(uri.host))) {
      throw const FormatException(
        'Release API_BASE_URL must use a non-development HTTPS host',
      );
    }
    return uri.replace(path: '/api/');
  }

  static bool _isDevelopmentHost(String host) {
    final lower = host.toLowerCase();
    if (lower == 'localhost' ||
        lower == '::1' ||
        lower == '0.0.0.0' ||
        lower.endsWith('.local')) {
      return true;
    }
    final parts = lower.split('.');
    if (parts.length != 4 || parts.any((p) => int.tryParse(p) == null)) {
      return false;
    }
    final numbers = parts.map(int.parse).toList();
    return numbers[0] == 10 ||
        numbers[0] == 127 ||
        numbers[0] == 0 ||
        (numbers[0] == 192 && numbers[1] == 168) ||
        (numbers[0] == 172 && numbers[1] >= 16 && numbers[1] <= 31);
  }

  /// Endpoints are relative to /api/. Reject path traversal and nested /api/.
  String endpoint(String path) {
    final uri = Uri.tryParse(path);
    if (uri == null ||
        uri.hasScheme ||
        uri.hasAuthority ||
        uri.hasQuery ||
        uri.hasFragment ||
        path.startsWith('/') ||
        path.contains('%') ||
        path.contains('\\') ||
        path
            .split('/')
            .any(
              (segment) => segment == '..' || segment == '.' || segment.isEmpty,
            ) ||
        path.toLowerCase().startsWith('api/')) {
      throw const FormatException(
        'Endpoint must be a relative path below /api/',
      );
    }
    return path;
  }
}
