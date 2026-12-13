import 'package:flutter/material.dart';

import '../../widgets/help_standards.dart';

class HelpReferenceScreen extends StatelessWidget {
  const HelpReferenceScreen({super.key});

  @override
  Widget build(BuildContext context) => const HelpStandards(
        searchable: true,
        topics: [
          HelpTopic(
              'Review My Audit Results',
              'Open a result to see what the auditor checked and how they reached their decision.',
              Icons.fact_check_outlined,
              'Open My Audit Results',
              '/auditee/status',
              steps: [
                (
                  'Read the finding',
                  'Compare the checklist item and criterion with the finding description and audit remarks.'
                ),
                (
                  'Understand the decision',
                  'C means Compliant, N means Non-Conformance and O means Observation. A corrective action can close while the original finding still shows N.'
                ),
                (
                  'Check the history',
                  'Tap View history to see status changes and any linked evidence.'
                ),
              ]),
          HelpTopic(
              'Respond to Evidence Requests',
              'Open the request and check the audit, due date and evidence the auditor needs.',
              Icons.assignment_outlined,
              'Open Evidence Requests',
              '/auditee/evidence-requests',
              steps: [
                (
                  'Choose an evidence method',
                  'Select the relevant document revision, present an original or demonstrate the process. Only attach a file if the request allows it and you have permission to share it.'
                ),
                (
                  'Save or submit',
                  'Save draft keeps your work for later. To send your response, tap Submit evidence and confirm.'
                ),
                (
                  'Check for feedback',
                  'If the auditor requests more information, read Auditor feedback and address the missing details in your next response.'
                ),
              ]),
          HelpTopic(
              'Follow Up on Corrective Actions',
              'Use the corrective action request (CAR) number to identify the right finding.',
              Icons.task_alt_rounded,
              'Open My Audit Results',
              '/auditee/status',
              steps: [
                (
                  'Check the due date',
                  'Open the result and review the auditor, due date and current CAR status.'
                ),
                (
                  'Provide proof of the correction',
                  'Acknowledge Part 1, complete Part 2 and submit your plan to the assigned auditor. If returned, revise and resubmit. After approval, upload evidence, describe implementation and request verification.'
                ),
                (
                  'Track verification',
                  'Use View history to check progress. If the action is returned for revision, review the remarks before updating the evidence.'
                ),
              ]),
          HelpTopic(
              'Find QMS Documents',
              'Use Documents to find quality management system (QMS) records available to your account.',
              Icons.folder_open_rounded,
              'Open Documents',
              '/auditee/documents',
              steps: [
                (
                  'Match the record',
                  'Check the procedure title, department and revision against the audit criterion before referencing a document.'
                ),
                (
                  'If a document is missing',
                  'Confirm the document code and revision with the document owner. Ask the auditor which evidence method to use if you cannot share a copy.'
                ),
              ]),
          HelpTopic(
              'Check Audit Standards',
              'Start with the criterion recorded for your audit item. Use the exact reference in that finding to identify the applicable procedure or standard.',
              Icons.menu_book_outlined,
              'Open My Audit Results',
              '/auditee/status',
              steps: [
                (
                  'ISO 9001 and department procedures',
                  'Match the clause and checklist question to the relevant procedure. Identify a record that shows how your unit followed it.'
                ),
                (
                  'ARTA 3 · Service charter',
                  'For a publication check, locate the Citizen’s Charter and a record showing where clients can access it.'
                ),
                (
                  'ARTA 7 · Zero contact',
                  'For a process check, trace the client interaction through the documented service steps.'
                ),
                (
                  'ARTA 20 · Public feedback',
                  'For a feedback check, identify the feedback channel and a permitted record of how the unit handled a concern.'
                ),
              ]),
          HelpTopic(
              'Dashboard & Notifications',
              'Select an audit on the dashboard to check your totals. Tap the bell or choose Notifications under More to see updates.',
              Icons.notifications_none_rounded,
              'Open Dashboard',
              '/auditee',
              steps: [
                (
                  'Find the next step',
                  'Match the audit or request code in the update to the entry in My Audit Results or Evidence Requests. Check its current status before responding.'
                ),
              ]),
        ],
      );
}
