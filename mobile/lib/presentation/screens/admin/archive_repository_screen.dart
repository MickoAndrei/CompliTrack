import '../../../core/services/mobile_telemetry.dart';
import 'dart:async';
import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/qms_directory.dart';
import '../../../data/repositories/archive_repository.dart';
import '../../widgets/anchored_picker.dart';
import '../../widgets/back_to_top.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/register_search.dart';
import '../../widgets/ustp_app_bar.dart';

import '../../widgets/audit_dashboard.dart' show DashboardPanel;
import '../auditor/audit_file_preview.dart' show previewBytes;

part 'qms_document_actions.dart';

const _navy = AppColors.ustpNavy;
const _muted = Color(0xff516480);
const _sorts = {
  'newest': 'Newest first',
  'oldest': 'Oldest first',
  'name': 'Name A to Z',
  'modified': 'Last modified'
};
const _defaults = (type: '', sort: 'newest', date: '', standard: '', unit: '');
typedef _Filters = ({
  String type,
  String sort,
  String date,
  String standard,
  String unit
});

String _date(String value) {
  final date = DateTime.tryParse(value);
  return date == null ? value : DateFormat('MMM d, y').format(date.toLocal());
}

class ArchiveRepositoryScreen extends StatefulWidget {
  const ArchiveRepositoryScreen(
      {super.key, this.repository, this.role = QmsRole.admin});
  final ArchiveRepository? repository;
  final QmsRole role;
  @override
  State<ArchiveRepositoryScreen> createState() =>
      _ArchiveRepositoryScreenState();
}

