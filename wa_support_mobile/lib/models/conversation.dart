class Conversation {
  Conversation({
    required this.id,
    required this.phone,
    this.customerName,
    this.lastMessageAt,
    this.lastMessagePreview,
    required this.unreadCount,
    this.assignedTo,
    this.assignedAgentName,
    this.status,
    this.isAdminOnly = false,
    this.isEmergency = false,
    this.emergencyReason,
  });

  final int id;
  final String phone;
  final String? customerName;
  final DateTime? lastMessageAt;
  final String? lastMessagePreview;
  final int unreadCount;
  final int? assignedTo;
  final String? assignedAgentName;
  final String? status;
  final bool isAdminOnly;
  final bool isEmergency;
  final String? emergencyReason;

  /// Digits-only phone with leading +.
  String get formattedPhone {
    final digits = phone.replaceAll(RegExp(r'\D+'), '');
    return digits.isEmpty ? '' : '+$digits';
  }

  bool get hasProfileName => (customerName ?? '').trim().isNotEmpty;

  bool get isTransferred => assignedTo != null;

  String get transferredLabel {
    final name = (assignedAgentName ?? '').trim();
    if (name.isNotEmpty) return 'Transferred to: $name';
    if (assignedTo != null) return 'Transferred to: #$assignedTo';
    return '';
  }

  /// Prefer WhatsApp profile name; otherwise phone number.
  String get displayName {
    final name = (customerName ?? '').trim();
    if (name.isNotEmpty) return name;
    final p = formattedPhone;
    return p.isNotEmpty ? p : 'Unknown';
  }

  Conversation copyWith({
    int? id,
    String? phone,
    String? customerName,
    DateTime? lastMessageAt,
    String? lastMessagePreview,
    int? unreadCount,
    int? assignedTo,
    String? assignedAgentName,
    String? status,
    bool? isAdminOnly,
    bool? isEmergency,
    String? emergencyReason,
  }) {
    return Conversation(
      id: id ?? this.id,
      phone: phone ?? this.phone,
      customerName: customerName ?? this.customerName,
      lastMessageAt: lastMessageAt ?? this.lastMessageAt,
      lastMessagePreview: lastMessagePreview ?? this.lastMessagePreview,
      unreadCount: unreadCount ?? this.unreadCount,
      assignedTo: assignedTo ?? this.assignedTo,
      assignedAgentName: assignedAgentName ?? this.assignedAgentName,
      status: status ?? this.status,
      isAdminOnly: isAdminOnly ?? this.isAdminOnly,
      isEmergency: isEmergency ?? this.isEmergency,
      emergencyReason: emergencyReason ?? this.emergencyReason,
    );
  }

  factory Conversation.fromJson(Map<String, dynamic> j) {
    String? agentName;
    final agent = j['assigned_agent'];
    if (agent is Map) {
      final n = (agent['name'] as String?)?.trim();
      final e = (agent['email'] as String?)?.trim();
      if (n != null && n.isNotEmpty) {
        agentName = n;
      } else if (e != null && e.isNotEmpty) {
        agentName = e;
      }
    }

    return Conversation(
      id: j['id'] as int,
      phone: j['phone'] as String,
      customerName: j['customer_name'] as String?,
      lastMessageAt: j['last_message_at'] != null
          ? DateTime.tryParse(j['last_message_at'] as String)
          : null,
      lastMessagePreview: j['last_message_preview'] as String?,
      unreadCount: (j['unread_count'] as num?)?.toInt() ?? 0,
      assignedTo: (j['assigned_to'] as num?)?.toInt(),
      assignedAgentName: agentName,
      status: j['status'] as String?,
      isAdminOnly: j['is_admin_only'] as bool? ?? false,
      isEmergency: j['is_emergency'] as bool? ?? false,
      emergencyReason: j['emergency_reason'] as String?,
    );
  }
}
