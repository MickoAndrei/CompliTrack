import 'sliding_branches.dart';
import 'package:flutter/foundation.dart' show ValueKey;
import 'package:go_router/go_router.dart';
import '../../core/utils/role_helper.dart';
import '../screens/admin/admin_dashboard_screen.dart';
import '../screens/admin/admin_notifications_screen.dart';
import '../screens/admin/admin_help_screen.dart';
import '../screens/admin/audit_plans_screen.dart';
import '../screens/admin/audit_reviews_screen.dart';
import '../screens/admin/car_register_screen.dart';
import '../screens/admin/admin_user_management_screen.dart';
import '../screens/admin/archive_repository_screen.dart';
import '../screens/admin/department_management_screen.dart';
import '../screens/admin/reports_view_screen.dart';
import '../screens/auditee/notifications_screen.dart';
import '../screens/auditee/auditee_dashboard_screen.dart';
import '../screens/auditee/help_reference_screen.dart';
import '../screens/auditor/auditor_help_screen.dart';
import '../screens/auditee/my_archives_screen.dart';
import '../screens/auditee/evidence_requests_screen.dart';
import '../screens/auditee/my_findings_screen.dart';
import '../screens/auditor/archive_review_screen.dart';
import '../screens/auditor/auditor_dashboard_screen.dart';
import '../screens/auditor/auditor_notifications_screen.dart';
import '../screens/auditor/check_detail_screen.dart';
import '../screens/auditor/checks_list_screen.dart';
import '../screens/auditor/corrective_board_screen.dart';
import '../screens/auditor/create_check_screen.dart';
import '../screens/auth/forgot_password_screen.dart';
import '../screens/auth/landing_screen.dart';
import '../screens/auth/login_screen.dart';
import '../screens/auth/reset_password_screen.dart';
import '../screens/common/forbidden_403_screen.dart';
import '../screens/common/profile_screen.dart';
import '../screens/super_admin/settings_readonly_screen.dart';
import '../screens/super_admin/documents_restricted_screen.dart';
import '../screens/super_admin/super_admin_dashboard_screen.dart';
import '../screens/super_admin/super_admin_reference_screens.dart';
import '../screens/super_admin/system_logs_screen.dart';
import '../screens/super_admin/user_management_screen.dart';
import 'admin_shell.dart';
import 'auditor_shell.dart';
import 'auditee_shell.dart';
import 'super_admin_shell.dart';

