import 'package:dental_app/core/utils/digits.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('normalizes Arabic-Indic and Eastern Arabic-Indic decimal digits', () {
    expect(normalizeDecimalDigits('١٢٣-۴۵۶-789'), '123-456-789');
  });

  test('formats a number with Arabic locale digits', () {
    expect(formatArabicNumber(1234), contains('١'));
  });
}
