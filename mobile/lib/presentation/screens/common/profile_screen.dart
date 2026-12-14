import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';
import '../../../core/constants/app_colors.dart';
import '../../../core/utils/role_helper.dart';
import '../../../data/repositories/auth_repository.dart';
import '../../providers/auth_provider.dart';
import '../../widgets/current_user_avatar.dart';
import '../../widgets/dashboard_heading.dart';
import '../../widgets/profile_picture_dialog.dart';
import '../../widgets/ustp_app_bar.dart';

const _navy = AppColors.ustpNavy;
const _muted = Color(0xff516480);
const _red = Color(0xffb4232c);

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});
  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  bool _isLoggingOut = false;
  String? _assignmentKey;
  Future<List<String>>? _assignedNames;
  void _notice(String message) {
    if (mounted)
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(message)));
  }

  Future<void> _photo() async {
    if (await ProfilePictureDialog.show(context) == true)
      _notice('Profile photo updated.');
  }

  Future<void> _edit({bool password = false}) async {
    final auth = context.read<AuthProvider>();
    final saved = await showModalBottomSheet<bool>(
        context: context,
        useRootNavigator: true,
        isScrollControlled: true,
        useSafeArea: true,
        backgroundColor: Colors.white,
        showDragHandle: true,
        constraints: const BoxConstraints(maxWidth: 500),
        sheetAnimationStyle: MediaQuery.disableAnimationsOf(context)
            ? AnimationStyle.noAnimation
            : null,
        builder: (_) => _ProfileEditor(auth: auth, password: password));
    if (saved == true)
      _notice(password
          ? 'Password updated successfully.'
          : 'Profile details updated.');
  }

  Future<void> _handleLogout() async {
    if (_isLoggingOut) return;
    setState(() => _isLoggingOut = true);
    try {
      await context.read<AuthProvider>().logout();
    } on DioException {
      _notice(
          'You were signed out on this device, but the server could not be reached.');
    } finally {
      if (mounted) context.go('/login');
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthProvider>();
    final user = auth.currentUser;
    final name = user?.fullName.trim() ?? '';
    final role = RoleHelper.getRoleName(auth.roleId);
    final system = auth.roleId == RoleHelper.roleSuperAdmin;
    final badgeColor = switch (auth.roleId) {
      RoleHelper.roleSuperAdmin => AppColors.roleSuperAdmin,
      RoleHelper.roleAdmin => AppColors.roleAdmin,
      RoleHelper.roleAuditor => AppColors.roleAuditor,
      _ => AppColors.roleAuditee,
    };
    final key = user?.id;
    if (_assignmentKey != key) {
      _assignmentKey = key;
      _assignedNames =
          key == null || key.isEmpty ? null : auth.profileAssignment(key);
    }
    final text = Theme.of(context).textTheme;
    return Scaffold(
      backgroundColor: AppColors.ustpLight,
      appBar: const UstpAppBar(),
      body: ListView(
          padding: EdgeInsets.fromLTRB(
              16, 10, 16, 28 + MediaQuery.paddingOf(context).bottom),
          children: [
            Row(mainAxisAlignment: MainAxisAlignment.end, children: [
              TextButton(
                  onPressed: user == null ? null : () => _edit(),
                  style: TextButton.styleFrom(
                      foregroundColor: _navy, minimumSize: const Size(52, 44)),
                  child: const Text('Edit',
                      style:
                          TextStyle(fontWeight: FontWeight.w600, fontSize: 16)))
            ]),
            const SizedBox(height: 4),
            Center(
                child: Semantics(
                    button: true,
                    label: 'Change profile photo',
                    child: Material(
                        color: Colors.transparent,
                        child: InkWell(
                            customBorder: const CircleBorder(),
                            onTap: _photo,
                            child: Stack(children: [
                              CurrentUserAvatar(
                                  key: ValueKey(user?.id),
                                  radius: 46,
                                  avatarVersion: auth.avatarVersion),
                              Positioned(
                                  bottom: 0,
                                  right: 0,
                                  child: Container(
                                      width: 34,
                                      height: 34,
                                      decoration: BoxDecoration(
                                          shape: BoxShape.circle,
                                          color: _navy,
                                          border: Border.all(
                                              color: AppColors.ustpLight,
                                              width: 3)),
                                      child: const Icon(
                                          Icons.camera_alt_rounded,
                                          color: Colors.white,
                                          size: 17)))
                            ]))))),
            const SizedBox(height: 12),
            if (name.isNotEmpty)
              Text(name,
                  textAlign: TextAlign.center,
                  style: text.headlineSmall?.copyWith(
                      fontWeight: FontWeight.w700,
                      letterSpacing: -.5,
                      color: _navy)),
            const SizedBox(height: 6),
            Center(
                child: Container(
                    padding:
                        const EdgeInsets.symmetric(horizontal: 12, vertical: 5),
                    decoration: BoxDecoration(
                        color: system
                            ? badgeColor
                            : badgeColor.withValues(alpha: .10),
                        borderRadius: BorderRadius.circular(20)),
                    child: Text(role,
                        style: text.labelLarge?.copyWith(
                            color: system ? _navy : badgeColor,
                            fontWeight: FontWeight.w600)))),
            const SizedBox(height: 22),
            const _Heading('Account information'),
            FutureBuilder<List<String>>(
                key: ValueKey(key),
                future: _assignedNames,
                builder: (context, snapshot) {
                  final names = <String, String>{};
                  for (final raw in snapshot.data ??
                      [user?.departmentName, user?.officeName]) {
                    final value = raw?.trim() ?? '';
                    if ({
                      '',
                      'n/a',
                      'unassigned',
                      'not assigned',
                      'none',
                      'not recorded',
                      '—',
                      '-'
                    }.contains(value.toLowerCase())) continue;
                    final normalized = value
                        .toLowerCase()
                        .replaceFirst(RegExp(r'^department of\s+'), '');
                    if (value.length > (names[normalized]?.length ?? 0))
                      names[normalized] = value;
                  }
                  return _Group([
                    _Info(Icons.mail_outline_rounded, 'Email address',
                        user?.email ?? ''),
                    if (user?.userCode.isNotEmpty == true)
                      _Info(Icons.badge_outlined, 'User code', user!.userCode),
                    if (names.isNotEmpty)
                      _Info(Icons.apartment_rounded, 'Department / office',
                          names.values.join(' · ')),
                  ]);
                }),
            const SizedBox(height: 20),
            const _Heading('Security'),
            _Group([
              ListTile(
                  onTap: () => _edit(password: true),
                  leading: const _Symbol(Icons.lock_outline_rounded),
                  title: const Text('Change Password'),
                  trailing:
                      const Icon(Icons.chevron_right_rounded, color: _muted)),
              ListTile(
                  onTap: () {
                    if (system) {
                      context.go('/super-admin/settings');
                    } else if (auth.roleId == RoleHelper.roleAdmin) {
                      context.go('/admin/settings');
                    } else {
                      context.push(auth.roleId == RoleHelper.roleAuditor
                          ? '/auditor/settings'
                          : '/auditee/settings');
                    }
                  },
                  leading: const _Symbol(Icons.settings_outlined),
                  title: Text(system ? 'System Settings' : 'Settings'),
                  trailing:
                      const Icon(Icons.chevron_right_rounded, color: _muted))
            ]),
            const SizedBox(height: 20),
            _Group([
              TextButton.icon(
                  style: TextButton.styleFrom(
                      foregroundColor: _red,
                      minimumSize: const Size.fromHeight(52)),
                  onPressed: _isLoggingOut ? null : _handleLogout,
                  icon: _isLoggingOut
                      ? const SizedBox.square(
                          dimension: 18,
                          child: CircularProgressIndicator(strokeWidth: 2))
                      : const Icon(Icons.logout_rounded, size: 20),
                  label: const Text('Log Out',
                      style:
                          TextStyle(fontSize: 16, fontWeight: FontWeight.w600)))
            ])
          ]),
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.title);
  final String title;
  @override
  Widget build(BuildContext context) => Padding(
      padding: const EdgeInsets.only(left: 6, bottom: 8),
      child: Semantics(
          header: true,
          child: Text(title,
              style: Theme.of(context)
                  .textTheme
                  .titleSmall
                  ?.copyWith(color: _muted, fontWeight: FontWeight.w600))));
}

class _Group extends StatelessWidget {
  const _Group(this.rows);
  final List<Widget> rows;
  @override
  Widget build(BuildContext context) => Material(
      color: Colors.white,
      clipBehavior: Clip.antiAlias,
      shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(18),
          side: const BorderSide(color: Color(0xffdee5ee))),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        for (final (i, row) in rows.indexed) ...[
          if (i > 0)
            const Divider(height: 1, indent: 64, color: Color(0xffe5eaf1)),
          row
        ]
      ]));
}

