# QMS Documents regression and USTP research — 5 December 2026

## USTP evidence

- The [USTP University Code, Articles 92–93](https://www.ustp.edu.ph/wp-content/uploads/2020/06/USTP-Code-Final-7.19.19.pdf) says records are kept in the units using them under the unit head's responsibility, and custodians must protect records and information. This is a general records rule, not an IQA-specific storage specification.
- In its [2025 Claveria internal audit report](https://www.ustp.edu.ph/ustp-claveria-undergoes-system-wide-iso-90012015-internal-quality-audit-for-recertification/), USTP describes office manuals, process flowcharts, quality objectives, risk matrices, stakeholder feedback, corrective actions, improvement records and monitoring reports as audit evidence.
- A [2024 orientation report](https://www.ustp.edu.ph/ustp-conducts-iso-awareness-orientation/) says filing guidance for corrective action requests was discussed but does not publish the filing procedure. A [2020 USTP Gazette report](https://www.ustp.edu.ph/wp-content/uploads/2021/01/USTP-CDO-Gazette-Vol.2-No.6-September2020.pdf#page=2) describes evidence being screen-shared or sent by email or Messenger during remote audits; this is historical evidence exchange, not proof of current storage.
- Public sources reviewed do not establish USTP's current internal repository software, directory hierarchy, retention rules, or IQA-specific access controls. Confirm those details with the responsible USTP quality and records offices before claiming equivalence.

## Tests

The isolated MongoDB server was verified as authenticated replica set `ct-v61` on `127.0.0.1:27018` before running the guarded fixtures. The tests use randomly named databases and clean them up.

| Check | Result |
| --- | --- |
| `node --test tests/Unit/qms-details.test.cjs` | Passed: 8 tests. |
| `node tests/Browser/qms-archives.cjs` | Passed using headless Edge and mocked API responses: desktop and mobile layouts, role navigation, pagination, upload dialog, and legacy category browsing. This does not prove end-to-end API authorization or a live ONLYOFFICE integration. |
| PHPUnit default configuration, filter `Qms\|DocumentEditorToken` | 50 tests, 206 assertions, 30 skipped because MongoDB integration was not enabled. |
| Isolated MongoDB hidden-category regression | Passed: 1 test, 39 assertions, including search, nested folders and access boundaries. |
| Isolated MongoDB suite, filter `Qms\|DocumentEditorToken\|OnlyOfficeMongoTest` | **Not passed:** 55 tests, 734 assertions, 19 failures, 1 error, 1 skipped. Machine-readable output: `storage/framework/testing/qms-backend-final.xml`. |

The failed backend suite includes five ONLYOFFICE cases receiving HTTP 403 where the tests expected 200; folder creation and upload cases receiving 201 where tests expected 403; other permission and visibility mismatches; a development data exception; and query-count expectations (4 versus 3 and 363 versus a maximum of 25). These are unresolved test failures: some may reflect changes in the expected role policy or test fixtures, but the results alone do not establish that. In particular, review the unexpected 201 responses against current authorization requirements before deployment.

The category fix includes matching both BSON ObjectId and string college references, preserves user-managed folder boundaries, and retains the existing authorized document query. No records are moved by this listing change.
