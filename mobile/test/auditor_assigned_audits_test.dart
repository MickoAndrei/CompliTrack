import 'package:flutter_test/flutter_test.dart';
import 'package:complitrack/data/models/assigned_audit_model.dart';

void main() {
  group('AssignedAuditModel', () {
    test('parses assigned audit card JSON structure correctly', () {
      final json = {
        'id': '66aabbccddeeff0011223344',
        'title': 'CET QMS Internal Audit',
        'code': 'AUD-2026-001',
        'departmentId': '66aabbccddeeff0011223355',
        'department': 'College of Engineering',
        'scheduled': 'Nov 15, 2026 · 09:00–12:00',
        'status': 'in_progress',
        'label': 'In Progress',
        'cycle': '2026-Q4',
        'process': 'Curriculum Review',
        'objectives': 'Verify QMS compliance',
        'scope': 'Academic programs',
        'referenceCount': 3,
        'preparationStatus': 'ready',
        'progress': {
          'percent': 66,
          'evaluated': 2,
          'total': 3,
          'pending': 1,
          'C': 2,
          'N': 0,
          'O': 0,
        },
        'action': 'Continue Audit',
        'feedback': null,
        'awaitingAtl': false,
        'url': '/audits/66aabbccddeeff0011223344#checklist',
      };

      final model = AssignedAuditModel.fromJson(json);

      expect(model.id, '66aabbccddeeff0011223344');
      expect(model.title, 'CET QMS Internal Audit');
      expect(model.code, 'AUD-2026-001');
      expect(model.status, 'in_progress');
      expect(model.progress.percent, 66);
      expect(model.progress.evaluated, 2);
      expect(model.progress.total, 3);
      expect(model.progress.c, 2);
      expect(model.action, 'Continue Audit');
    });

    test('parses returned audit feedback and progress correctly', () {
      final json = {
        'id': '66aabbccddeeff0011223388',
        'title': 'IT Department Audit',
        'code': 'AUD-2026-002',
        'departmentId': '66aabbccddeeff0011223399',
        'department': 'Information Technology',
        'scheduled': 'Nov 18, 2026',
        'status': 'returned',
        'label': 'Returned for Revision',
        'cycle': '2026-Q4',
        'process': 'Infrastructure',
        'objectives': 'IT Security',
        'scope': 'Network & Servers',
        'referenceCount': 1,
        'preparationStatus': 'ready',
        'progress': {
          'percent': 100,
          'evaluated': 4,
          'total': 4,
          'pending': 0,
          'C': 3,
          'N': 1,
          'O': 0,
        },
        'action': 'Review Feedback & Revise',
        'feedback': {
          'notes': 'Please clarify sampled backup logs.',
          'at': '2026-11-14T10:00:00Z',
        },
        'awaitingAtl': false,
      };

      final model = AssignedAuditModel.fromJson(json);

      expect(model.status, 'returned');
      expect(model.feedback, isNotNull);
      expect(model.feedback!.notes, 'Please clarify sampled backup logs.');
      expect(model.progress.n, 1);
    });

    test('parses full paginated API response correctly', () {
      final responseJson = {
        'audits': {
          'current_page': 1,
          'data': [
            {
              'id': '66aabbccddeeff0011223344',
              'title': 'CET Audit',
              'code': 'AUD-001',
              'departmentId': 'dept1',
              'department': 'Engineering',
              'scheduled': 'Nov 20, 2026',
              'status': 'draft',
              'label': 'Draft',
              'cycle': '2026-Q4',
              'process': 'Management',
              'objectives': 'Scope',
              'scope': 'Scope',
              'referenceCount': 0,
              'preparationStatus': 'assigned',
              'progress': {
                'percent': 0,
                'evaluated': 0,
                'total': 0,
                'pending': 0,
                'C': 0,
                'N': 0,
                'O': 0,
              },
              'action': 'Prepare Checklist',
              'feedback': null,
              'awaitingAtl': false,
            }
          ],
          'total': 1,
          'per_page': 12,
          'last_page': 1,
        },
        'summary': {
          'total': 1,
          'inProgress': 0,
          'awaitingReview': 0,
          'completed': 0,
        },
        'departments': [
          {'id': 'dept1', 'name': 'Engineering'}
        ],
        'filters': {'search': '', 'departmentId': '', 'status': ''},
      };

      final response = AssignedAuditsResponseModel.fromJson(responseJson);

      expect(response.total, 1);
      expect(response.audits.length, 1);
      expect(response.audits.first.code, 'AUD-001');
      expect(response.summary.total, 1);
      expect(response.departments.first['name'], 'Engineering');
    });
  });
}
