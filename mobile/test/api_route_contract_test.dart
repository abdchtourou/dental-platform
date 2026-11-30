import 'dart:convert';
import 'dart:io';

import 'package:dental_app/core/network/api_client.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test(
    'every OpenAPI mobile operation has an explicit route classification',
    () {
      final source =
          jsonDecode(File('docs/openapi.json').readAsStringSync()) as Map;
      final paths = source['paths'] as Map;
      var count = 0;
      for (final entry in paths.entries) {
        final path = entry.key as String;
        if (!path.startsWith('/student/') &&
            !path.startsWith('/patient/') &&
            !path.startsWith('/app/v1/')) {
          continue;
        }
        for (final method in (entry.value as Map).keys) {
          final verb = method.toString().toUpperCase();
          if (!{'GET', 'POST', 'PUT', 'PATCH', 'DELETE'}.contains(verb)) {
            continue;
          }
          final concrete = path
              .substring(1)
              .replaceAll(RegExp(r'\{[^}]+\}'), '1');
          expect(
            ApiClient.classifyRoute(verb, concrete),
            isNot(ApiRouteGroup.unsupported),
            reason: '$verb $path',
          );
          count++;
        }
      }
      expect(count, 39);
    },
  );

  test('lookalike dynamic routes and methods stay closed', () {
    for (final (verb, path) in [
      ('GET', 'app/v1/tasks/1'),
      ('POST', 'app/v1/tasks/0/images'),
      ('DELETE', 'app/v1/tasks/1/images/not-id'),
      ('POST', 'app/v1/bookings/1/approve'),
      ('GET', 'app/v1/patient/doctors/1/notes'),
      ('POST', 'app/v1/academic-years'),
      ('GET', 'student/logout'),
      ('POST', 'admin/login'),
    ]) {
      expect(
        ApiClient.classifyRoute(verb, path),
        ApiRouteGroup.unsupported,
        reason: '$verb $path',
      );
    }
  });
}
