import 'package:file_picker/file_picker.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'auth_repository.dart';

/// Types acceptés par le serveur (config campus.files.mimes) ; 20 Mio au plus.
const evidenceExtensions = [
  'pdf',
  'jpg',
  'jpeg',
  'png',
  'webp',
  'docx',
  'xlsx',
  'pptx',
];
const evidenceMaxBytes = 20 * 1024 * 1024;

/// Sélecteur natif du justificatif (ACC-07, étape 3). Aucune pièce n'est lue avant le choix.
final evidencePickerProvider = Provider<EvidencePicker>((ref) => _pick);

Future<PickedEvidence?> _pick() async {
  final file = await FilePicker.pickFile(
    type: FileType.custom,
    allowedExtensions: evidenceExtensions,
  );
  if (file == null) return null;
  return PickedEvidence(
    name: file.name,
    size: file.lengthSync() ?? await file.length() ?? 0,
    read: file.readAsBytes,
  );
}
