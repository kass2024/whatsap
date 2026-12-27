import 'package:intl/intl.dart';

/// Day + date + clock + relative "time ago" for inbox rows.
class MessageTimeLabel {
  const MessageTimeLabel({
    required this.primary,
    required this.relative,
  });

  /// e.g. "Mon, Dec 14 · 17:59"
  final String primary;

  /// e.g. "2 hours ago"
  final String relative;

  static MessageTimeLabel? from(DateTime? raw) {
    if (raw == null) {
      return null;
    }
    final local = raw.toLocal();
    final day = DateFormat('EEE').format(local);
    final date = DateFormat('MMM d').format(local);
    final year = local.year != DateTime.now().year ? ', ${local.year}' : '';
    final clock = DateFormat('HH:mm').format(local);
    return MessageTimeLabel(
      primary: '$day, $date$year · $clock',
      relative: _relative(local),
    );
  }

  static String _relative(DateTime local) {
    final now = DateTime.now();
    var diff = now.difference(local);
    if (diff.isNegative) {
      diff = Duration.zero;
    }
    final secs = diff.inSeconds;
    if (secs < 45) {
      return 'just now';
    }
    final mins = diff.inMinutes;
    if (mins < 60) {
      return mins == 1 ? '1 min ago' : '$mins mins ago';
    }
    final hours = diff.inHours;
    if (hours < 24) {
      return hours == 1 ? '1 hour ago' : '$hours hours ago';
    }
    final days = diff.inDays;
    if (days < 7) {
      return days == 1 ? '1 day ago' : '$days days ago';
    }
    final weeks = (days / 7).floor();
    if (weeks < 5) {
      return weeks == 1 ? '1 week ago' : '$weeks weeks ago';
    }
    final months = (days / 30).floor();
    if (months < 12) {
      return months <= 1 ? '1 month ago' : '$months months ago';
    }
    final years = (days / 365).floor();
    return years <= 1 ? '1 year ago' : '$years years ago';
  }
}
