import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../config/app_colors.dart';
import '../models/conversation.dart';
import '../providers/app_state.dart';
import '../utils/api_error.dart';
import '../utils/contact_picker.dart';
import '../utils/conversation_sort.dart';
import '../utils/message_time.dart';
import 'chat_detail_screen.dart';

class ChatListScreen extends StatefulWidget {
  const ChatListScreen({super.key});

  @override
  State<ChatListScreen> createState() => _ChatListScreenState();
}

class _ChatListScreenState extends State<ChatListScreen> {
  final _search = TextEditingController();
  List<Conversation> _items = [];
  bool _loading = true;
  String? _error;
  int _seenListVersion = -1;

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  List<Conversation> get _filtered {
    final q = _search.text.trim().toLowerCase();
    if (q.isEmpty) return _items;
    return _items.where((c) {
      final hay = [
        c.displayName,
        c.formattedPhone,
        c.phone,
        c.lastMessagePreview ?? '',
        c.assignedAgentName ?? '',
        c.transferredLabel,
      ].join(' ').toLowerCase();
      return hay.contains(q);
    }).toList();
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final v = context.watch<AppState>().conversationListVersion;
    if (v != _seenListVersion) {
      _seenListVersion = v;
      _load();
    }
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final list = await context.read<AppState>().chat.fetchConversations();
      if (mounted) {
        setState(() => _items = sortConversationsRecent(list));
      }
    } catch (e) {
      if (mounted) {
        setState(() => _error = ApiError.message(e));
      }
    } finally {
      if (mounted) {
        setState(() => _loading = false);
      }
    }
  }

  Future<void> _openConversation(Conversation c) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute<void>(
        builder: (_) => ChatDetailScreen(conversation: c),
      ),
    );
    _load();
  }

  Future<void> _startNewChat() async {
    final choice = await showModalBottomSheet<String>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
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
              padding: EdgeInsets.fromLTRB(16, 16, 16, 8),
              child: Align(
                alignment: Alignment.centerLeft,
                child: Text(
                  'New chat',
                  style: TextStyle(
                    fontWeight: FontWeight.w800,
                    fontSize: 17,
                    color: AppColors.brandBlack,
                  ),
                ),
              ),
            ),
            ListTile(
              leading: const CircleAvatar(
                backgroundColor: Color(0xFFE8F5E9),
                child: Icon(Icons.person_add_alt_1, color: AppColors.green),
              ),
              title: const Text('New number', style: TextStyle(fontWeight: FontWeight.w600)),
              subtitle: const Text('Type a WhatsApp number and start chatting'),
              onTap: () => Navigator.pop(ctx, 'number'),
            ),
            ListTile(
              leading: const CircleAvatar(
                backgroundColor: Color(0xFFE8F5E9),
                child: Icon(Icons.contacts_outlined, color: AppColors.green),
              ),
              title: const Text('From contacts', style: TextStyle(fontWeight: FontWeight.w600)),
              subtitle: const Text('Pick someone from your phone contacts'),
              onTap: () => Navigator.pop(ctx, 'contacts'),
            ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );

    if (!mounted || choice == null) {
      return;
    }
    if (choice == 'number') {
      await _newChatFromNumber();
    } else if (choice == 'contacts') {
      await _newChatFromContacts();
    }
  }

  Future<void> _newChatFromNumber() async {
    final phoneCtrl = TextEditingController();
    final nameCtrl = TextEditingController();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('New chat'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            TextField(
              controller: phoneCtrl,
              keyboardType: TextInputType.phone,
              autofocus: true,
              inputFormatters: [
                FilteringTextInputFormatter.allow(RegExp(r'[0-9+\s\-]')),
              ],
              decoration: const InputDecoration(
                labelText: 'WhatsApp number',
                hintText: 'e.g. +14381234567',
              ),
            ),
            const SizedBox(height: 12),
            TextField(
              controller: nameCtrl,
              textCapitalization: TextCapitalization.words,
              decoration: const InputDecoration(
                labelText: 'Name (optional)',
              ),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Start chat')),
        ],
      ),
    );
    if (ok != true || !mounted) {
      return;
    }
    await _createAndOpen(
      phone: phoneCtrl.text,
      name: nameCtrl.text.trim().isEmpty ? null : nameCtrl.text.trim(),
    );
  }

  Future<void> _newChatFromContacts() async {
    try {
      // Prefer native system picker (most reliable on Android 11+).
      final native = await AppContactPicker.pickOne();
      if (!mounted) return;
      if (native != null) {
        await _createAndOpen(phone: native.phone, name: native.displayName);
        return;
      }

      final withPhone = await AppContactPicker.listWithPhones();
      if (!mounted) return;
      if (withPhone.isEmpty) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('No contacts with phone numbers found.')),
        );
        return;
      }

      final selected = await showModalBottomSheet<PickedPhoneContact>(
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
                  ? withPhone
                  : withPhone.where((c) {
                      return c.displayName.toLowerCase().contains(needle) ||
                          c.phone.toLowerCase().contains(needle);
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
                          'Choose a contact',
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
                          hintText: 'Search contacts…',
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
                            subtitle: Text(c.phone),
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
      if (selected == null || !mounted) {
        return;
      }
      await _createAndOpen(phone: selected.phone, name: selected.displayName);
    } catch (e) {
      if (kDebugMode) {
        debugPrint('new chat contacts failed: $e');
      }
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiError.message(e))),
        );
      }
    }
  }

  Future<void> _createAndOpen({required String phone, String? name}) async {
    final digits = phone.replaceAll(RegExp(r'\D'), '');
    if (digits.length < 8) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Enter a valid WhatsApp number.')),
        );
      }
      return;
    }
    try {
      final conv = await context.read<AppState>().chat.createConversation(
            phone: digits,
            customerName: name,
          );
      if (!mounted) return;
      await _openConversation(conv);
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiError.message(e))),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final admin = context.watch<AppState>().user?.role == 'admin';
    final visible = _filtered;

    if (_loading && _items.isEmpty) {
      return const Center(
        child: CircularProgressIndicator(color: AppColors.green),
      );
    }

    if (_error != null) {
      return ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(24),
        children: [
          Text(_error!, style: const TextStyle(color: Colors.red)),
          TextButton(
            onPressed: _load,
            child: const Text('Retry'),
          ),
        ],
      );
    }

    return Scaffold(
      backgroundColor: Colors.transparent,
      floatingActionButton: FloatingActionButton(
        onPressed: _startNewChat,
        backgroundColor: AppColors.green,
        foregroundColor: Colors.white,
        tooltip: 'New chat',
        child: const Icon(Icons.chat),
      ),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 6),
            child: TextField(
              controller: _search,
              onChanged: (_) => setState(() {}),
              textInputAction: TextInputAction.search,
              decoration: InputDecoration(
                hintText: 'Search name, phone, or message…',
                prefixIcon: const Icon(Icons.search, color: AppColors.green),
                suffixIcon: _search.text.isEmpty
                    ? null
                    : IconButton(
                        icon: const Icon(Icons.clear),
                        onPressed: () {
                          _search.clear();
                          setState(() {});
                        },
                      ),
                filled: true,
                fillColor: Colors.white,
                contentPadding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                  borderSide: BorderSide(color: Colors.grey.shade300),
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(14),
                  borderSide: BorderSide(color: Colors.grey.shade300),
                ),
                focusedBorder: const OutlineInputBorder(
                  borderRadius: BorderRadius.all(Radius.circular(14)),
                  borderSide: BorderSide(color: AppColors.green, width: 1.5),
                ),
                isDense: true,
              ),
            ),
          ),
          Expanded(
            child: RefreshIndicator(
              color: AppColors.green,
              onRefresh: _load,
              child: _items.isEmpty
                  ? ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.all(32),
                      children: [
                        const SizedBox(height: 48),
                        Icon(Icons.chat_bubble_outline, size: 48, color: Colors.grey.shade400),
                        const SizedBox(height: 16),
                        const Text(
                          'No chats yet',
                          textAlign: TextAlign.center,
                          style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16),
                        ),
                        const SizedBox(height: 8),
                        Text(
                          'Tap + to start a conversation from a contact or a new number.',
                          textAlign: TextAlign.center,
                          style: TextStyle(color: Colors.grey.shade600),
                        ),
                      ],
                    )
                  : visible.isEmpty
                      ? ListView(
                          physics: const AlwaysScrollableScrollPhysics(),
                          padding: const EdgeInsets.all(32),
                          children: [
                            const SizedBox(height: 40),
                            Icon(Icons.search_off, size: 44, color: Colors.grey.shade400),
                            const SizedBox(height: 12),
                            const Text(
                              'No matching chats',
                              textAlign: TextAlign.center,
                              style: TextStyle(fontWeight: FontWeight.w700),
                            ),
                          ],
                        )
                      : ListView.separated(
                          physics: const AlwaysScrollableScrollPhysics(),
                          itemCount: visible.length,
                          separatorBuilder: (_, __) => const Divider(height: 1, indent: 72),
                          itemBuilder: (context, i) {
                  final c = visible[i];
                  final title = c.displayName;
                  final phoneLabel = c.formattedPhone;
                  final stamp = MessageTimeLabel.from(c.lastMessageAt);
                  return ListTile(
                    contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 6),
                    leading: CircleAvatar(
                      backgroundColor: c.isEmergency
                          ? const Color(0xFFFEE2E2)
                          : AppColors.green.withValues(alpha: 0.12),
                      child: Text(
                        title.isNotEmpty ? title[0].toUpperCase() : '?',
                        style: TextStyle(
                          fontWeight: FontWeight.w700,
                          color: c.isEmergency ? const Color(0xFFB91C1C) : AppColors.green,
                        ),
                      ),
                    ),
                    title: Row(
                      children: [
                        Expanded(
                          child: Text(
                            title,
                            style: const TextStyle(fontWeight: FontWeight.w600),
                          ),
                        ),
                        if (admin && c.isAdminOnly)
                          Container(
                            margin: const EdgeInsets.only(left: 6),
                            padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                            decoration: BoxDecoration(
                              color: AppColors.adminBadgeBg,
                              borderRadius: BorderRadius.circular(6),
                              border: Border.all(color: const Color(0xFFFCD34D)),
                            ),
                            child: const Text(
                              'Admin only',
                              style: TextStyle(
                                fontSize: 10,
                                fontWeight: FontWeight.w600,
                                color: AppColors.adminBadgeFg,
                              ),
                            ),
                          ),
                      ],
                    ),
                    subtitle: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (c.hasProfileName && phoneLabel.isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.only(top: 2, bottom: 2),
                            child: Text(
                              phoneLabel,
                              style: const TextStyle(
                                color: AppColors.green,
                                fontSize: 12,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ),
                        Text(
                          c.lastMessagePreview ?? '',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: AppColors.muted),
                        ),
                        if (c.isTransferred)
                          Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: Text(
                              c.transferredLabel,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: const TextStyle(
                                color: Color(0xFF4338CA),
                                fontSize: 11,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        if (c.isEmergency)
                          Container(
                            margin: const EdgeInsets.only(top: 6),
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                            decoration: BoxDecoration(
                              color: const Color(0xFFFEE2E2),
                              borderRadius: BorderRadius.circular(6),
                              border: Border.all(color: const Color(0xFFFECACA)),
                            ),
                            child: const Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                Icon(Icons.warning_amber_rounded, size: 14, color: Color(0xFFB91C1C)),
                                SizedBox(width: 4),
                                Text(
                                  'EMERGENCY',
                                  style: TextStyle(
                                    fontSize: 11,
                                    fontWeight: FontWeight.w800,
                                    color: Color(0xFFB91C1C),
                                    letterSpacing: 0.3,
                                  ),
                                ),
                              ],
                            ),
                          ),
                      ],
                    ),
                    isThreeLine: c.isEmergency ||
                        c.isTransferred ||
                        (c.hasProfileName && phoneLabel.isNotEmpty),
                    trailing: Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        if (stamp != null) ...[
                          Text(
                            stamp.primary,
                            style: const TextStyle(fontSize: 10, color: AppColors.muted, fontWeight: FontWeight.w600),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            stamp.relative,
                            style: const TextStyle(fontSize: 10, color: AppColors.green),
                          ),
                        ],
                        if (c.unreadCount > 0)
                          Container(
                            margin: const EdgeInsets.only(top: 4),
                            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                            decoration: BoxDecoration(
                              color: AppColors.green,
                              borderRadius: BorderRadius.circular(20),
                            ),
                            child: Text(
                              '${c.unreadCount}',
                              style: const TextStyle(
                                color: Colors.white,
                                fontSize: 11,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                      ],
                    ),
                    onTap: () => _openConversation(c),
                  );
                          },
                        ),
            ),
          ),
        ],
      ),
    );
  }
}
