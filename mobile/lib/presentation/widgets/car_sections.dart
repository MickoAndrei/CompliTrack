import 'dart:ui' show ImageFilter;
import 'package:flutter/material.dart';
import '../../core/constants/app_colors.dart';
import 'audit_dashboard.dart' show DashboardPanel;
import 'back_to_top.dart';

class CarSections extends StatelessWidget {
  const CarSections(
      {required this.summary,
      required this.sections,
      this.initialHistory = false,
      super.key});
  final bool initialHistory;
  final List<Widget> summary;
  final Map<String, List<Widget>> sections;

  static const _shortLabels = {
    'Corrective action plan': 'Plan',
    'Verification and closure': 'Verification',
  };

  @override
  Widget build(BuildContext context) {
    final reduced = MediaQuery.disableAnimationsOf(context);
    final height = (MediaQuery.textScalerOf(context).scale(14) * 1.4 + 20)
        .clamp(44.0, double.infinity);
    final pages = [
      for (final entry in sections.entries)
        ListView(
            key: PageStorageKey(entry.key),
            padding: EdgeInsets.fromLTRB(16, height + 24, 16, 82),
            children: [
              if (entry.value.isEmpty)
                DashboardPanel(
                    title: entry.key, child: const Text('Nothing recorded.'))
              else
                for (final (index, child) in entry.value.indexed) ...[
                  if (index > 0) const SizedBox(height: 12),
                  child
                ]
            ]),
    ];
    return DefaultTabController(
        length: sections.length,
        initialIndex:
            initialHistory ? sections.keys.toList().indexOf('History') : 0,
        animationDuration:
            reduced ? Duration.zero : const Duration(milliseconds: 260),
        child: SafeArea(
            top: false,
            // The outer scroll position only covers the collapsible summary.
            child: BackToTopList(
                showAfter: 120,
                builder: (scroll) => NestedScrollView(
                      controller: scroll,
                      headerSliverBuilder: (_, __) => [
                        SliverToBoxAdapter(
                            child: Padding(
                                padding:
                                    const EdgeInsets.fromLTRB(16, 16, 16, 6),
                                child: Column(
                                    crossAxisAlignment:
                                        CrossAxisAlignment.stretch,
                                    children: summary))),
                      ],
                      body: Stack(fit: StackFit.expand, children: [
                        TabBarView(
                            physics: const BouncingScrollPhysics(),
                            children: pages),
                        Positioned(
                            top: 4,
                            left: 12,
                            right: 12,
                            child: Center(
                                child: DecoratedBox(
                              decoration: BoxDecoration(
                                  borderRadius: BorderRadius.circular(28),
                                  boxShadow: const [
                                    BoxShadow(
                                        color: Color(0x1400205b),
                                        blurRadius: 12,
                                        offset: Offset(0, 3))
                                  ]),
                              child: ClipRRect(
                                  borderRadius: BorderRadius.circular(28),
                                  child: BackdropFilter(
                                    filter: ImageFilter.blur(
                                        sigmaX: 16, sigmaY: 16),
                                    child: Material(
                                        color: const Color(0xeef4f7fc),
                                        child: Padding(
                                          padding: const EdgeInsets.all(4),
                                          child: TabBar(
                                            isScrollable: true,
                                            tabAlignment: TabAlignment.start,
                                            physics:
                                                const BouncingScrollPhysics(),
                                            dividerHeight: 0,
                                            labelColor: Colors.white,
                                            unselectedLabelColor:
                                                const Color(0xff354965),
                                            labelPadding:
                                                const EdgeInsets.symmetric(
                                                    horizontal: 9),
                                            labelStyle: const TextStyle(
                                                fontSize: 14,
                                                fontWeight: FontWeight.w600),
                                            unselectedLabelStyle:
                                                const TextStyle(
                                                    fontSize: 14,
                                                    fontWeight:
                                                        FontWeight.w500),
                                            indicatorSize:
                                                TabBarIndicatorSize.tab,
                                            indicator: const ShapeDecoration(
                                                shape: StadiumBorder(),
                                                color: AppColors.ustpNavy),
                                            splashBorderRadius:
                                                BorderRadius.circular(26),
                                            tabs: [
                                              for (final name in sections.keys)
                                                Tab(
                                                    height: height,
                                                    child: Text(
                                                        _shortLabels[name] ??
                                                            name,
                                                        semanticsLabel: name)),
                                            ],
                                          ),
                                        )),
                                  )),
                            ))),
                      ]),
                    ))));
  }
}
