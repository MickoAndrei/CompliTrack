# CompliTrack Mobile — Known Issues & Pre-existing Limitations

## 1. Pre-existing System Limitations
- **External Evidence Verification**: Submitted schema-2 audit plans can record external authorization evidence, but evidence verification and publication remain unavailable until an institutional verification procedure is established.
- **Backend Feature Test Environment**: Certain PHPUnit feature tests require an isolated MongoDB server instance (`RUN_MONGODB_AUDIT_TESTS=1`) or specific Mockery expectations. When executed in a default local environment without MongoDB service daemon running, these tests report skips or mock failures. These are pre-existing environmental constraints.
- **Offline Capabilities**: Real-time socket synchronization via Socket.io is operational, but offline queueing of audit checklist evaluations is out of scope for the initial modernization release.
- **Physical Device Networking**: Physical Android testing via Samsung SM-A356E relies on configured network accessibility (e.g. local Wi-Fi or ngrok tunnel) to reach the Laravel backend.
