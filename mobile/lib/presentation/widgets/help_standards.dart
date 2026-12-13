import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../core/constants/app_colors.dart';
import 'ustp_app_bar.dart';

class HelpTopic {
  const HelpTopic(
      this.title, this.description, this.icon, this.action, this.path,
      {this.steps = const [], this.note});
  final String title, description, action, path;
  final IconData icon;
  final List<(String, String)> steps;
  final String? note;

  bool matches(String query) => [
        title,
        description,
        action,
        if (note != null) note!,
        for (final step in steps) ...[step.$1, step.$2]
      ].any((text) => text.toLowerCase().contains(query));
}

class HelpStandards extends StatefulWidget {
  const HelpStandards(
      {super.key, required this.topics, this.searchable = false});
  final List<HelpTopic> topics;
  final bool searchable;
  @override
  State<HelpStandards> createState() => _HelpStandardsState();
}

class _HelpStandardsState extends State<HelpStandards> {
  String? _search;
  @override
  Widget build(BuildContext context) {
    final topics =
        widget.topics.where((topic) => topic.matches(_search ?? '')).toList();
    return Scaffold(
        backgroundColor: AppColors.ustpLight,
        appBar: const UstpAppBar(),
        body: ListView(
            keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
            padding: EdgeInsets.fromLTRB(
                16, 9, 16, 16 + MediaQuery.paddingOf(context).bottom),
            children: [
              Row(children: [
                Expanded(
                    child: Semantics(
                        header: true,
                        child: const Text('Help & Standards',
                            style: TextStyle(
                                fontFamily: 'Poppins',
                                fontSize: 20,
                                fontWeight: FontWeight.w700,
                                color: AppColors.ustpNavy)))),
                if (widget.searchable)
                  IconButton(
                      tooltip: _search == null
                          ? 'Search help topics'
                          : 'Close search',
                      icon: Icon(
                          _search == null
                              ? Icons.search_rounded
                              : Icons.close_rounded,
                          color: AppColors.ustpNavy),
                      onPressed: () =>
                          setState(() => _search = _search == null ? '' : null))
              ]),
              if (_search != null)
                TextField(
                    autofocus: true,
                    maxLength: 160,
                    decoration: const InputDecoration(
                        labelText: 'Search help topics',
                        counterText: '',
                        prefixIcon: Icon(Icons.search_rounded)),
                    onChanged: (value) =>
                        setState(() => _search = value.trim().toLowerCase())),
              const SizedBox(height: 10),
              if (topics.isEmpty)
                const Text('No matching topics. Try another keyword.'),
              for (final topic in topics)
                Card(
                    key: ValueKey(topic.title),
                    child: ExpansionTile(
                        shape: const Border(),
                        collapsedShape: const Border(),
                        leading: Icon(topic.icon),
                        title: Text(topic.title),
                        childrenPadding:
                            const EdgeInsets.fromLTRB(16, 0, 16, 8),
                        expandedCrossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(topic.description),
                          for (final (label, body) in topic.steps) ...[
                            const SizedBox(height: 12),
                            Text(label,
                                style: const TextStyle(
                                    color: AppColors.ustpNavy,
                                    fontWeight: FontWeight.w600)),
                            const SizedBox(height: 3),
                            Text(body)
                          ],
                          if (topic.note != null)
                            Padding(
                                padding: const EdgeInsets.only(top: 12),
                                child: Text(topic.note!,
                                    style: const TextStyle(
                                        fontWeight: FontWeight.w500))),
                          TextButton(
                              onPressed: () => context.go(topic.path),
                              child: Text(topic.action))
                        ]))
            ]));
  }
}
