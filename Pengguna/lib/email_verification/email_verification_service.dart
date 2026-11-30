import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

class EmailVerificationException implements Exception {
  const EmailVerificationException(this.message);

  final String message;

  @override
  String toString() => message;
}

class EmailVerificationService {
  EmailVerificationService({
    required String baseUrl,
    http.Client? client,
  })  : _baseUrl = baseUrl.replaceFirst(RegExp(r'/+$'), ''),
        _client = client ?? http.Client();

  final String _baseUrl;
  final http.Client _client;

  Future<void> verifyOtp({required String email, required String otp}) async {
    await _post('verify-otp', {'email': email, 'otp': otp});
  }

  Future<void> resendOtp(String email) async {
    await _post('resend-otp', {'email': email});
  }

  Future<void> _post(String endpoint, Map<String, String> body) async {
    final response = await _client
        .post(
          Uri.parse('$_baseUrl/email-verification/$endpoint'),
          headers: const {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
          },
          body: jsonEncode(body),
        )
        .timeout(const Duration(seconds: 20));

    final decoded = jsonDecode(response.body);
    if (decoded is! Map) {
      throw const FormatException('Respons API bukan objek JSON.');
    }

    final payload = Map<String, dynamic>.from(decoded);
    if (response.statusCode >= 200 && response.statusCode < 300) return;

    if (response.statusCode == 429) {
      throw const EmailVerificationException(
        'Terlalu banyak permintaan. Coba lagi dalam satu menit.',
      );
    }

    final message = payload['message'];
    if (message is String && message.trim().isNotEmpty) {
      final errors = payload['data'];
      if (errors is Map && errors['errors'] is Map) {
        for (final value in (errors['errors'] as Map).values) {
          if (value is List && value.isNotEmpty && value.first is String) {
            throw EmailVerificationException(value.first as String);
          }
        }
      }
      throw EmailVerificationException(message);
    }

    throw const EmailVerificationException(
        'Permintaan gagal. Silakan coba lagi.');
  }

  void close() {
    _client.close();
  }
}
