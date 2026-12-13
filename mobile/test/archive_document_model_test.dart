import 'package:flutter_test/flutter_test.dart';
import 'package:complitrack/data/models/archive_document_model.dart';

void main() {
  test('current QMS response keeps unclassified records unresolved', () {
    final document = ArchiveDocumentModel.fromJson({
      '_id': 'revision',
      'fileCode': 'DOC-1',
      'originalName': 'file.pdf',
      'createdAt': '2026-01-01T00:00:00Z',
      'canDownload': false,
    });
    expect(document.classLabel, 'Unknown / unclassified');
    expect(document.revisionLabel, 'Status unresolved');
    expect(document.canDownload, isFalse);
    expect(document.isVerified, isFalse);
  });

  test('working draft is not presented as an official revision', () {
    final document = ArchiveDocumentModel.fromJson({
      '_id': 'revision',
      'fileCode': 'DOC-2',
      'originalName': 'draft.pdf',
      'createdAt': '2026-01-01T00:00:00Z',
      'documentClass': 'controlled_reference',
      'revisionKind': 'working',
      'revisionState': 'draft',
      'canDownload': true,
    });
    expect(document.classLabel, 'Controlled reference');
    expect(document.revisionLabel, 'Working draft');
    expect(document.canDownload, isTrue);
  });
}
