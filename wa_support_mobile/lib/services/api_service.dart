import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:http/io_client.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../config/api_config.dart';

class ApiService {
  static const _tokenKey = 'auth_token';
  /// Oppo / slow mobile networks often need more than 25s for large inbox payloads.
  static const _timeout = Duration(seconds: 55);
  static const _connectTimeout = Duration(seconds: 25);
  static const _maxAttempts = 3;

  http.Client? _client;

  http.Client get _http {
    if (_client != null) return _client!;
    final io = HttpClient()
      ..connectionTimeout = _connectTimeout
      ..idleTimeout = const Duration(seconds: 30)
      ..autoUncompress = true;
    // Prefer a quicker fail-over on some OEM stacks that hang on bad routes.
    io.badCertificateCallback = null;
    _client = IOClient(io);
    return _client!;
  }

  Future<String?> getToken() async {
    final p = await SharedPreferences.getInstance();
    return p.getString(_tokenKey);
  }

  Future<void> saveToken(String token) async {
    final p = await SharedPreferences.getInstance();
    await p.setString(_tokenKey, token);
  }

  Future<void> clearToken() async {
    final p = await SharedPreferences.getInstance();
    await p.remove(_tokenKey);
  }

  Future<Map<String, String>> _headers({bool json = true}) async {
    final t = await getToken();
    final h = <String, String>{
      if (json) 'Accept': 'application/json',
      if (t != null) 'Authorization': 'Bearer $t',
      'Connection': 'keep-alive',
    };
    return h;
  }

  Uri _u(String path, [Map<String, String>? query]) {
    final base = ApiConfig.baseUrl.replaceAll(RegExp(r'/$'), '');
    final p = path.startsWith('/') ? path : '/$path';
    return Uri.parse('$base$p').replace(queryParameters: query);
  }

  bool _isTransient(Object e) {
    final s = '$e'.toLowerCase();
    return e is SocketException ||
        e is TimeoutException ||
        e is http.ClientException ||
        s.contains('socketexception') ||
        s.contains('timed out') ||
        s.contains('timeout') ||
        s.contains('connection reset') ||
        s.contains('connection aborted') ||
        s.contains('network is unreachable') ||
        s.contains('failed host lookup');
  }

  Future<T> _withRetry<T>(Future<T> Function() run) async {
    Object? last;
    for (var attempt = 1; attempt <= _maxAttempts; attempt++) {
      try {
        return await run();
      } catch (e) {
        last = e;
        if (!_isTransient(e) || attempt == _maxAttempts) {
          rethrow;
        }
        await Future<void>.delayed(Duration(milliseconds: 400 * attempt));
      }
    }
    throw last ?? Exception('Request failed');
  }

  Future<http.Response> get(String path, {Map<String, String>? query}) async {
    return _withRetry(() async {
      return _http.get(_u(path, query), headers: await _headers()).timeout(_timeout);
    });
  }

  Future<http.Response> postJson(String path, Map<String, dynamic> body) async {
    return _withRetry(() async {
      final h = await _headers();
      h['Content-Type'] = 'application/json';
      return _http.post(_u(path), headers: h, body: jsonEncode(body)).timeout(_timeout);
    });
  }

  /// No Bearer token — for [POST /push/register-device] so pushes work before/without login.
  Future<http.Response> postJsonPublic(String path, Map<String, dynamic> body) async {
    return _withRetry(() async {
      final h = <String, String>{
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      };
      return _http.post(_u(path), headers: h, body: jsonEncode(body)).timeout(_timeout);
    });
  }

  Future<http.Response> patchJson(String path, Map<String, dynamic> body) async {
    return _withRetry(() async {
      final h = await _headers();
      h['Content-Type'] = 'application/json';
      return _http.patch(_u(path), headers: h, body: jsonEncode(body)).timeout(_timeout);
    });
  }

  Future<http.Response> putJson(String path, Map<String, dynamic> body) async {
    return _withRetry(() async {
      final h = await _headers();
      h['Content-Type'] = 'application/json';
      return _http.put(_u(path), headers: h, body: jsonEncode(body)).timeout(_timeout);
    });
  }

  Future<http.Response> postMultipart(
    String path,
    String fieldName,
    File file, {
    Map<String, String>? fields,
  }) async {
    return _withRetry(() async {
      final req = http.MultipartRequest('POST', _u(path));
      final h = await _headers(json: false);
      h['Accept'] = 'application/json';
      req.headers.addAll(h);
      if (fields != null) {
        req.fields.addAll(fields);
      }
      req.files.add(await http.MultipartFile.fromPath(fieldName, file.path));
      final streamed = await _http.send(req).timeout(const Duration(seconds: 90));
      return http.Response.fromStream(streamed).timeout(const Duration(seconds: 90));
    });
  }
}
