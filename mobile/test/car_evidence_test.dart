import 'package:complitrack/data/repositories/compliance_repository.dart';
import 'package:complitrack/presentation/screens/auditor/car_evidence.dart';
import 'package:complitrack/presentation/widgets/audit_dashboard.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('Evidence previews and restricted rows fit narrow screens',
      (t) async {
    await t.binding.setSurfaceSize(const Size(320, 720));
    addTearDown(() => t.binding.setSurfaceSize(null));
    final dio = Dio();
    final requests = <String>[];
    dio.interceptors.add(InterceptorsWrapper(onRequest: (r, h) {
      requests.add(r.path);
      h.reject(DioException(requestOptions: r));
    }));
    await t.pumpWidget(MaterialApp(
        home: Scaffold(
            body: Padding(
                padding: const EdgeInsets.all(16),
                child: DashboardPanel(
                    title: 'Evidence and responses',
                    action: const EvidenceCount(3),
                    child: CarEvidenceFiles(
                        repository: ComplianceRepository(dio: dio),
                        files: const [
                          {
                            'id': '1',
                            'fileName':
                                'A very long name for an evidence file that should wrap to a second line.PNG',
                            'canDownload': true
                          },
                          {
                            'id': '2',
                            'fileName': 'test.pdf',
                            'canDownload': true
                          },
                          {
                            'id': '3',
                            'name': 'Internal report',
                            'canDownload': false
                          },
                        ]))))));
    expect(t.takeException(), isNull);
    expect(find.text('3 files'), findsOneWidget);
    expect(find.text('PNG image'), findsOneWidget);
    expect(find.text('PDF document'), findsOneWidget);
    expect(find.byIcon(Icons.lock_outline), findsOneWidget);
    await t.tap(find.text('Internal report'));
    await t.pumpAndSettle();
    expect(requests, isEmpty);
    await t.tap(find.text('test.pdf'));
    await t.pumpAndSettle();
    expect(requests, ['/api/v1/documents/2/download']);
    expect(t.takeException(), isNull);
  });
}