class _Symbol extends StatelessWidget {
  const _Symbol(this.icon);
  final IconData icon;
  @override
  Widget build(BuildContext context) => Container(
      width: 34,
      height: 34,
      decoration: BoxDecoration(
          color: const Color(0xffedf3fc),
          borderRadius: BorderRadius.circular(10)),
      child: Icon(icon, color: _navy, size: 20));
}

class _Info extends StatelessWidget {
  const _Info(this.icon, this.label, this.value);
  final IconData icon;
  final String label, value;
  @override
  Widget build(BuildContext context) => Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      child: Row(children: [
        _Symbol(icon),
        const SizedBox(width: 14),
        Expanded(
            child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: 2,
                children: [
              Text(label,
                  style: Theme.of(context)
                      .textTheme
                      .bodySmall
                      ?.copyWith(color: _muted)),
              SelectableText(value.isEmpty ? 'Unavailable' : value,
                  style: Theme.of(context)
                      .textTheme
                      .bodyLarge
                      ?.copyWith(color: AppColors.ustpDark))
            ]))
      ]));
}

class _ProfileEditor extends StatefulWidget {
  const _ProfileEditor({required this.auth, required this.password});
  final AuthProvider auth;
  final bool password;
  @override
  State<_ProfileEditor> createState() => _ProfileEditorState();
}

