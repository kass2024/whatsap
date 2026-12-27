import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../config/app_colors.dart';
import '../models/conversation.dart';
import '../providers/app_state.dart';
import '../services/settings_service.dart';
import '../utils/contact_picker.dart';
import '../utils/conversation_sort.dart';

class _Entry {
  _Entry({required this.phone, this.label});

  String phone;
  String? label;
}

class AdminPhonesScreen extends StatefulWidget {
  const AdminPhonesScreen({super.key});

  @override
  State<AdminPhonesScreen> createState() => _AdminPhonesScreenState();
}

class _AdminPhonesScreenState extends State<AdminPhonesScreen> {
  final List<_Entry> _entries = [];
  bool _loading = true;
  bool _saving = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final p = await context.read<AppState>().settings.fetchAdminPhones();
      if (mounted) {
        setState(() {
          _entries
            ..clear()
            ..addAll(
              p.items.map((e) => _Entry(phone: e.phone, label: e.label)),
            );
        });
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = '$e');
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  Future<void> _save() async {
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      final items = _entries
          .map(
            (e) => AdminPhoneItem(
              phone: _normalizePhone(e.phone),
              label: e.label?.trim().isEmpty == true ? null : e.label?.trim(),
            ),
          )
          .where((e) => e.phone.isNotEmpty)
          .toList();
      await context.read<AppState>().settings.saveAdminPhonesItems(items);
      if (mounted) {
        context.read<AppState>().bumpConversationListRefresh();
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Restricted numbers saved.')),
        );
        await _load();
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = '$e');
      }
    } finally {
      if (mounted) {
        setState(() => _saving = false);
      }
    }
  }

  String _normalizePhone(String raw) {
    return raw.replaceAll(RegExp(r'\D'), '');
  }

  Future<void> _addManual() async {
    final phoneCtrl = TextEditingController();
    final labelCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Add restricted number'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: phoneCtrl,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(
                labelText: 'Phone',
                hintText: 'Digits only',
              ),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: labelCtrl,
              decoration: const InputDecoration(
                labelText: 'Label (optional)',
                hintText: 'e.g. VIP line',
              ),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Add')),
        ],
      ),
    );
    if (ok == true && mounted) {
      final phone = _normalizePhone(phoneCtrl.text);
      if (phone.isEmpty) return;
      setState(() {
        _entries.add(
          _Entry(
            phone: phone,
            label: labelCtrl.text.trim().isEmpty ? null : labelCtrl.text.trim(),
          ),
        );
      });
    }
  }

  Future<void> _edit(int i) async {
    final e = _entries[i];
    final phoneCtrl = TextEditingController(text: e.phone);
    final labelCtrl = TextEditingController(text: e.label ?? '');
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Edit number'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: phoneCtrl,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Phone'),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: labelCtrl,
              decoration: const InputDecoration(labelText: 'Label (optional)'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Save')),
        ],
      ),
    );
    if (ok == true && mounted) {
      setState(() {
        _entries[i] = _Entry(
          phone: _normalizePhone(phoneCtrl.text),
          label: labelCtrl.text.trim().isEmpty ? null : labelCtrl.text.trim(),
        );
      });
    }
  }

  Future<void> _confirmDelete(int i) async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Remove number?'),
        content: Text('Remove ${_entries[i].phone} from the admin-only list?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: Colors.red.shade700),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Remove'),
          ),
        ],
      ),
    );
    if (ok == true && mounted) {
      setState(() => _entries.removeAt(i));
    }
  }

  Future<void> _pickFromChats() async {
    try {
      final chats = sortConversationsRecent(
        await context.read<AppState>().chat.fetchConversations(),
      );
      if (!mounted) return;
      if (chats.isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('No customer chats available yet.')),
        );
        return;
      }

      final selected = await showModalBottomSheet<Conversation>(
        context: context,
        isScrollControlled: true,
        useSafeArea: true,
        backgroundColor: Colors.white,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
        ),
        builder: (ctx) {
          var q = '';
          return StatefulBuilder(
            builder: (ctx, setModal) {
              final needle = q.trim().toLowerCase();
              final filtered = needle.isEmpty
                  ? chats
                  : chats.where((c) {
                      return c.displayName.toLowerCase().contains(needle) ||
                          c.phone.toLowerCase().contains(needle) ||
                          (c.lastMessagePreview ?? '').toLowerCase().contains(needle);
                    }).toList();
              return SizedBox(
                height: MediaQuery.sizeOf(ctx).height * 0.75,
                child: Column(
                  children: [
                    const SizedBox(height: 10),
                    Container(
                      width: 40,
                      height: 4,
                      decoration: BoxDecoration(
                        color: Colors.grey.shade300,
                        borderRadius: BorderRadius.circular(999),
                      ),
                    ),
                    const Padding(
                      padding: EdgeInsets.fromLTRB(16, 14, 16, 8),
                      child: Align(
                        alignment: Alignment.centerLeft,
                        child: Text(
                          'Pick from customer chats',
                          style: TextStyle(fontWeight: FontWeight.w800, fontSize: 17),
                        ),
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 16),
                      child: TextField(
                        autofocus: true,
                        onChanged: (v) => setModal(() => q = v),
                        decoration: InputDecoration(
                          hintText: 'Search name, phone, or message…',
                          prefixIcon: const Icon(Icons.search, color: AppColors.green),
                          filled: true,
                          fillColor: const Color(0xFFF8FAF8),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                          ),
                          isDense: true,
                        ),
                      ),
                    ),
                    const SizedBox(height: 8),
                    Expanded(
                      child: ListView.builder(
                        itemCount: filtered.length,
                        itemBuilder: (_, i) {
                          final c = filtered[i];
                          return ListTile(
                            leading: CircleAvatar(
                              backgroundColor: AppColors.green.withValues(alpha: 0.12),
                              child: Text(
                                c.displayName.isNotEmpty ? c.displayName[0].toUpperCase() : '?',
                                style: const TextStyle(
                                  color: AppColors.green,
                                  fontWeight: FontWeight.w700,
                                ),
                              ),
                            ),
                            title: Text(c.displayName, style: const TextStyle(fontWeight: FontWeight.w600)),
                            subtitle: Text(c.formattedPhone),
                            trailing: c.isEmergency
                                ? const Icon(Icons.warning_amber_rounded, color: Color(0xFFB91C1C), size: 18)
                                : null,
                            onTap: () => Navigator.pop(ctx, c),
                          );
                        },
                      ),
                    ),
                  ],
                ),
              );
            },
          );
        },
      );
      if (selected == null || !mounted) return;
      final phone = _normalizePhone(selected.phone);
      if (phone.isEmpty) return;
      setState(() {
        _entries.add(
          _Entry(
            phone: phone,
            label: selected.hasProfileName ? selected.customerName : null,
          ),
        );
      });
    } catch (e) {
      if (kDebugMode) {
        debugPrint('pick from chats failed: $e');
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
      }
    }
  }

  Future<void> _pickFromContacts() async {
    try {
      final native = await AppContactPicker.pickOne();
      if (!mounted) return;
      if (native != null) {
        final phone = _normalizePhone(native.phone);
        if (phone.isEmpty) return;
        setState(() {
          _entries.add(_Entry(phone: phone, label: native.displayName));
        });
        return;
      }

      final contacts = await AppContactPicker.listWithPhones();
      if (!mounted || contacts.isEmpty) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('No contacts with phone numbers found.')),
          );
        }
        return;
      }

      final selected = await showModalBottomSheet<PickedPhoneContact>(
        context: context,
        isScrollControlled: true,
        useSafeArea: true,
        builder: (ctx) {
          return SafeArea(
            child: SizedBox(
              height: MediaQuery.sizeOf(ctx).height * 0.7,
              child: Column(
                children: [
                  const Padding(
                    padding: EdgeInsets.all(16),
                    child: Text(
                      'Pick a contact',
                      style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16),
                    ),
                  ),
                  Expanded(
                    child: ListView.builder(
                      itemCount: contacts.length,
                      itemBuilder: (_, i) {
                        final c = contacts[i];
                        return ListTile(
                          title: Text(c.displayName),
                          subtitle: Text(c.phone),
                          onTap: () => Navigator.pop(ctx, c),
                        );
                      },
                    ),
                  ),
                ],
              ),
            ),
          );
        },
      );
      if (selected == null || !mounted) return;
      final phone = _normalizePhone(selected.phone);
      if (phone.isEmpty) return;
      setState(() {
        _entries.add(_Entry(phone: phone, label: selected.displayName));
      });
    } catch (e) {
      if (kDebugMode) {
        debugPrint('contacts pick failed: $e');
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$e')));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_loading) {
      return const Center(
        child: CircularProgressIndicator(color: AppColors.green),
      );
    }

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            gradient: LinearGradient(
              colors: [
                AppColors.green.withValues(alpha: 0.12),
                Colors.white,
              ],
              begin: Alignment.topLeft,
              end: Alignment.bottomRight,
            ),
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: AppColors.green.withValues(alpha: 0.35)),
            boxShadow: [
              BoxShadow(
                color: AppColors.brandBlack.withValues(alpha: 0.05),
                blurRadius: 10,
                offset: const Offset(0, 3),
              ),
            ],
          ),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: AppColors.green,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: const Icon(Icons.shield_outlined, color: Colors.white, size: 22),
              ),
              const SizedBox(width: 12),
              const Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      'Restricted inbox access',
                      style: TextStyle(
                        fontWeight: FontWeight.w800,
                        fontSize: 15,
                        color: AppColors.brandBlack,
                      ),
                    ),
                    SizedBox(height: 6),
                    Text(
                      'Numbers on this list are visible only to administrators. Regular staff cannot open, transfer, or reply to these chats.',
                      style: TextStyle(
                        color: AppColors.text,
                        fontSize: 13,
                        height: 1.45,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 18),
        Row(
          children: [
            const Text(
              'Restricted numbers',
              style: TextStyle(
                fontWeight: FontWeight.w700,
                fontSize: 16,
                color: AppColors.text,
              ),
            ),
            const SizedBox(width: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
              decoration: BoxDecoration(
                color: AppColors.green.withValues(alpha: 0.12),
                borderRadius: BorderRadius.circular(999),
              ),
              child: Text(
                '${_entries.length}',
                style: const TextStyle(
                  color: AppColors.green,
                  fontWeight: FontWeight.w700,
                  fontSize: 12,
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 10),
        FilledButton.icon(
          onPressed: _pickFromChats,
          style: FilledButton.styleFrom(
            backgroundColor: AppColors.green,
            foregroundColor: Colors.white,
            minimumSize: const Size.fromHeight(44),
          ),
          icon: const Icon(Icons.chat_bubble_outline, size: 18),
          label: const Text('From customer chats'),
        ),
        const SizedBox(height: 10),
        Row(
          children: [
            Expanded(
              child: FilledButton.tonalIcon(
                onPressed: _addManual,
                icon: const Icon(Icons.edit_outlined, size: 18),
                label: const Text('Add manually'),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: OutlinedButton.icon(
                onPressed: _pickFromContacts,
                icon: const Icon(Icons.import_contacts_outlined, size: 18),
                label: const Text('Contacts'),
              ),
            ),
          ],
        ),
        const SizedBox(height: 14),
        if (_entries.isEmpty)
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(vertical: 28, horizontal: 16),
            decoration: BoxDecoration(
              color: const Color(0xFFF8FAF8),
              borderRadius: BorderRadius.circular(14),
              border: Border.all(color: AppColors.brandBlack.withValues(alpha: 0.06)),
            ),
            child: const Column(
              children: [
                Icon(Icons.phonelink_lock_outlined, color: AppColors.muted, size: 28),
                SizedBox(height: 10),
                Text(
                  'No restricted numbers yet',
                  style: TextStyle(fontWeight: FontWeight.w600, color: AppColors.text),
                ),
                SizedBox(height: 4),
                Text(
                  'Add a private line that only admins should see.',
                  textAlign: TextAlign.center,
                  style: TextStyle(color: AppColors.muted, fontSize: 13),
                ),
              ],
            ),
          )
        else
          ...List.generate(_entries.length, (i) {
            final e = _entries[i];
            final sub = e.label != null && e.label!.isNotEmpty ? e.label! : 'No label';
            return Container(
              margin: const EdgeInsets.only(bottom: 8),
              decoration: BoxDecoration(
                color: Colors.white,
                borderRadius: BorderRadius.circular(14),
                border: Border.all(color: AppColors.brandBlack.withValues(alpha: 0.07)),
                boxShadow: [
                  BoxShadow(
                    color: AppColors.brandBlack.withValues(alpha: 0.03),
                    blurRadius: 6,
                    offset: const Offset(0, 2),
                  ),
                ],
              ),
              child: ListTile(
                leading: CircleAvatar(
                  backgroundColor: AppColors.green.withValues(alpha: 0.12),
                  child: const Icon(Icons.phone_locked_outlined, color: AppColors.green, size: 18),
                ),
                title: Text(
                  e.phone,
                  style: const TextStyle(fontFamily: 'monospace', fontWeight: FontWeight.w700),
                ),
                subtitle: Text(sub),
                trailing: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    IconButton(
                      tooltip: 'Edit',
                      icon: const Icon(Icons.edit_outlined),
                      onPressed: () => _edit(i),
                    ),
                    IconButton(
                      tooltip: 'Remove',
                      icon: Icon(Icons.delete_outline, color: Colors.red.shade700),
                      onPressed: () => _confirmDelete(i),
                    ),
                  ],
                ),
                onTap: () => _edit(i),
              ),
            );
          }),
        if (_error != null) ...[
          const SizedBox(height: 8),
          Text(_error!, style: const TextStyle(color: Colors.red)),
        ],
        const SizedBox(height: 16),
        FilledButton(
          style: FilledButton.styleFrom(
            backgroundColor: AppColors.green,
            foregroundColor: Colors.white,
            minimumSize: const Size.fromHeight(48),
          ),
          onPressed: _saving ? null : _save,
          child: _saving
              ? const SizedBox(
                  height: 22,
                  width: 22,
                  child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                )
              : const Text('Save restricted list'),
        ),
      ],
    );
  }
}
