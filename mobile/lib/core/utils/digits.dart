import 'package:intl/intl.dart';

/// Use only for numeric, non-secret input. Never apply to passwords or codes.
String normalizeDecimalDigits(String value) {
  const arabicIndic = '٠١٢٣٤٥٦٧٨٩';
  const easternArabicIndic = '۰۱۲۳۴۵۶۷۸۹';
  return value.replaceAllMapped(RegExp('[٠-٩۰-۹]'), (match) {
    final digit = match.group(0)!;
    final index = arabicIndic.indexOf(digit);
    return index >= 0 ? '$index' : '${easternArabicIndic.indexOf(digit)}';
  });
}

String formatArabicNumber(num value) {
  const arabicIndic = '٠١٢٣٤٥٦٧٨٩';
  final formatted = NumberFormat.decimalPattern('ar').format(value);
  return formatted.replaceAllMapped(
    RegExp('[0-9]'),
    (match) => arabicIndic[int.parse(match.group(0)!)],
  );
}
