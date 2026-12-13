import 'package:flutter/material.dart';
import '../../navigation/admin_shell.dart';
import '../../widgets/help_standards.dart';

class AdminHelpScreen extends StatelessWidget {
  const AdminHelpScreen({super.key});

  @override
  Widget build(BuildContext context) =>
      HelpStandards(searchable: true, topics: [
        HelpTopic(
            'Prepare Audit Plans',
            'Plan preparation and approval are separate responsibilities.',
            AdminSection.plans.icon,
            'Open Audit Plans',
            AdminSection.plans.path,
            steps: const [
              (
                'Prepare the plan header',
                'Select an existing controlled archive. Record the scope, criteria, units, dates, authorized ATLs and the applicable independence or conflict procedure.'
              ),
              (
                'Submit for approval',
                'Save a draft while you work. Submitting locks the preparation fields.'
              ),
              (
                'Use an approved plan',
                'Only eligible approved plans support new assignments. Submit revised plans for approval again.'
              )
            ],
            note:
                'Approval requires explicit audit_plans.approve permission. The ATL role alone does not grant it.'),
        HelpTopic(
            'Coordinate Assignments',
            'Open an approved plan in Audit Plans and select the Assignments tab.',
            Icons.people_outline_rounded,
            'Open Audit Plans',
            AdminSection.plans.path,
            steps: const [
              (
                'Confirm the scope',
                'Check the approved criteria, units, dates and reviewer authorization.'
              ),
              (
                'Create an assignment',
                'Use Audit Assignments on the web. Check auditor independence, assigned units and duplicate assignments.'
              ),
              (
                'Track progress',
                'Open the assignment to follow preparation, submission and review. Use Historical assignments to review previous records.'
              )
            ]),
        HelpTopic(
            'Review Submitted Audits',
            'Use Audit Reviews for submissions assigned to you as ATL.',
            AdminSection.reviews.icon,
            'Open Audit Reviews',
            AdminSection.reviews.path,
            steps: const [
              (
                'Inspect the submission',
                'Open Submitted and check the checklist decisions, reviewed evidence and submission details.'
              ),
              (
                'Confirm readiness',
                'Check the supporting record and preserve safeguards for restricted references and physical originals.'
              ),
              (
                'Accept or return',
                'Record the required remarks. Submission and acceptance lock the results. Share results separately when authorized.'
              )
            ],
            note:
                'A checklist finding does not automatically open a corrective action request (CAR).'),
        HelpTopic(
            'Monitor Corrective Actions',
            'Track corrective actions separately from evidence requests made during an audit.',
            AdminSection.corrective.icon,
            'Open Corrective Monitoring',
            AdminSection.corrective.path,
            steps: const [
              (
                'Locate the record',
                'Find the nonconforming check and its CAR in Corrective Monitoring.'
              ),
              (
                'Check the status',
                'Review open, in-progress and closed records. Uploading evidence alone does not close a CAR.'
              ),
              (
                'Follow up',
                'Use the review actions available to you. Keep the original finding and corrective evidence linked.'
              )
            ]),
        HelpTopic(
            'Standards & Document Control',
            'Use approved criteria and protect controlled documents during review.',
            Icons.menu_book_outlined,
            'Open Documents',
            AdminSection.documents.path,
            steps: const [
              (
                'Confirm the criteria',
                'Keep the ISO 9001:2015 internal audit and ARTA reference identifiers. Confirm the criteria for the process with the audit coordinator.'
              ),
              (
                'Interpret checklist results',
                'N means Non-Conformance, C means Compliant and O means Observation. Pending means unanswered. Results assess processes, not employee performance.'
              ),
              (
                'Respect document permissions',
                'Use authorized read-only access for review. An evidence request alone does not authorize copying protected QMS content. Obtain institutional confirmation before reproducing controlled forms.'
              )
            ])
      ]);
}
