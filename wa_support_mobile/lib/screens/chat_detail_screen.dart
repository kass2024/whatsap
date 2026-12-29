import 'dart:async';
import 'dart:io';

import 'package:audioplayers/audioplayers.dart';
import 'package:file_selector/file_selector.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_contacts/flutter_contacts.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:path_provider/path_provider.dart';
import 'package:provider/provider.dart';
import 'package:record/record.dart';
import 'package:url_launcher/url_launcher.dart';

import '../config/app_colors.dart';
import '../models/chat_message.dart';
import '../models/conversation.dart';
import '../providers/app_state.dart';
import '../services/chat_service.dart';
import '../utils/api_error.dart';
import '../utils/media_download.dart';
import '../widgets/whatsapp_chat_composer.dart';
import 'admin_phones_screen.dart';

/// Merges by DB id so poll + send cannot duplicate the same message in the list.
List<ChatMessage> _mergeMessagesById(List<ChatMessage> base, Iterable<ChatMessage> extra) {
  final map = <int, ChatMessage>{for (final m in base) m.id: m};
  for (final m in extra) {
    map[m.id] = m;
  }
  final out = map.values.toList()..sort((a, b) => a.id.compareTo(b.id));
  return out;
}

class ChatDetailScreen extends StatefulWidget {
  const ChatDetailScreen({super.key, required this.conversation});

  final Conversation conversation;

  @override
  State<ChatDetailScreen> createState() => _ChatDetailScreenState();
}

class _ChatDetailScreenState extends State<ChatDetailScreen> {
  final _text = TextEditingController();
  final _scroll = ScrollController();
  late Conversation _conv;
  List<ChatMessage> _messages = [];
  SessionStatus? _session;
  List<AgentSummary> _agents = [];
  bool _loading = true;
  String? _error;
  Timer? _poll;
  int _maxId = 0;
  final _audio = AudioPlayer();
  final _recorder = AudioRecorder();
  bool _holdRecording = false;
  String? _holdRecordPath;

  ChatService get _chat => context.read<AppState>().chat;

  bool _admin = false;
  bool _superadmin = false;
  var _bootStarted = false;

  bool _isTransferEligibleRole(String? misRole) {
    final compact = (misRole ?? '')
        .trim()
        .toLowerCase()
        .replaceAll(RegExp(r'[\s_\-]+'), '');
    if (compact.isEmpty || compact == 'agent' || compact.contains('company')) {
      return false;
    }
    const allowed = {
      'staff',
      'staffadmin',
      'superadmin',
      'director',
      'secretary',
      'accountant',
      'admissionmanager',
      'admin',
    };
    return allowed.contains(compact);
  }

  /// HQ roles only (no MIS agent / company). Admin-only chats stay admin/superadmin.
  List<AgentSummary> get _transferCandidates {
    final base = _agents.where((a) => _isTransferEligibleRole(a.misRole)).toList();
    if (_conv.isAdminOnly) {
      return base.where((a) => a.role == 'admin' || a.isSuperadmin).toList();
    }
    return base;
  }

  /// Ensures [DropdownButton] always has exactly one item matching [Conversation.assignedTo]
  /// (avoids crash when assignee is not in the filtered list, e.g. role mismatch).
  List<AgentSummary> _dropdownAgentRows() {
    final byId = <int, AgentSummary>{};
    for (final a in _transferCandidates) {
      byId[a.id] = a;
    }
    final aid = _conv.assignedTo;
    if (aid != null && !byId.containsKey(aid)) {
      byId[aid] = AgentSummary(
        id: aid,
        name: 'Transferred user #$aid',
        email: null,
        role: 'admin',
      );
    }
    final list = byId.values.toList()
      ..sort((a, b) => a.name.toLowerCase().compareTo(b.name.toLowerCase()));
    return list;
  }

  bool get _canReply {
    if (_superadmin) return true;
    if (_conv.assignedTo == null) return true;
    final me = context.read<AppState>().user?.id;
    return me != null && me == _conv.assignedTo;
  }

  @override
  void initState() {
    super.initState();
    _conv = widget.conversation;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final u = context.read<AppState>().user;
    _admin = u?.role == 'admin';
    _superadmin = u?.isSuperadmin == true;
    if (!_bootStarted) {
      _bootStarted = true;
      _bootstrap();
    }
  }

