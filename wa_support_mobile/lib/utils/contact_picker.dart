import 'package:flutter/foundation.dart';
import 'package:flutter_contacts/flutter_contacts.dart';
import 'package:permission_handler/permission_handler.dart' hide PermissionStatus;

class PickedPhoneContact {
  const PickedPhoneContact({required this.displayName, required this.phone});

  final String displayName;
  final String phone;
}

/// Reliable contact access for Android 11+ (permission + native picker / full list).
class AppContactPicker {
  AppContactPicker._();

  static bool _allowed(PermissionStatus status) =>
      status == PermissionStatus.granted || status == PermissionStatus.limited;

  static Future<bool> ensurePermission() async {
    // flutter_contacts owns the ContactsContract permission flow.
    var granted = _allowed(
      await FlutterContacts.permissions.request(PermissionType.read),
    );
    if (granted) {
      return true;
    }

    // Also ask via permission_handler (some OEMs ignore one path).
    final status = await Permission.contacts.request();
    if (status.isGranted) {
      granted = _allowed(
        await FlutterContacts.permissions.request(PermissionType.read),
      );
      if (granted) {
        return true;
      }
    }

    if (status.isPermanentlyDenied || status.isRestricted) {
      await openAppSettings();
    }
    return _allowed(await FlutterContacts.permissions.request(PermissionType.read));
  }

  /// Opens the system contact picker (most reliable). Falls back to full list.
  static Future<PickedPhoneContact?> pickOne() async {
    final ok = await ensurePermission();
    if (!ok) {
      throw StateError('Contacts permission is required. Enable it in Settings.');
    }

    try {
      final picked = await FlutterContacts.native.showPicker(
        properties: {ContactProperty.phone, ContactProperty.name},
      );
      if (picked != null) {
        final id = picked.id;
        final full = id == null
            ? picked
            : await FlutterContacts.get(
                id,
                properties: {ContactProperty.phone, ContactProperty.name},
              );
        final contact = full ?? picked;
        final phone = _firstPhone(contact);
        if (phone != null) {
          final name = (contact.displayName ?? '').trim();
          return PickedPhoneContact(
            displayName: name.isEmpty ? phone : name,
            phone: phone,
          );
        }
      }
    } catch (e) {
      if (kDebugMode) {
        debugPrint('showPicker failed: $e');
      }
    }

    final contacts = await listWithPhones();
    if (contacts.isEmpty) {
      throw StateError('No contacts with phone numbers were found on this device.');
    }
    return null; // caller shows in-app list
  }

  static Future<List<PickedPhoneContact>> listWithPhones() async {
    final ok = await ensurePermission();
    if (!ok) {
      throw StateError('Contacts permission is required. Enable it in Settings.');
    }

    final raw = await FlutterContacts.getAll(
      properties: {ContactProperty.phone, ContactProperty.name},
    );

    final out = <PickedPhoneContact>[];
    for (final c in raw) {
      final phone = _firstPhone(c);
      if (phone == null) {
        continue;
      }
      final name = (c.displayName ?? '').trim();
      out.add(
        PickedPhoneContact(
          displayName: name.isEmpty ? phone : name,
          phone: phone,
        ),
      );
    }
    out.sort((a, b) => a.displayName.toLowerCase().compareTo(b.displayName.toLowerCase()));
    return out;
  }

  static String? _firstPhone(Contact c) {
    if (c.phones.isEmpty) {
      return null;
    }
    final n = c.phones.first.number.trim();
    return n.isEmpty ? null : n;
  }
}
