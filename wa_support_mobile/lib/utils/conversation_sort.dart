import '../models/conversation.dart';
import 'emergency_keywords.dart';

/// Apply local emergency detection for badges only, then sort by newest
/// last_message_at (matches web inbox — emergency does not reorder the list).
List<Conversation> sortConversationsRecent(List<Conversation> input) {
  final list = input.map((c) {
    if (c.isEmergency) {
      return c;
    }
    if (EmergencyKeywords.matches(c.lastMessagePreview)) {
      return c.copyWith(isEmergency: true, emergencyReason: 'Keyword match');
    }
    return c;
  }).toList();
  list.sort((a, b) {
    final at = a.lastMessageAt?.millisecondsSinceEpoch ?? 0;
    final bt = b.lastMessageAt?.millisecondsSinceEpoch ?? 0;
    return bt.compareTo(at);
  });
  return list;
}
