typedef QmsRow = Map<String, dynamic>;

extension QmsFields on QmsRow {
  String str(String key, [String fallback = '']) =>
      this[key]?.toString() ?? fallback;
  String get id => str('_id');
  String get name => str('name', str('title', str('originalName', 'Untitled')));
  QmsRow obj(String key) =>
      this[key] is QmsRow ? this[key] as QmsRow : const {};
  List<QmsRow> rows(String key) =>
      (this[key] as List? ?? const []).whereType<QmsRow>().toList();
}

const recordTypes = {
  '': 'All records',
  'file': 'File',
  'digital-reference': 'Digital reference',
  'physical-original': 'Physical original'
};

enum QmsRole { admin, auditor, auditee }

class QmsDirectory {
  QmsDirectory(this.tree, {this.role = QmsRole.admin});
  final QmsRole role;
  final QmsRow tree;
  QmsRow get options => tree.obj('folderOptions');
  Map<String, String> get views => {
        'my': 'My Drive',
        if (role != QmsRole.auditee) 'cycles': 'Audit Records',
        if (role == QmsRole.admin) 'references': 'Reference Standards',
        if (role == QmsRole.admin && options['leader'] == true)
          'auditors': 'Auditors',
        if (tree['canManageOrganization'] != true)
          'department': 'My Department',
        'assigned': 'Assigned Audits',
        if (role != QmsRole.admin) 'shared': 'Shared with Me',
        'recent': 'Recent',
        if (role == QmsRole.auditee) 'cycles': 'Audit Records',
        'starred': 'Starred',
        if (role == QmsRole.admin) 'all': 'All documents'
      };

  List<QmsRow> get noteAssignments {
    if (role != QmsRole.auditor || tree['canViewDocuments'] == false) return [];
    final assigned = tree.rows('assignedAudits').map((a) => a.id).toSet();
    return options
        .rows('assignments')
        .where((a) =>
            a['canNotes'] == true &&
            assigned.contains(a.id) &&
            a.str('unitId').isNotEmpty)
        .toList();
  }

