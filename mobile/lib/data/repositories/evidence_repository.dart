import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import '../../core/network/api_client.dart';

typedef EvidenceData = Map<String, dynamic>;

class EvidenceRepository {
  EvidenceRepository({Dio? client}) : _dio = client ?? ApiClient.shared.dio;
  final Dio _dio;
  static const _path = '/api/v1/auditee/evidence-requests';

  Future<EvidenceData> list(
      {required int page,
      required String search,
      required String requestStatus,
      required String auditStatus}) async {
    final response = await _dio.get<EvidenceData>(_path, queryParameters: {
      'page': page,
      'perPage': 12,
      if (search.isNotEmpty) 'search': search,
      if (requestStatus.isNotEmpty) 'requestStatus': requestStatus,
      if (auditStatus.isNotEmpty) 'auditStatus': auditStatus,
    });
    return response.data!;
  }

  String _url(EvidenceData record) =>
      '$_path/${record['auditId']}/${record['id']}';
  Future<EvidenceData> detail(EvidenceData record) async =>
      (await _dio.get<EvidenceData>(_url(record))).data!;

  Future<String> respond(EvidenceData detail, Map<String, String> fields,
      {required bool draft, PlatformFile? file}) async {
    final record = detail['record'] as EvidenceData;
    if (record['canRespond'] != true ||
        (fields['method'] == 'file' && record['allowUpload'] != true)) {
      throw StateError('This request is read-only.');
    }
    final body = FormData.fromMap({
      ...fields,
      'version': detail['version'],
      'submissionKey': detail['submissionKey'],
      'action': draft ? 'draft' : 'submit',
      if (file != null)
        'file': MultipartFile.fromBytes(await file.readAsBytes(),
            filename: file.name),
    });
    final response = await _dio.post<EvidenceData>(_url(record),
        data: body,
        options: Options(contentType: Headers.multipartFormDataContentType));
    return response.data!['message'] as String;
  }
}