class _ProfileEditorState extends State<_ProfileEditor> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  @override
  void initState() {
    super.initState();
    _name.text = widget.auth.currentUser?.fullName ?? '';
  }

  final _passwords = List.generate(3, (_) => TextEditingController());
  final _hidden = List.filled(3, true);
  bool _saving = false;
  String? _error;

  @override
  void dispose() {
    _name.dispose();
    for (final controller in _passwords) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    if (_saving || !_form.currentState!.validate()) return;
    FocusScope.of(context).unfocus();
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      if (widget.password) {
        await AuthRepository().changePassword(
            currentPassword: _passwords[0].text,
            newPassword: _passwords[1].text);
      } else {
        await widget.auth.updateFullName(_name.text.trim());
      }
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (!mounted) return;
      final body = e is DioException ? e.response?.data : null;
      setState(() {
        _saving = false;
        _error = body is Map && body['message'] is String
            ? body['message'] as String
            : 'Could not save your changes. Try again.';
      });
    }
  }

  Widget _passwordField(int index) {
    final label = const [
      'Current Password',
      'New Password',
      'Confirm New Password'
    ][index];
    return TextFormField(
        controller: _passwords[index],
        autovalidateMode: AutovalidateMode.onUserInteraction,
        obscureText: _hidden[index],
        enableSuggestions: false,
        autocorrect: false,
        enabled: !_saving,
        autofillHints: [
          index == 0 ? AutofillHints.password : AutofillHints.newPassword
        ],
        textInputAction:
            index == 2 ? TextInputAction.done : TextInputAction.next,
        decoration: InputDecoration(
            labelText: label,
            filled: true,
            fillColor: AppColors.ustpLight,
            suffixIcon: IconButton(
                tooltip: _hidden[index] ? 'Show $label' : 'Hide $label',
                icon: Icon(
                    _hidden[index]
                        ? Icons.visibility_off_outlined
                        : Icons.visibility_outlined,
                    size: 20),
                onPressed: () =>
                    setState(() => _hidden[index] = !_hidden[index]))),
        validator: (value) => switch (index) {
              0 when value == null || value.isEmpty => 'Enter current password',
              1 when value == null || value.length < 12 =>
                'Use at least 12 characters',
              2 when value != _passwords[1].text => 'Passwords do not match',
              _ => null
            });
  }

  @override
  Widget build(BuildContext context) => PopScope(
      canPop: !_saving,
      child: SafeArea(
          top: false,
          child: Padding(
              padding: EdgeInsets.only(
                  bottom: MediaQuery.viewInsetsOf(context).bottom),
              child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(16, 0, 16, 20),
                  child: Form(
                      key: _form,
                      child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          spacing: 16,
                          children: [
                            Row(children: [
                              Expanded(
                                  child: DashboardHeading.workspace(
                                      widget.password
                                          ? 'Change Password'
                                          : 'Edit Profile')),
                              IconButton(
                                  tooltip: 'Close',
                                  onPressed: _saving
                                      ? null
                                      : () => Navigator.pop(context),
                                  icon: const Icon(Icons.close_rounded))
                            ]),
                            if (widget.password) ...[
                              for (int i = 0; i < 3; i++) _passwordField(i)
                            ] else
                              TextFormField(
                                  controller: _name,
                                  autovalidateMode:
                                      AutovalidateMode.onUserInteraction,
                                  enabled: !_saving,
                                  autofocus: true,
                                  textCapitalization: TextCapitalization.words,
                                  autofillHints: const [AutofillHints.name],
                                  decoration: const InputDecoration(
                                      labelText: 'Full Name',
                                      filled: true,
                                      fillColor: AppColors.ustpLight),
                                  validator: (value) {
                                    final name = value?.trim() ?? '';
                                    if (name.isEmpty)
                                      return 'Enter your full name.';
                                    if (name.runes.length > 255)
                                      return 'Use 255 characters or fewer.';
                                    return null;
                                  }),
                            if (_error != null)
                              Semantics(
                                  liveRegion: true,
                                  child: Text(_error!,
                                      style: const TextStyle(color: _red))),
                            FilledButton(
                                onPressed: _saving ? null : _save,
                                style: FilledButton.styleFrom(
                                    backgroundColor: _navy,
                                    minimumSize: const Size.fromHeight(48)),
                                child: Text(_saving
                                    ? 'Saving…'
                                    : widget.password
                                        ? 'Update Password'
                                        : 'Save Profile'))
                          ]))))));
}