class AppRouter {
  static GoRouter buildRouter(
      {required int currentRoleId, required bool isLoggedIn}) {
    return GoRouter(
      initialLocation:
          isLoggedIn ? RoleHelper.getDashboardRoute(currentRoleId) : '/landing',
      redirect: (context, state) {
        final loc = state.matchedLocation;
        final isAuthRoute = loc == '/landing' ||
            loc == '/login' ||
            loc == '/forgot-password' ||
            loc == '/reset-password';
        if (!isLoggedIn && !isAuthRoute) {
          return '/login';
        }
        if (isLoggedIn && isAuthRoute) {
          return RoleHelper.getDashboardRoute(currentRoleId);
        }
        if (isLoggedIn && loc != '/403' && loc != '/common/profile') {
          final prefix = switch (currentRoleId) {
            RoleHelper.roleSuperAdmin => '/super-admin',
            RoleHelper.roleAdmin => '/admin',
            RoleHelper.roleAuditor => '/auditor',
            RoleHelper.roleAuditee => '/auditee',
            _ => null,
          };
          if (prefix == null ||
              (loc != prefix && !loc.startsWith('$prefix/'))) {
            return '/403';
          }
        }
        return null;
      },
      routes: [
        GoRoute(
          path: '/landing',
          builder: (context, state) => const LandingScreen(),
        ),
        GoRoute(
          path: '/login',
          builder: (context, state) => const LoginScreen(),
        ),
        GoRoute(
          path: '/forgot-password',
          builder: (context, state) => const ForgotPasswordScreen(),
        ),
        GoRoute(
          path: '/reset-password',
          builder: (context, state) => ResetPasswordScreen(
            email: state.uri.queryParameters['email'] ?? '',
            token: state.uri.queryParameters['token'] ?? '',
          ),
        ),
        GoRoute(
          path: '/403',
          builder: (context, state) => const Forbidden403Screen(),
        ),
        GoRoute(
          path: '/common/profile',
          redirect: (context, state) => switch (currentRoleId) {
            RoleHelper.roleSuperAdmin => SuperAdminSection.profile.path,
            RoleHelper.roleAdmin => AdminSection.profile.path,
            RoleHelper.roleAuditor => AuditorSection.profile.path,
            _ => null,
          },
          builder: (context, state) => const ProfileScreen(),
        ),
        GoRoute(
          path: '/super-admin/dashboard',
          redirect: (context, state) => SuperAdminSection.dashboard.path,
        ),
        GoRoute(
          path: '/super-admin/organizations',
          redirect: (context, state) => SuperAdminSection.organizations.path,
        ),

        // Super Admin Shell Route
        StatefulShellRoute(
          navigatorContainerBuilder: pinnedBranchContainer,
          builder: (context, state, navigationShell) {
            return SuperAdminShell(navigationShell: navigationShell);
          },
          branches: [
            for (final section in SuperAdminSection.values)
              StatefulShellBranch(
                routes: [
                  GoRoute(
                    path: section.path,
                    builder: (context, state) => switch (section) {
                      SuperAdminSection.dashboard =>
                        const SuperAdminDashboardScreen(),
                      SuperAdminSection.users => const UserManagementScreen(),
                      SuperAdminSection.organizations =>
                        const DepartmentManagementScreen(),
                      SuperAdminSection.documents =>
                        const DocumentsRestrictedScreen(),
                      SuperAdminSection.plans => AuditPlansScreen(
                          key: ValueKey(state.uri.queryParameters['plan']),
                          initialPlanId: state.uri.queryParameters['plan']),
                      SuperAdminSection.roles => const SuperAdminRolesScreen(),
                      SuperAdminSection.notifications =>
                        const AdminNotificationsScreen(),
                      SuperAdminSection.logs => const SystemLogsScreen(),
                      SuperAdminSection.settings =>
                        const SettingsReadonlyScreen(),
                      SuperAdminSection.help => const SuperAdminHelpScreen(),
                      SuperAdminSection.profile => const ProfileScreen(),
                    },
                  ),
                ],
              ),
          ],
        ),

        // Admin Shell Route
        StatefulShellRoute(
          navigatorContainerBuilder: pinnedBranchContainer,
          builder: (context, state, navigationShell) {
            return AdminShell(navigationShell: navigationShell);
          },
          branches: [
            for (final section in AdminSection.values)
              StatefulShellBranch(
                routes: [
                  GoRoute(
                    path: section.path,
                    builder: (context, state) => switch (section) {
                      AdminSection.dashboard => const AdminDashboardScreen(),
                      AdminSection.plans => AuditPlansScreen(
                          key: ValueKey(state.uri.queryParameters['plan']),
                          initialPlanId: state.uri.queryParameters['plan']),
                      AdminSection.reviews => const AuditReviewsScreen(),
                      AdminSection.corrective => const CarRegisterScreen(),
                      AdminSection.reports => const ReportsViewScreen(),
                      AdminSection.users => const AdminUserManagementScreen(),
                      AdminSection.organizations =>
                        const DepartmentManagementScreen(),
                      AdminSection.documents => const ArchiveRepositoryScreen(),
                      AdminSection.notifications =>
                        const AdminNotificationsScreen(),
                      AdminSection.help => const AdminHelpScreen(),
                      AdminSection.profile => const ProfileScreen(),
                      AdminSection.settings => const SettingsReadonlyScreen(),
                    },
                  ),
                ],
              ),
          ],
        ),

        // Auditor Shell Route
        StatefulShellRoute(
          navigatorContainerBuilder: pinnedBranchContainer,
          builder: (context, state, navigationShell) {
            return AuditorShell(
              navigationShell: navigationShell,
              hideNavigationBar:
                  state.matchedLocation == '/auditor/checks/create',
            );
          },
          branches: [
            for (final section in AuditorSection.values)
              StatefulShellBranch(routes: [
                GoRoute(
                  path: section.path,
                  builder: (context, state) => switch (section) {
                    AuditorSection.dashboard => const AuditorDashboardScreen(),
                    AuditorSection.audits => ChecksListScreen(
                        initialStatus:
                            state.uri.queryParameters['status'] == 'returned'
                                ? 'returned'
                                : '',
                      ),
                    AuditorSection.documents => const ArchiveReviewScreen(),
                    AuditorSection.corrective => CorrectiveBoardScreen(
                        initialCar: state.uri.queryParameters['car'],
                      ),
                    AuditorSection.notifications =>
                      const AuditorNotificationsScreen(),
                    AuditorSection.help => const AuditorHelpScreen(),
                    AuditorSection.profile => const ProfileScreen(),
                  },
                  routes: [
                    if (section == AuditorSection.audits) ...[
                      GoRoute(
                          path: 'create',
                          builder: (context, state) =>
                              const CreateCheckScreen()),
                      GoRoute(
                          path: ':id',
                          builder: (context, state) => CheckDetailScreen(
                              checkId: state.pathParameters['id']!)),
                    ],
                  ],
                ),
              ]),
          ],
        ),

        // Auditee Shell Route
        StatefulShellRoute(
          navigatorContainerBuilder: pinnedBranchContainer,
          builder: (context, state, navigationShell) {
            return AuditeeShell(navigationShell: navigationShell);
          },
          branches: [
            StatefulShellBranch(
              routes: [
                GoRoute(
                  path: '/auditee',
                  builder: (context, state) => const AuditeeDashboardScreen(),
                ),
              ],
            ),
            StatefulShellBranch(
              routes: [
                GoRoute(
                  path: '/auditee/status',
                  builder: (context, state) => const MyFindingsScreen(),
                ),
              ],
            ),
            StatefulShellBranch(
              routes: [
                GoRoute(
                  path: '/auditee/evidence-requests',
                  builder: (context, state) => const EvidenceRequestsScreen(),
                ),
              ],
            ),
            StatefulShellBranch(
              routes: [
                GoRoute(
                  path: '/auditee/documents',
                  builder: (context, state) => const MyArchivesScreen(),
                ),
              ],
            ),
            StatefulShellBranch(
              routes: [
                GoRoute(
                  path: '/auditee/standards',
                  builder: (context, state) => const HelpReferenceScreen(),
                ),
              ],
            ),
            StatefulShellBranch(
              routes: [
                GoRoute(
                  path: '/auditee/profile',
                  builder: (context, state) => const ProfileScreen(),
                ),
              ],
            ),
          ],
        ),
        for (final path in ['/auditor/settings', '/auditee/settings'])
          GoRoute(
              path: path,
              builder: (context, state) => const SettingsReadonlyScreen()),
        GoRoute(
          path: '/auditee/upload',
          redirect: (_, state) => '/auditee/status',
        ),
        GoRoute(
          path: '/auditee/notifications',
          builder: (context, state) => const NotificationsScreen(),
        ),
      ],
    );
  }
}