  List<QmsRow> folders(String view, QmsRow current) {
    final repos = tree.rows('repositoryFolders');
    final units = tree.rows('units');
    final cats = tree.rows('categories');
    final kind = current['kind'];
    final parent = current.id;
    final results = <QmsRow>[];
    void add(QmsRow item, String type) => results.add({...item, 'kind': type});
    if (view == 'auditors') {
      if (parent.isEmpty) {
        for (final person in tree.rows('auditorWorkspaces')) {
          add(person, 'person');
        }
      } else {
        final auditor = kind == 'person' ? parent : current.str('auditorId');
        final person = tree
            .rows('auditorWorkspaces')
            .where((u) => u.id == auditor)
            .firstOrNull;
        final allowed = repos
            .where((r) =>
                r['auditorId'] == auditor &&
                ['evidence', 'notes'].contains(r['folderPolicy']) &&
                (person?['assignmentIds'] as List? ?? [])
                    .contains(r['auditAssignmentId']))
            .toList();
        for (final r in allowed) {
          if (kind == 'person'
              ? !allowed.any((p) => p.id == r['parentId'])
              : r['parentId'] == parent) add(r, 'repo');
        }
      }
    } else if (view == 'starred' && parent.isEmpty) {
      for (final r in repos) {
        if (r['isStarred'] == true) add(r, 'repo');
      }
      for (final u in units) {
        if (u['isStarred'] == true) add(u, 'unit');
      }
      for (final c in cats) {
        if (c['isStarred'] == true &&
            c['userManaged'] == true &&
            c['folderPolicy'] == null) add(c, 'category');
      }
    } else if (['my', 'department', 'cycles', 'assigned'].contains(view)) {
      if (parent.isEmpty && ['my', 'department'].contains(view)) {
        for (final u in units) {
          if (view == 'my' ||
              (tree['departmentUnitIds'] as List? ?? [tree['homeUnitId']])
                  .contains(u.id)) add(u, 'unit');
        }
      }
      if (kind == 'unit' || kind == 'category') {
        final uid = kind == 'unit' ? parent : current.str('unitId');
        final unit = units.where((u) => u.id == uid).firstOrNull;
        final byId = {for (final c in cats) c.id: c};
        for (final c in cats) {
          if (c['userManaged'] != true ||
              c['folderPolicy'] != null ||
              c['collegeId'] != unit?['collegeId'] ||
              c['unitType'] != unit?['unitType'] ||
              (c['departmentId'] != null && c['departmentId'] != uid)) continue;
          var p = byId[c['parentId']];
          final seen = <String>{};
          while (p != null && p['userManaged'] != true && seen.add(p.id)) {
            p = byId[p['parentId']];
          }
          if (p?.id == (kind == 'unit' ? null : parent))
            add({...c, 'unitId': uid}, 'category');
        }
      }
      if (parent.isEmpty &&
          ['my', 'cycles'].contains(view) &&
          repos.any((r) => r['cycleRoot'] == true)) {
        for (final r in repos) {
          if (r['cycleRoot'] == true &&
              (view == 'cycles' || r['currentCycle'] == true)) add(r, 'repo');
        }
      } else if (kind != 'category' &&
          !(view == 'department' && parent.isEmpty)) {
        final assignments = {
          for (final a in tree.rows('assignedAudits')) a.id: a.name
        };
        final eligible = repos.where((r) {
          if (view == 'cycles') return r['auditRelated'] == true;
          if (view == 'assigned')
            return ['notes', 'evidence'].contains(r['folderPolicy']) &&
                assignments.containsKey(r['auditAssignmentId']);
          if (kind == 'unit')
            return r['folderPolicy'] == 'department' &&
                r['departmentId'] == parent;
          return true;
        }).toList();
        final ids = eligible.map((r) => r.id).toSet();
        for (final r in eligible) {
          if (kind == 'repo'
              ? r['parentId'] == parent
              : !ids.contains(r['parentId'])) {
            add(
                view == 'assigned'
                    ? {
                        ...r,
                        'assignmentName': assignments[r['auditAssignmentId']]
                      }
                    : r,
                'repo');
          }
        }
      }
    }
    return results
      ..sort((a, b) => a.name.toLowerCase().compareTo(b.name.toLowerCase()));
  }

  QmsRow? query(String view, QmsRow current) {
    if (tree['canViewDocuments'] == false || current['navigationOnly'] == true)
      return null;
    if (current.isEmpty &&
        (['my', 'auditors', 'department'].contains(view) ||
            (['assigned', 'cycles'].contains(view) &&
                tree
                    .rows('repositoryFolders')
                    .any((f) => f['cycleRoot'] == true)))) return null;
    final unit = current.unit;
    return {
      if (view == 'references')
        'repositoryArea': 'reference_standards'
      else if (view != 'all')
        'view': view,
      'scope':
          ['my', 'department', 'cycles', 'assigned', 'auditors'].contains(view)
              ? 'current'
              : 'authorized',
      if (unit.isNotEmpty) 'unitId': unit,
      if (current.category.isNotEmpty) 'categoryId': current.category,
      if (view == 'auditors')
        'workspaceAuditorId':
            current['kind'] == 'person' ? current.id : current.str('auditorId')
    };
  }
}

extension FolderInfo on QmsRow {
  String get unit => switch (this['kind']) {
        'unit' => id,
        'category' => str('unitId'),
        'repo' => str('departmentId'),
        _ => ''
      };
  String get category => ['repo', 'category'].contains(this['kind']) ? id : '';
  QmsRow get permissions => switch (this['kind']) {
        'unit' => obj('folderPermissions'),
        'category' => obj('folderPermissions').obj(unit),
        'repo' => obj('permissions'),
        _ => const {}
      };
}
