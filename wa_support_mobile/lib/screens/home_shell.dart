import 'dart:async';

import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../branding/app_brand.dart';
import '../config/app_colors.dart';
import '../providers/app_state.dart';
import '../services/chat_service.dart';
import '../services/deep_link_service.dart';
import '../services/notification_navigation.dart';
import '../services/push_notification_service.dart';
import '../utils/contact_picker.dart';
import '../widgets/parrot_brand_logo.dart';
import '../widgets/parrot_drawer.dart';
import 'admin_phones_screen.dart';
import 'chat_detail_screen.dart';
import 'chat_list_screen.dart';
import 'dashboard_screen.dart';
import 'profile_screen.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;
  late final VoidCallback _onNotificationConversation;
  late final VoidCallback _onPickContact;
  bool _handlingPickContact = false;

  @override
  void initState() {
    super.initState();
    _onNotificationConversation = _handlePendingConversationFromNotification;
    _onPickContact = _handlePendingPickContact;
    notificationConversationIdToOpen.addListener(_onNotificationConversation);
    DeepLinkService.pendingPickContact.addListener(_onPickContact);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      // Deep links may arrive before login; flush any pending open now.
      _handlePendingConversationFromNotification();
      _handlePendingPickContact();
      unawaited(attachFirebaseNotificationOpenHandlers());
    });
  }

  @override
  void dispose() {
    notificationConversationIdToOpen.removeListener(_onNotificationConversation);
    DeepLinkService.pendingPickContact.removeListener(_onPickContact);
    super.dispose();
  }

  void _handlePendingPickContact() {
    final uri = DeepLinkService.pendingPickContact.value;
    if (uri == null || _handlingPickContact) {
      return;
    }
    DeepLinkService.pendingPickContact.value = null;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        return;
      }
      unawaited(_runWebContactPick(uri));
    });
  }

  Future<void> _runWebContactPick(Uri request) async {
    if (_handlingPickContact) {
      return;
    }
    _handlingPickContact = true;
    try {
      final returnRaw = request.queryParameters['return']?.trim() ?? '';
      final fallbackReturn =
          'https://whatsapp.parrotcanada.site/conversations?add_contact=1';

      PickedPhoneContact? picked;
      try {
        picked = await AppContactPicker.pickOne();
      } catch (e) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('$e')),
          );
        }
      }

      if (picked == null) {
        // Fall back to searchable in-app list (same as Inbox → From contacts).
        try {
          final withPhone = await AppContactPicker.listWithPhones();
          if (!mounted) {
            return;
          }
          if (withPhone.isEmpty) {
            ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(
                content: Text('No contacts with phone numbers found.'),
              ),
            );
            return;
          }
          picked = await showModalBottomSheet<PickedPhoneContact>(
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
                    height: MediaQuery.of(ctx).size.height * 0.72,
                    child: Column(
                      children: [
                        const Padding(
                          padding: EdgeInsets.fromLTRB(16, 14, 16, 8),
                          child: Text(
                            'Pick a contact',
                            style: TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 16,
                            ),
                          ),
                        ),
                        Padding(
                          padding: const EdgeInsets.symmetric(horizontal: 16),
                          child: TextField(
                            decoration: const InputDecoration(
                              hintText: 'Search contacts…',
                              prefixIcon: Icon(Icons.search),
                            ),
                            onChanged: (v) => setModal(() => q = v),
                          ),
                        ),
                        const SizedBox(height: 8),
                        Expanded(
                          child: ListView.builder(
                            itemCount: filtered.length,
                            itemBuilder: (_, i) {
                              final c = filtered[i];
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
                  );
                },
              );
            },
          );
        } catch (e) {
          if (mounted) {
            ScaffoldMessenger.of(context).showSnackBar(
              SnackBar(content: Text('$e')),
            );
          }
          return;
        }
      }

      if (picked == null) {
        return;
      }

      final base = DeepLinkService.isAllowedReturnUrl(returnRaw)
          ? returnRaw
          : fallbackReturn;
      final ret = Uri.parse(base).replace(
        queryParameters: {
          ...Uri.parse(base).queryParameters,
          'add_contact': '1',
          'add_name': picked.displayName,
          'add_phone': picked.phone,
        },
      );
      final ok = await launchUrl(ret, mode: LaunchMode.externalApplication);
      if (!ok && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Open this link in Chrome: $ret')),
        );
      }
    } finally {
      _handlingPickContact = false;
    }
  }

  void _handlePendingConversationFromNotification() {
    final id = notificationConversationIdToOpen.value;
    if (id == null) {
      return;
    }
    notificationConversationIdToOpen.value = null;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) {
        return;
      }
      unawaited(_openConversationFromPush(id));
    });
  }

  Future<void> _openConversationFromPush(int conversationId) async {
    final ChatService chat = context.read<AppState>().chat;
    try {
      final conv = await chat.fetchConversation(conversationId);
      if (!mounted) {
        return;
      }
      setState(() => _index = 1);
      await Navigator.of(context).push<void>(
        MaterialPageRoute<void>(
          builder: (_) => ChatDetailScreen(conversation: conv),
        ),
      );
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('$e')),
        );
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final admin = context.watch<AppState>().user?.role == 'admin';

    final titles = <String>[
      'Dashboard',
      'Inbox',
      if (admin) 'Admin-only numbers',
      'Profile',
    ];

    final pages = <Widget>[
      DashboardScreen(
        onOpenInbox: () => setState(() => _index = 1),
      ),
      const ChatListScreen(),
      if (admin) const AdminPhonesScreen(),
      const ProfileScreen(),
    ];

    final maxIndex = pages.length - 1;
    final safeIndex = _index.clamp(0, maxIndex);

    return Scaffold(
      backgroundColor: AppColors.pageBg,
      appBar: AppBar(
        titleSpacing: 8,
        surfaceTintColor: Colors.transparent,
        title: Row(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(10),
              child: Image.asset(
                AppBrand.logoAsset,
                width: 36,
                height: 36,
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) =>
                    const ParrotBrandMark(size: 34),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                titles[safeIndex],
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(
                  fontWeight: FontWeight.w800,
                  color: AppColors.brandBlack,
                ),
              ),
            ),
          ],
        ),
      ),
      drawer: ParrotDrawer(
        currentIndex: _index,
        onSelect: (i) {
          setState(() => _index = i);
          Navigator.of(context).pop();
        },
      ),
      body: IndexedStack(
        index: safeIndex,
        children: pages,
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: safeIndex,
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: [
          const NavigationDestination(
            icon: Icon(Icons.dashboard_outlined),
            selectedIcon: Icon(Icons.dashboard),
            label: 'Dashboard',
          ),
          const NavigationDestination(
            icon: Icon(Icons.chat_bubble_outline),
            selectedIcon: Icon(Icons.chat_bubble),
            label: 'Chats',
          ),
          if (admin)
            const NavigationDestination(
              icon: Icon(Icons.shield_outlined),
              selectedIcon: Icon(Icons.shield),
              label: 'Admin',
            ),
          const NavigationDestination(
            icon: Icon(Icons.person_outline),
            selectedIcon: Icon(Icons.person),
            label: 'Profile',
          ),
        ],
      ),
    );
  }
}
