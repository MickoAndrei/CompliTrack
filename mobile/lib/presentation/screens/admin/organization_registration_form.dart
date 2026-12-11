import 'package:dio/dio.dart';
import 'package:flutter/material.dart';

import '../../../core/constants/app_colors.dart';
import '../../../data/repositories/department_repository.dart';
import '../../widgets/directory_filter_select.dart';

class OrganizationRegistrationForm extends StatefulWidget {
  const OrganizationRegistrationForm({
    super.key,
    required this.repository,
    required this.onCancel,
    required this.onRegistered,
  });

  final DepartmentRepository repository;
  final VoidCallback onCancel, onRegistered;

  @override
  State<OrganizationRegistrationForm> createState() =>
      _OrganizationRegistrationFormState();
}

class _OrganizationRegistrationFormState
    extends State<OrganizationRegistrationForm> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _code = TextEditingController();
  final _source = TextEditingController();
  late var _registry = widget.repository.getOrganizationRegistry();
  var _level = 'unit';
  var _parentLevel = 'college';
  var _parent = '';
  var _kind = 'academic_department';
  var _campusType = '';
  var _cluster = '';
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    _name.dispose();
    _code.dispose();
    _source.dispose();
    super.dispose();
  }

  bool get _needsParent => _level == 'unit' || _level == 'college';

  Future<void> _save(bool needsSource) async {
    if (_saving || !_form.currentState!.validate()) return;
    if (_needsParent && _parent.isEmpty ||
        _level == 'campus' && _campusType.isEmpty) {
      setState(() => _error = _needsParent
          ? 'Select a parent organization.'
          : 'Select a campus type.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await widget.repository.registerOrganization(
        level: _level,
        name: _name.text.trim(),
        code: _code.text.trim(),
        campusType: _level == 'campus' ? _campusType : null,
        parentLevel: _needsParent
            ? (_level == 'college' ? 'campus' : _parentLevel)
            : null,
        parentId: _needsParent ? _parent : null,
        kind: _needsParent ? _kind : null,
        clusterId: _level == 'campus' && _cluster.isNotEmpty ? _cluster : null,
        sourceReference: needsSource ? _source.text.trim() : null,
      );
      if (mounted) widget.onRegistered();
    } on DioException catch (error) {
      if (!mounted) return;
      final data = error.response?.data;
      setState(() {
        _saving = false;
        _error = data is Map && data['message'] is String
            ? data['message'] as String
            : 'Could not register the organization. Try again.';
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = 'Could not register the organization. Try again.';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<Map<String, dynamic>>(
      future: _registry,
      builder: (context, snapshot) {
        final catalog = snapshot.data;
        final needsSource =
            _level == 'cluster' && catalog?['governanceEnforced'] == true;
        return Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            ListTile(
              tileColor: Colors.white,
              title: const Text('Register organization',
                  style: TextStyle(
                      color: AppColors.ustpNavy, fontWeight: FontWeight.w700)),
              trailing: IconButton(
                tooltip: 'Close registration',
                onPressed: _saving ? null : widget.onCancel,
                icon: const Icon(Icons.close_rounded),
              ),
            ),
            const Divider(height: 1),
            Expanded(
              child: catalog != null
                  ? _buildFields(catalog, needsSource)
                  : Center(
                      child: snapshot.hasError
                          ? TextButton(
                              onPressed: () => setState(() => _registry =
                                  widget.repository.getOrganizationRegistry()),
                              child:
                                  const Text('Could not load registry. Retry'),
                            )
                          : const CircularProgressIndicator(),
                    ),
            ),
            const Divider(height: 1),
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 6, 16, 8),
              child: Wrap(
                alignment: WrapAlignment.end,
                spacing: 8,
                children: [
                  TextButton(
                      onPressed: _saving ? null : widget.onCancel,
                      child: const Text('Cancel')),
                  FilledButton(
                    onPressed: catalog == null || _saving
                        ? null
                        : () => _save(needsSource),
                    style: FilledButton.styleFrom(
                      backgroundColor: AppColors.ustpGold,
                      foregroundColor: AppColors.ustpDark,
                    ),
                    child: Text(
                        _saving ? 'Registering…' : 'Register organization'),
                  ),
                ],
              ),
            ),
          ],
        );
      },
    );
  }

  Widget _buildFields(Map<String, dynamic> catalog, bool needsSource) {
    final campusParent = _level == 'college' || _parentLevel == 'campus';
    return Form(
      key: _form,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_error != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Semantics(
                liveRegion: true,
                child: Text(_error!,
                    style: const TextStyle(color: AppColors.error)),
              ),
            ),
          IgnorePointer(
            ignoring: _saving,
            child: Column(
              spacing: 12,
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _select('Level', _level, const {
                  'cluster': 'IQA Cluster',
                  'campus': 'Campus',
                  'college': 'College / administrative office',
                  'unit': 'Department / Office unit',
                }, (value) {
                  _level = value;
                  _parentLevel = 'college';
                  _parent = '';
                  _kind = value == 'college'
                      ? 'administrative_office'
                      : 'academic_department';
                }),
                _field('Name', _name, 255),
                _field('Code', _code, 50),
                if (needsSource)
                  _field('Institutional source reference', _source, 1000),
                if (_level == 'campus') ...[
                  _select(
                      'Campus type',
                      _campusType,
                      const {
                        'main': 'Main Campus',
                        'major': 'Major Campus',
                        'satellite': 'Satellite Campus',
                      },
                      (value) => _campusType = value),
                  _select(
                      'IQA Cluster (optional)',
                      _cluster,
                      {
                        '': 'Unassigned',
                        ..._options(catalog['clusters'], 'name'),
                      },
                      (value) => _cluster = value),
                ],
                if (_level == 'unit')
                  _select('Parent level', _parentLevel, const {
                    'college': 'College / administrative office',
                    'campus': 'Satellite Campus',
                  }, (value) {
                    _parentLevel = value;
                    _parent = '';
                    _kind = 'academic_department';
                  }),
                if (_needsParent) ...[
                  _select(
                      'Parent organization',
                      _parent,
                      {
                        if (campusParent)
                          ..._options(catalog['campuses'], 'campusName',
                              include: (record) =>
                                  (record['campusType'] == 'satellite') ==
                                  (_level == 'unit'))
                        else
                          ..._options(catalog['colleges'], 'collegeName'),
                      },
                      (value) => _parent = value),
                  _select(
                      'Type',
                      _kind,
                      _level == 'college'
                          ? const {
                              'administrative_office': 'Administrative Office',
                              'department_office': 'Department Office',
                              'college': 'College',
                            }
                          : {
                              'academic_department': 'Department',
                              campusParent ? 'office' : 'college_office':
                                  'Office',
                            },
                      (value) => _kind = value),
                ],
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _field(String label, TextEditingController controller, int limit) =>
      TextFormField(
        controller: controller,
        readOnly: _saving,
        maxLength: limit,
        decoration: InputDecoration(
          border: const OutlineInputBorder(),
          labelText: label,
          counterText: '',
        ),
        validator: (value) =>
            value?.trim().isNotEmpty == true ? null : 'Required',
      );

  Widget _select(String label, String value, Map<String, String> options,
      ValueChanged<String> change) {
    if (options.isEmpty) {
      return InputDecorator(
        decoration: InputDecoration(
            labelText: label, border: const OutlineInputBorder()),
        child: const Text('No eligible organizations'),
      );
    }
    return DirectoryFilterSelect<String>(
      label: label,
      value: value,
      options: options,
      onChanged: (value) => setState(() {
        change(value);
        _error = null;
      }),
    );
  }

  Map<String, String> _options(Object? rows, String nameKey,
      {bool Function(Map)? include}) {
    return {
      if (rows is List)
        for (final row in rows.whereType<Map>())
          if (row['isActive'] == true &&
              (include?.call(row) ?? true) &&
              (row['_id'] ?? row['id']) is String &&
              row[nameKey] is String)
            (row['_id'] ?? row['id']) as String: row[nameKey] as String,
    };
  }
}
