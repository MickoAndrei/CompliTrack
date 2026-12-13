import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/models/qms_directory.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/archive_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/auditor/archive_review_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 2, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

void main() {
  testWidgets(
      'auditor sees assigned folders, scoped actions and shared documents',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 740);
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final tree = <String, dynamic>{
      'preferredView': 'assigned',
      'assignedAudits': [
        {'_id': 'a', 'name': 'Annual IQA'}
      ],
      'folderOptions': {
        'leader': false,
        'assignments': [
          {'_id': 'a', 'name': 'Annual IQA', 'canNotes': true, 'unitId': 'u'}
        ]
      },
      'repositoryFolders': [
        {
          '_id': 'cycle',
          'name': 'Annual cycle',
          'cycleRoot': true,
          'navigationOnly': true
        },
        {
          '_id': 'e',
          'name': 'Evidence folder',
          'departmentId': 'u',
          'auditAssignmentId': 'a',
          'folderPolicy': 'evidence',
          'parentId': 'cycle',
          'permissions': {'view': true}
        },
        {
          '_id': 'other',
          'name': 'Other folder',
          'auditAssignmentId': 'b',
          'folderPolicy': 'notes'
        },
      ]
    };
    final dir = QmsDirectory(tree, role: QmsRole.auditor);
    expect(dir.views.containsKey('references'), isFalse);
    expect(dir.views.containsKey('auditors'), isFalse);
    expect(dir.noteAssignments.single.id, 'a');
    final dio = Dio();
    addTearDown(dio.close);
    final requests = <Map>[];
    Map? folder;
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      if (req.path.endsWith('/tree')) {
        h.resolve(Response(requestOptions: req, data: tree));
        return;
      }
      if (req.path.endsWith('/folders')) {
        folder = req.data;
        h.resolve(Response(requestOptions: req, data: <String, dynamic>{}));
        return;
      }
      expect(req.path, '/api/v1/documents');
      final q = req.queryParameters;
      requests.add(q);
      h.resolve(Response(requestOptions: req, data: <String, dynamic>{
        'data': [
          {
            '_id': 'doc',
            'title': q['view'] == 'shared' ? 'Shared manual' : 'Audit file',
            'recordType': 'file'
          }
        ],
        'meta': {'lastPage': 1}
      }));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home:
                ArchiveReviewScreen(repository: ArchiveRepository(dio: dio)))));
    await tester.pumpAndSettle();
    Future<void> tap(Finder f) async {
      await tester.tap(f);
      await tester.pumpAndSettle();
    }

    expect(find.text('QMS Documents'), findsOneWidget);
    expect(find.text('Assigned Audits'), findsOneWidget);
    expect(find.text('Other folder'), findsNothing);
    expect(find.text('Evidence · Annual IQA'), findsOneWidget);
    expect(requests, isEmpty);
    await tap(find.byTooltip('Add to documents'));
    expect(find.text('Upload DPM or standard'), findsNothing);
    await tap(find.text('New internal notes folder'));
    await tester.enterText(find.byType(TextFormField), 'Field notes');
    await tap(find.text('Create folder'));
    expect(folder, {
      'name': 'Field notes',
      'folderPolicy': 'notes',
      'unitId': 'u',
      'auditAssignmentId': 'a'
    });
    await tap(find.text('Evidence folder'));
    expect(requests.last['categoryId'], 'e');
    expect(requests.last['view'], 'assigned');
    expect(find.byTooltip('Add to documents'), findsNothing);
    expect(find.text('Audit file'), findsOneWidget);
    await tap(find.byTooltip('Up one folder'));
    await tap(find.text('Assigned Audits'));
    await tap(find.text('Shared with Me'));
    expect(requests.last['view'], 'shared');
    expect(requests.last['scope'], 'authorized');
    expect(find.text('Shared manual'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
