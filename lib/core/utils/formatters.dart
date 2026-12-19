import 'package:flutter/services.dart';
import 'package:intl/intl.dart';

class CurrencyFormatter {
  static String format(num? amount) {
    if (amount == null) return 'Rp 0';
    try {
      final formatter = NumberFormat.currency(
        locale: 'id_ID',
        symbol: 'Rp ',
        decimalDigits: 0,
      );
      return formatter.format(amount);
    } catch (_) {
      return 'Rp ${formatDigits(amount.toInt())}';
    }
  }

  /// Memformat bilangan bulat dengan pemisah ribuan titik tanpa awalan "Rp ".
  static String formatDigits(int amount) {
    final negative = amount < 0;
    final digits = amount.abs().toString();
    final formatted = digits.replaceAllMapped(
      RegExp(r'(\d{1,3})(?=(\d{3})+(?!\d))'),
      (Match m) => '${m[1]}.',
    );
    return negative ? '-$formatted' : formatted;
  }

  /// Mengubah angka Rupiah menjadi bacaan Bahasa Indonesia (terbilang) agar salah ketik nol mudah terdeteksi.
  static String toIndonesianWords(int amount) {
    if (amount <= 0) return 'Nol rupiah';
    final words = _spellInt(amount).trim().replaceAll(RegExp(r'\s+'), ' ');
    if (words.isEmpty) return 'Nol rupiah';
    final capitalized = '${words[0].toUpperCase()}${words.substring(1)}';
    return '$capitalized rupiah';
  }

  static const List<String> _units = [
    '',
    'satu',
    'dua',
    'tiga',
    'empat',
    'lima',
    'enam',
    'tujuh',
    'delapan',
    'sembilan',
    'sepuluh',
    'sebelas',
  ];

  static String _spellInt(int n) {
    if (n < 12) return _units[n];
    if (n < 20) return '${_units[n - 10]} belas';
    if (n < 100) {
      final tens = '${_units[n ~/ 10]} puluh';
      final rem = n % 10;
      return rem == 0 ? tens : '$tens ${_spellInt(rem)}';
    }
    if (n < 200) {
      final rem = n - 100;
      return rem == 0 ? 'seratus' : 'seratus ${_spellInt(rem)}';
    }
    if (n < 1000) {
      final hundreds = '${_units[n ~/ 100]} ratus';
      final rem = n % 100;
      return rem == 0 ? hundreds : '$hundreds ${_spellInt(rem)}';
    }
    if (n < 2000) {
      final rem = n - 1000;
      return rem == 0 ? 'seribu' : 'seribu ${_spellInt(rem)}';
    }
    if (n < 1000000) {
      final thousands = '${_spellInt(n ~/ 1000)} ribu';
      final rem = n % 1000;
      return rem == 0 ? thousands : '$thousands ${_spellInt(rem)}';
    }
    if (n < 1000000000) {
      final millions = '${_spellInt(n ~/ 1000000)} juta';
      final rem = n % 1000000;
      return rem == 0 ? millions : '$millions ${_spellInt(rem)}';
    }
    final billions = '${_spellInt(n ~/ 1000000000)} miliar';
    final rem = n % 1000000000;
    return rem == 0 ? billions : '$billions ${_spellInt(rem)}';
  }
}

/// Formatter input angka Rupiah yang otomatis menambahkan titik pemisah ribuan saat diketik.
class RupiahThousandsInputFormatter extends TextInputFormatter {
  final int maxDigits;

  RupiahThousandsInputFormatter({this.maxDigits = 12});

  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final rawDigits = newValue.text.replaceAll(RegExp(r'[^0-9]'), '');
    if (rawDigits.isEmpty) {
      return const TextEditingValue(
        text: '',
        selection: TextSelection.collapsed(offset: 0),
      );
    }

    final normalized = rawDigits.replaceFirst(RegExp(r'^0+'), '');
    if (normalized.isEmpty) {
      return const TextEditingValue(
        text: '',
        selection: TextSelection.collapsed(offset: 0),
      );
    }

    final clipped = normalized.length > maxDigits
        ? normalized.substring(0, maxDigits)
        : normalized;
    final parsed = int.tryParse(clipped);
    if (parsed == null) return oldValue;

    final formatted = CurrencyFormatter.formatDigits(parsed);

    // Hitung jumlah digit di sebelah kiri kursor pada input baru agar posisi kursor tetap natural.
    final rawCursor = newValue.selection.end.clamp(0, newValue.text.length);
    final digitsBeforeCursor = newValue.text
        .substring(0, rawCursor)
        .replaceAll(RegExp(r'[^0-9]'), '')
        .replaceFirst(RegExp(r'^0+'), '')
        .length
        .clamp(0, clipped.length);

    int targetOffset = 0;
    int seenDigits = 0;
    for (int i = 0; i < formatted.length; i++) {
      if (seenDigits >= digitsBeforeCursor) break;
      targetOffset = i + 1;
      if (formatted[i] != '.') {
        seenDigits++;
      }
    }

    return TextEditingValue(
      text: formatted,
      selection: TextSelection.collapsed(offset: targetOffset),
    );
  }
}

class DateFormatter {
  static const List<String> _months = [
    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'
  ];

  static String formatDate(DateTime? date) {
    if (date == null) return '-';
    try {
      final day = date.day.toString().padLeft(2, '0');
      final month = _months[date.month - 1];
      final year = date.year;
      return '$day $month $year';
    } catch (_) {
      return '${date.day}-${date.month}-${date.year}';
    }
  }

  static String formatDateTime(DateTime? date) {
    if (date == null) return '-';
    try {
      final datePart = formatDate(date);
      final hour = date.hour.toString().padLeft(2, '0');
      final minute = date.minute.toString().padLeft(2, '0');
      return '$datePart, $hour:$minute';
    } catch (_) {
      return '${date.day}/${date.month}/${date.year}';
    }
  }
}
