class EmergencyKeywords {
  EmergencyKeywords._();

  // Keep strict — broad words false-positive almost every visa chat.
  static const keywords = <String>[
    'urgent',
    'emergency',
    'asap',
    'immediately',
    'critical',
    'life threatening',
    'hospital',
    'ambulance',
    'police',
    'dharura',
    'haraka sana',
    'hatari',
    'ihutirwa',
    'byihutirwa',
    'indwara',
    'ibitaro',
    'urgence',
    'immédiatement',
    'critique',
  ];

  static bool matches(String? message) {
    if (message == null || message.trim().isEmpty) {
      return false;
    }
    final hay = message.toLowerCase();
    for (final k in keywords) {
      if (k.isNotEmpty && hay.contains(k)) {
        return true;
      }
    }
    return false;
  }
}
