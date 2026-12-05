# CompliTrack QMS Documents — developer handoff

**Baseline:** CompliTrack-Core-Role-Functions-V29.xlsx; V25 functional requirements remain authoritative for this design.  
**Design:** [CompliTrack V2 UI Redesign](https://www.figma.com/design/etHw0CB49ZW6n2XTzHSl7N/CompliTrack-V2-UI-Redesign?node-id=0-1&p=f).  
**Scope:** QMS Documents and ICT Document Storage across desktop web, responsive web and Flutter companion. Not a full-system design or production readiness certification.

## 1. Structural prototype audit

| Platform | Visible audited frames | Detected action instances | With prototype reaction | Missing/broken destination |
|---|---:|---:|---:|---:|
| Desktop web | 117 | 580 | 580 | 0 |
| Responsive web | 113 | 380 | 380 | 0 |
| Native mobile | 34 | 131 | 131 | 0 |
| Total | 264 | 1,091 | 1,091 | 0 |

Scope: 12 QMS role-platform groups and 3 shared handoff sections. Counts include repeated navigation, cards, close actions and prototype controls; they are not unique business actions. The audit found no detected content-body overflow, overlap involving revised dialog/handoff frames, or platform role-section overlap. Three representative renders were visually inspected. This is a structural audit, not manual playback of every transition or WCAG certification. 29 text/read-only control instances intentionally have no separate prototype reaction: ordinary typing, read-only parent/history and disabled provisional request controls are not missing navigation. Runtime text entry and selected-value persistence are not implemented by Figma.

106 new handoff frames: 47 desktop, 46 responsive, 13 native. They illustrate distinct record previews, working-file lists, search, selectors, submission outcomes, denied states, validation, historical versions, editor and unsaved-change states. Shared examples are reusable design references, not additional role grants. Actual V29 workbook has not been changed by this prototype pass. Do not add the frame counts to earlier logical inventory totals.

## 2. Figma destinations

Base URL: `https://www.figma.com/design/etHw0CB49ZW6n2XTzHSl7N/CompliTrack-V2-UI-Redesign?node-id=`. Replace each colon with a hyphen when constructing a URL.

| Area | Desktop node | Responsive node | Native node |
|---|---|---|---|
| Shared interaction state section | 135:11300 | 135:11535 | 135:11757 |
| Super Admin storage / native restriction | 8:1313 | 67:9952 | 8:7212 |
| ATL repository | 4:1591 | 67:14788 | 8:7748 |
| Auditor repository | 8:3514 | 67:18506 | 4:2497 |
| Auditee repository | 8:4907 | 67:20539 | 8:8404 |
| Authorized audit scope picker | 135:11367 | 135:11602 | Not applicable |
| Assigned working files | 135:11396 | 135:11631 | 135:11829 (read-only) |
| Working-copy editor, conditional Auditor | 137:11543 | 137:11598 | Not applicable |
| Unsaved changes | 137:11555 | 137:11610 | Not applicable |
| Validation / conflict | 135:11351 | 135:11586 | Native task-specific implementation required |
| Revoked / denied | 135:11359 | 135:11594 | 135:11758 |
| Historical revision | 135:11488 | 135:11723 | 135:11855 |
| File rejection | 137:11589 | 137:11644 | Native task-specific implementation required |
| Conditional DC example entry | 137:11564 | 137:11619 | Not applicable |
| Register revision: approval details | 136:11692 | 136:11764 | Not applicable |
| Approved distribution review | 136:11719 | 136:11791 | Not applicable |
| Input-state reference | 137:11575 | 137:11630 | Apply native Flutter conventions |
| Document page controls | 136:11836 | 136:11849 | 136:11862 |
| Native evidence submissions | Not applicable | Not applicable | 135:11881 |

## 3. Implementation rules

### Access and data boundaries
- Existing identity with active responsibility, unit/process/assignment scope and document-class authorization. Enforce server-side on every metadata query, content fetch, edit session, callback, file move, upload, historical revision and export/download request. Role labels are not a substitute for authorization.
- ICT storage administration: expose opaque record IDs, service status, integrity result, timestamps, backup and restoration-drill metadata. No default QMS file contents, names, confidential counts, editor or distribution authority. Native ICT repository intentionally unavailable.
- ATL: cluster-scoped audit records, working files only where expressly allowed. Auditor: active conflict-free assignment, applicable pinned references and permitted history. Auditee: authorized unit references, officially released records and own evidence tasks; no confidential working findings.
- DC/PO are conditional responsibilities, not new primary identities. Ordinary ATL does not grant permissions or register official revisions by default. Conditional DC examples must not be enabled without validated designation and institutional authority. Access-request submission remains disabled pending QMS confirmation.
- Preserve official signed originals, official document code and revision; controlled registration is not approval. Separate mutable working copy versions from authorized revisions. Do not silently substitute pinned criteria. Do not permit ordinary deletion or automatic records disposal.
- Filter results and counts before displaying; never reveal hidden document existence through unauthorized search suggestions, breadcrumbs, file names or pagination. Recent and archive access must be rechecked. Use canonical references instead of copying records into multiple folders.
- Native capture only against authorized tasks; restricted originals can be physically presented. No persistent restricted offline cache; deny at server after revocation, purge affected local content when feasible, recheck on reconnect. Disconnected devices cannot receive immediate revocation.

### Inputs and interaction behavior
- Use the V29 QMS controls/permissions and V28 field inventory as the starting schema. Add the new handoff states to traceability before treating global UI counts as final. Keep requiredness conditional to the actual document class and approved workflow.
- Dropdowns and pickers in Figma illustrate authorized options; implement real selection, clear/default behavior, dependent choices, validation and selection persistence within the active form. Search, filters, sorting, grid/list mode and pagination update results in place; closing a design overlay does not imply those data operations are implemented.
- Real text inputs require label, focus, typed value, invalid, disabled and read-only states. File selection uses actual OS/browser pickers; validate permitted file size/type/content, malware scanning, task scope and metadata before commit. Provide progress, retry/cancel, actionable error and server-confirmed success.
- Register externally approved revision (NAV-29 / INT-116, SCR-116): unaltered approved artifact, official code/title/revision, effectivity, approving authority, reference number and approval date; additional class/scope/custodian/control status per institutional policy. Review all inputs before record registration. Preserve original byte content and immutable approved revision. No auto-approval.
- Distribution (NAV-29 / INT-117, SCR-117): approved recipient and scope, separately authorized view/download or external-link policy, effectivity and applicable expiry, verified policy/authority reference, explicit confirmation. Default deny new scope; recheck current rights and revoke affected sessions when scope changes. Do not implement broad sharing or blanket access.
- Working-copy operations: validate folder/name/destination and permitted classification; moving must not widen access. Rename/move/save only on mutable records. Handle version conflicts, failed upload, expired grant, duplicate names and unsaved edits; never silently overwrite an official or concurrently modified revision.
- ONLYOFFICE editor: authorized working-copy session only; verify document/version/grant on entry and callback; revoke access and disallow stale save. Saving a working revision does not publish or approve it. Native does not reproduce full editor/administrative workflows.
- Historical record view: check current grant and retention restrictions. Page controls and find are viewer capabilities only where permitted. Enforce downloads/links based on policy; do not promise technical prevention of every screenshot.
- On every submit: validate → pending → authoritative server response → success/error/denied. The prototype intentionally demonstrates response states without performing writes. Disable duplicate submission while pending; recheck access, preserve allowed form values after errors, and present actionable feedback. Never use a demonstration success state as proof of authorization.
- Shared overlays have reusable close/back interactions; implement focus return, Escape/back behavior, touch/keyboard access, 44px web / 48dp mobile targets where practical, visible focus, WCAG AA contrast, reduced motion and reflow. Preserve design variables and existing Inter typography. No hover-only essential action.

## 4. Acceptance checks before production

| Test | Expected result |
|---|---|
| Same record accessed under authorized and unauthorized responsibilities | Only authorized user receives allowed metadata/content; no leak in search or file count |
| Grant changes during viewer/editor session | Server denies subsequent reads/writes; affected session revoked; unrelated baseline access preserved |
| Invalid form / stale revision / duplicate submit | Actionable validation or conflict; no unintended duplicate record or overwritten official revision |
| File rejection / upload interrupted | Clear feedback and retry/cancel; no falsely successful upload |
| Restricted original available only physically | Physical presentation/verification flow works without forced scan or upload |
| Revision registration / distribution without confirmed DC authority | Disabled/default denied; no official approval fabricated |
| Offline native access / reconnect | No restricted persistent cache; reauthorization before retrieval; affected cache cleanup as feasible |
| Filters, sorting, grid/list, pagination, dropdowns | Real selected state and authorized data results; accessible empty/loading/error states |
| Escape / Back / Cancel / unsaved change / focus | Correct return path, no silent loss; tested on desktop, 320px reflow and native device |
| Accessibility | Full Stark/manual WCAG audit, screen reader, keyboard, touch targets and contrast pending |

## 5. Remaining V29 gaps and design limits

This pass advances QG-01/02 (metadata and distribution UI), QG-03 (conditional editor/version/page states), QG-04 (native revocation example), QG-05 (browsing controls), QG-06 (scope and folder examples), QG-10 (structural prototype wiring). QG-07 detailed archives/retention/hold workflow, QG-08 separate live health/backup and restoration data, QG-09 institutional access request, QG-11 full accessibility testing, QG-12 full conditional stewardship coverage and QG-13 other modules remain open. Full real folder navigation, selected-value propagation, live data, device behavior, authorization and all end-to-end manual prototype transitions require testing. Do not interpret the 1,091 linked controls as proof of real application behavior.

**Figma MCP usage for this pass:** 9 `use_figma` calls (5 read/audit, 4 mutation) + 3 `get_screenshot` calls = 12 Figma MCP calls. Existing session reused. 12 separate skill-resource reads; not Figma MCP calls. Earlier sessions are not included in this count.
