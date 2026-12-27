import 'package:flutter/foundation.dart';
import 'package:flutter_contacts/flutter_contacts.dart';
import 'package:permission_handler/permission_handler.dart';

class PickedPhoneContact {
  const PickedPhoneContact({required this.displayName, required this.phone});

  final String displayName;
  final String phone;
}

/// Reliable contact access for Android 11+ (permission + native picker / full list).
class AppContactPicker {
  AppContactPicker._();

  static Future<bool> ensurePermission() async {
    // flutter_contacts owns the ContactsContract permission flow.
    var granted = await FlutterContacts.requestPermission(readonly: true);
    if (granted) {
      return true;
    }

    // Also ask via permission_handler (some OEMs ignore one path).
    final status = await Permission.contacts.request();
    if (status.isGranted) {
      granted = await FlutterContacts.requestPermission(readonly: true);
      if (granted) {
        return true;
      }
    }

    if (status.isPermanentlyDenied || status.isRestricted) {
      await openAppSettings();
    }
    return FlutterContacts.requestPermission(readonly: true);
  }

  /// Opens the system contact picker (most reliable). Falls back to full list.
  static Future<PickedPhoneContact?> pickOne() async {
    final ok = await ensurePermission();
    if (!ok) {
      throw StateError('Contacts permission is required. Enable it in Settings.');
    }

    try {
      final picked = await FlutterContacts.openExternalPick();
      if (picked != null) {
        final full = await FlutterContacts.getContact(
          picked.id,
          withProperties: true,
          withThumbnail: false,
          withPhoto: false,
        );
        final contact = full ?? picked;
        final phone = _firstPhone(contact);
        if (phone != null) {
          return PickedPhoneContact(
            displayName: contact.displayName.trim().isEmpty
                ? phone
                : contact.displayName.trim(),
            phone: phone,
          );
        }
      }
    } catch (e) {
      if (kDebugMode) {
        debugPrint('openExternalPick failed: $e');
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

    final raw = await FlutterContacts.getContacts(
      withProperties: true,
      withThumbnail: false,
      withPhoto: false,
      sorted: true,
    );

    final out = <PickedPhoneContact>[];
    for (final c in raw) {
      final phone = _firstPhone(c);
      if (phone == null) {
        continue;
      }
      out.add(
        PickedPhoneContact(
          displayName: c.displayName.trim().isEmpty ? phone : c.displayName.trim(),
          phone: phone,
        ),
      );
    }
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
