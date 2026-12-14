import '../models/qms_directory.dart';
import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'dart:typed_data';
import '../../core/network/api_client.dart';
import '../../core/network/api_response.dart';
import '../models/archive_document_model.dart';

class ArchiveRepository {
  final Dio _dio;
  Future<QmsDirectory> directory({QmsRole role = QmsRole.admin}) async =>
      QmsDirectory((await _dio.get<QmsRow>('/api/v1/documents/tree')).data!,
          role: role);

  Future<List<QmsRow>> browse(QmsRow filters, CancelToken token) async {
    final records = <QmsRow>[];
    for (var page = 1;; page++) {
      final result = await _dio.get<QmsRow>('/api/v1/documents',
          queryParameters: {...filters, 'page': page, 'perPage': 100},
          cancelToken: token);
      final batch = ApiResponse.list(result.data);
      records.addAll(batch);
      if (batch.isEmpty ||
          page >= (result.data!.obj('meta')['lastPage'] as int? ?? 1))
        return records;
    }
  }

  Future<QmsRow> details(String id) async =>
      (await _dio.get<QmsRow>('/api/v1/documents/${Uri.encodeComponent(id)}'))
          .data!;

  Future<void> star(QmsRow item) async {
    final folder = item['kind'] != null;
    await _dio.patch(
        '/api/v1/documents/${folder ? "folders/" : ""}${Uri.encodeComponent(item.id)}/star',
        data: {
          'starred': item['isStarred'] != true,
          if (folder && item.unit.isNotEmpty) 'unitId': item.unit
        });
  }

  Future<void> renameDocument(String id, String name) async {
    await _dio.patch('/api/v1/documents/${Uri.encodeComponent(id)}',
        data: {'operation': 'rename', 'name': name});
  }

  Future<void> createNotesFolder(QmsRow assignment, String name) async {
    await _dio.post('/api/v1/documents/folders', data: {
      'name': name,
      'folderPolicy': 'notes',
      'unitId': assignment.str('unitId'),
      'auditAssignmentId': assignment.id,
    });
  }

  Future<void> createFolder(QmsRow folder, String name) async {
    await _dio.post('/api/v1/documents/folders', data: {
      'unitId': folder.unit,
      'name': name,
      if (folder.category.isNotEmpty) 'parentId': folder.category,
      if (folder['kind'] == 'repo') ...{
        'folderPolicy': folder['folderPolicy'],
        'collegeId': folder['collegeId'],
        'auditAssignmentId': folder['auditAssignmentId']
      }
    });
  }

  Future<void> uploadFile(PlatformFile file, QmsRow fields) async {
    final bytes = await file.readAsBytes();
    await _dio.post('/api/v1/documents/upload',
        data: FormData.fromMap({
          ...fields,
          'purpose': 'qms',
          'recordType': 'file',
          'copyAuthorized': '1',
          'file': MultipartFile.fromBytes(bytes, filename: file.name)
        }));
  }

  ArchiveRepository({Dio? dio}) : _dio = dio ?? ApiClient.shared.dio;

  Future<List<ArchiveDocumentModel>> getArchiveDocuments({
    String? department,
    String? referenceStandard,
    String? dateFilter,
  }) async {
    final response = await _dio.get(
      '/api/v1/documents',
      queryParameters: {
        if (department != null &&
            department.isNotEmpty &&
            department != 'All Departments')
          'department': department,
        if (referenceStandard != null &&
            referenceStandard.isNotEmpty &&
            referenceStandard != 'All Standards' &&
            referenceStandard != 'ISO & ARTA')
          'referenceStandard': referenceStandard,
        if (dateFilter != null &&
            dateFilter.isNotEmpty &&
            dateFilter != 'Any Date')
          'dateFilter': dateFilter,
      },
    );
    return ApiResponse.list(response.data)
        .map(ArchiveDocumentModel.fromJson)
        .toList();
  }

  Future<bool> verifyChecksum(String fileId) async {
    final response =
        await _dio.get('/api/v1/documents/$fileId/verify-checksum');
    final body = ApiResponse.object(response.data);
    final verified = body['isVerified'];
    if (verified is! bool) {
      throw const FormatException(
          'The server returned an invalid checksum result.');
    }
    return verified;
  }

  Future<Uint8List> downloadArchive(String fileId,
      {bool preview = false}) async {
    final response = await _dio.get<List<int>>(
      '/api/v1/documents/${Uri.encodeComponent(fileId)}/${preview ? 'preview' : 'download'}',
      options: ApiClient.downloadOptions(),
    );
    final data = response.data;
    if (data == null) {
      throw const FormatException('The server returned an empty archive.');
    }
    return ApiClient.bytes(data);
  }

  Future<ArchiveDocumentModel> uploadEvidence({
    required String checkId,
    required String referenceStandard,
    required PlatformFile file,
    String? uploadName,
    void Function(int sent, int total)? onSendProgress,
  }) async {
    final bytes = await file.readAsBytes();
    final upload = MultipartFile.fromBytes(bytes, filename: uploadName ?? file.name);

    final response = await _dio.post(
      '/api/v1/documents/upload',
      options: Options(
        connectTimeout: const Duration(seconds: 60),
        sendTimeout: const Duration(minutes: 2),
        receiveTimeout: const Duration(minutes: 2),
      ),
      data: FormData.fromMap({
        'file': upload,
        'checkId': checkId,
        'referenceStandard': referenceStandard,
      }),
      onSendProgress: onSendProgress,
    );
    return ArchiveDocumentModel.fromJson(ApiResponse.object(response.data));
  }
}