class _ArchiveRepositoryScreenState extends State<ArchiveRepositoryScreen>
    with LiveScreen<ArchiveRepositoryScreen> {
  @override
  Future<void> refreshVisible() async {
    if (!_loading && !_busy && _timer?.isActive != true)
      await _load(tree: true, quiet: true);
  }

  late final _repo = widget.repository ?? ArchiveRepository();
  final _search = TextEditingController();
  final _top = BackToTopController();
  Timer? _timer;
  CancelToken? _token;
  QmsDirectory? _directory;
  String _view = '';
  _Filters _filters = _defaults;
  final _path = <QmsRow>[];
  QmsRow get _current => _path.lastOrNull ?? const {};
  List<QmsRow> _documents = [];
  bool _loading = true, _error = false, _grid = false, _busy = false;

  @override
  void initState() {
    super.initState();
    _load(tree: true);
  }

  @override
  void dispose() {
    _timer?.cancel();
    _token?.cancel();
    _search.dispose();
    _top.dispose();
    super.dispose();
  }

  Future<void> _load({bool tree = false, bool quiet = false}) async {
    _timer?.cancel();
    _token?.cancel();
    final token = _token = CancelToken();
    setState(() {
      _loading = true;
      _error = false;
      if (!quiet) _documents = [];
    });
    try {
      if (tree || _directory == null) {
        final directory = await _repo.directory(role: widget.role);
        if (!mounted || token.isCancelled) return;
        _directory = directory;
        if (!directory.views.containsKey(_view)) {
          final preferred = widget.role == QmsRole.auditor
              ? 'assigned'
              : directory.tree.str('preferredView');
          _view = directory.views.containsKey(preferred) ? preferred : 'my';
          _path.clear();
        }
        for (var i = 0; i < _path.length; i++) {
          final folder = directory
              .folders(_view, i == 0 ? {} : _path[i - 1])
              .where(
                  (r) => r.id == _path[i].id && r['kind'] == _path[i]['kind'])
              .firstOrNull;
          if (folder == null) {
            _path.removeRange(i, _path.length);
            break;
          }
          _path[i] = folder;
        }
      }
      final scope = _directory!.query(_view, _current);
      final query = _search.text.trim();
      final docs = scope == null
          ? <QmsRow>[]
          : await _repo.browse({
              ...scope,
              'sort': _filters.sort,
              if (query.isNotEmpty) 'search': query,
              if (_filters.type.isNotEmpty) 'recordType': _filters.type,
              if (_filters.date.isNotEmpty) 'dateFilter': _filters.date,
              if (_filters.standard.isNotEmpty)
                'referenceStandard': _filters.standard,
              if (_filters.unit.isNotEmpty && _path.isEmpty)
                'unitId': _filters.unit
            }, token);
      if (mounted && !token.isCancelled)
        setState(() {
          _documents = docs;
          _loading = false;
        });
    } catch (_) {
      if (mounted && !token.isCancelled)
        setState(() {
          _error = !quiet || _directory == null;
          _loading = false;
        });
    }
  }

  void _go(String view, {QmsRow? folder, int depth = 0}) {
    FocusScope.of(context).unfocus();
    _search.clear();
    _filters = _defaults;
    _view = view;
    if (view == 'recent')
      _filters = (type: '', sort: 'modified', date: '', standard: '', unit: '');
    _path.removeRange(depth, _path.length);
    if (folder != null) {
      if (view == 'starred') {
        _view = 'my';
        if (folder['kind'] == 'category') {
          final unit = _directory!.tree
              .rows('units')
              .where((u) => u.id == folder.unit)
              .firstOrNull;
          if (unit != null) _path.add({...unit, 'kind': 'unit'});
        }
      }
      _path.add(folder);
    }
    if (_top.scroll.hasClients) _top.scroll.jumpTo(0);
    _load();
  }

  void _changed(String value) {
    _timer?.cancel();
    _token?.cancel();
    setState(() {
      _loading = true;
      _documents = [];
      _error = false;
    });
    _timer = Timer(const Duration(milliseconds: 300), _load);
  }

  Future<void> _filter() async {
    var draft = _filters;
    var type = draft.type,
        sort = draft.sort,
        date = draft.date,
        standard = draft.standard,
        unit = draft.unit;
    final result = await _sheet<_Filters>(
        context,
        'Filter documents',
        (ctx) => [
              if (_view != 'recent')
                _picker('Sort by', sort, _sorts, (v) => sort = v),
              _picker('Record type', type, recordTypes, (v) => type = v),
              if (_path.isEmpty &&
                  ['all', 'references', 'recent', 'starred'].contains(_view))
                _picker(
                    'Department or office',
                    unit,
                    {
                      '': 'All units',
                      for (final u in _directory!.tree.rows('units'))
                        u.id: u.name
                    },
                    (v) => unit = v),
              _picker(
                  'Date added',
                  date,
                  const {
                    '': 'Any date',
                    'Last 30 Days': 'Last 30 days',
                    'This Quarter': 'This quarter'
                  },
                  (v) => date = v),
              _picker(
                  'Standard',
                  standard,
                  const {
                    '': 'All standards',
                    'ISO9001-9.2': 'ISO 9001 · 9.2',
                    'ARTA-3days': 'ARTA · 3 days',
                    'ARTA-7days': 'ARTA · 7 days',
                    'ARTA-20days': 'ARTA · 20 days'
                  },
                  (v) => standard = v),
              Wrap(alignment: WrapAlignment.spaceBetween, children: [
                TextButton(
                    onPressed: () => Navigator.pop(ctx, _defaults),
                    child: const Text('Reset')),
                FilledButton(
                    onPressed: () => Navigator.pop(ctx, (
                          type: type,
                          sort: sort,
                          date: date,
                          standard: standard,
                          unit: unit
                        )),
                    child: const Text('Apply filters'))
              ])
            ]);
    if (!mounted || result == null) return;
    _filters = result;
    _load();
  }

  Future<void> _act(Future<void> Function() action,
      {bool refresh = false}) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await action();
      if (mounted && refresh) await _load(tree: true);
    } catch (e) {
      if (mounted) _message(context, _failure(e));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _add(String action) async {
    if (action == 'notes') {
      final assignments = _directory!.noteAssignments;
      if (assignments.isEmpty) return;
      final result = await _newNotesFolder(context, assignments);
      if (mounted && result != null) {
        await _act(
            () => _repo.createNotesFolder(result.assignment, result.name),
            refresh: true);
      }
      return;
    }
    if (action == 'folder') {
      final name = await _name(context, 'New folder', '');
      if (mounted && name != null)
        await _act(() => _repo.createFolder(_current, name), refresh: true);
      return;
    }
    final reference = action == 'reference';
    final done = await _sheet<bool>(
        context,
        reference ? 'Upload reference' : 'Upload file',
        (ctx) => [
              _Upload(_repo, _current,
                  reference ? _directory!.options.rows('units') : const [])
            ]);
    if (!mounted || done != true) return;
    if (reference) {
      _path.clear();
      _view = 'references';
    }
    _filters = _defaults;
    _search.clear();
    _message(context, 'Upload complete.');
    await _load(tree: true);
  }

  Future<void> _details(QmsRow row) async {
    final detail = _repo.details(row.id);
    FocusScope.of(context).unfocus();
    final name = await Navigator.of(context, rootNavigator: true).push<String>(
        MaterialPageRoute(
            fullscreenDialog: true,
            builder: (_) => _Details(_repo, row, detail)));
    if (mounted && name != null)
      await _act(() => _repo.renameDocument(row.id, name), refresh: true);
  }

  @override
  Widget build(BuildContext context) {
    final dir = _directory;
    final search = _search.text.trim().toLowerCase();
    final folders = dir
            ?.folders(_view, _current)
            .where((f) => f.name.toLowerCase().contains(search))
            .toList() ??
        [];
    final items = [...folders, ..._documents];
    final actions = {
      if (_view == 'assigned' &&
          _path.isEmpty &&
          dir != null &&
          dir.noteAssignments.isNotEmpty)
        'notes': 'New internal notes folder',
      if (_current.permissions['create'] == true && _current.unit.isNotEmpty)
        'folder': 'New folder',
      if (_current.permissions['upload'] == true && _current.unit.isNotEmpty)
        'file': 'Upload file',
      if (widget.role == QmsRole.admin &&
          dir?.options['leader'] == true &&
          dir!.options.rows('units').isNotEmpty)
        'reference': 'Upload DPM or standard'
    };
    final columns =
        _grid && MediaQuery.textScalerOf(context).scale(14) <= 18 ? 2 : 1;
    return PopScope(
        canPop: _path.isEmpty,
        onPopInvokedWithResult: (didPop, _) {
          if (!didPop && _path.isNotEmpty) _go(_view, depth: _path.length - 1);
        },
        child: Scaffold(
            appBar: const UstpAppBar(),
            backgroundColor: AppColors.ustpLight,
            floatingActionButton: Padding(
                padding: EdgeInsets.only(
                    bottom: MediaQuery.paddingOf(context).bottom),
                child: _top.button),
            body: NotificationListener<Notification>(
                onNotification: _top.trackList,
                child: RefreshIndicator.adaptive(
                    onRefresh: () => _load(tree: true),
                    child: ListView.builder(
                        controller: _top.scroll,
                        physics: const AlwaysScrollableScrollPhysics(),
                        keyboardDismissBehavior:
                            ScrollViewKeyboardDismissBehavior.onDrag,
                        padding: EdgeInsets.fromLTRB(16, 16, 16,
                            80 + MediaQuery.paddingOf(context).bottom),
                        itemCount: 1 + (items.length / columns).ceil(),
                        itemBuilder: (ctx, index) {
                          if (index == 0)
                            return Column(
                                crossAxisAlignment: CrossAxisAlignment.stretch,
                                children: [
                                  Row(children: [
                                    const Expanded(
                                        child: DashboardHeading.workspace(
                                            'QMS Documents')),
                                    if (actions.isNotEmpty)
                                      Builder(
                                          builder: (anchor) => IconButton(
                                              tooltip: 'Add to documents',
                                              onPressed: () =>
                                                  pickOption<String>(anchor,
                                                      actions, null, _add),
                                              icon: const CircleAvatar(
                                                  radius: 19,
                                                  backgroundColor: _navy,
                                                  child: Icon(Icons.add,
                                                      color: Colors.white))))
                                  ]),
                                  const SizedBox(height: 14),
                                  if (dir != null) ...[
                                    if (dir.tree['ownershipReviewRequired'] ==
                                        true)
                                      const Text(
                                          'Your department assignment needs an ownership review by a Super Admin.'),
                                    Material(
                                        color: Colors.white,
                                        shape: RoundedRectangleBorder(
                                            borderRadius:
                                                BorderRadius.circular(18),
                                            side: const BorderSide(
                                                color: Color(0xffdee5ee))),
                                        clipBehavior: Clip.antiAlias,
                                        child: Row(children: [
                                          if (_path.isNotEmpty)
                                            IconButton(
                                                tooltip: 'Up one folder',
                                                onPressed: () => _go(_view,
                                                    depth: _path.length - 1),
                                                icon: const Icon(
                                                    Icons.arrow_back_rounded)),
                                          Expanded(
                                              child: PickerButton<String>(
                                                  value: _view,
                                                  options: dir.views,
                                                  onChanged: (v) => _go(v),
                                                  child: Padding(
                                                      padding: const EdgeInsets
                                                          .fromLTRB(
                                                          14, 12, 0, 12),
                                                      child: Row(children: [
                                                        if (_path.isEmpty) ...[
                                                          const Icon(
                                                              Icons
                                                                  .folder_rounded,
                                                              color: _navy),
                                                          const SizedBox(
                                                              width: 10)
                                                        ],
                                                        Expanded(
                                                            child: Column(
                                                                crossAxisAlignment:
                                                                    CrossAxisAlignment
                                                                        .start,
                                                                children: [
                                                              Text(
                                                                  _path.isEmpty
                                                                      ? 'Location'
                                                                      : dir.views[
                                                                          _view]!,
                                                                  style: Theme.of(
                                                                          context)
                                                                      .textTheme
                                                                      .labelMedium
                                                                      ?.copyWith(
                                                                          color:
                                                                              _muted)),
                                                              Text(
                                                                  _path.isEmpty
                                                                      ? dir.views[
                                                                          _view]!
                                                                      : _current
                                                                          .name,
                                                                  maxLines: 2,
                                                                  overflow:
                                                                      TextOverflow
                                                                          .ellipsis,
                                                                  style: const TextStyle(
                                                                      fontWeight:
                                                                          FontWeight
                                                                              .w600,
                                                                      color:
                                                                          _navy))
                                                            ])),
                                                        const Icon(
                                                            Icons
                                                                .unfold_more_rounded,
                                                            color: _navy,
                                                            size: 20)
                                                      ])))),
                                          IconButton(
                                              tooltip: _grid
                                                  ? 'List view'
                                                  : 'Grid view',
                                              icon: Icon(
                                                  _grid
                                                      ? Icons.view_list_outlined
                                                      : Icons.grid_view_rounded,
                                                  color: _navy),
                                              onPressed: () => setState(
                                                  () => _grid = !_grid))
                                        ])),
                                    const SizedBox(height: 14),
                                    RegisterSearch(
                                        controller: _search,
                                        label: 'Search folders and files',
                                        maxLength: 120,
                                        onSearch: (_) => _load(),
                                        onChanged: _changed,
                                        onFilter: _filter,
                                        filterTooltip: 'Filter documents',
                                        filtered: _filters != _defaults,
                                        count: _loading || _error
                                            ? null
                                            : items.length,
                                        item: 'item'),
                                    if (!_loading && !_error && items.isEmpty)
                                      Padding(
                                          padding: const EdgeInsets.symmetric(
                                              vertical: 32),
                                          child: Column(children: [
                                            const Icon(
                                                Icons.folder_open_rounded,
                                                size: 36,
                                                color: _muted),
                                            const SizedBox(height: 8),
                                            Text(search.isEmpty &&
                                                    _filters == _defaults
                                                ? _view == 'assigned' &&
                                                        _path.isEmpty
                                                    ? (dir.tree
                                                            .rows(
                                                                'assignedAudits')
                                                            .isEmpty
                                                        ? 'No assigned audits yet.'
                                                        : 'No folders for your assigned audits yet.')
                                                    : 'This location is empty'
                                                : 'No matching items'),
                                            if (search.isNotEmpty ||
                                                _filters != _defaults)
                                              TextButton(
                                                  onPressed: () => _go(_view,
                                                      depth: _path.length),
                                                  child: const Text(
                                                      'Clear search and filters'))
                                          ]))
                                  ],
                                  if (_loading || _busy)
                                    const LinearProgressIndicator(
                                        semanticsLabel: 'Loading documents'),
                                  if (_error) ...[
                                    const Text('Could not load documents.'),
                                    OutlinedButton(
                                        onPressed: () => _load(tree: true),
                                        child: const Text('Retry'))
                                  ]
                                ]);
                          final start = (index - 1) * columns;
                          return Padding(
                              padding: const EdgeInsets.only(bottom: 10),
                              child: Row(
                                  crossAxisAlignment: CrossAxisAlignment.start,
                                  spacing: 10,
                                  children: [
                                    for (int i = start; i < start + columns; i++)
                                      Expanded(
                                          child: i >= items.length
                                              ? const SizedBox.shrink()
                                              : _Tile(items[i], columns == 2,
                                                  onPreview: _canPreview(items[i])
                                                      ? () => _preview(context,
                                                          _repo, items[i])
                                                      : null,
                                                  onOpen: () => i < folders.length
                                                      ? _go(_view,
                                                          folder: items[i],
                                                          depth: _path.length)
                                                      : _details(items[i]),
                                                  onStar: items[i]['kind'] == 'person' ||
                                                          items[i]['navigationOnly'] ==
                                                              true
                                                      ? null
                                                      : () => _act(
                                                          () => _repo.star(items[i]),
                                                          refresh: true)))
                                  ]));
                        })))));
  }
}

