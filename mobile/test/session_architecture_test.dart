import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

void main() {
  test(
    'session domain has no transport, Flutter, storage, router or DI imports',
    () {
      final directory = Directory('lib/features/session/domain');
      final files = directory
          .listSync(recursive: true)
          .whereType<File>()
          .where((file) => file.path.endsWith('.dart'));
      for (final file in files) {
        final source = file.readAsStringSync();
        for (final forbidden in [
          'package:dio/',
          'package:flutter/',
          'package:go_router/',
          'package:get_it/',
          'package:flutter_secure_storage/',
          'core/network/',
          'core/storage/',
        ]) {
          expect(
            source.contains(forbidden),
            isFalse,
            reason: '${file.path}: $forbidden',
          );
        }
      }
    },
  );

  test('service locator usage remains in application composition files', () {
    for (final file
        in Directory('lib')
            .listSync(recursive: true)
            .whereType<File>()
            .where((file) => file.path.endsWith('.dart'))) {
      final source = file.readAsStringSync();
      if (source.contains('package:get_it/get_it.dart')) {
        expect(file.path, matches(RegExp(r'lib/app/di/')));
      }
    }
  });
}
