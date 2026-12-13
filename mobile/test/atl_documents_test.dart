import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/models/qms_directory.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/archive_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/admin/archive_repository_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 1, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

void main() {
  setUp(() =>
      dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost'));
  final tree = <String, dynamic>{
    'preferredView': 'cycles',
    'canManageOrganization': true,
    'repositoryFolders': [
      {
        '_id': 'cycle',
        'name': 'Annual IQA 2026',
        'cycleRoot': true,
        'navigationOnly': true
      },
      {
        '_id': 'folder',
        'parentId': 'cycle',
        'auditRelated': true,
        'name': 'Evidence',
        'departmentId': 'unit',
        'permissions': {'upload': true}
      }
    ],
    'units': [
      {
        '_id': 'unit',
        'name': 'Office of Quality Assurance and Continuous Improvement'
      }
    ],
    'folderOptions': {
      'leader': true,
      'units': [
        {'_id': 'unit', 'name': 'Quality'}
      ]
    }
  };
  test(
      'navigation-only folders never request documents and views carry their scope',
      () {
    final dir = QmsDirectory(tree);
    expect(dir.views.containsKey('department'), isFalse);
    expect(dir.views['auditors'], 'Auditors');
    expect(dir.query('cycles', dir.folders('cycles', {}).single), isNull);
    expect(
        dir.query('references', {})!['repositoryArea'], 'reference_standards');
    expect(dir.query('all', {})!['scope'], 'authorized');
    expect(dir.folders('my', {}).single.id, 'unit');
  });
  testWidgets(
      'ATL browses nested folders, checks files and sees all pages at 320px',
      (tester) async {
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 740);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final dio = Dio();
    addTearDown(dio.close);
    final file = <String, dynamic>{
      '_id': 'doc',
      'title': 'Audit record',
      'fileCode': 'QA-1',
      'canDownload': true,
      'recordType': 'file'
    };
    final requests = <QmsRow>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      expect(req.method, 'GET');
      final q = req.queryParameters;
      if (req.path.endsWith('/documents')) requests.add(q);
      final body = switch (req.path) {
        '/api/v1/documents/tree' => tree,
        '/api/v1/documents/b' => {
            'data': {
              '_id': 'b',
              'title': 'Paper copy',
              'recordType': 'physical-original'
            }
          },
        '/api/v1/documents/doc' => {
            'data': file,
            'versions': [file]
          },
        '/api/v1/documents/doc/verify-checksum' => {'isVerified': true},
        '/api/v1/documents' => {
            'data': [
              if (q['page'] == 1)
                file
              else
                {
                  '_id': 'b',
                  'title': 'Paper copy',
                  'recordType': 'physical-original'
                }
            ],
            'meta': {'lastPage': 2}
          },
        _ => throw StateError(req.path)
      };
      h.resolve(Response(requestOptions: req, statusCode: 200, data: body));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home: ArchiveRepositoryScreen(
                repository: ArchiveRepository(dio: dio)))));
    await tester.pumpAndSettle();
    Future<void> tap(Finder f) async {
      await tester.tap(f);
      await tester.pumpAndSettle();
    }

    final add = find.byTooltip('Add to documents');
    await tap(add);
    final menu = find.byKey(const ValueKey('picker-options'));
    expect(
        tester.getTopLeft(menu).dy, greaterThan(tester.getBottomLeft(add).dy));
    await tap(find.text('Upload DPM or standard'));
    expect(find.text('Upload reference'), findsOneWidget);
    await tap(find.byType(CloseButton));
    await tap(find.text('Annual IQA 2026'));
    expect(requests, isEmpty);
    await tap(find.text('Evidence'));
    expect(requests.length, 2);
    expect(requests.first['categoryId'], 'folder');
    expect(requests.first['unitId'], 'unit');
    expect(find.text('2 items'), findsOneWidget);
    await tap(find.byTooltip('Grid view'));
    await tap(find.text('Audit record'));
    expect(find.text('Download'), findsOneWidget);
    await tap(find.text('Verify checksum'));
    expect(find.text('Checksum verified.'), findsOneWidget);
    expect(find.text('Version history'), findsOneWidget);
    await tap(find.byType(CloseButton));
    await tap(find.text('Paper copy'));
    expect(find.text('Download'), findsNothing);
    await tap(find.byType(CloseButton));
    await tap(find.byTooltip('Filter documents'));
    await tap(find.text('All records'));
    await tap(find.text('File'));
    await tap(find.text('Apply filters'));
    expect(requests.last['recordType'], 'file');
    await tester.enterText(find.byType(TextField), 'audit');
    await tester.pump(const Duration(milliseconds: 350));
    await tester.pumpAndSettle();
    expect(requests.last['search'], 'audit');
    await tap(find.byTooltip('Up one folder'));
    expect(find.text('Evidence'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
