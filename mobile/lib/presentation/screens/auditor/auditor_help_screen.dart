import 'package:flutter/material.dart';
import '../../navigation/auditor_shell.dart';
import '../../widgets/help_standards.dart';

/// Mobile counterparts of the auditor topics in config/help.php (role 2).
class AuditorHelpScreen extends StatelessWidget {
  const AuditorHelpScreen({super.key});

  @override
  Widget build(BuildContext context) =>
      HelpStandards(searchable: true, topics: [
        HelpTopic(
            'Prepare Assigned Audits',
            'Start with an audit assigned to your account.',
            AuditorSection.audits.icon,
            'Open My Assigned Audits',
            AuditorSection.audits.path,
            steps: const [
              (
                'Open the assignment',
                'Find the DPM, audit or department in My Assigned Audits. Check the schedule and status, then expand Scope and objectives. Tap the DPM to preview the assigned revision.'
              ),
              (
                'Prepare the checklist',
                'Open the audit and tap Add checklist. Enter the question, criterion and expected evidence. Save the question before evaluating it.'
              ),
              (
                'Review submission readiness',
                'Check Submission readiness for outstanding evidence requests, missing decisions and reviewer details.'
              )
            ]),
        HelpTopic(
            'Request & Review Evidence',
            'Request only what you need to assess the assigned process.',
            Icons.fact_check_outlined,
            'Open My Assigned Audits',
            AuditorSection.audits.path,
            steps: const [
              (
                'Address the request',
                'Open the checklist question and tap Review evidence. Choose Request evidence, select the responsible auditee and describe what you need.'
              ),
              (
                'Inspect the evidence',
                'Open an authorized QMS file and tap I reviewed this evidence after inspection. Use Review response to give feedback or request more information.'
              ),
              (
                'Record other evidence',
                'Use Record evidence for a physical original, interview or restricted record. Use permitted references only. For physical originals, record whether you verified the required signature.'
              )
            ],
            note:
                'A file is optional. An evidence request does not authorize copying. Store only copies the owner and document-control rules permit.'),
        HelpTopic(
            'Evaluate & Submit N/C/O',
            'Choose a decision after reviewing the evidence. Assess the process, not individual employees.',
            Icons.check_circle_outline_rounded,
            'Open My Assigned Audits',
            AuditorSection.audits.path,
            steps: const [
              (
                'Choose N, C or O',
                'Tap N for Non-Conformance when a requirement was not met, C for Compliant when it was met, or O for a factual Observation. Pending means the question is unanswered.'
              ),
              (
                'Record the finding',
                'Enter remarks for each decision. For N, describe the finding, tap Draft CAR and complete Part 1 for the Audit Team Leader (ATL) to review.'
              ),
              (
                'Submit for review',
                'Resolve outstanding requests and check Submission readiness. Tap Submit for review to send the audit to your reviewer. Submitted and accepted results are locked. If returned, follow the reviewer\'s feedback and resubmit.'
              )
            ]),
        HelpTopic(
            'Review Corrective Actions',
            'Track each corrective action request (CAR) separately from the evidence used during the audit.',
            AuditorSection.corrective.icon,
            'Open Corrective Actions',
            AuditorSection.corrective.path,
            steps: const [
              (
                'Locate the CAR',
                'Search by reference, finding or auditee. Open View Details to check the original finding and current status. After ATL approval, use Send to auditee when available.'
              ),
              (
                'Review the action plan',
                'Check the root cause, correction, corrective action and target date. Approve the plan or return it with comments explaining what needs to change.'
              ),
              (
                'Verify the correction',
                'Review the implementation and supporting evidence. If assigned to verify, record your method, outcome and remarks. Recommend closure if the correction passes or specify what further action is needed.'
              )
            ],
            note:
                'Uploading evidence alone does not change N/C/O or close a CAR. After verified official closure, the checklist shows current compliance and retains the original N. Use the history icon to trace the changes.'),
        HelpTopic(
            'Standards & Document Control',
            'Use the approved criteria and respect document access permissions.',
            Icons.menu_book_outlined,
            'Open Documents',
            AuditorSection.documents.path,
            steps: const [
              (
                'Confirm the approved criteria',
                'Check the ISO 9001:2015 internal audit and ARTA reference identifiers in the assignment. Ask the audit coordinator which criteria apply.'
              ),
              (
                'Inspect authorized documents',
                'Open Documents to find records available to your account. Omit restricted titles and identifiers from your notes and references.'
              ),
              (
                'Protect controlled forms',
                'Confirm institutional permission before reproducing controlled forms or storing protected QMS content.'
              )
            ],
            note:
                'No approved external resources are listed. Ask the audit coordinator for approved references and local retention, file naming and classification rules.')
      ]);
}
