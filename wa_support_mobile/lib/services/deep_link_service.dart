import 'dart:async';

import 'package:app_links/app_links.dart';
import 'package:flutter/foundation.dart';

import 'notification_navigation.dart';

/// Handles https://whatsapp.parrotcanada.site/c/{id},
/// parrotsupport://chat/{id}, and parrotsupport://pick-contact?return=...
class DeepLinkService {
  DeepLinkService._();

  static final AppLinks _links = AppLinks();
  static StreamSubscription<Uri>? _sub;

  /// Pending web→app contact pick request (return URL to open after pick).
  static final ValueNotifier<Uri?> pendingPickContact =
      ValueNotifier<Uri?>(null);

  static Future<void> start() async {
    try {
      final initial = await _links.getInitialLink();
      if (initial != null) {
        _handle(initial);
      }
    } catch (e) {
      if (kDebugMode) {
        debugPrint('deep link initial failed: $e');
      }
    }

    await _sub?.cancel();
    _sub = _links.uriLinkStream.listen(
      _handle,
      onError: (Object e) {
        if (kDebugMode) {
          debugPrint('deep link stream error: $e');
        }
      },
    );
  }

  static void _handle(Uri uri) {
    if (_isPickContact(uri)) {
      pendingPickContact.value = uri;
      return;
    }

    final id = conversationIdFromUri(uri);
    if (id != null) {
      notificationConversationIdToOpen.value = id;
    }
  }

  static bool _isPickContact(Uri uri) {
    if (uri.scheme == 'parrotsupport' && uri.host == 'pick-contact') {
      return true;
    }
    if ((uri.scheme == 'https' || uri.scheme == 'http') &&
        uri.host.contains('parrotcanada.site')) {
      final parts = uri.pathSegments.where((s) => s.isNotEmpty).toList();
      if (parts.isNotEmpty && parts.first == 'pick-contact') {
        return true;
      }
    }
    return false;
  }

  /// Allowed HTTPS return hosts for web contact pick handoff.
  static bool isAllowedReturnUrl(String raw) {
    final uri = Uri.tryParse(raw);
    if (uri == null || uri.scheme != 'https') {
      return false;
    }
    final host = uri.host.toLowerCase();
    return host == 'whatsapp.parrotcanada.site' ||
        host.endsWith('.parrotcanada.site');
  }

  static int? conversationIdFromUri(Uri uri) {
    // https://whatsapp.parrotcanada.site/c/123
    if ((uri.scheme == 'https' || uri.scheme == 'http') &&
        uri.host.contains('parrotcanada.site')) {
      final parts = uri.pathSegments.where((s) => s.isNotEmpty).toList();
      if (parts.length >= 2 && parts[0] == 'c') {
        return int.tryParse(parts[1]);
      }
    }

    // parrotsupport://chat/123
    if (uri.scheme == 'parrotsupport') {
      if (uri.host == 'chat') {
        final id = uri.pathSegments.isNotEmpty
            ? uri.pathSegments.first
            : uri.path.replaceAll('/', '');
        return int.tryParse(id);
      }
      if (uri.pathSegments.length >= 2 && uri.pathSegments[0] == 'chat') {
        return int.tryParse(uri.pathSegments[1]);
      }
    }

    return null;
  }
}
