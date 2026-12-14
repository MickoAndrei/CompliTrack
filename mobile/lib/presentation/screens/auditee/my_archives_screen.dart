import 'package:flutter/material.dart';

import '../../../data/models/qms_directory.dart';
import '../../../data/repositories/archive_repository.dart';
import '../admin/archive_repository_screen.dart';

class MyArchivesScreen extends StatelessWidget {
  const MyArchivesScreen({super.key, this.repository});
  final ArchiveRepository? repository;

  @override
  Widget build(BuildContext context) => ArchiveRepositoryScreen(
        repository: repository,
        role: QmsRole.auditee,
      );
}
