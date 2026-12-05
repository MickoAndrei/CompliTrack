# UI Performance & Low-Resource Device Guidelines

CompliTrack runs on older university office computers, shared faculty workstations, and mid-range Android phones over variable campus networks. Performance optimizations must improve responsiveness **without** weakening permission checks or record integrity.

---

## 1. Rendering & Animation Discipline

- **GPU-Safe Properties Only**: Animate only `transform` (`translate`, `scale <= 1.02`) and `opacity` (`120–180ms`). Never animate `width`, `height`, `top`, `left`, or `box-shadow`.
- **Prohibited Heavy Effects**:
  - Do **not** use `backdrop-filter: blur()` (glassmorphism) over scrolling tables or mobile sheets.
  - Do **not** use multi-layered drop shadows on repeating table rows or list cards.
  - Do **not** embed unoptimized high-resolution campus hero images on authenticated operational screens.
- **Reduced Motion**: Disable skeleton shimmer animations and drawer transitions automatically when `prefers-reduced-motion: reduce` (Web) or `MediaQuery.disableAnimations` (Flutter) is active.

---

## 2. Data Pagination, List Virtualization & Network Efficiency

1. **Mandatory Server-Side Pagination**:
   - Paginate all MongoDB-backed registries (`System Activity Logs`, `Personnel Directory`, `Cluster CAR Registry`, `Controlled Document Register`, `Audit Trail`) with default page sizes of `15` or `25` records. Never render unbounded `500+` row DOM tables.
2. **Flutter Virtualized Lists**:
   - Always use `ListView.builder`, `ListView.separated`, or `CustomScrollView` with `SliverList` for task feeds, notifications, and document lists. Never wrap long dynamic lists in `SingleChildScrollView` + `Column`.
3. **Search Debouncing & Request Cancellation**:
   - Debounce live search inputs by `300ms` and cancel in-flight HTTP requests when query parameters change.
4. **On-Demand ONLYOFFICE Initialization**:
   - Load ONLYOFFICE editor scripts and document sessions only when the user explicitly opens a document viewer route (`SCR-075`, `SCR-103`, `SCR-113`), and destroy the instance on route leave or session revocation (`VER-03`).
5. **Mobile Image Compression**:
   - Use approved, legibility-tested compression only for permitted uploads. Preserve original evidence when required; never silently degrade evidence or signed records. Offer preview, retake and lossless/original option where authorized. Treat resolution/quality as configurable after testing, not a universal requirement.
6. **Socket.IO Scoped Rooms & Outbox Idempotency (`DES-07`)**:
   - Subscribe clients only to authorized user/cluster channels, coalesce burst notification events, and use exponential backoff on reconnection.

---

## 3. Integrity-First Caching Invariant (`VER-02`, `DES-15`)

- **MongoDB Authoritative**: Optional Redis caching is disabled by default (`DES-15`). Even when enabled, authorization scopes, active designations, legal holds, and COI checks must never rely on stale cached permissions.
- **Mobile Offline Cache Limit**: Never persist restricted QMS references or confidential audit records in long-lived offline storage (`NAV-32`). Purge protected temporary data on sign-out or upon receiving session revocation; scope grant revocation to affected records. Offline devices cannot receive immediate revocation; revalidate on reconnect (`UM-220`).