  Future<void> _bootstrap() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      // Parallel load — critical path is messages; other calls soft-fail on slow Oppo/Android 11 networks.
      Future<T?> soft<T>(Future<T> f) async {
        try {
          return await f;
        } catch (_) {
          return null;
        }
      }

      final msgsFuture = _chat.fetchMessages(_conv.id);
      final sessFuture = soft(_chat.sessionStatus(_conv.id));
      final freshFuture = soft(_chat.fetchConversation(_conv.id));
      final agentsFuture = soft(_chat.fetchAgents());
      soft(_chat.markRead(_conv.id)); // fire-and-forget

      final msgs = await msgsFuture;
      final sess = await sessFuture;
      final fresh = await freshFuture;
      final rawAgents = await agentsFuture ?? <AgentSummary>[];
      final seen = <int>{};
      final agents = [
        for (final a in rawAgents)
          if (seen.add(a.id)) a,
      ];

      _maxId = msgs.isEmpty ? 0 : msgs.map((m) => m.id).reduce((a, b) => a > b ? a : b);
      if (mounted) {
        setState(() {
          _messages = msgs;
          _session = sess;
          if (fresh != null) _conv = fresh;
          _agents = agents;
          _loading = false;
        });
      }
      _scrollBottom();
      _startPoll();
    } catch (e) {
      if (mounted) {
        setState(() {
          _error = ApiError.message(e);
          _loading = false;
        });
      }
    }
  }

  Future<void> _transfer(int? userId) async {
    try {
      await _chat.transferConversation(_conv.id, userId);
      if (!mounted) return;

      final me = context.read<AppState>().user?.id;
      final keepOpen = userId == null || (me != null && me == userId);

      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            userId == null
                ? 'Chat unassigned — all staff can reply.'
                : 'Chat transferred. Staff notified by email and WhatsApp.',
          ),
        ),
      );

      if (keepOpen) {
        try {
          final fresh = await _chat.fetchConversation(_conv.id);
          if (mounted) setState(() => _conv = fresh);
        } catch (_) {
          // Ignore refresh errors when we still own the chat.
        }
      } else {
        // After transferring away, this staff may no longer open the chat — return to inbox.
        Navigator.of(context).pop(true);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text(ApiError.message(e))),
        );
      }
    }
  }

  String _transferLabelFor(AgentSummary a) {
    final role = (a.misRole ?? '').trim();
    return role.isNotEmpty ? '${a.name} ($role)' : a.name;
  }

  String get _selectedTransferLabel {
    final id = _conv.assignedTo;
    if (id == null) {
      return 'Unassigned (all staff)';
    }
    for (final a in _dropdownAgentRows()) {
      if (a.id == id) {
        return _transferLabelFor(a);
      }
    }
    return 'Transferred user #$id';
  }

  Future<void> _openTransferSearch() async {
    if (!_canReply) return;
    final rows = _dropdownAgentRows();
    final result = await showModalBottomSheet<_TransferPick>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (ctx) {
        var query = '';
        return StatefulBuilder(
          builder: (ctx, setModal) {
            final q = query.trim().toLowerCase();
            final filtered = q.isEmpty
                ? rows
                : rows.where((a) {
                    final hay = '${a.name} ${a.misRole ?? ''} ${a.email ?? ''}'.toLowerCase();
                    return hay.contains(q);
                  }).toList();
            return Padding(
              padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(ctx).bottom),
              child: SizedBox(
                height: MediaQuery.sizeOf(ctx).height * 0.72,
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
                    Padding(
                      padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
                      child: Row(
                        children: [
                          const Expanded(
                            child: Text(
                              'Transfer chat',
                              style: TextStyle(
                                fontWeight: FontWeight.w800,
                                fontSize: 17,
                                color: AppColors.brandBlack,
                              ),
                            ),
                          ),
                          IconButton(
                            onPressed: () => Navigator.pop(ctx),
                            icon: const Icon(Icons.close),
                          ),
                        ],
                      ),
                    ),
                    Padding(
                      padding: const EdgeInsets.symmetric(horizontal: 16),
                      child: TextField(
                        autofocus: true,
                        onChanged: (v) => setModal(() => query = v),
                        decoration: InputDecoration(
                          hintText: 'Search staff by name or role…',
                          prefixIcon: const Icon(Icons.search, color: AppColors.green),
                          filled: true,
                          fillColor: const Color(0xFFF8FAF8),
                          border: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: BorderSide(color: AppColors.green.withValues(alpha: 0.3)),
                          ),
                          enabledBorder: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: BorderSide(color: AppColors.green.withValues(alpha: 0.3)),
                          ),
                          focusedBorder: OutlineInputBorder(
                            borderRadius: BorderRadius.circular(12),
                            borderSide: const BorderSide(color: AppColors.green, width: 1.5),
                          ),
                          isDense: true,
                        ),
                      ),
                    ),
                    const SizedBox(height: 8),
                    Expanded(
                      child: ListView(
                        children: [
                          ListTile(
                            leading: Icon(
                              Icons.groups_outlined,
                              color: _conv.assignedTo == null ? AppColors.green : AppColors.muted,
                            ),
                            title: const Text(
                              'Unassigned (all staff)',
                              style: TextStyle(fontWeight: FontWeight.w600),
                            ),
                            trailing: _conv.assignedTo == null
                                ? const Icon(Icons.check_circle, color: AppColors.green)
                                : null,
                            onTap: () => Navigator.pop(ctx, const _TransferPick.unassigned()),
                          ),
                          const Divider(height: 1),
                          if (filtered.isEmpty)
                            const Padding(
                              padding: EdgeInsets.all(24),
                              child: Center(
                                child: Text(
                                  'No matching staff',
                                  style: TextStyle(color: AppColors.muted),
                                ),
                              ),
                            )
                          else
                            ...filtered.map(
                              (a) => ListTile(
                                leading: CircleAvatar(
                                  backgroundColor: AppColors.green.withValues(alpha: 0.12),
                                  child: Text(
                                    a.name.isNotEmpty ? a.name[0].toUpperCase() : '?',
                                    style: const TextStyle(
                                      color: AppColors.green,
                                      fontWeight: FontWeight.w700,
                                    ),
                                  ),
                                ),
                                title: Text(
                                  a.name,
                                  style: const TextStyle(fontWeight: FontWeight.w600),
                                ),
                                subtitle: Text(
                                  ((a.misRole ?? 'staff').trim().isEmpty)
                                      ? 'staff'
                                      : a.misRole!.trim(),
                                ),
                                trailing: _conv.assignedTo == a.id
                                    ? const Icon(Icons.check_circle, color: AppColors.green)
                                    : null,
                                onTap: () => Navigator.pop(ctx, _TransferPick.user(a.id)),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            );
          },
        );
      },
    );
    if (result == null || !mounted) {
      return;
    }
    await _transfer(result.userId);
  }

  void _startPoll() {
    _poll?.cancel();
    _poll = Timer.periodic(const Duration(seconds: 2), (_) async {
      try {
        final next = await _chat.poll(_conv.id, _maxId);
        if (next.isEmpty || !mounted) {
          return;
        }
        setState(() {
          _messages = _mergeMessagesById(_messages, next);
          for (final m in next) {
            if (m.id > _maxId) {
              _maxId = m.id;
            }
          }
        });
        _scrollBottom();
      } catch (_) {}
    });
  }

  void _scrollBottom() {
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (_scroll.hasClients) {
        _scroll.jumpTo(_scroll.position.maxScrollExtent);
      }
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    _text.dispose();
    _scroll.dispose();
    _audio.dispose();
    _recorder.dispose();
    super.dispose();
  }

  bool get _sessionActive => _session?.active == true;

  Future<void> _sendText() async {
    final t = _text.text.trim();
    if (t.isEmpty) {
      return;
    }
    _text.clear();
    try {
      final m = await _chat.sendText(_conv.id, t);
      setState(() {
        _messages = _mergeMessagesById(_messages, [m]);
        if (m.id > _maxId) {
          _maxId = m.id;
        }
      });
      _scrollBottom();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  Future<void> _pick(ImageSource src) async {
    final picker = ImagePicker();
    final x = await picker.pickImage(source: src, imageQuality: 85);
    if (x == null) {
      return;
    }
    try {
      final m = await _chat.sendMedia(_conv.id, File(x.path));
      setState(() {
        _messages = _mergeMessagesById(_messages, [m]);
        if (m.id > _maxId) {
          _maxId = m.id;
        }
      });
      _scrollBottom();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  Future<void> _pickFile() async {
    final picked = await openFile();
    if (picked == null) {
      return;
    }
    try {
      final m = await _chat.sendMedia(_conv.id, File(picked.path));
      setState(() {
        _messages = _mergeMessagesById(_messages, [m]);
        if (m.id > _maxId) {
          _maxId = m.id;
        }
      });
      _scrollBottom();
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  Future<void> _beginHoldRecord() async {
    if (await _recorder.hasPermission() != true) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Microphone permission is required to record.')),
        );
      }
      return;
    }
    final dir = await getTemporaryDirectory();
    _holdRecordPath = '${dir.path}/wa_hold_${DateTime.now().millisecondsSinceEpoch}.m4a';
    await _recorder.start(
      const RecordConfig(encoder: AudioEncoder.aacLc),
      path: _holdRecordPath!,
    );
    if (mounted) {
      setState(() => _holdRecording = true);
    }
  }

  Future<void> _endHoldRecord() async {
    if (!_holdRecording) {
      return;
    }
    await _recorder.stop();
    if (mounted) {
      setState(() => _holdRecording = false);
    }
    final path = _holdRecordPath;
    _holdRecordPath = null;
    if (path == null) {
      return;
    }
    try {
      final file = File(path);
      if (!await file.exists() || await file.length() < 400) {
        return;
      }
      final m = await _chat.sendMedia(_conv.id, file);
      if (mounted) {
        setState(() {
          _messages = _mergeMessagesById(_messages, [m]);
          if (m.id > _maxId) {
            _maxId = m.id;
          }
        });
        _scrollBottom();
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  String get _e164Phone {
    final raw = _conv.phone.trim();
    return raw.startsWith('+') ? raw : '+$raw';
  }

  Future<void> _callCustomer() async {
    final uri = Uri.parse('tel:$_e164Phone');
    try {
      final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
      if (!ok && mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Unable to open the phone app.')),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  Future<void> _addToContacts() async {
    final display = (_conv.customerName != null && _conv.customerName!.trim().isNotEmpty)
        ? _conv.customerName!.trim()
        : 'Customer $_e164Phone';
    try {
      final status = await FlutterContacts.permissions.request(PermissionType.readWrite);
      final granted = status == PermissionStatus.granted || status == PermissionStatus.limited;
      if (!granted) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            const SnackBar(content: Text('Allow contacts access to save this number.')),
          );
        }
        return;
      }
      final contact = Contact(
        name: Name(first: display),
        phones: [Phone(number: _e164Phone, label: const Label(PhoneLabel.mobile))],
      );
      await FlutterContacts.create(contact);
      if (mounted) {
        HapticFeedback.mediumImpact();
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Contact saved on this device')),
        );
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  Future<void> _sendDocumentTemplate() async {
    final picked = await openFile(
      acceptedTypeGroups: const [
        XTypeGroup(
          label: 'Documents',
          extensions: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
          uniformTypeIdentifiers: [
            'com.adobe.pdf',
            'com.microsoft.word.doc',
            'org.openxmlformats.wordprocessingml.document',
            'com.microsoft.excel.xls',
            'org.openxmlformats.spreadsheetml.sheet',
            'com.microsoft.powerpoint.ppt',
            'org.openxmlformats.presentationml.presentation',
            'public.plain-text',
            'public.comma-separated-values-text',
          ],
        ),
      ],
    );
    if (picked == null) {
      return;
    }
    try {
      await _chat.sendTemplateDocument(_conv.id, File(picked.path));
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Document template sent to customer.')),
        );
      }
      final msgs = await _chat.fetchMessages(_conv.id);
      final sess = await _chat.sessionStatus(_conv.id);
      if (mounted) {
        setState(() {
          _messages = msgs;
          _session = sess;
          _maxId = msgs.isEmpty ? 0 : msgs.map((m) => m.id).reduce((a, b) => a > b ? a : b);
        });
        _scrollBottom();
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  Future<void> _sendSmartFollowup() async {
    try {
      await _chat.sendSmartTemplate(_conv.id, 'session_followup');
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Staff follow-up template sent.')),
        );
      }
      final msgs = await _chat.fetchMessages(_conv.id);
      final sess = await _chat.sessionStatus(_conv.id);
      if (mounted) {
        setState(() {
          _messages = msgs;
          _session = sess;
          _maxId = msgs.isEmpty ? 0 : msgs.map((m) => m.id).reduce((a, b) => a > b ? a : b);
        });
        _scrollBottom();
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  Future<void> _openTemplateDialog() async {
    final nameCtrl = TextEditingController(text: 'pcvc_staff_followup');
    final langCtrl = TextEditingController(text: 'en');
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Send template'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            FilledButton.icon(
              onPressed: () => Navigator.pop(ctx, null),
              icon: const Icon(Icons.auto_awesome),
              label: const Text('Use smart staff follow-up'),
            ),
            const SizedBox(height: 12),
            const Text('Or send another approved Meta template:', style: TextStyle(fontSize: 12)),
            TextField(
              controller: nameCtrl,
              decoration: const InputDecoration(
                labelText: 'Template name',
              ),
            ),
            TextField(
              controller: langCtrl,
              decoration: const InputDecoration(labelText: 'Language code'),
            ),
          ],
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Send')),
        ],
      ),
    );
    if (ok == null) {
      await _sendSmartFollowup();
      return;
    }
    if (ok != true) {
      return;
    }
    final name = nameCtrl.text.trim();
    final lang = langCtrl.text.trim();
    if (name.isEmpty || lang.isEmpty) {
      return;
    }
    try {
      await _chat.sendTemplate(_conv.id, name, lang);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Template sent')),
        );
      }
      final sess = await _chat.sessionStatus(_conv.id);
      if (mounted) {
        setState(() => _session = sess);
      }
    } catch (e) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(ApiError.message(e))));
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final title = _conv.displayName;
    final hasName = _conv.hasProfileName;
    final df = DateFormat.Hm();

    return Scaffold(
      backgroundColor: AppColors.pageBg,
      resizeToAvoidBottomInset: true,
      appBar: AppBar(
        title: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(title),
            if (_e164Phone.isNotEmpty)
              Text(
                _e164Phone,
                style: TextStyle(
                  fontSize: 12,
                  color: hasName ? AppColors.green : Colors.grey.shade700,
                  fontWeight: FontWeight.w600,
                ),
              ),
            if (_conv.isEmergency)
              const Text(
                'EMERGENCY priority',
                style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Color(0xFFB91C1C)),
              ),
            if (_admin && _conv.isAdminOnly)
              const Text(
                'Admin-only · hidden from staff',
                style: TextStyle(fontSize: 11, fontWeight: FontWeight.w500),
              ),
          ],
        ),
        actions: [
          IconButton(
            tooltip: 'Call',
            icon: const Icon(Icons.phone_outlined),
            color: AppColors.green,
            onPressed: _callCustomer,
          ),
          IconButton(
            tooltip: 'Add to contacts',
            icon: const Icon(Icons.person_add_alt_1_outlined),
            onPressed: _addToContacts,
          ),
          PopupMenuButton<String>(
            tooltip: 'More',
            icon: const Icon(Icons.more_vert),
            onSelected: (v) {
              if (v == 'call') {
                _callCustomer();
              } else if (v == 'contacts') {
                _addToContacts();
              }
            },
            itemBuilder: (ctx) => const [
              PopupMenuItem(
                value: 'call',
                child: ListTile(
                  leading: Icon(Icons.phone_outlined),
                  title: Text('Call customer'),
                  contentPadding: EdgeInsets.zero,
                ),
              ),
              PopupMenuItem(
                value: 'contacts',
                child: ListTile(
                  leading: Icon(Icons.contact_page_outlined),
                  title: Text('Add to contacts'),
                  contentPadding: EdgeInsets.zero,
                ),
              ),
            ],
          ),
        ],
      ),
      body: Column(
        children: [
          if (_conv.isEmergency)
            MaterialBanner(
              backgroundColor: const Color(0xFFFEE2E2),
              leading: const Icon(Icons.warning_amber_rounded, color: Color(0xFFB91C1C)),
              content: Text(
                _conv.emergencyReason?.isNotEmpty == true
                    ? 'EMERGENCY — ${_conv.emergencyReason}'
                    : 'EMERGENCY — priority conversation',
                style: const TextStyle(
                  color: Color(0xFFB91C1C),
                  fontSize: 13,
                  fontWeight: FontWeight.w700,
                ),
              ),
              actions: const [SizedBox.shrink()],
            ),
          if (_admin && _conv.isAdminOnly)
            MaterialBanner(
              backgroundColor: const Color(0xFFFFFBEB),
              content: const Text(
                'This number is on the restricted list. Regular staff cannot access this thread.',
                style: TextStyle(color: Color(0xFF92400E), fontSize: 13),
              ),
              actions: [
                TextButton(
                  onPressed: () {
                    Navigator.of(context).push<void>(
                      MaterialPageRoute<void>(builder: (_) => const AdminPhonesScreen()),
                    );
                  },
                  child: const Text('Edit list'),
                ),
              ],
            ),
          if (_session != null && !_sessionActive && _canReply)
            MaterialBanner(
              backgroundColor: const Color(0xFFECFDF5),
              content: const Text(
                'You can message and attach files now. Delivery uses WhatsApp business templates automatically — no template name needed.',
                style: TextStyle(color: Color(0xFF065F46), fontSize: 13),
              ),
              actions: const [SizedBox.shrink()],
            ),
          if (!_canReply)
            MaterialBanner(
              backgroundColor: const Color(0xFFEFF6FF),
              content: const Text(
                'This chat was transferred to another staff member. Only that staff member or a MIS superadmin can reply.',
                style: TextStyle(color: Color(0xFF1E3A5F), fontSize: 13),
              ),
              actions: const [SizedBox.shrink()],
            ),
          Container(
            width: double.infinity,
            margin: const EdgeInsets.fromLTRB(12, 8, 12, 0),
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
            decoration: BoxDecoration(
              color: Colors.white,
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: AppColors.brandBlack.withValues(alpha: 0.08)),
              boxShadow: [
                BoxShadow(
                  color: AppColors.green.withValues(alpha: 0.06),
                  blurRadius: 8,
                  offset: const Offset(0, 2),
                ),
              ],
            ),
            child: InkWell(
              onTap: _canReply ? _openTransferSearch : null,
              borderRadius: BorderRadius.circular(10),
              child: Row(
                children: [
                  const Icon(Icons.swap_horiz_rounded, size: 22, color: AppColors.green),
                  const SizedBox(width: 8),
                  const Text(
                    'Transfer',
                    style: TextStyle(fontWeight: FontWeight.w700, color: AppColors.brandBlack),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                      decoration: BoxDecoration(
                        color: const Color(0xFFF8FAF8),
                        borderRadius: BorderRadius.circular(10),
                        border: Border.all(color: AppColors.green.withValues(alpha: 0.35)),
                      ),
                      child: Row(
                        children: [
                          const Icon(Icons.search, size: 18, color: AppColors.green),
                          const SizedBox(width: 8),
                          Expanded(
                            child: Text(
                              _selectedTransferLabel,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                fontWeight: FontWeight.w600,
                                color: _canReply ? AppColors.brandBlack : AppColors.muted,
                              ),
                            ),
                          ),
                          Icon(
                            Icons.expand_more,
                            color: _canReply ? AppColors.muted : Colors.grey.shade400,
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
          Expanded(
            child: _loading
                ? const Center(child: CircularProgressIndicator(color: AppColors.green))
                : _error != null
                    ? Center(child: Text(_error!))
                    : Container(
                        color: const Color(0xFFECE5DD),
                        child: ListView.builder(
                        controller: _scroll,
                        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 10),
                        itemCount: _messages.length,
                        itemBuilder: (context, i) {
                          final m = _messages[i];
                          final align =
                              m.isAgent ? Alignment.centerRight : Alignment.centerLeft;
                          final bg = m.isAgent ? AppColors.green : Colors.white;
                          return Align(
                            alignment: align,
                            child: ConstrainedBox(
                              constraints: BoxConstraints(
                                maxWidth: MediaQuery.sizeOf(context).width * 0.82,
                              ),
                              child: DecoratedBox(
                                decoration: BoxDecoration(
                                  color: bg,
                                  borderRadius: BorderRadius.circular(12),
                                  border: m.isAgent
                                      ? null
                                      : Border.all(color: AppColors.border),
                                  boxShadow: [
                                    BoxShadow(
                                      color: Colors.black.withValues(alpha: 0.04),
                                      blurRadius: 4,
                                      offset: const Offset(0, 1),
                                    ),
                                  ],
                                ),
                                child: Padding(
                                  padding: const EdgeInsets.all(10),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      _MessageBody(message: m, audioPlayer: _audio),
                                      const SizedBox(height: 4),
                                      Text(
                                        df.format(m.createdAt.toLocal()),
                                        style: TextStyle(
                                          fontSize: 10,
                                          color: m.isAgent
                                              ? Colors.white70
                                              : AppColors.muted,
                                        ),
                                      ),
                                    ],
                                  ),
                                ),
                              ),
                            ),
                          );
                        },
                      ),
                      ),
          ),
          if (!_canReply)
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
              child: Text(
                'Reply disabled — chat transferred to another staff member.',
                style: TextStyle(fontSize: 13, color: Colors.grey.shade800),
              ),
            )
          else ...[
            if (_holdRecording)
              Material(
                color: Colors.red.shade50,
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 10, horizontal: 16),
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Icon(Icons.fiber_manual_record, color: Colors.red.shade700, size: 14),
                      const SizedBox(width: 10),
                      Text(
                        'Recording… release to send',
                        style: TextStyle(
                          color: Colors.red.shade900,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            WhatsAppChatComposer(
              controller: _text,
              recordingHold: _holdRecording,
              onSend: _sendText,
              onAttach: _showAttachSheet,
              onHoldRecordStart: _beginHoldRecord,
              onHoldRecordEnd: _endHoldRecord,
            ),
          ],
        ],
      ),
    );
  }

  void _showAttachSheet() {
    showModalBottomSheet<void>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera),
              title: const Text('Camera'),
              onTap: () {
                Navigator.pop(ctx);
                _pick(ImageSource.camera);
              },
            ),
            ListTile(
              leading: const Icon(Icons.photo_library),
              title: const Text('Gallery'),
              onTap: () {
                Navigator.pop(ctx);
                _pick(ImageSource.gallery);
              },
            ),
            ListTile(
              leading: const Icon(Icons.attach_file),
              title: const Text('File / document'),
              onTap: () {
                Navigator.pop(ctx);
                _pickFile();
              },
            ),
          ],
        ),
      ),
    );
  }
}