class _Tile extends StatelessWidget {
  const _Tile(this.item, this.grid,
      {required this.onOpen, required this.onStar, this.onPreview});
  final QmsRow item;
  final bool grid;
  final VoidCallback onOpen;
  final VoidCallback? onStar, onPreview;
  @override
  Widget build(BuildContext context) {
    final folder = item['kind'] != null;
    final star = item['isStarred'] == true;
    final icon = Icon(
        folder ? Icons.folder_rounded : Icons.description_outlined,
        color: folder ? const Color(0xffd99512) : _navy,
        size: grid ? 36 : 28);
    final action = onStar == null
        ? const Icon(Icons.chevron_right_rounded)
        : IconButton(
            tooltip: star ? 'Remove from Starred' : 'Add to Starred',
            onPressed: onStar,
            icon: Icon(star ? Icons.star_rounded : Icons.star_border_rounded,
                color: star ? const Color(0xffbd7900) : _muted));
    final leading = onPreview == null
        ? icon
        : IconButton(
            tooltip: 'Preview file',
            onPressed: onPreview,
            style: IconButton.styleFrom(
                backgroundColor: const Color(0xffedf3fc),
                foregroundColor: _navy),
            icon: const Icon(Icons.visibility_outlined, size: 22));
    final label = Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 4,
        children: [
          Text(item.name,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(color: _navy, fontWeight: FontWeight.w600)),
          Text(
              folder
                  ? switch (item['kind']) {
                      'person' => 'Auditor',
                      'unit' => item['count'] == 1
                          ? '1 document'
                          : '${item.str("count", "0")} documents',
                      'repo' when item.str('assignmentName').isNotEmpty =>
                        "${item['folderPolicy'] == 'notes' ? 'Internal notes' : 'Evidence'} · ${item.str('assignmentName')}",
                      _ => 'Folder'
                    }
                  : [
                      item.str('fileCode'),
                      if (!grid) item.str('departmentName'),
                      if (!grid) _date(item.str('updatedAt'))
                    ].where((v) => v.isNotEmpty).join(' · '),
              maxLines: grid ? 1 : 2,
              overflow: TextOverflow.ellipsis,
              style: Theme.of(context)
                  .textTheme
                  .bodySmall
                  ?.copyWith(color: _muted))
        ]);
    return Material(
        color: Colors.white,
        clipBehavior: Clip.antiAlias,
        shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(16),
            side: const BorderSide(color: Color(0xffdee5ee))),
        child: InkWell(
            onTap: onOpen,
            child: Padding(
                padding: const EdgeInsets.fromLTRB(14, 10, 6, 10),
                child: grid
                    ? Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                            Row(
                                mainAxisAlignment:
                                    MainAxisAlignment.spaceBetween,
                                children: [leading, action]),
                            label
                          ])
                    : Row(children: [
                        leading,
                        const SizedBox(width: 12),
                        Expanded(child: label),
                        action
                      ]))));
  }
}
