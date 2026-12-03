import 'package:flutter/material.dart';

class DocumentsRestrictedScreen extends StatelessWidget {
  const DocumentsRestrictedScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Documents unavailable')),
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Document content is restricted',
                  style: Theme.of(context).textTheme.headlineSmall),
              const SizedBox(height: 16),
              const Text('Super Admin access is limited to technical administration. '
                  'Document storage status and integrity metadata are available in the web workspace.'),
            ],
          ),
        ),
      ),
    );
  }
}