class _MessageBody extends StatelessWidget {
  const _MessageBody({required this.message, required this.audioPlayer});

  final ChatMessage message;
  final AudioPlayer audioPlayer;

  Future<void> _download(BuildContext context, String url, {String? name}) async {
    final messenger = ScaffoldMessenger.of(context);
    messenger.showSnackBar(const SnackBar(content: Text('Downloading…')));
    try {
      final file = await MediaDownload.saveToDevice(url, fileName: name);
      messenger.hideCurrentSnackBar();
      messenger.showSnackBar(
        SnackBar(
          content: Text('Saved: ${file.path.split(Platform.pathSeparator).last}'),
          action: SnackBarAction(
            label: 'Open',
            onPressed: () => MediaDownload.openLocalFile(file),
          ),
        ),
      );
    } catch (e) {
      messenger.hideCurrentSnackBar();
      messenger.showSnackBar(SnackBar(content: Text(ApiError.message(e))));
    }
  }

  void _openImageViewer(BuildContext context, String url) {
    showDialog<void>(
      context: context,
      builder: (ctx) => Dialog(
        insetPadding: const EdgeInsets.all(12),
        backgroundColor: Colors.black,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Align(
              alignment: Alignment.centerRight,
              child: IconButton(
                icon: const Icon(Icons.close, color: Colors.white),
                onPressed: () => Navigator.pop(ctx),
              ),
            ),
            Flexible(
              child: InteractiveViewer(
                child: Image.network(url, fit: BoxFit.contain),
              ),
            ),
            Padding(
              padding: const EdgeInsets.fromLTRB(12, 8, 12, 16),
              child: Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () => MediaDownload.openExternal(url),
                      icon: const Icon(Icons.open_in_new, color: Colors.white),
                      label: const Text('Open', style: TextStyle(color: Colors.white)),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: FilledButton.icon(
                      onPressed: () {
                        Navigator.pop(ctx);
                        _download(context, url, name: message.fileName ?? 'image.jpg');
                      },
                      icon: const Icon(Icons.download),
                      label: const Text('Download'),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final isAgent = message.isAgent;
    final accent = isAgent ? Colors.white : AppColors.green;
    final muted = isAgent ? Colors.white70 : AppColors.muted;

    if (message.messageType == 'image' && message.mediaUrl != null) {
      final u = message.mediaUrl!;
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          GestureDetector(
            onTap: () => _openImageViewer(context, u),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(8),
              child: ConstrainedBox(
                constraints: const BoxConstraints(maxHeight: 280, maxWidth: 260),
                child: Image.network(
                  u,
                  fit: BoxFit.cover,
                  loadingBuilder: (ctx, child, progress) {
                    if (progress == null) return child;
                    return const Padding(
                      padding: EdgeInsets.all(24),
                      child: SizedBox(
                        width: 28,
                        height: 28,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      ),
                    );
                  },
                  errorBuilder: (_, __, ___) => Padding(
                    padding: const EdgeInsets.all(12),
                    child: Icon(Icons.broken_image_outlined, color: muted),
                  ),
                ),
              ),
            ),
          ),
          TextButton.icon(
            onPressed: () => _download(context, u, name: message.fileName ?? 'image.jpg'),
            icon: Icon(Icons.download, size: 18, color: accent),
            label: Text('Download image', style: TextStyle(color: accent, fontSize: 13)),
          ),
        ],
      );
    }
    if (message.messageType == 'audio' && message.mediaUrl != null) {
      final u = message.mediaUrl!;
      return Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          IconButton(
            icon: Icon(Icons.play_arrow, color: accent),
            onPressed: () async {
              await audioPlayer.play(UrlSource(u));
            },
          ),
          Text('Voice / audio', style: TextStyle(color: isAgent ? Colors.white : AppColors.text)),
          IconButton(
            tooltip: 'Download',
            icon: Icon(Icons.download, color: accent),
            onPressed: () => _download(context, u, name: message.fileName ?? 'audio.ogg'),
          ),
        ],
      );
    }
    if (message.messageType == 'video' && message.mediaUrl != null) {
      final u = message.mediaUrl!;
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(Icons.videocam, size: 40, color: muted),
          Wrap(
            spacing: 4,
            children: [
              TextButton.icon(
                onPressed: () => MediaDownload.openExternal(u),
                icon: Icon(Icons.play_circle_outline, color: accent),
                label: Text('Open video', style: TextStyle(color: accent)),
              ),
              TextButton.icon(
                onPressed: () => _download(context, u, name: message.fileName ?? 'video.mp4'),
                icon: Icon(Icons.download, color: accent),
                label: Text('Download', style: TextStyle(color: accent)),
              ),
            ],
          ),
        ],
      );
    }
    if (message.messageType == 'document' && message.mediaUrl != null) {
      final u = message.mediaUrl!;
      final name = message.fileName ?? 'Document';
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          TextButton.icon(
            onPressed: () => MediaDownload.openExternal(u),
            icon: Icon(Icons.description, color: accent),
            label: Text(name, style: TextStyle(color: accent)),
          ),
          TextButton.icon(
            onPressed: () => _download(context, u, name: name),
            icon: Icon(Icons.download, size: 18, color: accent),
            label: Text('Download file', style: TextStyle(color: accent, fontSize: 13)),
          ),
        ],
      );
    }
    return Text(
      message.content ?? '',
      style: TextStyle(color: isAgent ? Colors.white : AppColors.text),
    );
  }
}

class _TransferPick {
  const _TransferPick._(this.userId);
  const _TransferPick.unassigned() : this._(null);
  const _TransferPick.user(int id) : this._(id);

  final int? userId;
}


