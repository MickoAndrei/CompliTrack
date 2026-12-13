import 'dart:typed_data';
import 'package:complitrack/data/models/user_model.dart';
import 'package:complitrack/data/models/qms_directory.dart';
import 'package:complitrack/data/repositories/auth_repository.dart';
import 'package:complitrack/data/repositories/archive_repository.dart';
import 'package:complitrack/presentation/providers/auth_provider.dart';
import 'package:complitrack/presentation/screens/auditee/my_archives_screen.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';

class _Auth extends AuthRepository {
  @override
  Future<({String? token, int? roleId, UserModel? user})>
      getSavedSession() async => (token: 'test', roleId: 3, user: null);
  @override
  Future<Uint8List?> fetchAvatar() async => null;
}

void main() {
  testWidgets('auditee browses web locations without leader or auditor actions',
      (tester) async {
    dotenv.loadFromString(envString: 'COMPLITRACK_API_URL=http://localhost');
    tester.view.devicePixelRatio = 1;
    tester.view.physicalSize = const Size(320, 740);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final tree = <String, dynamic>{
      'preferredView': 'department',
      'folderOptions': {
        'leader': true,
        'units': [
          {'_id': 'u'}
        ]
      },
      'departmentUnitIds': ['u'],
      'units': [
        {'_id': 'u', 'name': 'Department of Information Technology'}
      ]
    };
    final dir = QmsDirectory(tree, role: QmsRole.auditee);
    expect(
        dir.views.keys,
        orderedEquals([
          'my',
          'department',
          'assigned',
          'shared',
          'recent',
          'cycles',
          'starred'
        ]));
    final dio = Dio();
    addTearDown(dio.close);
    final doc = <String, dynamic>{
      '_id': 'doc',
      'title': 'Shared manual',
      'recordType': 'file',
      'mimeType': 'application/pdf',
      'canDownload': true
    };
    final requests = <Map>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (req, h) {
      if (req.path.endsWith('/tree')) {
        h.resolve(Response(requestOptions: req, data: tree));
        return;
      }
      if (req.path.endsWith('/doc')) {
        h.resolve(Response(requestOptions: req, data: <String, dynamic>{
          'data': doc,
          'versions': [doc],
          'activity': [
            <String, dynamic>{
              'action': 'Viewed QMS document metadata',
              'actor': 'A long user name',
              'at': '2026-12-13'
            }
          ]
        }));
        return;
      }
      expect(req.path, '/api/v1/documents');
      requests.add(req.queryParameters);
      h.resolve(Response(requestOptions: req, data: <String, dynamic>{
        'data': [
          doc,
          {
            '_id': 'private',
            'title': 'Restricted',
            'recordType': 'file',
            'mimeType': 'application/pdf',
            'canDownload': false
          }
        ],
        'meta': {'lastPage': 1}
      }));
    }));
    await tester.pumpWidget(ChangeNotifierProvider(
        create: (_) => AuthProvider(authRepository: _Auth()),
        child: MaterialApp(
            home: MyArchivesScreen(repository: ArchiveRepository(dio: dio)))));
    await tester.pumpAndSettle();
    expect(find.text('Department of Information Technology'), findsOneWidget);
    expect(find.byTooltip('Add to documents'), findsNothing);
    await tester.tap(find.text('My Department'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Shared with Me'));
    await tester.pumpAndSettle();
    expect(requests.last['view'], 'shared');
    expect(requests.last['scope'], 'authorized');
    expect(find.text('Shared manual'), findsOneWidget);
    await tester.tap(find.byTooltip('Grid view'));
    await tester.pumpAndSettle();
    expect(find.byTooltip('Preview file'), findsOneWidget);
    await tester.tap(find.text('Shared manual'));
    await tester.pumpAndSettle();
    expect(find.byType(BottomSheet), findsNothing);
    expect(find.text('Document details'), findsOneWidget);
    expect(find.text('Preview'), findsOneWidget);
    for (final label in ['Version history', 'Activity']) {
      await tester.ensureVisible(find.text(label));
      await tester.pumpAndSettle();
      await tester.tap(find.text(label));
      await tester.pumpAndSettle();
    }
    expect(find.text('Viewed QMS document metadata'), findsOneWidget);
    expect(find.byTooltip('Download version'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
