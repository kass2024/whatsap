import 'dart:convert';
import 'dart:io';

import '../models/chat_message.dart';
import '../models/conversation.dart';
import '../utils/api_error.dart';
import 'api_service.dart';

class AgentSummary {
  const AgentSummary({
    required this.id,
    required this.name,
    this.email,
    this.role = 'agent',
    this.misRole,
    this.isSuperadmin = false,
  });

  final int id;
  final String name;
  final String? email;

  /// `admin` or `agent` — admin-only chats may only be transferred to `admin`.
  final String role;
  final String? misRole;
  final bool isSuperadmin;

  factory AgentSummary.fromJson(Map<String, dynamic> j) {
    return AgentSummary(
      id: j['id'] as int,
      name: j['name'] as String,
      email: j['email'] as String?,
      role: j['role'] as String? ?? 'agent',
      misRole: j['mis_role'] as String?,
      isSuperadmin: j['is_superadmin'] == true,
    );
  }
}

class SessionStatus {
  SessionStatus({
    required this.active,
    this.expiresAt,
    required this.reason,
  });

  final bool active;
  final String? expiresAt;
  final String reason;

  factory SessionStatus.fromJson(Map<String, dynamic> j) {
    return SessionStatus(
      active: j['active'] as bool,
      expiresAt: j['expires_at'] as String?,
      reason: j['reason'] as String? ?? '',
    );
  }
}

class ChatService {
  ChatService(this._api);

  final ApiService _api;

  void _ensureOk(int statusCode, String body, {Set<int> ok = const {200}}) {
    if (!ok.contains(statusCode)) {
      ApiError.throwFromResponse(statusCode, body);
    }
  }

  Future<List<AgentSummary>> fetchAgents() async {
    final res = await _api.get('/agents');
    _ensureOk(res.statusCode, res.body);
    final j = jsonDecode(res.body) as Map<String, dynamic>;
    final list = j['data'] as List<dynamic>? ?? [];
    return list.map((e) => AgentSummary.fromJson(e as Map<String, dynamic>)).toList();
  }

  Future<Conversation> fetchConversation(int id) async {
    final res = await _api.get('/conversations/$id');
    _ensureOk(res.statusCode, res.body);
    return Conversation.fromJson(jsonDecode(res.body) as Map<String, dynamic>);
  }

  Future<List<Conversation>> fetchConversations() async {
    // Smaller page helps Oppo/Android 11 and slow mobile networks avoid SocketException timeouts.
    final res = await _api.get('/conversations', query: {'per_page': '80'});
    _ensureOk(res.statusCode, res.body);
    final j = jsonDecode(res.body) as Map<String, dynamic>;
    final list = j['data'] as List<dynamic>? ?? [];
    return list.map((e) => Conversation.fromJson(e as Map<String, dynamic>)).toList();
  }

  Future<Conversation> createConversation({
    required String phone,
    String? customerName,
  }) async {
    final res = await _api.postJson('/conversations', {
      'phone': phone,
      if (customerName != null && customerName.trim().isNotEmpty)
        'customer_name': customerName.trim(),
    });
    _ensureOk(res.statusCode, res.body, ok: {200, 201});
    return Conversation.fromJson(jsonDecode(res.body) as Map<String, dynamic>);
  }

  Future<SessionStatus> sessionStatus(int conversationId) async {
    final res = await _api.get('/conversations/$conversationId/session');
    _ensureOk(res.statusCode, res.body);
    return SessionStatus.fromJson(jsonDecode(res.body) as Map<String, dynamic>);
  }

  Future<List<ChatMessage>> fetchMessages(int conversationId) async {
    final res = await _api.get('/conversations/$conversationId/messages');
    _ensureOk(res.statusCode, res.body);
    final j = jsonDecode(res.body) as Map<String, dynamic>;
    final list = j['data'] as List<dynamic>? ?? [];
    return list.map((e) => ChatMessage.fromJson(e as Map<String, dynamic>)).toList();
  }

  Future<List<ChatMessage>> poll(int conversationId, int afterId) async {
    final res = await _api.get('/messages/poll', query: {
      'conversation_id': '$conversationId',
      'after_id': '$afterId',
    });
    _ensureOk(res.statusCode, res.body);
    final j = jsonDecode(res.body) as Map<String, dynamic>;
    final list = j['messages'] as List<dynamic>? ?? [];
    return list.map((e) => ChatMessage.fromJson(e as Map<String, dynamic>)).toList();
  }

  Future<void> markRead(int conversationId) async {
    await _api.postJson('/conversations/$conversationId/read', {});
  }

  Future<ChatMessage> sendText(int conversationId, String text) async {
    final res = await _api.postJson('/conversations/$conversationId/messages/text', {'text': text});
    _ensureOk(res.statusCode, res.body, ok: {201});
    return ChatMessage.fromJson(jsonDecode(res.body) as Map<String, dynamic>);
  }

  Future<ChatMessage> sendMedia(int conversationId, File file, {String? caption}) async {
    final fields = <String, String>{};
    if (caption != null && caption.isNotEmpty) {
      fields['caption'] = caption;
    }
    final res = await _api.postMultipart(
      '/conversations/$conversationId/messages/media',
      'file',
      file,
      fields: fields.isEmpty ? null : fields,
    );
    _ensureOk(res.statusCode, res.body, ok: {201});
    return ChatMessage.fromJson(jsonDecode(res.body) as Map<String, dynamic>);
  }

  Future<void> sendTemplate(
    int conversationId,
    String name,
    String language, {
    List<dynamic>? components,
  }) async {
    final res = await _api.postJson('/conversations/$conversationId/messages/template', {
      'name': name,
      'language': language,
      if (components != null) 'components': components,
    });
    _ensureOk(res.statusCode, res.body, ok: {201});
  }

  Future<List<Map<String, dynamic>>> fetchSmartTemplates() async {
    final res = await _api.get('/templates/smart');
    _ensureOk(res.statusCode, res.body);
    final j = jsonDecode(res.body) as Map<String, dynamic>;
    final list = j['data'] as List<dynamic>? ?? [];
    return list.map((e) => Map<String, dynamic>.from(e as Map)).toList();
  }

  Future<void> sendSmartTemplate(int conversationId, String key) async {
    final res = await _api.postJson(
      '/conversations/$conversationId/messages/smart-template',
      {'key': key},
    );
    _ensureOk(res.statusCode, res.body, ok: {201});
  }

  /// Send document via Meta document-header template (works outside 24h window).
  Future<void> sendTemplateDocument(int conversationId, File file, {String key = 'document_share'}) async {
    final res = await _api.postMultipart(
      '/conversations/$conversationId/messages/template-document',
      'file',
      file,
      fields: {'key': key},
    );
    _ensureOk(res.statusCode, res.body, ok: {201});
  }

  Future<void> transferConversation(int conversationId, int? userId) async {
    final res = await _api.patchJson('/conversations/$conversationId/assign', {
      'assigned_to': userId,
    });
    _ensureOk(res.statusCode, res.body);
  }

  @Deprecated('Use transferConversation')
  Future<void> assignConversation(int conversationId, int? userId) =>
      transferConversation(conversationId, userId);
}
