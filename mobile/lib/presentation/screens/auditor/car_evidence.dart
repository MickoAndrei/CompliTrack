import 'dart:typed_data';
import 'package:flutter/material.dart';
import '../../../core/constants/app_colors.dart';
import '../../../data/repositories/compliance_repository.dart';
import 'audit_file_preview.dart';

class EvidenceCount extends StatelessWidget {
  const EvidenceCount(this.count, {super.key});
  final int count;
  @override
  Widget build(BuildContext context) => Container(
      margin: const EdgeInsets.only(left: 8),
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
          color: const Color(0xffedf3ff),
          borderRadius: BorderRadius.circular(20)),
      child: Text(count == 1 ? '1 file' : '$count files',
          style: const TextStyle(
              color: AppColors.ustpNavy,
              fontWeight: FontWeight.w600,
              fontSize: 12)));
}

class CarEvidenceFiles extends StatelessWidget {
  CarEvidenceFiles(
      {super.key,
      required this.files,
      required ComplianceRepository repository})
      : load = repository.auditFile,
        allowSave = false;
  const CarEvidenceFiles.downloadable(
      {super.key, required this.files, required this.load})
      : allowSave = true;
  final List<dynamic> files;
  final Future<Uint8List> Function(String) load;
  final bool allowSave;

  @override
  Widget build(BuildContext context) => Column(children: [
        for (var i = 0; i < files.length; i++) ...[
          if (i > 0) EvidenceFileRow.divider,
          _row(context, files[i]),
        ]
      ]);

  Widget _row(BuildContext context, Map file) {
    final id = file['id'];
    final allowed =
        file['canDownload'] == true && id is String && id.isNotEmpty;
    final name =
        (file['fileName'] ?? file['title'] ?? file['name'] ?? 'Evidence')
            .toString();
    return EvidenceFileRow(
        name: name,
        open: allowed
            ? () => previewBytes(context, () => load(id), id, name,
                allowSave: allowSave)
            : null);
  }
}

class EvidenceFileRow extends StatelessWidget {
  const EvidenceFileRow(
      {super.key,
      required this.name,
      required this.open,
      this.fileName,
      this.metadata = '',
      this.reviewed = false});
  final String name, metadata;
  final String? fileName;
  final VoidCallback? open;
  final bool reviewed;
  static const divider =
      Divider(height: 1, thickness: 1, color: Color(0xffe5ebf4), indent: 48);
  @override
  Widget build(BuildContext context) {
    final allowed = open != null;
    final file = fileName ?? name;
    final extension =
        file.contains('.') ? file.split('.').last.toLowerCase() : '';
    final (icon, label, color, tint) = switch (extension) {
      'pdf' => (
          Icons.picture_as_pdf_outlined,
          'PDF document',
          const Color(0xffb5303c),
          const Color(0xffffeeee)
        ),
      'png' || 'jpg' || 'jpeg' => (
          Icons.image_outlined,
          '${extension.toUpperCase()} image',
          const Color(0xff176953),
          const Color(0xffe3f5ee)
        ),
      'docx' => (
          Icons.description_outlined,
          'Word document',
          const Color(0xff2157ac),
          const Color(0xffeaf1ff)
        ),
      _ => (
          Icons.insert_drive_file_outlined,
          'Document',
          AppColors.ustpNavy,
          AppColors.ustpLight
        ),
    };
    return Semantics(
        button: allowed,
        label: [
          allowed ? 'Preview $name' : '$name, restricted',
          if (metadata.isNotEmpty) metadata,
          if (reviewed) 'Reviewed'
        ].join(', '),
        excludeSemantics: true,
        onTap: open,
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: open,
          child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 10),
              child: Row(children: [
                Container(
                    width: 38,
                    height: 38,
                    decoration: BoxDecoration(
                        color: tint, borderRadius: BorderRadius.circular(11)),
                    child: Icon(icon, size: 22, color: color)),
                const SizedBox(width: 10),
                Expanded(
                    child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                      Text(name,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                              fontSize: 14,
                              height: 1.35,
                              fontWeight: FontWeight.w600,
                              color: AppColors.ustpDark)),
                      const SizedBox(height: 3),
                      Text(
                          [
                            allowed ? label : 'Restricted',
                            if (metadata.isNotEmpty) metadata
                          ].join(' · '),
                          style: const TextStyle(
                              fontSize: 12,
                              height: 1.3,
                              color: Color(0xff526480))),
                      if (reviewed) ...[
                        const SizedBox(height: 4),
                        const Row(children: [
                          Icon(Icons.check_circle_rounded,
                              size: 14, color: Color(0xff176953)),
                          SizedBox(width: 4),
                          Flexible(
                              child: Text('Reviewed',
                                  style: TextStyle(
                                      fontSize: 12,
                                      color: Color(0xff176953),
                                      fontWeight: FontWeight.w600)))
                        ])
                      ],
                    ])),
                const SizedBox(width: 8),
                Tooltip(
                    message: allowed ? 'Preview $name' : 'Restricted',
                    child: DecoratedBox(
                        decoration: BoxDecoration(
                            shape: BoxShape.circle,
                            color: allowed
                                ? const Color(0xffedf3ff)
                                : AppColors.ustpLight),
                        child: Padding(
                            padding: const EdgeInsets.all(9),
                            child: Icon(
                                allowed
                                    ? Icons.visibility_outlined
                                    : Icons.lock_outline,
                                size: 19,
                                color: allowed
                                    ? AppColors.ustpNavy
                                    : AppColors.ustpMuted)))),
              ])),
        ));
  }
}
