import 'dart:io';

import 'package:http/http.dart' as http;
import 'package:path_provider/path_provider.dart';
import 'package:url_launcher/url_launcher.dart';

class MediaDownload {
  /// Downloads [url] into app documents and returns the local file.
  static Future<File> saveToDevice(String url, {String? fileName}) async {
    final uri = Uri.parse(url);
    final res = await http.get(uri).timeout(const Duration(seconds: 60));
    if (res.statusCode < 200 || res.statusCode >= 300) {
      throw Exception('Download failed (${res.statusCode}).');
    }

    final dir = await getApplicationDocumentsDirectory();
    final mediaDir = Directory('${dir.path}/wa_media');
    if (!await mediaDir.exists()) {
      await mediaDir.create(recursive: true);
    }

    var name = (fileName ?? '').trim();
    if (name.isEmpty) {
      name = uri.pathSegments.isNotEmpty ? uri.pathSegments.last : 'file';
    }
    name = name.replaceAll(RegExp(r'[^\w.\-]+'), '_');
    if (name.isEmpty) name = 'file_${DateTime.now().millisecondsSinceEpoch}';

    final file = File('${mediaDir.path}/$name');
    await file.writeAsBytes(res.bodyBytes, flush: true);
    return file;
  }

  static Future<void> openExternal(String url) async {
    final uri = Uri.parse(url);
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  static Future<void> openLocalFile(File file) async {
    final uri = Uri.file(file.path);
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }
}
