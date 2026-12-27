import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

/// Turns API/network failures into a short user-facing message (never raw stack JSON).
class ApiError {
  static String message(Object error) {
    final raw = '$error'.trim();
    if (raw.isEmpty) {
      return 'Something went wrong. Please try again.';
    }

    if (error is TimeoutException ||
        error is SocketException ||
        error is http.ClientException ||
        raw.toLowerCase().contains('socketexception') ||
        raw.toLowerCase().contains('timed out') ||
        raw.toLowerCase().contains('timeout') ||
        raw.toLowerCase().contains('failed host lookup') ||
        raw.toLowerCase().contains('network is unreachable')) {
      return 'Connection timed out. Check Wi‑Fi/mobile data, then tap Retry. '
          'On some phones (e.g. Oppo), switch network or disable VPN and try again.';
    }

    // Exception: {"message":"..."} or bare JSON body
    var body = raw;
    const prefix = 'Exception:';
    if (body.startsWith(prefix)) {
      body = body.substring(prefix.length).trim();
    }

    try {
      final decoded = jsonDecode(body);
      if (decoded is Map) {
        final msg = decoded['message'];
        if (msg is String && msg.trim().isNotEmpty) {
          return msg.trim();
        }
        final errors = decoded['errors'];
        if (errors is Map && errors.isNotEmpty) {
          final first = errors.values.first;
          if (first is List && first.isNotEmpty) {
            return '${first.first}';
          }
          if (first is String) {
            return first;
          }
        }
      }
    } catch (_) {
      // not JSON — fall through
    }

    // Strip huge exception dumps / file paths from debug responses.
    if (body.contains('"exception"') || body.contains('HttpException') || body.contains('/var/www/')) {
      final msgMatch = RegExp(r'"message"\s*:\s*"([^"]+)"').firstMatch(body);
      if (msgMatch != null) {
        return msgMatch.group(1)!.replaceAll(r'\n', ' ').trim();
      }
      return 'You do not have access to this chat.';
    }

    if (body.length > 220) {
      return '${body.substring(0, 200).trim()}…';
    }
    return body;
  }

  static Never throwFromResponse(int statusCode, String body) {
    throw Exception(message(Exception(body.isNotEmpty ? body : 'HTTP $statusCode')));
  }
}
