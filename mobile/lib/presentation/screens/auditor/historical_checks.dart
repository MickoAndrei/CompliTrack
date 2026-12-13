import '../../../core/services/mobile_telemetry.dart';
import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/models/compliance_check_model.dart';
import '../../../data/repositories/compliance_repository.dart';
import '../../widgets/audit_dashboard.dart';
import '../../widgets/back_to_top.dart';

class HistoricalChecks extends StatefulWidget {
  const HistoricalChecks({super.key, required this.repository});
  final ComplianceRepository repository;
  @override
  State<HistoricalChecks> createState() => _HistoricalChecksState();
}

class _HistoricalChecksState extends State<HistoricalChecks>
    with LiveScreen<HistoricalChecks> {
  @override
  Future<void> refreshVisible() async {
    if (!_busy && _page <= 1 && _search.text.trim() == _query)
      await _load(quiet: true);
  }

  final _search = TextEditingController();
  final _rows = <ComplianceCheckModel>[];
  int _page = 0, _pages = 1, _total = 0, _request = 0;
  String _query = '';
  bool _failed = false, _busy = false;
  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _load({bool more = false, bool quiet = false}) async {
    final request = ++_request;
    setState(() {
      _failed = false;
      _busy = true;
      if (!more && !quiet) {
        _page = 0;
        _query = _search.text.trim();
        _rows.clear();
      }
    });
    try {
      final data = await widget.repository
          .historicalChecks(_query, more ? _page + 1 : 1);
      if (!mounted || request != _request) return;
      setState(() {
        if (!more) _rows.clear();
        _page = more ? _page + 1 : 1;
        _pages = data.pages;
        _total = data.total;
        _rows.addAll(data.records);
        _busy = false;
      });
    } catch (_) {
      if (mounted && request == _request)
        setState(() {
          _failed = !quiet || _page == 0;
          _busy = false;
        });
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: AppBar(
          title: const Text('Historical Compliance Records',
              maxLines: 2, style: TextStyle(fontSize: 17))),
      body: SafeArea(
          child: RefreshIndicator.adaptive(
              onRefresh: _load,
              child: BackToTopList(
                  builder: (scroll) => ListView(
                          controller: scroll,
                          physics: const AlwaysScrollableScrollPhysics(),
                          padding: const EdgeInsets.fromLTRB(16, 16, 16, 80),
                          children: [
                            TextField(
                                controller: _search,
                                textInputAction: TextInputAction.search,
                                onSubmitted: (_) => _load(),
                                decoration: InputDecoration(
                                    labelText: 'Search code or remarks',
                                    prefixIcon: IconButton(
                                        tooltip: 'Search',
                                        icon: const Icon(Icons.search),
                                        onPressed: _load),
                                    suffixIcon: IconButton(
                                        tooltip: 'Clear',
                                        icon: const Icon(Icons.clear),
                                        onPressed: () {
                                          _search.clear();
                                          _load();
                                        }))),
                            if (_page > 0)
                              Padding(
                                  padding:
                                      const EdgeInsets.symmetric(vertical: 12),
                                  child: Text(_total == 0
                                      ? 'No matching records'
                                      : '$_total ${_total == 1 ? 'record' : 'records'}')),
                            for (final row in _rows)
                              Padding(
                                  padding: const EdgeInsets.only(bottom: 12),
                                  child: DashboardPanel(
                                      title: row.checkCode,
                                      subtitle: row.departmentName,
                                      child: Column(
                                          crossAxisAlignment:
                                              CrossAxisAlignment.start,
                                          spacing: 8,
                                          children: [
                                            Text(row.auditeeName ??
                                                'Auditee unavailable'),
                                            Text(row.referenceStandard),
                                            Text(
                                                'Result · ${row.result.replaceAll('_', ' ')}'),
                                            Text(
                                                'Corrective status · ${row.correctiveStatus?.replaceAll('_', ' ') ?? 'Not applicable'}'),
                                            if (row.remarks?.isNotEmpty == true)
                                              Text(row.remarks!),
                                          ]))),
                            if (_busy)
                              const LinearProgressIndicator()
                            else if (_failed) ...[
                              const Text('Could not load historical records.'),
                              TextButton(
                                  onPressed: () => _load(more: _page > 0),
                                  child: const Text('Retry'))
                            ] else if (_page < _pages)
                              OutlinedButton(
                                  onPressed: () => _load(more: true),
                                  child: const Text('Load more records')),
                          ])))));
}
